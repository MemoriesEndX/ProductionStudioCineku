# Indeks PostgreSQL

Indeks parsial pending_events dan pending_processing mendukung antrean berdasarkan waktu ketersediaan. Indeks unik juga mencakup indeks pendukung PK dan UNIQUE.

## cineku_studio

```sql
CREATE UNIQUE INDEX account_events_pkey ON public.account_events USING btree (id);
CREATE INDEX account_events_user_id_occurred_at_idx ON public.account_events USING btree (user_id, occurred_at);
CREATE INDEX activity_logs_correlation_id_idx ON public.activity_logs USING btree (correlation_id);
CREATE UNIQUE INDEX activity_logs_pkey ON public.activity_logs USING btree (id);
CREATE INDEX activity_logs_workspace_id_actor_id_idx ON public.activity_logs USING btree (workspace_id, actor_id);
CREATE INDEX activity_logs_workspace_id_occurred_at_idx ON public.activity_logs USING btree (workspace_id, occurred_at);
CREATE INDEX audit_logs_correlation_id_idx ON public.audit_logs USING btree (correlation_id);
CREATE UNIQUE INDEX audit_logs_pkey ON public.audit_logs USING btree (id);
CREATE INDEX audit_logs_workspace_id_actor_id_idx ON public.audit_logs USING btree (workspace_id, actor_id);
CREATE INDEX audit_logs_workspace_id_occurred_at_idx ON public.audit_logs USING btree (workspace_id, occurred_at);
CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);
CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);
CREATE UNIQUE INDEX cache_locks_pkey ON public.cache_locks USING btree (key);
CREATE UNIQUE INDEX cache_pkey ON public.cache USING btree (key);
CREATE UNIQUE INDEX crew_positions_department_id_name_key ON public.crew_positions USING btree (department_id, name);
CREATE UNIQUE INDEX crew_positions_pkey ON public.crew_positions USING btree (id);
CREATE INDEX crew_positions_workspace_id_department_id_idx ON public.crew_positions USING btree (workspace_id, department_id);
CREATE UNIQUE INDEX departments_pkey ON public.departments USING btree (id);
CREATE UNIQUE INDEX departments_workspace_id_id_key ON public.departments USING btree (workspace_id, id);
CREATE UNIQUE INDEX departments_workspace_id_name_key ON public.departments USING btree (workspace_id, name);
CREATE UNIQUE INDEX failed_jobs_pkey ON public.failed_jobs USING btree (id);
CREATE UNIQUE INDEX failed_jobs_uuid_unique ON public.failed_jobs USING btree (uuid);
CREATE UNIQUE INDEX job_batches_pkey ON public.job_batches USING btree (id);
CREATE UNIQUE INDEX jobs_pkey ON public.jobs USING btree (id);
CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);
CREATE UNIQUE INDEX migrations_pkey ON public.migrations USING btree (id);
CREATE UNIQUE INDEX outbox_events_event_id_key ON public.outbox_events USING btree (event_id);
CREATE UNIQUE INDEX outbox_events_pkey ON public.outbox_events USING btree (id);
CREATE INDEX outbox_events_workspace_id_project_id_idx ON public.outbox_events USING btree (workspace_id, project_id);
CREATE UNIQUE INDEX password_reset_tokens_pkey ON public.password_reset_tokens USING btree (email);
CREATE INDEX pending_events ON public.outbox_events USING btree (available_at, id) WHERE (status = 'pending'::text);
CREATE UNIQUE INDEX pending_invitation ON public.workspace_invitations USING btree (workspace_id, lower(email)) WHERE (status = 'pending'::text);
CREATE UNIQUE INDEX permissions_code_key ON public.permissions USING btree (code);
CREATE UNIQUE INDEX permissions_pkey ON public.permissions USING btree (id);
CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);
CREATE UNIQUE INDEX personal_access_tokens_pkey ON public.personal_access_tokens USING btree (id);
CREATE UNIQUE INDEX personal_access_tokens_token_unique ON public.personal_access_tokens USING btree (token);
CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);
CREATE UNIQUE INDEX production_phases_pkey ON public.production_phases USING btree (id);
CREATE UNIQUE INDEX production_phases_project_custom_code_unique ON public.production_phases USING btree (project_id, code) WHERE (phase_type = 'custom'::text);
CREATE UNIQUE INDEX production_phases_project_standard_code_unique ON public.production_phases USING btree (project_id, code) WHERE (phase_type = 'standard'::text);
CREATE UNIQUE INDEX production_phases_workspace_id_project_id_id_key ON public.production_phases USING btree (workspace_id, project_id, id);
CREATE UNIQUE INDEX project_members_pkey ON public.project_members USING btree (id);
CREATE UNIQUE INDEX project_members_project_id_workspace_member_id_key ON public.project_members USING btree (project_id, workspace_member_id);
CREATE UNIQUE INDEX project_members_workspace_id_unique ON public.project_members USING btree (workspace_id, id);
CREATE INDEX project_members_workspace_id_workspace_member_id_idx ON public.project_members USING btree (workspace_id, workspace_member_id);
CREATE UNIQUE INDEX project_milestones_pkey ON public.project_milestones USING btree (id);
CREATE INDEX project_milestones_project_id_status_due_date_idx ON public.project_milestones USING btree (project_id, status, due_date);
CREATE INDEX project_milestones_workspace_id_project_id_production_phase_idx ON public.project_milestones USING btree (workspace_id, project_id, production_phase_id);
CREATE UNIQUE INDEX project_settings_pkey ON public.project_settings USING btree (id);
CREATE UNIQUE INDEX project_settings_project_id_key ON public.project_settings USING btree (project_id);
CREATE UNIQUE INDEX project_status_histories_pkey ON public.project_status_histories USING btree (id);
CREATE INDEX project_status_histories_project_id_changed_at_idx ON public.project_status_histories USING btree (project_id, changed_at);
CREATE INDEX project_status_histories_workspace_id_changed_by_idx ON public.project_status_histories USING btree (workspace_id, changed_by);
CREATE UNIQUE INDEX project_tag_assignments_pkey ON public.project_tag_assignments USING btree (id);
CREATE UNIQUE INDEX project_tag_assignments_project_id_project_tag_id_key ON public.project_tag_assignments USING btree (project_id, project_tag_id);
CREATE INDEX project_tag_assignments_workspace_id_project_tag_id_idx ON public.project_tag_assignments USING btree (workspace_id, project_tag_id);
CREATE UNIQUE INDEX project_tags_pkey ON public.project_tags USING btree (id);
CREATE UNIQUE INDEX project_tags_workspace_id_id_key ON public.project_tags USING btree (workspace_id, id);
CREATE UNIQUE INDEX project_tags_workspace_id_name_key ON public.project_tags USING btree (workspace_id, name);
CREATE UNIQUE INDEX project_tags_workspace_normalized_name_unique ON public.project_tags USING btree (workspace_id, normalized_name);
CREATE UNIQUE INDEX projects_pkey ON public.projects USING btree (id);
CREATE INDEX projects_workspace_archived_idx ON public.projects USING btree (workspace_id, archived_at);
CREATE INDEX projects_workspace_id_created_by_idx ON public.projects USING btree (workspace_id, created_by);
CREATE UNIQUE INDEX projects_workspace_id_id_key ON public.projects USING btree (workspace_id, id);
CREATE UNIQUE INDEX projects_workspace_id_project_code_key ON public.projects USING btree (workspace_id, project_code);
CREATE UNIQUE INDEX projects_workspace_id_slug_key ON public.projects USING btree (workspace_id, slug);
CREATE INDEX projects_workspace_id_status_idx ON public.projects USING btree (workspace_id, status);
CREATE UNIQUE INDEX projects_workspace_idempotency_key_unique ON public.projects USING btree (workspace_id, idempotency_key) WHERE (idempotency_key IS NOT NULL);
CREATE INDEX projects_workspace_lifecycle_idx ON public.projects USING btree (workspace_id, lifecycle_stage);
CREATE INDEX role_permissions_permission_id_idx ON public.role_permissions USING btree (permission_id);
CREATE UNIQUE INDEX role_permissions_pkey ON public.role_permissions USING btree (id);
CREATE UNIQUE INDEX role_permissions_role_id_permission_id_key ON public.role_permissions USING btree (role_id, permission_id);
CREATE INDEX role_permissions_workspace_id_role_id_idx ON public.role_permissions USING btree (workspace_id, role_id);
CREATE UNIQUE INDEX roles_pkey ON public.roles USING btree (id);
CREATE UNIQUE INDEX roles_workspace_id_code_key ON public.roles USING btree (workspace_id, code);
CREATE UNIQUE INDEX roles_workspace_id_id_key ON public.roles USING btree (workspace_id, id);
CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);
CREATE UNIQUE INDEX sessions_pkey ON public.sessions USING btree (id);
CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);
CREATE UNIQUE INDEX system_role_code ON public.roles USING btree (code) WHERE is_template;
CREATE UNIQUE INDEX user_profiles_pkey ON public.user_profiles USING btree (id);
CREATE UNIQUE INDEX user_profiles_user_id_key ON public.user_profiles USING btree (user_id);
CREATE UNIQUE INDEX users_email_unique ON public.users USING btree (email);
CREATE UNIQUE INDEX users_normalized_email ON public.users USING btree (lower(btrim((email)::text)));
CREATE UNIQUE INDEX users_pkey ON public.users USING btree (id);
CREATE UNIQUE INDEX workspace_invitations_pkey ON public.workspace_invitations USING btree (id);
CREATE UNIQUE INDEX workspace_invitations_token_hash_key ON public.workspace_invitations USING btree (token_hash);
CREATE INDEX workspace_invitations_workspace_id_invited_by_idx ON public.workspace_invitations USING btree (workspace_id, invited_by);
CREATE INDEX workspace_invitations_workspace_id_role_id_idx ON public.workspace_invitations USING btree (workspace_id, role_id);
CREATE INDEX workspace_invitations_workspace_id_status_expires_at_idx ON public.workspace_invitations USING btree (workspace_id, status, expires_at);
CREATE UNIQUE INDEX workspace_member_roles_pkey ON public.workspace_member_roles USING btree (id);
CREATE INDEX workspace_member_roles_workspace_id_role_id_idx ON public.workspace_member_roles USING btree (workspace_id, role_id);
CREATE INDEX workspace_member_roles_workspace_id_workspace_member_id_idx ON public.workspace_member_roles USING btree (workspace_id, workspace_member_id);
CREATE UNIQUE INDEX workspace_member_roles_workspace_member_id_role_id_key ON public.workspace_member_roles USING btree (workspace_member_id, role_id);
CREATE UNIQUE INDEX workspace_members_pkey ON public.workspace_members USING btree (id);
CREATE INDEX workspace_members_user_id_status_idx ON public.workspace_members USING btree (user_id, status);
CREATE UNIQUE INDEX workspace_members_workspace_id_id_key ON public.workspace_members USING btree (workspace_id, id);
CREATE UNIQUE INDEX workspace_members_workspace_id_user_id_is_active_key ON public.workspace_members USING btree (workspace_id, user_id, is_active);
CREATE UNIQUE INDEX workspace_members_workspace_id_user_id_key ON public.workspace_members USING btree (workspace_id, user_id);
CREATE UNIQUE INDEX workspace_settings_pkey ON public.workspace_settings USING btree (id);
CREATE UNIQUE INDEX workspace_settings_workspace_id_key ON public.workspace_settings USING btree (workspace_id);
CREATE INDEX workspaces_owner_id_idx ON public.workspaces USING btree (owner_id);
CREATE UNIQUE INDEX workspaces_pkey ON public.workspaces USING btree (id);
CREATE UNIQUE INDEX workspaces_slug_key ON public.workspaces USING btree (slug);
```

## cineku_engine

```sql
CREATE INDEX pending_processing ON public.processing_jobs USING btree (available_at, id) WHERE (status = 'pending'::text);
CREATE UNIQUE INDEX processed_events_pkey ON public.processed_events USING btree (event_id);
CREATE INDEX processed_events_processed_at_idx ON public.processed_events USING btree (processed_at);
CREATE UNIQUE INDEX processing_jobs_pkey ON public.processing_jobs USING btree (id);
CREATE INDEX processing_jobs_workspace_id_project_id_status_idx ON public.processing_jobs USING btree (workspace_id, project_id, status);
CREATE UNIQUE INDEX schema_versions_pkey ON public.schema_versions USING btree (version);
```
