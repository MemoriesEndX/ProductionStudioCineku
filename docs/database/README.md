# PostgreSQL 17

Laravel menggunakan cineku_studio sebagai sumber transaksi. Go hanya mengakses cineku_engine untuk pemrosesan independen. Keduanya memakai UTF-8 dan UTC pada instance postgres:5432. Skrip inisialisasi hanya berlaku pada volume baru.

## Struktur

- [Skema dan rencana modul](SCHEMA.md), [matriks implementasi](IMPLEMENTATION_MATRIX.md), [Engine](ENGINE_SCHEMA.md)
- [ERD](ERD.md), [kamus data](DATA_DICTIONARY.md), [relasi](RELATIONSHIPS.md), [indeks](INDEXES.md), [batasan](CONSTRAINTS.md)
- [Tenancy](MULTI_TENANCY.md), [keamanan](SECURITY.md), [migrasi](MIGRATION_STRATEGY.md), [data awal](SEEDING.md), [backup dan pemulihan](BACKUP_RESTORE.md)

Dari root, gunakan `python3 scripts/catalog.py --check` untuk membandingkan lima dokumen fisik dengan katalog public pada kedua database. Tanpa --check, perintah menulis ulang kelimanya. Skrip membaca metadata tanpa mengekspor baris pengguna. Pastikan schema yang diperiksa berasal dari migrasi tepercaya sebelum menerbitkan hasil.
