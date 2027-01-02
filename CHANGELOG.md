# Changelog

## Phase 13 — Digital Asset Management, Secure Object Storage & Media Library (2027-01-02)

- Added forward migration `2027_01_11_000001_phase13_digital_assets.php` (13 tables, `cineku_studio` catalog: 116 tables, 1,501 columns, 330 indexes, 361 FKs, 292 CHECKs, 122 UNIQUEs).
- Enabled MinIO as a default Compose service with private bucket `cineku` (anonymous `403`) proxied cleanly through Nginx `location ^~ /cineku/` preserving AWS SigV4 host/path signatures.
- Added 5 new permissions (`assets.upload`, `assets.download`, `assets.archive`, `assets.purge`, `storage.quotas.manage`) bringing total to 55 while preserving customized workspace roles.
- Implemented `AssetPolicyService`, `AssetStorageService`, `StorageQuotaService`, `AssetUploadService`, `AssetReconciliationService`, and 4 controllers (`AssetFolderController`, `AssetController`, `AssetUploadController`, `AssetAccessController`).
- Added single-part and multipart real MinIO uploads, streaming SHA-256 verification, honest `scan_status: not_scanned`, BIGINT quota accounting (binary IEC), protected-reference purge guard, Range streaming preview, and dry-run reconciliation.
- Made `PostProductionController::overview()` strictly read-only when unprovisioned (Checkpoint 0 fix).
- Added Vue 3 lazy-loaded pages (`AssetLibraryPage`, `AssetDetailPage`, `StorageSettingsPage`), Vitest unit tests (`20 files / 56 tests`), `DigitalAssetTest`, `DigitalAssetConcurrencyTest` (`DAM01`–`DAM16`, 59 total scenarios), and `phase13-digital-assets.spec.ts` wired into `scripts/auth-browser.sh`.
- Documented architecture, quota rules, security limitations, and backup/restore in `docs/assets/README.md`.


## Fase 12 — belum dirilis

- Mengimplementasikan modul **Post-Production Management, Version Review, Approval & Deliverables** multi-tenant (`feat/phase-12-post-production-management`):
  - Migrasi maju `2027_01_10_000001_phase12_postproduction` menambah 12 tabel (`cineku_studio`: `103` tabel, `1.321` kolom, `296` indeks) serta memperluas constraint `audit_logs`.
  - Mendukung 17 tahap pipeline default, handoff produksi berbasis metadata (tanpa klaim media terverifikasi), paket pekerjaan atomik (`PP-0001`), versi imutabel dengan rasional frame rate `TimecodeService` (tolak drop-frame `;` dan skema URL tak aman), putaran review terikat versi, komentar timecode ramah-privasi, change request pemblokir approval (`409`), picture lock, checklist QC manual yang memblokir pengiriman (`409`), dan kalkulasi progres referensi (`40%/60%` kerja, `60%/40%` deliverable).
  - 6 izin baru (total 50 izin seeded).
  - Antarmuka Vue 3 lazy-loaded (`PostProductionOverviewPage`, `DeliverablesPage`), tab `Pascaproduksi` di `ProjectShellLayout`, paritas `id-ID`/`en-US`, dan `phase12-postproduction.spec.ts` pada `scripts/auth-browser.sh` (total 11 spec terautentikasi).

## Fase 11 — belum dirilis

- **Checkpoint 0 (Hardening Phase 10.1)**: `expected_state_fingerprint` wajib (`422` bila hilang/malformed, `409` bila basi) dengan kanonisasi kunci JSON deterministik pada `CallSheetController::publish()`, serta pemisahan 3 izin operasi sensitif syuting (`call_sheets.publish`, `production_reports.finalize`, `shooting.reopen`).
- Mengimplementasikan modul **Budgeting, Expense Management & Production Financial Control** multi-tenant (`feat/phase-11-budgeting-expense-management`):
  - Migrasi maju `2027_01_09_000001_phase11_finance` menambah 11 tabel (`project_budgets`, `budget_categories`, `budget_versions`, `budget_line_items`, `cost_commitments`, `expense_requests`, `expense_line_items`, `expense_reversals`, `financial_approval_histories`, `petty_cash_funds`, `petty_cash_transactions`) dan memperluas constraint `audit_logs`/`activity_logs`.
  - Aritmetika desimal eksak `MoneyService` berbasis `bcmath` (scale `2`, pembulatan half-up), formula ketersediaan anggaran $A = B - E - C - R$ tanpa penghitungan ganda, proteksi over-budget (`409`), separation of duties (larangan self-approval tanpa pengecualian eksplisit owner + alasan), snapshot tarif kru terlindungi izin `crew.rates.view`, dan kas kecil append-only anti-overdraft.
  - 9 izin finansial baru (total 44 izin seeded).
  - Antarmuka Vue 3 lazy-loaded (`FinanceOverviewPage`, `ExpensesPage`), tab `Keuangan` di `ProjectShellLayout`, paritas `id-ID`/`en-US`, dan `phase11-budgeting-expenses.spec.ts` pada `scripts/auth-browser.sh` (total 10 spec terautentikasi).

