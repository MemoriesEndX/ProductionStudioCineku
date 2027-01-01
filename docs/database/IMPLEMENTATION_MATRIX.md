# Matriks implementasi database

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
