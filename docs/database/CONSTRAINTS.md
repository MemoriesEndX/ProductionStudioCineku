# Batasan PostgreSQL

Kunci, pemeriksaan dan referensi tervalidasi. NOT NULL tercantum dalam kamus data.

## cineku_studio

### account_events

```sql
CONSTRAINT account_events_action_check CHECK ((action = ANY (ARRAY['registered'::text, 'login'::text, 'login_failed'::text, 'logout'::text, 'password_reset'::text, 'password_changed'::text, 'verified'::text, 'profile_updated'::text])))
CONSTRAINT account_events_pkey PRIMARY KEY (id)
CONSTRAINT account_events_user_id_fkey FOREIGN KEY (user_id) REFERENCES users(id)
```

### activity_logs

```sql
CONSTRAINT activity_logs_action_check CHECK ((action = ANY (ARRAY['created'::text, 'updated'::text, 'deleted'::text, 'restored'::text, 'assigned'::text, 'revoked'::text])))
CONSTRAINT activity_logs_entity_id_check CHECK ((entity_id ~ '^([0-9]{1,19}|[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12})$'::text))
CONSTRAINT activity_logs_entity_type_check CHECK ((entity_type = ANY (ARRAY['workspace'::text, 'project'::text, 'member'::text, 'role'::text, 'invitation'::text, 'milestone'::text, 'user'::text, 'phase'::text, 'tag'::text, 'crew'::text, 'department'::text, 'position'::text, 'assignment'::text, 'availability'::text, 'rate'::text, 'contract'::text, 'task'::text, 'workflow'::text, 'comment'::text, 'label'::text, 'schedule'::text, 'calendar'::text, 'baseline'::text, 'screenplay'::text, 'scene'::text, 'character'::text, 'location'::text, 'breakdown'::text, 'shot'::text, 'shooting_unit'::text, 'shooting_day'::text, 'shooting_strip'::text, 'call_sheet'::text, 'shot_execution'::text, 'take'::text, 'continuity_note'::text, 'production_issue'::text, 'production_report'::text, 'budget'::text, 'budget_version'::text, 'budget_line'::text, 'commitment'::text, 'cost_commitment'::text, 'expense'::text, 'expense_reversal'::text, 'petty_cash'::text, 'finance'::text, 'postproduction'::text, 'deliverable'::text, 'asset'::text, 'asset_folder'::text, 'asset_version'::text, 'storage'::text])))
CONSTRAINT activity_logs_event_name_check CHECK ((event_name = ANY (ARRAY['workspace.created'::text, 'workspace.updated'::text, 'ownership.transferred'::text, 'invitation.created'::text, 'invitation.resent'::text, 'invitation.revoked'::text, 'invitation.accepted'::text, 'membership.updated'::text, 'membership.removed'::text, 'roles.assigned'::text, 'project.created'::text, 'project.updated'::text, 'project.status_changed'::text, 'project.lifecycle_changed'::text, 'project.archived'::text, 'project.restored'::text, 'project.settings_updated'::text, 'project.member_assigned'::text, 'project.member_updated'::text, 'project.member_removed'::text, 'phase.created'::text, 'phase.updated'::text, 'phase.reordered'::text, 'phase.deleted'::text, 'milestone.created'::text, 'milestone.updated'::text, 'milestone.completed'::text, 'milestone.reopened'::text, 'milestone.deleted'::text, 'project.tags_updated'::text, 'crew.created'::text, 'crew.updated'::text, 'crew.archived'::text, 'crew.restored'::text, 'crew.linked'::text, 'department.created'::text, 'department.updated'::text, 'department.archived'::text, 'department.restored'::text, 'position.created'::text, 'position.updated'::text, 'position.archived'::text, 'position.restored'::text, 'assignment.created'::text, 'assignment.updated'::text, 'assignment.status_changed'::text, 'assignment.cancelled'::text, 'department.leadership_changed'::text, 'availability.created'::text, 'availability.updated'::text, 'availability.deleted'::text, 'availability.conflict_overridden'::text, 'rate.created'::text, 'rate.updated'::text, 'rate.archived'::text, 'contract.created'::text, 'contract.updated'::text, 'task.created'::text, 'task.updated'::text, 'task.moved'::text, 'task.status_changed'::text, 'task.assigned'::text, 'task.unassigned'::text, 'task.archived'::text, 'task.restored'::text, 'task.dependency_added'::text, 'task.dependency_removed'::text, 'task.dependency_overridden'::text, 'workflow.status_created'::text, 'workflow.status_updated'::text, 'workflow.reordered'::text, 'workflow.status_archived'::text, 'workflow.status_restored'::text, 'comment.created'::text, 'comment.updated'::text, 'comment.deleted'::text, 'schedule.settings_updated'::text, 'schedule.applied'::text, 'calendar.created'::text, 'calendar.updated'::text, 'calendar.archived'::text, 'calendar.event_created'::text, 'calendar.event_updated'::text, 'calendar.event_archived'::text, 'baseline.created'::text, 'baseline.archived'::text, 'screenplay.created'::text, 'screenplay.updated'::text, 'screenplay.archived'::text, 'screenplay.revision_created'::text, 'screenplay.revision_published'::text, 'screenplay.import_applied'::text, 'scene.created'::text, 'scene.updated'::text, 'scene.reordered'::text, 'scene.archived'::text, 'character.created'::text, 'character.updated'::text, 'character.archived'::text, 'location.created'::text, 'location.updated'::text, 'location.archived'::text, 'breakdown.category_created'::text, 'breakdown.element_created'::text, 'breakdown.element_updated'::text, 'breakdown.updated'::text, 'shot.created'::text, 'shot.updated'::text, 'shot.status_changed'::text, 'shot.approved'::text, 'shot.reordered'::text, 'shot.archived'::text, 'shooting_unit.created'::text, 'shooting_unit.updated'::text, 'shooting_unit.archived'::text, 'shooting_day.created'::text, 'shooting_day.updated'::text, 'shooting_day.status_changed'::text, 'shooting_day.wrapped'::text, 'shooting_day.archived'::text, 'shooting_strip.created'::text, 'shooting_strip.reordered'::text, 'shooting_strip.deleted'::text, 'call_sheet.created'::text, 'call_sheet.updated'::text, 'call_sheet.published'::text, 'shot_execution.created'::text, 'shot_execution.updated'::text, 'take.created'::text, 'take.updated'::text, 'take.selected'::text, 'continuity_note.created'::text, 'production_issue.created'::text, 'production_issue.updated'::text, 'production_report.finalized'::text, 'budget.created'::text, 'budget.version_created'::text, 'budget.line_updated'::text, 'budget.submitted'::text, 'budget.approved'::text, 'budget.rejected'::text, 'budget.amended'::text, 'commitment.created'::text, 'commitment.consumed'::text, 'commitment.released'::text, 'commitment.cancelled'::text, 'expense.created'::text, 'expense.updated'::text, 'expense.submitted'::text, 'expense.approved'::text, 'expense.rejected'::text, 'expense.returned'::text, 'expense.recognized'::text, 'expense.cancelled'::text, 'expense.reversed'::text, 'petty_cash.created'::text, 'petty_cash.transaction_recorded'::text, 'petty_cash.reconciled'::text, 'petty_cash.closed'::text, 'finance.budget_override'::text, 'postproduction.handoff_created'::text, 'postproduction.handoff_submitted'::text, 'postproduction.handoff_accepted'::text, 'postproduction.handoff_returned'::text, 'postproduction.work_item_created'::text, 'postproduction.work_item_transitioned'::text, 'postproduction.work_item_archived'::text, 'postproduction.version_submitted'::text, 'postproduction.version_approved'::text, 'postproduction.picture_lock_reopened'::text, 'postproduction.review_opened'::text, 'postproduction.review_decision_recorded'::text, 'postproduction.comment_added'::text, 'postproduction.comment_status_changed'::text, 'deliverable.created'::text, 'deliverable.spec_updated'::text, 'deliverable.qc_updated'::text, 'deliverable.delivered'::text, 'deliverable.accepted'::text, 'deliverable.returned'::text, 'asset.created'::text, 'asset.updated'::text, 'asset.upload_initiated'::text, 'asset.upload_completed'::text, 'asset.upload_failed'::text, 'asset.upload_aborted'::text, 'asset.version_created'::text, 'asset.version_promoted'::text, 'asset.linked'::text, 'asset.unlinked'::text, 'asset.archived'::text, 'asset.trashed'::text, 'asset.restored'::text, 'asset.purge_requested'::text, 'asset.purged'::text, 'asset.purge_failed'::text, 'asset_folder.created'::text, 'asset_folder.updated'::text, 'asset_folder.archived'::text, 'asset_folder.restored'::text, 'storage.quota_updated'::text, 'storage.reconciliation_detected'::text])))
CONSTRAINT activity_logs_metadata_check CHECK (((jsonb_typeof(metadata) = 'object'::text) AND ((metadata - ARRAY['status'::text, 'lifecycle_stage'::text, 'reason'::text, 'count'::text, 'entity_title'::text]) = '{}'::jsonb) AND ((NOT (metadata ? 'status'::text)) OR ((metadata ->> 'status'::text) = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text, 'suspended'::text, 'pending'::text, 'revoked'::text, 'accepted'::text, 'expired'::text, 'left'::text, 'in_progress'::text, 'skipped'::text, 'proposed'::text, 'contacted'::text, 'pending_confirmation'::text, 'confirmed'::text, 'declined'::text, 'available'::text, 'tentative'::text, 'unavailable'::text, 'sent'::text, 'under_review'::text, 'signed'::text, 'terminated'::text])))))
CONSTRAINT activity_logs_new_values_check CHECK (((jsonb_typeof(new_values) = 'object'::text) AND ((new_values - ARRAY['status'::text, 'lifecycle_stage'::text, 'title'::text, 'visibility'::text, 'responsibility'::text]) = '{}'::jsonb) AND ((NOT (new_values ? 'status'::text)) OR ((new_values ->> 'status'::text) = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text, 'suspended'::text, 'pending'::text, 'revoked'::text, 'accepted'::text, 'expired'::text, 'left'::text, 'in_progress'::text, 'skipped'::text, 'proposed'::text, 'contacted'::text, 'pending_confirmation'::text, 'confirmed'::text, 'declined'::text, 'available'::text, 'tentative'::text, 'unavailable'::text, 'sent'::text, 'under_review'::text, 'signed'::text, 'terminated'::text])))))
CONSTRAINT activity_logs_pkey PRIMARY KEY (id)
CONSTRAINT activity_logs_previous_values_check CHECK (((jsonb_typeof(previous_values) = 'object'::text) AND ((previous_values - ARRAY['status'::text, 'lifecycle_stage'::text, 'title'::text, 'visibility'::text, 'responsibility'::text]) = '{}'::jsonb) AND ((NOT (previous_values ? 'status'::text)) OR ((previous_values ->> 'status'::text) = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text, 'suspended'::text, 'pending'::text, 'revoked'::text, 'accepted'::text, 'expired'::text, 'left'::text, 'in_progress'::text, 'skipped'::text, 'proposed'::text, 'contacted'::text, 'pending_confirmation'::text, 'confirmed'::text, 'declined'::text, 'available'::text, 'tentative'::text, 'unavailable'::text, 'sent'::text, 'under_review'::text, 'signed'::text, 'terminated'::text])))))
CONSTRAINT activity_logs_workspace_id_actor_id_fkey FOREIGN KEY (workspace_id, actor_id) REFERENCES workspace_members(workspace_id, user_id)
CONSTRAINT activity_logs_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
```

### asset_folders

```sql
CONSTRAINT asset_folders_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT asset_folders_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT asset_folders_depth_check CHECK (((depth >= 0) AND (depth <= 12)))
CONSTRAINT asset_folders_no_self_parent CHECK (((parent_id IS NULL) OR (parent_id <> id)))
CONSTRAINT asset_folders_pkey PRIMARY KEY (id)
CONSTRAINT asset_folders_version_check CHECK ((version >= 1))
CONSTRAINT asset_folders_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_folders_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT asset_folders_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT asset_folders_workspace_id_project_id_parent_id_fkey FOREIGN KEY (workspace_id, project_id, parent_id) REFERENCES asset_folders(workspace_id, project_id, id)
```

### asset_lifecycle_histories

```sql
CONSTRAINT asset_lifecycle_histories_actor_id_fkey FOREIGN KEY (actor_id) REFERENCES users(id)
CONSTRAINT asset_lifecycle_histories_pkey PRIMARY KEY (id)
CONSTRAINT asset_lifecycle_histories_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_lifecycle_histories_workspace_id_project_id_asset_id_fkey FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id)
```

### asset_links

```sql
CONSTRAINT asset_links_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT asset_links_entity_type_check CHECK (((entity_type)::text = ANY ((ARRAY['project'::character varying, 'screenplay'::character varying, 'screenplay_revision'::character varying, 'scene'::character varying, 'shot'::character varying, 'shooting_day'::character varying, 'shot_execution'::character varying, 'take'::character varying, 'task'::character varying, 'postproduction_work_item'::character varying, 'postproduction_version'::character varying, 'deliverable'::character varying])::text[])))
CONSTRAINT asset_links_pkey PRIMARY KEY (id)
CONSTRAINT asset_links_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_links_workspace_id_project_id_asset_id_fkey FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id)
CONSTRAINT asset_links_workspace_id_project_id_asset_version_id_entity_key UNIQUE (workspace_id, project_id, asset_version_id, entity_type, entity_id, role)
CONSTRAINT asset_links_workspace_id_project_id_asset_version_id_fkey FOREIGN KEY (workspace_id, project_id, asset_version_id) REFERENCES asset_versions(workspace_id, project_id, id)
CONSTRAINT asset_links_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
```

### asset_objects

