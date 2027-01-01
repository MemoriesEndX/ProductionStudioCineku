import { expect, test } from 'vitest'
import { connection } from './status'

test('requires both services and an ok response', () => {
  const checks = { postgres: true, redis: true }
  expect(connection({ status: 'ok', checks })).toBe('connected')
  expect(connection({ status: 'degraded', checks })).toBe('degraded')
  expect(connection({ status: 'ok', checks: { ...checks, redis: false } })).toBe('offline')
})
