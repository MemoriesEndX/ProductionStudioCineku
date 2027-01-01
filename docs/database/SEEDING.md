# Data referensi dan demo

Jalankan `docker compose exec -T api php artisan db:seed` sesudah migrasi. DatabaseSeeder menjalankan lima seeder referensi secara transaksional. PermissionSeeder membuat 27 kode global. RoleTemplateSeeder membuat 11 template global bertanda is_template tanpa workspace. Indeks parsial menjamin kode template unik. FK gabungan mencegah pemakaian template global sebagai peran anggota.

Seed ulang setelah menambah workspace atau proyek untuk mengisi referensi yang belum ada. Per workspace dibuat peran lokal dengan kode owner, administrator, producer, director, production_manager, department_head, crew_member, finance, editor, reviewer dan viewer. Daftar GRANTS di RoleTemplateSeeder menentukan izin awal. Peran lama dengan kode sama dipertahankan tanpa pemberian izin tambahan. Tidak ada pemberian peran otomatis kepada anggota. Otorisasi efektif menunggu Fase 3.

DepartmentTemplateSeeder dan CrewPositionTemplateSeeder mengisi 12 departemen dan 17 posisi per workspace. ProductionPhaseTemplateSeeder menambahkan enam fase per proyek sesuai PhaseCode. Tidak ada workspace, proyek atau pengguna otomatis.

Demo opsional khusus local dan testing menggunakan `docker compose exec -T api php artisan db:seed --class=DemoWorkspaceSeeder`. CineKU Creative Studio memiliki Senja Terakhir, Di Balik Lensa dan Ruang Sunyi. Alamat memakai domain .invalid dan sandi acak. Pengujian mengulang demo serta membandingkan ID referensi dan data proyek.
