# Database Engine

cineku_engine_app mengakses cineku_engine. Bootstrap oleh cmd/migrate memeriksa nama database dan role, menggunakan advisory lock transaksional dan menyimpan versi di schema_versions(version, applied_at). SQL versi 001 disematkan dalam biner. Versi baru yang belum dikenal menghentikan migrasi. Perintah /migrate hanya menerapkan migrasi maju. Pengujian down berjalan di cluster sementara.

processed_events memakai event_id UUID sebagai PK untuk deduplikasi. Simpan event dan efek lokal dalam satu transaksi. INSERT ON CONFLICT(event_id) DO NOTHING hanya mengizinkan pemrosesan ketika satu baris ditambahkan. Metadata dibatasi ke objek kosong atau hasil ok dan ignored.

processing_jobs menyimpan status, jumlah upaya, waktu ketersediaan, pelaksanaan dan penyelesaian, serta kode galat terbatas. Indeks parsial pending_processing mendukung pencarian pekerjaan berikut. ID workspace dan proyek diteruskan sebagai data, tanpa akses langsung ke Studio. Tidak ada konsumen, penerbit, proyeksi analitik atau pekerja pemrosesan baru.

Lihat [kolom](DATA_DICTIONARY.md#cineku_engine), [batasan](CONSTRAINTS.md#cineku_engine) dan [indeks](INDEXES.md#cineku_engine).
