# Changelog

## Fase 2.1 — belum dirilis

- Menggabungkan fondasi database melalui PR #1 dan memverifikasi katalog, isolasi role, layanan serta 17 tes regresi pada main.

## Fase 2 — belum dirilis

- Menambah 22 tabel Studio, 22 model baru, 15 factory, tujuh seeder termasuk pengatur dan demo, serta pemeriksaan integritas tenant di PostgreSQL.
- Menambah migrasi Engine terpisah untuk deduplikasi event dan pekerjaan, dengan versi skema transaksional.
- Memeriksa migrasi dan rollback terisolasi, menjalankan 33 tes baru dan membandingkan dokumentasi fisik dengan katalog. Lihat [progres](docs/development/PROGRESS.md).
- Tidak menambahkan endpoint bisnis, autentikasi atau penerbit event.

## 0.1.0 — belum dirilis

### Audit kesiapan Fase 2

- Mencatat skema PostgreSQL aktual, hasil rollback terisolasi dan kekurangan artefak Fase 2 dalam dokumentasi database. Tidak ada perubahan skema aktif.

### Fase 1.3

- Mengunci dependensi Laravel, memperbarui paket web dan Go serta menguji integritas tiga lockfile.
- Menguji penolakan koneksi antar-database, autentikasi broadcast dan pemblokiran berkas privat di Nginx.
- Memeriksa kredensial pada log, aset web dan respons HTTP melalui opsi audit --runtime.
- Membangun MinIO dari sumber dan mengaktifkan cache build Go untuk tes lokal.

### Fase 1.1

- Menambahkan package-lock.json dan tes untuk memeriksa kesesuaian manifest web serta integritas paket unduhan.
- Mengunci checksum modul Go di go.sum dan mencatat dependensi tidak langsung di go.mod.
- Mendokumentasikan pemeriksaan WSL 2 dan Docker Desktop sebelum menjalankan setup Windows.

- Memperketat validasi variabel lingkungan, pemeriksaan izin PostgreSQL dan pengujian bahasa serta tema.
- Memeriksa binding port, probe Compose, status HTTP dan jalur internal web ke engine dalam perintah health.
- Menambahkan pemeriksaan platform Composer, npm ci, verifikasi modul Go, audit berkas dan pemeriksaan extras.
- Publikasi masih menunggu akses Git, instalasi paket dan verifikasi runtime.

### Fase 1

- Menambahkan kerangka Vue, Laravel dan Go untuk status pengembangan.
- Menyiapkan Compose, pemisahan database, kontrak, tes dan CI.
- Verifikasi runtime serta lockfile masih tertunda.
