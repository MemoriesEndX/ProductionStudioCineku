import { beforeEach, describe, expect, it, vi } from 'vitest'
import { createPinia, setActivePinia } from 'pinia'
import { useProjects } from './projects'
import { projectApi } from '../services/projectApi'

vi.mock('../services/projectApi', () => ({
  projectApi: {
    list: vi.fn(),
    get: vi.fn(),
    listTags: vi.fn(),
  },
}))

const storage = new Map<string, string>()

describe('useProjects store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    storage.clear()
    vi.stubGlobal('localStorage', {
      getItem: (k: string) => storage.get(k) ?? null,
      setItem: (k: string, v: string) => storage.set(k, v),
      removeItem: (k: string) => storage.delete(k),
      clear: () => storage.clear(),
    })
    vi.clearAllMocks()
  })

  it('persists view mode preference in localStorage', () => {
    const store = useProjects()
    expect(store.viewMode).toBe('grid')
    store.setViewMode('list')
    expect(store.viewMode).toBe('list')
    expect(localStorage.getItem('cineku:projects:view-mode')).toBe('list')
  })

  it('ignores stale responses when cleared during workspace switch', async () => {
    const store = useProjects()
    let resolvePending: (value: unknown) => void = () => {}
    vi.mocked(projectApi.list).mockReturnValueOnce(
      new Promise((resolve) => {
        resolvePending = resolve
      }) as never,
    )

    const promise = store.fetchList('ws-1')
    store.clear()
    resolvePending({
      data: [{ id: 'p-1', title: 'Stale Project' }],
      meta: { current_page: 1, last_page: 1, per_page: 12, total: 1 },
    })
    await promise

    expect(store.items).toEqual([])
    expect(store.meta.total).toBe(0)
  })
})
