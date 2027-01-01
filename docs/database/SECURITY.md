# Keamanan data

| Kelas | Perlakuan |
|---|---|
| Internal | Katalog izin dan operasi skema hanya untuk operator yang berwenang |
| Pribadi | Batasi profil dan identitas pengguna, minimalkan ekspor, gunakan pseudonim untuk pelaporan |
| Rahasia | Batasi data proyek, log dan payload per workspace. Enkripsi backup dan batasi akses pemulihan |
| Terbatas | Sembunyikan hash, token serta data runtime yang mungkin memuat rahasia. Jangan masukkan ke log atau respons |

Buat token undangan acak berentropi tinggi, tetapkan atribut virtual token sekali, kirim nilai asal hanya kepada penerima dan simpan SHA-256 melalui mutator. Kolom token_hash tersembunyi dan hanya menerima 64 digit heksadesimal kecil. Basis data memvalidasi format, bukan asal token. Jangan menulis hash dari input klien. Masa berlaku dan penggunaan sekali perlu diperiksa saat penukaran kelak.

Audit dan aktivitas membatasi tipe objek, aksi dan format ID. SafeChanges hanya mempertahankan status. CHECK memblokir JSON selain objek kosong atau kunci status dengan nilai yang diizinkan. Gunakan ID korelasi dan permintaan UUID. Dilarang menyimpan kredensial, kunci, sesi, token, data personal tambahan atau body mentah. Outbox adalah jalur terpisah yang memerlukan seleksi payload oleh produsen. Go menyimpan kode kesalahan terbatas.

Log saat ini masih dapat diubah pemilik database. Rencana berikutnya memisahkan role migrasi dari penulis INSERT saja, mencabut UPDATE dan DELETE, mengarsipkan partisi terenkripsi, serta menjalankan penghapusan terkontrol setelah masa retensi yang disetujui dan pemeriksaan penahanan hukum. Belum ada klaim imutabilitas.

Role cineku_app dan cineku_engine_app memiliki database masing-masing. Akses CONNECT publik dicabut. Pemeriksaan health mencoba koneksi silang dua arah. Jangan membagikan kredensial antar layanan.
