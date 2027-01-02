import { test, expect, type Page } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'

const mailHost = process.env.TEST_MAIL_HOST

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

test('Phase 12 post-production: pipeline, work item, version submission, deliverable QC', async ({ page }) => {
  test.skip(!mailHost, 'Run via scripts/auth-browser.sh with isolated Mailpit')
  test.setTimeout(120000)

  const email = `p12-${randomUUID().slice(0, 8)}@example.invalid`
  const password = 'CinekuPhase12Passphrase!'

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Dina Editor')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/\/onboarding/)

  const wsSlug = `studio-p12-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 12')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const wsId = page.url().split('/w/')[1]

  await page.goto(`/w/${wsId}/projects/new`)
  await page.locator('input#project-title').fill('Layar Pasca')
  await page.locator('select#project-type').selectOption('short_film')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${wsId}/projects/[0-9a-f-]+$`))
  const projId = page.url().match(/\/projects\/([0-9a-f-]+)/)![1]

  // Post-Production Overview -> create work item -> submit version
  await page.goto(`/w/${wsId}/projects/${projId}/postproduction`)
  await expect(page.getByRole('heading', { name: /manajemen pascaproduksi|post-production management/i })).toBeVisible({ timeout: 10000 })
  await page.getByLabel('Work item title').fill('Reel 1 Assembly')
  await page.getByRole('button', { name: /tambah|add/i }).click()
  await expect(page.getByText(/PP-0001/)).toBeVisible({ timeout: 10000 })
  await page.getByRole('button', { name: /kirim versi|submit version/i }).click()
  await expect(page.getByText('submitted_for_review')).toBeVisible({ timeout: 10000 })
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)

  // Deliverables & QC page
  await page.goto(`/w/${wsId}/projects/${projId}/postproduction/deliverables`)
  await expect(page.getByRole('heading', { name: /deliverables/i })).toBeVisible({ timeout: 10000 })
  await page.getByLabel('Deliverable title').fill('DCP Master')
  await page.getByRole('button', { name: /tambah|add/i }).click()
  await expect(page.getByText(/DLV-0001/)).toBeVisible({ timeout: 10000 })
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
})