```sql
CONSTRAINT asset_objects_actual_bytes_check CHECK (((actual_byte_size IS NULL) OR (actual_byte_size >= 0)))
CONSTRAINT asset_objects_checksum_alg_check CHECK (((checksum_algorithm)::text = 'sha256'::text))
CONSTRAINT asset_objects_expected_bytes_check CHECK ((expected_byte_size >= 0))
CONSTRAINT asset_objects_object_key_key UNIQUE (object_key)
CONSTRAINT asset_objects_pkey PRIMARY KEY (id)
CONSTRAINT asset_objects_scan_status_check CHECK (((scan_status)::text = ANY ((ARRAY['not_scanned'::character varying, 'pending'::character varying, 'clean'::character varying, 'quarantined'::character varying, 'rejected'::character varying])::text[])))
CONSTRAINT asset_objects_storage_state_check CHECK (((storage_state)::text = ANY ((ARRAY['pending'::character varying, 'stored'::character varying, 'verified'::character varying, 'missing'::character varying, 'purged'::character varying, 'purge_failed'::character varying])::text[])))
CONSTRAINT asset_objects_verification_status_check CHECK (((verification_status)::text = ANY ((ARRAY['pending'::character varying, 'verified'::character varying, 'failed'::character varying, 'mismatch'::character varying])::text[])))
CONSTRAINT asset_objects_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_objects_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT asset_objects_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### asset_purge_requests

```sql
CONSTRAINT apr_freed_bytes_check CHECK ((freed_bytes >= 0))
CONSTRAINT apr_status_check CHECK (((status)::text = ANY ((ARRAY['requested'::character varying, 'purging'::character varying, 'purged'::character varying, 'failed'::character varying, 'rejected'::character varying])::text[])))
CONSTRAINT asset_purge_requests_pkey PRIMARY KEY (id)
CONSTRAINT asset_purge_requests_requested_by_fkey FOREIGN KEY (requested_by) REFERENCES users(id)
CONSTRAINT asset_purge_requests_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_purge_requests_workspace_id_project_id_asset_id_fkey FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id)
CONSTRAINT asset_purge_requests_workspace_id_project_id_object_id_fkey FOREIGN KEY (workspace_id, project_id, object_id) REFERENCES asset_objects(workspace_id, project_id, id)
```

### asset_tag_assignments

```sql
CONSTRAINT asset_tag_assignments_pkey PRIMARY KEY (asset_id, tag_id)
CONSTRAINT asset_tag_assignments_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_tag_assignments_workspace_id_project_id_asset_id_fkey FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id)
CONSTRAINT asset_tag_assignments_workspace_id_project_id_tag_id_fkey FOREIGN KEY (workspace_id, project_id, tag_id) REFERENCES asset_tags(workspace_id, project_id, id)
```

### asset_tags

```sql
CONSTRAINT asset_tags_pkey PRIMARY KEY (id)
CONSTRAINT asset_tags_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_tags_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT asset_tags_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT asset_tags_workspace_id_project_id_normalized_name_key UNIQUE (workspace_id, project_id, normalized_name)
```

### asset_upload_parts

```sql
CONSTRAINT asset_upload_parts_pkey PRIMARY KEY (id)
CONSTRAINT asset_upload_parts_session_id_part_number_key UNIQUE (session_id, part_number)
CONSTRAINT asset_upload_parts_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_upload_parts_workspace_id_project_id_session_id_fkey FOREIGN KEY (workspace_id, project_id, session_id) REFERENCES asset_upload_sessions(workspace_id, project_id, id)
CONSTRAINT aup_byte_size_check CHECK ((byte_size > 0))
CONSTRAINT aup_part_number_check CHECK (((part_number >= 1) AND (part_number <= 10000)))
```

### asset_upload_sessions

```sql
CONSTRAINT asset_upload_sessions_actor_id_fkey FOREIGN KEY (actor_id) REFERENCES users(id)
CONSTRAINT asset_upload_sessions_pkey PRIMARY KEY (id)
CONSTRAINT asset_upload_sessions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_upload_sessions_workspace_id_project_id_asset_id_fkey FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id)
CONSTRAINT asset_upload_sessions_workspace_id_project_id_asset_versio_fkey FOREIGN KEY (workspace_id, project_id, asset_version_id) REFERENCES asset_versions(workspace_id, project_id, id)
CONSTRAINT asset_upload_sessions_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT asset_upload_sessions_workspace_id_project_id_folder_id_fkey FOREIGN KEY (workspace_id, project_id, folder_id) REFERENCES asset_folders(workspace_id, project_id, id)
CONSTRAINT asset_upload_sessions_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT asset_upload_sessions_workspace_id_project_id_object_id_fkey FOREIGN KEY (workspace_id, project_id, object_id) REFERENCES asset_objects(workspace_id, project_id, id)
CONSTRAINT aus_expected_bytes_check CHECK ((expected_byte_size >= 0))
CONSTRAINT aus_method_check CHECK (((upload_method)::text = ANY ((ARRAY['single_part'::character varying, 'multipart'::character varying])::text[])))
CONSTRAINT aus_part_count_check CHECK (((expected_part_count IS NULL) OR (expected_part_count >= 1)))
CONSTRAINT aus_part_size_check CHECK (((part_size_bytes IS NULL) OR (part_size_bytes > 0)))
CONSTRAINT aus_status_check CHECK (((status)::text = ANY ((ARRAY['initiated'::character varying, 'uploading'::character varying, 'uploaded'::character varying, 'verifying'::character varying, 'completed'::character varying, 'failed'::character varying, 'aborted'::character varying, 'expired'::character varying])::text[])))
CONSTRAINT aus_version_check CHECK ((version >= 1))
```

### asset_versions

```sql
CONSTRAINT asset_versions_byte_size_check CHECK ((byte_size >= 0))
CONSTRAINT asset_versions_number_check CHECK ((version_number >= 1))
CONSTRAINT asset_versions_pkey PRIMARY KEY (id)
CONSTRAINT asset_versions_scan_check CHECK (((scan_status)::text = ANY ((ARRAY['not_scanned'::character varying, 'pending'::character varying, 'clean'::character varying, 'quarantined'::character varying, 'rejected'::character varying])::text[])))
CONSTRAINT asset_versions_uploaded_by_fkey FOREIGN KEY (uploaded_by) REFERENCES users(id)
CONSTRAINT asset_versions_verification_check CHECK (((verification_status)::text = ANY ((ARRAY['pending'::character varying, 'verified'::character varying, 'failed'::character varying, 'mismatch'::character varying])::text[])))
CONSTRAINT asset_versions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT asset_versions_workspace_id_project_id_asset_id_fkey FOREIGN KEY (workspace_id, project_id, asset_id) REFERENCES assets(workspace_id, project_id, id)
CONSTRAINT asset_versions_workspace_id_project_id_asset_id_version_num_key UNIQUE (workspace_id, project_id, asset_id, version_number)
CONSTRAINT asset_versions_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT asset_versions_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT asset_versions_workspace_id_project_id_object_id_fkey FOREIGN KEY (workspace_id, project_id, object_id) REFERENCES asset_objects(workspace_id, project_id, id)
```

### assets

```sql
CONSTRAINT assets_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT assets_category_check CHECK (((category)::text = ANY ((ARRAY['camera_footage'::character varying, 'audio_recording'::character varying, 'production_still'::character varying, 'reference_image'::character varying, 'storyboard'::character varying, 'screenplay'::character varying, 'production_document'::character varying, 'call_sheet'::character varying, 'contract_document'::character varying, 'editing_output'::character varying, 'vfx_output'::character varying, 'sound_output'::character varying, 'color_grading_output'::character varying, 'subtitle'::character varying, 'master'::character varying, 'promotional_material'::character varying, 'other'::character varying])::text[])))
CONSTRAINT assets_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT assets_current_version_fk FOREIGN KEY (workspace_id, project_id, current_version_id) REFERENCES asset_versions(workspace_id, project_id, id)
CONSTRAINT assets_lifecycle_check CHECK (((lifecycle_state)::text = ANY ((ARRAY['active'::character varying, 'archived'::character varying, 'trashed'::character varying, 'purge_requested'::character varying, 'purging'::character varying, 'purged'::character varying, 'purge_failed'::character varying])::text[])))
CONSTRAINT assets_next_version_check CHECK ((next_version_number >= 1))
CONSTRAINT assets_pkey PRIMARY KEY (id)
CONSTRAINT assets_trashed_by_fkey FOREIGN KEY (trashed_by) REFERENCES users(id)
CONSTRAINT assets_version_check CHECK ((version >= 1))
CONSTRAINT assets_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT assets_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT assets_workspace_id_project_id_folder_id_fkey FOREIGN KEY (workspace_id, project_id, folder_id) REFERENCES asset_folders(workspace_id, project_id, id)
CONSTRAINT assets_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### audit_logs

```sql
CONSTRAINT audit_logs_action_check CHECK ((action = ANY (ARRAY['created'::text, 'updated'::text, 'deleted'::text, 'restored'::text, 'assigned'::text, 'revoked'::text])))
CONSTRAINT audit_logs_entity_id_check CHECK ((entity_id ~ '^([0-9]{1,19}|[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12})$'::text))
CONSTRAINT audit_logs_entity_type_check CHECK ((entity_type = ANY (ARRAY['workspace'::text, 'project'::text, 'member'::text, 'role'::text, 'invitation'::text, 'milestone'::text, 'user'::text, 'phase'::text, 'tag'::text, 'crew'::text, 'department'::text, 'position'::text, 'assignment'::text, 'availability'::text, 'rate'::text, 'contract'::text, 'task'::text, 'workflow'::text, 'comment'::text, 'label'::text, 'schedule'::text, 'calendar'::text, 'baseline'::text, 'screenplay'::text, 'scene'::text, 'character'::text, 'location'::text, 'breakdown'::text, 'shot'::text, 'shooting_unit'::text, 'shooting_day'::text, 'shooting_strip'::text, 'call_sheet'::text, 'shot_execution'::text, 'take'::text, 'continuity_note'::text, 'production_issue'::text, 'production_report'::text, 'budget'::text, 'budget_version'::text, 'budget_line'::text, 'commitment'::text, 'cost_commitment'::text, 'expense'::text, 'expense_reversal'::text, 'petty_cash'::text, 'finance'::text, 'postproduction'::text, 'deliverable'::text, 'asset'::text, 'asset_folder'::text, 'asset_version'::text, 'storage'::text])))
CONSTRAINT audit_logs_event_name_check CHECK ((event_name = ANY (ARRAY['workspace.created'::text, 'workspace.updated'::text, 'ownership.transferred'::text, 'invitation.created'::text, 'invitation.resent'::text, 'invitation.revoked'::text, 'invitation.accepted'::text, 'membership.updated'::text, 'membership.removed'::text, 'roles.assigned'::text, 'project.created'::text, 'project.updated'::text, 'project.status_changed'::text, 'project.lifecycle_changed'::text, 'project.archived'::text, 'project.restored'::text, 'project.settings_updated'::text, 'project.member_assigned'::text, 'project.member_updated'::text, 'project.member_removed'::text, 'phase.created'::text, 'phase.updated'::text, 'phase.reordered'::text, 'phase.deleted'::text, 'milestone.created'::text, 'milestone.updated'::text, 'milestone.completed'::text, 'milestone.reopened'::text, 'milestone.deleted'::text, 'project.tags_updated'::text, 'crew.created'::text, 'crew.updated'::text, 'crew.archived'::text, 'crew.restored'::text, 'crew.linked'::text, 'department.created'::text, 'department.updated'::text, 'department.archived'::text, 'department.restored'::text, 'position.created'::text, 'position.updated'::text, 'position.archived'::text, 'position.restored'::text, 'assignment.created'::text, 'assignment.updated'::text, 'assignment.status_changed'::text, 'assignment.cancelled'::text, 'department.leadership_changed'::text, 'availability.created'::text, 'availability.updated'::text, 'availability.deleted'::text, 'availability.conflict_overridden'::text, 'rate.created'::text, 'rate.updated'::text, 'rate.archived'::text, 'contract.created'::text, 'contract.updated'::text, 'task.created'::text, 'task.updated'::text, 'task.moved'::text, 'task.status_changed'::text, 'task.assigned'::text, 'task.unassigned'::text, 'task.archived'::text, 'task.restored'::text, 'task.dependency_added'::text, 'task.dependency_removed'::text, 'task.dependency_overridden'::text, 'workflow.status_created'::text, 'workflow.status_updated'::text, 'workflow.reordered'::text, 'workflow.status_archived'::text, 'workflow.status_restored'::text, 'comment.created'::text, 'comment.updated'::text, 'comment.deleted'::text, 'schedule.settings_updated'::text, 'schedule.applied'::text, 'calendar.created'::text, 'calendar.updated'::text, 'calendar.archived'::text, 'calendar.event_created'::text, 'calendar.event_updated'::text, 'calendar.event_archived'::text, 'baseline.created'::text, 'baseline.archived'::text, 'screenplay.created'::text, 'screenplay.updated'::text, 'screenplay.archived'::text, 'screenplay.revision_created'::text, 'screenplay.revision_published'::text, 'screenplay.import_applied'::text, 'scene.created'::text, 'scene.updated'::text, 'scene.reordered'::text, 'scene.archived'::text, 'character.created'::text, 'character.updated'::text, 'character.archived'::text, 'location.created'::text, 'location.updated'::text, 'location.archived'::text, 'breakdown.category_created'::text, 'breakdown.element_created'::text, 'breakdown.element_updated'::text, 'breakdown.updated'::text, 'shot.created'::text, 'shot.updated'::text, 'shot.status_changed'::text, 'shot.approved'::text, 'shot.reordered'::text, 'shot.archived'::text, 'shooting_unit.created'::text, 'shooting_unit.updated'::text, 'shooting_unit.archived'::text, 'shooting_day.created'::text, 'shooting_day.updated'::text, 'shooting_day.status_changed'::text, 'shooting_day.wrapped'::text, 'shooting_day.archived'::text, 'shooting_strip.created'::text, 'shooting_strip.reordered'::text, 'shooting_strip.deleted'::text, 'call_sheet.created'::text, 'call_sheet.updated'::text, 'call_sheet.published'::text, 'shot_execution.created'::text, 'shot_execution.updated'::text, 'take.created'::text, 'take.updated'::text, 'take.selected'::text, 'continuity_note.created'::text, 'production_issue.created'::text, 'production_issue.updated'::text, 'production_report.finalized'::text, 'budget.created'::text, 'budget.version_created'::text, 'budget.line_updated'::text, 'budget.submitted'::text, 'budget.approved'::text, 'budget.rejected'::text, 'budget.amended'::text, 'commitment.created'::text, 'commitment.consumed'::text, 'commitment.released'::text, 'commitment.cancelled'::text, 'expense.created'::text, 'expense.updated'::text, 'expense.submitted'::text, 'expense.approved'::text, 'expense.rejected'::text, 'expense.returned'::text, 'expense.recognized'::text, 'expense.cancelled'::text, 'expense.reversed'::text, 'petty_cash.created'::text, 'petty_cash.transaction_recorded'::text, 'petty_cash.reconciled'::text, 'petty_cash.closed'::text, 'finance.budget_override'::text, 'postproduction.handoff_created'::text, 'postproduction.handoff_submitted'::text, 'postproduction.handoff_accepted'::text, 'postproduction.handoff_returned'::text, 'postproduction.work_item_created'::text, 'postproduction.work_item_transitioned'::text, 'postproduction.work_item_archived'::text, 'postproduction.version_submitted'::text, 'postproduction.version_approved'::text, 'postproduction.picture_lock_reopened'::text, 'postproduction.review_opened'::text, 'postproduction.review_decision_recorded'::text, 'postproduction.comment_added'::text, 'postproduction.comment_status_changed'::text, 'deliverable.created'::text, 'deliverable.spec_updated'::text, 'deliverable.qc_updated'::text, 'deliverable.delivered'::text, 'deliverable.accepted'::text, 'deliverable.returned'::text, 'asset.created'::text, 'asset.updated'::text, 'asset.upload_initiated'::text, 'asset.upload_completed'::text, 'asset.upload_failed'::text, 'asset.upload_aborted'::text, 'asset.version_created'::text, 'asset.version_promoted'::text, 'asset.linked'::text, 'asset.unlinked'::text, 'asset.archived'::text, 'asset.trashed'::text, 'asset.restored'::text, 'asset.purge_requested'::text, 'asset.purged'::text, 'asset.purge_failed'::text, 'asset_folder.created'::text, 'asset_folder.updated'::text, 'asset_folder.archived'::text, 'asset_folder.restored'::text, 'storage.quota_updated'::text, 'storage.reconciliation_detected'::text])))
CONSTRAINT audit_logs_metadata_check CHECK (((jsonb_typeof(metadata) = 'object'::text) AND ((metadata - ARRAY['status'::text, 'lifecycle_stage'::text, 'reason'::text, 'count'::text, 'entity_title'::text]) = '{}'::jsonb) AND ((NOT (metadata ? 'status'::text)) OR ((metadata ->> 'status'::text) = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text, 'suspended'::text, 'pending'::text, 'revoked'::text, 'accepted'::text, 'expired'::text, 'left'::text, 'in_progress'::text, 'skipped'::text, 'proposed'::text, 'contacted'::text, 'pending_confirmation'::text, 'confirmed'::text, 'declined'::text, 'available'::text, 'tentative'::text, 'unavailable'::text, 'sent'::text, 'under_review'::text, 'signed'::text, 'terminated'::text])))))
CONSTRAINT audit_logs_new_values_check CHECK (((jsonb_typeof(new_values) = 'object'::text) AND ((new_values - ARRAY['status'::text, 'lifecycle_stage'::text, 'title'::text, 'visibility'::text, 'responsibility'::text]) = '{}'::jsonb) AND ((NOT (new_values ? 'status'::text)) OR ((new_values ->> 'status'::text) = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text, 'suspended'::text, 'pending'::text, 'revoked'::text, 'accepted'::text, 'expired'::text, 'left'::text, 'in_progress'::text, 'skipped'::text, 'proposed'::text, 'contacted'::text, 'pending_confirmation'::text, 'confirmed'::text, 'declined'::text, 'available'::text, 'tentative'::text, 'unavailable'::text, 'sent'::text, 'under_review'::text, 'signed'::text, 'terminated'::text])))))
CONSTRAINT audit_logs_pkey PRIMARY KEY (id)
CONSTRAINT audit_logs_previous_values_check CHECK (((jsonb_typeof(previous_values) = 'object'::text) AND ((previous_values - ARRAY['status'::text, 'lifecycle_stage'::text, 'title'::text, 'visibility'::text, 'responsibility'::text]) = '{}'::jsonb) AND ((NOT (previous_values ? 'status'::text)) OR ((previous_values ->> 'status'::text) = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text, 'suspended'::text, 'pending'::text, 'revoked'::text, 'accepted'::text, 'expired'::text, 'left'::text, 'in_progress'::text, 'skipped'::text, 'proposed'::text, 'contacted'::text, 'pending_confirmation'::text, 'confirmed'::text, 'declined'::text, 'available'::text, 'tentative'::text, 'unavailable'::text, 'sent'::text, 'under_review'::text, 'signed'::text, 'terminated'::text])))))
CONSTRAINT audit_logs_workspace_id_actor_id_fkey FOREIGN KEY (workspace_id, actor_id) REFERENCES workspace_members(workspace_id, user_id)
CONSTRAINT audit_logs_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
```

