# Migrasi dan verifikasi

Pertahankan migration 0001 dan volume. Cadangkan dahulu sesuai [panduan](BACKUP_RESTORE.md). Untuk pembaruan dari Fase 1 dengan layanan aktif, jalankan dari root pada Docker Compose Linux dengan Bash, OpenSSL, Python 3 dan Node 24.

```sh
docker compose config --quiet
docker compose exec -T api composer install --no-interaction
scripts/verify-database.sh
docker compose exec -T api php artisan migrate:status
docker compose exec -T api php artisan migrate --no-interaction
docker compose exec -T api php artisan db:seed --no-interaction
docker compose build production-engine production-worker
docker compose run --rm --no-deps production-engine /migrate
docker compose up -d --wait
python3 scripts/catalog.py --check
node scripts/dev.mjs health
```

Pada instalasi baru, node scripts/dev.mjs setup memasang dependensi, menjalankan migrasi Laravel dan Engine serta seeder referensi. Jangan menjalankan reset pada database yang berisi data.

Verifikasi terisolasi membuat database Studio unik, mencabut CONNECT publik dan memeriksa target Laravel. Uji instalasi kosong, rollback seluruh batch, lalu migrasi Fase 1 dengan pengguna uji, upgrade, rollback batch Fase 2 dan terapkan ulang. SHA-256 pg_dump struktur tanpa baris perintah psql harus cocok. ID referensi harus stabil saat migrate dan seed diulang. PostgreSQL kedua yang sementara menguji Go dengan role khusus. Skrip membersihkan resource yang dibuatnya saat keluar.

Rollback tabel baru menghapus isinya. Di lingkungan dengan data gunakan perbaikan maju atau pulihkan cadangan terverifikasi pada database terpisah. Setiap perubahan mendatang menambah migrasi baru pada layanan pemilik.
