# Phase 7 — Task Management & Kanban Board

Modul **Task Management & Kanban Board** menyediakan pengelolaan tugas produksi film multi-tenant, alur kerja kolom Kanban per proyek, pengurutan posisi deterministik, subtugas 1 tingkat, checklist, dependensi terarah anti-siklus, label proyek, komentar teks biasa, dan tampilan **Tugas Saya**.

## Skema Database (`2027_01_05_000001_phase7_task_management`)

10 tabel baru:
- `task_workflows` (menyimpan penghitung atomik `next_task_number` per proyek — bebas race dan bebas duplikasi kode saat diarsipkan)
- `task_statuses` (`not_started`, `active`, `review`, `completed`, `cancelled`; default 5 kolom idempoten: `Backlog`, `To Do`, `In Progress`, `In Review`, `Done`)
- `tasks` (kode unik `<PROJECT_CODE>-T001`, prioritas `none|low|medium|high|urgent`, posisi sparse gap `1000` dengan rebalancing transaksional, token optimistic concurrency `version`, subtugas 1 tingkat via `parent_task_id`)
- `task_assignees` (menautkan `project_member_id` ATAU `crew_assignment_id` — tidak otomatis memberi akses aplikasi)
- `task_checklist_items`
- `task_dependencies` (dependensi finish-to-start terarah anti-siklus dengan BFS terbatas di bawah lock workflow proyek)
- `task_labels` & `task_label_assignments` (terpisah dari `project_tags` workspace)
- `task_comments` (teks biasa aman XSS)
- `task_status_histories`

Katalog fisik `cineku_studio`: **`48` tabel, `513` kolom, `162` indeks, `118` FK, `46` UNIQUE, `116` CHECK**.

## Keamanan & Konkurensi
- Menggunakan ulang izin `tasks.view` dan `tasks.manage` (tanpa ledakan izin baru).
- Seluruh mutasi memakai `DB::transaction(...)` dengan `lockForUpdate()` di dalam transaksi.
- `Idempotency-Key` pada pembuatan tugas memverifikasi aktor dan hash SHA-256 payload kanonikal.
- Pemindahan kartu Kanban wajib menyertakan `expected_version` (`409 Conflict` jika stale).
- Pemindahan tugas yang terblokir dependensi ke status `active`/`review`/`completed` ditolak `409 Conflict` tanpa `override_reason` (dicatat ke `audit_logs` sebagai `task.dependency_overridden`).
- Penghapusan/pengarsipan status yang masih memiliki tugas aktif wajib menyertakan `replacement_status_id`.

## Cakupan yang Ditunda
- Gantt chart, analisis critical path, propagasi tanggal otomatis (Fase 8).
- Lampiran berkas tugas (Fase 13).
- Kolaborasi real-time / WebSocket / notifikasi email komentar (Fase 14).
