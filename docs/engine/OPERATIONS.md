# Operations & Recovery

## Health & Diagnostics

- `GET /health/live` — liveness probe (public only inside Docker network)
- `GET /health/ready` — readiness probe verifying `cineku_engine` connectivity
- `GET /version` — service name and version
- `GET /internal/v1/diagnostics` — protected by `X-Cineku-Internal-Token`; returns database readiness, FFmpeg/ffprobe versions, job counts by status, outbox backlog, and DLQ pending count.

## Default Limits

- Worker concurrency: 4 (configurable via `WORKER_CONCURRENCY`)
- Lease duration: 120s (`WORKER_LEASE_SECONDS`), heartbeat: 20s (`WORKER_HEARTBEAT_SECONDS`)
- Per-job timeout: 300s (`MEDIA_JOB_TIMEOUT_SECONDS`)
- Max input: 2 GiB, max output: 1 GiB, max stderr: 64 KiB, max ffprobe JSON: 4 MiB.

## Recovery

- Expired leases are automatically recovered every 15s via `Store::RecoverExpiredLeases()`.
- Abandoned `outbox_events` / `engine_outbox_events` claims expire after 60s and are re-claimed with `FOR UPDATE SKIP LOCKED`.
- Invalid/poison messages are recorded in `dead_letter_records` and rejected without infinite requeue loops. Manual inspection/replay preserves `event_id` for idempotency.
