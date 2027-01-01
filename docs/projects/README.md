# Phase 5 — Film Project Management

Modul **Film Project Management** adalah modul bisnis lengkap pertama pada CineKU Production Studio. Modul ini membangun pengelolaan proyek film multi-tenant di atas fondasi database Fase 2, autentikasi & RBAC Fase 3, serta design system & application shell Fase 4.

## Cakupan Implementasi

- **Portofolio Proyek**: Pencarian, filter (`project_type`, `status`, `lifecycle_stage`, `tag_id`, `member_only`, `archived`), pengurutan allowlist, paginasi server-side, tampilan grid/daftar.
- **CRUD & Pengaturan Proyek**: Pembuatan transaksional (`Idempotency-Key`), pembaruan field terizin, pengaturan teknis (`frame_rate`, `aspect_ratio`).
- **Siklus Produksi & Status**: Pemisahan status operasional (`draft`, `active`, `on_hold`, `completed`, `cancelled`, `archived`) dan tahap siklus produksi (`development`, `pre_production`, `production`, `post_production`, `distribution`, `completed`) dengan matriks transisi tervalidasi dan riwayat status.
- **Arsip & Pemulihan**: Arsip aman tanpa penghapusan permanen, penolakan mutasi biasa pada proyek terarsip, dan pemulihan ke status pra-arsip.
- **Anggota Proyek**: Penugasan anggota workspace aktif dengan tanggung jawab proyek (`lead`, `manager`, `coordinator`, `member`, `observer`), dukungan visibilitas terbatas (`restricted`).
- **Fase Produksi & Milestone**: Inisialisasi 6 fase standar, penambahan fase kustom, pengurutan ulang transaksional, serta pengelolaan milestone dengan deteksi keterlambatan berbasis zona waktu workspace.
- **Tag Proyek**: Tag tingkat workspace dengan normalisasi nama (`normalized_name`) dan palet warna semantik tervalidasi.
- **Audit & Outbox Transaksional**: Pencatatan `audit_logs`, `activity_logs` tersanitasi, dan `outbox_events` berversi dalam satu transaksi database.

## Dokumen Terkait

- [Domain Model](DOMAIN_MODEL.md)
- [Project Lifecycle](PROJECT_LIFECYCLE.md)
- [Status Transitions](STATUS_TRANSITIONS.md)
- [Project Permissions](PROJECT_PERMISSIONS.md)
- [Project Members](PROJECT_MEMBERS.md)
- [Production Phases](PRODUCTION_PHASES.md)
- [Milestones](MILESTONES.md)
- [Project Tags](PROJECT_TAGS.md)
- [Archive & Restore](ARCHIVE_RESTORE.md)
- [API](API.md)
- [Frontend](FRONTEND.md)
- [Domain Events](DOMAIN_EVENTS.md)
- [Testing](TESTING.md)
- [Security](SECURITY.md)
