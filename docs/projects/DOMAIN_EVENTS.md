# Domain Events & Transactional Outbox

Seluruh event domain ditulis ke `outbox_events` (`status = 'pending'`, `schema_version = 1`) di dalam transaksi database yang sama dengan mutasi agregat:

- `project.created`
- `project.updated`
- `project.status_changed`
- `project.archived`
- `project.restored`
- `project.member_assigned`
- `project.member_removed`
- `project.milestone_completed`

Worker RabbitMQ dan konsumen analitik Go belum diimplementasikan pada Fase 5 (dijadwalkan di Fase 14).
