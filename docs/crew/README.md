# Phase 6 — Crew & Department Management

Modul **Crew & Department Management** mengelola tim produksi film multi-tenant di atas fondasi database Fase 2, autentikasi & RBAC Fase 3, design system Fase 4, serta modul proyek film Fase 5.

## Pemisahan Domain

1. **Akun Pengguna (`users`)** & **Anggota Workspace (`workspace_members`)** — kontrol akses aplikasi.
2. **Anggota Proyek (`project_members`)** — hak akses ke proyek tertentu (termasuk proyek `restricted`).
3. **Profil Kru (`crew_profiles`)** — profil profesional internal (`workspace_member_id` wajib) atau eksternal (tanpa akun CineKU).
4. **Penugasan Kru (`crew_assignments`)** — peran produksi pada proyek tertentu; **tidak** otomatis memberikan akses aplikasi atau peran RBAC.
5. **Departemen (`departments`) & Posisi Produksi (`crew_positions`)** — menggunakan ulang 12 departemen dan 17 posisi template Fase 2 dengan dukungan kustom & arsip aman.
6. **Ketersediaan (`crew_availability`)**, **Referensi Tarif (`crew_rates`)**, dan **Metadata Kontrak (`crew_contracts`)**.

## Skema Database (`2027_01_04_000001_phase6_crew_management`)

- Diperluas: `departments` (`code`, `description`, `color`, `sort_order`, `is_template`, `archived_at`, `archived_by`), `crew_positions` (`code`, `description`, `is_template`, `archived_at`, `archived_by`, constraint unik komposit).
- Tabel baru: `crew_profiles`, `crew_assignments`, `crew_availability`, `crew_rates`, `crew_contracts`.
- Katalog fisik `cineku_studio`: `38` tabel, `396` kolom, `129` indeks, `75` FK, `34` UNIQUE, `92` CHECK.

## Izin & Privasi (Least Privilege)

Lima izin baru ditambahkan (`27` → `32`):
- `crew.contacts.view`: membaca `professional_email`, `phone`, `internal_notes`.
- `crew.rates.view` / `crew.rates.manage`: membaca/mengelola referensi tarif & tarif negosiasi penugasan/kontrak.
- `crew.contracts.view` / `crew.contracts.manage`: membaca/mengelola metadata kontrak.

API Resources (`CrewProfileResource`, `CrewAssignmentResource`, `CrewContractResource`) menghapus field terbatas langsung di level server jika pemanggil tidak memiliki izin terkait.

## Keamanan Transaksi & Idempotency

- Seluruh mutasi menggunakan `DB::transaction(...)` dengan `lockForUpdate()` **di dalam** transaksi (standar Fase 5.1).
- Pembuatan `crew_profiles` dan `crew_assignments` mendukung `Idempotency-Key` dengan verifikasi aktor dan hash SHA-256 payload kanonikal.
- Konfirmasi penugasan saat ada benturan jadwal/ketidaktersediaan ditolak `409 Conflict` kecuali disertai `override_reason` yang dicatat ke `audit_logs` (`availability.conflict_overridden`).
- Penggantian kepala departemen (`is_department_head`) berlangsung transaksional dan dijaga oleh partial unique index PostgreSQL `crew_assignments_dept_head_unique`.

## Cakupan yang Ditunda

- Unggah dokumen kontrak / e-signature (Fase 13).
- Penggajian, faktur, pembayaran, dan pengeluaran aktual (Fase 11).
- Penjadwalan kalender lanjutan / Gantt (Fase 8).
- Worker penerbit RabbitMQ dan konsumen analitik Go (Fase 14).
