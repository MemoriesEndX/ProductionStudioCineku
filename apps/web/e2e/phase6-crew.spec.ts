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

test('Phase 6 Crew & Department Management end-to-end, visual QA, and accessibility', async ({ page }) => {
  test.skip(!mailHost, 'Run scripts/auth-browser.sh for isolated backend fixtures')
  test.setTimeout(120000)
  await page.setViewportSize({ width: 1440, height: 900 })

  const email = `p6-${randomUUID().slice(0, 8)}@example.invalid`
  const password = 'CinekuPhase6Passphrase!'

  // 1. Register & verify
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Produser Phase 6')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/\/onboarding/)

  // 2. Create workspace & project
  const wsSlug = `studio-p6-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 6')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const workspaceId = page.url().split('/w/')[1]

  await page.goto(`/w/${workspaceId}/projects/new`)
  await page.locator('input#project-title').fill('Ombak Selatan')
  await page.locator('select#project-type').selectOption('feature_film')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${workspaceId}/projects/[0-9a-f-]+$`))
  const projectUrl = page.url()

  // 3. Empty crew directory
  await page.goto(`/w/${workspaceId}/crew`)
  await expect(page.getByText('Belum ada profil kru')).toBeVisible()
  await assertAxeClean(page)
  await capture(page, 'p6-01-empty-crew')

  // 4. Create external crew
  await page.goto(`/w/${workspaceId}/crew/new`)
  await page.locator('input#crew-display-name').fill('Budi Sinematografer')
  await page.locator('input#crew-location').fill('Jakarta')
  await page.locator('input#crew-skills').fill('ARRI Alexa, Anamorphic')
  await page.locator('input#crew-email').fill('budi.crew@example.invalid')
  await page.getByRole('button', { name: 'Tambah Kru' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${workspaceId}/crew/[0-9a-f-]+$`))
  await expect(page.getByRole('heading', { name: 'Budi Sinematografer' })).toBeVisible()
  await assertAxeClean(page)
  await capture(page, 'p6-02-crew-profile-dark')

  // 5. Departments & positions
  await page.goto(`/w/${workspaceId}/settings/departments`)
  await expect(page.getByRole('heading', { name: 'Departemen & Posisi' })).toBeVisible()
  await page.getByPlaceholder('Nama departemen baru...').fill('Stunt Unit')
  await page.getByRole('button', { name: 'Tambah Departemen' }).click()
  await expect(page.getByRole('heading', { name: 'Stunt Unit' })).toBeVisible()
  await capture(page, 'p6-03-departments')

  // 6. Directory grid & list
  await page.goto(`/w/${workspaceId}/crew`)
  await expect(page.getByText('Budi Sinematografer')).toBeVisible()
  await capture(page, 'p6-04-crew-grid')
  await page.getByRole('button', { name: 'Tampilan daftar' }).click()
  await expect(page.getByRole('table')).toBeVisible()
  await capture(page, 'p6-05-crew-list')

  // 7. Project Crew roster & assignment
  await page.goto(`${projectUrl}/crew`)
  await expect(page.getByRole('heading', { name: 'Daftar Kru Proyek' })).toBeVisible()
  await capture(page, 'p6-06-project-crew-empty')

  // 8. Mobile 390px check
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(`/w/${workspaceId}/crew`)
  await assertNoHorizontalOverflow(page)
  await capture(page, 'p6-07-mobile-crew')
})
