# Setup Windows dan Unix

Di Windows, periksa `wsl --status` dan `wsl --version` dari akun pengembang. Bila Windows meminta restart setelah aktivasi Virtual Machine Platform, simpan pekerjaan dan tunggu konfirmasi pemilik sebelum restart. Sesudahnya, buka Docker Desktop dengan backend WSL 2. Selesaikan dialog awal, lalu pastikan `docker info --format '{{.OSType}}'` menghasilkan `linux` dan `docker compose version` berhasil. Validasi konfigurasi dengan `docker compose --profile extras config --quiet` sebelum setup. Validasi ini dapat berjalan saat daemon mati.

Gunakan Docker Compose v2 dengan Linux containers, Git dan Node 24. Aktifkan akses ke registry Docker, npm, Packagist, GitHub dan modul Go. Dari folder yang berisi compose.yaml jalankan `node scripts/env.mjs`. Skrip membuat empat .env jika belum ada dan menghasilkan APP_KEY serta kredensial acak. Jika ada nilai kosong dalam file lama, lengkapi manual. Jangan membagikan hasil docker compose config tanpa --quiet.

Jalankan `node scripts/dev.mjs setup` atau `make setup`. Saat belum ada lockfile, Composer dan npm menyelesaikan dependensi, lalu go mod tidy melengkapi go.mod dan membuat go.sum. Tinjau perubahan dan kunci versi sebelum commit. Pengulangan memakai composer install, npm ci dan migrasi inkremental tanpa menghapus volume. Aplikasi dipasang melalui bind mount, direktori dependensi disimpan di volume. Vite memantau perubahan dan Laravel memuat ulang kode PHP pada request berikutnya. Jalankan ulang build setelah perubahan Go.

| Make | Windows tanpa Make |
| --- | --- |
| make setup | node scripts/dev.mjs setup |
| make up | docker compose up -d --wait |
| make down | docker compose --profile extras down |
| make restart | docker compose restart |
| make build | docker compose build |
| make logs | docker compose logs -f |
| make ps | docker compose ps |
| make test | node scripts/dev.mjs test |
| make lint | node scripts/dev.mjs lint |
| make migrate | docker compose run --rm api php artisan migrate |
| make health | node scripts/dev.mjs health |

Setup memvalidasi composer.json dan platform PHP setelah instalasi. Jika package-lock.json belum ada, npm membuatnya lewat install --package-lock-only sebelum npm ci. Go memeriksa perubahan yang tertinggal dengan go mod tidy -diff dan integritas modul dengan go mod verify. Bila manifest Go berubah, tinjau hasil go mod tidy sebelum mengulangi setup.

Jalankan `node scripts/dev.mjs test` untuk php artisan about, migrate:status, route:list, test, tes frontend, build dan tes integrasi Go. Health membaca docker compose ps dalam JSON, memeriksa publikasi port, menjalankan nginx -t serta Redis PING dan mengakses engine dari container web. Worker dan scheduler tidak memiliki probe HTTP. Periksa juga log proses dan kegagalan berulang. Uji ketahanan data dengan membandingkan status migrasi dan pemilik database sebelum dan sesudah restart terencana pada lingkungan pengembangan.

Gunakan `node scripts/dev.mjs extras` setelah layanan inti lulus. Perintah ini memeriksa konektivitas port RabbitMQ dan readiness MinIO dari jaringan internal. Image MinIO dikompilasi dari commit yang dikunci di infrastructure/docker/minio.Dockerfile. Build pertama membutuhkan akses proxy Go dan bisa memakan waktu beberapa menit. Belum ada pengujian pengiriman pesan dan unggahan objek.

Setelah build web dan startup, jalankan `node scripts/audit.mjs --runtime` dari root. Pemindai mencari nilai rahasia lokal di log Compose, hasil build web, header dan isi lima respons HTTP. Hindari menyalin log mentah atau keluaran docker inspect ke laporan. Periksa dependensi dengan `docker compose exec -T api composer audit --locked`, `npm audit` dari apps/web dan `go run golang.org/x/vuln/cmd/govulncheck@v1.11.0 ./...` dari services/production-engine.

Untuk memeriksa tiap komponen setelah setup jalankan perintah berikut.

```powershell
docker compose config --quiet
docker compose up -d --build
docker compose ps
docker compose exec -T nginx nginx -t
docker compose exec -T api vendor/bin/pint --test
docker compose exec -T api vendor/bin/pest
docker compose exec -T web npm run lint
docker compose exec -T web npm run typecheck
docker compose exec -T web npm test
docker compose exec -T web npm run build
node scripts/dev.mjs lint
node scripts/dev.mjs test
node scripts/dev.mjs health
```

Lint dan test menjalankan Go dalam image SDK dengan direktori engine terpasang. Test memakai jaringan cineku_studio dan kredensial engine untuk verifikasi langsung. Playwright berjalan dari host melalui Nginx sesuai README. GATEWAY_URL dapat mengubah URL dasar tes browser.

Untuk layanan tambahan jalankan `docker compose --profile extras up -d --wait`, kemudian `docker compose exec rabbitmq rabbitmq-diagnostics ping` dan `docker compose exec minio curl -fsS http://localhost:9000/minio/health/live`. Periksa koneksi aplikasi secara terpisah saat integrasi dibuat.

## Commit pertama

Jalankan `node scripts/audit.mjs` dari root sebelum staging. Setelah semua kriteria wajib terpenuhi dan git add selesai, jalankan `git diff --cached --check` dan `node scripts/audit.mjs --staged`. Pemindai membandingkan isi berkas dengan kredensial lokal dan beberapa pola token. Tetap tinjau diff secara manual.

Pastikan node scripts/origin.mjs memverifikasi remote kosong. Jika ada referensi, lakukan fetch dan periksa riwayat sebelum melanjutkan. Setelah semua pemeriksaan berhasil, periksa git status, git add ., git diff --cached --stat dan git diff --cached. Pastikan tidak ada rahasia atau folder dependensi. Gunakan pesan `chore: initialize CineKU Production Studio monorepo`, lalu `git push -u origin main`. Bandingkan git rev-parse HEAD dengan git ls-remote origin refs/heads/main.
