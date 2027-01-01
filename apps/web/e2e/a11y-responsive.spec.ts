import { test, expect, type Page } from '@playwright/test'
import AxeBuilder from '@axe-core/playwright'
import { execFileSync } from 'node:child_process'
import { randomUUID } from 'node:crypto'

const mailHost = process.env.TEST_MAIL_HOST

const VIEWPORTS = [
  { name: 'mobile-360', width: 360, height: 800 },
  { name: 'mobile-390', width: 390, height: 844 },
  { name: 'tablet-768', width: 768, height: 1024 },
  { name: 'laptop-1024', width: 1024, height: 768 },
  { name: 'desktop-1440', width: 1440, height: 900 },
  { name: 'desktop-1920', width: 1920, height: 1080 },
] as const

async function assertNoHorizontalOverflow(page: Page, label: string) {
  const overflow = await page.evaluate(() => ({
    scrollWidth: document.documentElement.scrollWidth,
    innerWidth: window.innerWidth,
  }))
  expect(
    overflow.scrollWidth,
    `${label}: horizontal overflow ${overflow.scrollWidth} > ${overflow.innerWidth}`,
  ).toBeLessThanOrEqual(overflow.innerWidth + 1)
}

async function runAxe(page: Page, label: string) {
  const results = await new AxeBuilder({ page })
    .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'])
    .analyze()
  const summary = results.violations.map((v) => ({
    id: v.id,
    impact: v.impact,
    help: v.help,
    nodes: v.nodes.map((n) => n.target.join(' ')),
  }))
  expect(summary, `${label}: axe violations`).toEqual([])
}

async function setTheme(page: Page, theme: 'dark' | 'light') {
  const isDark = await page.locator('html').evaluate((el) => el.classList.contains('dark'))
  if ((theme === 'dark' && !isDark) || (theme === 'light' && isDark)) {
    await page.getByRole('button', { name: 'Toggle theme' }).click()
    await page.waitForTimeout(100)
  }
  if (theme === 'dark') {
    await expect(page.locator('html')).toHaveClass(/\bdark\b/)
  } else {
    await expect(page.locator('html')).not.toHaveClass(/\bdark\b/)
  }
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

test('public auth pages pass axe-core WCAG 2.2 AA and responsive checks across 6 viewports and both themes', async ({
  page,
}) => {
  test.setTimeout(90000)

  for (const route of ['/login', '/register']) {
    await page.goto(route)
    for (const theme of ['dark', 'light'] as const) {
      await setTheme(page, theme)
      for (const vp of VIEWPORTS) {
        await page.setViewportSize({ width: vp.width, height: vp.height })
        await assertNoHorizontalOverflow(page, `${route} ${theme} ${vp.name}`)
      }
      await page.setViewportSize({ width: 1440, height: 900 })
      await runAxe(page, `${route} ${theme} desktop`)
      await page.setViewportSize({ width: 360, height: 800 })
      await runAxe(page, `${route} ${theme} mobile-360`)
    }
  }

  // Keyboard check: skip link is reachable on first Tab
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/login')
  await expect(page.getByRole('heading', { name: 'Masuk ke CineKU' })).toBeVisible()
  await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur())
  await page.keyboard.press('Tab')
  await expect(page.locator('a.skip-link')).toBeFocused()
})

test('authenticated pages, dialogs, command palette, and mobile drawer pass axe-core and responsive checks', async ({
  page,
}) => {
  test.skip(!mailHost, 'Run scripts/auth-browser.sh for isolated backend fixtures')
  test.setTimeout(120000)

  const pass = 'CineKU testing ' + randomUUID()
  const email = `a11y-${randomUUID().slice(0, 8)}@example.invalid`

  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto('/register')
  await page.locator('[name="name"]').fill('A11y Sutradara')
  await page.locator('[name="email"]').fill(email)
  await page.locator('[name="password"]').fill(pass)
  await page.locator('[name="password_confirmation"]').fill(pass)
  await page.locator('form button[type="submit"]').first().click()
  await expect(page).toHaveURL(/verify-email$/)
  await page.goto(await emailLink(email, '/api/v1/auth/email/verify/'))
  await expect(page).toHaveURL(/onboarding$/)

  // Check onboarding
  await runAxe(page, '/onboarding dark')
  await setTheme(page, 'light')
  await runAxe(page, '/onboarding light')
  await setTheme(page, 'dark')

  // Create workspace
  await page.goto('/workspaces/new')
  await page.locator('[name="name"]').fill('A11y Studio')
  await page.locator('[name="slug"]').fill('a11y-studio')
  await page.locator('form button[type="submit"]').first().click()
  await expect(page.getByRole('heading', { name: 'A11y Studio' })).toBeVisible()

  const workspaceUrl = new URL(page.url()).pathname
  const routes = [
    workspaceUrl,
    `${workspaceUrl}/settings`,
    `${workspaceUrl}/settings/members`,
    `${workspaceUrl}/settings/invitations`,
    '/settings/profile',
    '/settings/appearance',
  ]

  for (const r of routes) {
    await page.goto(r)
    await expect(page.locator('main')).toBeVisible()
    for (const theme of ['dark', 'light'] as const) {
      await setTheme(page, theme)
      for (const vp of VIEWPORTS) {
        await page.setViewportSize({ width: vp.width, height: vp.height })
        await assertNoHorizontalOverflow(page, `${r} ${theme} ${vp.name}`)
      }
      await page.setViewportSize({ width: 1440, height: 900 })
      await runAxe(page, `${r} ${theme} desktop`)
      await page.setViewportSize({ width: 360, height: 800 })
      await runAxe(page, `${r} ${theme} mobile-360`)
    }
  }

  // Command palette keyboard & axe check
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto(workspaceUrl)
  await expect(page.getByRole('heading', { name: 'A11y Studio' })).toBeVisible()
  await page.keyboard.press('Control+k')
  await expect(page.getByRole('dialog')).toBeVisible()
  await runAxe(page, 'command-palette dark')
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toHaveCount(0)

  // Mobile navigation drawer keyboard (Escape & focus restoration) & axe check
  await page.setViewportSize({ width: 360, height: 800 })
  const openMenuBtn = page.getByRole('button', { name: 'Buka menu navigasi' })
  await openMenuBtn.click()
  await expect(page.getByRole('dialog')).toBeVisible()
  await runAxe(page, 'mobile-drawer dark')
  await page.keyboard.press('Escape')
  await expect(page.getByRole('dialog')).toHaveCount(0)
  await expect(openMenuBtn).toBeFocused()
})
