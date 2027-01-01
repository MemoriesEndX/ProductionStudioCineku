# Matriks Otorisasi & RBAC Kru (Fase 6)

Total izin sistem: **32** (`27` Fase 2–5 + `5` baru Fase 6).

| Peran | `crew.view` | `crew.manage` | `crew.contacts.view` | `crew.rates.view` | `crew.rates.manage` | `crew.contracts.view` | `crew.contracts.manage` |
| --- | :---: | :---: | :---: | :---: | :---: | :---: | :---: |
| `owner` | Ya | Ya | Ya | Ya | Ya | Ya | Ya |
| `administrator` | Ya | Ya | Ya | — | — | Ya | — |
| `producer` | Ya | Ya | Ya | Ya | Ya | Ya | Ya |
| `director` | Ya | — | — | — | — | — | — |
| `production_manager` | Ya | Ya | Ya | — | — | Ya | Ya |
| `department_head` | Ya | — | — | — | — | — | — |
| `crew_member` | — | — | — | — | — | — | — |
| `finance` | Ya | — | — | Ya | Ya | Ya | — |
| `editor` | — | — | — | — | — | — | — |
| `reviewer` | — | — | — | — | — | — | — |
| `viewer` | — | — | — | — | — | — | — |

Catatan:
- Peran kustom di workspace yang sudah ada **tidak** diubah otomatis saat re-seed (`if (! $role->wasRecentlyCreated) continue;`).
- `crew_assignments` dan `is_department_head` adalah tanggung jawab produksi dan **tidak** pernah memberikan peran RBAC atau akses aplikasi.
