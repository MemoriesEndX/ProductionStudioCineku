# Keamanan Sesi

## Konfigurasi Sesi dan Cookie

- **Driver Sesi**: Redis (`SESSION_DRIVER=redis`)
- **Cookie HttpOnly**: Aktif (`session.http_only = true`)
- **SameSite**: `lax` (`session.same_site = 'lax'`)
- **Secure Cookie**: Aktif otomatis di luar `local`/`testing` atau saat `APP_URL` memakai `https://`
- **Massa Berlaku**: Dikonfigurasi via `SESSION_LIFETIME` (default 120 menit)
- **Trusted Proxies**: Dikonfigurasi via `TRUSTED_PROXIES` pada `bootstrap/app.php`

## Perlindungan Sesi

- **Session Fixation**: `session()->regenerate()` dijalankan setiap login berhasil.
- **Logout**: `Auth::guard('web')->logout()`, `session()->invalidate()`, dan `session()->regenerateToken()` dijalankan untuk memutus sesi dan merotasi token CSRF.
- **Validasi Origin Browser**: Middleware `BrowserOrigin` menolak permintaan write (`POST`, `PUT`, `PATCH`, `DELETE`) dengan header `Origin`/`Referer` di luar `APP_URL`.
- **Revokasi Sesi Lintas Perangkat**: Kolom `users.session_version` dinaikkan saat reset kata sandi atau ganti kata sandi. Middleware `Eligible` membandingkan `session('version')` dengan `users.session_version`; sesi lama langsung ditolak dengan `401` dan di-invalidate.
- **Status Akun**: Akun dengan `status` `disabled` atau `suspended` ditolak oleh `Eligible` dan saat login.
