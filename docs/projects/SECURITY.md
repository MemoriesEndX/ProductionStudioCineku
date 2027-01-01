# Project Management Security

- **Resolusi Tenant**: Semua rute berada di bawah `ResolveWorkspace` (`SELECT ... FOR UPDATE` / `LOCK IN SHARE MODE` + `TenantContext` + verifikasi anggota workspace aktif). Identitas lintas workspace mengembalikan `404` untuk mencegah kebocoran eksistensi tenant.
- **Perlindungan Mass Assignment & SQL Injection**: Menggunakan `FormRequest` tervalidasi, `fillable` eksplisit, dan daftar kolom sort/filter allowlist.
- **Sanitasi Audit & Aktivitas**: `SafeChanges` dan batasan `CHECK` PostgreSQL memastikan hanya kunci skalar aman (`status`, `lifecycle_stage`, `title`, `visibility`, `responsibility`, `reason`, `count`, `entity_title`) yang dapat disimpan di `audit_logs` dan `activity_logs`.
- **Konkurensi**: Penguncian baris `lockForUpdate()`, indeks unik parsial `idempotency_key`, dan transaksi atomik mencegah duplikasi dan kondisi balapan pada transisi status, arsip, serta pengurutan fase.
