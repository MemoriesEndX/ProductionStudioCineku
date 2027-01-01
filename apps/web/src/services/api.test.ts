import { describe, expect, it, vi } from 'vitest'
import { ApiError, api, extractFieldErrors, problem } from './api'

describe('api error and session expiration handling', () => {
  it('maps HTTP statuses and validation field errors to user messages', () => {
    expect(problem(new ApiError(422, { email: ['Email sudah terdaftar.'] }))).toBe(
      'Email sudah terdaftar.',
    )
    expect(problem(new ApiError(401))).toBe('Silakan masuk kembali.')
    expect(problem(new ApiError(403))).toBe('Akses ditolak. Periksa izin atau kata sandi.')
    expect(problem(new ApiError(419))).toBe('Sesi kedaluwarsa. Muat ulang halaman.')
    expect(problem(new ApiError(429))).toBe('Terlalu banyak permintaan. Coba lagi nanti.')
    expect(problem(new Error('network'))).toBe('Layanan tidak tersedia. Coba lagi.')
    expect(problem(new ApiError(403), 'en-US')).toBe(
      'Access denied. Check your permissions or password.',
    )
    expect(extractFieldErrors(new ApiError(422, { email: ['Invalid email'], name: ['Required'] }))).toEqual({
      email: 'Invalid email',
      name: 'Required',
    })
  })

  it('dispatches session-expired on 401/419 except for /auth/me', async () => {
    const events: string[] = []
    const origWindow = globalThis.window
    globalThis.window = {
      dispatchEvent: (e: Event) => {
        events.push(e.type)
        return true
      },
    } as unknown as Window & typeof globalThis

    const handler = (
      api.interceptors.response as unknown as {
        handlers: Array<{ rejected: (err: unknown) => Promise<never> }>
      }
    ).handlers[0].rejected

    await expect(
      handler({ response: { status: 401, data: {} }, config: { url: '/auth/me' } }),
    ).rejects.toBeInstanceOf(ApiError)
    expect(events).toEqual([])

    await expect(
      handler({ response: { status: 401, data: {} }, config: { url: '/workspaces' } }),
    ).rejects.toBeInstanceOf(ApiError)
    await expect(
      handler({ response: { status: 419, data: {} }, config: { url: '/auth/logout' } }),
    ).rejects.toBeInstanceOf(ApiError)
    expect(events).toEqual(['session-expired', 'session-expired'])

    vi.restoreAllMocks()
    globalThis.window = origWindow
  })
})