### breakdown_categories

```sql
CONSTRAINT breakdown_categories_code_check CHECK ((btrim(code) <> ''::text))
CONSTRAINT breakdown_categories_department_id_fkey FOREIGN KEY (department_id) REFERENCES departments(id)
CONSTRAINT breakdown_categories_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT breakdown_categories_pkey PRIMARY KEY (id)
CONSTRAINT breakdown_categories_project_id_code_key UNIQUE (project_id, code)
CONSTRAINT breakdown_categories_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT breakdown_categories_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT breakdown_categories_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### breakdown_elements

```sql
CONSTRAINT breakdown_elements_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT breakdown_elements_department_id_fkey FOREIGN KEY (department_id) REFERENCES departments(id)
CONSTRAINT breakdown_elements_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT breakdown_elements_pkey PRIMARY KEY (id)
CONSTRAINT breakdown_elements_status_check CHECK ((status = ANY (ARRAY['active'::text, 'archived'::text])))
CONSTRAINT breakdown_elements_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT breakdown_elements_workspace_id_project_id_category_id_fkey FOREIGN KEY (workspace_id, project_id, category_id) REFERENCES breakdown_categories(workspace_id, project_id, id)
CONSTRAINT breakdown_elements_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### budget_categories

```sql
CONSTRAINT budget_categories_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT budget_categories_pkey PRIMARY KEY (id)
CONSTRAINT budget_categories_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
CONSTRAINT budget_categories_ws_proj_code_unique UNIQUE (workspace_id, project_id, code)
CONSTRAINT budget_categories_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### budget_line_items

```sql
CONSTRAINT budget_line_items_amounts_check CHECK (((quantity >= (0)::numeric) AND (unit_cost >= (0)::numeric) AND (estimated_amount >= (0)::numeric)))
CONSTRAINT budget_line_items_cat_fk FOREIGN KEY (workspace_id, project_id, budget_category_id) REFERENCES budget_categories(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT budget_line_items_pkey PRIMARY KEY (id)
CONSTRAINT budget_line_items_unit_check CHECK (((unit)::text = ANY ((ARRAY['item'::character varying, 'person'::character varying, 'hour'::character varying, 'day'::character varying, 'week'::character varying, 'project'::character varying, 'custom'::character varying])::text[])))
CONSTRAINT budget_line_items_ver_code_unique UNIQUE (budget_version_id, cost_code)
CONSTRAINT budget_line_items_ver_fk FOREIGN KEY (workspace_id, project_id, budget_version_id) REFERENCES budget_versions(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT budget_line_items_ver_key_unique UNIQUE (budget_version_id, logical_key)
```

### budget_versions

```sql
CONSTRAINT budget_versions_approved_by_fkey FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT budget_versions_budget_fk FOREIGN KEY (workspace_id, project_id, project_budget_id) REFERENCES project_budgets(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT budget_versions_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT budget_versions_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT budget_versions_num_unique UNIQUE (project_budget_id, version_number)
CONSTRAINT budget_versions_pkey PRIMARY KEY (id)
CONSTRAINT budget_versions_rejected_by_fkey FOREIGN KEY (rejected_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT budget_versions_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'submitted'::character varying, 'approved'::character varying, 'rejected'::character varying, 'superseded'::character varying, 'archived'::character varying])::text[])))
CONSTRAINT budget_versions_submitted_by_fkey FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT budget_versions_total_check CHECK ((total_amount >= (0)::numeric))
CONSTRAINT budget_versions_version_check CHECK (((version_number >= 1) AND (version >= 1)))
CONSTRAINT budget_versions_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### cache

```sql
CONSTRAINT cache_pkey PRIMARY KEY (key)
```

### cache_locks

```sql
CONSTRAINT cache_locks_pkey PRIMARY KEY (key)
```

### call_sheet_revisions

```sql
CONSTRAINT call_sheet_revisions_call_sheet_id_revision_number_key UNIQUE (call_sheet_id, revision_number)
CONSTRAINT call_sheet_revisions_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT call_sheet_revisions_pkey PRIMARY KEY (id)
CONSTRAINT call_sheet_revisions_published_by_fkey FOREIGN KEY (published_by) REFERENCES users(id)
CONSTRAINT call_sheet_revisions_revision_number_check CHECK ((revision_number >= 1))
CONSTRAINT call_sheet_revisions_snapshot_json_check CHECK ((jsonb_typeof(snapshot_json) = 'object'::text))
CONSTRAINT call_sheet_revisions_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'published'::text, 'superseded'::text, 'cancelled'::text])))
CONSTRAINT call_sheet_revisions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT call_sheet_revisions_workspace_id_project_id_call_sheet_id_fkey FOREIGN KEY (workspace_id, project_id, call_sheet_id) REFERENCES call_sheets(workspace_id, project_id, id)
```

### call_sheets

```sql
CONSTRAINT call_sheets_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT call_sheets_next_revision_number_check CHECK ((next_revision_number >= 1))
CONSTRAINT call_sheets_operational_contacts_check CHECK ((jsonb_typeof(operational_contacts) = 'array'::text))
CONSTRAINT call_sheets_pkey PRIMARY KEY (id)
CONSTRAINT call_sheets_shooting_day_id_key UNIQUE (shooting_day_id)
CONSTRAINT call_sheets_title_check CHECK ((btrim(title) <> ''::text))
CONSTRAINT call_sheets_version_check CHECK ((version >= 1))
CONSTRAINT call_sheets_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT call_sheets_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT call_sheets_workspace_id_project_id_shooting_day_id_fkey FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id)
```

### characters

```sql
CONSTRAINT characters_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT characters_casting_status_check CHECK ((casting_status = ANY (ARRAY['unassigned'::text, 'proposed'::text, 'audition_planned'::text, 'under_consideration'::text, 'confirmed'::text, 'released'::text])))
CONSTRAINT characters_character_type_check CHECK ((character_type = ANY (ARRAY['lead'::text, 'supporting'::text, 'minor'::text, 'background'::text, 'voice'::text, 'other'::text])))
CONSTRAINT characters_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT characters_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT characters_pkey PRIMARY KEY (id)
CONSTRAINT characters_workspace_id_crew_profile_id_fkey FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)
CONSTRAINT characters_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT characters_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT characters_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### continuity_notes

```sql
CONSTRAINT continuity_notes_body_check CHECK ((btrim(body) <> ''::text))
CONSTRAINT continuity_notes_category_check CHECK ((category = ANY (ARRAY['wardrobe'::text, 'makeup_hair'::text, 'props'::text, 'blocking'::text, 'performance'::text, 'camera'::text, 'lighting'::text, 'general'::text])))
CONSTRAINT continuity_notes_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT continuity_notes_pkey PRIMARY KEY (id)
CONSTRAINT continuity_notes_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT continuity_notes_workspace_id_project_id_scene_id_fkey FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id)
CONSTRAINT continuity_notes_workspace_id_project_id_shooting_day_id_fkey FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id)
CONSTRAINT continuity_notes_workspace_id_project_id_shot_execution_id_fkey FOREIGN KEY (workspace_id, project_id, shot_execution_id) REFERENCES shot_executions(workspace_id, project_id, id)
```

### cost_commitments

```sql
CONSTRAINT cost_commitments_amounts_check CHECK (((original_amount > (0)::numeric) AND (consumed_amount >= (0)::numeric) AND (released_amount >= (0)::numeric) AND ((consumed_amount + released_amount) <= original_amount)))
CONSTRAINT cost_commitments_budget_fk FOREIGN KEY (workspace_id, project_id, project_budget_id) REFERENCES project_budgets(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT cost_commitments_cat_fk FOREIGN KEY (workspace_id, project_id, budget_category_id) REFERENCES budget_categories(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT cost_commitments_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT cost_commitments_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT cost_commitments_num_unique UNIQUE (workspace_id, project_id, commitment_number)
CONSTRAINT cost_commitments_pkey PRIMARY KEY (id)
CONSTRAINT cost_commitments_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'active'::character varying, 'partially_consumed'::character varying, 'fully_consumed'::character varying, 'released'::character varying, 'cancelled'::character varying])::text[])))
CONSTRAINT cost_commitments_version_check CHECK ((version >= 1))
CONSTRAINT cost_commitments_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### crew_assignments

