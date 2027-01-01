# Status Transitions Matrix

Endpoint: `POST /api/v1/workspaces/{workspace}/projects/{project}/transition`

| Dari Status | Tujuan Diizinkan | Catatan |
| --- | --- | --- |
| `draft` | `active`, `on_hold`, `cancelled` | Transisi awal setelah draf |
| `active` | `on_hold`, `completed`, `cancelled` | Operasional aktif |
| `on_hold` | `active`, `completed`, `cancelled` | Melanjutkan atau menyelesaikan |
| `completed` | `active` | Pembukaan kembali proyek selesai |
| `cancelled` | `draft`, `active` | Reaktivasi proyek dibatalkan |
| `archived` | *(tidak ada)* | Wajib melalui `/restore` |

Setiap transisi yang valid dieksekusi dalam transaksi database dengan `SELECT ... FOR UPDATE`, mencatat `project_status_histories` (`from_status`, `to_status`, `from_lifecycle_stage`, `to_lifecycle_stage`, `changed_by`, `reason`, `changed_at`), `audit_logs`, `activity_logs`, serta `outbox_events` (`project.status_changed`). Transisi tidak valid mengembalikan `409 Conflict`.
