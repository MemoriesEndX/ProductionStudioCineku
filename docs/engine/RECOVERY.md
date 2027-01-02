# Recovery Procedures

1. **Expired Worker Leases**: Handled automatically by `RecoverExpiredLeases()` every 15s. Running attempts are marked `lease_lost` and either scheduled for retry or marked terminal `failed`/`cancelled`.
2. **Stuck Outbox Events**: Claims with `status='publishing'` and `claim_expires_at < now()` are automatically eligible for re-claim by `cineku:outbox-publish` or Go's outbox publisher loop.
3. **Dead-Letter Queue (`cineku.dlq` / `dead_letter_records`)**: Inspect `reason_code` and `sanitized_envelope` before replaying. Fix the underlying schema or data defect first; replay preserves `event_id` so downstream consumers remain idempotent.
4. **Derived Storage Reconciliation**: Unregistered `derived/*` objects from stale workers are cleaned up on `ErrLeaseLost`; residual objects can be audited against `derived_asset_artifacts`.