```sql
CONSTRAINT crew_assignments_cancelled_by_fkey FOREIGN KEY (cancelled_by) REFERENCES users(id)
CONSTRAINT crew_assignments_check CHECK (((end_date IS NULL) OR (start_date IS NULL) OR (end_date >= start_date)))
CONSTRAINT crew_assignments_check1 CHECK (((actual_end_date IS NULL) OR (actual_start_date IS NULL) OR (actual_end_date >= actual_start_date)))
CONSTRAINT crew_assignments_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT crew_assignments_metadata_check CHECK ((jsonb_typeof(metadata) = 'object'::text))
CONSTRAINT crew_assignments_negotiated_rate_check CHECK (((negotiated_rate IS NULL) OR ((negotiated_rate >= (0)::numeric) AND (negotiated_rate <> 'NaN'::numeric))))
CONSTRAINT crew_assignments_pkey PRIMARY KEY (id)
CONSTRAINT crew_assignments_rate_currency_check CHECK (((rate_currency IS NULL) OR (rate_currency ~ '^[A-Z]{3}$'::text)))
CONSTRAINT crew_assignments_rate_unit_check CHECK (((rate_unit IS NULL) OR (rate_unit = ANY (ARRAY['hour'::text, 'day'::text, 'week'::text, 'project'::text]))))
CONSTRAINT crew_assignments_status_check CHECK ((status = ANY (ARRAY['proposed'::text, 'contacted'::text, 'pending_confirmation'::text, 'confirmed'::text, 'declined'::text, 'in_progress'::text, 'completed'::text, 'cancelled'::text])))
CONSTRAINT crew_assignments_workspace_id_crew_profile_id_fkey FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)
CONSTRAINT crew_assignments_workspace_id_department_id_crew_position__fkey FOREIGN KEY (workspace_id, department_id, crew_position_id) REFERENCES crew_positions(workspace_id, department_id, id)
CONSTRAINT crew_assignments_workspace_id_department_id_fkey FOREIGN KEY (workspace_id, department_id) REFERENCES departments(workspace_id, id)
CONSTRAINT crew_assignments_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT crew_assignments_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT crew_assignments_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### crew_availability

```sql
CONSTRAINT crew_availability_check CHECK ((end_date >= start_date))
CONSTRAINT crew_availability_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT crew_availability_pkey PRIMARY KEY (id)
CONSTRAINT crew_availability_status_check CHECK ((status = ANY (ARRAY['available'::text, 'tentative'::text, 'unavailable'::text])))
CONSTRAINT crew_availability_workspace_id_crew_profile_id_fkey FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)
CONSTRAINT crew_availability_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT crew_availability_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
```

### crew_contracts

```sql
CONSTRAINT crew_contracts_agreed_amount_check CHECK (((agreed_amount IS NULL) OR ((agreed_amount >= (0)::numeric) AND (agreed_amount <> 'NaN'::numeric))))
CONSTRAINT crew_contracts_check CHECK (((expiration_date IS NULL) OR (effective_date IS NULL) OR (expiration_date >= effective_date)))
CONSTRAINT crew_contracts_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT crew_contracts_currency_check CHECK (((currency IS NULL) OR (currency ~ '^[A-Z]{3}$'::text)))
CONSTRAINT crew_contracts_pkey PRIMARY KEY (id)
CONSTRAINT crew_contracts_rate_unit_check CHECK (((rate_unit IS NULL) OR (rate_unit = ANY (ARRAY['hour'::text, 'day'::text, 'week'::text, 'project'::text]))))
CONSTRAINT crew_contracts_reference_number_check CHECK ((btrim(reference_number) <> ''::text))
CONSTRAINT crew_contracts_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'sent'::text, 'under_review'::text, 'signed'::text, 'expired'::text, 'terminated'::text, 'cancelled'::text])))
CONSTRAINT crew_contracts_title_check CHECK ((btrim(title) <> ''::text))
CONSTRAINT crew_contracts_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT crew_contracts_workspace_id_project_id_crew_assignment_id_fkey FOREIGN KEY (workspace_id, project_id, crew_assignment_id) REFERENCES crew_assignments(workspace_id, project_id, id)
CONSTRAINT crew_contracts_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT crew_contracts_workspace_id_reference_number_key UNIQUE (workspace_id, reference_number)
```

### crew_positions

```sql
CONSTRAINT crew_positions_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT crew_positions_department_id_name_key UNIQUE (department_id, name)
CONSTRAINT crew_positions_pkey PRIMARY KEY (id)
CONSTRAINT crew_positions_workspace_dept_id_unique UNIQUE (workspace_id, department_id, id)
CONSTRAINT crew_positions_workspace_id_department_id_fkey FOREIGN KEY (workspace_id, department_id) REFERENCES departments(workspace_id, id)
CONSTRAINT crew_positions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT crew_positions_workspace_id_unique UNIQUE (workspace_id, id)
```

### crew_profiles

```sql
CONSTRAINT crew_profiles_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT crew_profiles_check CHECK (((classification = 'internal'::text) = (workspace_member_id IS NOT NULL)))
CONSTRAINT crew_profiles_classification_check CHECK ((classification = ANY (ARRAY['internal'::text, 'external'::text])))
CONSTRAINT crew_profiles_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT crew_profiles_display_name_check CHECK ((btrim(display_name) <> ''::text))
CONSTRAINT crew_profiles_metadata_check CHECK ((jsonb_typeof(metadata) = 'object'::text))
CONSTRAINT crew_profiles_pkey PRIMARY KEY (id)
CONSTRAINT crew_profiles_portfolio_url_check CHECK (((portfolio_url IS NULL) OR (portfolio_url ~ '^https?://'::text)))
CONSTRAINT crew_profiles_skills_check CHECK ((jsonb_typeof(skills) = 'array'::text))
CONSTRAINT crew_profiles_website_url_check CHECK (((website_url IS NULL) OR (website_url ~ '^https?://'::text)))
CONSTRAINT crew_profiles_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT crew_profiles_workspace_id_id_key UNIQUE (workspace_id, id)
CONSTRAINT crew_profiles_workspace_id_primary_department_id_fkey FOREIGN KEY (workspace_id, primary_department_id) REFERENCES departments(workspace_id, id)
CONSTRAINT crew_profiles_workspace_id_primary_position_id_fkey FOREIGN KEY (workspace_id, primary_position_id) REFERENCES crew_positions(workspace_id, id)
CONSTRAINT crew_profiles_workspace_id_workspace_member_id_fkey FOREIGN KEY (workspace_id, workspace_member_id) REFERENCES workspace_members(workspace_id, id)
```

### crew_rates

```sql
CONSTRAINT crew_rates_amount_check CHECK (((amount >= (0)::numeric) AND (amount <> 'NaN'::numeric)))
CONSTRAINT crew_rates_check CHECK (((effective_until IS NULL) OR (effective_until >= effective_from)))
CONSTRAINT crew_rates_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT crew_rates_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT crew_rates_pkey PRIMARY KEY (id)
CONSTRAINT crew_rates_rate_unit_check CHECK ((rate_unit = ANY (ARRAY['hour'::text, 'day'::text, 'week'::text, 'project'::text])))
CONSTRAINT crew_rates_workspace_id_crew_position_id_fkey FOREIGN KEY (workspace_id, crew_position_id) REFERENCES crew_positions(workspace_id, id)
CONSTRAINT crew_rates_workspace_id_crew_profile_id_fkey FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)
CONSTRAINT crew_rates_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
```

### daily_production_reports

```sql
CONSTRAINT daily_production_reports_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT daily_production_reports_finalized_by_fkey FOREIGN KEY (finalized_by) REFERENCES users(id)
CONSTRAINT daily_production_reports_pkey PRIMARY KEY (id)
CONSTRAINT daily_production_reports_revision_number_check CHECK ((revision_number >= 1))
CONSTRAINT daily_production_reports_shooting_day_id_revision_number_key UNIQUE (shooting_day_id, revision_number)
CONSTRAINT daily_production_reports_snapshot_json_check CHECK ((jsonb_typeof(snapshot_json) = 'object'::text))
CONSTRAINT daily_production_reports_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'finalized'::text])))
CONSTRAINT daily_production_reports_version_check CHECK ((version >= 1))
CONSTRAINT daily_production_reports_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT daily_production_reports_workspace_id_project_id_shooting__fkey FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id)
```

### deliverable_deliveries

```sql
CONSTRAINT dd_deliv_fk FOREIGN KEY (workspace_id, project_id, deliverable_id) REFERENCES deliverables(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT dd_status_check CHECK (((status)::text = ANY ((ARRAY['delivered'::character varying, 'accepted'::character varying, 'returned'::character varying])::text[])))
CONSTRAINT deliverable_deliveries_accepted_by_fkey FOREIGN KEY (accepted_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT deliverable_deliveries_delivered_by_fkey FOREIGN KEY (delivered_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT deliverable_deliveries_pkey PRIMARY KEY (id)
```

### deliverable_quality_checks

```sql
CONSTRAINT deliverable_quality_checks_checked_by_fkey FOREIGN KEY (checked_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT deliverable_quality_checks_pkey PRIMARY KEY (id)
CONSTRAINT dqc_deliv_code_unique UNIQUE (deliverable_id, check_code)
CONSTRAINT dqc_deliv_fk FOREIGN KEY (workspace_id, project_id, deliverable_id) REFERENCES deliverables(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT dqc_status_check CHECK (((status)::text = ANY ((ARRAY['pending'::character varying, 'passed'::character varying, 'failed'::character varying, 'not_applicable'::character varying])::text[])))
```

### deliverables

```sql
CONSTRAINT deliverables_code_unique UNIQUE (workspace_id, project_id, deliverable_code)
CONSTRAINT deliverables_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT deliverables_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT deliverables_pkey PRIMARY KEY (id)
CONSTRAINT deliverables_spec_status_check CHECK (((spec_verification_status)::text = ANY ((ARRAY['required'::character varying, 'reported'::character varying, 'verified'::character varying])::text[])))
CONSTRAINT deliverables_status_check CHECK (((status)::text = ANY ((ARRAY['planned'::character varying, 'in_progress'::character varying, 'ready_for_qc'::character varying, 'qc_failed'::character varying, 'ready_for_delivery'::character varying, 'delivered'::character varying, 'accepted'::character varying, 'returned'::character varying, 'cancelled'::character varying])::text[])))
CONSTRAINT deliverables_ver_fk FOREIGN KEY (workspace_id, project_id, source_version_id) REFERENCES postproduction_versions(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT deliverables_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### departments

```sql
CONSTRAINT departments_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT departments_color_check CHECK ((color = ANY (ARRAY['slate'::text, 'violet'::text, 'indigo'::text, 'blue'::text, 'emerald'::text, 'amber'::text, 'rose'::text, 'cyan'::text])))
CONSTRAINT departments_pkey PRIMARY KEY (id)
CONSTRAINT departments_sort_order_check CHECK ((sort_order >= 0))
CONSTRAINT departments_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT departments_workspace_id_id_key UNIQUE (workspace_id, id)
CONSTRAINT departments_workspace_id_name_key UNIQUE (workspace_id, name)
```

### expense_line_items

```sql
CONSTRAINT expense_line_items_amounts_check CHECK (((quantity > (0)::numeric) AND (unit_cost >= (0)::numeric) AND (amount >= (0)::numeric)))
CONSTRAINT expense_line_items_exp_fk FOREIGN KEY (workspace_id, project_id, expense_request_id) REFERENCES expense_requests(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT expense_line_items_pkey PRIMARY KEY (id)
```

### expense_requests

```sql
CONSTRAINT expense_requests_amount_check CHECK ((amount > (0)::numeric))
CONSTRAINT expense_requests_approved_by_fkey FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT expense_requests_budget_fk FOREIGN KEY (workspace_id, project_id, project_budget_id) REFERENCES project_budgets(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT expense_requests_cat_fk FOREIGN KEY (workspace_id, project_id, budget_category_id) REFERENCES budget_categories(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT expense_requests_comm_fk FOREIGN KEY (workspace_id, project_id, commitment_id) REFERENCES cost_commitments(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT expense_requests_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT expense_requests_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT expense_requests_num_unique UNIQUE (workspace_id, project_id, expense_number)
CONSTRAINT expense_requests_pkey PRIMARY KEY (id)
CONSTRAINT expense_requests_recognized_by_fkey FOREIGN KEY (recognized_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT expense_requests_rejected_by_fkey FOREIGN KEY (rejected_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT expense_requests_requester_id_fkey FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT expense_requests_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'submitted'::character varying, 'approved'::character varying, 'rejected'::character varying, 'returned'::character varying, 'recognized'::character varying, 'cancelled'::character varying])::text[])))
CONSTRAINT expense_requests_version_check CHECK ((version >= 1))
CONSTRAINT expense_requests_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### expense_reversals

```sql
CONSTRAINT expense_reversals_amount_check CHECK ((amount > (0)::numeric))
CONSTRAINT expense_reversals_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT expense_reversals_exp_fk FOREIGN KEY (workspace_id, project_id, expense_request_id) REFERENCES expense_requests(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT expense_reversals_pkey PRIMARY KEY (id)
```

### failed_jobs

```sql
CONSTRAINT failed_jobs_pkey PRIMARY KEY (id)
CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid)
```

### financial_approval_histories

```sql
CONSTRAINT financial_approval_histories_actor_id_fkey FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT financial_approval_histories_entity_check CHECK (((entity_type)::text = ANY ((ARRAY['budget_version'::character varying, 'expense_request'::character varying, 'cost_commitment'::character varying])::text[])))
CONSTRAINT financial_approval_histories_pkey PRIMARY KEY (id)
CONSTRAINT financial_approval_histories_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
```

### job_batches

```sql
CONSTRAINT job_batches_pkey PRIMARY KEY (id)
```

### jobs

```sql
CONSTRAINT jobs_pkey PRIMARY KEY (id)
```

### migrations

```sql
CONSTRAINT migrations_pkey PRIMARY KEY (id)
```

### outbox_events

```sql
CONSTRAINT outbox_events_check CHECK (((status = 'published'::text) = (published_at IS NOT NULL)))
CONSTRAINT outbox_events_event_id_key UNIQUE (event_id)
CONSTRAINT outbox_events_payload_check CHECK ((jsonb_typeof(payload) = 'object'::text))
CONSTRAINT outbox_events_pkey PRIMARY KEY (id)
CONSTRAINT outbox_events_retry_count_check CHECK ((retry_count >= 0))
CONSTRAINT outbox_events_schema_version_check CHECK ((schema_version > 0))
CONSTRAINT outbox_events_status_check CHECK ((status = ANY (ARRAY['pending'::text, 'publishing'::text, 'published'::text, 'failed'::text])))
CONSTRAINT outbox_events_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT outbox_events_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
```

### password_reset_tokens

```sql
CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email)
```

### permissions

```sql
CONSTRAINT permissions_code_key UNIQUE (code)
CONSTRAINT permissions_pkey PRIMARY KEY (id)
```

### personal_access_tokens

```sql
CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id)
CONSTRAINT personal_access_tokens_token_unique UNIQUE (token)
```

### petty_cash_funds

```sql
CONSTRAINT petty_cash_funds_balance_check CHECK (((opening_balance >= (0)::numeric) AND (current_balance >= (0)::numeric)))
CONSTRAINT petty_cash_funds_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT petty_cash_funds_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT petty_cash_funds_custodian_id_fkey FOREIGN KEY (custodian_id) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT petty_cash_funds_pkey PRIMARY KEY (id)
CONSTRAINT petty_cash_funds_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
CONSTRAINT petty_cash_funds_status_check CHECK (((status)::text = ANY ((ARRAY['open'::character varying, 'reconciled'::character varying, 'closed'::character varying])::text[])))
CONSTRAINT petty_cash_funds_version_check CHECK ((version >= 1))
CONSTRAINT petty_cash_funds_ws_proj_code_unique UNIQUE (workspace_id, project_id, code)
CONSTRAINT petty_cash_funds_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### petty_cash_transactions

```sql
CONSTRAINT petty_cash_transactions_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT petty_cash_transactions_pkey PRIMARY KEY (id)
CONSTRAINT petty_cash_tx_amounts_check CHECK (((amount >= (0)::numeric) AND (balance_after >= (0)::numeric)))
CONSTRAINT petty_cash_tx_exp_fk FOREIGN KEY (workspace_id, project_id, expense_request_id) REFERENCES expense_requests(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT petty_cash_tx_fund_fk FOREIGN KEY (workspace_id, project_id, petty_cash_fund_id) REFERENCES petty_cash_funds(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT petty_cash_tx_num_unique UNIQUE (workspace_id, project_id, transaction_number)
CONSTRAINT petty_cash_tx_type_check CHECK (((transaction_type)::text = ANY ((ARRAY['opening'::character varying, 'replenishment'::character varying, 'disbursement'::character varying, 'cash_return'::character varying, 'reconciliation'::character varying])::text[])))
```

### postproduction_handoffs

```sql
CONSTRAINT postproduction_handoffs_accepted_by_fkey FOREIGN KEY (accepted_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_handoffs_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_handoffs_pkey PRIMARY KEY (id)
CONSTRAINT pp_handoffs_num_unique UNIQUE (workspace_id, project_id, handoff_number)
CONSTRAINT pp_handoffs_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT pp_handoffs_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'submitted'::character varying, 'accepted'::character varying, 'returned'::character varying])::text[])))
```

### postproduction_pipelines

```sql
CONSTRAINT postproduction_pipelines_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_pipelines_pkey PRIMARY KEY (id)
CONSTRAINT pp_pipelines_counters_check CHECK (((next_item_number >= 1) AND (next_handoff_number >= 1) AND (next_deliverable_number >= 1) AND (version >= 1)))
CONSTRAINT pp_pipelines_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
CONSTRAINT pp_pipelines_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
CONSTRAINT pp_pipelines_ws_proj_unique UNIQUE (workspace_id, project_id)
```

### postproduction_review_comments

```sql
CONSTRAINT postproduction_review_comments_author_id_fkey FOREIGN KEY (author_id) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_review_comments_pkey PRIMARY KEY (id)
CONSTRAINT pp_comments_frame_check CHECK ((((frame_position IS NULL) OR (frame_position >= 0)) AND ((frame_end IS NULL) OR (frame_end >= 0)) AND ((frame_position IS NULL) OR (frame_end IS NULL) OR (frame_end >= frame_position))))
CONSTRAINT pp_comments_round_fk FOREIGN KEY (workspace_id, project_id, review_round_id) REFERENCES postproduction_review_rounds(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT pp_comments_status_check CHECK (((status)::text = ANY ((ARRAY['open'::character varying, 'addressed'::character varying, 'resolved'::character varying, 'reopened'::character varying])::text[])))
CONSTRAINT pp_comments_ver_fk FOREIGN KEY (workspace_id, project_id, version_id) REFERENCES postproduction_versions(workspace_id, project_id, id) ON DELETE RESTRICT
```

### postproduction_review_rounds

```sql
CONSTRAINT postproduction_review_rounds_opened_by_fkey FOREIGN KEY (opened_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_review_rounds_pkey PRIMARY KEY (id)
CONSTRAINT pp_rounds_item_fk FOREIGN KEY (workspace_id, project_id, work_item_id) REFERENCES postproduction_work_items(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT pp_rounds_status_check CHECK (((status)::text = ANY ((ARRAY['draft'::character varying, 'open'::character varying, 'changes_requested'::character varying, 'approved'::character varying, 'closed'::character varying, 'cancelled'::character varying])::text[])))
CONSTRAINT pp_rounds_ver_fk FOREIGN KEY (workspace_id, project_id, version_id) REFERENCES postproduction_versions(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT pp_rounds_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### postproduction_reviewers

```sql
CONSTRAINT postproduction_reviewers_pkey PRIMARY KEY (id)
CONSTRAINT postproduction_reviewers_user_id_fkey FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
CONSTRAINT pp_reviewers_decision_check CHECK (((decision)::text = ANY ((ARRAY['pending'::character varying, 'approved'::character varying, 'changes_requested'::character varying])::text[])))
CONSTRAINT pp_reviewers_round_fk FOREIGN KEY (workspace_id, project_id, review_round_id) REFERENCES postproduction_review_rounds(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT pp_reviewers_round_user_unique UNIQUE (review_round_id, user_id)
```

### postproduction_stages

```sql
CONSTRAINT postproduction_stages_pkey PRIMARY KEY (id)
CONSTRAINT pp_stages_pipe_code_unique UNIQUE (pipeline_id, code)
CONSTRAINT pp_stages_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT pp_stages_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### postproduction_status_histories

```sql
CONSTRAINT postproduction_status_histories_actor_id_fkey FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_status_histories_pkey PRIMARY KEY (id)
CONSTRAINT pp_histories_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
```

### postproduction_versions

```sql
CONSTRAINT postproduction_versions_approved_by_fkey FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_versions_pkey PRIMARY KEY (id)
CONSTRAINT postproduction_versions_submitted_by_fkey FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT pp_versions_fps_check CHECK (((fps_num > 0) AND (fps_den > 0) AND ((duration_frames IS NULL) OR (duration_frames >= 0))))
CONSTRAINT pp_versions_item_fk FOREIGN KEY (workspace_id, project_id, work_item_id) REFERENCES postproduction_work_items(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT pp_versions_num_unique UNIQUE (work_item_id, version_number)
CONSTRAINT pp_versions_status_check CHECK (((status)::text = ANY ((ARRAY['submitted'::character varying, 'in_review'::character varying, 'changes_requested'::character varying, 'approved'::character varying, 'superseded'::character varying])::text[])))
CONSTRAINT pp_versions_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### postproduction_work_items

```sql
CONSTRAINT postproduction_work_items_assignee_id_fkey FOREIGN KEY (assignee_id) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_work_items_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT postproduction_work_items_pkey PRIMARY KEY (id)
CONSTRAINT pp_items_code_unique UNIQUE (workspace_id, project_id, item_code)
CONSTRAINT pp_items_pipe_fk FOREIGN KEY (workspace_id, project_id, pipeline_id) REFERENCES postproduction_pipelines(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT pp_items_priority_check CHECK (((priority)::text = ANY ((ARRAY['low'::character varying, 'medium'::character varying, 'high'::character varying, 'urgent'::character varying])::text[])))
CONSTRAINT pp_items_stage_fk FOREIGN KEY (workspace_id, project_id, stage_id) REFERENCES postproduction_stages(workspace_id, project_id, id) ON DELETE RESTRICT
CONSTRAINT pp_items_status_check CHECK (((status)::text = ANY ((ARRAY['planned'::character varying, 'ready'::character varying, 'in_progress'::character varying, 'submitted_for_review'::character varying, 'changes_requested'::character varying, 'approved'::character varying, 'completed'::character varying, 'on_hold'::character varying, 'cancelled'::character varying])::text[])))
CONSTRAINT pp_items_version_check CHECK (((next_version_number >= 1) AND (version >= 1)))
CONSTRAINT pp_items_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
```

### production_calendar_events

```sql
CONSTRAINT production_calendar_events_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT production_calendar_events_category_check CHECK ((category = ANY (ARRAY['meeting'::text, 'casting'::text, 'rehearsal'::text, 'scouting'::text, 'equipment'::text, 'production'::text, 'review'::text, 'delivery'::text, 'other'::text])))
CONSTRAINT production_calendar_events_check CHECK ((ends_at > starts_at))
CONSTRAINT production_calendar_events_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT production_calendar_events_pkey PRIMARY KEY (id)
CONSTRAINT production_calendar_events_status_check CHECK ((status = ANY (ARRAY['scheduled'::text, 'completed'::text, 'cancelled'::text])))
CONSTRAINT production_calendar_events_title_check CHECK ((btrim(title) <> ''::text))
CONSTRAINT production_calendar_events_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT production_calendar_events_workspace_id_id_key UNIQUE (workspace_id, id)
CONSTRAINT production_calendar_events_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT production_calendar_events_workspace_id_project_id_product_fkey FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id) ON DELETE SET NULL
```

### production_issues

```sql
CONSTRAINT production_issues_category_check CHECK ((category = ANY (ARRAY['equipment'::text, 'location'::text, 'weather'::text, 'cast'::text, 'crew'::text, 'schedule'::text, 'continuity'::text, 'safety'::text, 'other'::text])))
CONSTRAINT production_issues_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT production_issues_description_check CHECK ((btrim(description) <> ''::text))
CONSTRAINT production_issues_pkey PRIMARY KEY (id)
CONSTRAINT production_issues_severity_check CHECK ((severity = ANY (ARRAY['low'::text, 'medium'::text, 'high'::text, 'critical'::text])))
CONSTRAINT production_issues_status_check CHECK ((status = ANY (ARRAY['open'::text, 'in_progress'::text, 'resolved'::text, 'dismissed'::text])))
CONSTRAINT production_issues_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT production_issues_workspace_id_project_id_shooting_day_id_fkey FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id)
CONSTRAINT production_issues_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id)
```

### production_locations

```sql
CONSTRAINT production_locations_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT production_locations_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT production_locations_int_ext_check CHECK ((int_ext = ANY (ARRAY['int'::text, 'ext'::text, 'int_ext'::text, 'ext_int'::text, 'other'::text])))
CONSTRAINT production_locations_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT production_locations_pkey PRIMARY KEY (id)
CONSTRAINT production_locations_status_check CHECK ((status = ANY (ARRAY['proposed'::text, 'scouting'::text, 'under_review'::text, 'confirmed'::text, 'unavailable'::text, 'archived'::text])))
CONSTRAINT production_locations_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT production_locations_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT production_locations_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### production_phases

```sql
CONSTRAINT production_phases_actual_dates_check CHECK (((actual_end_date IS NULL) OR (actual_start_date IS NULL) OR (actual_end_date >= actual_start_date)))
CONSTRAINT production_phases_check CHECK ((end_date >= start_date))
CONSTRAINT production_phases_code_check CHECK ((((phase_type = 'standard'::text) AND (code = ANY (ARRAY['development'::text, 'pre_production'::text, 'production'::text, 'post_production'::text, 'distribution'::text, 'completed'::text]))) OR ((phase_type = 'custom'::text) AND (btrim(code) <> ''::text))))
CONSTRAINT production_phases_phase_type_check CHECK ((phase_type = ANY (ARRAY['standard'::text, 'custom'::text])))
CONSTRAINT production_phases_pkey PRIMARY KEY (id)
CONSTRAINT production_phases_sort_order_check CHECK ((sort_order >= 0))
CONSTRAINT production_phases_status_check CHECK ((status = ANY (ARRAY['pending'::text, 'in_progress'::text, 'completed'::text, 'skipped'::text])))
CONSTRAINT production_phases_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT production_phases_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT production_phases_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### project_budgets

```sql
CONSTRAINT project_budgets_counters_check CHECK (((next_version_number >= 1) AND (next_expense_number >= 1) AND (next_commitment_number >= 1) AND (next_petty_cash_number >= 1) AND (version >= 1)))
CONSTRAINT project_budgets_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
CONSTRAINT project_budgets_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT project_budgets_pkey PRIMARY KEY (id)
CONSTRAINT project_budgets_proj_fk FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id) ON DELETE RESTRICT
CONSTRAINT project_budgets_ws_id_unique UNIQUE (workspace_id, id)
CONSTRAINT project_budgets_ws_proj_id_unique UNIQUE (workspace_id, project_id, id)
CONSTRAINT project_budgets_ws_proj_unique UNIQUE (workspace_id, project_id)
```

### project_members

```sql
CONSTRAINT project_members_pkey PRIMARY KEY (id)
CONSTRAINT project_members_project_id_workspace_member_id_key UNIQUE (project_id, workspace_member_id)
CONSTRAINT project_members_responsibility_check CHECK ((responsibility = ANY (ARRAY['lead'::text, 'manager'::text, 'coordinator'::text, 'member'::text, 'observer'::text])))
CONSTRAINT project_members_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT project_members_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT project_members_workspace_id_unique UNIQUE (workspace_id, id)
CONSTRAINT project_members_workspace_id_workspace_member_id_fkey FOREIGN KEY (workspace_id, workspace_member_id) REFERENCES workspace_members(workspace_id, id)
```

### project_milestones

```sql
CONSTRAINT project_milestones_assigned_member_fkey FOREIGN KEY (workspace_id, assigned_project_member_id) REFERENCES project_members(workspace_id, id) ON DELETE SET NULL
CONSTRAINT project_milestones_check CHECK (((status = 'completed'::text) = (completed_at IS NOT NULL)))
CONSTRAINT project_milestones_completed_by_fkey FOREIGN KEY (workspace_id, completed_by) REFERENCES workspace_members(workspace_id, user_id)
CONSTRAINT project_milestones_pkey PRIMARY KEY (id)
CONSTRAINT project_milestones_sort_order_check CHECK ((sort_order >= 0))
CONSTRAINT project_milestones_status_check CHECK ((status = ANY (ARRAY['pending'::text, 'in_progress'::text, 'completed'::text, 'cancelled'::text])))
CONSTRAINT project_milestones_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT project_milestones_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT project_milestones_workspace_id_project_id_production_phas_fkey FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id)
CONSTRAINT project_milestones_workspace_project_id_unique UNIQUE (workspace_id, project_id, id)
```

### project_schedule_settings

```sql
CONSTRAINT project_schedule_settings_default_mode_check CHECK ((default_mode = ANY (ARRAY['manual'::text, 'automatic'::text])))
CONSTRAINT project_schedule_settings_pkey PRIMARY KEY (id)
CONSTRAINT project_schedule_settings_project_id_key UNIQUE (project_id)
CONSTRAINT project_schedule_settings_schedule_version_check CHECK ((schedule_version >= 1))
CONSTRAINT project_schedule_settings_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT project_schedule_settings_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT project_schedule_settings_workspace_id_working_calendar_id_fkey FOREIGN KEY (workspace_id, working_calendar_id) REFERENCES working_calendars(workspace_id, id)
```

### project_settings

```sql
CONSTRAINT project_settings_frame_rate_check CHECK (((frame_rate >= (1)::numeric) AND (frame_rate <= (240)::numeric)))
CONSTRAINT project_settings_pkey PRIMARY KEY (id)
CONSTRAINT project_settings_project_id_key UNIQUE (project_id)
CONSTRAINT project_settings_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT project_settings_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
```

### project_status_histories

```sql
CONSTRAINT project_status_histories_from_lifecycle_stage_check CHECK ((from_lifecycle_stage = ANY (ARRAY['development'::text, 'pre_production'::text, 'production'::text, 'post_production'::text, 'distribution'::text, 'completed'::text])))
CONSTRAINT project_status_histories_from_status_check CHECK ((from_status = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text])))
CONSTRAINT project_status_histories_pkey PRIMARY KEY (id)
CONSTRAINT project_status_histories_to_lifecycle_stage_check CHECK ((to_lifecycle_stage = ANY (ARRAY['development'::text, 'pre_production'::text, 'production'::text, 'post_production'::text, 'distribution'::text, 'completed'::text])))
CONSTRAINT project_status_histories_to_status_check CHECK ((to_status = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text])))
CONSTRAINT project_status_histories_transition_check CHECK (((from_status <> to_status) OR (from_lifecycle_stage IS DISTINCT FROM to_lifecycle_stage)))
CONSTRAINT project_status_histories_workspace_id_changed_by_fkey FOREIGN KEY (workspace_id, changed_by) REFERENCES workspace_members(workspace_id, user_id)
CONSTRAINT project_status_histories_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT project_status_histories_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
```

### project_tag_assignments

```sql
CONSTRAINT project_tag_assignments_pkey PRIMARY KEY (id)
CONSTRAINT project_tag_assignments_project_id_project_tag_id_key UNIQUE (project_id, project_tag_id)
CONSTRAINT project_tag_assignments_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT project_tag_assignments_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT project_tag_assignments_workspace_id_project_tag_id_fkey FOREIGN KEY (workspace_id, project_tag_id) REFERENCES project_tags(workspace_id, id)
```

### project_tags

```sql
CONSTRAINT project_tags_color_check CHECK ((color = ANY (ARRAY['slate'::text, 'violet'::text, 'indigo'::text, 'blue'::text, 'emerald'::text, 'amber'::text, 'rose'::text, 'cyan'::text])))
CONSTRAINT project_tags_pkey PRIMARY KEY (id)
CONSTRAINT project_tags_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT project_tags_workspace_id_id_key UNIQUE (workspace_id, id)
CONSTRAINT project_tags_workspace_id_name_key UNIQUE (workspace_id, name)
```

### projects

```sql
CONSTRAINT projects_actual_dates_check CHECK (((actual_completion_date IS NULL) OR (actual_start_date IS NULL) OR (actual_completion_date >= actual_start_date)))
CONSTRAINT projects_archived_by_fkey FOREIGN KEY (workspace_id, archived_by) REFERENCES workspace_members(workspace_id, user_id)
CONSTRAINT projects_check CHECK ((target_completion_date >= start_date))
CONSTRAINT projects_currency_check CHECK ((currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT projects_estimated_budget_check CHECK (((estimated_budget >= (0)::numeric) AND (estimated_budget <> 'NaN'::numeric)))
CONSTRAINT projects_lifecycle_stage_check CHECK ((lifecycle_stage = ANY (ARRAY['development'::text, 'pre_production'::text, 'production'::text, 'post_production'::text, 'distribution'::text, 'completed'::text])))
CONSTRAINT projects_metadata_check CHECK ((jsonb_typeof(metadata) = 'object'::text))
CONSTRAINT projects_pkey PRIMARY KEY (id)
CONSTRAINT projects_priority_check CHECK ((priority = ANY (ARRAY['normal'::text, 'low'::text, 'high'::text, 'urgent'::text])))
CONSTRAINT projects_project_code_check CHECK ((btrim(project_code) <> ''::text))
CONSTRAINT projects_slug_check CHECK ((slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'::text))
CONSTRAINT projects_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'active'::text, 'on_hold'::text, 'completed'::text, 'cancelled'::text, 'archived'::text])))
CONSTRAINT projects_title_check CHECK ((btrim(title) <> ''::text))
CONSTRAINT projects_visibility_check CHECK ((visibility = ANY (ARRAY['workspace'::text, 'restricted'::text])))
CONSTRAINT projects_workspace_id_created_by_fkey FOREIGN KEY (workspace_id, created_by) REFERENCES workspace_members(workspace_id, user_id)
CONSTRAINT projects_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT projects_workspace_id_id_key UNIQUE (workspace_id, id)
CONSTRAINT projects_workspace_id_project_code_key UNIQUE (workspace_id, project_code)
CONSTRAINT projects_workspace_id_slug_key UNIQUE (workspace_id, slug)
```

### role_permissions

```sql
CONSTRAINT role_permissions_permission_id_fkey FOREIGN KEY (permission_id) REFERENCES permissions(id)
CONSTRAINT role_permissions_pkey PRIMARY KEY (id)
CONSTRAINT role_permissions_role_id_permission_id_key UNIQUE (role_id, permission_id)
CONSTRAINT role_permissions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT role_permissions_workspace_id_role_id_fkey FOREIGN KEY (workspace_id, role_id) REFERENCES roles(workspace_id, id)
```

### roles

```sql
CONSTRAINT roles_check CHECK ((is_template = (workspace_id IS NULL)))
CONSTRAINT roles_pkey PRIMARY KEY (id)
CONSTRAINT roles_workspace_id_code_key UNIQUE (workspace_id, code)
CONSTRAINT roles_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT roles_workspace_id_id_key UNIQUE (workspace_id, id)
```

### scene_breakdown_elements

```sql
CONSTRAINT scene_breakdown_elements_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT scene_breakdown_elements_pkey PRIMARY KEY (id)
CONSTRAINT scene_breakdown_elements_quantity_check CHECK (((quantity IS NULL) OR (quantity >= (0)::numeric)))
CONSTRAINT scene_breakdown_elements_scene_id_element_id_key UNIQUE (scene_id, element_id)
CONSTRAINT scene_breakdown_elements_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT scene_breakdown_elements_workspace_id_project_id_element_i_fkey FOREIGN KEY (workspace_id, project_id, element_id) REFERENCES breakdown_elements(workspace_id, project_id, id)
CONSTRAINT scene_breakdown_elements_workspace_id_project_id_scene_id_fkey FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id)
```

### scene_characters

```sql
CONSTRAINT scene_characters_pkey PRIMARY KEY (id)
CONSTRAINT scene_characters_scene_id_character_id_key UNIQUE (scene_id, character_id)
CONSTRAINT scene_characters_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT scene_characters_workspace_id_project_id_character_id_fkey FOREIGN KEY (workspace_id, project_id, character_id) REFERENCES characters(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT scene_characters_workspace_id_project_id_scene_id_fkey FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id) ON DELETE CASCADE
```

### scene_task_links

```sql
CONSTRAINT scene_task_links_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT scene_task_links_pkey PRIMARY KEY (id)
CONSTRAINT scene_task_links_scene_id_task_id_key UNIQUE (scene_id, task_id)
CONSTRAINT scene_task_links_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT scene_task_links_workspace_id_project_id_scene_id_fkey FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT scene_task_links_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
```

### scenes

```sql
CONSTRAINT scenes_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT scenes_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT scenes_estimated_duration_seconds_check CHECK (((estimated_duration_seconds IS NULL) OR (estimated_duration_seconds >= 0)))
CONSTRAINT scenes_heading_check CHECK ((btrim(heading) <> ''::text))
CONSTRAINT scenes_int_ext_check CHECK ((int_ext = ANY (ARRAY['int'::text, 'ext'::text, 'int_ext'::text, 'ext_int'::text, 'other'::text])))
CONSTRAINT scenes_page_estimate_check CHECK (((page_estimate IS NULL) OR (page_estimate >= (0)::numeric)))
CONSTRAINT scenes_pkey PRIMARY KEY (id)
CONSTRAINT scenes_scene_number_check CHECK ((btrim(scene_number) <> ''::text))
CONSTRAINT scenes_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'breakdown_pending'::text, 'breakdown_in_progress'::text, 'breakdown_completed'::text, 'ready_for_review'::text, 'approved'::text, 'archived'::text])))
CONSTRAINT scenes_time_of_day_check CHECK ((time_of_day = ANY (ARRAY['day'::text, 'night'::text, 'dawn'::text, 'dusk'::text, 'morning'::text, 'afternoon'::text, 'evening'::text, 'continuous'::text, 'later'::text, 'other'::text])))
CONSTRAINT scenes_version_check CHECK ((version >= 1))
CONSTRAINT scenes_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT scenes_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT scenes_workspace_id_project_id_last_revision_id_fkey FOREIGN KEY (workspace_id, project_id, last_revision_id) REFERENCES screenplay_revisions(workspace_id, project_id, id)
CONSTRAINT scenes_workspace_id_project_id_production_location_id_fkey FOREIGN KEY (workspace_id, project_id, production_location_id) REFERENCES production_locations(workspace_id, project_id, id) ON DELETE SET NULL
CONSTRAINT scenes_workspace_id_project_id_production_phase_id_fkey FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id) ON DELETE SET NULL
CONSTRAINT scenes_workspace_id_project_id_screenplay_id_fkey FOREIGN KEY (workspace_id, project_id, screenplay_id) REFERENCES screenplays(workspace_id, project_id, id)
```

### schedule_baseline_items

```sql
CONSTRAINT schedule_baseline_items_baseline_id_task_id_key UNIQUE (baseline_id, task_id)
CONSTRAINT schedule_baseline_items_duration_days_check CHECK (((duration_days IS NULL) OR (duration_days >= 0)))
CONSTRAINT schedule_baseline_items_pkey PRIMARY KEY (id)
CONSTRAINT schedule_baseline_items_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT schedule_baseline_items_workspace_id_project_id_baseline_i_fkey FOREIGN KEY (workspace_id, project_id, baseline_id) REFERENCES schedule_baselines(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT schedule_baseline_items_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id)
```

### schedule_baselines

```sql
CONSTRAINT schedule_baselines_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT schedule_baselines_calendar_snapshot_check CHECK ((jsonb_typeof(calendar_snapshot) = 'object'::text))
CONSTRAINT schedule_baselines_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT schedule_baselines_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT schedule_baselines_pkey PRIMARY KEY (id)
CONSTRAINT schedule_baselines_schedule_version_check CHECK ((schedule_version >= 1))
CONSTRAINT schedule_baselines_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT schedule_baselines_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT schedule_baselines_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### screenplay_revisions

