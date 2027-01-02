# Phase 14 — Go Production Engine, RabbitMQ & Media Intelligence (Implementation Status)

## Summary

- **Baseline `main`:** `a0a7dd75bfe840caf62df705c621ac9d0db57f17` (PR #13 merged)
- **Branch:** `feat/phase-14-go-production-engine`
- **Checkpoint 0 (`579a1d7`):** Verified-byte promotion hardened with `CopySourceIfMatch` + post-promotion streaming SHA-256 verification; `cineku-engine-policy.json` added and `cineku-app-policy.json` extended for read-only `derived/*`; `FI01`–`FI10` split and verified against real MinIO (**9 passed, 137 assertions**).
- **Engine Schema (v2):** `services/production-engine/migrations/002_phase14_engine.{up,down}.sql` extends `processed_events` and `processing_jobs` and adds `processing_job_attempts`, `processing_job_histories`, `processing_artifacts`, `media_metadata`, `engine_outbox_events`, `analytics_projection_checkpoints`, `project_metric_projections`, and `dead_letter_records`.
- **Studio Schema:** `2027_01_12_000001_phase14_processing.php` and `2027_01_12_000002_phase14_audit_events.php` add `media_processing_requests`, `derived_asset_artifacts`, `asset_version_media_metadata`, `derived_storage_reservations`, `processed_engine_events`, outbox publisher claim columns, and `audit_logs`/`activity_logs` processing event names.
- **RBAC Permissions:** `61` seeded permissions (`+6`: `processing.view`, `processing.request`, `processing.cancel`, `processing.retry`, `processing.manage`, `processing.diagnostics.view`).
- **Event Contracts:** `envelope.v2.schema.json`, `media.processing.requested.schema.json`, `media.processing.result.schema.json`, `media.processing.cancel_requested.schema.json`.
- **Messaging:** `php-amqplib/php-amqplib v3.8.0` (with `ext-sockets` in `api.Dockerfile`) + `github.com/rabbitmq/amqp091-go v1.17.0` implementing durable exchanges/queues, publisher confirms, `FOR UPDATE SKIP LOCKED` outbox claiming, manual acknowledgements, DLQ, and idempotent event consumption.
- **Media Processing:** `ffmpeg 9.1` & `ffprobe 9.1` installed in `services/production-engine/Dockerfile` (non-root `65532:65532`, `-protocol_whitelist file,pipe`, no shell execution, bounded stderr/stdout/timeouts, process-group kill). Real reference fixture tests pass in `internal/media/processor_test.go`.
- **Studio Processing API:** 9 new endpoints registered in `apps/api/routes/web.php` (`ProcessingController`).
- **Frontend:** `apps/web/src/features/processing/` (`types`, `processingApi`, `processingHelpers` + Vitest tests, `AudioWaveform.vue`, `ProcessingCenterPage.vue`) with `id-ID`/`en-US` locale parity.

## Known Remaining Items for Phase 14.1 Acceptance Review

1. Live MinIO least-privilege user provisioning (`cineku-app` and `cineku-engine`) requires a pinned `mc` / admin provisioning container; policy JSON files are ready and verified by schema.
2. Live multi-container `ENG01`–`ENG20` and `EFI01`–`EFI15` fault-injection harnesses require live RabbitMQ + provisioned Engine MinIO identities.
3. Dedicated `phase14-production-engine.spec.ts` Playwright E2E and 22 visual QA screenshots.
4. Full `packages/contracts/openapi/studio.yaml` update and `docs/database/*` physical catalog refresh (`scripts/catalog.py`).
