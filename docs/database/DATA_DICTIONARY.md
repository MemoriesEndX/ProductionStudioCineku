# Kamus data

Klasifikasi dijelaskan dalam [keamanan](SECURITY.md). Kolom wajib memiliki NOT NULL.

## cineku_studio

| Tabel | Kolom | Tipe | Wajib | Default atau ekspresi | Kelas |
|---|---|---|---|---|---|
| account_events | id | `uuid` | Ya | `—` | Rahasia |
| account_events | user_id | `bigint` | Tidak | `—` | Pribadi |
| account_events | action | `text` | Ya | `—` | Rahasia |
| account_events | request_id | `uuid` | Ya | `—` | Rahasia |
| account_events | correlation_id | `uuid` | Ya | `—` | Rahasia |
| account_events | occurred_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| activity_logs | id | `uuid` | Ya | `—` | Rahasia |
| activity_logs | workspace_id | `uuid` | Ya | `—` | Rahasia |
| activity_logs | actor_id | `bigint` | Tidak | `—` | Pribadi |
| activity_logs | action | `text` | Ya | `—` | Rahasia |
| activity_logs | entity_type | `text` | Ya | `—` | Rahasia |
| activity_logs | entity_id | `text` | Ya | `—` | Rahasia |
| activity_logs | correlation_id | `uuid` | Ya | `—` | Rahasia |
| activity_logs | request_id | `uuid` | Ya | `—` | Rahasia |
| activity_logs | previous_values | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| activity_logs | new_values | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| activity_logs | metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| activity_logs | occurred_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| activity_logs | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| activity_logs | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| activity_logs | event_name | `text` | Tidak | `—` | Rahasia |
| asset_folders | id | `uuid` | Ya | `—` | Rahasia |
| asset_folders | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_folders | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_folders | parent_id | `uuid` | Tidak | `—` | Rahasia |
| asset_folders | name | `character varying(160)` | Ya | `—` | Rahasia |
| asset_folders | normalized_name | `character varying(160)` | Ya | `—` | Rahasia |
| asset_folders | depth | `integer` | Ya | `0` | Rahasia |
| asset_folders | version | `integer` | Ya | `1` | Rahasia |
| asset_folders | created_by | `bigint` | Tidak | `—` | Pribadi |
| asset_folders | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| asset_folders | archived_by | `bigint` | Tidak | `—` | Rahasia |
| asset_folders | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_folders | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_lifecycle_histories | id | `uuid` | Ya | `—` | Rahasia |
| asset_lifecycle_histories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_lifecycle_histories | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_lifecycle_histories | asset_id | `uuid` | Ya | `—` | Rahasia |
| asset_lifecycle_histories | from_state | `character varying(24)` | Tidak | `—` | Rahasia |
| asset_lifecycle_histories | to_state | `character varying(24)` | Ya | `—` | Rahasia |
| asset_lifecycle_histories | reason | `character varying(500)` | Tidak | `—` | Rahasia |
| asset_lifecycle_histories | actor_id | `bigint` | Tidak | `—` | Pribadi |
| asset_lifecycle_histories | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_links | id | `uuid` | Ya | `—` | Rahasia |
| asset_links | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_links | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_links | asset_id | `uuid` | Ya | `—` | Rahasia |
| asset_links | asset_version_id | `uuid` | Ya | `—` | Rahasia |
| asset_links | entity_type | `character varying(40)` | Ya | `—` | Rahasia |
| asset_links | entity_id | `uuid` | Ya | `—` | Rahasia |
| asset_links | role | `character varying(40)` | Ya | `'reference'::character varying` | Rahasia |
| asset_links | is_protected_reference | `boolean` | Ya | `false` | Rahasia |
| asset_links | notes | `character varying(500)` | Tidak | `—` | Rahasia |
| asset_links | created_by | `bigint` | Tidak | `—` | Pribadi |
| asset_links | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_objects | id | `uuid` | Ya | `—` | Rahasia |
| asset_objects | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_objects | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_objects | object_key | `character varying(512)` | Ya | `—` | Rahasia |
| asset_objects | storage_disk | `character varying(32)` | Ya | `'s3'::character varying` | Rahasia |
| asset_objects | expected_byte_size | `bigint` | Ya | `—` | Rahasia |
| asset_objects | actual_byte_size | `bigint` | Tidak | `—` | Rahasia |
| asset_objects | declared_mime_type | `character varying(160)` | Ya | `—` | Rahasia |
| asset_objects | detected_mime_type | `character varying(160)` | Tidak | `—` | Rahasia |
| asset_objects | extension | `character varying(24)` | Ya | `—` | Rahasia |
| asset_objects | checksum_algorithm | `character varying(16)` | Ya | `'sha256'::character varying` | Rahasia |
| asset_objects | expected_checksum | `character varying(128)` | Tidak | `—` | Rahasia |
| asset_objects | verified_checksum | `character varying(128)` | Tidak | `—` | Rahasia |
| asset_objects | verification_status | `character varying(24)` | Ya | `'pending'::character varying` | Rahasia |
| asset_objects | verified_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| asset_objects | scan_status | `character varying(24)` | Ya | `'not_scanned'::character varying` | Rahasia |
| asset_objects | storage_state | `character varying(24)` | Ya | `'pending'::character varying` | Rahasia |
| asset_objects | etag | `character varying(128)` | Tidak | `—` | Rahasia |
| asset_objects | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_objects | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_objects | purged_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| asset_purge_requests | id | `uuid` | Ya | `—` | Rahasia |
| asset_purge_requests | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_purge_requests | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_purge_requests | asset_id | `uuid` | Ya | `—` | Rahasia |
| asset_purge_requests | object_id | `uuid` | Ya | `—` | Rahasia |
| asset_purge_requests | requested_by | `bigint` | Ya | `—` | Rahasia |
| asset_purge_requests | reason | `character varying(500)` | Ya | `—` | Rahasia |
| asset_purge_requests | status | `character varying(24)` | Ya | `'requested'::character varying` | Rahasia |
| asset_purge_requests | idempotency_key | `character varying(128)` | Tidak | `—` | Rahasia |
| asset_purge_requests | freed_bytes | `bigint` | Ya | `0` | Rahasia |
| asset_purge_requests | error_message | `character varying(500)` | Tidak | `—` | Rahasia |
| asset_purge_requests | executed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| asset_purge_requests | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_purge_requests | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_tag_assignments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_tag_assignments | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_tag_assignments | asset_id | `uuid` | Ya | `—` | Rahasia |
| asset_tag_assignments | tag_id | `uuid` | Ya | `—` | Rahasia |
| asset_tag_assignments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_tags | id | `uuid` | Ya | `—` | Rahasia |
| asset_tags | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_tags | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_tags | name | `character varying(64)` | Ya | `—` | Rahasia |
| asset_tags | normalized_name | `character varying(64)` | Ya | `—` | Rahasia |
| asset_tags | color | `character varying(24)` | Ya | `'slate'::character varying` | Rahasia |
| asset_tags | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_upload_parts | id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_parts | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_parts | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_parts | session_id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_parts | part_number | `integer` | Ya | `—` | Rahasia |
| asset_upload_parts | byte_size | `bigint` | Ya | `—` | Rahasia |
| asset_upload_parts | etag | `character varying(128)` | Ya | `—` | Rahasia |
| asset_upload_parts | uploaded_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_upload_sessions | id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_sessions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_sessions | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_sessions | actor_id | `bigint` | Ya | `—` | Pribadi |
| asset_upload_sessions | asset_id | `uuid` | Tidak | `—` | Rahasia |
| asset_upload_sessions | folder_id | `uuid` | Tidak | `—` | Rahasia |
| asset_upload_sessions | object_id | `uuid` | Ya | `—` | Rahasia |
| asset_upload_sessions | asset_version_id | `uuid` | Tidak | `—` | Rahasia |
| asset_upload_sessions | display_name | `character varying(200)` | Ya | `—` | Rahasia |
| asset_upload_sessions | original_filename | `character varying(240)` | Ya | `—` | Rahasia |
| asset_upload_sessions | category | `character varying(40)` | Ya | `'other'::character varying` | Rahasia |
| asset_upload_sessions | declared_mime_type | `character varying(160)` | Ya | `—` | Rahasia |
| asset_upload_sessions | extension | `character varying(24)` | Ya | `—` | Rahasia |
| asset_upload_sessions | expected_byte_size | `bigint` | Ya | `—` | Rahasia |
| asset_upload_sessions | expected_checksum | `character varying(128)` | Tidak | `—` | Rahasia |
| asset_upload_sessions | upload_method | `character varying(24)` | Ya | `—` | Rahasia |
| asset_upload_sessions | s3_upload_id | `character varying(256)` | Tidak | `—` | Rahasia |
| asset_upload_sessions | part_size_bytes | `bigint` | Tidak | `—` | Rahasia |
| asset_upload_sessions | expected_part_count | `integer` | Tidak | `—` | Rahasia |
| asset_upload_sessions | status | `character varying(24)` | Ya | `'initiated'::character varying` | Rahasia |
| asset_upload_sessions | idempotency_key | `character varying(128)` | Tidak | `—` | Rahasia |
| asset_upload_sessions | request_fingerprint | `character varying(64)` | Tidak | `—` | Rahasia |
| asset_upload_sessions | failure_reason | `character varying(500)` | Tidak | `—` | Rahasia |
| asset_upload_sessions | notes | `text` | Tidak | `—` | Rahasia |
| asset_upload_sessions | manual_metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| asset_upload_sessions | expires_at | `timestamp with time zone` | Ya | `—` | Rahasia |
| asset_upload_sessions | completed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| asset_upload_sessions | aborted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| asset_upload_sessions | version | `integer` | Ya | `1` | Rahasia |
| asset_upload_sessions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_upload_sessions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_upload_sessions | staging_object_key | `character varying(512)` | Tidak | `—` | Rahasia |
| asset_versions | id | `uuid` | Ya | `—` | Rahasia |
| asset_versions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| asset_versions | project_id | `uuid` | Ya | `—` | Rahasia |
| asset_versions | asset_id | `uuid` | Ya | `—` | Rahasia |
| asset_versions | object_id | `uuid` | Ya | `—` | Rahasia |
| asset_versions | version_number | `integer` | Ya | `—` | Rahasia |
| asset_versions | original_filename | `character varying(240)` | Ya | `—` | Rahasia |
| asset_versions | byte_size | `bigint` | Ya | `—` | Rahasia |
| asset_versions | mime_type | `character varying(160)` | Ya | `—` | Rahasia |
| asset_versions | extension | `character varying(24)` | Ya | `—` | Rahasia |
| asset_versions | checksum_sha256 | `character varying(128)` | Tidak | `—` | Rahasia |
| asset_versions | verification_status | `character varying(24)` | Ya | `'verified'::character varying` | Rahasia |
| asset_versions | scan_status | `character varying(24)` | Ya | `'not_scanned'::character varying` | Rahasia |
| asset_versions | manual_metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| asset_versions | notes | `text` | Tidak | `—` | Rahasia |
| asset_versions | uploaded_by | `bigint` | Tidak | `—` | Rahasia |
| asset_versions | finalized_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| asset_versions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| assets | id | `uuid` | Ya | `—` | Rahasia |
| assets | workspace_id | `uuid` | Ya | `—` | Rahasia |
| assets | project_id | `uuid` | Ya | `—` | Rahasia |
| assets | folder_id | `uuid` | Tidak | `—` | Rahasia |
| assets | display_name | `character varying(200)` | Ya | `—` | Rahasia |
| assets | normalized_name | `character varying(200)` | Ya | `—` | Rahasia |
| assets | original_filename | `character varying(240)` | Ya | `—` | Rahasia |
| assets | description | `text` | Tidak | `—` | Rahasia |
| assets | category | `character varying(40)` | Ya | `'other'::character varying` | Rahasia |
| assets | lifecycle_state | `character varying(24)` | Ya | `'active'::character varying` | Rahasia |
| assets | current_version_id | `uuid` | Tidak | `—` | Rahasia |
| assets | next_version_number | `integer` | Ya | `1` | Rahasia |
| assets | is_sensitive | `boolean` | Ya | `false` | Rahasia |
| assets | manual_metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| assets | version | `integer` | Ya | `1` | Rahasia |
| assets | created_by | `bigint` | Tidak | `—` | Pribadi |
| assets | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| assets | archived_by | `bigint` | Tidak | `—` | Rahasia |
| assets | trashed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| assets | trashed_by | `bigint` | Tidak | `—` | Rahasia |
| assets | purged_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| assets | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| assets | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| audit_logs | id | `uuid` | Ya | `—` | Rahasia |
| audit_logs | workspace_id | `uuid` | Ya | `—` | Rahasia |
| audit_logs | actor_id | `bigint` | Tidak | `—` | Pribadi |
| audit_logs | action | `text` | Ya | `—` | Rahasia |
| audit_logs | entity_type | `text` | Ya | `—` | Rahasia |
| audit_logs | entity_id | `text` | Ya | `—` | Rahasia |
| audit_logs | correlation_id | `uuid` | Ya | `—` | Rahasia |
| audit_logs | request_id | `uuid` | Ya | `—` | Rahasia |
| audit_logs | previous_values | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| audit_logs | new_values | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| audit_logs | metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| audit_logs | occurred_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| audit_logs | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| audit_logs | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| audit_logs | event_name | `text` | Tidak | `—` | Rahasia |
| breakdown_categories | id | `uuid` | Ya | `—` | Rahasia |
| breakdown_categories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| breakdown_categories | project_id | `uuid` | Ya | `—` | Rahasia |
| breakdown_categories | department_id | `uuid` | Tidak | `—` | Rahasia |
| breakdown_categories | code | `text` | Ya | `—` | Rahasia |
| breakdown_categories | name | `text` | Ya | `—` | Rahasia |
| breakdown_categories | color | `text` | Ya | `'violet'::text` | Rahasia |
| breakdown_categories | sort_order | `integer` | Ya | `0` | Rahasia |
| breakdown_categories | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| breakdown_categories | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| breakdown_categories | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| breakdown_elements | id | `uuid` | Ya | `—` | Rahasia |
| breakdown_elements | workspace_id | `uuid` | Ya | `—` | Rahasia |
| breakdown_elements | project_id | `uuid` | Ya | `—` | Rahasia |
| breakdown_elements | category_id | `uuid` | Ya | `—` | Rahasia |
| breakdown_elements | department_id | `uuid` | Tidak | `—` | Rahasia |
| breakdown_elements | name | `text` | Ya | `—` | Rahasia |
| breakdown_elements | description | `text` | Tidak | `—` | Rahasia |
| breakdown_elements | default_unit | `text` | Tidak | `—` | Rahasia |
| breakdown_elements | notes | `text` | Tidak | `—` | Rahasia |
| breakdown_elements | status | `text` | Ya | `'active'::text` | Rahasia |
| breakdown_elements | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| breakdown_elements | created_by | `bigint` | Ya | `—` | Pribadi |
| breakdown_elements | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| breakdown_elements | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| budget_categories | id | `uuid` | Ya | `—` | Rahasia |
| budget_categories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| budget_categories | project_id | `uuid` | Ya | `—` | Rahasia |
| budget_categories | code | `character varying(30)` | Ya | `—` | Rahasia |
| budget_categories | name | `character varying(120)` | Ya | `—` | Rahasia |
| budget_categories | sort_order | `integer` | Ya | `100` | Rahasia |
| budget_categories | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| budget_categories | created_by | `bigint` | Tidak | `—` | Pribadi |
| budget_categories | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| budget_categories | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| budget_line_items | id | `uuid` | Ya | `—` | Rahasia |
| budget_line_items | workspace_id | `uuid` | Ya | `—` | Rahasia |
| budget_line_items | project_id | `uuid` | Ya | `—` | Rahasia |
| budget_line_items | budget_version_id | `uuid` | Ya | `—` | Rahasia |
| budget_line_items | logical_key | `uuid` | Ya | `—` | Rahasia |
| budget_line_items | budget_category_id | `uuid` | Ya | `—` | Rahasia |
| budget_line_items | department_id | `uuid` | Tidak | `—` | Rahasia |
| budget_line_items | production_phase_id | `uuid` | Tidak | `—` | Rahasia |
| budget_line_items | cost_code | `character varying(40)` | Ya | `—` | Rahasia |
| budget_line_items | description | `character varying(240)` | Ya | `—` | Rahasia |
| budget_line_items | unit | `character varying(20)` | Ya | `'item'::character varying` | Rahasia |
| budget_line_items | custom_unit | `character varying(40)` | Tidak | `—` | Rahasia |
| budget_line_items | quantity | `numeric(14,4)` | Ya | `1.0000` | Rahasia |
| budget_line_items | unit_cost | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| budget_line_items | estimated_amount | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| budget_line_items | crew_rate_snapshot | `numeric(20,2)` | Tidak | `—` | Rahasia |
| budget_line_items | notes | `text` | Tidak | `—` | Rahasia |
| budget_line_items | sort_order | `integer` | Ya | `1000` | Rahasia |
| budget_line_items | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| budget_line_items | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| budget_versions | id | `uuid` | Ya | `—` | Rahasia |
| budget_versions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| budget_versions | project_id | `uuid` | Ya | `—` | Rahasia |
| budget_versions | project_budget_id | `uuid` | Ya | `—` | Rahasia |
| budget_versions | version_number | `integer` | Ya | `—` | Rahasia |
| budget_versions | title | `character varying(160)` | Ya | `—` | Rahasia |
| budget_versions | status | `character varying(24)` | Ya | `'draft'::character varying` | Rahasia |
| budget_versions | currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| budget_versions | total_amount | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| budget_versions | amendment_reason | `text` | Tidak | `—` | Rahasia |
| budget_versions | rejection_reason | `text` | Tidak | `—` | Rahasia |
| budget_versions | override_reason | `text` | Tidak | `—` | Rahasia |
| budget_versions | submitted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| budget_versions | submitted_by | `bigint` | Tidak | `—` | Rahasia |
| budget_versions | approved_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| budget_versions | approved_by | `bigint` | Tidak | `—` | Rahasia |
| budget_versions | rejected_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| budget_versions | rejected_by | `bigint` | Tidak | `—` | Rahasia |
| budget_versions | version | `integer` | Ya | `1` | Rahasia |
| budget_versions | created_by | `bigint` | Tidak | `—` | Pribadi |
| budget_versions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| budget_versions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| cache | key | `character varying(255)` | Ya | `—` | Terbatas |
| cache | value | `text` | Ya | `—` | Terbatas |
| cache | expiration | `integer` | Ya | `—` | Terbatas |
| cache_locks | key | `character varying(255)` | Ya | `—` | Terbatas |
| cache_locks | owner | `character varying(255)` | Ya | `—` | Terbatas |
| cache_locks | expiration | `integer` | Ya | `—` | Terbatas |
| call_sheet_revisions | id | `uuid` | Ya | `—` | Rahasia |
| call_sheet_revisions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| call_sheet_revisions | project_id | `uuid` | Ya | `—` | Rahasia |
| call_sheet_revisions | call_sheet_id | `uuid` | Ya | `—` | Rahasia |
| call_sheet_revisions | revision_number | `integer` | Ya | `—` | Rahasia |
| call_sheet_revisions | status | `text` | Ya | `'draft'::text` | Rahasia |
| call_sheet_revisions | timezone | `text` | Ya | `—` | Rahasia |
| call_sheet_revisions | snapshot_json | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| call_sheet_revisions | content_hash | `text` | Ya | `—` | Rahasia |
| call_sheet_revisions | published_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| call_sheet_revisions | published_by | `bigint` | Tidak | `—` | Rahasia |
| call_sheet_revisions | created_by | `bigint` | Ya | `—` | Pribadi |
| call_sheet_revisions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| call_sheet_revisions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| call_sheets | id | `uuid` | Ya | `—` | Rahasia |
| call_sheets | workspace_id | `uuid` | Ya | `—` | Rahasia |
| call_sheets | project_id | `uuid` | Ya | `—` | Rahasia |
| call_sheets | shooting_day_id | `uuid` | Ya | `—` | Rahasia |
| call_sheets | title | `text` | Ya | `—` | Rahasia |
| call_sheets | parking_instructions | `text` | Tidak | `—` | Rahasia |
| call_sheets | emergency_info | `text` | Tidak | `—` | Rahasia |
| call_sheets | general_notes | `text` | Tidak | `—` | Rahasia |
| call_sheets | operational_contacts | `jsonb` | Ya | `'[]'::jsonb` | Rahasia |
| call_sheets | next_revision_number | `integer` | Ya | `1` | Rahasia |
| call_sheets | version | `integer` | Ya | `1` | Rahasia |
| call_sheets | created_by | `bigint` | Ya | `—` | Pribadi |
| call_sheets | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| call_sheets | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| characters | id | `uuid` | Ya | `—` | Rahasia |
| characters | workspace_id | `uuid` | Ya | `—` | Rahasia |
| characters | project_id | `uuid` | Ya | `—` | Rahasia |
| characters | name | `text` | Ya | `—` | Rahasia |
| characters | alternate_names | `text` | Tidak | `—` | Rahasia |
| characters | description | `text` | Tidak | `—` | Rahasia |
| characters | character_type | `text` | Ya | `'supporting'::text` | Rahasia |
| characters | crew_profile_id | `uuid` | Tidak | `—` | Rahasia |
| characters | casting_status | `text` | Ya | `'unassigned'::text` | Rahasia |
| characters | notes | `text` | Tidak | `—` | Rahasia |
| characters | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| characters | archived_by | `bigint` | Tidak | `—` | Rahasia |
| characters | created_by | `bigint` | Ya | `—` | Pribadi |
| characters | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| characters | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| continuity_notes | id | `uuid` | Ya | `—` | Rahasia |
| continuity_notes | workspace_id | `uuid` | Ya | `—` | Rahasia |
| continuity_notes | project_id | `uuid` | Ya | `—` | Rahasia |
| continuity_notes | shooting_day_id | `uuid` | Ya | `—` | Rahasia |
| continuity_notes | scene_id | `uuid` | Tidak | `—` | Rahasia |
| continuity_notes | shot_execution_id | `uuid` | Tidak | `—` | Rahasia |
| continuity_notes | category | `text` | Ya | `'general'::text` | Rahasia |
| continuity_notes | body | `text` | Ya | `—` | Rahasia |
| continuity_notes | created_by | `bigint` | Ya | `—` | Pribadi |
| continuity_notes | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| continuity_notes | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| cost_commitments | id | `uuid` | Ya | `—` | Rahasia |
| cost_commitments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| cost_commitments | project_id | `uuid` | Ya | `—` | Rahasia |
| cost_commitments | project_budget_id | `uuid` | Ya | `—` | Rahasia |
| cost_commitments | commitment_number | `character varying(40)` | Ya | `—` | Rahasia |
| cost_commitments | budget_line_logical_key | `uuid` | Tidak | `—` | Rahasia |
| cost_commitments | budget_category_id | `uuid` | Ya | `—` | Rahasia |
| cost_commitments | department_id | `uuid` | Tidak | `—` | Rahasia |
| cost_commitments | shooting_day_id | `uuid` | Tidak | `—` | Rahasia |
| cost_commitments | description | `character varying(240)` | Ya | `—` | Rahasia |
| cost_commitments | vendor_name | `character varying(160)` | Tidak | `—` | Rahasia |
| cost_commitments | currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| cost_commitments | original_amount | `numeric(20,2)` | Ya | `—` | Rahasia |
| cost_commitments | consumed_amount | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| cost_commitments | released_amount | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| cost_commitments | status | `character varying(24)` | Ya | `'active'::character varying` | Rahasia |
| cost_commitments | override_reason | `text` | Tidak | `—` | Rahasia |
| cost_commitments | version | `integer` | Ya | `1` | Rahasia |
| cost_commitments | created_by | `bigint` | Tidak | `—` | Pribadi |
| cost_commitments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| cost_commitments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_assignments | id | `uuid` | Ya | `—` | Rahasia |
| crew_assignments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| crew_assignments | project_id | `uuid` | Ya | `—` | Rahasia |
| crew_assignments | crew_profile_id | `uuid` | Ya | `—` | Rahasia |
| crew_assignments | department_id | `uuid` | Ya | `—` | Rahasia |
| crew_assignments | crew_position_id | `uuid` | Ya | `—` | Rahasia |
| crew_assignments | status | `text` | Ya | `'proposed'::text` | Rahasia |
| crew_assignments | is_department_head | `boolean` | Ya | `false` | Rahasia |
| crew_assignments | start_date | `date` | Tidak | `—` | Rahasia |
| crew_assignments | end_date | `date` | Tidak | `—` | Rahasia |
| crew_assignments | actual_start_date | `date` | Tidak | `—` | Rahasia |
| crew_assignments | actual_end_date | `date` | Tidak | `—` | Rahasia |
| crew_assignments | responsibilities | `text` | Tidak | `—` | Rahasia |
| crew_assignments | notes | `text` | Tidak | `—` | Rahasia |
| crew_assignments | negotiated_rate | `numeric(20,2)` | Tidak | `—` | Rahasia |
| crew_assignments | rate_currency | `character(3)` | Tidak | `—` | Rahasia |
| crew_assignments | rate_unit | `text` | Tidak | `—` | Rahasia |
| crew_assignments | idempotency_key | `text` | Tidak | `—` | Rahasia |
| crew_assignments | metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| crew_assignments | created_by | `bigint` | Ya | `—` | Pribadi |
| crew_assignments | cancelled_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| crew_assignments | cancelled_by | `bigint` | Tidak | `—` | Rahasia |
| crew_assignments | cancellation_reason | `text` | Tidak | `—` | Rahasia |
| crew_assignments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_assignments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_assignments | deleted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| crew_availability | id | `uuid` | Ya | `—` | Rahasia |
| crew_availability | workspace_id | `uuid` | Ya | `—` | Rahasia |
| crew_availability | crew_profile_id | `uuid` | Ya | `—` | Rahasia |
| crew_availability | project_id | `uuid` | Tidak | `—` | Rahasia |
| crew_availability | start_date | `date` | Ya | `—` | Rahasia |
| crew_availability | end_date | `date` | Ya | `—` | Rahasia |
| crew_availability | status | `text` | Ya | `'available'::text` | Rahasia |
| crew_availability | reason | `text` | Tidak | `—` | Rahasia |
| crew_availability | created_by | `bigint` | Ya | `—` | Pribadi |
| crew_availability | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_availability | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_contracts | id | `uuid` | Ya | `—` | Rahasia |
| crew_contracts | workspace_id | `uuid` | Ya | `—` | Rahasia |
| crew_contracts | project_id | `uuid` | Ya | `—` | Rahasia |
| crew_contracts | crew_assignment_id | `uuid` | Ya | `—` | Rahasia |
| crew_contracts | reference_number | `text` | Ya | `—` | Rahasia |
| crew_contracts | title | `text` | Ya | `—` | Rahasia |
| crew_contracts | status | `text` | Ya | `'draft'::text` | Rahasia |
| crew_contracts | effective_date | `date` | Tidak | `—` | Rahasia |
| crew_contracts | expiration_date | `date` | Tidak | `—` | Rahasia |
| crew_contracts | signed_date | `date` | Tidak | `—` | Rahasia |
| crew_contracts | agreed_amount | `numeric(20,2)` | Tidak | `—` | Rahasia |
| crew_contracts | currency | `character(3)` | Tidak | `—` | Rahasia |
| crew_contracts | rate_unit | `text` | Tidak | `—` | Rahasia |
| crew_contracts | notes | `text` | Tidak | `—` | Rahasia |
| crew_contracts | created_by | `bigint` | Ya | `—` | Pribadi |
| crew_contracts | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_contracts | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_positions | id | `uuid` | Ya | `—` | Rahasia |
| crew_positions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| crew_positions | department_id | `uuid` | Ya | `—` | Rahasia |
| crew_positions | name | `text` | Ya | `—` | Rahasia |
| crew_positions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_positions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_positions | code | `text` | Tidak | `—` | Rahasia |
| crew_positions | description | `text` | Tidak | `—` | Rahasia |
| crew_positions | is_template | `boolean` | Ya | `false` | Rahasia |
| crew_positions | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| crew_positions | archived_by | `bigint` | Tidak | `—` | Rahasia |
| crew_profiles | id | `uuid` | Ya | `—` | Rahasia |
| crew_profiles | workspace_id | `uuid` | Ya | `—` | Rahasia |
| crew_profiles | classification | `text` | Ya | `'external'::text` | Rahasia |
| crew_profiles | workspace_member_id | `uuid` | Tidak | `—` | Rahasia |
| crew_profiles | display_name | `text` | Ya | `—` | Rahasia |
| crew_profiles | professional_name | `text` | Tidak | `—` | Rahasia |
| crew_profiles | bio | `text` | Tidak | `—` | Rahasia |
| crew_profiles | primary_department_id | `uuid` | Tidak | `—` | Rahasia |
| crew_profiles | primary_position_id | `uuid` | Tidak | `—` | Rahasia |
| crew_profiles | skills | `jsonb` | Ya | `'[]'::jsonb` | Rahasia |
| crew_profiles | experience_summary | `text` | Tidak | `—` | Rahasia |
| crew_profiles | professional_email | `text` | Tidak | `—` | Rahasia |
| crew_profiles | phone | `text` | Tidak | `—` | Rahasia |
| crew_profiles | location | `text` | Tidak | `—` | Rahasia |
| crew_profiles | portfolio_url | `text` | Tidak | `—` | Rahasia |
| crew_profiles | website_url | `text` | Tidak | `—` | Rahasia |
| crew_profiles | internal_notes | `text` | Tidak | `—` | Rahasia |
| crew_profiles | idempotency_key | `text` | Tidak | `—` | Rahasia |
| crew_profiles | metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| crew_profiles | created_by | `bigint` | Ya | `—` | Pribadi |
| crew_profiles | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| crew_profiles | archived_by | `bigint` | Tidak | `—` | Rahasia |
| crew_profiles | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_profiles | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_profiles | deleted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| crew_rates | id | `uuid` | Ya | `—` | Rahasia |
| crew_rates | workspace_id | `uuid` | Ya | `—` | Rahasia |
| crew_rates | crew_profile_id | `uuid` | Ya | `—` | Rahasia |
| crew_rates | crew_position_id | `uuid` | Tidak | `—` | Rahasia |
| crew_rates | amount | `numeric(20,2)` | Ya | `—` | Rahasia |
| crew_rates | currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| crew_rates | rate_unit | `text` | Ya | `'day'::text` | Rahasia |
| crew_rates | effective_from | `date` | Ya | `—` | Rahasia |
| crew_rates | effective_until | `date` | Tidak | `—` | Rahasia |
| crew_rates | notes | `text` | Tidak | `—` | Rahasia |
| crew_rates | created_by | `bigint` | Ya | `—` | Pribadi |
| crew_rates | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| crew_rates | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| crew_rates | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| daily_production_reports | id | `uuid` | Ya | `—` | Rahasia |
| daily_production_reports | workspace_id | `uuid` | Ya | `—` | Rahasia |
| daily_production_reports | project_id | `uuid` | Ya | `—` | Rahasia |
| daily_production_reports | shooting_day_id | `uuid` | Ya | `—` | Rahasia |
| daily_production_reports | revision_number | `integer` | Ya | `1` | Rahasia |
| daily_production_reports | status | `text` | Ya | `'draft'::text` | Rahasia |
| daily_production_reports | notes | `text` | Tidak | `—` | Rahasia |
| daily_production_reports | snapshot_json | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| daily_production_reports | finalized_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| daily_production_reports | finalized_by | `bigint` | Tidak | `—` | Rahasia |
| daily_production_reports | version | `integer` | Ya | `1` | Rahasia |
| daily_production_reports | created_by | `bigint` | Ya | `—` | Pribadi |
| daily_production_reports | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| daily_production_reports | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| deliverable_deliveries | id | `uuid` | Ya | `—` | Rahasia |
| deliverable_deliveries | workspace_id | `uuid` | Ya | `—` | Rahasia |
| deliverable_deliveries | project_id | `uuid` | Ya | `—` | Rahasia |
| deliverable_deliveries | deliverable_id | `uuid` | Ya | `—` | Rahasia |
| deliverable_deliveries | source_version_id | `uuid` | Tidak | `—` | Rahasia |
| deliverable_deliveries | recipient_label | `character varying(160)` | Ya | `—` | Rahasia |
| deliverable_deliveries | delivery_method | `character varying(80)` | Tidak | `—` | Rahasia |
| deliverable_deliveries | reference_code | `character varying(120)` | Tidak | `—` | Rahasia |
| deliverable_deliveries | status | `character varying(20)` | Ya | `'delivered'::character varying` | Rahasia |
| deliverable_deliveries | return_reason | `text` | Tidak | `—` | Rahasia |
| deliverable_deliveries | delivered_by | `bigint` | Tidak | `—` | Rahasia |
| deliverable_deliveries | delivered_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| deliverable_deliveries | accepted_by | `bigint` | Tidak | `—` | Rahasia |
| deliverable_deliveries | accepted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| deliverable_deliveries | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| deliverable_quality_checks | id | `uuid` | Ya | `—` | Rahasia |
| deliverable_quality_checks | workspace_id | `uuid` | Ya | `—` | Rahasia |
| deliverable_quality_checks | project_id | `uuid` | Ya | `—` | Rahasia |
| deliverable_quality_checks | deliverable_id | `uuid` | Ya | `—` | Rahasia |
| deliverable_quality_checks | check_code | `character varying(30)` | Ya | `—` | Rahasia |
| deliverable_quality_checks | label | `character varying(160)` | Ya | `—` | Rahasia |
| deliverable_quality_checks | is_required | `boolean` | Ya | `true` | Rahasia |
| deliverable_quality_checks | status | `character varying(20)` | Ya | `'pending'::character varying` | Rahasia |
| deliverable_quality_checks | notes | `text` | Tidak | `—` | Rahasia |
| deliverable_quality_checks | checked_by | `bigint` | Tidak | `—` | Rahasia |
| deliverable_quality_checks | checked_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| deliverable_quality_checks | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| deliverable_quality_checks | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| deliverables | id | `uuid` | Ya | `—` | Rahasia |
| deliverables | workspace_id | `uuid` | Ya | `—` | Rahasia |
| deliverables | project_id | `uuid` | Ya | `—` | Rahasia |
| deliverables | pipeline_id | `uuid` | Ya | `—` | Rahasia |
| deliverables | deliverable_code | `character varying(40)` | Ya | `—` | Rahasia |
| deliverables | title | `character varying(200)` | Ya | `—` | Rahasia |
| deliverables | deliverable_type | `character varying(32)` | Ya | `'picture_master'::character varying` | Rahasia |
| deliverables | source_version_id | `uuid` | Tidak | `—` | Rahasia |
| deliverables | department_id | `uuid` | Tidak | `—` | Rahasia |
| deliverables | due_date | `date` | Tidak | `—` | Rahasia |
| deliverables | status | `character varying(28)` | Ya | `'planned'::character varying` | Rahasia |
| deliverables | spec_json | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| deliverables | spec_verification_status | `character varying(20)` | Ya | `'required'::character varying` | Rahasia |
| deliverables | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| deliverables | version | `integer` | Ya | `1` | Rahasia |
| deliverables | created_by | `bigint` | Tidak | `—` | Pribadi |
| deliverables | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| deliverables | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| departments | id | `uuid` | Ya | `—` | Rahasia |
| departments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| departments | name | `text` | Ya | `—` | Rahasia |
| departments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| departments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| departments | code | `text` | Tidak | `—` | Rahasia |
| departments | description | `text` | Tidak | `—` | Rahasia |
| departments | color | `text` | Ya | `'slate'::text` | Rahasia |
| departments | sort_order | `integer` | Ya | `0` | Rahasia |
| departments | is_template | `boolean` | Ya | `false` | Rahasia |
| departments | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| departments | archived_by | `bigint` | Tidak | `—` | Rahasia |
| expense_line_items | id | `uuid` | Ya | `—` | Rahasia |
| expense_line_items | workspace_id | `uuid` | Ya | `—` | Rahasia |
| expense_line_items | project_id | `uuid` | Ya | `—` | Rahasia |
| expense_line_items | expense_request_id | `uuid` | Ya | `—` | Rahasia |
| expense_line_items | description | `character varying(240)` | Ya | `—` | Rahasia |
| expense_line_items | quantity | `numeric(14,4)` | Ya | `1.0000` | Rahasia |
| expense_line_items | unit_cost | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| expense_line_items | amount | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| expense_line_items | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| expense_requests | id | `uuid` | Ya | `—` | Rahasia |
| expense_requests | workspace_id | `uuid` | Ya | `—` | Rahasia |
| expense_requests | project_id | `uuid` | Ya | `—` | Rahasia |
| expense_requests | project_budget_id | `uuid` | Ya | `—` | Rahasia |
| expense_requests | expense_number | `character varying(40)` | Ya | `—` | Rahasia |
| expense_requests | budget_line_logical_key | `uuid` | Tidak | `—` | Rahasia |
| expense_requests | budget_category_id | `uuid` | Ya | `—` | Rahasia |
| expense_requests | department_id | `uuid` | Tidak | `—` | Rahasia |
| expense_requests | shooting_day_id | `uuid` | Tidak | `—` | Rahasia |
| expense_requests | commitment_id | `uuid` | Tidak | `—` | Rahasia |
| expense_requests | requester_id | `bigint` | Tidak | `—` | Rahasia |
| expense_requests | expense_date | `date` | Ya | `—` | Rahasia |
| expense_requests | description | `character varying(240)` | Ya | `—` | Rahasia |
| expense_requests | currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| expense_requests | amount | `numeric(20,2)` | Ya | `—` | Rahasia |
| expense_requests | status | `character varying(24)` | Ya | `'draft'::character varying` | Rahasia |
| expense_requests | notes | `text` | Tidak | `—` | Rahasia |
| expense_requests | rejection_reason | `text` | Tidak | `—` | Rahasia |
| expense_requests | override_reason | `text` | Tidak | `—` | Rahasia |
| expense_requests | settlement_reference | `character varying(120)` | Tidak | `—` | Rahasia |
| expense_requests | settlement_date | `date` | Tidak | `—` | Rahasia |
| expense_requests | submitted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| expense_requests | approved_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| expense_requests | approved_by | `bigint` | Tidak | `—` | Rahasia |
| expense_requests | rejected_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| expense_requests | rejected_by | `bigint` | Tidak | `—` | Rahasia |
| expense_requests | recognized_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| expense_requests | recognized_by | `bigint` | Tidak | `—` | Rahasia |
| expense_requests | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| expense_requests | version | `integer` | Ya | `1` | Rahasia |
| expense_requests | created_by | `bigint` | Tidak | `—` | Pribadi |
| expense_requests | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| expense_requests | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| expense_reversals | id | `uuid` | Ya | `—` | Rahasia |
| expense_reversals | workspace_id | `uuid` | Ya | `—` | Rahasia |
| expense_reversals | project_id | `uuid` | Ya | `—` | Rahasia |
| expense_reversals | expense_request_id | `uuid` | Ya | `—` | Rahasia |
| expense_reversals | amount | `numeric(20,2)` | Ya | `—` | Rahasia |
| expense_reversals | reason | `text` | Ya | `—` | Rahasia |
| expense_reversals | commitment_restored | `boolean` | Ya | `false` | Rahasia |
| expense_reversals | reversed_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| expense_reversals | created_by | `bigint` | Tidak | `—` | Pribadi |
| expense_reversals | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| failed_jobs | id | `bigint` | Ya | `nextval('failed_jobs_id_seq'::regclass)` | Terbatas |
| failed_jobs | uuid | `character varying(255)` | Ya | `—` | Terbatas |
| failed_jobs | connection | `text` | Ya | `—` | Terbatas |
| failed_jobs | queue | `text` | Ya | `—` | Terbatas |
| failed_jobs | payload | `text` | Ya | `—` | Terbatas |
| failed_jobs | exception | `text` | Ya | `—` | Terbatas |
| failed_jobs | failed_at | `timestamp(0) without time zone` | Ya | `CURRENT_TIMESTAMP` | Terbatas |
| financial_approval_histories | id | `uuid` | Ya | `—` | Rahasia |
| financial_approval_histories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| financial_approval_histories | project_id | `uuid` | Ya | `—` | Rahasia |
| financial_approval_histories | entity_type | `character varying(32)` | Ya | `—` | Rahasia |
| financial_approval_histories | entity_id | `uuid` | Ya | `—` | Rahasia |
| financial_approval_histories | from_status | `character varying(24)` | Tidak | `—` | Rahasia |
| financial_approval_histories | to_status | `character varying(24)` | Ya | `—` | Rahasia |
| financial_approval_histories | action | `character varying(32)` | Ya | `—` | Rahasia |
| financial_approval_histories | reason | `text` | Tidak | `—` | Rahasia |
| financial_approval_histories | actor_id | `bigint` | Tidak | `—` | Pribadi |
| financial_approval_histories | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| job_batches | id | `character varying(255)` | Ya | `—` | Terbatas |
| job_batches | name | `character varying(255)` | Ya | `—` | Terbatas |
| job_batches | total_jobs | `integer` | Ya | `—` | Terbatas |
| job_batches | pending_jobs | `integer` | Ya | `—` | Terbatas |
| job_batches | failed_jobs | `integer` | Ya | `—` | Terbatas |
| job_batches | failed_job_ids | `text` | Ya | `—` | Terbatas |
| job_batches | options | `text` | Tidak | `—` | Terbatas |
| job_batches | cancelled_at | `integer` | Tidak | `—` | Terbatas |
| job_batches | created_at | `integer` | Ya | `—` | Terbatas |
| job_batches | finished_at | `integer` | Tidak | `—` | Terbatas |
| jobs | id | `bigint` | Ya | `nextval('jobs_id_seq'::regclass)` | Terbatas |
| jobs | queue | `character varying(255)` | Ya | `—` | Terbatas |
| jobs | payload | `text` | Ya | `—` | Terbatas |
| jobs | attempts | `smallint` | Ya | `—` | Terbatas |
| jobs | reserved_at | `integer` | Tidak | `—` | Terbatas |
| jobs | available_at | `integer` | Ya | `—` | Terbatas |
| jobs | created_at | `integer` | Ya | `—` | Terbatas |
| migrations | id | `integer` | Ya | `nextval('migrations_id_seq'::regclass)` | Internal |
| migrations | migration | `character varying(255)` | Ya | `—` | Internal |
| migrations | batch | `integer` | Ya | `—` | Internal |
| outbox_events | id | `uuid` | Ya | `—` | Rahasia |
| outbox_events | workspace_id | `uuid` | Ya | `—` | Rahasia |
| outbox_events | event_id | `uuid` | Ya | `—` | Rahasia |
| outbox_events | event_type | `text` | Ya | `—` | Rahasia |
| outbox_events | schema_version | `integer` | Ya | `1` | Rahasia |
| outbox_events | project_id | `uuid` | Tidak | `—` | Rahasia |
| outbox_events | aggregate_id | `uuid` | Ya | `—` | Rahasia |
| outbox_events | payload | `jsonb` | Ya | `—` | Rahasia |
| outbox_events | status | `text` | Ya | `'pending'::text` | Rahasia |
| outbox_events | retry_count | `integer` | Ya | `0` | Rahasia |
| outbox_events | available_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| outbox_events | occurred_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| outbox_events | published_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| outbox_events | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| outbox_events | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| password_reset_tokens | email | `character varying(255)` | Ya | `—` | Terbatas |
| password_reset_tokens | token | `character varying(255)` | Ya | `—` | Terbatas |
| password_reset_tokens | created_at | `timestamp(0) without time zone` | Tidak | `—` | Terbatas |
| permissions | id | `uuid` | Ya | `—` | Internal |
| permissions | code | `text` | Ya | `—` | Internal |
| permissions | name | `text` | Ya | `—` | Internal |
| permissions | created_at | `timestamp with time zone` | Ya | `now()` | Internal |
| permissions | updated_at | `timestamp with time zone` | Ya | `now()` | Internal |
| personal_access_tokens | id | `bigint` | Ya | `nextval('personal_access_tokens_id_seq'::regclass)` | Rahasia |
| personal_access_tokens | tokenable_type | `character varying(255)` | Ya | `—` | Rahasia |
| personal_access_tokens | tokenable_id | `bigint` | Ya | `—` | Rahasia |
| personal_access_tokens | name | `text` | Ya | `—` | Rahasia |
| personal_access_tokens | token | `character varying(64)` | Ya | `—` | Terbatas |
| personal_access_tokens | abilities | `text` | Tidak | `—` | Rahasia |
| personal_access_tokens | last_used_at | `timestamp(0) without time zone` | Tidak | `—` | Rahasia |
| personal_access_tokens | expires_at | `timestamp(0) without time zone` | Tidak | `—` | Rahasia |
| personal_access_tokens | created_at | `timestamp(0) without time zone` | Tidak | `—` | Rahasia |
| personal_access_tokens | updated_at | `timestamp(0) without time zone` | Tidak | `—` | Rahasia |
| petty_cash_funds | id | `uuid` | Ya | `—` | Rahasia |
| petty_cash_funds | workspace_id | `uuid` | Ya | `—` | Rahasia |
| petty_cash_funds | project_id | `uuid` | Ya | `—` | Rahasia |
| petty_cash_funds | name | `character varying(120)` | Ya | `—` | Rahasia |
| petty_cash_funds | code | `character varying(30)` | Ya | `—` | Rahasia |
| petty_cash_funds | currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| petty_cash_funds | custodian_id | `bigint` | Tidak | `—` | Rahasia |
| petty_cash_funds | opening_balance | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| petty_cash_funds | current_balance | `numeric(20,2)` | Ya | `0.00` | Rahasia |
| petty_cash_funds | status | `character varying(20)` | Ya | `'open'::character varying` | Rahasia |
| petty_cash_funds | reconciled_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| petty_cash_funds | closed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| petty_cash_funds | version | `integer` | Ya | `1` | Rahasia |
| petty_cash_funds | created_by | `bigint` | Tidak | `—` | Pribadi |
| petty_cash_funds | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| petty_cash_funds | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| petty_cash_transactions | id | `uuid` | Ya | `—` | Rahasia |
| petty_cash_transactions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| petty_cash_transactions | project_id | `uuid` | Ya | `—` | Rahasia |
| petty_cash_transactions | petty_cash_fund_id | `uuid` | Ya | `—` | Rahasia |
| petty_cash_transactions | transaction_number | `character varying(40)` | Ya | `—` | Rahasia |
| petty_cash_transactions | transaction_type | `character varying(24)` | Ya | `—` | Rahasia |
| petty_cash_transactions | amount | `numeric(20,2)` | Ya | `—` | Rahasia |
| petty_cash_transactions | balance_after | `numeric(20,2)` | Ya | `—` | Rahasia |
| petty_cash_transactions | expense_request_id | `uuid` | Tidak | `—` | Rahasia |
| petty_cash_transactions | description | `character varying(240)` | Ya | `—` | Rahasia |
| petty_cash_transactions | occurred_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| petty_cash_transactions | created_by | `bigint` | Tidak | `—` | Pribadi |
| petty_cash_transactions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_handoffs | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_handoffs | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_handoffs | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_handoffs | pipeline_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_handoffs | handoff_number | `character varying(40)` | Ya | `—` | Rahasia |
| postproduction_handoffs | shooting_day_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_handoffs | title | `character varying(180)` | Ya | `—` | Rahasia |
| postproduction_handoffs | status | `character varying(24)` | Ya | `'draft'::character varying` | Rahasia |
| postproduction_handoffs | snapshot_json | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| postproduction_handoffs | notes | `text` | Tidak | `—` | Rahasia |
| postproduction_handoffs | return_reason | `text` | Tidak | `—` | Rahasia |
| postproduction_handoffs | submitted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_handoffs | accepted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_handoffs | accepted_by | `bigint` | Tidak | `—` | Rahasia |
| postproduction_handoffs | version | `integer` | Ya | `1` | Rahasia |
| postproduction_handoffs | created_by | `bigint` | Tidak | `—` | Pribadi |
| postproduction_handoffs | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_handoffs | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_pipelines | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_pipelines | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_pipelines | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_pipelines | next_item_number | `integer` | Ya | `1` | Rahasia |
| postproduction_pipelines | next_handoff_number | `integer` | Ya | `1` | Rahasia |
| postproduction_pipelines | next_deliverable_number | `integer` | Ya | `1` | Rahasia |
| postproduction_pipelines | version | `integer` | Ya | `1` | Rahasia |
| postproduction_pipelines | created_by | `bigint` | Tidak | `—` | Pribadi |
| postproduction_pipelines | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_pipelines | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_review_comments | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_comments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_comments | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_comments | review_round_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_comments | version_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_comments | author_id | `bigint` | Tidak | `—` | Rahasia |
| postproduction_review_comments | parent_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_review_comments | category | `character varying(24)` | Ya | `'general'::character varying` | Rahasia |
| postproduction_review_comments | priority | `character varying(16)` | Ya | `'medium'::character varying` | Rahasia |
| postproduction_review_comments | body | `text` | Ya | `—` | Rahasia |
| postproduction_review_comments | frame_position | `integer` | Tidak | `—` | Rahasia |
| postproduction_review_comments | frame_end | `integer` | Tidak | `—` | Rahasia |
| postproduction_review_comments | status | `character varying(20)` | Ya | `'open'::character varying` | Rahasia |
| postproduction_review_comments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_review_comments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_review_rounds | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_rounds | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_rounds | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_rounds | work_item_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_rounds | version_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_review_rounds | title | `character varying(180)` | Ya | `—` | Rahasia |
| postproduction_review_rounds | instructions | `text` | Tidak | `—` | Rahasia |
| postproduction_review_rounds | status | `character varying(24)` | Ya | `'open'::character varying` | Rahasia |
| postproduction_review_rounds | opened_by | `bigint` | Tidak | `—` | Rahasia |
| postproduction_review_rounds | opened_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_review_rounds | closed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_review_rounds | version | `integer` | Ya | `1` | Rahasia |
| postproduction_review_rounds | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_review_rounds | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_reviewers | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_reviewers | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_reviewers | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_reviewers | review_round_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_reviewers | user_id | `bigint` | Ya | `—` | Pribadi |
| postproduction_reviewers | is_required | `boolean` | Ya | `true` | Rahasia |
| postproduction_reviewers | decision | `character varying(24)` | Ya | `'pending'::character varying` | Rahasia |
| postproduction_reviewers | decision_reason | `text` | Tidak | `—` | Rahasia |
| postproduction_reviewers | decided_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_reviewers | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_reviewers | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_stages | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_stages | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_stages | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_stages | pipeline_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_stages | code | `character varying(30)` | Ya | `—` | Rahasia |
| postproduction_stages | name | `character varying(120)` | Ya | `—` | Rahasia |
| postproduction_stages | description | `text` | Tidak | `—` | Rahasia |
| postproduction_stages | department_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_stages | sort_order | `integer` | Ya | `100` | Rahasia |
| postproduction_stages | is_required | `boolean` | Ya | `false` | Rahasia |
| postproduction_stages | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_stages | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_stages | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_status_histories | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_status_histories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_status_histories | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_status_histories | entity_type | `character varying(32)` | Ya | `—` | Rahasia |
| postproduction_status_histories | entity_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_status_histories | from_status | `character varying(28)` | Tidak | `—` | Rahasia |
| postproduction_status_histories | to_status | `character varying(28)` | Ya | `—` | Rahasia |
| postproduction_status_histories | reason | `text` | Tidak | `—` | Rahasia |
| postproduction_status_histories | actor_id | `bigint` | Tidak | `—` | Pribadi |
| postproduction_status_histories | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_versions | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_versions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_versions | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_versions | work_item_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_versions | version_number | `integer` | Ya | `—` | Rahasia |
| postproduction_versions | label | `character varying(40)` | Ya | `—` | Rahasia |
| postproduction_versions | title | `character varying(200)` | Ya | `—` | Rahasia |
| postproduction_versions | notes | `text` | Tidak | `—` | Rahasia |
| postproduction_versions | fps_num | `integer` | Ya | `24` | Rahasia |
| postproduction_versions | fps_den | `integer` | Ya | `1` | Rahasia |
| postproduction_versions | duration_frames | `integer` | Tidak | `—` | Rahasia |
| postproduction_versions | media_reference_url | `text` | Tidak | `—` | Rahasia |
| postproduction_versions | status | `character varying(24)` | Ya | `'submitted'::character varying` | Rahasia |
| postproduction_versions | submitted_by | `bigint` | Tidak | `—` | Rahasia |
| postproduction_versions | submitted_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_versions | approved_by | `bigint` | Tidak | `—` | Rahasia |
| postproduction_versions | approved_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_versions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_work_items | id | `uuid` | Ya | `—` | Rahasia |
| postproduction_work_items | workspace_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_work_items | project_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_work_items | pipeline_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_work_items | stage_id | `uuid` | Ya | `—` | Rahasia |
| postproduction_work_items | item_code | `character varying(40)` | Ya | `—` | Rahasia |
| postproduction_work_items | item_type | `character varying(32)` | Ya | `'sequence_edit'::character varying` | Rahasia |
| postproduction_work_items | title | `character varying(200)` | Ya | `—` | Rahasia |
| postproduction_work_items | description | `text` | Tidak | `—` | Rahasia |
| postproduction_work_items | department_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_work_items | scene_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_work_items | shot_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_work_items | task_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_work_items | assignee_id | `bigint` | Tidak | `—` | Rahasia |
| postproduction_work_items | priority | `character varying(16)` | Ya | `'medium'::character varying` | Rahasia |
| postproduction_work_items | status | `character varying(28)` | Ya | `'planned'::character varying` | Rahasia |
| postproduction_work_items | is_picture_lock | `boolean` | Ya | `false` | Rahasia |
| postproduction_work_items | picture_locked_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_work_items | current_version_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_work_items | approved_version_id | `uuid` | Tidak | `—` | Rahasia |
| postproduction_work_items | next_version_number | `integer` | Ya | `1` | Rahasia |
| postproduction_work_items | due_date | `date` | Tidak | `—` | Rahasia |
| postproduction_work_items | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| postproduction_work_items | version | `integer` | Ya | `1` | Rahasia |
| postproduction_work_items | created_by | `bigint` | Tidak | `—` | Pribadi |
| postproduction_work_items | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| postproduction_work_items | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_calendar_events | id | `uuid` | Ya | `—` | Rahasia |
| production_calendar_events | workspace_id | `uuid` | Ya | `—` | Rahasia |
| production_calendar_events | project_id | `uuid` | Tidak | `—` | Rahasia |
| production_calendar_events | production_phase_id | `uuid` | Tidak | `—` | Rahasia |
| production_calendar_events | title | `text` | Ya | `—` | Rahasia |
| production_calendar_events | description | `text` | Tidak | `—` | Rahasia |
| production_calendar_events | category | `text` | Ya | `'meeting'::text` | Rahasia |
| production_calendar_events | starts_at | `timestamp with time zone` | Ya | `—` | Rahasia |
| production_calendar_events | ends_at | `timestamp with time zone` | Ya | `—` | Rahasia |
| production_calendar_events | is_all_day | `boolean` | Ya | `false` | Rahasia |
| production_calendar_events | timezone | `text` | Ya | `'Asia/Jakarta'::text` | Rahasia |
| production_calendar_events | location | `text` | Tidak | `—` | Rahasia |
| production_calendar_events | status | `text` | Ya | `'scheduled'::text` | Rahasia |
| production_calendar_events | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| production_calendar_events | archived_by | `bigint` | Tidak | `—` | Rahasia |
| production_calendar_events | created_by | `bigint` | Ya | `—` | Pribadi |
| production_calendar_events | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_calendar_events | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_issues | id | `uuid` | Ya | `—` | Rahasia |
| production_issues | workspace_id | `uuid` | Ya | `—` | Rahasia |
| production_issues | project_id | `uuid` | Ya | `—` | Rahasia |
| production_issues | shooting_day_id | `uuid` | Ya | `—` | Rahasia |
| production_issues | task_id | `uuid` | Tidak | `—` | Rahasia |
| production_issues | category | `text` | Ya | `'other'::text` | Rahasia |
| production_issues | severity | `text` | Ya | `'medium'::text` | Rahasia |
| production_issues | description | `text` | Ya | `—` | Rahasia |
| production_issues | status | `text` | Ya | `'open'::text` | Rahasia |
| production_issues | resolution_notes | `text` | Tidak | `—` | Rahasia |
| production_issues | resolved_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| production_issues | created_by | `bigint` | Ya | `—` | Pribadi |
| production_issues | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_issues | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_locations | id | `uuid` | Ya | `—` | Rahasia |
| production_locations | workspace_id | `uuid` | Ya | `—` | Rahasia |
| production_locations | project_id | `uuid` | Ya | `—` | Rahasia |
| production_locations | name | `text` | Ya | `—` | Rahasia |
| production_locations | description | `text` | Tidak | `—` | Rahasia |
| production_locations | address_text | `text` | Tidak | `—` | Rahasia |
| production_locations | int_ext | `text` | Ya | `'int'::text` | Rahasia |
| production_locations | status | `text` | Ya | `'proposed'::text` | Rahasia |
| production_locations | notes | `text` | Tidak | `—` | Rahasia |
| production_locations | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| production_locations | archived_by | `bigint` | Tidak | `—` | Rahasia |
| production_locations | created_by | `bigint` | Ya | `—` | Pribadi |
| production_locations | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_locations | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_phases | id | `uuid` | Ya | `—` | Rahasia |
| production_phases | workspace_id | `uuid` | Ya | `—` | Rahasia |
| production_phases | project_id | `uuid` | Ya | `—` | Rahasia |
| production_phases | code | `text` | Ya | `'development'::text` | Rahasia |
| production_phases | sort_order | `integer` | Ya | `0` | Rahasia |
| production_phases | start_date | `date` | Tidak | `—` | Rahasia |
| production_phases | end_date | `date` | Tidak | `—` | Rahasia |
| production_phases | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_phases | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| production_phases | name | `text` | Tidak | `—` | Rahasia |
| production_phases | phase_type | `text` | Ya | `'standard'::text` | Rahasia |
| production_phases | status | `text` | Ya | `'pending'::text` | Rahasia |
| production_phases | actual_start_date | `date` | Tidak | `—` | Rahasia |
| production_phases | actual_end_date | `date` | Tidak | `—` | Rahasia |
| production_phases | notes | `text` | Tidak | `—` | Rahasia |
| project_budgets | id | `uuid` | Ya | `—` | Rahasia |
| project_budgets | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_budgets | project_id | `uuid` | Ya | `—` | Rahasia |
| project_budgets | currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| project_budgets | active_version_id | `uuid` | Tidak | `—` | Rahasia |
| project_budgets | next_version_number | `integer` | Ya | `1` | Rahasia |
| project_budgets | next_expense_number | `integer` | Ya | `1` | Rahasia |
| project_budgets | next_commitment_number | `integer` | Ya | `1` | Rahasia |
| project_budgets | next_petty_cash_number | `integer` | Ya | `1` | Rahasia |
| project_budgets | version | `integer` | Ya | `1` | Rahasia |
| project_budgets | created_by | `bigint` | Tidak | `—` | Pribadi |
| project_budgets | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_budgets | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_members | id | `uuid` | Ya | `—` | Rahasia |
| project_members | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_members | project_id | `uuid` | Ya | `—` | Rahasia |
| project_members | workspace_member_id | `uuid` | Ya | `—` | Rahasia |
| project_members | joined_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_members | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_members | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_members | responsibility | `text` | Ya | `'member'::text` | Rahasia |
| project_milestones | id | `uuid` | Ya | `—` | Rahasia |
| project_milestones | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_milestones | project_id | `uuid` | Ya | `—` | Rahasia |
| project_milestones | production_phase_id | `uuid` | Tidak | `—` | Rahasia |
| project_milestones | title | `text` | Ya | `—` | Rahasia |
| project_milestones | description | `text` | Tidak | `—` | Rahasia |
| project_milestones | due_date | `date` | Ya | `—` | Rahasia |
| project_milestones | status | `text` | Ya | `'pending'::text` | Rahasia |
| project_milestones | completed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| project_milestones | sort_order | `integer` | Ya | `0` | Rahasia |
| project_milestones | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_milestones | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_milestones | assigned_project_member_id | `uuid` | Tidak | `—` | Rahasia |
| project_milestones | completed_by | `bigint` | Tidak | `—` | Rahasia |
| project_schedule_settings | id | `uuid` | Ya | `—` | Rahasia |
| project_schedule_settings | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_schedule_settings | project_id | `uuid` | Ya | `—` | Rahasia |
| project_schedule_settings | working_calendar_id | `uuid` | Tidak | `—` | Rahasia |
| project_schedule_settings | default_mode | `text` | Ya | `'manual'::text` | Rahasia |
| project_schedule_settings | schedule_version | `integer` | Ya | `1` | Rahasia |
| project_schedule_settings | enforce_project_bounds | `boolean` | Ya | `false` | Rahasia |
| project_schedule_settings | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_schedule_settings | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_settings | id | `uuid` | Ya | `—` | Rahasia |
| project_settings | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_settings | project_id | `uuid` | Ya | `—` | Rahasia |
| project_settings | frame_rate | `numeric(6,3)` | Ya | `24` | Rahasia |
| project_settings | aspect_ratio | `text` | Ya | `'16:9'::text` | Rahasia |
| project_settings | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_settings | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_status_histories | id | `uuid` | Ya | `—` | Rahasia |
| project_status_histories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_status_histories | project_id | `uuid` | Ya | `—` | Rahasia |
| project_status_histories | changed_by | `bigint` | Ya | `—` | Pribadi |
| project_status_histories | from_status | `text` | Ya | `'draft'::text` | Rahasia |
| project_status_histories | to_status | `text` | Ya | `'draft'::text` | Rahasia |
| project_status_histories | changed_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_status_histories | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_status_histories | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_status_histories | from_lifecycle_stage | `text` | Tidak | `—` | Rahasia |
| project_status_histories | to_lifecycle_stage | `text` | Tidak | `—` | Rahasia |
| project_status_histories | reason | `text` | Tidak | `—` | Rahasia |
| project_tag_assignments | id | `uuid` | Ya | `—` | Rahasia |
| project_tag_assignments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_tag_assignments | project_id | `uuid` | Ya | `—` | Rahasia |
| project_tag_assignments | project_tag_id | `uuid` | Ya | `—` | Rahasia |
| project_tag_assignments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_tag_assignments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_tags | id | `uuid` | Ya | `—` | Rahasia |
| project_tags | workspace_id | `uuid` | Ya | `—` | Rahasia |
| project_tags | name | `text` | Ya | `—` | Rahasia |
| project_tags | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_tags | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| project_tags | normalized_name | `text` | Tidak | `GENERATED lower(btrim(name))` | Rahasia |
| project_tags | color | `text` | Ya | `'slate'::text` | Rahasia |
| projects | id | `uuid` | Ya | `—` | Rahasia |
| projects | workspace_id | `uuid` | Ya | `—` | Rahasia |
| projects | created_by | `bigint` | Ya | `—` | Pribadi |
| projects | title | `text` | Ya | `—` | Rahasia |
| projects | slug | `text` | Ya | `—` | Rahasia |
| projects | project_code | `text` | Ya | `—` | Rahasia |
| projects | logline | `text` | Tidak | `—` | Rahasia |
| projects | synopsis | `text` | Tidak | `—` | Rahasia |
| projects | project_type | `text` | Ya | `'film'::text` | Rahasia |
| projects | genre | `text` | Tidak | `—` | Rahasia |
| projects | status | `text` | Ya | `'draft'::text` | Rahasia |
| projects | priority | `text` | Ya | `'normal'::text` | Rahasia |
| projects | start_date | `date` | Tidak | `—` | Rahasia |
| projects | target_completion_date | `date` | Tidak | `—` | Rahasia |
| projects | estimated_budget | `numeric(20,2)` | Tidak | `—` | Rahasia |
| projects | currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| projects | metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| projects | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| projects | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| projects | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| projects | deleted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| projects | lifecycle_stage | `text` | Ya | `'development'::text` | Rahasia |
| projects | visibility | `text` | Ya | `'workspace'::text` | Rahasia |
| projects | actual_start_date | `date` | Tidak | `—` | Rahasia |
| projects | actual_completion_date | `date` | Tidak | `—` | Rahasia |
| projects | archived_by | `bigint` | Tidak | `—` | Rahasia |
| projects | idempotency_key | `text` | Tidak | `—` | Rahasia |
| role_permissions | id | `uuid` | Ya | `—` | Rahasia |
| role_permissions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| role_permissions | role_id | `uuid` | Ya | `—` | Rahasia |
| role_permissions | permission_id | `uuid` | Ya | `—` | Rahasia |
| role_permissions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| role_permissions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| roles | id | `uuid` | Ya | `—` | Rahasia |
| roles | workspace_id | `uuid` | Tidak | `—` | Rahasia |
| roles | code | `text` | Ya | `—` | Rahasia |
| roles | name | `text` | Ya | `—` | Rahasia |
| roles | is_template | `boolean` | Ya | `false` | Rahasia |
| roles | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| roles | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| scene_breakdown_elements | id | `uuid` | Ya | `—` | Rahasia |
| scene_breakdown_elements | workspace_id | `uuid` | Ya | `—` | Rahasia |
| scene_breakdown_elements | project_id | `uuid` | Ya | `—` | Rahasia |
| scene_breakdown_elements | scene_id | `uuid` | Ya | `—` | Rahasia |
| scene_breakdown_elements | element_id | `uuid` | Ya | `—` | Rahasia |
| scene_breakdown_elements | quantity | `numeric(10,2)` | Tidak | `—` | Rahasia |
| scene_breakdown_elements | unit | `text` | Tidak | `—` | Rahasia |
| scene_breakdown_elements | is_required | `boolean` | Ya | `true` | Rahasia |
| scene_breakdown_elements | notes | `text` | Tidak | `—` | Rahasia |
| scene_breakdown_elements | created_by | `bigint` | Ya | `—` | Pribadi |
| scene_breakdown_elements | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| scene_breakdown_elements | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| scene_characters | id | `uuid` | Ya | `—` | Rahasia |
| scene_characters | workspace_id | `uuid` | Ya | `—` | Rahasia |
| scene_characters | project_id | `uuid` | Ya | `—` | Rahasia |
| scene_characters | scene_id | `uuid` | Ya | `—` | Rahasia |
| scene_characters | character_id | `uuid` | Ya | `—` | Rahasia |
| scene_characters | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| scene_task_links | id | `uuid` | Ya | `—` | Rahasia |
| scene_task_links | workspace_id | `uuid` | Ya | `—` | Rahasia |
| scene_task_links | project_id | `uuid` | Ya | `—` | Rahasia |
| scene_task_links | scene_id | `uuid` | Ya | `—` | Rahasia |
| scene_task_links | task_id | `uuid` | Ya | `—` | Rahasia |
| scene_task_links | created_by | `bigint` | Ya | `—` | Pribadi |
| scene_task_links | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| scenes | id | `uuid` | Ya | `—` | Rahasia |
| scenes | workspace_id | `uuid` | Ya | `—` | Rahasia |
| scenes | project_id | `uuid` | Ya | `—` | Rahasia |
| scenes | screenplay_id | `uuid` | Ya | `—` | Rahasia |
| scenes | last_revision_id | `uuid` | Tidak | `—` | Rahasia |
| scenes | production_location_id | `uuid` | Tidak | `—` | Rahasia |
| scenes | production_phase_id | `uuid` | Tidak | `—` | Rahasia |
| scenes | scene_number | `text` | Ya | `—` | Rahasia |
| scenes | heading | `text` | Ya | `—` | Rahasia |
| scenes | int_ext | `text` | Ya | `'int'::text` | Rahasia |
| scenes | story_location | `text` | Tidak | `—` | Rahasia |
| scenes | time_of_day | `text` | Ya | `'day'::text` | Rahasia |
| scenes | synopsis | `text` | Tidak | `—` | Rahasia |
| scenes | script_text | `text` | Ya | `''::text` | Rahasia |
| scenes | sort_order | `integer` | Ya | `1000` | Rahasia |
| scenes | estimated_duration_seconds | `integer` | Tidak | `—` | Rahasia |
| scenes | page_estimate | `numeric(5,2)` | Tidak | `—` | Rahasia |
| scenes | status | `text` | Ya | `'draft'::text` | Rahasia |
| scenes | version | `integer` | Ya | `1` | Rahasia |
| scenes | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| scenes | archived_by | `bigint` | Tidak | `—` | Rahasia |
| scenes | created_by | `bigint` | Ya | `—` | Pribadi |
| scenes | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| scenes | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| schedule_baseline_items | id | `uuid` | Ya | `—` | Rahasia |
| schedule_baseline_items | workspace_id | `uuid` | Ya | `—` | Rahasia |
| schedule_baseline_items | project_id | `uuid` | Ya | `—` | Rahasia |
| schedule_baseline_items | baseline_id | `uuid` | Ya | `—` | Rahasia |
| schedule_baseline_items | task_id | `uuid` | Ya | `—` | Rahasia |
| schedule_baseline_items | task_code | `text` | Ya | `—` | Rahasia |
| schedule_baseline_items | title | `text` | Ya | `—` | Rahasia |
| schedule_baseline_items | planned_start | `date` | Tidak | `—` | Rahasia |
| schedule_baseline_items | planned_finish | `date` | Tidak | `—` | Rahasia |
| schedule_baseline_items | duration_days | `integer` | Tidak | `—` | Rahasia |
| schedule_baseline_items | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| schedule_baseline_items | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| schedule_baselines | id | `uuid` | Ya | `—` | Rahasia |
| schedule_baselines | workspace_id | `uuid` | Ya | `—` | Rahasia |
| schedule_baselines | project_id | `uuid` | Ya | `—` | Rahasia |
| schedule_baselines | name | `text` | Ya | `—` | Rahasia |
| schedule_baselines | description | `text` | Tidak | `—` | Rahasia |
| schedule_baselines | schedule_version | `integer` | Ya | `—` | Rahasia |
| schedule_baselines | calculated_finish | `date` | Tidak | `—` | Rahasia |
| schedule_baselines | calendar_snapshot | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| schedule_baselines | created_by | `bigint` | Ya | `—` | Pribadi |
| schedule_baselines | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| schedule_baselines | archived_by | `bigint` | Tidak | `—` | Rahasia |
| schedule_baselines | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| schedule_baselines | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| screenplay_revisions | id | `uuid` | Ya | `—` | Rahasia |
| screenplay_revisions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| screenplay_revisions | project_id | `uuid` | Ya | `—` | Rahasia |
| screenplay_revisions | screenplay_id | `uuid` | Ya | `—` | Rahasia |
| screenplay_revisions | revision_number | `integer` | Ya | `—` | Rahasia |
| screenplay_revisions | label | `text` | Ya | `—` | Rahasia |
| screenplay_revisions | notes | `text` | Tidak | `—` | Rahasia |
| screenplay_revisions | source_format | `text` | Ya | `'fountain'::text` | Rahasia |
| screenplay_revisions | source_text | `text` | Ya | `—` | Rahasia |
| screenplay_revisions | content_hash | `text` | Ya | `—` | Rahasia |
| screenplay_revisions | status | `text` | Ya | `'draft'::text` | Rahasia |
| screenplay_revisions | published_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| screenplay_revisions | published_by | `bigint` | Tidak | `—` | Rahasia |
| screenplay_revisions | created_by | `bigint` | Ya | `—` | Pribadi |
| screenplay_revisions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| screenplay_revisions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| screenplays | id | `uuid` | Ya | `—` | Rahasia |
| screenplays | workspace_id | `uuid` | Ya | `—` | Rahasia |
| screenplays | project_id | `uuid` | Ya | `—` | Rahasia |
| screenplays | title | `text` | Ya | `—` | Rahasia |
| screenplays | subtitle | `text` | Tidak | `—` | Rahasia |
| screenplays | author_name | `text` | Tidak | `—` | Rahasia |
| screenplays | description | `text` | Tidak | `—` | Rahasia |
| screenplays | language | `text` | Ya | `'id-ID'::text` | Rahasia |
| screenplays | screenplay_type | `text` | Ya | `'short_film'::text` | Rahasia |
| screenplays | status | `text` | Ya | `'draft'::text` | Rahasia |
| screenplays | next_revision_number | `integer` | Ya | `1` | Rahasia |
| screenplays | version | `integer` | Ya | `1` | Rahasia |
| screenplays | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| screenplays | archived_by | `bigint` | Tidak | `—` | Rahasia |
| screenplays | created_by | `bigint` | Ya | `—` | Pribadi |
| screenplays | updated_by | `bigint` | Tidak | `—` | Rahasia |
| screenplays | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| screenplays | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| script_annotations | id | `uuid` | Ya | `—` | Rahasia |
| script_annotations | workspace_id | `uuid` | Ya | `—` | Rahasia |
| script_annotations | project_id | `uuid` | Ya | `—` | Rahasia |
| script_annotations | scene_id | `uuid` | Ya | `—` | Rahasia |
| script_annotations | revision_id | `uuid` | Tidak | `—` | Rahasia |
| script_annotations | element_id | `uuid` | Ya | `—` | Rahasia |
| script_annotations | selected_text | `text` | Ya | `—` | Rahasia |
| script_annotations | start_offset | `integer` | Ya | `—` | Rahasia |
| script_annotations | end_offset | `integer` | Ya | `—` | Rahasia |
| script_annotations | is_stale | `boolean` | Ya | `false` | Rahasia |
| script_annotations | created_by | `bigint` | Ya | `—` | Pribadi |
| script_annotations | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| script_annotations | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| sessions | id | `character varying(255)` | Ya | `—` | Terbatas |
| sessions | user_id | `bigint` | Tidak | `—` | Terbatas |
| sessions | ip_address | `character varying(45)` | Tidak | `—` | Terbatas |
| sessions | user_agent | `text` | Tidak | `—` | Terbatas |
| sessions | payload | `text` | Ya | `—` | Terbatas |
| sessions | last_activity | `integer` | Ya | `—` | Terbatas |
| shooting_call_assignments | id | `uuid` | Ya | `—` | Rahasia |
| shooting_call_assignments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shooting_call_assignments | project_id | `uuid` | Ya | `—` | Rahasia |
| shooting_call_assignments | shooting_day_id | `uuid` | Ya | `—` | Rahasia |
| shooting_call_assignments | call_type | `text` | Ya | `—` | Rahasia |
| shooting_call_assignments | crew_profile_id | `uuid` | Tidak | `—` | Rahasia |
| shooting_call_assignments | character_id | `uuid` | Tidak | `—` | Rahasia |
| shooting_call_assignments | display_name | `text` | Ya | `—` | Rahasia |
| shooting_call_assignments | role_label | `text` | Tidak | `—` | Rahasia |
| shooting_call_assignments | call_time_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_call_assignments | hmu_call_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_call_assignments | wardrobe_call_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_call_assignments | on_set_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_call_assignments | estimated_release_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_call_assignments | reporting_location | `text` | Tidak | `—` | Rahasia |
| shooting_call_assignments | instructions | `text` | Tidak | `—` | Rahasia |
| shooting_call_assignments | status | `text` | Ya | `'planned'::text` | Rahasia |
| shooting_call_assignments | created_by | `bigint` | Ya | `—` | Pribadi |
| shooting_call_assignments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_call_assignments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_days | id | `uuid` | Ya | `—` | Rahasia |
| shooting_days | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shooting_days | project_id | `uuid` | Ya | `—` | Rahasia |
| shooting_days | shooting_unit_id | `uuid` | Ya | `—` | Rahasia |
| shooting_days | production_location_id | `uuid` | Tidak | `—` | Rahasia |
| shooting_days | day_number | `integer` | Ya | `—` | Rahasia |
| shooting_days | shooting_date | `date` | Ya | `—` | Rahasia |
| shooting_days | timezone | `text` | Ya | `'Asia/Jakarta'::text` | Rahasia |
| shooting_days | general_call_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_days | estimated_wrap_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_days | actual_first_shot_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_days | actual_wrap_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_days | notes | `text` | Tidak | `—` | Rahasia |
| shooting_days | status | `text` | Ya | `'draft'::text` | Rahasia |
| shooting_days | version | `integer` | Ya | `1` | Rahasia |
| shooting_days | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_days | archived_by | `bigint` | Tidak | `—` | Rahasia |
| shooting_days | created_by | `bigint` | Ya | `—` | Pribadi |
| shooting_days | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_days | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_strip_shots | id | `uuid` | Ya | `—` | Rahasia |
| shooting_strip_shots | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shooting_strip_shots | project_id | `uuid` | Ya | `—` | Rahasia |
| shooting_strip_shots | strip_id | `uuid` | Ya | `—` | Rahasia |
| shooting_strip_shots | shot_id | `uuid` | Ya | `—` | Rahasia |
| shooting_strip_shots | sort_order | `integer` | Ya | `1000` | Rahasia |
| shooting_strip_shots | estimated_setup_seconds | `integer` | Tidak | `—` | Rahasia |
| shooting_strip_shots | estimated_shoot_seconds | `integer` | Tidak | `—` | Rahasia |
| shooting_strip_shots | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_strips | id | `uuid` | Ya | `—` | Rahasia |
| shooting_strips | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shooting_strips | project_id | `uuid` | Ya | `—` | Rahasia |
| shooting_strips | shooting_day_id | `uuid` | Ya | `—` | Rahasia |
| shooting_strips | scene_id | `uuid` | Tidak | `—` | Rahasia |
| shooting_strips | strip_type | `text` | Ya | `'scene'::text` | Rahasia |
| shooting_strips | label | `text` | Ya | `—` | Rahasia |
| shooting_strips | starts_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_strips | ends_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_strips | estimated_duration_seconds | `integer` | Tidak | `—` | Rahasia |
| shooting_strips | sort_order | `integer` | Ya | `1000` | Rahasia |
| shooting_strips | version | `integer` | Ya | `1` | Rahasia |
| shooting_strips | notes | `text` | Tidak | `—` | Rahasia |
| shooting_strips | created_by | `bigint` | Ya | `—` | Pribadi |
| shooting_strips | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_strips | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_units | id | `uuid` | Ya | `—` | Rahasia |
| shooting_units | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shooting_units | project_id | `uuid` | Ya | `—` | Rahasia |
| shooting_units | name | `text` | Ya | `—` | Rahasia |
| shooting_units | code | `text` | Ya | `—` | Rahasia |
| shooting_units | unit_type | `text` | Ya | `'main'::text` | Rahasia |
| shooting_units | description | `text` | Tidak | `—` | Rahasia |
| shooting_units | sort_order | `integer` | Ya | `100` | Rahasia |
| shooting_units | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shooting_units | archived_by | `bigint` | Tidak | `—` | Rahasia |
| shooting_units | created_by | `bigint` | Ya | `—` | Pribadi |
| shooting_units | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shooting_units | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shot_executions | id | `uuid` | Ya | `—` | Rahasia |
| shot_executions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shot_executions | project_id | `uuid` | Ya | `—` | Rahasia |
| shot_executions | shooting_day_id | `uuid` | Ya | `—` | Rahasia |
| shot_executions | shot_id | `uuid` | Ya | `—` | Rahasia |
| shot_executions | status | `text` | Ya | `'pending'::text` | Rahasia |
| shot_executions | actual_started_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shot_executions | actual_completed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shot_executions | next_take_number | `integer` | Ya | `1` | Rahasia |
| shot_executions | notes | `text` | Tidak | `—` | Rahasia |
| shot_executions | version | `integer` | Ya | `1` | Rahasia |
| shot_executions | created_by | `bigint` | Ya | `—` | Pribadi |
| shot_executions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shot_executions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shot_status_histories | id | `uuid` | Ya | `—` | Rahasia |
| shot_status_histories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shot_status_histories | project_id | `uuid` | Ya | `—` | Rahasia |
| shot_status_histories | shot_id | `uuid` | Ya | `—` | Rahasia |
| shot_status_histories | from_status | `text` | Tidak | `—` | Rahasia |
| shot_status_histories | to_status | `text` | Ya | `—` | Rahasia |
| shot_status_histories | reason | `text` | Tidak | `—` | Rahasia |
| shot_status_histories | actor_id | `bigint` | Ya | `—` | Pribadi |
| shot_status_histories | changed_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shot_task_links | id | `uuid` | Ya | `—` | Rahasia |
| shot_task_links | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shot_task_links | project_id | `uuid` | Ya | `—` | Rahasia |
| shot_task_links | shot_id | `uuid` | Ya | `—` | Rahasia |
| shot_task_links | task_id | `uuid` | Ya | `—` | Rahasia |
| shot_task_links | created_by | `bigint` | Ya | `—` | Pribadi |
| shot_task_links | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shots | id | `uuid` | Ya | `—` | Rahasia |
| shots | workspace_id | `uuid` | Ya | `—` | Rahasia |
| shots | project_id | `uuid` | Ya | `—` | Rahasia |
| shots | scene_id | `uuid` | Ya | `—` | Rahasia |
| shots | shot_code | `text` | Ya | `—` | Rahasia |
| shots | description | `text` | Ya | `—` | Rahasia |
| shots | shot_size | `text` | Tidak | `—` | Rahasia |
| shots | camera_angle | `text` | Tidak | `—` | Rahasia |
| shots | camera_movement | `text` | Tidak | `—` | Rahasia |
| shots | camera_support | `text` | Tidak | `—` | Rahasia |
| shots | focal_length_mm | `numeric(6,1)` | Tidak | `—` | Rahasia |
| shots | frame_rate_fps | `numeric(6,3)` | Tidak | `—` | Rahasia |
| shots | estimated_duration_seconds | `integer` | Tidak | `—` | Rahasia |
| shots | aspect_ratio | `text` | Tidak | `—` | Rahasia |
| shots | camera_identifier | `text` | Tidak | `—` | Rahasia |
| shots | lens_notes | `text` | Tidak | `—` | Rahasia |
| shots | lighting_notes | `text` | Tidak | `—` | Rahasia |
| shots | audio_notes | `text` | Tidak | `—` | Rahasia |
| shots | production_notes | `text` | Tidak | `—` | Rahasia |
| shots | priority | `text` | Ya | `'medium'::text` | Rahasia |
| shots | status | `text` | Ya | `'draft'::text` | Rahasia |
| shots | sort_order | `integer` | Ya | `1000` | Rahasia |
| shots | version | `integer` | Ya | `1` | Rahasia |
| shots | approved_by | `bigint` | Tidak | `—` | Rahasia |
| shots | approved_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shots | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| shots | archived_by | `bigint` | Tidak | `—` | Rahasia |
| shots | created_by | `bigint` | Ya | `—` | Pribadi |
| shots | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| shots | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| storage_reservations | id | `uuid` | Ya | `—` | Rahasia |
| storage_reservations | workspace_id | `uuid` | Ya | `—` | Rahasia |
| storage_reservations | project_id | `uuid` | Ya | `—` | Rahasia |
| storage_reservations | session_id | `uuid` | Ya | `—` | Rahasia |
| storage_reservations | reserved_bytes | `bigint` | Ya | `—` | Rahasia |
| storage_reservations | status | `character varying(24)` | Ya | `'reserved'::character varying` | Rahasia |
| storage_reservations | settled_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| storage_reservations | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| storage_reservations | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| takes | id | `uuid` | Ya | `—` | Rahasia |
| takes | workspace_id | `uuid` | Ya | `—` | Rahasia |
| takes | project_id | `uuid` | Ya | `—` | Rahasia |
| takes | shot_execution_id | `uuid` | Ya | `—` | Rahasia |
| takes | take_number | `integer` | Ya | `—` | Rahasia |
| takes | camera_identifier | `text` | Tidak | `—` | Rahasia |
| takes | slate_identifier | `text` | Tidak | `—` | Rahasia |
| takes | roll_reference | `text` | Tidak | `—` | Rahasia |
| takes | recorded_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| takes | duration_seconds | `integer` | Tidak | `—` | Rahasia |
| takes | result | `text` | Ya | `'pending'::text` | Rahasia |
| takes | is_preferred | `boolean` | Ya | `false` | Rahasia |
| takes | notes | `text` | Tidak | `—` | Rahasia |
| takes | version | `integer` | Ya | `1` | Rahasia |
| takes | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| takes | archived_by | `bigint` | Tidak | `—` | Rahasia |
| takes | recorded_by | `bigint` | Ya | `—` | Rahasia |
| takes | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| takes | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_assignees | id | `uuid` | Ya | `—` | Rahasia |
| task_assignees | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_assignees | project_id | `uuid` | Ya | `—` | Rahasia |
| task_assignees | task_id | `uuid` | Ya | `—` | Rahasia |
| task_assignees | project_member_id | `uuid` | Tidak | `—` | Rahasia |
| task_assignees | crew_assignment_id | `uuid` | Tidak | `—` | Rahasia |
| task_assignees | assigned_by | `bigint` | Ya | `—` | Rahasia |
| task_assignees | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_assignees | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_checklist_items | id | `uuid` | Ya | `—` | Rahasia |
| task_checklist_items | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_checklist_items | project_id | `uuid` | Ya | `—` | Rahasia |
| task_checklist_items | task_id | `uuid` | Ya | `—` | Rahasia |
| task_checklist_items | title | `text` | Ya | `—` | Rahasia |
| task_checklist_items | is_completed | `boolean` | Ya | `false` | Rahasia |
| task_checklist_items | sort_order | `integer` | Ya | `0` | Rahasia |
| task_checklist_items | completed_by | `bigint` | Tidak | `—` | Rahasia |
| task_checklist_items | completed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| task_checklist_items | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_checklist_items | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_comments | id | `uuid` | Ya | `—` | Rahasia |
| task_comments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_comments | project_id | `uuid` | Ya | `—` | Rahasia |
| task_comments | task_id | `uuid` | Ya | `—` | Rahasia |
| task_comments | author_id | `bigint` | Ya | `—` | Rahasia |
| task_comments | body | `text` | Ya | `—` | Rahasia |
| task_comments | edited_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| task_comments | moderated_by | `bigint` | Tidak | `—` | Rahasia |
| task_comments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_comments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_comments | deleted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| task_dependencies | id | `uuid` | Ya | `—` | Rahasia |
| task_dependencies | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_dependencies | project_id | `uuid` | Ya | `—` | Rahasia |
| task_dependencies | task_id | `uuid` | Ya | `—` | Rahasia |
| task_dependencies | depends_on_task_id | `uuid` | Ya | `—` | Rahasia |
| task_dependencies | created_by | `bigint` | Ya | `—` | Pribadi |
| task_dependencies | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_dependencies | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_label_assignments | id | `uuid` | Ya | `—` | Rahasia |
| task_label_assignments | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_label_assignments | project_id | `uuid` | Ya | `—` | Rahasia |
| task_label_assignments | task_id | `uuid` | Ya | `—` | Rahasia |
| task_label_assignments | task_label_id | `uuid` | Ya | `—` | Rahasia |
| task_label_assignments | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_label_assignments | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_labels | id | `uuid` | Ya | `—` | Rahasia |
| task_labels | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_labels | project_id | `uuid` | Ya | `—` | Rahasia |
| task_labels | name | `text` | Ya | `—` | Rahasia |
| task_labels | normalized_name | `text` | Tidak | `GENERATED lower(btrim(name))` | Rahasia |
| task_labels | color | `text` | Ya | `'slate'::text` | Rahasia |
| task_labels | description | `text` | Tidak | `—` | Rahasia |
| task_labels | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| task_labels | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_labels | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_status_histories | id | `uuid` | Ya | `—` | Rahasia |
| task_status_histories | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_status_histories | project_id | `uuid` | Ya | `—` | Rahasia |
| task_status_histories | task_id | `uuid` | Ya | `—` | Rahasia |
| task_status_histories | from_status_id | `uuid` | Tidak | `—` | Rahasia |
| task_status_histories | to_status_id | `uuid` | Ya | `—` | Rahasia |
| task_status_histories | changed_by | `bigint` | Ya | `—` | Pribadi |
| task_status_histories | reason | `text` | Tidak | `—` | Rahasia |
| task_status_histories | changed_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_status_histories | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_status_histories | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_statuses | id | `uuid` | Ya | `—` | Rahasia |
| task_statuses | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_statuses | project_id | `uuid` | Ya | `—` | Rahasia |
| task_statuses | workflow_id | `uuid` | Ya | `—` | Rahasia |
| task_statuses | name | `text` | Ya | `—` | Rahasia |
| task_statuses | code | `text` | Ya | `—` | Rahasia |
| task_statuses | description | `text` | Tidak | `—` | Rahasia |
| task_statuses | color | `text` | Ya | `'slate'::text` | Rahasia |
| task_statuses | category | `text` | Ya | `'not_started'::text` | Rahasia |
| task_statuses | sort_order | `integer` | Ya | `0` | Rahasia |
| task_statuses | is_default | `boolean` | Ya | `false` | Rahasia |
| task_statuses | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| task_statuses | archived_by | `bigint` | Tidak | `—` | Rahasia |
| task_statuses | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_statuses | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_workflows | id | `uuid` | Ya | `—` | Rahasia |
| task_workflows | workspace_id | `uuid` | Ya | `—` | Rahasia |
| task_workflows | project_id | `uuid` | Ya | `—` | Rahasia |
| task_workflows | name | `text` | Ya | `'Default Production Workflow'::text` | Rahasia |
| task_workflows | next_task_number | `integer` | Ya | `1` | Rahasia |
| task_workflows | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| task_workflows | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| tasks | id | `uuid` | Ya | `—` | Rahasia |
| tasks | workspace_id | `uuid` | Ya | `—` | Rahasia |
| tasks | project_id | `uuid` | Ya | `—` | Rahasia |
| tasks | workflow_id | `uuid` | Ya | `—` | Rahasia |
| tasks | status_id | `uuid` | Ya | `—` | Rahasia |
| tasks | task_number | `integer` | Ya | `—` | Rahasia |
| tasks | task_code | `text` | Ya | `—` | Rahasia |
| tasks | title | `text` | Ya | `—` | Rahasia |
| tasks | description | `text` | Tidak | `—` | Rahasia |
| tasks | priority | `text` | Ya | `'none'::text` | Rahasia |
| tasks | production_phase_id | `uuid` | Tidak | `—` | Rahasia |
| tasks | department_id | `uuid` | Tidak | `—` | Rahasia |
| tasks | milestone_id | `uuid` | Tidak | `—` | Rahasia |
| tasks | parent_task_id | `uuid` | Tidak | `—` | Rahasia |
| tasks | start_date | `date` | Tidak | `—` | Rahasia |
| tasks | due_date | `date` | Tidak | `—` | Rahasia |
| tasks | completed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| tasks | position | `integer` | Ya | `1000` | Rahasia |
| tasks | version | `integer` | Ya | `1` | Rahasia |
| tasks | idempotency_key | `text` | Tidak | `—` | Rahasia |
| tasks | metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| tasks | created_by | `bigint` | Ya | `—` | Pribadi |
| tasks | updated_by | `bigint` | Tidak | `—` | Rahasia |
| tasks | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| tasks | archived_by | `bigint` | Tidak | `—` | Rahasia |
| tasks | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| tasks | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| tasks | deleted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| tasks | scheduling_mode | `text` | Ya | `'manual'::text` | Rahasia |
| tasks | duration_days | `integer` | Tidak | `—` | Rahasia |
| tasks | is_milestone | `boolean` | Ya | `false` | Rahasia |
| user_profiles | id | `uuid` | Ya | `—` | Pribadi |
| user_profiles | user_id | `bigint` | Ya | `—` | Pribadi |
| user_profiles | display_name | `character varying(120)` | Ya | `—` | Pribadi |
| user_profiles | bio | `text` | Tidak | `—` | Pribadi |
| user_profiles | locale | `text` | Ya | `'id-ID'::text` | Pribadi |
| user_profiles | created_at | `timestamp with time zone` | Ya | `now()` | Pribadi |
| user_profiles | updated_at | `timestamp with time zone` | Ya | `now()` | Pribadi |
| user_profiles | timezone | `text` | Ya | `'Asia/Jakarta'::text` | Pribadi |
| users | id | `bigint` | Ya | `nextval('users_id_seq'::regclass)` | Pribadi |
| users | name | `character varying(255)` | Ya | `—` | Pribadi |
| users | email | `character varying(255)` | Ya | `—` | Pribadi |
| users | email_verified_at | `timestamp(0) without time zone` | Tidak | `—` | Pribadi |
| users | password | `character varying(255)` | Ya | `—` | Terbatas |
| users | remember_token | `character varying(100)` | Tidak | `—` | Terbatas |
| users | created_at | `timestamp(0) without time zone` | Tidak | `—` | Pribadi |
| users | updated_at | `timestamp(0) without time zone` | Tidak | `—` | Pribadi |
| users | status | `text` | Ya | `'active'::text` | Pribadi |
| users | session_version | `bigint` | Ya | `1` | Pribadi |
| working_calendar_exceptions | id | `uuid` | Ya | `—` | Rahasia |
| working_calendar_exceptions | workspace_id | `uuid` | Ya | `—` | Rahasia |
| working_calendar_exceptions | working_calendar_id | `uuid` | Ya | `—` | Rahasia |
| working_calendar_exceptions | exception_date | `date` | Ya | `—` | Rahasia |
| working_calendar_exceptions | exception_type | `text` | Ya | `—` | Rahasia |
| working_calendar_exceptions | name | `text` | Ya | `—` | Rahasia |
| working_calendar_exceptions | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| working_calendar_exceptions | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| working_calendars | id | `uuid` | Ya | `—` | Rahasia |
| working_calendars | workspace_id | `uuid` | Ya | `—` | Rahasia |
| working_calendars | name | `text` | Ya | `—` | Rahasia |
| working_calendars | timezone | `text` | Ya | `'Asia/Jakarta'::text` | Rahasia |
| working_calendars | working_days | `jsonb` | Ya | `'[1, 2, 3, 4, 5]'::jsonb` | Rahasia |
| working_calendars | is_default | `boolean` | Ya | `false` | Rahasia |
| working_calendars | archived_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| working_calendars | archived_by | `bigint` | Tidak | `—` | Rahasia |
| working_calendars | created_by | `bigint` | Ya | `—` | Pribadi |
| working_calendars | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| working_calendars | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_invitations | id | `uuid` | Ya | `—` | Pribadi |
| workspace_invitations | workspace_id | `uuid` | Ya | `—` | Pribadi |
| workspace_invitations | email | `text` | Ya | `—` | Pribadi |
| workspace_invitations | token_hash | `text` | Ya | `—` | Terbatas |
| workspace_invitations | invited_by | `bigint` | Ya | `—` | Pribadi |
| workspace_invitations | status | `text` | Ya | `'pending'::text` | Pribadi |
| workspace_invitations | expires_at | `timestamp with time zone` | Ya | `—` | Pribadi |
| workspace_invitations | accepted_at | `timestamp with time zone` | Tidak | `—` | Pribadi |
| workspace_invitations | created_at | `timestamp with time zone` | Ya | `now()` | Pribadi |
| workspace_invitations | updated_at | `timestamp with time zone` | Ya | `now()` | Pribadi |
| workspace_invitations | role_id | `uuid` | Tidak | `—` | Pribadi |
| workspace_member_roles | id | `uuid` | Ya | `—` | Rahasia |
| workspace_member_roles | workspace_id | `uuid` | Ya | `—` | Rahasia |
| workspace_member_roles | workspace_member_id | `uuid` | Ya | `—` | Rahasia |
| workspace_member_roles | role_id | `uuid` | Ya | `—` | Rahasia |
| workspace_member_roles | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_member_roles | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_members | id | `uuid` | Ya | `—` | Rahasia |
| workspace_members | workspace_id | `uuid` | Ya | `—` | Rahasia |
| workspace_members | user_id | `bigint` | Ya | `—` | Pribadi |
| workspace_members | status | `text` | Ya | `'active'::text` | Rahasia |
| workspace_members | joined_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_members | is_active | `boolean` | Tidak | `GENERATED (status = 'active'::text)` | Rahasia |
| workspace_members | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_members | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_settings | id | `uuid` | Ya | `—` | Rahasia |
| workspace_settings | workspace_id | `uuid` | Ya | `—` | Rahasia |
| workspace_settings | week_start | `smallint` | Ya | `1` | Rahasia |
| workspace_settings | allow_invitations | `boolean` | Ya | `true` | Rahasia |
| workspace_settings | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_settings | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_storage_quotas | id | `uuid` | Ya | `—` | Rahasia |
| workspace_storage_quotas | workspace_id | `uuid` | Ya | `—` | Rahasia |
| workspace_storage_quotas | quota_bytes | `bigint` | Tidak | `—` | Rahasia |
| workspace_storage_quotas | committed_bytes | `bigint` | Ya | `0` | Rahasia |
| workspace_storage_quotas | reserved_bytes | `bigint` | Ya | `0` | Rahasia |
| workspace_storage_quotas | is_unlimited | `boolean` | Ya | `false` | Rahasia |
| workspace_storage_quotas | version | `integer` | Ya | `1` | Rahasia |
| workspace_storage_quotas | updated_by | `bigint` | Tidak | `—` | Rahasia |
| workspace_storage_quotas | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspace_storage_quotas | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspaces | id | `uuid` | Ya | `—` | Rahasia |
| workspaces | owner_id | `bigint` | Ya | `—` | Pribadi |
| workspaces | name | `text` | Ya | `—` | Rahasia |
| workspaces | slug | `text` | Ya | `—` | Rahasia |
| workspaces | description | `text` | Tidak | `—` | Rahasia |
| workspaces | status | `text` | Ya | `'active'::text` | Rahasia |
| workspaces | locale | `text` | Ya | `'id-ID'::text` | Rahasia |
| workspaces | timezone | `text` | Ya | `'Asia/Jakarta'::text` | Rahasia |
| workspaces | default_currency | `character(3)` | Ya | `'IDR'::bpchar` | Rahasia |
| workspaces | metadata | `jsonb` | Ya | `'{}'::jsonb` | Rahasia |
| workspaces | owner_active | `boolean` | Tidak | `GENERATED true` | Rahasia |
| workspaces | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspaces | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| workspaces | deleted_at | `timestamp with time zone` | Tidak | `—` | Rahasia |

