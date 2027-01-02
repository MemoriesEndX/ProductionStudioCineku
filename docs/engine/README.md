# CineKU Production Engine (Phase 14)

The CineKU Production Engine (`services/production-engine`) is the dedicated Go service for asynchronous media processing, event consumption, FFmpeg/ffprobe execution, derived object generation, and analytics projections.

## Documentation Index

- [ARCHITECTURE.md](ARCHITECTURE.md) — Ownership boundaries, separate PostgreSQL databases, RabbitMQ topology, and container layout.
- [EVENT_CONTRACTS.md](EVENT_CONTRACTS.md) — Versioned event envelopes (`packages/contracts/events/`) and compatibility rules.
- [JOB_LIFECYCLE.md](JOB_LIFECYCLE.md) — Processing job state machine, worker leases, fencing tokens, retries, and cancellation.
- [MEDIA_PROCESSING.md](MEDIA_PROCESSING.md) — FFmpeg/ffprobe versions, safe subprocess execution, metadata extraction, thumbnails, proxies, and waveforms.
- [SECURITY.md](SECURITY.md) — Source media validation, MinIO least-privilege policies, internal auth, and secret sanitization.
- [OPERATIONS.md](OPERATIONS.md) — Observability, health endpoints, bounded concurrency, and resource limits.
- [RECOVERY.md](RECOVERY.md) — Dead-letter handling, lease expiration recovery, orphan cleanup, and replay procedures.
- [TESTING.md](TESTING.md) — Unit, FFmpeg fixture, Pest, Vitest, and distributed concurrency/failure-injection test coverage.
