# CineKU Production Studio

Platform SaaS untuk pengelolaan produksi film. Fase 1 menyediakan lingkungan pengembangan, tabel framework dan diagnostik. Ketiga lockfile disertakan. Lihat [hasil verifikasi lokal](docs/development/PROGRESS.md).

Vue 3, TypeScript dan Vite memakai API Laravel 13 melalui Nginx. Gin dan pgx menjalankan layanan Go internal. PostgreSQL memisahkan dua pemilik data. Redis mendukung sesi, cache dan antrean. RabbitMQ dan MinIO opsional.

| Lokasi | Isi |
| --- | --- |
| apps/web, apps/api | SPA dan monolit modular |
| services/production-engine | API internal dan proses worker |
| infrastructure | Dockerfile, Nginx, inisialisasi PostgreSQL |
| packages/contracts | OpenAPI, respons dan skema acara |
| scripts, .github/workflows | Perintah lokal dan CI |
| docs | Arsitektur, database, API dan panduan kerja |

## Mulai

Siapkan Git, Node 24, Docker dengan Compose yang mendukung --wait, Linux containers dan akses registry. Make opsional. Dari root repo jalankan perintah berikut di PowerShell atau shell Unix.

```sh
node scripts/env.mjs
docker compose --profile extras config --quiet
node scripts/dev.mjs setup
docker compose ps
node scripts/dev.mjs health
```

Setup membuat berkas .env yang belum ada dari templat, memasang paket, membangun image, menjalankan migrasi dan menyalakan layanan. Simpan empat .env hanya secara lokal. Setelah setup awal, jalankan `docker compose up -d --build` dan hentikan dengan `docker compose down`. Tambahkan `--profile extras` setelah compose untuk layanan opsional. Lihat [panduan instalasi](docs/development/SETUP.md).

Buka [status](http://localhost:8080), [health](http://localhost:8080/api/v1/health) dan [versi](http://localhost:8080/api/v1/version) setelah pemeriksaan berhasil. Port lain hanya di jaringan Docker.

## Verifikasi

```sh
node --test scripts/foundation.test.mjs
node scripts/audit.mjs
node scripts/dev.mjs lint
node scripts/dev.mjs test
node scripts/dev.mjs health
node scripts/audit.mjs --runtime
cd apps/web
npm ci
npx playwright install chromium
npm run e2e
```

Setelah layanan inti lulus, jalankan `node scripts/dev.mjs extras` dari root untuk menyalakan dan memeriksa RabbitMQ serta MinIO. Gunakan `node scripts/audit.mjs --staged` setelah staging dan sebelum commit untuk memeriksa isi indeks serta keberadaan ketiga lockfile.

## Git dan rencana

Remote tujuan [MemoriesEndX/ProductionStudioCineku](https://github.com/MemoriesEndX/ProductionStudioCineku). Untuk inisialisasi repo kosong gunakan `node scripts/origin.mjs`. Periksa referensi remote sebelum commit pertama di main. Jika ada riwayat, sinkronkan terlebih dahulu. Tinjau diff, rahasia, composer.lock, package-lock.json dan go.sum. Push hanya sesudah semua pemeriksaan lulus, tanpa force. Perubahan berikutnya melalui branch topik dan pull request.

[Fase 2](docs/development/ROADMAP.md) mencakup rancangan basis data setelah persetujuan. Baca [arsitektur](docs/architecture/OVERVIEW.md), [database](docs/database/README.md), [API](docs/api/README.md) dan [panduan agen](AGENTS.md).
