# Changelog

## Fase 4 — belum dirilis

- Memperbaiki potensi race condition *in-flight cache population* pada invalidasi cache izin Redis `TenantContext` menggunakan *versioned cache key* (`studio:perms:ver:{workspace}:{user}`) + regresi Pest `TenantTest`.
- Menambahkan sistem token desain semantik (`tokens.css` & Tailwind v4 `@theme inline`), tema gelap sinematik default (`#101114` / `#7656E8`), tema terang, mode sistem, skrip anti-FOIT, serta logo dan favicon orisinal CineKU.
- Membangun pustaka komponen UI berbasis `reka-ui` dan `class-variance-authority` (`Button`, `Input`, `PasswordInput`, `Select`, `Switch`, `Card`, `Badge`, `Avatar`, `Table`, `Dialog`, `DropdownMenu`, `Tooltip`, `ToastContainer`, `ConfirmActionDialog`, `PermissionGate`, `EmptyState`, `ErrorState`, `LoadingState`).
- Mengimplementasikan `AppShellLayout` responsif (sidebar collapsible 256px/68px, mobile drawer, breadcrumb, `WorkspaceSwitcher` terintegrasi API, `UserMenu`, `CommandPalette` `Ctrl+K`/`Cmd+K`, serta registri navigasi sadar-izin).
- Mendesain ulang seluruh halaman autentikasi (`AuthPage`), onboarding & pemilihan workspace (`OnboardingPage`), ringkasan workspace (`WorkspaceOverviewPage`), pengaturan workspace (`WorkspaceSettingsPage`), tabel anggota (`MembersPage`), tabel undangan (`InvitationsPage`), profil (`ProfileSettingsPage`), pengaturan tampilan (`AppearanceSettingsPage`), halaman galat (`403`/`404`), dan showcase dev-only (`/dev/design-system`).
- Menambahkan lokalisasi lengkap `id-ID` dan `en-US` beserta utilitas `Intl`, memperluas Vitest menjadi 26 tes, Playwright E2E menjadi 7 tes (termasuk visual QA 16 screenshot), serta dokumentasi `docs/frontend/` dan `docs/design-system/`.

## Fase 3 — belum dirilis

- Menambahkan autentikasi stateful Sanctum SPA (registrasi, login, logout, verifikasi email, pemulihan dan ganti kata sandi, profil pengguna) dengan sesi Redis, `session_version`, dan validasi `BrowserOrigin`.
- Menambahkan migrasi maju `2027_01_02_000001_secure_accounts` (indeks email ternormalisasi, `status`, `session_version`, `timezone` profil, `workspace_invitations.role_id`, `account_events`, dan `audit_logs.event_name`).
- Menambahkan manajemen workspace transaksional (`WorkspaceProvisioning`), `TenantContext` + cache izin Redis, RBAC 11 peran/27 izin, undangan token hash SHA-256, manajemen anggota, dan transfer kepemilikan atomik.
- Menambahkan halaman autentikasi, onboarding, dan pengaturan workspace Vue 3 + TypeScript + Pinia, 25 tes Pest baru (total 60 tes), 15 tes Vitest baru (total 16 tes), pengujian E2E Playwright `auth.spec.ts` dengan Mailpit, kontrak OpenAPI `studio.yaml`, serta dokumentasi autentikasi, otorisasi, workspace, dan keamanan.

## Fase 2.1 — belum dirilis

- Menggabungkan fondasi database melalui PR #1 dan memverifikasi katalog, isolasi role, layanan serta 17 tes regresi pada main.

## Fase 2 — belum dirilis

- Menambah 22 tabel Studio, 22 model baru, 15 factory, tujuh seeder termasuk pengatur dan demo, serta pemeriksaan integritas tenant di PostgreSQL.
- Menambah migrasi Engine terpisah untuk deduplikasi event dan pekerjaan, dengan versi skema transaksional.
- Memeriksa migrasi dan rollback terisolasi, menjalankan 33 tes baru dan membandingkan dokumentasi fisik dengan katalog. Lihat [progres](docs/development/PROGRESS.md).
- Tidak menambahkan endpoint bisnis, autentikasi atau penerbit event.

## 0.1.0 — belum dirilis

### Audit kesiapan Fase 2

- Mencatat skema PostgreSQL aktual, hasil rollback terisolasi dan kekurangan artefak Fase 2 dalam dokumentasi database. Tidak ada perubahan skema aktif.

### Fase 1.3

- Mengunci dependensi Laravel, memperbarui paket web dan Go serta menguji integritas tiga lockfile.
- Menguji penolakan koneksi antar-database, autentikasi broadcast dan pemblokiran berkas privat di Nginx.
- Memeriksa kredensial pada log, aset web dan respons HTTP melalui opsi audit --runtime.
- Membangun MinIO dari sumber dan mengaktifkan cache build Go untuk tes lokal.

### Fase 1.1

- Menambahkan package-lock.json dan tes untuk memeriksa kesesuaian manifest web serta integritas paket unduhan.
- Mengunci checksum modul Go di go.sum dan mencatat dependensi tidak langsung di go.mod.
- Mendokumentasikan pemeriksaan WSL 2 dan Docker Desktop sebelum menjalankan setup Windows.

- Memperketat validasi variabel lingkungan, pemeriksaan izin PostgreSQL dan pengujian bahasa serta tema.
- Memeriksa binding port, probe Compose, status HTTP dan jalur internal web ke engine dalam perintah health.
- Menambahkan pemeriksaan platform Composer, npm ci, verifikasi modul Go, audit berkas dan pemeriksaan extras.
- Publikasi masih menunggu akses Git, instalasi paket dan verifikasi runtime.

### Fase 1

- Menambahkan kerangka Vue, Laravel dan Go untuk status pengembangan.
- Menyiapkan Compose, pemisahan database, kontrak, tes dan CI.
- Verifikasi runtime serta lockfile masih tertunda.