```sql
CONSTRAINT screenplay_revisions_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT screenplay_revisions_label_check CHECK ((btrim(label) <> ''::text))
CONSTRAINT screenplay_revisions_pkey PRIMARY KEY (id)
CONSTRAINT screenplay_revisions_published_by_fkey FOREIGN KEY (published_by) REFERENCES users(id)
CONSTRAINT screenplay_revisions_revision_number_check CHECK ((revision_number >= 1))
CONSTRAINT screenplay_revisions_screenplay_id_revision_number_key UNIQUE (screenplay_id, revision_number)
CONSTRAINT screenplay_revisions_source_format_check CHECK ((source_format = ANY (ARRAY['plain_text'::text, 'fountain'::text])))
CONSTRAINT screenplay_revisions_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'published'::text])))
CONSTRAINT screenplay_revisions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT screenplay_revisions_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT screenplay_revisions_workspace_id_project_id_screenplay_id_fkey FOREIGN KEY (workspace_id, project_id, screenplay_id) REFERENCES screenplays(workspace_id, project_id, id)
```

### screenplays

```sql
CONSTRAINT screenplays_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT screenplays_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT screenplays_next_revision_number_check CHECK ((next_revision_number >= 1))
CONSTRAINT screenplays_pkey PRIMARY KEY (id)
CONSTRAINT screenplays_screenplay_type_check CHECK ((screenplay_type = ANY (ARRAY['feature_film'::text, 'short_film'::text, 'documentary'::text, 'web_series'::text, 'commercial'::text, 'music_video'::text, 'student_film'::text, 'other'::text])))
CONSTRAINT screenplays_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'active'::text, 'locked'::text, 'archived'::text])))
CONSTRAINT screenplays_title_check CHECK ((btrim(title) <> ''::text))
CONSTRAINT screenplays_updated_by_fkey FOREIGN KEY (updated_by) REFERENCES users(id)
CONSTRAINT screenplays_version_check CHECK ((version >= 1))
CONSTRAINT screenplays_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT screenplays_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT screenplays_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### script_annotations

```sql
CONSTRAINT script_annotations_check CHECK ((end_offset > start_offset))
CONSTRAINT script_annotations_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT script_annotations_pkey PRIMARY KEY (id)
CONSTRAINT script_annotations_selected_text_check CHECK ((btrim(selected_text) <> ''::text))
CONSTRAINT script_annotations_start_offset_check CHECK ((start_offset >= 0))
CONSTRAINT script_annotations_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT script_annotations_workspace_id_project_id_element_id_fkey FOREIGN KEY (workspace_id, project_id, element_id) REFERENCES breakdown_elements(workspace_id, project_id, id)
CONSTRAINT script_annotations_workspace_id_project_id_revision_id_fkey FOREIGN KEY (workspace_id, project_id, revision_id) REFERENCES screenplay_revisions(workspace_id, project_id, id)
CONSTRAINT script_annotations_workspace_id_project_id_scene_id_fkey FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id)
```

### sessions

```sql
CONSTRAINT sessions_pkey PRIMARY KEY (id)
```

### shooting_call_assignments

```sql
CONSTRAINT shooting_call_assignments_call_type_check CHECK ((call_type = ANY (ARRAY['crew'::text, 'cast'::text])))
CONSTRAINT shooting_call_assignments_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT shooting_call_assignments_display_name_check CHECK ((btrim(display_name) <> ''::text))
CONSTRAINT shooting_call_assignments_pkey PRIMARY KEY (id)
CONSTRAINT shooting_call_assignments_status_check CHECK ((status = ANY (ARRAY['planned'::text, 'confirmed'::text, 'released'::text, 'cancelled'::text])))
CONSTRAINT shooting_call_assignments_workspace_id_crew_profile_id_fkey FOREIGN KEY (workspace_id, crew_profile_id) REFERENCES crew_profiles(workspace_id, id)
CONSTRAINT shooting_call_assignments_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shooting_call_assignments_workspace_id_project_id_characte_fkey FOREIGN KEY (workspace_id, project_id, character_id) REFERENCES characters(workspace_id, project_id, id)
CONSTRAINT shooting_call_assignments_workspace_id_project_id_shooting_fkey FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id)
```

### shooting_days

```sql
CONSTRAINT shooting_days_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT shooting_days_check CHECK (((estimated_wrap_at IS NULL) OR (general_call_at IS NULL) OR (estimated_wrap_at > general_call_at)))
CONSTRAINT shooting_days_check1 CHECK (((actual_wrap_at IS NULL) OR (actual_first_shot_at IS NULL) OR (actual_wrap_at >= actual_first_shot_at)))
CONSTRAINT shooting_days_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT shooting_days_day_number_check CHECK ((day_number >= 1))
CONSTRAINT shooting_days_pkey PRIMARY KEY (id)
CONSTRAINT shooting_days_shooting_unit_id_day_number_key UNIQUE (shooting_unit_id, day_number)
CONSTRAINT shooting_days_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'scheduled'::text, 'confirmed'::text, 'in_progress'::text, 'wrapped'::text, 'cancelled'::text])))
CONSTRAINT shooting_days_version_check CHECK ((version >= 1))
CONSTRAINT shooting_days_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shooting_days_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT shooting_days_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT shooting_days_workspace_id_project_id_production_location__fkey FOREIGN KEY (workspace_id, project_id, production_location_id) REFERENCES production_locations(workspace_id, project_id, id) ON DELETE SET NULL
CONSTRAINT shooting_days_workspace_id_project_id_shooting_unit_id_fkey FOREIGN KEY (workspace_id, project_id, shooting_unit_id) REFERENCES shooting_units(workspace_id, project_id, id)
```

### shooting_strip_shots

```sql
CONSTRAINT shooting_strip_shots_estimated_setup_seconds_check CHECK (((estimated_setup_seconds IS NULL) OR (estimated_setup_seconds >= 0)))
CONSTRAINT shooting_strip_shots_estimated_shoot_seconds_check CHECK (((estimated_shoot_seconds IS NULL) OR (estimated_shoot_seconds >= 0)))
CONSTRAINT shooting_strip_shots_pkey PRIMARY KEY (id)
CONSTRAINT shooting_strip_shots_strip_id_shot_id_key UNIQUE (strip_id, shot_id)
CONSTRAINT shooting_strip_shots_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shooting_strip_shots_workspace_id_project_id_shot_id_fkey FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id)
CONSTRAINT shooting_strip_shots_workspace_id_project_id_strip_id_fkey FOREIGN KEY (workspace_id, project_id, strip_id) REFERENCES shooting_strips(workspace_id, project_id, id) ON DELETE CASCADE
```

### shooting_strips

```sql
CONSTRAINT shooting_strips_check CHECK (((ends_at IS NULL) OR (starts_at IS NULL) OR (ends_at > starts_at)))
CONSTRAINT shooting_strips_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT shooting_strips_estimated_duration_seconds_check CHECK (((estimated_duration_seconds IS NULL) OR (estimated_duration_seconds >= 0)))
CONSTRAINT shooting_strips_label_check CHECK ((btrim(label) <> ''::text))
CONSTRAINT shooting_strips_pkey PRIMARY KEY (id)
CONSTRAINT shooting_strips_strip_type_check CHECK ((strip_type = ANY (ARRAY['scene'::text, 'setup'::text, 'meal_break'::text, 'company_move'::text, 'prep'::text, 'wrap'::text])))
CONSTRAINT shooting_strips_version_check CHECK ((version >= 1))
CONSTRAINT shooting_strips_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shooting_strips_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT shooting_strips_workspace_id_project_id_scene_id_fkey FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id)
CONSTRAINT shooting_strips_workspace_id_project_id_shooting_day_id_fkey FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id)
```

### shooting_units

```sql
CONSTRAINT shooting_units_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT shooting_units_code_check CHECK ((btrim(code) <> ''::text))
CONSTRAINT shooting_units_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT shooting_units_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT shooting_units_pkey PRIMARY KEY (id)
CONSTRAINT shooting_units_project_id_code_key UNIQUE (project_id, code)
CONSTRAINT shooting_units_unit_type_check CHECK ((unit_type = ANY (ARRAY['main'::text, 'second'::text, 'additional'::text, 'custom'::text])))
CONSTRAINT shooting_units_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shooting_units_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT shooting_units_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### shot_executions

