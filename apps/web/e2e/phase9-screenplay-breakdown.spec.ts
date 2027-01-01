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

test('Phase 9 screenplay, Fountain import, stripboard, breakdown, and shot list', async ({ page }) => {
  test.skip(!mailHost, 'Run via scripts/auth-browser.sh with isolated Mailpit')
  test.setTimeout(120000)

  const email = `p9-${randomUUID().slice(0, 8)}@example.invalid`
  const password = 'CinekuPhase9Passphrase!'

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Rina Naskah')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(password)
  await page.locator('[name="password_confirmation"]').fill(password)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/verify-email/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/\/onboarding/)

  const wsSlug = `studio-p9-${randomUUID().slice(0, 6)}`
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Studio Phase 9')
  await page.locator('[name="slug"]').fill(wsSlug)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/\/w\/[0-9a-f-]+$/)
  const wsId = page.url().split('/w/')[1]

  await page.goto(`/w/${wsId}/projects/new`)
  await page.locator('input#project-title').fill('Layar Naskah')
  await page.locator('select#project-type').selectOption('short_film')
  await page.getByRole('button', { name: 'Buat Proyek' }).click()
  await expect(page).toHaveURL(new RegExp(`/w/${wsId}/projects/[0-9a-f-]+$`))
  const projId = page.url().match(/\/projects\/([0-9a-f-]+)/)![1]

  // Screenplays
  await page.goto(`/w/${wsId}/projects/${projId}/screenplays`)
  await expect(page.getByRole('heading', { name: /naskah proyek|project screenplays/i })).toBeVisible()
  await page.locator('input').nth(0).fill('Senja di Braga')
  await page.getByRole('button', { name: /^tambah$|^add$/i }).click()
  await expect(page.getByText('Senja di Braga')).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p9-01-screenplays-dark')

  // Import Fountain screenplay
  await page.getByRole('button', { name: /impor fountain|import fountain/i }).click()
  await page.locator('textarea').fill('INT. WARUNG KOPI - PAGI #1#\nRina menatap kopi panas.\n\nEXT. JALAN BRAGA - SORE #2#\nHujan turun pelan.')
  await page.getByRole('button', { name: /pratinjau|preview/i }).click()
  await expect(page.getByText('Total: 2')).toBeVisible()
  await capture(page, 'p9-02-import-preview')
  await page.getByRole('button', { name: /terapkan impor|apply import/i }).click()
  await expect(page.getByText('2 Adegan')).toBeVisible()

  // Scene Stripboard
  await page.goto(`/w/${wsId}/projects/${projId}/scenes`)
  await expect(page.getByText('INT. WARUNG KOPI - PAGI')).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p9-03-scene-stripboard')

  // Breakdown
  await page.goto(`/w/${wsId}/projects/${projId}/breakdown`)
  await expect(page.getByRole('heading', { name: /bedah naskah|script breakdown/i })).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p9-04-breakdown')

  // Shot List
  await page.goto(`/w/${wsId}/projects/${projId}/shots`)
  await expect(page.getByRole('heading', { name: /daftar shot|shot list/i })).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await assertAxeClean(page)
  await capture(page, 'p9-05-shot-list')
})
