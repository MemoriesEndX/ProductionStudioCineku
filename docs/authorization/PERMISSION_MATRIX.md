# Matriks Izin (Least-Privilege Permission Matrix)

Matriks berikut mendefinisikan 11 template peran dan cakupan delegasi terhadap 27 izin yang tersedia pada Fase 2/3.

| Peran | Cakupan Utama | Izin Penting |
| --- | --- | --- |
| `owner` | Administrasi penuh workspace, transfer kepemilikan, peran, anggota | Seluruh 27 izin |
| `administrator` | Administrasi terdelegasi (tidak bisa menetapkan `owner`/`administrator` atau mentransfer kepemilikan) | `workspace.view`, `workspace.update`, `workspace.members.manage`, `workspace.roles.manage`, `projects.*`, `crew.manage`, `tasks.manage`, `schedule.manage` |
| `producer` | Koordinasi produksi dan proyek | `workspace.view`, `projects.*`, `crew.manage`, `tasks.manage`, `schedule.manage`, `budgets.view`, `reports.view` |
| `director` | Kreatif dan produksi | `workspace.view`, `projects.view`, `scripts.manage`, `shots.manage`, `schedule.view`, `dailies.review` |
| `production_manager` | Operasional produksi dan jadwal | `workspace.view`, `projects.view`, `crew.manage`, `tasks.manage`, `schedule.manage`, `callsheets.manage`, `expenses.manage` |
| `department_head` | Operasional departemen | `workspace.view`, `projects.view`, `tasks.manage`, `schedule.view`, `shots.view` |
| `crew_member` | Operasional terbatas | `workspace.view`, `projects.view`, `tasks.view`, `schedule.view`, `callsheets.view` |
| `finance` | Anggaran dan pengeluaran | `workspace.view`, `projects.view`, `budgets.manage`, `expenses.manage`, `reports.view` |
| `editor` | Pasca-produksi | `workspace.view`, `projects.view`, `postproduction.manage`, `assets.manage`, `dailies.review` |
| `reviewer` | Tinjau dan baca | `workspace.view`, `projects.view`, `dailies.review`, `assets.view` |
| `viewer` | Hanya baca (read-only) | `workspace.view`, `projects.view` |

## Batas Delegasi

- `TenantContext::canDelegate(Role $role)` menolak penetapan peran `owner` oleh siapa pun melalui endpoint peran biasa.
- Pengguna non-owner (seperti `administrator`) tidak dapat menetapkan peran `administrator` atau peran yang memiliki izin di luar izin efektif miliknya sendiri (pencegahan privilege escalation).
- Modul bisnis seperti `budgets.*` dan `scripts.*` belum memiliki endpoint CRUD di Fase 5; modul `projects.*` telah aktif penuh melalui `ProjectPolicy` (lihat [matriks izin proyek](../projects/PROJECT_PERMISSIONS.md)).
