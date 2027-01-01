import { describe, expect, it } from 'vitest'
import { getVisibleNavigation } from './navigation'

describe('navigation registry', () => {
  it('hides workspace-scoped items when no workspace is active', () => {
    const groups = getVisibleNavigation({
      workspaceId: undefined,
      can: () => true,
      includePlanned: true,
    })
    const ids = groups.flatMap((g) => g.items.map((i) => i.id))
    expect(ids).toContain('profile')
    expect(ids).toContain('appearance')
    expect(ids).not.toContain('overview')
    expect(ids).not.toContain('members')
  })

  it('filters workspace settings, members, and invitations by permission', () => {
    const viewerGroups = getVisibleNavigation({
      workspaceId: 'ws-1',
      can: () => false,
      includePlanned: false,
    })
    const viewerIds = viewerGroups.flatMap((g) => g.items.map((i) => i.id))
    expect(viewerIds).toContain('overview')
    expect(viewerIds).not.toContain('workspace-settings')
    expect(viewerIds).not.toContain('members')
    expect(viewerIds).not.toContain('invitations')

    const adminGroups = getVisibleNavigation({
      workspaceId: 'ws-1',
      can: (p) => ['workspace.update', 'workspace.members.manage'].includes(p),
      includePlanned: false,
    })
    const adminIds = adminGroups.flatMap((g) => g.items.map((i) => i.id))
    expect(adminIds).toContain('workspace-settings')
    expect(adminIds).toContain('members')
    expect(adminIds).toContain('invitations')
  })

  it('marks future modules as planned without target routes', () => {
    const groups = getVisibleNavigation({
      workspaceId: 'ws-1',
      can: () => true,
      includePlanned: true,
    })
    const planned = groups.flatMap((g) => g.items).filter((i) => i.planned)
    expect(planned.length).toBeGreaterThan(0)
    for (const item of planned) {
      expect(item.to).toBeUndefined()
      expect(item.plannedPhase).toBeTruthy()
    }
  })
})
