import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { api } from '@/services/api'
import { useWorkspace, type Workspace } from './workspace'

vi.mock('@/services/api', () => ({
  api: {
    get: vi.fn(),
    post: vi.fn(),
  },
}))

const sampleWorkspace: Workspace = {
  id: '01950000-0000-7000-8000-000000000010',
  name: 'Senja Pictures',
  slug: 'senja-pictures',
  owner: true,
  membership_id: '01950000-0000-7000-8000-000000000020',
  description: null,
  locale: 'id_ID',
  timezone: 'Asia/Jakarta',
  default_currency: 'IDR',
  permissions: ['workspace.view', 'workspace.update'],
  settings: { week_start: 1, allow_invitations: true },
}

describe('workspace store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.clearAllMocks()
  })

  it('loads accessible workspaces and switches active workspace', async () => {
    const store = useWorkspace()
    vi.mocked(api.get).mockResolvedValueOnce({
      data: { data: [{ id: sampleWorkspace.id, name: sampleWorkspace.name, slug: sampleWorkspace.slug }] },
    })
    await store.load()
    expect(store.list).toHaveLength(1)

    vi.mocked(api.post).mockResolvedValueOnce({ data: { data: sampleWorkspace } })
    await store.select(sampleWorkspace.id)

    expect(api.post).toHaveBeenCalledWith('/workspaces/' + sampleWorkspace.id + '/switch')
    expect(store.current).toEqual(sampleWorkspace)
  })

  it('discards stale responses if cleared while a request is in flight', async () => {
    const store = useWorkspace()
    let resolveSelect!: (value: unknown) => void
    vi.mocked(api.post).mockImplementationOnce(
      () =>
        new Promise((resolve) => {
          resolveSelect = resolve
        }),
    )

    const pending = store.select(sampleWorkspace.id)
    store.clear()
    resolveSelect({ data: { data: sampleWorkspace } })
    await pending

    expect(store.current).toBeNull()
    expect(store.list).toEqual([])
  })
})
