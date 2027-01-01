# Batas layanan

Browser mengakses Nginx pada origin yang sama untuk SPA, CSRF, API, otorisasi broadcast dan Reverb. Laravel memegang otoritas transaksi dan kelak memeriksa keanggotaan workspace sebelum operasi bisnis. Tidak ada alur login pada tahap ini.

Engine hanya membuka port 8081 di jaringan studio. Readiness menjalankan ping dengan batas dua detik. Worker hanya menangani siklus hidup dan sinyal. Komunikasi data lintas layanan kelak melalui kontrak REST atau event. Dilarang berbagi koneksi database atau menulis tabel lintas pemilik.

MinIO menggunakan disk S3 opsional. Buat bucket cineku dan akun aplikasi terbatas sebelum mengisi AWS_ACCESS_KEY_ID dan AWS_SECRET_ACCESS_KEY. Jangan gunakan akun root. RabbitMQ belum memiliki konsumen.
