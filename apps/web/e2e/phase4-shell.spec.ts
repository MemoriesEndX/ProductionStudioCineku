import { test, expect, type Page } from '@playwright/test'
import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'
import { mkdirSync } from 'node:fs'
import path from 'node:path'

const mailHost = process.env.TEST_MAIL_HOST
const screenshotDir = process.env.SCREENSHOT_DIR || ''

async function capture(page: Page, name: string) {
  if (!screenshotDir) return
  mkdirSync(screenshotDir, { recursive: true })
  await page.screenshot({ path: path.join(screenshotDir, `${name}.png`), fullPage: false })
}

async function assertNoHorizontalOverflow(page: Page) {
  const overflow = await page.evaluate(
    () => document.documentElement.scrollWidth > window.innerWidth + 1,
  )
  expect(overflow).toBe(false)
}

async function assertBasicAccessibility(page: Page) {
  const checks = await page.evaluate(() => {
    const main = document.querySelector('main')
    const h1 = document.querySelector('h1, h2, h3')
    const skip = document.querySelector('a.skip-link')
    return {
      hasMain: Boolean(main),
      hasHeading: Boolean(h1),
      hasSkipLink: Boolean(skip),
      lang: document.documentElement.lang,
    }
  })
  expect(checks.hasMain).toBe(true)
  expect(checks.hasHeading).toBe(true)
  expect(checks.hasSkipLink).toBe(true)
  expect(['id-ID', 'en-US']).toContain(checks.lang)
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

test('public auth pages, design system showcase, theme, and mobile layout', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 900 })

  // Desktop login dark mode
  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Masuk ke CineKU' })).toBeVisible()
  await expect(page.locator('html')).toHaveClass(/\bdark\b/)
  await assertBasicAccessibility(page)
  await assertNoHorizontalOverflow(page)
  await capture(page, '01-desktop-login-dark')

  // Desktop login light mode
  await page.getByRole('button', { name: 'Toggle theme' }).click()
  await expect(page.locator('html')).not.toHaveClass(/\bdark\b/)
  await page.waitForTimeout(250)
  await capture(page, '02-desktop-login-light')

  // Switch back to dark
  await page.getByRole('button', { name: 'Toggle theme' }).click()
  await expect(page.locator('html')).toHaveClass(/\bdark\b/)

  // Registration page
  await page.goto('/register')
  await expect(page.getByRole('heading', { name: 'Buat akun studio' })).toBeVisible()
  await assertBasicAccessibility(page)
  await assertNoHorizontalOverflow(page)
  await capture(page, '03-desktop-register')

  // Mobile login
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Masuk ke CineKU' })).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await capture(page, '13-mobile-login')

  // Component showcase (dev only)
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/dev/design-system')
  await expect(page.getByRole('heading', { name: 'CineKU Cinematic Design System' })).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await capture(page, '16-component-showcase')
})

test('authenticated application shell, navigation, command palette, settings, and visual QA', async ({
  page,
}) => {
  test.skip(!mailHost, 'Run scripts/auth-browser.sh for isolated backend fixtures')
  test.setTimeout(90000)

  const pass = 'CineKU testing ' + randomUUID()
  const email = `shell-${randomUUID().slice(0, 8)}@example.invalid`

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/register')
  await page.locator('[name="name"]').fill('Sutradara QA')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(pass)
  await page.locator('[name="password_confirmation"]').fill(pass)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/verify-email$/)

  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/onboarding$/)
  await assertBasicAccessibility(page)
  await capture(page, '04-workspace-onboarding')

  // Create workspace
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('Senja Studio')
  await page.locator('[name="slug"]').fill('senja-studio')
  await page.locator('form button[type="submit"]').first().click()
  await expect(page.getByRole('heading', { name: 'Senja Studio' })).toBeVisible()

  // Workspace overview dark & light
  await assertBasicAccessibility(page)
  await assertNoHorizontalOverflow(page)
  await capture(page, '05-workspace-overview-dark')

  await page.getByRole('button', { name: 'Toggle theme' }).click()
  await expect(page.locator('html')).not.toHaveClass(/\bdark\b/)
  await page.waitForTimeout(250)
  await capture(page, '06-workspace-overview-light')
  await page.getByRole('button', { name: 'Toggle theme' }).click()

  // Sidebar collapse persistence
  await page.getByRole('button', { name: 'Ciutkan sidebar' }).click()
  await capture(page, '12-collapsed-sidebar')
  await page.reload()
  await expect(page.getByRole('button', { name: 'Lebarkan sidebar' })).toBeVisible()
  await page.getByRole('button', { name: 'Lebarkan sidebar' }).click()

  // Command palette (Ctrl+K)
  await page.keyboard.press('Control+k')
  await expect(page.getByRole('dialog')).toBeVisible()
  await capture(page, '11-command-palette')
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toHaveCount(0)

  // Workspace settings
  await page.getByRole('link', { name: 'Pengaturan Workspace' }).first().click()
  await expect(page.getByRole('heading', { name: 'Pengaturan Workspace' })).toBeVisible()
  await capture(page, '07-workspace-settings')

  // Members
  await page.getByRole('link', { name: 'Anggota', exact: true }).first().click()
  await expect(page.getByRole('heading', { name: 'Anggota' })).toBeVisible()
  await capture(page, '08-member-management')

  // Invitations
  await page.getByRole('link', { name: 'Undangan', exact: true }).first().click()
  await expect(page.getByRole('heading', { name: 'Undangan', exact: true })).toBeVisible()
  await capture(page, '09-invitation-management')

  // Profile settings
  await page.goto('/settings/profile')
  await expect(page.getByRole('heading', { name: 'Profil akun' })).toBeVisible()
  await capture(page, '10-profile-settings')

  // Appearance settings
  await page.goto('/settings/appearance')
  await expect(page.getByRole('heading', { name: 'Pengaturan tampilan' })).toBeVisible()

  // Mobile overview & navigation drawer
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto('/workspaces')
  await page.getByRole('link', { name: /Senja Studio/ }).click()
  await expect(page.getByRole('heading', { name: 'Senja Studio' })).toBeVisible()
  await assertNoHorizontalOverflow(page)
  await capture(page, '14-mobile-workspace-overview')

  await page.getByRole('button', { name: 'Buka menu navigasi' }).click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await capture(page, '15-mobile-navigation')
  await page.getByRole('button', { name: 'Tutup' }).click()
})
