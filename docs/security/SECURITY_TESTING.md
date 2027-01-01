# Pengujian Keamanan — Fase 3

Verifikasi keamanan dijalankan menggunakan suite otomatis nyata terhadap PostgreSQL 17, Redis 7.4, Mailpit, dan gateway Nginx:

1. **Pest Backend Security & Tenant Isolation (`apps/api/tests/Feature/TenantTest.php`, `AccountTest.php`)**:
   - Uji dua tenant terpisah (Workspace A dan Workspace B) melalui request HTTP nyata.
   - Uji penolakan manipulasi URL `{workspace}`, nested `{member}`/`{invitation}`, header `X-Workspace-ID`, dan body `workspace_id`.
   - Uji pencegahan privilege escalation (`viewer` admin, `administrator` menetapkan `owner`/`administrator`/`finance`).
   - Uji pencabutan akses seketika saat perubahan peran, suspensi, penghapusan anggota, dan transfer kepemilikan.
   - Uji replay token undangan, token kedaluwarsa, token dicabut, dan reset sandi satu kali pakai.
   - Uji penolakan origin asing (`BrowserOrigin`) dan akun `disabled`/`suspended`.
2. **Playwright E2E (`apps/web/e2e/auth.spec.ts`)**:
   - Uji alur browser penuh lewat Nginx: CSRF 419 guard, registrasi, verifikasi email lewat Mailpit, onboarding, dua workspace, undangan, perubahan peran, penolakan 403 lintas tenant, pemulihan kata sandi + invalidasi sesi lama, serta uji konkurensi paralel untuk penerimaan undangan (`[200, 404]`) dan transfer kepemilikan (`[204, 403]`).
3. **Vitest Frontend Unit (`apps/web/src/**/*.test.ts`)**:
   - Uji auth store, workspace store, stale generation cleanup, `usePermissions`, route guard, validasi kata sandi, dan interceptor `session-expired`.
4. **Static & Dependency Audit**:
   - `node scripts/audit.mjs`, `composer audit`, `npm audit`, `govulncheck`, Pint, ESLint, `vue-tsc`.
