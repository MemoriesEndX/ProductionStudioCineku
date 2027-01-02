# Engine Architecture & Ownership Boundaries

## Database Separation

- `cineku_studio` (owned by Laravel / `cineku_app`): workspaces, projects, assets, asset versions, original objects, storage quotas, processing requests, derived artifact registry, verified technical metadata, RBAC, and transactional outbox.
- `cineku_engine` (owned by Go / `cineku_engine_app`): `processed_events`, `processing_jobs`, `processing_job_attempts`, `processing_job_histories`, `processing_artifacts`, `media_metadata`, `engine_outbox_events`, `analytics_projection_checkpoints`, `project_metric_projections`, `dead_letter_records`, `schema_versions`.

Cross-database connections are denied at the PostgreSQL privilege layer. Go never reads or writes `cineku_studio`, and Laravel never directly modifies `cineku_engine` tables.

## Delivery Model

CineKU implements **at-least-once delivery with idempotent business effects** (never claiming exactly-once network delivery):

1. Laravel writes business state and `outbox_events` in one PostgreSQL transaction.
2. `cineku:outbox-publish` claims rows with `FOR UPDATE SKIP LOCKED` and publishes persistent messages to RabbitMQ using publisher confirms.
3. The Go worker consumes `engine.processing.requests`, validates the envelope and schema, records `processed_events`, and inserts `processing_jobs` atomically before acknowledging the broker delivery.
4. Background workers claim queued jobs via `FOR UPDATE SKIP LOCKED` with monotonic fencing tokens and periodic heartbeats.
5. Results are persisted atomically with `engine_outbox_events` and published to `cineku.engine.results`.
6. `cineku:results-consume` validates workspace/project/version/cancellation/quota and registers derived artifacts and metadata idempotently.

## RabbitMQ Topology

Durable exchanges: `cineku.studio.events` (topic), `cineku.processing.commands` (topic), `cineku.engine.results` (topic), `cineku.dlx` (direct).

Durable queues: `engine.processing.requests`, `engine.processing.retry` (15s TTL DLX loop), `engine.analytics.events`, `studio.processing.results`, `cineku.dlq`.
