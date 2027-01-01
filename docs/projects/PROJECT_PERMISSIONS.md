# Project Authorization Matrix

Otorisasi proyek menggunakan `ProjectPolicy` dan 4 izin proyek yang sudah ada pada `PermissionSeeder` (`projects.view`, `projects.create`, `projects.update`, `projects.delete`) serta `audit.view`.

| Aksi | Izin Workspace | Syarat Tambahan |
| --- | --- | --- |
| Lihat daftar / ringkasan proyek | `projects.view` | Proyek `restricted` disaring sebelum paginasi kecuali anggota proyek aktif / owner |
| Lihat detail proyek, fase, milestone, anggota | `projects.view` | Jika `visibility = restricted`, wajib anggota proyek aktif atau owner workspace |
| Buat proyek | `projects.create` | Anggota workspace aktif |
| Ubah proyek, pengaturan, transisi, fase, milestone, anggota, tag | `projects.update` | Proyek tidak boleh berstatus `archived`, serta lulus akses `view` |
| Arsip & pulihkan proyek | `projects.delete` | Lulus akses `view` |
| Lihat feed aktivitas proyek | `projects.view` | Memiliki `audit.view`, `projects.update`, atau tanggung jawab `lead`/`manager` pada proyek |

Keanggotaan proyek tidak pernah memberikan hak istimewa tingkat workspace atau akses ke proyek `restricted` lain.
