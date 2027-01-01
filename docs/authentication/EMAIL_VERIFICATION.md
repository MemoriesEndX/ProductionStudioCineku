# Verifikasi Email

Verifikasi email menggunakan mekanisme signed URL bawaan Laravel (`GET /api/v1/auth/email/verify/{id}/{hash}`) dengan middleware `auth:sanctum`, `Eligible`, dan `signed`.

## Aturan Keamanan

- URL verifikasi ditandatangani dengan `APP_KEY` dan memiliki batas kedaluwarsa.
- Tanda tangan yang dimodifikasi atau tautan yang kedaluwarsa ditolak dengan status `403`.
- Verifikasi bersifat idempoten: akun yang sudah terverifikasi tidak memicu duplikasi event `verified` dan langsung diarahkan ke `/onboarding`.
- Pengiriman ulang (`POST /api/v1/auth/email/resend`) dibatasi rate limiter `throttle:mail` (3 permintaan/menit per pengguna).
- Endpoint profil, workspace, dan penerimaan undangan berada di balik middleware `verified`.

## Lingkungan Pengembangan vs Produksi

- Di lingkungan pengembangan (`local`), email dikirim ke **Mailpit** (`mailpit:1025`) pada jaringan internal Docker tanpa mengekspos port Mailpit ke host publik.
- Di lingkungan produksi, `AppServiceProvider` mewajibkan `APP_URL` HTTPS, `MAIL_MAILER=smtp`, dan `APP_DEBUG=false`.
