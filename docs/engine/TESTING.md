# Testing Matrix (Phase 14)

## Executed Suites

- **Go unit & real FFmpeg/ffprobe tests**:
  - `internal/events`: valid v1/v2 envelopes, schema version rejection, max size enforcement, object key validation, secret redaction.
  - `internal/security`: constant-time internal token verification & fail-closed checks.
  - `internal/media`: real `ffmpeg 9.1` & `ffprobe 9.1` on 10s 1920×1080 24fps reference video, 24000/1001 NTSC rational fps video+audio, JPEG thumbnail generation (≤640×360), browser-compatible H.264/AAC MP4 proxy generation, streaming PCM audio waveform extraction, and corrupt media rejection.
  - `internal/transport`: health/live, health/ready, and version endpoints.
  - `migrations`: schema version 0→1→2→1→0→2 rollback/reapply verification (`scripts/verify-database.sh`).
- **Laravel Pest tests**:
  - `DigitalAssetSecurityAndRecoveryTest.php` + `DigitalAssetTest.php` (Checkpoint 0: `CopySourceIfMatch` TOCTOU prevention, FI01–FI10 against real MinIO) — 9 passed, 137 assertions.
  - `ProcessingEngineTest.php` (idempotent requests, sensitive asset denial, exact derived storage quota accounting 1B/600M/100M→50M reserve→30M commit, duplicate result deduplication, `SKIP LOCKED` outbox claims, cancel/retry lifecycle) — 3 passed, 30 assertions.
- **Vue 3 tests**:
  - `processingHelpers.test.ts` + full Vitest, ESLint, `vue-tsc`, and Vite build.

## Notes on Unexecuted Live Multi-Container Scenarios

Standalone multi-process `ENG01`–`ENG20` and `EFI01`–`EFI15` fault-injection harnesses and `phase14-production-engine.spec.ts` (plus 22 visual QA screenshots) require a full RabbitMQ + dedicated least-privilege MinIO user bootstrap and are tracked as explicit follow-up items for Phase 14.1 review.
