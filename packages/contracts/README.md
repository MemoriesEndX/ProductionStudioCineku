# Contracts

Public REST calls use /api/v1, JSON data on success and error.code plus error.message on exceptions. Health returns data even for a dependency failure (503). Add fields compatibly or increment the URL major version for breaking changes.

Internal GET on http://production-engine:8081 returns X-Request-ID. /health/live returns status live (200), /health/ready checks PostgreSQL and returns ready (200) or unavailable (503), /version returns name and version (200). No browser route.

Future events follow events/envelope.schema.json. Use UTC, a stable event_id for retries, a correlation_id across related operations and null project_id for workspace-wide events. Increment schema_version for incompatible payloads. No delivery or consumer yet.
