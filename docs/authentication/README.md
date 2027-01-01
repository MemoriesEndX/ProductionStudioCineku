# Autentikasi CineKU Production Studio

Autentikasi fase 3 menggunakan **Laravel Sanctum stateful SPA cookie authentication** di belakang gateway Nginx same-origin (`http://localhost:8080` pada pengembangan).

## Komponen Utama

- **Controller**: `apps/api/app/Http/Controllers/AccountController.php`
- **Form Request**: `apps/api/app/Http/Requests/AccountRequest.php`
- **Middleware**: `BrowserOrigin`, `Eligible`, `auth:sanctum`, `verified`, `signed`, `throttle:identity`, `throttle:mail`
- **Audit Akun**: `account_events` via `SecurityAudit::account()`
- **Frontend Store**: `apps/web/src/stores/auth.ts`
- **Route Guard**: `apps/web/src/router/guard.ts`

## Batasan dan Fitur Ditunda

- Perubahan alamat email akun ditunda (deferred) untuk fase berikutnya karena memerlukan alur reautentikasi dan verifikasi ulang dua tahap.
- Pengunggahan avatar dan penyimpanan berkas profil ditunda ke fase manajemen aset digital.
- Autentikasi token stateless/JWT tidak digunakan untuk browser SPA.

## Dokumen Terkait

- [Alur Autentikasi](AUTH_FLOW.md)
- [Keamanan Sesi](SESSION_SECURITY.md)
- [Verifikasi Email](EMAIL_VERIFICATION.md)
- [Pemulihan Kata Sandi](PASSWORD_RECOVERY.md)
