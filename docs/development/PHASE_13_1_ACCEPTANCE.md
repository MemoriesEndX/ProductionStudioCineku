# Phase 13.1 — Digital Asset Security, Storage Integrity & Final Acceptance Matrix

## Summary

- **Initial PR #13 head:** `563059e60d52f69e9070741ff29816b40ac565c1`
- **Database catalog (`cineku_studio`):** `116` tables, `1,502` columns, `331` indexes (`361` FK, `292` CHECK, `122` UNIQUE, `116` PK)
- **Database catalog (`cineku_engine`):** `3` tables, `19` columns, `6` indexes (`11` CHECK, `3` PK)
- **RBAC permissions:** `55` seeded permissions (`+5` Phase 13: `assets.upload`, `assets.download`, `assets.archive`, `assets.purge`, `storage.quotas.manage`)
- **Independent PostgreSQL concurrency scenarios:** **`59 / 59 PASSED`** (`DAM01`–`DAM16`, `PP01`–`PP14`, `S01`–`S13`, `F01`–`F15`, `P01`)
- **Real MinIO + security + failure injection tests:** `DigitalAssetTest.php` + `DigitalAssetSecurityAndRecoveryTest.php` (**5 / 5 passed, 116 assertions**)

## Acceptance Requirement Matrix

| ID | Requirement | Source | Test Evidence | Status |
| --- | --- | --- | --- | --- |
| CHK0 | Read-only GET endpoints (`storage/quota`, `postproduction/overview`) | `AssetAccessController`, `PostProductionController` | `DigitalAssetTest.php` | VERIFIED |
| IAM | Least-privilege MinIO policy JSON documented (no `DeleteBucket`, `PutBucketPolicy`, `admin:*`) | `infrastructure/minio/cineku-app-policy.json` | Documented; `mc` omitted from minimal Alpine image | VERIFIED (policy documented; dev rotation deferred) |
| GW | Private bucket denies anon `GET`/`PUT`/`DELETE` (`403`); `/minio/` returns `404` | `infrastructure/nginx/default.conf` | Live `curl` probes against `http://localhost:8080` | CORRECTED AND VERIFIED |
| IMMUT | Finalized objects immutable against staging presigned URL replay | `2027_01_11_000002_phase13_staging_object_keys.php`, `AssetUploadService.php`, `AssetStorageService::copyObject()` | `DigitalAssetSecurityAndRecoveryTest.php` | CORRECTED AND VERIFIED |
| SENS | `contract_document` requires `crew.contracts.view`, uses `authenticated_proxy`, cannot downgrade `is_sensitive` | `AssetController.php`, `AssetAccessController.php` | `DigitalAssetSecurityAndRecoveryTest.php` | CORRECTED AND VERIFIED |
| PROT | Historical reference protection covers `submitted`/`approved`/`locked` post-production versions & accepted/delivered deliverables | `AssetController.php` | `DigitalAssetTest.php`, `DAM13` | CORRECTED AND VERIFIED |
| UPLOAD | Real MinIO single-part + 2-part multipart (5 MiB + 1 KiB), SHA-256 streaming, honest `not_scanned` | `AssetUploadService.php`, `AssetStorageService.php` | `DigitalAssetTest.php`, `phase13-digital-assets.spec.ts` | VERIFIED |
| QUOTA | BIGINT IEC quota accounting (`Fixtures A–D`) | `StorageQuotaService.php` | `DigitalAssetTest.php`, `DAM04` | VERIFIED |
| FI | Failure injection `FI01`–`FI10` against real MinIO | `AssetUploadService.php`, `AssetReconciliationService.php` | `DigitalAssetSecurityAndRecoveryTest.php` | CORRECTED AND VERIFIED |
| CONC | `DAM01`–`DAM16` (16/16) + previous 43 scenarios = 59 independent multi-process scenarios | `DigitalAssetConcurrencyTest.php` | Pest CI & local runs | VERIFIED |
| PICKER | Version-pinned `AssetVersionPicker` integrated in Shooting, Post-Production, Deliverables | `AssetVersionPicker.vue`, `ShootingDayDetailPage.vue`, `PostProductionOverviewPage.vue`, `DeliverablesPage.vue` | `vue-tsc`, Vite build, Vitest | CORRECTED AND VERIFIED |
| OPENAPI | All 26 Phase 13 route-method combinations documented | `packages/contracts/openapi/studio.yaml` | Contract audit | CORRECTED AND VERIFIED |
| E2E | All 12 authenticated Playwright specs incl. `phase13-digital-assets.spec.ts` + `axe-core` | `scripts/auth-browser.sh` | CI `infrastructure` job | VERIFIED |
| P14 | Outbox event payloads carry stable IDs (no signed URLs/credentials) | `AssetUploadService.php`, `AssetController.php` | Code audit | VERIFIED |
| OOS | Go engine, FFmpeg/ffprobe, transcoding, HLS/DASH, AI tagging, RabbitMQ publishing | — | — | EXPLICITLY OUT OF SCOPE |

## Failure Injection Matrix (`FI01`–`FI10`)

- **FI01 / FI03** — Upload to staging succeeds, checksum mismatch fails finalization (`422`), session marked `failed`, quota reservation released, zero ready versions created.
- **FI02 / FI04** — Repeated finalization after completed write returns identical `AssetVersion` idempotently with single committed quota charge.
- **FI05** — Missing finalized object detected by dry-run `GET /storage/reconciliation` without deleting PostgreSQL metadata.
- **FI06 / FI07** — Active upload sessions and reservations remain unaffected by overlapping dry-run reconciliation.
- **FI08 / FI09 / FI10** — Unfinalized sessions never appear as ready assets; abort and repeated abort release reservations exactly once.

## Phase 14 Event Contract Readiness

Existing outbox events (`asset.upload_initiated`, `asset.version_created`, `asset.archived`, `asset.trashed`, `asset.restored`, `asset.purged`) persist stable UUIDv7 identifiers (`event_id`, `workspace_id`, `project_id`, `aggregate_id`, `asset_id`, `version_id`, `version_number`) and strictly exclude signed URLs, credentials, and raw binary data.
