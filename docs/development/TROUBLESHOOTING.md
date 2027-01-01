# Diagnosis

- Pada Windows, siapkan [Docker Desktop dengan backend WSL 2](https://docs.docker.com/desktop/setup/install/windows-install/) atau engine Linux yang dapat diakses. Instalasi sistem memerlukan izin pemilik. Periksa wsl --status, docker info dan docker compose version sebelum setup.
- Jika git remote add menampilkan `could not lock config file .git/config: Permission denied`, gunakan sesi yang mengizinkan penulisan metadata Git untuk repo ini. Ulangi node scripts/origin.mjs. Periksa git remote -v dan git ls-remote origin. Jangan menghapus file lock tanpa diagnosis.
- Kegagalan koneksi port 443 sebelum autentikasi tidak membuktikan token salah. Diperlukan akses HTTPS dari terminal ke GitHub, npm, Packagist, proxy.golang.org, sum.golang.org dan registry Docker beserta layanan autentikasi serta distribusi image.

- Docker ENOENT berarti executable belum tersedia untuk proses. Periksa docker version dan docker compose version serta akses daemon Linux. Jangan mengubah konfigurasi sistem tanpa persetujuan.
- EACCES npm atau curl error 7 berarti periksa akses jaringan proses dan izin cache. Jangan mematikan verifikasi TLS. Jalankan setup lagi setelah registry dapat dijangkau.
- Jika 8080 dipakai, sesuaikan GATEWAY_PORT, APP_URL, SANCTUM_STATEFUL_DOMAINS dan GATEWAY_URL untuk Playwright. Buat ulang container dengan docker compose up -d.
- Bila 503 atau 502, cek docker compose ps lalu docker compose logs --tail 100 api redis postgres nginx. Pastikan file .env cocok. Perubahan password dalam file tidak merotasi role di volume lama. Lakukan rotasi terkontrol dengan backup.
- Jika go.sum belum ada, jalankan setup sebelum build. Pada Linux UID pemilik source harus sesuai LOCAL_UID saat build. Bila hak volume salah, periksa kepemilikannya sebelum tindakan koreksi.
- Jika Git menolak ownership, jalankan sebagai pemilik workspace. Izin tulis .git dibutuhkan untuk origin dan commit. Jangan mengubah daftar aman global atau melakukan force push.
- Jika CI gagal saat memeriksa lockfile, tinjau hasil setup dan sertakan ketiga lockfile setelah seluruh tes lulus.
