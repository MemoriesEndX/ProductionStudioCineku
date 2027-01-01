export interface Envelope<T> { data: T }
export interface Version { name: string; version: string }
export interface Health {
  status: 'ok' | 'degraded'
  checks: { postgres: boolean; redis: boolean }
}
