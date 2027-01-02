# Engine Security Controls

- **Source eligibility**: Only active, verified asset versions with valid SHA-256 checksums are processed. `contract_document` and `is_sensitive = true` assets are denied (`403`).
- **Storage least privilege**:
  - `infrastructure/minio/cineku-app-policy.json`: Laravel app read/write `workspaces/*` & `staging/*`, read-only `derived/*`, explicit Deny for bucket/admin actions.
  - `infrastructure/minio/cineku-engine-policy.json`: Engine read-only `workspaces/*`, read/write/delete `derived/*` & `engine-tmp/*`, explicit Deny for original/staging mutations and bucket/admin actions.
- **Verified-byte promotion**: Conditional S3 `CopySourceIfMatch` + post-promotion streaming SHA-256 verification prevent TOCTOU staging overwrites.
- **Internal service auth**: Constant-time token comparison (`crypto/subtle`) on `/internal/v1/*` endpoints.
- **Error sanitization**: Signed URL query tokens (`X-Amz-Signature=...`) are redacted before logging or persisting.
- **No editorial side effects**: Technical processing completion never approves takes/versions, sets picture lock, passes manual QC, delivers files, or mutates financial state.
