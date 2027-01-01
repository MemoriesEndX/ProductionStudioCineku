# Relasi fisik

Relasi tokenable Sanctum dan sessions.user_id bersifat logis. Identitas agregat outbox dan objek log bersifat polimorfik tanpa FK. Referensi proyek dan aktor tetap diperiksa sesuai FK berikut.

## cineku_studio

- `account_events` → `users` melalui `FOREIGN KEY (user_id) REFERENCES users(id)`
- `activity_logs` → `workspace_members` melalui `FOREIGN KEY (workspace_id, actor_id) REFERENCES workspace_members(workspace_id, user_id)`
- `activity_logs` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `audit_logs` → `workspace_members` melalui `FOREIGN KEY (workspace_id, actor_id) REFERENCES workspace_members(workspace_id, user_id)`
- `audit_logs` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `crew_assignments` → `users` melalui `FOREIGN KEY (cancelled_by) REFERENCES users(id)`
- `crew_assignments` → `users` melalui `FOREIGN KEY (created_by) REFERENCES users(id)`
- `crew_assignments` → `crew_profiles` melalui `FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)`
- `crew_assignments` → `crew_positions` melalui `FOREIGN KEY (workspace_id, department_id, crew_position_id) REFERENCES crew_positions(workspace_id, department_id, id)`
- `crew_assignments` → `departments` melalui `FOREIGN KEY (workspace_id, department_id) REFERENCES departments(workspace_id, id)`
- `crew_assignments` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `crew_assignments` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `crew_availability` → `users` melalui `FOREIGN KEY (created_by) REFERENCES users(id)`
- `crew_availability` → `crew_profiles` melalui `FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)`
- `crew_availability` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `crew_availability` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `crew_contracts` → `users` melalui `FOREIGN KEY (created_by) REFERENCES users(id)`
- `crew_contracts` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `crew_contracts` → `crew_assignments` melalui `FOREIGN KEY (workspace_id, project_id, crew_assignment_id) REFERENCES crew_assignments(workspace_id, project_id, id)`
- `crew_contracts` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `crew_positions` → `users` melalui `FOREIGN KEY (archived_by) REFERENCES users(id)`
- `crew_positions` → `departments` melalui `FOREIGN KEY (workspace_id, department_id) REFERENCES departments(workspace_id, id)`
- `crew_positions` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `crew_profiles` → `users` melalui `FOREIGN KEY (archived_by) REFERENCES users(id)`
- `crew_profiles` → `users` melalui `FOREIGN KEY (created_by) REFERENCES users(id)`
- `crew_profiles` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `crew_profiles` → `departments` melalui `FOREIGN KEY (workspace_id, primary_department_id) REFERENCES departments(workspace_id, id)`
- `crew_profiles` → `crew_positions` melalui `FOREIGN KEY (workspace_id, primary_position_id) REFERENCES crew_positions(workspace_id, id)`
- `crew_profiles` → `workspace_members` melalui `FOREIGN KEY (workspace_id, workspace_member_id) REFERENCES workspace_members(workspace_id, id)`
- `crew_rates` → `users` melalui `FOREIGN KEY (created_by) REFERENCES users(id)`
- `crew_rates` → `crew_positions` melalui `FOREIGN KEY (workspace_id, crew_position_id) REFERENCES crew_positions(workspace_id, id)`
- `crew_rates` → `crew_profiles` melalui `FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)`
- `crew_rates` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `departments` → `users` melalui `FOREIGN KEY (archived_by) REFERENCES users(id)`
- `departments` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `outbox_events` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `outbox_events` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `production_phases` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `production_phases` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `project_members` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `project_members` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `project_members` → `workspace_members` melalui `FOREIGN KEY (workspace_id, workspace_member_id) REFERENCES workspace_members(workspace_id, id)`
- `project_milestones` → `project_members` melalui `FOREIGN KEY (workspace_id, assigned_project_member_id) REFERENCES project_members(workspace_id, id) ON DELETE SET NULL`
- `project_milestones` → `workspace_members` melalui `FOREIGN KEY (workspace_id, completed_by) REFERENCES workspace_members(workspace_id, user_id)`
- `project_milestones` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `project_milestones` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `project_milestones` → `production_phases` melalui `FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id)`
- `project_settings` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `project_settings` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `project_status_histories` → `workspace_members` melalui `FOREIGN KEY (workspace_id, changed_by) REFERENCES workspace_members(workspace_id, user_id)`
- `project_status_histories` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `project_status_histories` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `project_tag_assignments` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `project_tag_assignments` → `projects` melalui `FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)`
- `project_tag_assignments` → `project_tags` melalui `FOREIGN KEY (workspace_id, project_tag_id) REFERENCES project_tags(workspace_id, id)`
- `project_tags` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `projects` → `workspace_members` melalui `FOREIGN KEY (workspace_id, archived_by) REFERENCES workspace_members(workspace_id, user_id)`
- `projects` → `workspace_members` melalui `FOREIGN KEY (workspace_id, created_by) REFERENCES workspace_members(workspace_id, user_id)`
- `projects` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `role_permissions` → `permissions` melalui `FOREIGN KEY (permission_id) REFERENCES permissions(id)`
- `role_permissions` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `role_permissions` → `roles` melalui `FOREIGN KEY (workspace_id, role_id) REFERENCES roles(workspace_id, id)`
- `roles` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `user_profiles` → `users` melalui `FOREIGN KEY (user_id) REFERENCES users(id)`
- `workspace_invitations` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `workspace_invitations` → `workspace_members` melalui `FOREIGN KEY (workspace_id, invited_by) REFERENCES workspace_members(workspace_id, user_id)`
- `workspace_invitations` → `roles` melalui `FOREIGN KEY (workspace_id, role_id) REFERENCES roles(workspace_id, id)`
- `workspace_member_roles` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `workspace_member_roles` → `roles` melalui `FOREIGN KEY (workspace_id, role_id) REFERENCES roles(workspace_id, id)`
- `workspace_member_roles` → `workspace_members` melalui `FOREIGN KEY (workspace_id, workspace_member_id) REFERENCES workspace_members(workspace_id, id)`
- `workspace_members` → `users` melalui `FOREIGN KEY (user_id) REFERENCES users(id)`
- `workspace_members` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `workspace_settings` → `workspaces` melalui `FOREIGN KEY (workspace_id) REFERENCES workspaces(id)`
- `workspaces` → `workspace_members` melalui `FOREIGN KEY (id, owner_id, owner_active) REFERENCES workspace_members(workspace_id, user_id, is_active) DEFERRABLE INITIALLY DEFERRED`
- `workspaces` → `users` melalui `FOREIGN KEY (owner_id) REFERENCES users(id)`

## cineku_engine

Tidak ada FK lintas database atau antar tabel Engine.
