# Matriks implementasi Fase 2

| Kelompok | Tabel fisik | Verifikasi |
|---|---|---|
| Fase 1 | migrations, users, cache, cache_locks, sessions, password_reset_tokens, jobs, job_batches, failed_jobs, personal_access_tokens | Migrasi lama tetap utuh |
| Identitas | user_profiles | Profil unik per pengguna |
| Workspace | workspaces, workspace_settings, workspace_members, workspace_invitations | Pemilik aktif, transfer, keanggotaan unik, hash undangan |
| RBAC | roles, permissions, workspace_member_roles, role_permissions | Template global, grant lokal dan penolakan silang |
| Proyek | projects, project_settings, project_members, production_phases, project_milestones, project_status_histories | Desimal, tanggal, fase sesuai proyek dan FK anggota |
| Taksonomi | departments, crew_positions, project_tags, project_tag_assignments | Tabel penghubung tambahan untuk banyak tag per proyek dan banyak proyek per tag |
| Sistem | audit_logs, activity_logs, outbox_events | Sanitasi, deduplikasi dan rollback atomik |
| Go | schema_versions, processed_events, processing_jobs | Pelacakan versi, pemrosesan idempoten dan batasan job |

| Katalog | Tabel | Kolom | PK | FK | UNIQUE | CHECK | Indeks |
|---|---:|---:|---:|---:|---:|---:|---:|
| Studio | 32 | 259 | 32 | 43 | 29 | 49 | 95 |
| Engine | 3 | 19 | 3 | 0 | 0 | 11 | 6 |

UNIQUE menghitung constraint di pg_constraint secara terpisah dari PK dan indeks unik parsial. CHECK tidak memasukkan NOT NULL. Tabel rencana tidak termasuk.

## Arsip audit Fase 1 sebelum implementasi

Audit 1 Januari 2027 terhadap 39b20fd. **Fase 2 belum dapat disahkan.** Satu-satunya referensi awal adalah README database. [ERD](ERD.md) dan [kamus data](DATA_DICTIONARY.md) merekam kondisi aktual dan belum menjadi spesifikasi independen.

| Komponen | Bukti aktual | Status |
|---|---|---|
| Laravel | 9 tabel framework dan migrations, 60 kolom. Satu migrasi create_framework_tables dalam batch 1 | Sesuai Fase 1 |
| Integritas | 20 indeks dalam katalog PostgreSQL, termasuk 10 PK dan 3 UNIQUE pada users.email, failed_jobs.uuid dan personal_access_tokens.token. 0 FK, 0 CHECK | Hanya framework |
| Model dan relasi | User memakai HasApiTokens. Tidak ditemukan model domain, factory atau seeder aplikasi | Fase 2 belum tersedia |
| Reversibilitas | Database baru milik cineku_app tanpa akses publik. migrate, rollback, migrate menghasilkan 10, 1, 10 tabel dan 1, 0, 1 baris migrations. SHA-256 dump struktur tanpa baris perintah psql sama dengan studio pada kedua tahap migrasi | Lulus untuk migrasi yang tersedia |
| Pemilik | cineku_app memiliki studio beserta 10 tabel. cineku_engine_app memiliki engine dengan 0 tabel. Koneksi silang ditolak dua arah, UTC, kedua role tanpa superuser, CREATEDB, CREATEROLE atau BYPASSRLS | Lulus |
| Isolasi workspace | Tidak ada tabel workspace, kolom tenant atau tes Fase 2. Uji baca dan tulis silang pada dua workspace belum dapat dilakukan | Belum teruji |

Untuk melanjutkan, periksa revisi yang memuat spesifikasi dan implementasi Fase 2. Bandingkan setiap kolom, relasi dan batasan dengan spesifikasi tersebut sebelum menyatakan fase selesai.
