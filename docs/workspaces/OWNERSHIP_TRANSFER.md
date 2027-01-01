# Transfer Kepemilikan Workspace

Endpoint `POST /api/v1/workspaces/{workspace}/transfer-ownership` memindahkan kepemilikan workspace secara atomik dan aman.

## Persyaratan dan Mekanisme

1. **Otorisasi**: Hanya pemilik saat ini (`WorkspacePolicy::transfer`).
2. **Konfirmasi Kata Sandi**: Memerlukan konfirmasi kata sandi terbaru (`POST /api/v1/auth/confirm-password` dalam 300 detik terakhir).
3. **Target Valid**: Anggota tujuan harus berstatus `active`, bukan pemilik saat ini, dan akun `users` terkait harus `active` serta sudah `email_verified_at`.
4. **Penguncian Transaksi**: `ResolveWorkspace` mengunci baris `workspaces` (`lockForUpdate()`), dan controller mengunci baris `workspace_members` serta `users` tujuan untuk mencegah transfer bersamaan.
5. **Perubahan Peran**:
   - Pemilik baru menerima peran `owner`.
   - Pemilik sebelumnya diturunkan menjadi peran `viewer` (dan cache izin Redis kedua pihak langsung dihapus).
   - `auth.password_confirmed_at` dihapus dari sesi setelah transfer selesai.
6. **Audit**: Event `ownership.transferred` dicatat di `audit_logs` dan `activity_logs`.
