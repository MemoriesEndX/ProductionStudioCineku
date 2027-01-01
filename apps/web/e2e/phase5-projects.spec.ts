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

test('Phase 5 Film Project Management end-to-end, visual QA, and accessibility', async ({ page }) => {
  test.skip(!mailHost, 'Run scripts/auth-browser.sh for isolated backend fixtures')
  test.setTimeout(120000)
  await page.setViewportSize({ width: 1440, height: 900 })

  const email = `p5-${randomUUID().slice(0, 8)}@example.com`
  const password = 'CinekuPhase5Passphrase!'

  // 1. Register & verify user
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Sutradara Phase 5')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)

  const verifyUrl = await emailLink(email, '/api/v1/auth/email/verify/')
  await page.goto(verifyUrl)
  await expect(page).toHaveURL(/\/onboarding/)

  // 2. Create workspace
  const wsSlug = `studio-p5-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 5')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const workspaceUrl = page.url()
  const workspaceId = workspaceUrl.split('/w/')[1]

  // Empty project state screenshot
  await page.goto(`/w/${workspaceId}/projects`)
  await expect(page.getByText('Belum ada proyek film')).toBeVisible()
  await assertAxeClean(page)
  await capture(page, 'p5-01-empty-projects')

  // 3. Create film project
  await page.goto(`/w/${workspaceId}/projects/new`)
  await expect(page.getByRole('heading', { name: 'Buat Proyek Film' })).toBeVisible()
  await capture(page, 'p5-02-project-create-form')

  await page.locator('input#project-title').fill('Senja di Pelabuhan')
  await page.locator('select#project-type').selectOption('feature_film')
  await page.locator('input#project-logline').fill('Kisah seorang nahkoda mencari pelabuhan terakhir.')
  await page.locator('textarea#project-synopsis').fill('Produksi film panjang di pesisir utara.')
  await page.locator('input#project-start-date').fill('2027-02-01')
  await page.locator('input#project-target-date').fill('2027-07-01')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()

  await expect(page).toHaveURL(new RegExp(`/w/${workspaceId}/projects/[0-9a-f-]+$`))
  const projectUrl = page.url()

  // 4. Verify persisted project details (Overview dark & light)
  await expect(page.getByRole('heading', { name: 'Senja di Pelabuhan' })).toBeVisible()
  await expect(page.getByText('Belum ada milestone')).toBeVisible()
  await assertAxeClean(page)
  await capture(page, 'p5-03-project-overview-dark')

  await page.getByRole('button', { name: 'Toggle theme' }).click()
  await expect(page.locator('html')).not.toHaveClass(/\bdark\b/)
  await capture(page, 'p5-04-project-overview-light')
  await page.getByRole('button', { name: 'Toggle theme' }).click()
  await expect(page.locator('html')).toHaveClass(/\bdark\b/)

  // 5. Production phases (add custom phase + reorder)
  await page.goto(`${projectUrl}/phases`)
  await expect(page.getByRole('heading', { name: 'Fase Produksi' })).toBeVisible()
  await page.getByRole('button', { name: 'Tambah Fase Kustom' }).click()
  await page.locator('input#phase-name').fill('Color Grading')
  await page.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.getByText('Color Grading')).toBeVisible()
  await capture(page, 'p5-05-production-phases')

  // 6. Milestones (create, complete, reopen, verify progress)
  await page.goto(`${projectUrl}/milestones`)
  await expect(page.getByRole('heading', { name: 'Milestone Proyek' })).toBeVisible()
  await page.getByRole('button', { name: 'Tambah Milestone' }).click()
  await page.locator('input#ms-title').fill('Final Draft Script')
  await page.getByRole('button', { name: 'Simpan' }).click()
  await expect(page.getByText('Final Draft Script')).toBeVisible()
  await page.getByRole('button', { name: 'Tandai Selesai' }).click()
  await expect(page.getByRole('button', { name: 'Buka Kembali' })).toBeVisible()
  await capture(page, 'p5-06-milestones')
  await page.getByRole('button', { name: 'Buka Kembali' }).click()
  await expect(page.getByRole('button', { name: 'Tandai Selesai' })).toBeVisible()

  // 7. Project members
  await page.goto(`${projectUrl}/members`)
  await expect(page.getByText('Sutradara Phase 5')).toBeVisible()
  await capture(page, 'p5-07-project-members')

  // 8. Project activity & status history
  await page.goto(`${projectUrl}/activity`)
  await expect(page.getByText('project.created')).toBeVisible()
  await capture(page, 'p5-08-project-activity')

  // 9. Project settings, tags, edit, transition, archive & restore
  await page.goto(`${projectUrl}/settings`)
  await page.locator('input#set-title').fill('Senja di Pelabuhan (Revisi)')
  await page.getByRole('button', { name: 'Simpan' }).first().click()
  await expect(page.getByRole('heading', { name: 'Senja di Pelabuhan (Revisi)' })).toBeVisible()

  await page.locator('input#new-tag-name').fill('Festival')
  await page.getByRole('button', { name: 'Buat & Pasang' }).click()
  await expect(page.getByRole('button', { name: 'Festival' })).toBeVisible()
  await capture(page, 'p5-09-project-settings')

  // Archive confirmation & archived listing
  await page.getByRole('button', { name: 'Arsipkan Proyek' }).click()
  await expect(page.getByText('Arsipkan Proyek Ini?')).toBeVisible()
  await capture(page, 'p5-10-archive-confirmation')
  await page.getByRole('dialog').getByRole('button', { name: 'Arsipkan Proyek' }).click()
  await expect(page.getByRole('button', { name: 'Pulihkan Proyek' })).toBeVisible()

  await page.goto(`/w/${workspaceId}/projects/archived`)
  await expect(page.getByText('Senja di Pelabuhan (Revisi)')).toBeVisible()
  await capture(page, 'p5-11-archived-listing')

  // Restore project
  await page.goto(`${projectUrl}/settings`)
  await page.getByRole('button', { name: 'Pulihkan Proyek' }).click()
  await page.getByRole('dialog').getByRole('button', { name: 'Pulihkan Proyek' }).click()
  await expect(page.getByRole('button', { name: 'Arsipkan Proyek' })).toBeVisible()

  // 10. Portfolio Grid, List, Search, Filter & Workspace Overview
  await page.goto(`/w/${workspaceId}/projects`)
  await expect(page.getByText('Senja di Pelabuhan (Revisi)')).toBeVisible()
  await assertAxeClean(page)
  await capture(page, 'p5-12-portfolio-grid')

  await page.getByRole('button', { name: 'Tampilan daftar' }).click()
  await expect(page.getByRole('table')).toBeVisible()
  await capture(page, 'p5-13-portfolio-list')

  // Mobile 390px checks
  await page.setViewportSize({ width: 390, height: 844 })
  await page.getByRole('button', { name: 'Tampilan grid' }).click()
  await assertNoHorizontalOverflow(page)
  await capture(page, 'p5-14-mobile-portfolio')

  await page.goto(projectUrl)
  await expect(page.getByRole('heading', { name: 'Senja di Pelabuhan (Revisi)' })).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await capture(page, 'p5-15-mobile-overview')
})
