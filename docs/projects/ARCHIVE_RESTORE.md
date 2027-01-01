# Archive & Restore

- **Archive (`POST /projects/{project}/archive`)**: Memerlukan izin `projects.delete`. Mengunci baris proyek, menyimpan status operasional sebelumnya di `metadata.pre_archive_status`, menetapkan `archived_at = now()`, `archived_by = actor`, dan `status = 'archived'`, serta mencatat `project_status_histories`, audit, dan outbox `project.archived`.
- **Perlindungan**: Proyek terarsip dikecualikan dari daftar default (`archived=0`) dan seluruh mutasi biasa (`PATCH`, fase, milestone, anggota, tag) ditolak.
- **Restore (`POST /projects/{project}/restore`)**: Mengembalikan `status` ke `pre_archive_status` (atau `draft`), menghapus `archived_at` dan `archived_by`, serta mencatat riwayat status, audit, dan outbox `project.restored`. Tidak ada penghapusan permanen proyek di Fase 5.
