import { expect, test, type Page } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'

const mailHost = process.env.TEST_MAIL_HOST

// Minimal valid 1x1 PNG binary
const PNG_BYTES = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
  'base64',
)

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
  expect(results.violations.filter((v) => v.impact === 'critical')).toEqual([])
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

test('Phase 13 digital assets: folder, real MinIO upload, preview, archive, storage quota, axe-core', async ({ page }) => {
  test.skip(!mailHost, 'Run via scripts/auth-browser.sh with isolated Mailpit')
  test.setTimeout(120000)

  const email = `p13-${randomUUID().slice(0, 8)}@example.invalid`
  const password = 'CinekuPhase13Passphrase!'

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Rina DIT')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/\/onboarding/)

  const wsSlug = `studio-p13-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 13')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const wsId = page.url().split('/w/')[1]

  await page.goto(`/w/${wsId}/projects/new`)
  await page.locator('input#project-title').fill('Layar Aset')
  await page.locator('select#project-type').selectOption('short_film')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${wsId}/projects/[0-9a-f-]+$`))
  const projId = page.url().match(/\/projects\/([0-9a-f-]+)/)![1]

  await page.goto(`/w/${wsId}/projects/${projId}/assets`)
  await expect(page.getByRole('heading', { name: /Aset Digital|Digital Asset/i })).toBeVisible({ timeout: 10000 })

  // Create folder
  await page.getByRole('button', { name: /Folder Baru|New Folder/i }).click()
  await page.getByPlaceholder(/Nama folder|Folder name/i).fill('Camera Dailies')
  await page.getByRole('button', { name: /^Buat$|^Create$/i }).click()
  await expect(page.getByText('Camera Dailies')).toBeVisible({ timeout: 10000 })

  // Enter folder & upload real PNG via presigned PUT through Nginx /cineku/ -> MinIO
  await page.getByText('Camera Dailies').click()
  await page.locator('input[type="file"]').first().setInputFiles({
    name: 'slate-e2e.png',
    mimeType: 'image/png',
    buffer: PNG_BYTES,
  })
  await expect(page.getByText(/Siap|Ready/i).first()).toBeVisible({ timeout: 25000 })
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)

  // Asset detail page (click finalized asset card button, not upload queue text)
  await page.getByRole('button', { name: /slate-e2e/i }).first().click()
  await expect(page).toHaveURL(/\/assets\/[0-9a-f-]+$/)
  await expect(page.getByText('verified')).toBeVisible({ timeout: 10000 })
  await expect(page.getByText('not_scanned').first()).toBeVisible()

  // Archive asset
  await page.getByRole('button', { name: /Arsipkan|Archive/i }).click()
  await expect(page.getByText(/Arsip|Archived/i).first()).toBeVisible({ timeout: 10000 })

  // Storage settings page
  await page.goto(`/w/${wsId}/storage`)
  await expect(page.getByRole('heading', { name: /Kuota & Penyimpanan|Storage Quota/i })).toBeVisible({ timeout: 10000 })
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
})