## cineku_engine

| Tabel | Kolom | Tipe | Wajib | Default atau ekspresi | Kelas |
|---|---|---|---|---|---|
| processed_events | event_id | `uuid` | Ya | `—` | Rahasia |
| processed_events | event_type | `text` | Ya | `—` | Rahasia |
| processed_events | schema_version | `integer` | Ya | `—` | Rahasia |
| processed_events | processed_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| processed_events | metadata | `jsonb` | Tidak | `—` | Rahasia |
| processing_jobs | id | `uuid` | Ya | `gen_random_uuid()` | Rahasia |
| processing_jobs | job_type | `text` | Ya | `—` | Rahasia |
| processing_jobs | workspace_id | `uuid` | Ya | `—` | Rahasia |
| processing_jobs | project_id | `uuid` | Tidak | `—` | Rahasia |
| processing_jobs | status | `text` | Ya | `'pending'::text` | Rahasia |
| processing_jobs | attempt_count | `integer` | Ya | `0` | Rahasia |
| processing_jobs | available_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| processing_jobs | started_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| processing_jobs | completed_at | `timestamp with time zone` | Tidak | `—` | Rahasia |
| processing_jobs | error_code | `text` | Tidak | `—` | Rahasia |
| processing_jobs | created_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| processing_jobs | updated_at | `timestamp with time zone` | Ya | `now()` | Rahasia |
| schema_versions | version | `integer` | Ya | `—` | Internal |
| schema_versions | applied_at | `timestamp with time zone` | Ya | `now()` | Internal |