## Fase 10 — belum dirilis

- Mengimplementasikan modul **Shooting Management, Call Sheets, Take Logging & Daily Production Reports** multi-tenant (`feat/phase-10-shooting-management-call-sheet`):
  - Migrasi maju `2027_01_08_000001_phase10_shooting` menambah 12 tabel dengan composite FK tenant/proyek (`shooting_units`, `shooting_days`, `shooting_strips`, `shooting_strip_shots`, `shooting_call_assignments`, `call_sheets`, `call_sheet_revisions`, `shot_executions`, `takes`, `continuity_notes`, `production_issues`, `daily_production_reports`) serta memperluas constraint `audit_logs`/`activity_logs`.
  - Mendukung multi-unit di tanggal lokal yang sama, syuting lintas tengah malam (`timestamptz` UTC + IANA timezone), snapshot call sheet historis imutabel (`superseded` saat revisi baru terbit, stale `expected_version` `409`), pencatatan take atomik (`OK`/`NG`/`HOLD` + preferred selection), catatan kontinuitas ramah-privasi, masalah produksi, DPR finalisasi snapshot, dan kalkulasi progres shot unik tanpa penghitungan ganda.
  - 22 kombinasi route-method API baru menggunakan izin `shooting.view`/`shooting.manage`.
  - Antarmuka Vue 3 lazy-loaded (`ShootingOverviewPage`, `ShootingDayDetailPage` dengan tombol cetak browser), tab Syuting di `ProjectShellLayout`, paritas `id-ID`/`en-US`, dan `phase10-shooting-management.spec.ts` pada `scripts/auth-browser.sh` (total 9 spec terautentikasi).

## Fase 9 — belum dirilis

- Mengimplementasikan modul **Screenplay Management, Script Breakdown, Scene Management & Shot List** multi-tenant (`feat/phase-9-script-breakdown-shot-list`):
  - Migrasi maju `2027_01_07_000001_phase9_preproduction` menambah 14 tabel dengan composite FK tenant/proyek (`screenplays`, `screenplay_revisions`, `production_locations`, `characters`, `scenes`, `scene_characters`, `breakdown_categories`, `breakdown_elements`, `scene_breakdown_elements`, `script_annotations`, `shots`, `shot_status_histories`, `scene_task_links`, `shot_task_links`) serta memperluas constraint `audit_logs`/`activity_logs`.
  - Parser Fountain/plain-text deterministik (`FountainParserService`: batas 512 KB, 15.000 baris, 400 adegan, dukungan `#12A#` dan kata waktu bahasa Indonesia), provisioning kategori breakdown default idempoten (`BreakdownService`), impor preview/apply aman dengan SHA-256 `preview_fingerprint` (`409 Conflict` bila basi), identitas adegan stabil, dan invalidasi otomatis persetujuan shot saat diedit.
  - Kerahasiaan naskah: `source_text` tidak pernah dicatat ke `audit_logs`, `activity_logs`, atau `outbox_events`.
  - 46 kombinasi route-method API baru menggunakan izin `scripts.view`/`scripts.manage` yang sudah ada.
  - Antarmuka Vue 3 lazy-loaded (`ScreenplaysPage`, `SceneStripboardPage`, `ScriptBreakdownPage`, `ShotListPage`), tab Naskah di `ProjectShellLayout`, paritas `id-ID`/`en-US`, serta `phase9-screenplay-breakdown.spec.ts` pada `scripts/auth-browser.sh`.

## Fase 8 — belum dirilis

- Mengimplementasikan modul **Production Timeline, Gantt Chart, Calendar & Scheduling Engine** multi-tenant (`feat/phase-8-production-timeline-scheduling`):
  - Migrasi maju `2027_01_06_000001_phase8_scheduling` menambah 6 tabel (`working_calendars`, `working_calendar_exceptions`, `project_schedule_settings`, `production_calendar_events`, `schedule_baselines`, `schedule_baseline_items`), memperluas `tasks` (`scheduling_mode`, `duration_days`, `is_milestone`), serta memperluas constraint `audit_logs`/`activity_logs`.
  - Layanan domain penjadwalan: `WorkingCalendarService` (aritmetika hari kerja inklusif, libur/hari syuting khusus, batas tahun kabisat & zona waktu), `CriticalPathService` (Kahn topological sort, fail-closed, ES/EF/LS/LF, float, deteksi unscheduled), dan `ScheduleService` (preview non-persisten, apply atomik dengan `expected_schedule_version` `409`, deteksi konflik ramah-privasi, baseline snapshot & varians).
  - 23 route API Laravel baru di bawah `/api/v1/workspaces/{workspace}/working-calendars*`, `calendar*`, dan `projects/{project}/timeline` + `schedule/*`.
  - Antarmuka Vue 3 lazy-loaded tanpa dependensi grafik eksternal: `ProjectGanttPage`, `ProjectTimelinePage`, `ProductionCalendarPage`, `ScheduleBaselinesPage`, `WorkingCalendarsPage`, tab Gantt di `ProjectShellLayout`, aktivasi navigasi Kalender, dan paritas lokalisasi `id-ID`/`en-US`.
  - Dokumentasi `docs/scheduling/README.md`, kontrak OpenAPI, `SchedulingTest` (Pest), helper Vitest, dan `phase8-scheduling.spec.ts` (Playwright terisolasi).

