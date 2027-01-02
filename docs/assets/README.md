# Phase 13 — Digital Asset Management, Secure Object Storage & Media Library

## Architecture Overview

- **Laravel (`apps/api`)** is authoritative for authentication, authorization, folder hierarchy, logical asset identity, immutable asset versions, upload session state, BIGINT storage quota accounting, streaming SHA-256 verification, lifecycle transitions, and signed access authorization.
- **MinIO** stores private object binaries only (bucket `cineku`, anonymous access denied with `403`, no public console, no extra host ports).
- **Nginx (`infrastructure/nginx/default.conf`)** is the single public gateway and proxies `location ^~ /cineku/` to `minio:9000` with `proxy_set_header Host $http_host;` and no path rewriting so AWS SigV4 signatures remain exact.
- **PostgreSQL 17** stores metadata, relationships, quotas, reservations, upload parts, lifecycle histories, purge requests, and transactional audit/outbox events. Large binaries are never stored in PostgreSQL.
- **Vue 3 (`apps/web`)** provides lazy-loaded asset library, detail/version, and storage settings pages with real byte-based XHR upload progress and cancellation.
- **Go production engine** (transcoding, proxy generation, FFmpeg/ffprobe, outbox publishing) remains strictly deferred to Phase 14.

## Database Model (`2027_01_11_000001_phase13_digital_assets.php`)

13 new tenant/project-scoped tables (`cineku_studio` catalog: **116 tables, 1,501 columns, 330 indexes**):

- `asset_folders` — project-scoped hierarchy, self-parent CHECK, `depth <= 12`, normalized active sibling partial unique index.
- `asset_objects` — immutable object keys (`workspaces/{ws}/projects/{project}/objects/{object_uuid}`), BIGINT byte sizes, SHA-256 verification status, honest `scan_status` (`not_scanned`).
- `assets` — logical identity, category CHECK (17 categories), lifecycle state CHECK, `is_sensitive` flag (`contract_document`), `current_version_id`.
- `asset_versions` — immutable finalized versions with `UNIQUE (workspace_id, project_id, asset_id, version_number)`.
- `workspace_storage_quotas` — BIGINT `quota_bytes`, `committed_bytes`, `reserved_bytes`, `is_unlimited`, CHECK `committed_bytes + reserved_bytes <= quota_bytes`.
- `storage_reservations` — per-session reservation settled exactly once (`reserved` → `committed` or `released`).
- `asset_upload_sessions` & `asset_upload_parts` — durable lifecycle (`initiated`, `uploading`, `uploaded`, `verifying`, `completed`, `failed`, `aborted`, `expired`), idempotency key + request fingerprint.
- `asset_tags` & `asset_tag_assignments`.
- `asset_links` — tenant/project-scoped links pinned to `asset_version_id` with `is_protected_reference`.
- `asset_lifecycle_histories` & `asset_purge_requests`.

## Permissions (55 total)

New Phase 13 permissions (preserving custom workspace roles via `if (! $role->wasRecentlyCreated) continue;`):

- `assets.view` (existing)
- `assets.upload`
- `assets.manage` (existing)
- `assets.download`
- `assets.archive`
- `assets.purge` (owner only by default — separate permanent purge authority)
- `storage.quotas.manage`

Sensitive category `contract_document` additionally requires `crew.contracts.view` and uses the authenticated streaming proxy for immediate revocation.

## Malware Scanning & Signed URL Limitations

- **Malware scanning:** No automated scanner is integrated in Phase 13. Files are honestly labeled `scan_status = 'not_scanned'` — never fabricated as clean/malware-free. Dangerous active formats (`.html`, `.svg`, `.js`, `.php`, executables, archives) are rejected by `AssetPolicyService`.
- **Signed URLs:** Non-sensitive downloads issue short-lived presigned GET URLs (`300s` default) which may remain usable until expiry. Sensitive assets use `/stream` authenticated proxy for immediate revocation.

## Quota Accounting (Binary IEC)

Formula: `available_bytes = quota_bytes - committed_bytes - reserved_bytes` (strictly BIGINT integers, formatted in UI as `B`, `KiB`, `MiB`, `GiB`, `TiB`).

- Archived/trashed assets continue consuming `committed_bytes` until physical purge is verified.
- Reconciliation (`GET /api/v1/workspaces/{workspace}/storage/reconciliation`) is **dry-run** and never deletes unknown objects automatically.

## Backup & Restore Coordination

PostgreSQL backups alone cannot recover media binaries. Backups must coordinate PostgreSQL dumps (`cineku_studio`) with MinIO bucket object snapshots. After restore, run storage reconciliation to detect missing objects or quota mismatches before resuming writes.

## Phase 13.1 Security Hardening

- **Staging-to-Final Object Immutability:** Forward migration `2027_01_11_000002_phase13_staging_object_keys.php` adds `staging_object_key`. All client presigned PUT and multipart URLs write exclusively to `staging/{ws}/{project}/{session}`. During `finalize()`, Laravel verifies the staging object via streaming SHA-256, promotes it server-side via `copyObject()` to the immutable key `workspaces/{ws}/projects/{project}/objects/{object_uuid}`, commits PostgreSQL state, and deletes the staging object. Replaying a client upload URL can never overwrite finalized bytes.
- **Least-Privilege IAM Policy:** Documented in `infrastructure/minio/cineku-app-policy.json` (scoped strictly to object/multipart operations under `cineku/workspaces/*` and `cineku/staging/*`, explicitly denying bucket/policy/admin actions).
- **Gateway Defense-in-Depth:** Nginx explicitly denies `location ^~ /minio/` with `HTTP 404` alongside private bucket denial on anonymous `/cineku/` requests (`HTTP 403`).
- **Sensitive Classification Lock:** `contract_document` assets require `crew.contracts.view`, download via authenticated streaming proxy (immediate revocation on subsequent requests), and cannot be downgraded to non-sensitive categories (`409 Conflict`).

## Verification Summary

- `DigitalAssetTest.php` — real MinIO single-part upload, real 2-part multipart upload (5 MiB + 1 KiB), SHA-256 verification, idempotency, Fixtures A–D, Range streaming, archive, purge, dry-run reconciliation.
- `DigitalAssetConcurrencyTest.php` — **16/16 independent multi-process PostgreSQL concurrency scenarios (`DAM01`–`DAM16`)**, total **59/59** across all phases.
- `phase13-digital-assets.spec.ts` — real browser → Nginx `/cineku/` → MinIO upload, preview, archive, storage quota, and `axe-core` critical check.
