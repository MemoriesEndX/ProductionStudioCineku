import { test, expect } from '@playwright/test'

test('gateway denies private files and protects broadcasting', async ({ request }) => {
  for (const path of ['/.env', '/.git/config', '/.env.local', '/api/.env']) {
    expect((await request.get(path)).status()).toBe(404)
  }
  const response = await request.get('/broadcasting/auth', {
    headers: { Accept: 'application/json' },
  })
  expect(response.status()).toBe(401)
  expect(await response.json()).toEqual({ error: { code: 'HTTP_401', message: 'Unauthorized' } })
})

test('gateway renders the live version and dependency status', async ({ page, request }) => {
  const response = await request.get('/api/v1/version')
  expect(response.ok()).toBeTruthy()
  const { data } = await response.json()
  await page.goto('/')
  await expect(page.getByTestId('api')).toHaveText('Terhubung')
  await expect(page.getByTestId('version')).toHaveText(data.version)
  await page.goto('/missing')
  await expect(page.getByRole('heading')).toContainText('404')
})

test('unreachable API never shows connected', async ({ page }) => {
  await page.route('**/api/v1/health', route => route.abort())
  await page.goto('/')
  await expect(page.getByTestId('api')).toHaveText('Tidak terhubung')
})

test('language switch and persisted theme work through the gateway', async ({ page }) => {
  await page.goto('/')
  const root = page.locator('html')
  await expect(root).toHaveAttribute('lang', 'id-ID')
  await expect(page.getByRole('heading')).toHaveText('Status sistem')
  await page.getByRole('button', { name: 'EN', exact: true }).click()
  await expect(root).toHaveAttribute('lang', 'en-US')
  await expect(page.getByRole('heading')).toHaveText('System status')
  await expect(page.getByTestId('api')).toHaveText('Connected')
  await page.getByRole('button', { name: 'Toggle theme' }).click()
  await expect(root).not.toHaveClass(/\bdark\b/)
  await page.reload()
  await expect(page.getByRole('heading')).toBeVisible()
  await expect(root).not.toHaveClass(/\bdark\b/)
})
