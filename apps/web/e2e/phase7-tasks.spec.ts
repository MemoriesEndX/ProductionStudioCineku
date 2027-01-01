import { test, expect, type Page } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'
import { mkdirSync } from 'node:fs'
import path from 'node:path'

const mailHost = process.env.TEST_MAIL_HOST
const screenshotDir = process.env.SCREENSHOT_DIR || ''

async function capture(page: Page, name: string) {
  if (!screenshotDir) return
  mkdirSync(screenshotDir, { recursive: true })
  await expect(page.locator('[aria-busy="true"]')).toHaveCount(0, { timeout: 10000 })
  await page.waitForTimeout(200)
  await page.screenshot({ path: path.join(screenshotDir, `${name}.png`), fullPage: false })
}

async function assertNoHorizontalOverflow(page: Page) {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth > window.innerWidth + 1,
  )
  expect(overflow).toBe(false)
}

async function assertAxeClean(page: Page) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze()
  expect(results.violations).toEqual([])
}

async function emailLink(email: string, pattern: string) {
  const read = () =>
    execFileSync(
      'docker',
      [
        'compose',
        'exec',
        '-T',
        'web',
        'node',
        '--input-type=module',
        '-e',
        `
 const root='http://${mailHost}:8025/api/v1'
 const rows=(await (await fetch(root+'/messages')).json()).messages
 for(const m of rows.filter(x=>x.To.some(t=>t.Address==='${email}'))){
 const msg=await (await fetch(root+'/message/'+m.ID)).json()
 const link=msg.HTML.split('"').find(s=>s.startsWith('${process.env.GATEWAY_URL}${pattern}'))
 if(link){process.stdout.write(link.replaceAll('&amp;','&'));break}
 }`,
      ],
      { encoding: 'utf8' },
    )
  let link = ''
  await expect.poll(() => ((link = read()), Boolean(link)), { timeout: 10000 }).toBe(true)
  return link
}

test('Phase 7 Task Management & Kanban Board end-to-end, visual QA, and accessibility', async ({ page }) => {
  test.skip(!mailHost, 'Run scripts/auth-browser.sh for isolated backend fixtures')
  test.setTimeout(120000)
  await page.setViewportSize({ width: 1440, height: 900 })

  const email = `p7-${randomUUID().slice(0, 8)}@example.invalid`
  const password = 'CinekuPhase7Passphrase!'

  // 1. Register & verify
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Line Producer P7')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/\/onboarding/)

  // 2. Create workspace & project
  const wsSlug = `studio-p7-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 7')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const workspaceId = page.url().split('/w/')[1]

  await page.goto(`/w/${workspaceId}/projects/new`)
  await page.locator('input#project-title').fill('Layar Senja')
  await page.locator('select#project-type').selectOption('feature_film')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${workspaceId}/projects/[0-9a-f-]+$`))
  const projectUrl = page.url()

  // 3. Kanban Board & default 5 columns
  await page.goto(`${projectUrl}/tasks`)
  await expect(page.getByTestId('kanban-board')).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Backlog' })).toBeVisible()
  await expect(page.getByRole('heading', { name: 'Done' })).toBeVisible()
  await capture(page, 'p7-01-empty-board')

  // 4. Create task & move via accessible non-drag selector
  await page.getByRole('button', { name: 'Tambah Tugas' }).first().click()
  await page.locator('input#task-title').fill('Survey Lokasi Pantai')
  await page.locator('select#task-priority').selectOption('high')
  await page.getByRole('dialog').getByRole('button', { name: 'Tambah Tugas' }).click()
  await expect(page.getByText('Survey Lokasi Pantai')).toBeVisible()
  await assertAxeClean(page)
  await capture(page, 'p7-02-kanban-dark')

  await page.getByLabel('Pindahkan ke CKU-001-T001').selectOption({ label: 'In Progress' })
  await expect(page.getByText('Tugas dipindahkan.')).toBeVisible()
  await page.reload()
  await expect(page.getByText('Survey Lokasi Pantai')).toBeVisible()

  // 5. List view
  await page.getByRole('button', { name: 'Tampilan daftar' }).click()
  await expect(page.getByRole('table')).toBeVisible()
  await capture(page, 'p7-03-task-list')

  // 6. Task detail: checklist, subtask, comment
  await page.getByRole('link', { name: 'Survey Lokasi Pantai' }).click()
  await expect(page.getByRole('heading', { name: 'Survey Lokasi Pantai' })).toBeVisible()
  await page.getByPlaceholder('Tambah item checklist...').fill('Cek izin pemda')
  await page.locator('form button[type="submit"]').first().click()
  await expect(page.getByText('Cek izin pemda')).toBeVisible()
  await page.getByPlaceholder('Tulis catatan produksi...').fill('Survey dijadwalkan pagi.')
  await page.getByRole('button', { name: 'Kirim Komentar' }).click()
  await expect(page.getByText('Survey dijadwalkan pagi.')).toBeVisible()
  await capture(page, 'p7-04-task-detail')

  // 7. Workflow settings
  await page.goto(`${projectUrl}/settings/workflow`)
  await expect(page.getByRole('heading', { name: 'Alur Kerja' })).toBeVisible()
  await page.getByPlaceholder('Nama kolom baru...').fill('Color Review')
  await page.getByRole('button', { name: 'Tambah Status' }).click()
  await expect(page.getByText('Color Review')).toBeVisible()
  await capture(page, 'p7-05-workflow-settings')

  // 8. My Tasks & mobile
  await page.goto(`/w/${workspaceId}/my-tasks`)
  await expect(page.getByRole('heading', { name: 'Tugas Saya' })).toBeVisible()
  await capture(page, 'p7-06-my-tasks')

  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(`${projectUrl}/tasks`)
  await expect(page.getByTestId('kanban-board')).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await capture(page, 'p7-07-mobile-board')
})
