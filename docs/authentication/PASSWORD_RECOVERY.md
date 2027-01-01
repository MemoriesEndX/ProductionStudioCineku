# Pemulihan dan Perubahan Kata Sandi

## Lupa dan Reset Kata Sandi

1. `POST /api/v1/auth/forgot-password` menggunakan `PasswordBroker` Laravel dengan rate limiter `throttle:identity` (berbasis IP dan hash email ternormalisasi).
2. Respons selalu generik (`200 OK`) untuk mencegah enumerasi akun.
3. `ResetPassword::createUrlUsing` menghasilkan tautan ke `/reset-password#token=...&email=...` (menggunakan fragment URL agar token tidak dikirim ke server pada permintaan GET halaman SPA).
4. `POST /api/v1/auth/reset-password` memvalidasi token satu kali pakai, memperbarui hash kata sandi (`argon2id`), menaikkan `users.session_version` untuk mencabut semua sesi lama, dan mencatat event `password_reset`.

## Perubahan Kata Sandi Terautentikasi

- `PUT /api/v1/profile/password` mewajibkan `current_password` yang valid (`current_password` rule).
- Setelah kata sandi baru disimpan, `users.session_version` dinaikkan dan sesi saat ini disinkronkan ke versi baru sehingga sesi lain otomatis tidak valid.
- Token reset dan kata sandi plaintext tidak pernah dicatat dalam log atau respons API.
