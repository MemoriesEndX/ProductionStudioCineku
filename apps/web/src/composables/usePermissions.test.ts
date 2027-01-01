import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it } from 'vitest'
import { usePermissions } from './usePermissions'
import { useWorkspace } from '@/stores/workspace'

describe('usePermissions', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('returns false when no workspace is selected', () => {
    const { can, canAny, canAll } = usePermissions()
    expect(can('workspace.view')).toBe(false)
    expect(canAny('workspace.view', 'workspace.update')).toBe(false)
    expect(canAll('workspace.view')).toBe(false)
  })

  it('evaluates single, any, and all permissions from active workspace', () => {
    const workspace = useWorkspace()
    workspace.current = {
      id: 'w1',
      name: 'Studio',
      slug: 'studio',
      owner: false,
      membership_id: 'm1',
      description: null,
      locale: 'id_ID',
      timezone: 'Asia/Jakarta',
      default_currency: 'IDR',
      permissions: ['workspace.view', 'projects.view'],
      settings: { week_start: 1, allow_invitations: true },
    }

    const { can, canAny, canAll } = usePermissions()
    expect(can('workspace.view')).toBe(true)
    expect(can('workspace.update')).toBe(false)
    expect(canAny('workspace.update', 'projects.view')).toBe(true)
    expect(canAny('workspace.update', 'workspace.roles.manage')).toBe(false)
    expect(canAll('workspace.view', 'projects.view')).toBe(true)
    expect(canAll('workspace.view', 'workspace.update')).toBe(false)
  })
})
