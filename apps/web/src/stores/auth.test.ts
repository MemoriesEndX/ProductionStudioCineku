import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { ApiError, api, csrf } from '@/services/api'
import { useAuth, type Account } from './auth'
import { useWorkspace } from './workspace'

vi.mock('@/services/api', async (importOriginal) => {
  const actual = await importOriginal<typeof import('@/services/api')>()
  return {
    ...actual,
    csrf: vi.fn().mockResolvedValue(undefined),
    api: {
      get: vi.fn(),
      post: vi.fn(),
    },
  }
})

const sampleUser: Account = {
  id: 7,
  name: 'Sutradara',
  email: 'director@example.invalid',
  verified: true,
  workspace_id: '01950000-0000-7000-8000-000000000001',
  profile: { locale: 'id_ID', timezone: 'Asia/Jakarta', bio: null },
}

describe('auth store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('restores authenticated session and marks store ready', async () => {
    vi.mocked(api.get).mockResolvedValueOnce({ data: { data: sampleUser } })
    const auth = useAuth()

    await auth.restore()

    expect(api.get).toHaveBeenCalledWith('/auth/me')
    expect(auth.user).toEqual(sampleUser)
    expect(auth.ready).toBe(true)
  })

  it('clears user and workspace state when session restoration returns 401 or 419', async () => {
    const auth = useAuth()
    const workspace = useWorkspace()
    workspace.list = [{ id: 'w1', name: 'Studio', slug: 'studio' }]

    vi.mocked(api.get).mockRejectedValueOnce(new ApiError(401))
    await auth.restore()

    expect(auth.user).toBeNull()
    expect(auth.ready).toBe(true)
    expect(workspace.list).toEqual([])

    vi.mocked(api.get).mockRejectedValueOnce(new ApiError(419))
    await auth.restore()
    expect(auth.user).toBeNull()
    expect(auth.ready).toBe(true)
  })

  it('rethrows non-auth errors during restore', async () => {
    vi.mocked(api.get).mockRejectedValueOnce(new ApiError(503))
    const auth = useAuth()

    await expect(auth.restore()).rejects.toMatchObject({ status: 503 })
    expect(auth.ready).toBe(false)
  })

  it('initializes CSRF, clears stale workspace state, and sets user on login/register', async () => {
    const auth = useAuth()
    const workspace = useWorkspace()
    workspace.list = [{ id: 'stale', name: 'Stale', slug: 'stale' }]
    vi.mocked(api.post).mockResolvedValueOnce({ data: { data: sampleUser } })

    await auth.signIn('login', { email: sampleUser.email, password: 'secret-passphrase' })

    expect(csrf).toHaveBeenCalledTimes(1)
    expect(api.post).toHaveBeenCalledWith('/auth/login', {
      email: sampleUser.email,
      password: 'secret-passphrase',
    })
    expect(workspace.list).toEqual([])
    expect(auth.user).toEqual(sampleUser)
  })

  it('logs out and clears user and workspace state', async () => {
    const auth = useAuth()
    const workspace = useWorkspace()
    auth.user = sampleUser
    workspace.list = [{ id: 'w1', name: 'Studio', slug: 'studio' }]
    vi.mocked(api.post).mockResolvedValueOnce({ status: 204 })

    await auth.logout()

    expect(api.post).toHaveBeenCalledWith('/auth/logout')
    expect(auth.user).toBeNull()
    expect(workspace.current).toBeNull()
    expect(workspace.list).toEqual([])
  })
})
