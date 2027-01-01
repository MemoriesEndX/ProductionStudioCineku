# Project Milestones

Tabel: `project_milestones`

- Mendukung `title`, `description`, `due_date`, `production_phase_id` (divalidasi milik proyek yang sama), `assigned_project_member_id` (divalidasi anggota proyek yang sama), `status` (`pending`, `in_progress`, `completed`, `cancelled`), `completed_at`, dan `completed_by`.
- Status `is_overdue` diturunkan saat serialisasi (`ProjectMilestoneResource`) menggunakan zona waktu workspace (`workspace.timezone`) tanpa menyimpan flag yang terus berubah di database.
- Penyelesaian milestone mencatat `completed_at`, `completed_by`, audit `milestone.completed`, dan event outbox `project.milestone_completed`. Pembukaan kembali menghapus `completed_at` dan `completed_by`.