```sql
CONSTRAINT shot_executions_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT shot_executions_next_take_number_check CHECK ((next_take_number >= 1))
CONSTRAINT shot_executions_pkey PRIMARY KEY (id)
CONSTRAINT shot_executions_status_check CHECK ((status = ANY (ARRAY['pending'::text, 'setting_up'::text, 'shooting'::text, 'completed'::text, 'deferred'::text, 'omitted'::text])))
CONSTRAINT shot_executions_version_check CHECK ((version >= 1))
CONSTRAINT shot_executions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shot_executions_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT shot_executions_workspace_id_project_id_shooting_day_id_fkey FOREIGN KEY (workspace_id, project_id, shooting_day_id) REFERENCES shooting_days(workspace_id, project_id, id)
CONSTRAINT shot_executions_workspace_id_project_id_shot_id_fkey FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id)
```

### shot_status_histories

```sql
CONSTRAINT shot_status_histories_actor_id_fkey FOREIGN KEY (actor_id) REFERENCES users(id)
CONSTRAINT shot_status_histories_pkey PRIMARY KEY (id)
CONSTRAINT shot_status_histories_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shot_status_histories_workspace_id_project_id_shot_id_fkey FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id)
```

### shot_task_links

```sql
CONSTRAINT shot_task_links_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT shot_task_links_pkey PRIMARY KEY (id)
CONSTRAINT shot_task_links_shot_id_task_id_key UNIQUE (shot_id, task_id)
CONSTRAINT shot_task_links_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shot_task_links_workspace_id_project_id_shot_id_fkey FOREIGN KEY (workspace_id, project_id, shot_id) REFERENCES shots(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT shot_task_links_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
```

