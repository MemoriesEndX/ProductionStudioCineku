# Routing

Konfigurasi router berada di `apps/web/src/router/index.ts` dan `apps/web/src/router/guard.ts`.

- **Rute Publik (`meta: { public: true, layout: 'public' }`)**: `/` (`StatusPage`), `/:pathMatch(.*)*` (`NotFound`), serta `/dev/design-system` (hanya `import.meta.env.DEV`).
- **Rute Autentikasi (`meta: { layout: 'auth' }`)**: `/login`, `/register`, `/forgot-password`, `/reset-password`, `/verify-email`, `/invitations/accept`.
- **Rute Terautentikasi (`AppShellLayout`)**: `/onboarding`, `/workspaces`, `/workspaces/new`, `/settings/profile`, `/settings/appearance`, `/403`, `/w/:workspace`, `/w/:workspace/settings`, `/w/:workspace/settings/members`, `/w/:workspace/settings/invitations`.
- **Guard**: Memulihkan sesi melalui `GET /api/v1/auth/me`, memaksa verifikasi email sebelum masuk aplikasi, memanggil `POST /api/v1/workspaces/{workspace}/switch` untuk rute berlingkup workspace, dan memeriksa izin `workspace.update` serta `workspace.members.manage` sebelum merender halaman pengaturan.
