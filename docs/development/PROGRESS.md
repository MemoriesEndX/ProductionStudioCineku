# Phase 14 — Go Production Engine, Asynchronous Processing, RabbitMQ & Media Intelligence

Cabang `feat/phase-14-go-production-engine` dibangun di atas `main` (`a0a7dd7`, PR #13 merged):

- **Checkpoint 0 (`579a1d7`)**: Hardening promosi objek terverifikasi dengan `CopySourceIfMatch` + verifikasi ulang pasca-promosi; penambahan kebijakan least-privilege `infrastructure/minio/cineku-engine-policy.json` dan akses baca `derived/*` pada `cineku-app-policy.json`; pemisahan `FI01`–`FI10` pada `DigitalAssetSecurityAndRecoveryTest.php` (`9 passed, 137 assertions`).
- **Skema Engine v2 & Studio**: Migrasi Engine `002_phase14_engine.{up,down}.sql` (10 tabel + `schema_versions`); migrasi Studio `2027_01_12_000001_phase14_processing.php` & `2027_01_12_000002_phase14_audit_events.php`; total izin seeded: `61` (`+6` izin `processing.*`).
- **Kontrak Acara & RabbitMQ**: Skema JSON `packages/contracts/events/` (v2 envelope, processing requested/result/cancel); topologi RabbitMQ durable dengan publisher confirms (`php-amqplib v3.8.0` + `amqp091-go v1.17.0`), klaim outbox `FOR UPDATE SKIP LOCKED`, dan deduplikasi inbox transaksional.
- **Media Processing (`ffmpeg 9.1` / `ffprobe 9.1`)**: Subproses aman tanpa shell (`-protocol_whitelist file,pipe`), user non-root `65532:65532`, ekstraksi metadata rasional (`24/1`, `24000/1001`), thumbnail ≤640×360, proxy MP4 H.264/AAC `yuv420p`, dan waveform streaming PCM.
- **Frontend Vue 3**: `features/processing/` (`ProcessingCenterPage.vue`, `AudioWaveform.vue`, `processingApi.ts`, `processingHelpers.ts` + Vitest), paritas lokalisasi `id-ID`/`en-US`, ESLint, `vue-tsc`, Vitest `21/21` (`60/60`), dan Vite build (`519.45 kB` / `171.95 kB` gzip).
- **Dokumentasi**: `docs/engine/*`, `docs/development/PHASE_14_CHECKPOINT_0.md`, dan `docs/development/PHASE_14_ACCEPTANCE.md`.

# Phase 12 — Post-Production Management, Version Review, Approval & Deliverables

Cabang `feat/phase-12-post-production-management` dibangun di atas `main` (`b3ee0b8`, PR #11 merged):

- **Skema Database (`2027_01_10_000001_phase12_postproduction`)**: 12 tabel baru; katalog fisik `cineku_studio`: `103` tabel, `1321` kolom, `296` indeks, `312` FK, `109` UNIQUE, `257` CHECK.
- **Backend Laravel 13**: 12 model, `TimecodeService` (rasional `bcmath`), `PostProductionService`, 3 controller (`PostProductionController`, `PostProductionReviewController`, `DeliverableController`), 21 route API baru. Total izin seeded: `50`.
- **Frontend Vue 3**: `features/postproduction/`, 2 halaman lazy-loaded (`PostProductionOverviewPage`, `DeliverablesPage`), tab `Pascaproduksi` di `ProjectShellLayout`, lokalisasi `id-ID`/`en-US`.
- **Pengujian & CI**: `PostProductionTest` (Pest — timecode rasional, handoff, versi imutabel, blocking change request, QC gating, progres 40/60 & 60/40), `postproductionHelpers.test.ts` (Vitest), dan `phase12-postproduction.spec.ts` (total 11 spec di `scripts/auth-browser.sh`).

# Phase 11 — Budgeting, Expense Management & Production Financial Control

Cabang `feat/phase-11-budgeting-expense-management` dibangun di atas `main` (`2d20659`, PR #10 merged):

- **Checkpoint 0 (Hardening Phase 10.1)**: commit terpisah `059e756` mewajibkan `expected_state_fingerprint` (SHA-256 kanonis) pada publikasi call sheet (`422`/`409`) dan memisahkan izin sensitif syuting (`call_sheets.publish`, `production_reports.finalize`, `shooting.reopen`).
- **Skema Database (`2027_01_09_000001_phase11_finance`)**: 11 tabel baru; katalog fisik `cineku_studio`: `91` tabel, `1139` kolom, `268` indeks, `281` FK, `95` UNIQUE, `242` CHECK.
- **Backend Laravel 13**: 11 model, `MoneyService` (`bcmath`), `FinanceService`, 3 controller (`BudgetController`, `ExpenseController`, `PettyCashController`), 21 route API baru. Total izin seeded: `44`.
- **Frontend Vue 3**: `features/finance/`, 2 halaman lazy-loaded (`FinanceOverviewPage`, `ExpensesPage`), tab `Keuangan` di `ProjectShellLayout`, lokalisasi `id-ID`/`en-US`.
- **Pengujian & CI**: `FinanceTest` (Pest — aritmetika eksak, skenario IDR 250jt, skenario kas kecil IDR 5jt, isolasi lintas tenant), `financeHelpers.test.ts` (Vitest), dan `phase11-budgeting-expenses.spec.ts` (total 10 spec di `scripts/auth-browser.sh`).

# Phase 10 — Shooting Management, Call Sheets, Take Logging & Daily Production Reports

Cabang `feat/phase-10-shooting-management-call-sheet` dibangun di atas `main` (`1c98915`, PR #9 merged):

- **Skema Database (`2027_01_08_000001_phase10_shooting`)**: 12 tabel baru; katalog fisik `cineku_studio`: `80` tabel, `961` kolom, `233` indeks, `248` FK, `79` UNIQUE, `217` CHECK.
- **Backend Laravel 13**: 11 model, 3 controller (`ShootingController`, `CallSheetController`, `ShootingExecutionController`), 22 route API baru memakai izin `shooting.view`/`shooting.manage`.
- **Frontend Vue 3**: `features/shooting/`, 2 halaman lazy-loaded (`ShootingOverviewPage`, `ShootingDayDetailPage`), tab `Syuting` di `ProjectShellLayout`, lokalisasi `id-ID`/`en-US`.
- **Pengujian & CI**: `ShootingTest` (Pest — skenario snapshot call sheet imutabel & progres 60% shot unik), `shootingHelpers.test.ts` (Vitest), dan `phase10-shooting-management.spec.ts` (ditambahkan ke `scripts/auth-browser.sh`, total 9 spec).

# Phase 9 — Screenplay Management, Script Breakdown, Scene Management & Shot List

Cabang `feat/phase-9-script-breakdown-shot-list` dibangun di atas `main` (`8fc4f13`, PR #8 merged):

- **Skema Database (`2027_01_07_000001_phase9_preproduction`)**: 14 tabel baru; katalog fisik `cineku_studio`: `68` tabel, `783` kolom, `208` indeks, `198` FK, `67` UNIQUE, `175` CHECK.
- **Backend Laravel 13**: 11 model, `FountainParserService`, `BreakdownService`, 4 controller (`ScreenplayController`, `SceneController`, `BreakdownController`, `ShotController`), 46 route API baru memakai izin `scripts.view`/`scripts.manage`.
- **Frontend Vue 3**: `features/preproduction/`, 4 halaman lazy-loaded (`ScreenplaysPage`, `SceneStripboardPage`, `ScriptBreakdownPage`, `ShotListPage`), tab `Naskah` di `ProjectShellLayout`, lokalisasi `id-ID`/`en-US`.
- **Pengujian & CI**: `PreproductionTest` (Pest), `preproductionHelpers.test.ts` (Vitest), `phase9-screenplay-breakdown.spec.ts` (ditambahkan ke `scripts/auth-browser.sh`).

# Phase 8 — Production Timeline, Gantt Chart, Calendar & Scheduling Engine

Cabang `feat/phase-8-production-timeline-scheduling` dibangun di atas `main` (`a6ffb70`, PR #7 merged):

- **Skema Database (`2027_01_06_000001_phase8_scheduling`)**: 6 tabel baru + 3 kolom penjadwalan pada `tasks`; katalog fisik `cineku_studio`: `54` tabel, `587` kolom, `177` indeks, `138` FK, `52` UNIQUE, `132` CHECK.
- **Backend Laravel 13**: 4 enum, 6 model, 3 layanan penjadwalan (`WorkingCalendarService`, `CriticalPathService`, `ScheduleService`), 3 controller, dan 23 route API menggunakan izin `schedules.view`/`schedules.manage`.
- **Frontend Vue 3**: `features/scheduling/` tanpa dependensi chart berat, 5 halaman lazy-loaded (`ProjectGanttPage`, `ProjectTimelinePage`, `ProductionCalendarPage`, `ScheduleBaselinesPage`, `WorkingCalendarsPage`), aktivasi navigasi `Kalender`, tab `Gantt` di `ProjectShellLayout`, dan terjemahan `id-ID`/`en-US`.
- **Pengujian & CI**: `SchedulingTest` (Pest, termasuk verifikasi diamond CPM manual), `schedulingHelpers.test.ts` (Vitest), dan `phase8-scheduling.spec.ts` ditambahkan ke `scripts/auth-browser.sh`.

# Phase 7.1 — Final Review, Security, Concurrency, CI & Merge

- **Perbaikan Keamanan & Integritas Domain**:
  - `TaskService::wouldCreateCycle()`: mengubah batas traversal BFS agar **fail-closed** (`abort(422)`) jika antrean belum selesai, bukan mengembalikan `false`.
  - `TaskWorkflowController::archiveStatus()`: mengganti bulk `update()` menjadi iterasi terkunci per tugas dalam transaksi yang menaikkan `version`, memperbarui `completed_at` bila berpindah ke/dari kategori `completed`, dan mencatat `task_status_histories`.
  - `TaskController::archive()` & `restore()`: menambahkan guard `409 Conflict` jika proyek induk telah diarsipkan.
- **Ekspansi Pengujian (`TaskTest.php`)**: Memverifikasi pencatatan `task_status_histories` & kenaikan `version` saat migrasi status arsip, sanitasi komentar di `audit_logs`/`outbox_events`, dan penolakan mutasi/arsip tugas pada proyek terarsip.

# Phase 7 — Task Management & Kanban Board

Cabang `feat/phase-7-task-management-kanban` dibangun di atas `main` (`1087305`, PR #6 merged):

- **Skema Database (`2027_01_05_000001_phase7_task_management`)**: 10 tabel baru (`task_workflows`, `task_statuses`, `tasks`, `task_assignees`, `task_checklist_items`, `task_dependencies`, `task_labels`, `task_label_assignments`, `task_comments`, `task_status_histories`); katalog fisik `cineku_studio`: `48` tabel, `513` kolom, `162` indeks, `118` FK, `46` UNIQUE, `116` CHECK.
- **Backend Laravel 13**: 2 enum, 11 model, `TaskService` (penghitung kode atomik `next_task_number`, `Idempotency-Key` SHA-256, sparse ordering `gap = 1000` + rebalancing, deteksi siklus BFS terbatas, optimistic concurrency `version`), `TaskResource`, 3 controller, dan 27 route API.
- **Frontend Vue 3**: `features/tasks/` tanpa dependensi DnD tambahan (native HTML5 DnD + kontrol aksesibel `<select>`), 4 halaman lazy-loaded (`ProjectTasksBoardPage`, `TaskDetailPage`, `TaskWorkflowSettingsPage`, `MyTasksPage`), aktivasi navigasi `Tugas Saya` & tab `Tugas` di `ProjectShellLayout`, serta paritas lokalisasi `id-ID` dan `en-US`.
- **CI & Dokumentasi**: `scripts/auth-browser.sh` diperluas untuk menjalankan `phase7-tasks.spec.ts`; seluruh 27 route didokumentasikan di `packages/contracts/openapi/studio.yaml`; `docs/tasks/README.md` ditambahkan.

# Phase 6.1 — Final Review, Security, Privacy, CI & Merge

- **Perbaikan Privasi & Keamanan**: Menambahkan guard izin `crew.contacts.view` pada `CrewController::store` & `update` agar peran tanpa izin kontak tidak dapat menimpa `professional_email`, `phone`, atau `internal_notes`; memperbarui `CrewController::show` agar proyek `restricted` tetap terlihat bagi anggota proyek non-owner yang sah.
- **OpenAPI Lengkap**: Mendokumentasikan seluruh `21` path (`35` kombinasi method+route) modul Kru & Departemen di `packages/contracts/openapi/studio.yaml` termasuk enum, parameter, `Idempotency-Key`, masking field pribadi/kompensasi, serta kode `403`/`404`/`409`/`422`.
- **Dokumentasi `docs/crew/`**: Menambahkan `AUTHORIZATION.md`, `PRIVACY.md`, `API.md`, dan `SECURITY.md` melengkapi `README.md`.
- **Ekspansi Pengujian (`CrewTest.php`)**: Menambahkan uji isolasi lintas proyek (`404`), transisi status tidak valid (`409`), imutabilitas `negotiated_rate` saat referensi tarif berubah, penolakan penugasan departemen/posisi terarsip (`422`), dan sanitasi payload mentah `audit_logs`/`outbox_events` (total Pest: `80 passed`, `450 assertions`).

# Phase 6 — Crew & Department Management

Cabang `feat/phase-6-crew-department-management` dibangun di atas `main` (`948a04d`, PR #5 merged):

- **Perbaikan Cakupan CI Playwright**: Memperluas `.github/workflows/ci.yml` agar `scripts/auth-browser.sh` secara eksplisit menjalankan `auth.spec.ts`, `phase4-shell.spec.ts`, `a11y-responsive.spec.ts`, `phase5-projects.spec.ts`, dan `phase6-crew.spec.ts` pada lingkungan Mailpit/DB terisolasi.
- **Migrasi Maju (`2027_01_04_000001_phase6_crew_management`)**: Memperluas `departments` dan `crew_positions`, menambah 5 tabel baru (`crew_profiles`, `crew_assignments`, `crew_availability`, `crew_rates`, `crew_contracts`) dengan composite FK tenant/proyek, partial unique index untuk kepala departemen dan link anggota aktif, `NUMERIC(20,2)` untuk nilai uang, dan memperluas constraint `audit_logs`/`activity_logs` (termasuk `phase.deleted`). Katalog fisik: `cineku_studio` `38` tabel, `396` kolom, `129` indeks, `75` FK, `34` UNIQUE, `92` CHECK.
- **RBAC & Privasi (`PermissionSeeder`, `RoleTemplateSeeder`)**: Menambahkan 5 izin baru (`crew.contacts.view`, `crew.rates.view`, `crew.rates.manage`, `crew.contracts.view`, `crew.contracts.manage`, total `32` izin). API Resource menyembunyikan kontak pribadi dan nilai kompensasi pada level server tanpa izin eksplisit.
- **Backend Laravel 13**: 5 enum, 5 model baru + 2 diperluas, `CrewPolicy`, `CrewService`, 7 API Resource, 6 controller (`CrewController`, `DepartmentController`, `CrewPositionController`, `CrewAssignmentController`, `CrewAvailabilityController`, `CrewRateContractController`), dan 35 route API baru.
- **Frontend Vue 3**: `features/crew/` (`types`, `services/crewApi`, `stores/crew`, `utils/crewHelpers`) dan 5 halaman lazy-loaded (`CrewDirectoryPage`, `CrewCreatePage`, `CrewProfilePage`, `DepartmentsPage`, `ProjectCrewPage`), aktivasi navigasi Kru & Departemen, tab Kru pada `ProjectShellLayout`, serta terjemahan `id-ID` dan `en-US`.
- **Performa Build Produksi**: JS utama `488.13 kB` (`163.09 kB` gzip) vs Fase 5 `478.35 kB` (`160.47 kB` gzip); CSS `65.86 kB` (`11.53 kB` gzip); chunk lazy kru `4.47–9.81 kB`.
- **Dokumentasi**: Membuat `docs/crew/README.md` dan memperbarui `CHANGELOG.md`.

# Phase 5.1 — Final Review, Security, CI & Merge

Cabang `feat/phase-5-film-project-management` ditinjau ulang sebelum merge ke `main` (`32ca313`):

- **Perbaikan Keamanan & Integritas Transaksi**:
  - Memindahkan seluruh panggilan `resolveProject(..., true)` (`lockForUpdate()`) dan `Gate::authorize(...)` ke dalam `DB::transaction(...)` pada `ProjectMemberController`, `ProductionPhaseController`, `ProjectMilestoneController`, `ProjectTagController`, dan `ProjectSettingsController`, serta menambahkan pencatatan audit `phase.deleted` saat menghapus fase kustom.
  - Memperkuat `Idempotency-Key` pada `ProjectService::create()`: mengunci baris workspace dalam transaksi, menyimpan hash SHA-256 payload kanonikal di `metadata.idempotency_payload_hash`, menolak reuse kunci oleh aktor lain atau payload berbeda dengan `409 Conflict`, serta memverifikasi otorisasi `view` sebelum replay.
- **Perbaikan CI & Regresi Lokalisasi**:
  - Menambahkan `test.skip(!mailHost, ...)` pada `apps/web/e2e/phase5-projects.spec.ts` yang menjadi akar kegagalan job CI `infrastructure` pada PR #5.
  - Menambahkan tes regresi `apps/web/src/locales/locales.test.ts` yang mendeteksi kunci JSON duplikat pada semua tingkat *nesting* tanpa bergantung pada `JSON.parse` dan memastikan paritas `424` kunci `id-ID` dan `en-US`.
- **Regresi Penuh Go (Tanpa Instalasi Host)**: Diverifikasi menggunakan container `golang:1.26-alpine` (`gofmt -l .`, `go mod verify`, `go vet ./...`, `go test ./...`, `go build ./...`, `go mod tidy -diff`) lulus seluruhnya; 3 tes migrasi PostgreSQL Go lulus via `scripts/verify-database.sh`.
- **Batasan Tersisa**: Pengujian otomatis `axe-core` WCAG 2.2 AA tidak menggantikan audit pembaca layar manual penuh (NVDA/VoiceOver); worker penerbit RabbitMQ dan konsumen analitik Go tetap ditunda ke Fase 14.

# Implementasi Fase 5 — Film Project Management

Cabang `feat/phase-5-film-project-management` dibangun di atas `main` (`32ca313`, PR #4 merged):

- **Phase 4 Acceptance Gate**: Memverifikasi `main` (`32ca313`), PR #4 merged, CI `main` hijau, 11 layanan Docker aktif, 5 migrasi Laravel, katalog `33` tabel Studio / `3` tabel Engine, Pest `63/63` (263 asersi), dan Vitest `26/26`.
- **Skema & Migrasi Maju (`2027_01_03_000001_phase5_project_management`)**: Menambahkan `lifecycle_stage`, `visibility`, `actual_start_date`, `actual_completion_date`, `archived_by`, `idempotency_key` pada `projects`; `responsibility` pada `project_members`; `name`, `phase_type`, `status`, tanggal aktual, `notes` pada `production_phases`; `assigned_project_member_id`, `completed_by` pada `project_milestones`; `normalized_name` (generated) & `color` pada `project_tags`; `from_lifecycle_stage`, `to_lifecycle_stage`, `reason` pada `project_status_histories`; serta memperluas `audit_logs` & `activity_logs` dengan tetap menjaga batasan JSONB aman. Katalog fisik terverifikasi: `33` tabel, `291` kolom, `105` indeks pada `cineku_studio`.
- **Backend Laravel 13**: `ProjectPolicy`, `ProjectService`, `OutboxService`, `SecurityAudit`, `ProjectController`, `ProjectSettingsController`, `ProjectMemberController`, `ProductionPhaseController`, `ProjectMilestoneController`, `ProjectTagController`, `ProjectActivityController`, 8 `FormRequest`, dan 8 `JsonResource`.
- **Frontend Vue 3**: `features/projects/` (`types`, `services`, `stores/projects`, `utils/projectHelpers`, `ProjectCard`, `ProjectStatusBadge`, `ProjectShellLayout`) dan 8 halaman lazy-loaded di `pages/projects/`, integrasi `WorkspaceOverviewPage`, `CommandPalette`, navigasi, serta terjemahan `id-ID` dan `en-US`.
- **Performa Build Produksi**: JS utama `478.35 kB` (`160.47 kB` gzip) vs Fase 4.1 `453.12 kB` (`153.12 kB` gzip); CSS `64.55 kB` (`11.39 kB` gzip); seluruh 8 halaman proyek berada pada chunk lazy `3.81–12.83 kB`.
- **Perbaikan QA & Regresi Penuh**: Menemukan dan menggabungkan kunci duplikat `common` pada `id-ID.json` dan `en-US.json` (sehingga `common.close` dkk. tampil tepat). Terverifikasi: Pest `73/73` (`358` asersi), Pint `128` berkas, Composer validate & audit `0` temuan, Vitest `33/33` (`11` berkas), ESLint & `vue-tsc` lulus, `npm audit` `0` kerentanan, Playwright terisolasi `10/10` (`status.spec.ts` 4, `auth.spec.ts` 1, `phase4-shell.spec.ts` 2, `a11y-responsive.spec.ts` 2, `phase5-projects.spec.ts` 1), `foundation.test.mjs` `8/8`, `catalog.py --check`, `verify-database.sh` (termasuk 30 `FoundationTest` dan 3 tes migrasi Go), `audit.mjs` (`375` berkas, `0` temuan), serta `audit.mjs --runtime` (`0` temuan).
- **Dokumentasi & Kontrak**: `packages/contracts/openapi/studio.yaml` diperbarui untuk seluruh endpoint Fase 5; 15 berkas dokumentasi dibuat di `docs/projects/`; `README.md`, `CHANGELOG.md`, `ROADMAP.md`, dan `PERMISSION_MATRIX.md` diperbarui.

# Implementasi Fase 4.1 — Final Frontend Review, Keamanan Redis, Aksesibilitas & Merge

Cabang `feat/phase-4-frontend-design-system` ditinjau ulang sebelum merge ke `main` (`a1c4176`):

- **Keamanan Cache Izin Redis (`TenantContext`)**: Memperkuat `apps/api/app/Services/TenantContext.php` dengan token versi heksadesimal acak 64-bit (`bin2hex(random_bytes(8))`) + `Cache::add()` / `Cache::forever()` sehingga penghapusan/eviksi kunci versi Redis tidak dapat mengaktifkan kembali generasi cache lama. Menambahkan uji regresi eviksi Redis dan rollback transaksi DB di `TenantTest.php` (total Pest: **63 tes, 263 asersi**). Batasan tersisa: tidak ada lock terdistribusi di luar kunci baris `ResolveWorkspace`, sehingga satu request pembaca yang sudah berjalan bersamaan sebelum mutasi tetap memakai izin saat itu hingga selesai.
- **Tinjauan Frontend & Perbaikan Aksesibilitas (`@axe-core/playwright`)**:
  - Memperbaiki kontras WCAG 2.2 AA mode gelap (`--primary-text: #a78bfa`) dan mode terang (`--success: #166534`, `--primary-text: #5b38c9`) pada `tokens.css`, `main.css`, `CinekuLogo`, `Avatar`, `Badge`, `AuthLayout`, `AuthPage`, `AppShellLayout`, dan `WorkspaceSwitcher`.
  - Memperbaiki WCAG 2.5.3 (*Label in Name*) pada `AppShellLayout`, `WorkspaceSwitcher`, dan `UserMenu`.
  - Menambahkan penutupan `Escape`, restorasi fokus, serta indikator `focus-visible` pada mobile navigation drawer `AppShellLayout`, dan `aria-activedescendant` pada `CommandPalette`.
  - Batasan: verifikasi otomatis `axe-core` WCAG 2.2 AA + uji keyboard Playwright tidak menggantikan audit pembaca layar penuh (NVDA/VoiceOver).
- **Responsif & Visual QA**: Menguji 6 viewport (`360px`, `390px`, `768px`, `1024px`, `1440px`, `1920px`) pada mode gelap & terang dengan `0` horizontal overflow; memperbarui 16 screenshot QA di direktori artefak sesi.
- **Performa Build Produksi**: JS utama `453.12 kB` (`153.12 kB` gzip) vs Fase 3 `272.09 kB` (`98.37 kB` gzip); CSS `46.28 kB` (`8.77 kB` gzip) vs Fase 3 `11.06 kB` (`3.46 kB` gzip); chunk lazy `1.50–8.49 kB`; `/dev/design-system` terkonfirmasi tidak masuk artefak produksi `apps/web/dist/`.
- **Regresi Penuh**: Pest `63/63`, Pint `94` berkas, Composer validate & audit `0` temuan, Vitest `26/26` (9 berkas), ESLint & `vue-tsc` lulus, `npm audit` `0` kerentanan, Playwright `9/9` (`status.spec.ts` 4, `auth.spec.ts` 1, `phase4-shell.spec.ts` 2, `a11y-responsive.spec.ts` 2), `foundation.test.mjs` `8/8`, `catalog.py --check` (`33` Studio / `3` Engine), `verify-database.sh` lulus, Go tests lulus, `audit.mjs` (`308` berkas, `0` temuan), `audit.mjs --runtime` (`0` temuan).

# Implementasi Fase 4 — Frontend Foundation, Cinematic Design System & Application Shell

Cabang `feat/phase-4-frontend-design-system` dibangun di atas `main` (`a1c4176`, PR #3 merged).

- **Phase 3 Acceptance Gate & Keamanan Redis**: Memverifikasi `main` (`a1c4176`), 11 layanan Docker aktif, 5 migrasi Laravel, katalog 33 tabel Studio & 3 tabel Engine, 60 tes Pest (254 asersi), 16 tes Vitest, 5 tes Playwright, dan tes Go. Menutup celah *in-flight cache population* pada `TenantContext` (`apps/api/app/Services/TenantContext.php`) dengan kunci versi Redis (`studio:perms:ver:{workspace}:{user}`) dan menambah uji regresi di `TenantTest.php` (total 61 tes Pest).
- **Design System & Theme**: Token semantik dark/light/system di `apps/web/src/styles/tokens.css`, Tailwind v4 `@theme inline`, anti-FOIT di `index.html`, logo/favicon orisinal CineKU, dan `useTheme` composable.
- **Component Library & Shell**: Primitif `reka-ui` di `components/ui/`, komponen aplikasi di `components/common/`, `AppShellLayout`, `AuthLayout`, `WorkspaceSwitcher`, `UserMenu`, `CommandPalette` (`Ctrl+K`/`Cmd+K`), dan registri navigasi sadar-izin (`config/navigation.ts`).
- **Redesain Halaman & Showcase**: Seluruh halaman autentikasi, onboarding, workspace overview, workspace settings, members data table, invitations data table, profile, appearance (`/settings/appearance`), `403`, `404`, serta showcase development-only (`/dev/design-system`).
- **Dokumentasi**: 11 berkas di `docs/frontend/` dan 10 berkas di `docs/design-system/`.

# Implementasi Fase 3 — Autentikasi, RBAC & Multi-Tenancy

Cabang `feat/phase-3-authentication-rbac` dibangun di atas `main` (`12f6b38`).

- **Database**: Migrasi maju `2027_01_02_000001_secure_accounts` menambahkan indeks `users_normalized_email`, kolom `users.status` & `users.session_version`, `user_profiles.timezone`, `workspace_invitations.role_id`, tabel `account_events`, dan `audit_logs.event_name`. Katalog fisik (`33` tabel Studio, `3` tabel Engine) terverifikasi oleh `scripts/catalog.py --check`.
- **Backend Laravel**: `AccountController`, `WorkspaceController`, `MemberController`, `InvitationController`, `TenantContext` (dengan cache Redis `studio:perms:{workspace}:{user}`), `WorkspaceProvisioning`, `MembershipService`, `SecurityAudit`, `WorkspacePolicy`, `ResolveWorkspace`, `Eligible`, dan `BrowserOrigin`.
- **Frontend Vue 3**: `PortalLayout`, `StudioLayout`, `AccountPage`, `WorkspacePage`, `auth` & `workspace` Pinia stores, `usePermissions`, route guard, dan lokalisasi `id-ID`/`en-US`.
- **Kontrak & Dokumentasi**: `packages/contracts/openapi/studio.yaml` diperbarui untuk seluruh endpoint Fase 3; dokumentasi di `docs/authentication/`, `docs/authorization/`, `docs/workspaces/`, `docs/security/`, dan `docs/database/` selesai.
- **Status**: Menunggu verifikasi akhir, commit, push, dan pull request ke `main`. Merge dan Fase 4 belum disetujui.

Gate Fase 2 lulus pada 12f6b38, termasuk CI 53090006909, katalog dan health. Fase 3 disetujui di cabang fitur tersendiri. Merge dan Fase 4 belum disetujui.

# Fase 2.1 — Verifikasi setelah merge

[PR #1](https://github.com/MemoriesEndX/ProductionStudioCineku/pull/1) masuk ke main melalui commit `fe5a37cfc6e85ea19c59e32625a0465aea731f13` setelah [empat job PR](https://github.com/MemoriesEndX/ProductionStudioCineku/actions/runs/53088849967) lulus. Isi commit sama dengan 5ba1c0e. Cabang fitur dan audit dipertahankan.

- Katalog cocok dengan dokumentasi untuk 32 tabel Studio dan 3 Engine, 278 kolom, 43 FK, 29 UNIQUE, 60 CHECK dan 101 indeks.
- Regresi lokal setelah merge lulus 8 tes dasar, 5 tes status Laravel dengan 16 asersi dan 4 tes Playwright. Pemeriksaan rahasia workspace dan runtime tanpa temuan.
- Sepuluh layanan inti berjalan. Nginx, HTTP, Redis, probe Go dan penolakan koneksi silang database lulus. Tidak perlu migrasi ulang.
- Fase 3 belum dimulai dan menunggu persetujuan eksplisit. Integritas FK belum mencakup otorisasi baca per permintaan.

# Fase 2.1 — Pemeriksaan sebelum merge

[GitHub Actions 53086716950](https://github.com/MemoriesEndX/ProductionStudioCineku/actions/runs/53086716950) untuk 5ba1c0ef0547ef6bf66c28668f3d9dd291f9cc6c lulus pada empat job Laravel, Vue, Go dan infrastructure. Saat pemeriksaan, main berada di 39b20fd dan merupakan leluhur commit fitur.

Pemeriksaan ulang sebelum merge mencakup 15 factory yang diminta, katalog Studio dan Engine sesuai dokumen, Compose valid, sepuluh layanan inti aktif, health dan isolasi role lulus. Regresi terarah lulus 8 tes dasar dan 5 tes Laravel dengan 16 asersi. Hasil ini berlaku untuk cabang fitur. Verifikasi main harus dicatat terpisah sesudah merge. Fase 3 menunggu persetujuan.

# Implementasi Fase 2 — 1 Januari 2027

Cabang feat/phase-2-database-foundation bermula dari main 39b20fd dan menerima arsip audit 8722aba lewat fast-forward. Baseline 10 tabel Studio, 0 Engine dan 20 tes Fase 1 dikonfirmasi sebelum implementasi. Hasil audit lama di bawah mencatat keadaan sebelum Fase 2.

- Tiga migrasi Laravel baru pada batch 2, 23 model termasuk User, 15 factory dan tujuh seeder. Migrasi Engine 001 memiliki berkas up dan down. [Matriks](../database/IMPLEMENTATION_MATRIX.md) mencatat 32 tabel Studio dan 3 Engine. Katalog cocok dengan lima dokumen fisik. Seed development menghasilkan 27 izin, 11 template, tanpa demo.
- Database sementara Studio menguji instalasi kosong, rollback menuju satu tabel migrations dan jalur upgrade 10 → 32 → 10 → 32. Dump struktur identik, pengguna uji bertahan dan ID referensi stabil setelah seed ulang. Cluster Go sementara lulus migrasi, rollback dan pengulangan. Development hanya menerima migrasi maju.
- Fase 2 lulus 30 tes Pest dengan 65 asersi dan tiga tes Go. Uji dua workspace menolak anggota, peran, proyek, fase, milestone, posisi, tag dan outbox lintas tenant serta fase salah proyek. Scope baca eksplisit teruji. Tidak ada klaim isolasi penuh permintaan.
- Regresi Fase 1 lulus 8 tes fondasi, 5 Pest, 1 Vitest, 2 Go dan 4 Playwright. Gabungan 53 tes unik. Total Pest 35 tes dengan 81 asersi. TestReapply Go hanya dijalankan di cluster sekali pakai dan dilewati pada koneksi development.
- Composer validate strict dan platform, Pint, ESLint, vue-tsc, build web, gofmt, vet, mod verify, build Go dan health lulus. Sepuluh layanan inti berjalan. Tujuh probe sehat, tiga proses tanpa healthcheck. Port RabbitMQ dan readiness MinIO 200 terverifikasi. HTTP root, health, versi, liveness dan readiness Go 200. CSRF 204. Redis PONG.
- Role terpisah, koneksi silang ditolak, UTC dan tanpa hak istimewa tambahan. Composer audit, npm audit, govulncheck dan pemeriksaan rahasia lokal tanpa temuan dalam cakupan uji. Tidak mencakup paket OS atau otorisasi pengguna. Belum ada hasil GitHub Actions yang diverifikasi.
- Merge dan Fase 3 menunggu persetujuan. Tidak ada perubahan kredensial atau API bisnis.

# Audit kesiapan Fase 2 — 1 Januari 2027

**Fase 2 belum dapat diverifikasi.** Saat audit, main lokal dan satu-satunya cabang di origin menunjuk 39b20fd. Tidak ditemukan rancangan ERD atau kamus data Fase 2, migrasi domain, workspace, factory, seeder atau tes Fase 2. [Matriks implementasi](../database/IMPLEMENTATION_MATRIX.md) mencatat hasil aktual. Isolasi dua workspace belum diuji. Fase 3 belum dimulai.

- Database sementara menghasilkan 10 → 1 → 10 tabel. Setelah rollback hanya migrations tersisa. Struktur hasil migrasi ulang cocok dengan studio. Database sementara telah dihapus. Engine memiliki 0 tabel. Kedua koneksi silang ditolak.
- Tes fondasi 8/8, Pest 5/5 dengan 16 asersi, Vitest 1/1, Go 2/2 termasuk PostgreSQL dan Playwright 4/4 melalui Nginx lulus. Lint, pemeriksaan tipe, vet dan build lulus.
- Sepuluh layanan inti aktif. Health, versi, CSRF, Redis dan probe Go lulus. Port RabbitMQ dapat dijangkau dan MinIO readiness 200.
- Pemindaian npm, Composer dan govulncheck tanpa temuan. Audit lokal mencakup log Compose, lima aset web dan lima respons gateway. Cakupan tidak mencakup paket OS atau isolasi tenant.

# Fase 1.3 — 1 Januari 2027

**Verifikasi lokal lulus.** Pekerjaan berhenti di Fase 1. Catatan di bawah bagian ini merupakan riwayat sebelum restart. Fase 2 menunggu persetujuan eksplisit.

| Pemeriksaan | Hasil lokal |
| --- | --- |
| Host | docker-desktop aktif di WSL 2. Docker Engine Linux 29.10.2, Compose 5.8.1, hello-world dan validasi profil extras lulus |
| Setup | scripts/dev.mjs setup dan compose up -d --build --wait lulus. Empat .env dipertahankan, termasuk APP_KEY. Laragon tidak diubah |
| Laravel | PHP 8.4.29, Laravel 13.50.0, Composer 2.11.4. 141 paket dikunci. Validate strict, platform, audit, Pint 15 berkas dan Pest 5 tes dengan 16 asersi lulus |
| Data | PostgreSQL 17.12. Migrasi batch 1 bertahan setelah restart. Studio berisi 10 tabel termasuk migrations, engine kosong. Pemilik sesuai, kedua zona UTC dan kedua koneksi lintas database ditolak. Redis 7.4.12 AOF aktif, PONG setelah restart dan NOAUTH tanpa autentikasi |
| Web | Node container 24.24.0, npm ci, ESLint, vue-tsc, Vitest 1/1, build Vite dan Playwright Chromium 4/4 melalui Nginx lulus |
| Go | Tidy -diff, verify, gofmt, vet, build, TestEndpoints dan TestPostgres lulus. Tes integrasi memakai jaringan Docker |
| Gateway | Nginx 1.28.3, hanya 127.0.0.1:8080 dipublikasikan. Root, health dan version 200, CSRF 204, broadcast anonim 401, berkas privat 404. Tiga endpoint internal Go 200 |
| Layanan | 10 layanan inti berjalan. Tujuh probe sehat, dua worker dan scheduler aktif tanpa probe HTTP. RabbitMQ 4.1.8 lolos pemeriksaan port, MinIO readiness 200 |
| Keamanan | Audit awal npm 17 temuan dan govulncheck 8 kerentanan yang terjangkau. Setelah pembaruan, npm audit, Composer audit dan govulncheck tidak menemukan kerentanan aplikasi. Audit 99 berkas, log Compose, 5 aset web dan 5 respons tanpa temuan kredensial lokal |
| Otomasi | node --test scripts/foundation.test.mjs 8/8. Perintah lint, test, health dan extras dari scripts/dev.mjs berhasil |

Docker Hub dan Quay menolak image MinIO lama. Build lokal mengunci commit sumber di Dockerfile. Binary melaporkan DEVELOPMENT.GOGET. Profil ini khusus pengembangan. Pengujian extras mencakup kesiapan layanan, belum mencakup pesan atau unggahan aplikasi. npm memperingatkan deprekasi ESLint 9 dan lucide-vue-next. Audit dependensi aplikasi tidak mencakup seluruh paket OS image.

Origin sesuai tujuan dan tidak memiliki ref saat pemeriksaan sebelum commit. Verifikasi publikasi melalui perbandingan `git rev-parse HEAD` dan `git ls-remote origin refs/heads/main`. Hasil lokal tidak menyatakan status GitHub Actions.

## Lanjutan Fase 1.1 — 1 Januari 2027

**Restart Windows disetujui. Fase 1 belum lulus.** Catatan disimpan sebelum restart. Tidak terdeteksi instalasi aktif. Log Docker menyatakan instalasi berhasil. WSL 3.0.5.0 menggunakan versi default 2. Virtual Machine Platform aktif dan Windows menandai restart tertunda. WSL masih melaporkan virtualisasi tidak tersedia. Docker Desktop 4.103.0 terpasang dengan backend wsl-2. Docker CLI 29.10.2 dan Compose 5.8.1 tersedia. Validasi Compose termasuk profil extras lulus.

- Origin HTTPS sudah sesuai. Pemeriksaan GitHub tidak menemukan ref. Git menggunakan kepercayaan sementara khusus direktori proyek untuk proses akun Windows karena metadata Git dimiliki akun sandbox. Tidak ada perubahan Git global, staging, commit atau push.
- Tes fondasi 6/6 lulus termasuk stabilitas empat .env dan pemeriksaan lockfile web. Audit 97 berkas kandidat tanpa temuan.
- npm menghasilkan package-lock.json dengan peringatan peer opsional @volar/typescript dari vue-sfc-transformer. npm ci, ESLint, Vitest (1/1), vue-tsc dan build Vite lulus. Chromium Playwright terpasang.
- Go 1.26.12 di .local menghasilkan go.sum dan dependensi tidak langsung di go.mod. Tidy -diff, verify, gofmt -l, vet, tes endpoint dan build lulus. TestPostgres dilewati karena PGHOST tidak disetel.
- Setup, lint, test dan health melalui scripts/dev.mjs gagal karena daemon Docker belum tersedia. Playwright gagal terhubung ke localhost:8080 pada tes pertama dan dua tes lain belum berjalan. composer.lock, Pint, Pest, migrasi dan integrasi layanan masih tertunda.

## Lanjutkan saat sesi Codex dibuka kembali

Buka proyek yang sama di `C:\Users\gemer\Videos\Cineku`. Baca AGENTS.md dan [setup](SETUP.md). Periksa 97 berkas kandidat, status Git dan origin. Pertahankan empat .env, APP_KEY, Laragon, berkas pengguna dan volume. Jangan mengulang instalasi yang berhasil. Perbaiki dan uji ulang kegagalan Fase 1.

1. Jalankan `wsl --status` dan `wsl -l -v`. Instalasi WSL dilakukan tanpa distro pengguna. Buka Docker Desktop, periksa backend WSL 2, lalu jalankan `docker --version`, `docker compose version`, `docker info` dan `docker run --rm hello-world`. Pastikan engine Linux aktif.
2. Jalankan `docker compose config --quiet` dan `node scripts/dev.mjs setup`. Pasang dependensi Laravel dan hasilkan composer.lock. Tinjau ketiga lockfile melalui Composer validate dan check-platform-reqs, npm ci, go mod tidy -diff dan go mod verify.
3. Jalankan `docker compose up -d --build` dan `docker compose ps`. Periksa kesehatan semua layanan inti, log, worker, scheduler, Reverb, persistensi, migrasi dan Redis PING. Uji kepemilikan, UTC dan isolasi role kedua database PostgreSQL dengan koneksi nyata.
4. Jalankan `node scripts/dev.mjs lint`, `node scripts/dev.mjs test`, `node scripts/dev.mjs health` serta tes fondasi. Pastikan Pint, Pest, Vue, build, gofmt, vet dan tes integrasi Go termasuk TestPostgres benar-benar berjalan.
5. Verifikasi respons HTTP aktual melalui Nginx di `http://localhost:8080` untuk /, /api/v1/health dan /api/v1/version. Dari jaringan internal periksa engine /health/live, /health/ready dan /version. Jalankan `npm run e2e` dari apps/web dengan Playwright melalui Nginx dan Laravel asli. Uji alur menyeluruh. Setelah layanan inti lulus, jalankan `node scripts/dev.mjs extras` dan verifikasi RabbitMQ serta MinIO.
6. Perbarui dokumentasi, changelog dan progres. Audit kredensial dengan `node scripts/audit.mjs`. Periksa `git status`, `git remote -v` dan `git ls-remote origin` terhadap https://github.com/MemoriesEndX/ProductionStudioCineku.git. Jika ada ref, fetch dan periksa riwayat sebelum sinkronisasi.
7. Setelah semua pemeriksaan wajib lulus, jalankan `git add .`, `git diff --cached --stat`, `git diff --cached --check` dan `node scripts/audit.mjs --staged`. Tinjau seluruh diff termasuk lockfile. Commit dengan pesan `chore: initialize CineKU Production Studio monorepo` lalu `git push -u origin main` tanpa force. Cocokkan `git rev-parse HEAD` dengan `git ls-remote origin refs/heads/main`.
8. Laporkan hasil aktual Fase 1 dalam bahasa Indonesia, termasuk versi, layanan aktif, hasil tes dan HTTP, kendala, hash commit dan status GitHub. Tunggu persetujuan eksplisit sebelum Fase 2.

## Audit sebelumnya — 1 Januari 2027

**Belum lulus.** Git masih di main tanpa commit dan tanpa origin. Penambahan origin gagal dengan `error: could not lock config file .git/config: Permission denied`. Pembacaan URL langsung dengan git ls-remote gagal pada koneksi HTTPS. [Halaman publik](https://github.com/MemoriesEndX/ProductionStudioCineku) menunjukkan repo kosong saat inspeksi. Periksa ulang referensi remote sebelum publikasi. Tidak ada staging, hash, push atau verifikasi SHA jarak jauh.

| Pemeriksaan ulang | Hasil aktual |
| --- | --- |
| Host | Windows NT 10.0.26300, Git 2.56.1, Node 24.20.0, npm 11.19.0, PHP Laragon 8.1.10, Composer 2.4.1. gh, Docker CLI, Desktop, WSL dan Go tidak ditemukan |
| Koneksi HTTPS terminal | curl 7 pada github.com, registry.npmjs.org, repo.packagist.org, proxy.golang.org, sum.golang.org, registry-1.docker.io, auth.docker.io dan production.cloudflare.docker.com |
| Instalasi | npm EACCES dan Composer dry-run curl 7. composer.lock, package-lock.json dan go.sum belum ada. Tidak ada perubahan versi. Lihat [tinjauan kompatibilitas](../architecture/TECH_STACK.md) |
| Compose | docker info, compose version, config --quiet, up -d --build dan ps tidak dapat dijalankan. Setup berhenti karena Docker CLI tidak tersedia. Daemon dan volume belum dapat diperiksa |
| Gateway | Tidak ada listener 8080 yang terdeteksi. GET http://localhost:8080/ serta /api/v1/health dan /api/v1/version gagal terhubung. Tidak ada respons HTTP. Angka 000 dari curl bukan status server |
| Runtime | Tidak ada layanan yang terverifikasi. Tiga endpoint Go, PostgreSQL, Redis, migrasi, worker, scheduler, Reverb, penghentian proses, persistensi, RabbitMQ dan MinIO belum diuji |
| Statis | node --test scripts/foundation.test.mjs lulus 5/5, termasuk simulasi keluaran Compose. Validasi Composer, pemeriksaan sintaks PHP dan JavaScript, parsing YAML dan nginx -t lokal lulus |
| Keamanan | Empat .env tetap sama saat setup diulang. git check-ignore mencakup env dan dependensi, ketiga jalur lockfile dapat dilacak. node scripts/audit.mjs memeriksa 95 berkas kandidat, 0 temuan. Audit indeks menunggu staging |

Perubahan memperketat pemeriksaan variabel lingkungan, dependensi, probe dan port. Pengujian tambahan mencakup role dan UTC kedua database, akses dari web ke engine, bahasa dan tema. Semua tes berbasis container dan browser serta build masih tertunda. Tidak ada perubahan sistem, rotasi kredensial atau penghapusan volume. Lanjutkan dari [setup](SETUP.md) dalam sesi berizin setelah Docker dan jaringan tersedia.

## Riwayat audit awal Fase 1

**Status parsial.** Source, template, tes, workflow dan dokumentasi tersedia. Stack belum terpasang dan belum terbukti berjalan. Fase 2 belum dimulai.

## Hasil lokal

| Pemeriksaan | Hasil |
| --- | --- |
| Workspace | Windows NT 10.0.26300, direktori awal kosong, tidak ada listener 8080 saat inspeksi |
| Git | 2.56.1, init main berhasil. Git status menunjukkan belum ada commit. Remote -v kosong |
| GitHub | Halaman publik menunjukkan repo kosong. git ls-remote gagal koneksi 443. Autentikasi belum teruji. gh tidak ditemukan |
| Origin | git remote add ditolak saat mengunci .git/config. Sandbox membatasi tulis metadata dan menolak eskalasi. Tidak mengubah konfigurasi global |
| Node | 24.20.0, npm 11.19.0. node --test scripts/foundation.test.mjs lulus 4/4 untuk env, port, SQL dan kontrak statis |
| PHP | PHP Laragon 8.1.10 memeriksa sintaks 15 file PHP dan artisan. Composer 2.4.1 validate --strict lulus. Runtime lokal tidak memenuhi Laravel 13, pdo_pgsql dan redis tidak aktif |
| JavaScript | node --check untuk skrip otomasi dan ESLint. Sintaks 18 skrip TypeScript termasuk blok Vue diperiksa setelah penghapusan tipe. Type checking dan kompilasi template masih tertunda |
| Konfigurasi | JSON terbaca. Symfony YAML membaca 12 layanan, 4 job dan 2 path. Nginx 1.22.0 -t lokal lulus dengan konfigurasi server dalam pembungkus uji |
| Rahasia | Empat .env dibuat, APP_KEY valid 32 byte, pengulangan tidak mengganti kunci. git check-ignore mengabaikan env dan dependensi, mengizinkan lockfile. Pemindaian kandidat tidak menemukan salinan rahasia lokal atau pola kunci privat. Belum ada staging |

## Kendala dan pemeriksaan tersisa

- npm install --package-lock-only gagal EACCES. composer update --dry-run gagal curl 7 ke Packagist. Go tidak ditemukan. Belum ada composer.lock, package-lock.json atau go.sum. Versi di manifest masih target.
- docker compose config --quiet, up -d --build dan ps gagal karena executable tidak ditemukan. node scripts/dev.mjs setup berhenti saat spawnSync docker ENOENT. WSL juga tidak terpasang. Tidak ada instalasi sistem.
- Belum menjalankan migrasi, uji pemilik dan isolasi PostgreSQL, Redis, Reverb, scheduler, worker, browser, endpoint, build image atau tes profil extras. Belum ada layanan yang terverifikasi sehat.
- Pint, Pest, ESLint, vue-tsc, Vitest, Playwright, build Vite, go fmt, go vet, go test, go build dan GitHub Actions masih menunggu lingkungan yang sesuai.

## Gerbang penyelesaian

Gunakan [panduan setup](SETUP.md) dalam sesi pemilik dengan akses .git, jaringan registry, Docker Compose dan GitHub. Verifikasi kembali origin serta riwayat sebelum sinkronisasi. Jalankan setup dan seluruh audit termasuk konektivitas langsung. Catat versi aktual, hasil dan perubahan. Tinjau staged diff beserta lockfile dan rahasia sebelum commit, push main dan pembandingan hash remote. Belum ada hash atau push. Tunggu persetujuan eksplisit sebelum Fase 2.
