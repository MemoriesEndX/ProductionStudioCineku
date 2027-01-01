# Project Members

Tabel: `project_members` (`id`, `workspace_id`, `project_id`, `workspace_member_id`, `responsibility`, `joined_at`).

- Hanya anggota workspace dengan status `active` pada workspace yang sama yang dapat ditugaskan (`ProjectMemberController::candidates` & `store`).
- Constraint `UNIQUE(project_id, workspace_member_id)` mencegah duplikasi anggota proyek (`409 Conflict`).
- Tanggung jawab (`ProjectResponsibility`): `lead`, `manager`, `coordinator`, `member`, `observer`.
- Manajemen kru eksternal, ketersediaan, kontrak, dan departemen berada di Fase 6.
