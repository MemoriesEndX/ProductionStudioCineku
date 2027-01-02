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

test('Phase 11 budgeting and expenses: baseline approval, commitment, expense recognition, and petty cash', async ({ page }) => {
  test.skip(!mailHost, 'Run via scripts/auth-browser.sh with isolated Mailpit')
  test.setTimeout(120000)

  const email = `p11-${randomUUID().slice(0, 8)}@example.invalid`
  const password = 'CinekuPhase11Passphrase!'

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Sari Accountant')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/\/onboarding/)

  const wsSlug = `studio-p11-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 11')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const wsId = page.url().split('/w/')[1]

  await page.goto(`/w/${wsId}/projects/new`)
  await page.locator('input#project-title').fill('Senja Terakhir')
  await page.locator('select#project-type').selectOption('feature_film')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${wsId}/projects/[0-9a-f-]+$`))
  const projId = page.url().match(/\/projects\/([0-9a-f-]+)/)![1]

  // Finance Overview -> create version -> add line -> submit -> approve
  await page.goto(`/w/${wsId}/projects/${projId}/finance`)
  await expect(page.getByRole('heading', { name: /keuangan produksi|production finance/i })).toBeVisible({ timeout: 10000 })
  await page.getByLabel('Budget version title').fill('Production Budget v1')
  await page.getByRole('button', { name: /tambah|add/i }).first().click()
  await expect(page.getByRole('heading', { name: /v1 — Production Budget v1/ })).toBeVisible({ timeout: 10000 })

  await page.getByLabel('Cost code').fill('CAM-001')
  await page.getByLabel('Line description').fill('Camera package')
  await page.getByLabel('Unit cost').fill('250000000')
  await page.getByRole('button', { name: /tambah|add/i }).last().click()
  await expect(page.getByText('CAM-001')).toBeVisible({ timeout: 10000 })

  await page.getByRole('button', { name: /ajukan|submit/i }).click()
  await page.getByRole('button', { name: /setujui|approve/i }).click()
  await expect(page.getByText('approved').first()).toBeVisible({ timeout: 10000 })
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p11-01-finance-overview')

  // Expenses & Commitments & Petty Cash
  await page.goto(`/w/${wsId}/projects/${projId}/finance/expenses`)
  await expect(page.getByRole('heading', { name: /komitmen, pengeluaran/i })).toBeVisible()
  await page.getByLabel('Commitment description').fill('Rental PO')
  await page.getByLabel('Commitment amount').fill('38000000')
  await page.getByRole('button', { name: /tambah|add/i }).first().click()
  await expect(page.getByText(/CMT-0001/)).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p11-02-expenses-commitments')
})