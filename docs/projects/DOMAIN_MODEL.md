# Project Domain Model

Model domain `Project` menggunakan fondasi tabel `projects`, `project_settings`, `project_members`, `production_phases`, `project_milestones`, `project_status_histories`, `project_tags`, dan `project_tag_assignments` dengan migrasi maju `2027_01_03_000001_phase5_project_management`.

## Entitas Utama

- **Project (`projects`)**: Identitas UUIDv7, `workspace_id` (tenant), `created_by`, `title`, `slug` (unik per workspace), `project_code` (unik per workspace), `logline`, `synopsis`, `project_type` (`ProjectType`), `status` (`ProjectStatus`), `lifecycle_stage` (`PhaseCode`), `visibility` (`workspace` | `restricted`), `start_date`, `target_completion_date`, `actual_start_date`, `actual_completion_date`, `archived_at`, `archived_by`, `idempotency_key`.
- **ProjectSetting (`project_settings`)**: Relasi 1:1 dengan `projects`, menyimpan `frame_rate` (default `24.000`) dan `aspect_ratio` (default `16:9`).
- **ProjectMember (`project_members`)**: Menghubungkan `projects` dengan `workspace_members` aktif beserta `responsibility` (`lead`, `manager`, `coordinator`, `member`, `observer`).
- **ProductionPhase (`production_phases`)**: Fase standar (`development`..`completed`) dan fase kustom (`phase_type = 'custom'`), urutan (`sort_order`), tanggal rencana/aktual, status, dan catatan.
- **ProjectMilestone (`project_milestones`)**: Tonggak capaian proyek dengan `due_date`, status (`pending`, `in_progress`, `completed`, `cancelled`), `completed_at`, `completed_by`, relasi opsional ke `production_phases` dan `project_members`.
- **ProjectTag & ProjectTagAssignment**: Tag workspace dengan `normalized_name` unik dan palet warna semantik (`TagColor`).
