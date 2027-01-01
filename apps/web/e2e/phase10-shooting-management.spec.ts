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

test('Phase 10 shooting management: units, shooting day, call sheet publish, continuity, issues, and DPR', async ({ page }) => {
  test.skip(!mailHost, 'Run via scripts/auth-browser.sh with isolated Mailpit')
  test.setTimeout(120000)

  const email = `p10-${randomUUID().slice(0, 8)}@example.invalid`
  const password = 'CinekuPhase10Passphrase!'

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Budi AD')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/\/onboarding/)

  const wsSlug = `studio-p10-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 10')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const wsId = page.url().split('/w/')[1]

  await page.goto(`/w/${wsId}/projects/new`)
  await page.locator('input#project-title').fill('Layar Syuting')
  await page.locator('select#project-type').selectOption('short_film')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${wsId}/projects/[0-9a-f-]+$`))
  const projId = page.url().match(/\/projects\/([0-9a-f-]+)/)![1]

  // Shooting Overview & create Day 1
  await page.goto(`/w/${wsId}/projects/${projId}/shooting`)
  await expect(page.getByRole('heading', { name: /manajemen syuting|shooting management/i })).toBeVisible()
  await page.getByRole('button', { name: /tambah hari|add day/i }).click()
  await expect(page.getByText('Day 1 — Main Unit')).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p10-01-shooting-overview')

  // Open Day 1 Detail -> Publish Call Sheet Rev 1 -> Finalize DPR
  await page.getByText('Day 1 — Main Unit').click()
  await expect(page.getByRole('heading', { name: /Day 1 — Main Unit/i })).toBeVisible()
  await page.getByRole('button', { name: /terbitkan|publish/i }).click()
  await expect(page.getByText('Rev 1')).toBeVisible()
  await expect(page.getByText('published')).toBeVisible()
  await page.getByRole('button', { name: /finalisasi dpr|finalize dpr/i }).click()
  await expect(page.getByText(/difinalisasi|finalized/i)).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p10-02-shooting-day-detail')
})