## Fase 7 — belum dirilis

- Mengimplementasikan modul **Task Management & Kanban Board** multi-tenant (`feat/phase-7-task-management-kanban`):
  - Migrasi maju `2027_01_05_000001_phase7_task_management` menambah 10 tabel (`task_workflows`, `task_statuses`, `tasks`, `task_assignees`, `task_checklist_items`, `task_dependencies`, `task_labels`, `task_label_assignments`, `task_comments`, `task_status_histories`).
  - API Laravel 13 (27 route baru): papan Kanban per kolom, kode tugas atomik `<PROJECT_CODE>-TNNN`, optimistic concurrency `version`, `Idempotency-Key`, deteksi siklus dependensi terarah, subtugas 1 tingkat, checklist, komentar teks biasa, label proyek, alur kerja kustom, dan `my-tasks`.
  - Antarmuka Vue 3 lazy-loaded tanpa dependensi drag-and-drop eksternal (HTML5 DnD + kontrol pemindahan aksesibel): `ProjectTasksBoardPage`, `TaskDetailPage`, `TaskWorkflowSettingsPage`, `MyTasksPage`.
  - OpenAPI `packages/contracts/openapi/studio.yaml` diperbarui untuk seluruh 27 route Fase 7, `scripts/auth-browser.sh` mencakup `phase7-tasks.spec.ts`, dan dokumentasi `docs/tasks/README.md` ditambahkan.

## Fase 6 — belum dirilis

- Mengimplementasikan modul penuh **Crew & Department Management** multi-tenant (`feat/phase-6-crew-department-management`):
  - Migrasi maju `2027_01_04_000001_phase6_crew_management` memperluas `departments` & `crew_positions` serta menambah `crew_profiles`, `crew_assignments`, `crew_availability`, `crew_rates`, dan `crew_contracts`.
  - Menambahkan 5 izin baru (`crew.contacts.view`, `crew.rates.view`, `crew.rates.manage`, `crew.contracts.view`, `crew.contracts.manage`; total `32` izin), 35 route API Laravel, `CrewPolicy`, `CrewService` dengan deteksi benturan jadwal & `override_reason`, `Idempotency-Key` ber-hash payload, serta masking field pribadi/kompensasi pada level Resource.
  - Antarmuka Vue 3 lazy-loaded (`CrewDirectoryPage`, `CrewCreatePage`, `CrewProfilePage`, `DepartmentsPage`, `ProjectCrewPage`), tab Kru pada `ProjectShellLayout`, aktivasi navigasi Kru/Departemen, dan lokalisasi `id-ID`/`en-US`.
  - Memperluas `.github/workflows/ci.yml` agar `scripts/auth-browser.sh` menjalankan seluruh skenario Playwright terautentikasi (`auth`, `phase4-shell`, `a11y-responsive`, `phase5-projects`, `phase6-crew`).

## Fase 5 — belum dirilis

- Mengimplementasikan modul penuh **Film Project Management** multi-tenant (`feat/phase-5-film-project-management`):
  - Migrasi maju `2027_01_03_000001_phase5_project_management` (`lifecycle_stage`, `visibility`, `actual_start_date`, `actual_completion_date`, `archived_by`, `idempotency_key` pada `projects`; `responsibility` pada `project_members`; `name`, `phase_type`, `status`, tanggal aktual, dan `notes` pada `production_phases`; `assigned_project_member_id` dan `completed_by` pada `project_milestones`; `normalized_name` & `color` pada `project_tags`; `from_lifecycle_stage`, `to_lifecycle_stage`, `reason` pada `project_status_histories`; serta perluasan event/entity/jsonb aman pada `audit_logs` dan `activity_logs`).
  - API Laravel 13 lengkap di bawah `/api/v1/workspaces/{workspace}/projects*` dengan `ProjectPolicy`, `ProjectService`, `OutboxService`, `SecurityAudit`, `Idempotency-Key`, penguncian baris (`lockForUpdate`), dan kontrak OpenAPI `packages/contracts/openapi/studio.yaml`.
  - Antarmuka Vue 3 + TypeScript + Pinia (`features/projects/`, `pages/projects/`): portofolio grid/list, pembuatan proyek, shell proyek, ringkasan, fase produksi dengan pengurutan ulang aksesibel, milestone dengan deteksi terlambat berbasis zona waktu workspace, anggota proyek, riwayat status & aktivitas, pengaturan, arsip/pulihkan, serta integrasi ringkasan di `WorkspaceOverviewPage` & `CommandPalette`.
  - Menambahkan 10 tes Pest PostgreSQL (`ProjectTest`), 7 tes Vitest baru (total 33 tes), dan pengujian E2E Playwright + `axe-core` (`phase5-projects.spec.ts`) serta dokumentasi `docs/projects/`.

## Fase 4 — dirilis (PR #4)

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
