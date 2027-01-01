# Keamanan & Pengujian Modul Kru

## Jaminan Keamanan & Transaksi
- Semua mutasi menggunakan `DB::transaction(...)` dengan `lockForUpdate()` **di dalam** transaksi (standar Fase 5.1).
- Pembuatan `crew_profiles` dan `crew_assignments` mendukung `Idempotency-Key` ber-scope workspace, aktor, dan hash SHA-256 payload kanonikal.
- Penggantian kepala departemen dijaga oleh partial unique index PostgreSQL `crew_assignments_dept_head_unique`.
- Tautan `portfolio_url` dan `website_url` divalidasi hanya mengizinkan skema `http`/`https` di backend maupun constraint `CHECK` PostgreSQL.

## Bukti Pengujian
- **Pest (`apps/api/tests/Feature/CrewTest.php`)**: CRUD internal/eksternal, idempotency, pencegahan duplikasi link anggota, departemen/posisi kustom, benturan ketersediaan & `override_reason`, pergantian kepala departemen, privasi field kontak/tarif/kontrak, isolasi lintas workspace & lintas proyek, transisi status tidak valid, imutabilitas tarif negosiasi, sanitasi audit/outbox, serta arsip/pulihkan.
- **Vitest**: `crewHelpers.test.ts` + `locales.test.ts` (0 kunci duplikat & paritas penuh `id-ID` / `en-US`).
- **Playwright (`scripts/auth-browser.sh`)**: secara default menjalankan `auth.spec.ts`, `phase4-shell.spec.ts`, `a11y-responsive.spec.ts`, `phase5-projects.spec.ts`, dan `phase6-crew.spec.ts` pada lingkungan Mailpit/DB terisolasi.
