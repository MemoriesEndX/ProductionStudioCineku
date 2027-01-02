# Processing Job Lifecycle

## States

- `queued` (or legacy `pending`)
- `running`
- `retry_scheduled`
- `succeeded` (or legacy `completed`)
- `failed`
- `cancellation_requested`
- `cancelled`

## Worker Leases & Fencing

- Atomic claiming uses `FOR UPDATE SKIP LOCKED` and increments `fencing_token` monotonically.
- Active workers renew `lease_expires_at` via heartbeat guarded by `id + lease_owner + fencing_token`.
- A stale worker that loses its lease receives `ErrLeaseLost` and cannot commit an authoritative result; any uploaded derived object is cleaned up.
- Expired leases are recovered safely by `Store::RecoverExpiredLeases()` to `retry_scheduled`, `failed`, or `cancelled`.

## Retries & Cancellation

- Transient errors (`storage_error`, `lease_expired`, `timeout`, `database_error`, `broker_error`) schedule retries with bounded exponential backoff + jitter up to `max_attempts`.
- Permanent errors (`unsupported_media`, `corrupt_media`, `checksum_mismatch`, `forbidden_source`, `resource_limit`, `invalid_profile`) transition directly to `failed`.
- Cancellation of `queued`/`retry_scheduled` jobs transitions directly to `cancelled` and releases quota reservations; `running` jobs transition to `cancellation_requested`, which terminates the FFmpeg process group on the next heartbeat.
