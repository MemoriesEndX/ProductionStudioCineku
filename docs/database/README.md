# PostgreSQL

[ERD fisik](ERD.md) · [Kamus data](DATA_DICTIONARY.md) · [Matriks implementasi](IMPLEMENTATION_MATRIX.md)

Instance postgres:5432 menyimpan UTF-8 dalam volume pgdata. Zona waktu UTC. Skrip 01-init.sql hanya berjalan ketika cluster masih kosong. Role login cineku_app memiliki cineku_studio, cineku_engine_app memiliki cineku_engine. CONNECT publik dicabut. Aplikasi tidak memakai superuser. Laravel membuat tabel framework untuk pengguna, sesi, pemulihan sandi, cache, antrean dan token. Belum ada tabel bisnis.

Jalankan `node scripts/dev.mjs health` untuk memeriksa kepemilikan dan hak lintas database. Uji identitas koneksi melalui Pest dan go test dengan PGHOST.

## Backup dan pemulihan

Contoh PowerShell berikut menyimpan dump biner melalui docker compose cp agar byte tidak berubah oleh redireksi shell. Gunakan nama file baru setiap kali. Simpan salinan terenkripsi di luar repo.

```powershell
$stamp = Get-Date -Format yyyyMMddHHmmss
docker compose exec -T postgres pg_dump -U postgres -d cineku_studio -Fc -f /tmp/studio-$stamp.dump
docker compose cp postgres:/tmp/studio-$stamp.dump ./studio-$stamp.dump
docker compose exec -T postgres pg_dump -U postgres -d cineku_engine -Fc -f /tmp/engine-$stamp.dump
docker compose cp postgres:/tmp/engine-$stamp.dump ./engine-$stamp.dump
```

Pulihkan ke database baru yang kosong pada cluster uji dengan role yang sama. Contoh untuk Studio setelah menetapkan $stamp sesuai backup. Hentikan jika nama tujuan sudah ada atau suatu langkah gagal.

```powershell
docker compose cp ./studio-$stamp.dump postgres:/tmp/restore-$stamp.dump
docker compose exec -T postgres createdb -U postgres -O cineku_app studio_verify
docker compose exec -T postgres psql -U postgres -c "REVOKE ALL ON DATABASE studio_verify FROM PUBLIC"
docker compose exec -T postgres pg_restore -U postgres --role=cineku_app --no-owner --exit-on-error --single-transaction -d studio_verify /tmp/restore-$stamp.dump
docker compose exec -T postgres psql -U postgres -d studio_verify -c "SELECT count(*) FROM migrations"
```

Untuk engine gunakan dump engine, role cineku_engine_app dan database engine_verify. Periksa daftar tabel dengan psql dan perintah \dt. Bandingkan jumlah baris dan migrasi dengan sumber sebelum mempertimbangkan perpindahan. Jangan menimpa database aktif.
