# Phase 14 — Checkpoint 0: Phase 13.1 Acceptance Gap Closure

## Summary

Baseline branch: `main` (`a0a7dd75bfe840caf62df705c621ac9d0db57f17`, PR #13 merged).
Feature branch: `feat/phase-14-go-production-engine`.

## 2.1 MinIO Least-Privilege Identities

- **Finding:** `infrastructure/minio/cineku-app-policy.json` was documented in Phase 13.1, while local development `.env` still mapped `AWS_ACCESS_KEY_ID` to `MINIO_ROOT_USER`.
- **Actions taken:**
  - Extended `infrastructure/minio/cineku-app-policy.json` with read-only `s3:GetObject` on `arn:aws:s3:::cineku/derived/*` so Laravel can authorize and stream derived media artifacts while keeping bucket/policy/admin actions explicitly denied.
  - Added `infrastructure/minio/cineku-engine-policy.json` restricting the Go Production Engine identity to `s3:GetObject` on `cineku/workspaces/*`, `s3:GetObject`/`s3:PutObject`/`s3:DeleteObject` on `cineku/derived/*` and `cineku/engine-tmp/*`, and explicitly denying `s3:PutObject`/`s3:DeleteObject` on `cineku/workspaces/*` and `cineku/staging/*` plus all bucket/policy/admin operations.
  - Existing administrative credentials were NOT rotated and development objects were preserved.
  - Provisioning of dedicated MinIO users requires `mc` / MinIO admin API (not bundled in the minimal Alpine server image). Automated provisioning status and live enforcement against MinIO are tracked in `PHASE_14_ACCEPTANCE.md`.

## 2.2 Verified-Byte Promotion (TOCTOU Hardening)

- **Finding:** `AssetUploadService::finalize()` called `streamVerifyObject($verifyKey)` and then `copyObject($verifyKey, $object->object_key)` without conditional ETag matching, leaving a narrow TOCTOU window if a client replayed a staging presigned PUT URL between hashing and copying.
- **Fix:**
  - `AssetStorageService::streamVerifyObject()` now returns the exact `etag` from the `getObject` response that was streamed and SHA-256 hashed.
  - `AssetStorageService::copyObject()` now accepts `?string $ifMatchEtag = null` and passes `CopySourceIfMatch` to S3/MinIO.
  - `AssetUploadService::finalize()` passes `$verified['etag']`, catches `412 Precondition Failed` (marks session `failed`, releases quota, returns `409 Conflict`), and re-verifies the promoted finalized object with `streamVerifyObject($object->object_key)` before committing PostgreSQL state (deleting the finalized object on mismatch).
- **Test evidence:** `DigitalAssetSecurityAndRecoveryTest.php` — `it rejects concurrent staging overwrite between verification and promotion using CopySourceIfMatch` PASSED against real MinIO.

## 2.3 Failure Injection Evidence (`FI01`–`FI10`)

Split and expanded in `apps/api/tests/Feature/DigitalAssetSecurityAndRecoveryTest.php`:

- `FI01`: Staging upload succeeds, checksum mismatch fails finalization (`422`), session marked `failed`, quota released, zero ready versions.
- `FI02`: Repeated finalize after success is idempotent, returning the same `AssetVersion` with single committed quota charge.
- `FI03`: Byte size mismatch fails finalization (`422`), session marked `failed`, quota released.
- `FI04`: Magic-byte mismatch fails finalization (`415`), session marked `failed`, quota released.
- `FI05`: Missing finalized object detected by dry-run `GET /storage/reconciliation` without deleting PostgreSQL metadata.
- `FI06`–`FI07`: Active upload sessions and reservations remain unaffected by overlapping dry-run reconciliation.
- `FI08`: Unfinalized upload sessions never appear in ready assets listing.
- `FI09`–`FI10`: Abort and repeated abort release reservations exactly once.

Verification run: `DigitalAssetSecurityAndRecoveryTest.php` + `DigitalAssetTest.php` → **9 passed (137 assertions), 5.06s**.

## 2.4 Remaining Phase 13.1 Notes

- Full 59 concurrency scenarios, 56 Vitest tests, and 12 authenticated Playwright specs are preserved and will be re-run in the Phase 14 full regression gate.
- Existing workspace permission upgrade compatibility is maintained in `RoleTemplateSeeder` and `PermissionSeeder`.
- Isolated PostgreSQL/MinIO backup/restore procedures remain documented in `docs/database/BACKUP_RESTORE.md`.
- Visual QA screenshots and axe-core checks will be expanded in Phase 14 Checkpoint I.
