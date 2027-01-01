import { describe, expect, it } from 'vitest'
import type { Account } from '@/stores/auth'
import { destination, validateSecret } from './guard'

const verifiedUser: Account = {
  id: 1,
  name: 'Produser',
  email: 'produser@example.invalid',
  verified: true,
  workspace_id: null,
  profile: null,
}

const unverifiedUser: Account = { ...verifiedUser, verified: false }

describe('route guard destination', () => {
  it('allows guests on auth pages and redirects protected pages to /login', () => {
    expect(destination('/login', null)).toBe(true)
    expect(destination('/register', null)).toBe(true)
    expect(destination('/forgot-password', null)).toBe(true)
    expect(destination('/reset-password', null)).toBe(true)
    expect(destination('/workspaces', null)).toBe('/login')
    expect(destination('/settings/profile', null)).toBe('/login')
  })

  it('enforces email verification before accessing app routes', () => {
    expect(destination('/workspaces', unverifiedUser)).toBe('/verify-email')
    expect(destination('/login', unverifiedUser)).toBe('/verify-email')
    expect(destination('/verify-email', unverifiedUser)).toBe(true)
  })

  it('redirects verified users away from auth and verification pages', () => {
    expect(destination('/login', verifiedUser)).toBe('/workspaces')
    expect(destination('/verify-email', verifiedUser)).toBe('/workspaces')
    expect(destination('/workspaces', verifiedUser)).toBe(true)
    expect(destination('/w/abc/settings', verifiedUser)).toBe(true)
  })
})

describe('validateSecret', () => {
  it('rejects weak passwords and mismatched confirmations', () => {
    expect(validateSecret('short1', 'short1')).not.toBe('')
    expect(validateSecret('alllowercaseletters', 'alllowercaseletters')).not.toBe('')
    expect(validateSecret('123456789012', '123456789012')).not.toBe('')
    expect(validateSecret('CineKU2027Passphrase', 'Mismatch2027Passphrase')).not.toBe('')
    expect(validateSecret('CineKU2027Passphrase', 'CineKU2027Passphrase')).toBe('')
  })
})
