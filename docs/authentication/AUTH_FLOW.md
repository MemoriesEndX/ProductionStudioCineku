# Alur Autentikasi

Aplikasi Vue 3 (`apps/web`) berkomunikasi dengan Laravel (`apps/api`) melalui origin yang sama lewat Nginx. Tidak ada token sesi atau akses yang disimpan di `localStorage`.

```mermaid
sequenceDiagram
    participant U as Browser (Vue SPA)
    participant N as Nginx Gateway
    participant L as Laravel API
    participant R as Redis Session
    participant P as PostgreSQL

    U->>N: GET /sanctum/csrf-cookie
    N->>L: Proxy CSRF cookie
    L-->>U: Set-Cookie XSRF-TOKEN (SameSite=Lax)
    U->>N: POST /api/v1/auth/login (X-XSRF-TOKEN + Origin)
    N->>L: Validasi BrowserOrigin + CSRF + Throttle
    L->>P: Cek users (normalized email, status=active, Argon2id)
    L->>R: Regenerate session ID & simpan session_version
    L->>P: Insert account_events (login)
    L-->>U: 200 OK + HttpOnly Session Cookie
    U->>N: GET /api/v1/auth/me (setelah refresh)
    L->>R: Baca sesi & validasi Eligible (status=active, session_version)
    L-->>U: 200 OK (AccountResource)
```

## Registrasi Akun

1. Email dinormalisasi (`lower(btrim(email))`) dan dilindungi indeks unik `users_normalized_email` di PostgreSQL.
2. Kata sandi minimal 12 karakter (dikonfigurasi lewat `PASSWORD_MIN_LENGTH`) dengan huruf dan angka, di-hash memakai `argon2id`.
3. `users` dan `user_profiles` dibuat dalam transaksi database. Atribut istimewa (`status`, `session_version`, `email_verified_at`) dilindungi dari mass assignment.
4. Link verifikasi email dikirim otomatis dan event `registered` dicatat ke `account_events`.