### shots

```sql
CONSTRAINT shots_approved_by_fkey FOREIGN KEY (approved_by) REFERENCES users(id)
CONSTRAINT shots_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT shots_camera_angle_check CHECK (((camera_angle IS NULL) OR (camera_angle = ANY (ARRAY['eye_level'::text, 'high'::text, 'low'::text, 'overhead'::text, 'ground'::text, 'dutch'::text, 'shoulder'::text, 'other'::text]))))
CONSTRAINT shots_camera_movement_check CHECK (((camera_movement IS NULL) OR (camera_movement = ANY (ARRAY['static'::text, 'pan'::text, 'tilt'::text, 'dolly_in'::text, 'dolly_out'::text, 'truck'::text, 'pedestal'::text, 'crane'::text, 'handheld'::text, 'tracking'::text, 'orbit'::text, 'zoom'::text, 'other'::text]))))
CONSTRAINT shots_camera_support_check CHECK (((camera_support IS NULL) OR (camera_support = ANY (ARRAY['tripod'::text, 'handheld'::text, 'shoulder_rig'::text, 'gimbal'::text, 'dolly'::text, 'slider'::text, 'crane'::text, 'drone'::text, 'other'::text]))))
CONSTRAINT shots_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT shots_description_check CHECK ((btrim(description) <> ''::text))
CONSTRAINT shots_estimated_duration_seconds_check CHECK (((estimated_duration_seconds IS NULL) OR (estimated_duration_seconds >= 0)))
CONSTRAINT shots_focal_length_mm_check CHECK (((focal_length_mm IS NULL) OR ((focal_length_mm >= (4)::numeric) AND (focal_length_mm <= (2000)::numeric))))
CONSTRAINT shots_frame_rate_fps_check CHECK (((frame_rate_fps IS NULL) OR ((frame_rate_fps >= (1)::numeric) AND (frame_rate_fps <= (1000)::numeric))))
CONSTRAINT shots_pkey PRIMARY KEY (id)
CONSTRAINT shots_priority_check CHECK ((priority = ANY (ARRAY['none'::text, 'low'::text, 'medium'::text, 'high'::text, 'urgent'::text])))
CONSTRAINT shots_scene_id_shot_code_key UNIQUE (scene_id, shot_code)
CONSTRAINT shots_shot_code_check CHECK ((btrim(shot_code) <> ''::text))
CONSTRAINT shots_shot_size_check CHECK (((shot_size IS NULL) OR (shot_size = ANY (ARRAY['ews'::text, 'ws'::text, 'fs'::text, 'mws'::text, 'ms'::text, 'mcu'::text, 'cu'::text, 'ecu'::text, 'insert'::text, 'two_shot'::text, 'ots'::text, 'pov'::text, 'other'::text]))))
CONSTRAINT shots_status_check CHECK ((status = ANY (ARRAY['draft'::text, 'planned'::text, 'in_review'::text, 'approved'::text, 'revision_requested'::text, 'archived'::text])))
CONSTRAINT shots_version_check CHECK ((version >= 1))
CONSTRAINT shots_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT shots_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT shots_workspace_id_project_id_scene_id_fkey FOREIGN KEY (workspace_id, project_id, scene_id) REFERENCES scenes(workspace_id, project_id, id)
```

### storage_reservations

```sql
CONSTRAINT sr_reserved_bytes_check CHECK ((reserved_bytes >= 0))
CONSTRAINT sr_status_check CHECK (((status)::text = ANY ((ARRAY['reserved'::character varying, 'committed'::character varying, 'released'::character varying])::text[])))
CONSTRAINT storage_reservations_pkey PRIMARY KEY (id)
CONSTRAINT storage_reservations_session_id_key UNIQUE (session_id)
CONSTRAINT storage_reservations_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT storage_reservations_workspace_id_project_id_session_id_fkey FOREIGN KEY (workspace_id, project_id, session_id) REFERENCES asset_upload_sessions(workspace_id, project_id, id)
```

### takes

```sql
CONSTRAINT takes_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT takes_duration_seconds_check CHECK (((duration_seconds IS NULL) OR (duration_seconds >= 0)))
CONSTRAINT takes_pkey PRIMARY KEY (id)
CONSTRAINT takes_recorded_by_fkey FOREIGN KEY (recorded_by) REFERENCES users(id)
CONSTRAINT takes_result_check CHECK ((result = ANY (ARRAY['pending'::text, 'good'::text, 'no_good'::text, 'hold'::text])))
CONSTRAINT takes_shot_execution_id_take_number_key UNIQUE (shot_execution_id, take_number)
CONSTRAINT takes_take_number_check CHECK ((take_number >= 1))
CONSTRAINT takes_version_check CHECK ((version >= 1))
CONSTRAINT takes_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT takes_workspace_id_project_id_shot_execution_id_fkey FOREIGN KEY (workspace_id, project_id, shot_execution_id) REFERENCES shot_executions(workspace_id, project_id, id)
```

### task_assignees

```sql
CONSTRAINT task_assignees_assigned_by_fkey FOREIGN KEY (assigned_by) REFERENCES users(id)
CONSTRAINT task_assignees_check CHECK (((project_member_id IS NOT NULL) <> (crew_assignment_id IS NOT NULL)))
CONSTRAINT task_assignees_pkey PRIMARY KEY (id)
CONSTRAINT task_assignees_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_assignees_workspace_id_project_id_crew_assignment_id_fkey FOREIGN KEY (workspace_id, project_id, crew_assignment_id) REFERENCES crew_assignments(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT task_assignees_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT task_assignees_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT task_assignees_workspace_id_project_member_id_fkey FOREIGN KEY (workspace_id, project_member_id) REFERENCES project_members(workspace_id, id) ON DELETE CASCADE
```

### task_checklist_items

```sql
CONSTRAINT task_checklist_items_check CHECK ((is_completed = (completed_at IS NOT NULL)))
CONSTRAINT task_checklist_items_completed_by_fkey FOREIGN KEY (completed_by) REFERENCES users(id)
CONSTRAINT task_checklist_items_pkey PRIMARY KEY (id)
CONSTRAINT task_checklist_items_sort_order_check CHECK ((sort_order >= 0))
CONSTRAINT task_checklist_items_title_check CHECK ((btrim(title) <> ''::text))
CONSTRAINT task_checklist_items_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_checklist_items_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
```

### task_comments

```sql
CONSTRAINT task_comments_author_id_fkey FOREIGN KEY (author_id) REFERENCES users(id)
CONSTRAINT task_comments_body_check CHECK ((btrim(body) <> ''::text))
CONSTRAINT task_comments_moderated_by_fkey FOREIGN KEY (moderated_by) REFERENCES users(id)
CONSTRAINT task_comments_pkey PRIMARY KEY (id)
CONSTRAINT task_comments_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_comments_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
```

### task_dependencies

```sql
CONSTRAINT task_dependencies_check CHECK ((task_id <> depends_on_task_id))
CONSTRAINT task_dependencies_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT task_dependencies_pkey PRIMARY KEY (id)
CONSTRAINT task_dependencies_task_id_depends_on_task_id_key UNIQUE (task_id, depends_on_task_id)
CONSTRAINT task_dependencies_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_dependencies_workspace_id_project_id_depends_on_task__fkey FOREIGN KEY (workspace_id, project_id, depends_on_task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT task_dependencies_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
```

### task_label_assignments

```sql
CONSTRAINT task_label_assignments_pkey PRIMARY KEY (id)
CONSTRAINT task_label_assignments_task_id_task_label_id_key UNIQUE (task_id, task_label_id)
CONSTRAINT task_label_assignments_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_label_assignments_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT task_label_assignments_workspace_id_project_id_task_label__fkey FOREIGN KEY (workspace_id, project_id, task_label_id) REFERENCES task_labels(workspace_id, project_id, id) ON DELETE CASCADE
```

### task_labels

