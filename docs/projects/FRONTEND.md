# Project Management Frontend

Struktur modul frontend berada di `apps/web/src/features/projects/` dan `apps/web/src/pages/projects/`, dengan lazy-loaded routes di `apps/web/src/router/index.ts`.

## Rute Utama

- `/w/:workspace/projects` — Portofolio Proyek (Grid/List, filter, sort, paginasi)
- `/w/:workspace/projects/new` — Pembuatan Proyek (`projects.create`)
- `/w/:workspace/projects/archived` — Daftar Proyek Diarsipkan
- `/w/:workspace/projects/:project` — Ringkasan Proyek
- `/w/:workspace/projects/:project/phases` — Fase Produksi
- `/w/:workspace/projects/:project/milestones` — Milestone Proyek
- `/w/:workspace/projects/:project/members` — Anggota Proyek
- `/w/:workspace/projects/:project/activity` — Riwayat Status & Aktivitas
- `/w/:workspace/projects/:project/settings` — Pengaturan, Transisi, Tag, Arsip & Pulihkan

Store `useProjects` memakai token generasi (`listGeneration`, `detailGeneration`) dan dibersihkan otomatis saat perpindahan workspace atau logout.