```sql
CONSTRAINT task_labels_color_check CHECK ((color = ANY (ARRAY['slate'::text, 'violet'::text, 'indigo'::text, 'blue'::text, 'emerald'::text, 'amber'::text, 'rose'::text, 'cyan'::text])))
CONSTRAINT task_labels_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT task_labels_pkey PRIMARY KEY (id)
CONSTRAINT task_labels_project_id_normalized_name_key UNIQUE (project_id, normalized_name)
CONSTRAINT task_labels_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_labels_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT task_labels_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### task_status_histories

```sql
CONSTRAINT task_status_histories_changed_by_fkey FOREIGN KEY (changed_by) REFERENCES users(id)
CONSTRAINT task_status_histories_pkey PRIMARY KEY (id)
CONSTRAINT task_status_histories_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_status_histories_workspace_id_project_id_from_status__fkey FOREIGN KEY (workspace_id, project_id, from_status_id) REFERENCES task_statuses(workspace_id, project_id, id)
CONSTRAINT task_status_histories_workspace_id_project_id_task_id_fkey FOREIGN KEY (workspace_id, project_id, task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE CASCADE
CONSTRAINT task_status_histories_workspace_id_project_id_to_status_id_fkey FOREIGN KEY (workspace_id, project_id, to_status_id) REFERENCES task_statuses(workspace_id, project_id, id)
```

### task_statuses

```sql
CONSTRAINT task_statuses_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT task_statuses_category_check CHECK ((category = ANY (ARRAY['not_started'::text, 'active'::text, 'review'::text, 'completed'::text, 'cancelled'::text])))
CONSTRAINT task_statuses_code_check CHECK ((btrim(code) <> ''::text))
CONSTRAINT task_statuses_color_check CHECK ((color = ANY (ARRAY['slate'::text, 'violet'::text, 'indigo'::text, 'blue'::text, 'emerald'::text, 'amber'::text, 'rose'::text, 'cyan'::text])))
CONSTRAINT task_statuses_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT task_statuses_pkey PRIMARY KEY (id)
CONSTRAINT task_statuses_sort_order_check CHECK ((sort_order >= 0))
CONSTRAINT task_statuses_workflow_id_code_key UNIQUE (workflow_id, code)
CONSTRAINT task_statuses_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_statuses_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT task_statuses_workspace_id_project_id_workflow_id_fkey FOREIGN KEY (workspace_id, project_id, workflow_id) REFERENCES task_workflows(workspace_id, project_id, id)
```

### task_workflows

```sql
CONSTRAINT task_workflows_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT task_workflows_next_task_number_check CHECK ((next_task_number >= 1))
CONSTRAINT task_workflows_pkey PRIMARY KEY (id)
CONSTRAINT task_workflows_project_id_key UNIQUE (project_id)
CONSTRAINT task_workflows_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT task_workflows_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT task_workflows_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
```

### tasks

```sql
CONSTRAINT tasks_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT tasks_check CHECK (((due_date IS NULL) OR (start_date IS NULL) OR (due_date >= start_date)))
CONSTRAINT tasks_check1 CHECK (((parent_task_id IS NULL) OR (parent_task_id <> id)))
CONSTRAINT tasks_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT tasks_duration_days_check CHECK (((duration_days IS NULL) OR (duration_days >= 0)))
CONSTRAINT tasks_metadata_check CHECK ((jsonb_typeof(metadata) = 'object'::text))
CONSTRAINT tasks_parent_fkey FOREIGN KEY (workspace_id, project_id, parent_task_id) REFERENCES tasks(workspace_id, project_id, id) ON DELETE SET NULL
CONSTRAINT tasks_pkey PRIMARY KEY (id)
CONSTRAINT tasks_position_check CHECK (("position" >= 0))
CONSTRAINT tasks_priority_check CHECK ((priority = ANY (ARRAY['none'::text, 'low'::text, 'medium'::text, 'high'::text, 'urgent'::text])))
CONSTRAINT tasks_project_id_task_code_key UNIQUE (project_id, task_code)
CONSTRAINT tasks_project_id_task_number_key UNIQUE (project_id, task_number)
CONSTRAINT tasks_scheduling_mode_check CHECK ((scheduling_mode = ANY (ARRAY['manual'::text, 'automatic'::text])))
CONSTRAINT tasks_task_code_check CHECK ((btrim(task_code) <> ''::text))
CONSTRAINT tasks_task_number_check CHECK ((task_number >= 1))
CONSTRAINT tasks_title_check CHECK ((btrim(title) <> ''::text))
CONSTRAINT tasks_updated_by_fkey FOREIGN KEY (updated_by) REFERENCES users(id)
CONSTRAINT tasks_version_check CHECK ((version >= 1))
CONSTRAINT tasks_workspace_id_department_id_fkey FOREIGN KEY (workspace_id, department_id) REFERENCES departments(workspace_id, id) ON DELETE SET NULL
CONSTRAINT tasks_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT tasks_workspace_id_project_id_fkey FOREIGN KEY (workspace_id, project_id) REFERENCES projects(workspace_id, id)
CONSTRAINT tasks_workspace_id_project_id_id_key UNIQUE (workspace_id, project_id, id)
CONSTRAINT tasks_workspace_id_project_id_milestone_id_fkey FOREIGN KEY (workspace_id, project_id, milestone_id) REFERENCES project_milestones(workspace_id, project_id, id) ON DELETE SET NULL
CONSTRAINT tasks_workspace_id_project_id_production_phase_id_fkey FOREIGN KEY (workspace_id, project_id, production_phase_id) REFERENCES production_phases(workspace_id, project_id, id) ON DELETE SET NULL
CONSTRAINT tasks_workspace_id_project_id_status_id_fkey FOREIGN KEY (workspace_id, project_id, status_id) REFERENCES task_statuses(workspace_id, project_id, id)
CONSTRAINT tasks_workspace_id_project_id_workflow_id_fkey FOREIGN KEY (workspace_id, project_id, workflow_id) REFERENCES task_workflows(workspace_id, project_id, id)
```

### user_profiles

```sql
CONSTRAINT user_profiles_pkey PRIMARY KEY (id)
CONSTRAINT user_profiles_user_id_fkey FOREIGN KEY (user_id) REFERENCES users(id)
CONSTRAINT user_profiles_user_id_key UNIQUE (user_id)
```

### users

```sql
CONSTRAINT users_email_unique UNIQUE (email)
CONSTRAINT users_pkey PRIMARY KEY (id)
CONSTRAINT users_status_check CHECK ((status = ANY (ARRAY['active'::text, 'disabled'::text, 'suspended'::text])))
```

### working_calendar_exceptions

```sql
CONSTRAINT working_calendar_exceptions_exception_type_check CHECK ((exception_type = ANY (ARRAY['holiday'::text, 'working_day'::text])))
CONSTRAINT working_calendar_exceptions_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT working_calendar_exceptions_pkey PRIMARY KEY (id)
CONSTRAINT working_calendar_exceptions_working_calendar_id_exception_d_key UNIQUE (working_calendar_id, exception_date)
CONSTRAINT working_calendar_exceptions_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT working_calendar_exceptions_workspace_id_working_calendar__fkey FOREIGN KEY (workspace_id, working_calendar_id) REFERENCES working_calendars(workspace_id, id) ON DELETE CASCADE
```

### working_calendars

```sql
CONSTRAINT working_calendars_archived_by_fkey FOREIGN KEY (archived_by) REFERENCES users(id)
CONSTRAINT working_calendars_created_by_fkey FOREIGN KEY (created_by) REFERENCES users(id)
CONSTRAINT working_calendars_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT working_calendars_pkey PRIMARY KEY (id)
CONSTRAINT working_calendars_working_days_check CHECK (((jsonb_typeof(working_days) = 'array'::text) AND (jsonb_array_length(working_days) >= 1)))
CONSTRAINT working_calendars_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT working_calendars_workspace_id_id_key UNIQUE (workspace_id, id)
```

### workspace_invitations

```sql
CONSTRAINT workspace_invitations_check CHECK ((expires_at > created_at))
CONSTRAINT workspace_invitations_check1 CHECK ((((status = 'accepted'::text) = (accepted_at IS NOT NULL)) AND ((accepted_at IS NULL) OR ((accepted_at >= created_at) AND (accepted_at <= expires_at)))))
CONSTRAINT workspace_invitations_email_check CHECK ((POSITION(('@'::text) IN (email)) > 1))
CONSTRAINT workspace_invitations_pkey PRIMARY KEY (id)
CONSTRAINT workspace_invitations_status_check CHECK ((status = ANY (ARRAY['pending'::text, 'accepted'::text, 'revoked'::text, 'expired'::text])))
CONSTRAINT workspace_invitations_token_hash_check CHECK ((token_hash ~ '^[0-9a-f]{64}$'::text))
CONSTRAINT workspace_invitations_token_hash_key UNIQUE (token_hash)
CONSTRAINT workspace_invitations_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT workspace_invitations_workspace_id_invited_by_fkey FOREIGN KEY (workspace_id, invited_by) REFERENCES workspace_members(workspace_id, user_id)
CONSTRAINT workspace_invitations_workspace_id_role_id_fkey FOREIGN KEY (workspace_id, role_id) REFERENCES roles(workspace_id, id)
```

### workspace_member_roles

```sql
CONSTRAINT workspace_member_roles_pkey PRIMARY KEY (id)
CONSTRAINT workspace_member_roles_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT workspace_member_roles_workspace_id_role_id_fkey FOREIGN KEY (workspace_id, role_id) REFERENCES roles(workspace_id, id)
CONSTRAINT workspace_member_roles_workspace_id_workspace_member_id_fkey FOREIGN KEY (workspace_id, workspace_member_id) REFERENCES workspace_members(workspace_id, id)
CONSTRAINT workspace_member_roles_workspace_member_id_role_id_key UNIQUE (workspace_member_id, role_id)
```

### workspace_members

```sql
CONSTRAINT workspace_members_pkey PRIMARY KEY (id)
CONSTRAINT workspace_members_status_check CHECK ((status = ANY (ARRAY['active'::text, 'suspended'::text, 'left'::text])))
CONSTRAINT workspace_members_user_id_fkey FOREIGN KEY (user_id) REFERENCES users(id)
CONSTRAINT workspace_members_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT workspace_members_workspace_id_id_key UNIQUE (workspace_id, id)
CONSTRAINT workspace_members_workspace_id_user_id_is_active_key UNIQUE (workspace_id, user_id, is_active)
CONSTRAINT workspace_members_workspace_id_user_id_key UNIQUE (workspace_id, user_id)
```

### workspace_settings

```sql
CONSTRAINT workspace_settings_pkey PRIMARY KEY (id)
CONSTRAINT workspace_settings_week_start_check CHECK (((week_start >= 1) AND (week_start <= 7)))
CONSTRAINT workspace_settings_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT workspace_settings_workspace_id_key UNIQUE (workspace_id)
```

### workspace_storage_quotas

```sql
CONSTRAINT workspace_storage_quotas_pkey PRIMARY KEY (id)
CONSTRAINT workspace_storage_quotas_updated_by_fkey FOREIGN KEY (updated_by) REFERENCES users(id)
CONSTRAINT workspace_storage_quotas_workspace_id_fkey FOREIGN KEY (workspace_id) REFERENCES workspaces(id)
CONSTRAINT workspace_storage_quotas_workspace_id_key UNIQUE (workspace_id)
CONSTRAINT wsq_capacity_check CHECK ((is_unlimited OR ((quota_bytes IS NOT NULL) AND ((committed_bytes + reserved_bytes) <= quota_bytes))))
CONSTRAINT wsq_committed_bytes_check CHECK ((committed_bytes >= 0))
CONSTRAINT wsq_quota_bytes_check CHECK (((quota_bytes IS NULL) OR (quota_bytes >= 0)))
CONSTRAINT wsq_reserved_bytes_check CHECK ((reserved_bytes >= 0))
CONSTRAINT wsq_version_check CHECK ((version >= 1))
```

### workspaces

```sql
CONSTRAINT active_owner FOREIGN KEY (id, owner_id, owner_active) REFERENCES workspace_members(workspace_id, user_id, is_active) DEFERRABLE INITIALLY DEFERRED
CONSTRAINT workspaces_default_currency_check CHECK ((default_currency ~ '^[A-Z]{3}$'::text))
CONSTRAINT workspaces_metadata_check CHECK ((jsonb_typeof(metadata) = 'object'::text))
CONSTRAINT workspaces_name_check CHECK ((btrim(name) <> ''::text))
CONSTRAINT workspaces_owner_id_fkey FOREIGN KEY (owner_id) REFERENCES users(id)
CONSTRAINT workspaces_pkey PRIMARY KEY (id)
CONSTRAINT workspaces_slug_check CHECK ((slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'::text))
CONSTRAINT workspaces_slug_key UNIQUE (slug)
CONSTRAINT workspaces_status_check CHECK ((status = ANY (ARRAY['active'::text, 'suspended'::text, 'archived'::text])))
```


## cineku_engine

### processed_events

```sql
CONSTRAINT processed_events_event_type_check CHECK ((btrim(event_type) <> ''::text))
CONSTRAINT processed_events_metadata_check CHECK ((metadata = ANY (ARRAY['{}'::jsonb, '{"result": "ok"}'::jsonb, '{"result": "ignored"}'::jsonb])))
CONSTRAINT processed_events_pkey PRIMARY KEY (event_id)
CONSTRAINT processed_events_schema_version_check CHECK ((schema_version > 0))
```

### processing_jobs

```sql
CONSTRAINT processing_jobs_attempt_count_check CHECK ((attempt_count >= 0))
CONSTRAINT processing_jobs_check CHECK (((status = 'completed'::text) = (completed_at IS NOT NULL)))
CONSTRAINT processing_jobs_check1 CHECK (((status <> ALL (ARRAY['running'::text, 'completed'::text])) OR (started_at IS NOT NULL)))
CONSTRAINT processing_jobs_check2 CHECK ((completed_at >= started_at))
CONSTRAINT processing_jobs_error_code_check CHECK ((error_code = ANY (ARRAY['timeout'::text, 'unavailable'::text, 'invalid_input'::text, 'internal'::text])))
CONSTRAINT processing_jobs_job_type_check CHECK ((btrim(job_type) <> ''::text))
CONSTRAINT processing_jobs_pkey PRIMARY KEY (id)
CONSTRAINT processing_jobs_status_check CHECK ((status = ANY (ARRAY['pending'::text, 'running'::text, 'completed'::text, 'failed'::text])))
```

### schema_versions

```sql
CONSTRAINT schema_versions_pkey PRIMARY KEY (version)
CONSTRAINT schema_versions_version_check CHECK ((version > 0))
```
