# ERD fisik

Diagram per kelompok tabel anak. Garis menunjukkan FK aktual. Setiap panel menampilkan kunci primer. Lihat [kamus](DATA_DICTIONARY.md) untuk seluruh atribut.

## cineku_studio

```mermaid
erDiagram
    account_events {
        uuid id PK
    }
    activity_logs {
        uuid id PK
    }
    asset_folders {
        uuid id PK
    }
    asset_lifecycle_histories {
        uuid id PK
    }
    asset_links {
        uuid id PK
    }
    asset_objects {
        uuid id PK
    }
    asset_versions {
        uuid id PK
    }
    assets {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    users |o--o{ account_events : "user_id"
    workspace_members |o--o{ activity_logs : "workspace_id, actor_id"
    workspaces ||--o{ activity_logs : "workspace_id"
    users |o--o{ asset_folders : "archived_by"
    users |o--o{ asset_folders : "created_by"
    workspaces ||--o{ asset_folders : "workspace_id"
    projects ||--o{ asset_folders : "workspace_id, project_id"
    asset_folders |o--o{ asset_folders : "workspace_id, project_id, parent_id"
    users |o--o{ asset_lifecycle_histories : "actor_id"
    workspaces ||--o{ asset_lifecycle_histories : "workspace_id"
    assets ||--o{ asset_lifecycle_histories : "workspace_id, project_id, asset_id"
    users |o--o{ asset_links : "created_by"
    workspaces ||--o{ asset_links : "workspace_id"
    assets ||--o{ asset_links : "workspace_id, project_id, asset_id"
    asset_versions ||--o{ asset_links : "workspace_id, project_id, asset_version_id"
    projects ||--o{ asset_links : "workspace_id, project_id"
    workspaces ||--o{ asset_objects : "workspace_id"
    projects ||--o{ asset_objects : "workspace_id, project_id"
```

```mermaid
erDiagram
    asset_folders {
        uuid id PK
    }
    asset_objects {
        uuid id PK
    }
    asset_purge_requests {
        uuid id PK
    }
    asset_tag_assignments {
        uuid asset_id PK
    }
    asset_tags {
        uuid id PK
    }
    asset_upload_parts {
        uuid id PK
    }
    asset_upload_sessions {
        uuid id PK
    }
    asset_versions {
        uuid id PK
    }
    assets {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users ||--o{ asset_purge_requests : "requested_by"
    workspaces ||--o{ asset_purge_requests : "workspace_id"
    assets ||--o{ asset_purge_requests : "workspace_id, project_id, asset_id"
    asset_objects ||--o{ asset_purge_requests : "workspace_id, project_id, object_id"
    workspaces ||--o{ asset_tag_assignments : "workspace_id"
    assets ||--o{ asset_tag_assignments : "workspace_id, project_id, asset_id"
    asset_tags ||--o{ asset_tag_assignments : "workspace_id, project_id, tag_id"
    workspaces ||--o{ asset_tags : "workspace_id"
    projects ||--o{ asset_tags : "workspace_id, project_id"
    workspaces ||--o{ asset_upload_parts : "workspace_id"
    asset_upload_sessions ||--o{ asset_upload_parts : "workspace_id, project_id, session_id"
    users ||--o{ asset_upload_sessions : "actor_id"
    workspaces ||--o{ asset_upload_sessions : "workspace_id"
    assets |o--o{ asset_upload_sessions : "workspace_id, project_id, asset_id"
    asset_versions |o--o{ asset_upload_sessions : "workspace_id, project_id, asset_version_id"
    projects ||--o{ asset_upload_sessions : "workspace_id, project_id"
    asset_folders |o--o{ asset_upload_sessions : "workspace_id, project_id, folder_id"
    asset_objects ||--o{ asset_upload_sessions : "workspace_id, project_id, object_id"
    users |o--o{ asset_versions : "uploaded_by"
    workspaces ||--o{ asset_versions : "workspace_id"
    assets ||--o{ asset_versions : "workspace_id, project_id, asset_id"
    projects ||--o{ asset_versions : "workspace_id, project_id"
    asset_objects ||--o{ asset_versions : "workspace_id, project_id, object_id"
```

```mermaid
erDiagram
    asset_folders {
        uuid id PK
    }
    asset_versions {
        uuid id PK
    }
    assets {
        uuid id PK
    }
    audit_logs {
        uuid id PK
    }
    breakdown_categories {
        uuid id PK
    }
    breakdown_elements {
        uuid id PK
    }
    budget_categories {
        uuid id PK
    }
    budget_line_items {
        uuid id PK
    }
    budget_versions {
        uuid id PK
    }
    departments {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    users |o--o{ assets : "archived_by"
    users |o--o{ assets : "created_by"
    asset_versions |o--o{ assets : "workspace_id, project_id, current_version_id"
    users |o--o{ assets : "trashed_by"
    workspaces ||--o{ assets : "workspace_id"
    projects ||--o{ assets : "workspace_id, project_id"
    asset_folders |o--o{ assets : "workspace_id, project_id, folder_id"
    workspace_members |o--o{ audit_logs : "workspace_id, actor_id"
    workspaces ||--o{ audit_logs : "workspace_id"
    departments |o--o{ breakdown_categories : "department_id"
    workspaces ||--o{ breakdown_categories : "workspace_id"
    projects ||--o{ breakdown_categories : "workspace_id, project_id"
    users ||--o{ breakdown_elements : "created_by"
    departments |o--o{ breakdown_elements : "department_id"
    workspaces ||--o{ breakdown_elements : "workspace_id"
    breakdown_categories ||--o{ breakdown_elements : "workspace_id, project_id, category_id"
    users |o--o{ budget_categories : "created_by"
    projects ||--o{ budget_categories : "workspace_id, project_id"
    budget_categories ||--o{ budget_line_items : "workspace_id, project_id, budget_category_id"
    budget_versions ||--o{ budget_line_items : "workspace_id, project_id, budget_version_id"
```

```mermaid
erDiagram
    budget_versions {
        uuid id PK
    }
    cache {
        character_varying key PK
    }
    cache_locks {
        character_varying key PK
    }
    call_sheet_revisions {
        uuid id PK
    }
    call_sheets {
        uuid id PK
    }
    characters {
        uuid id PK
    }
    crew_profiles {
        uuid id PK
    }
    project_budgets {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    shooting_days {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users |o--o{ budget_versions : "approved_by"
    project_budgets ||--o{ budget_versions : "workspace_id, project_id, project_budget_id"
    users |o--o{ budget_versions : "created_by"
    users |o--o{ budget_versions : "rejected_by"
    users |o--o{ budget_versions : "submitted_by"
    users ||--o{ call_sheet_revisions : "created_by"
    users |o--o{ call_sheet_revisions : "published_by"
    workspaces ||--o{ call_sheet_revisions : "workspace_id"
    call_sheets ||--o{ call_sheet_revisions : "workspace_id, project_id, call_sheet_id"
    users ||--o{ call_sheets : "created_by"
    workspaces ||--o{ call_sheets : "workspace_id"
    shooting_days ||--o| call_sheets : "workspace_id, project_id, shooting_day_id"
    users |o--o{ characters : "archived_by"
    users ||--o{ characters : "created_by"
    crew_profiles |o--o{ characters : "workspace_id, crew_profile_id"
    workspaces ||--o{ characters : "workspace_id"
    projects ||--o{ characters : "workspace_id, project_id"
```

```mermaid
erDiagram
    budget_categories {
        uuid id PK
    }
    continuity_notes {
        uuid id PK
    }
    cost_commitments {
        uuid id PK
    }
    crew_assignments {
        uuid id PK
    }
    crew_availability {
        uuid id PK
    }
    crew_contracts {
        uuid id PK
    }
    crew_positions {
        uuid id PK
    }
    crew_profiles {
        uuid id PK
    }
    departments {
        uuid id PK
    }
    project_budgets {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    scenes {
        uuid id PK
    }
    shooting_days {
        uuid id PK
    }
    shot_executions {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users ||--o{ continuity_notes : "created_by"
    workspaces ||--o{ continuity_notes : "workspace_id"
    scenes |o--o{ continuity_notes : "workspace_id, project_id, scene_id"
    shooting_days ||--o{ continuity_notes : "workspace_id, project_id, shooting_day_id"
    shot_executions |o--o{ continuity_notes : "workspace_id, project_id, shot_execution_id"
    project_budgets ||--o{ cost_commitments : "workspace_id, project_id, project_budget_id"
    budget_categories ||--o{ cost_commitments : "workspace_id, project_id, budget_category_id"
    users |o--o{ cost_commitments : "created_by"
    users |o--o{ crew_assignments : "cancelled_by"
    users ||--o{ crew_assignments : "created_by"
    crew_profiles ||--o{ crew_assignments : "workspace_id, crew_profile_id"
    crew_positions ||--o{ crew_assignments : "workspace_id, department_id, crew_position_id"
    departments ||--o{ crew_assignments : "workspace_id, department_id"
    workspaces ||--o{ crew_assignments : "workspace_id"
    projects ||--o{ crew_assignments : "workspace_id, project_id"
    users ||--o{ crew_availability : "created_by"
    crew_profiles ||--o{ crew_availability : "workspace_id, crew_profile_id"
    workspaces ||--o{ crew_availability : "workspace_id"
    projects |o--o{ crew_availability : "workspace_id, project_id"
    users ||--o{ crew_contracts : "created_by"
    workspaces ||--o{ crew_contracts : "workspace_id"
    crew_assignments ||--o{ crew_contracts : "workspace_id, project_id, crew_assignment_id"
    projects ||--o{ crew_contracts : "workspace_id, project_id"
    users |o--o{ crew_positions : "archived_by"
    departments ||--o{ crew_positions : "workspace_id, department_id"
    workspaces ||--o{ crew_positions : "workspace_id"
```

```mermaid
erDiagram
    crew_positions {
        uuid id PK
    }
    crew_profiles {
        uuid id PK
    }
    crew_rates {
        uuid id PK
    }
    daily_production_reports {
        uuid id PK
    }
    deliverable_deliveries {
        uuid id PK
    }
    deliverable_quality_checks {
        uuid id PK
    }
    deliverables {
        uuid id PK
    }
    departments {
        uuid id PK
    }
    postproduction_pipelines {
        uuid id PK
    }
    postproduction_versions {
        uuid id PK
    }
    shooting_days {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    users |o--o{ crew_profiles : "archived_by"
    users ||--o{ crew_profiles : "created_by"
    workspaces ||--o{ crew_profiles : "workspace_id"
    departments |o--o{ crew_profiles : "workspace_id, primary_department_id"
    crew_positions |o--o{ crew_profiles : "workspace_id, primary_position_id"
    workspace_members |o--o{ crew_profiles : "workspace_id, workspace_member_id"
    users ||--o{ crew_rates : "created_by"
    crew_positions |o--o{ crew_rates : "workspace_id, crew_position_id"
    crew_profiles ||--o{ crew_rates : "workspace_id, crew_profile_id"
    workspaces ||--o{ crew_rates : "workspace_id"
    users ||--o{ daily_production_reports : "created_by"
    users |o--o{ daily_production_reports : "finalized_by"
    workspaces ||--o{ daily_production_reports : "workspace_id"
    shooting_days ||--o{ daily_production_reports : "workspace_id, project_id, shooting_day_id"
    deliverables ||--o{ deliverable_deliveries : "workspace_id, project_id, deliverable_id"
    users |o--o{ deliverable_deliveries : "accepted_by"
    users |o--o{ deliverable_deliveries : "delivered_by"
    users |o--o{ deliverable_quality_checks : "checked_by"
    users |o--o{ deliverables : "created_by"
    postproduction_pipelines ||--o{ deliverables : "workspace_id, project_id, pipeline_id"
    postproduction_versions |o--o{ deliverables : "workspace_id, project_id, source_version_id"
    deliverables ||--o{ deliverable_quality_checks : "workspace_id, project_id, deliverable_id"
```

```mermaid
erDiagram
    budget_categories {
        uuid id PK
    }
    cost_commitments {
        uuid id PK
    }
    departments {
        uuid id PK
    }
    expense_line_items {
        uuid id PK
    }
    expense_requests {
        uuid id PK
    }
    expense_reversals {
        uuid id PK
    }
    failed_jobs {
        bigint id PK
    }
    financial_approval_histories {
        uuid id PK
    }
    project_budgets {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users |o--o{ departments : "archived_by"
    workspaces ||--o{ departments : "workspace_id"
    expense_requests ||--o{ expense_line_items : "workspace_id, project_id, expense_request_id"
    users |o--o{ expense_requests : "approved_by"
    project_budgets ||--o{ expense_requests : "workspace_id, project_id, project_budget_id"
    budget_categories ||--o{ expense_requests : "workspace_id, project_id, budget_category_id"
    cost_commitments |o--o{ expense_requests : "workspace_id, project_id, commitment_id"
    users |o--o{ expense_requests : "created_by"
    users |o--o{ expense_requests : "recognized_by"
    users |o--o{ expense_requests : "rejected_by"
    users |o--o{ expense_requests : "requester_id"
    users |o--o{ expense_reversals : "created_by"
    expense_requests ||--o{ expense_reversals : "workspace_id, project_id, expense_request_id"
    users |o--o{ financial_approval_histories : "actor_id"
    projects ||--o{ financial_approval_histories : "workspace_id, project_id"
```

```mermaid
erDiagram
    job_batches {
        character_varying id PK
    }
    jobs {
        bigint id PK
    }
    migrations {
        integer id PK
    }
    outbox_events {
        uuid id PK
    }
    password_reset_tokens {
        character_varying email PK
    }
    permissions {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    workspaces ||--o{ outbox_events : "workspace_id"
    projects |o--o{ outbox_events : "workspace_id, project_id"
```

```mermaid
erDiagram
    expense_requests {
        uuid id PK
    }
    personal_access_tokens {
        bigint id PK
    }
    petty_cash_funds {
        uuid id PK
    }
    petty_cash_transactions {
        uuid id PK
    }
    postproduction_handoffs {
        uuid id PK
    }
    postproduction_pipelines {
        uuid id PK
    }
    postproduction_review_comments {
        uuid id PK
    }
    postproduction_review_rounds {
        uuid id PK
    }
    postproduction_versions {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    users {
        bigint id PK
    }
    users |o--o{ petty_cash_funds : "created_by"
    users |o--o{ petty_cash_funds : "custodian_id"
    projects ||--o{ petty_cash_funds : "workspace_id, project_id"
    users |o--o{ petty_cash_transactions : "created_by"
    expense_requests |o--o{ petty_cash_transactions : "workspace_id, project_id, expense_request_id"
    petty_cash_funds ||--o{ petty_cash_transactions : "workspace_id, project_id, petty_cash_fund_id"
    users |o--o{ postproduction_handoffs : "accepted_by"
    users |o--o{ postproduction_handoffs : "created_by"
    users |o--o{ postproduction_pipelines : "created_by"
    users |o--o{ postproduction_review_comments : "author_id"
    postproduction_review_rounds ||--o{ postproduction_review_comments : "workspace_id, project_id, review_round_id"
    postproduction_versions ||--o{ postproduction_review_comments : "workspace_id, project_id, version_id"
    postproduction_pipelines ||--o{ postproduction_handoffs : "workspace_id, project_id, pipeline_id"
    projects ||--o| postproduction_pipelines : "workspace_id, project_id"
```

```mermaid
erDiagram
    postproduction_pipelines {
        uuid id PK
    }
    postproduction_review_rounds {
        uuid id PK
    }
    postproduction_reviewers {
        uuid id PK
    }
    postproduction_stages {
        uuid id PK
    }
    postproduction_status_histories {
        uuid id PK
    }
    postproduction_versions {
        uuid id PK
    }
    postproduction_work_items {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    users {
        bigint id PK
    }
    users |o--o{ postproduction_review_rounds : "opened_by"
    users ||--o{ postproduction_reviewers : "user_id"
    users |o--o{ postproduction_status_histories : "actor_id"
    users |o--o{ postproduction_versions : "approved_by"
    users |o--o{ postproduction_versions : "submitted_by"
    users |o--o{ postproduction_work_items : "assignee_id"
    users |o--o{ postproduction_work_items : "created_by"
    projects ||--o{ postproduction_status_histories : "workspace_id, project_id"
    postproduction_pipelines ||--o{ postproduction_work_items : "workspace_id, project_id, pipeline_id"
    postproduction_stages ||--o{ postproduction_work_items : "workspace_id, project_id, stage_id"
    postproduction_review_rounds ||--o{ postproduction_reviewers : "workspace_id, project_id, review_round_id"
    postproduction_work_items ||--o{ postproduction_review_rounds : "workspace_id, project_id, work_item_id"
    postproduction_versions ||--o{ postproduction_review_rounds : "workspace_id, project_id, version_id"
    postproduction_pipelines ||--o{ postproduction_stages : "workspace_id, project_id, pipeline_id"
    postproduction_work_items ||--o{ postproduction_versions : "workspace_id, project_id, work_item_id"
```

```mermaid
erDiagram
    production_calendar_events {
        uuid id PK
    }
    production_issues {
        uuid id PK
    }
    production_locations {
        uuid id PK
    }
    production_phases {
        uuid id PK
    }
    project_budgets {
        uuid id PK
    }
    project_members {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    shooting_days {
        uuid id PK
    }
    tasks {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    users |o--o{ production_calendar_events : "archived_by"
    users ||--o{ production_calendar_events : "created_by"
    workspaces ||--o{ production_calendar_events : "workspace_id"
    projects |o--o{ production_calendar_events : "workspace_id, project_id"
    production_phases |o--o{ production_calendar_events : "workspace_id, project_id, production_phase_id"
    users ||--o{ production_issues : "created_by"
    workspaces ||--o{ production_issues : "workspace_id"
    shooting_days ||--o{ production_issues : "workspace_id, project_id, shooting_day_id"
    tasks |o--o{ production_issues : "workspace_id, project_id, task_id"
    users |o--o{ production_locations : "archived_by"
    users ||--o{ production_locations : "created_by"
    workspaces ||--o{ production_locations : "workspace_id"
    projects ||--o{ production_locations : "workspace_id, project_id"
    workspaces ||--o{ production_phases : "workspace_id"
    projects ||--o{ production_phases : "workspace_id, project_id"
    users |o--o{ project_budgets : "created_by"
    projects ||--o| project_budgets : "workspace_id, project_id"
    workspaces ||--o{ project_members : "workspace_id"
    projects ||--o{ project_members : "workspace_id, project_id"
    workspace_members ||--o{ project_members : "workspace_id, workspace_member_id"
```

```mermaid
erDiagram
    production_phases {
        uuid id PK
    }
    project_members {
        uuid id PK
    }
    project_milestones {
        uuid id PK
    }
    project_schedule_settings {
        uuid id PK
    }
    project_settings {
        uuid id PK
    }
    project_status_histories {
        uuid id PK
    }
    project_tag_assignments {
        uuid id PK
    }
    project_tags {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    working_calendars {
        uuid id PK
    }
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    project_members |o--o{ project_milestones : "workspace_id, assigned_project_member_id"
    workspace_members |o--o{ project_milestones : "workspace_id, completed_by"
    workspaces ||--o{ project_milestones : "workspace_id"
    projects ||--o{ project_milestones : "workspace_id, project_id"
    production_phases |o--o{ project_milestones : "workspace_id, project_id, production_phase_id"
    workspaces ||--o{ project_schedule_settings : "workspace_id"
    projects ||--o| project_schedule_settings : "workspace_id, project_id"
    working_calendars |o--o{ project_schedule_settings : "workspace_id, working_calendar_id"
    workspaces ||--o{ project_settings : "workspace_id"
    projects ||--o| project_settings : "workspace_id, project_id"
    workspace_members ||--o{ project_status_histories : "workspace_id, changed_by"
    workspaces ||--o{ project_status_histories : "workspace_id"
    projects ||--o{ project_status_histories : "workspace_id, project_id"
    workspaces ||--o{ project_tag_assignments : "workspace_id"
    projects ||--o{ project_tag_assignments : "workspace_id, project_id"
    project_tags ||--o{ project_tag_assignments : "workspace_id, project_tag_id"
    workspaces ||--o{ project_tags : "workspace_id"
```

```mermaid
erDiagram
    breakdown_elements {
        uuid id PK
    }
    characters {
        uuid id PK
    }
    permissions {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    role_permissions {
        uuid id PK
    }
    roles {
        uuid id PK
    }
    scene_breakdown_elements {
        uuid id PK
    }
    scene_characters {
        uuid id PK
    }
    scene_task_links {
        uuid id PK
    }
    scenes {
        uuid id PK
    }
    tasks {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    workspace_members |o--o{ projects : "workspace_id, archived_by"
    workspace_members ||--o{ projects : "workspace_id, created_by"
    workspaces ||--o{ projects : "workspace_id"
    permissions ||--o{ role_permissions : "permission_id"
    workspaces ||--o{ role_permissions : "workspace_id"
    roles ||--o{ role_permissions : "workspace_id, role_id"
    workspaces |o--o{ roles : "workspace_id"
    users ||--o{ scene_breakdown_elements : "created_by"
    workspaces ||--o{ scene_breakdown_elements : "workspace_id"
    breakdown_elements ||--o{ scene_breakdown_elements : "workspace_id, project_id, element_id"
    scenes ||--o{ scene_breakdown_elements : "workspace_id, project_id, scene_id"
    workspaces ||--o{ scene_characters : "workspace_id"
    characters ||--o{ scene_characters : "workspace_id, project_id, character_id"
    scenes ||--o{ scene_characters : "workspace_id, project_id, scene_id"
    users ||--o{ scene_task_links : "created_by"
    workspaces ||--o{ scene_task_links : "workspace_id"
    scenes ||--o{ scene_task_links : "workspace_id, project_id, scene_id"
    tasks ||--o{ scene_task_links : "workspace_id, project_id, task_id"
```

```mermaid
erDiagram
    breakdown_elements {
        uuid id PK
    }
    production_locations {
        uuid id PK
    }
    production_phases {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    scenes {
        uuid id PK
    }
    schedule_baseline_items {
        uuid id PK
    }
    schedule_baselines {
        uuid id PK
    }
    screenplay_revisions {
        uuid id PK
    }
    screenplays {
        uuid id PK
    }
    script_annotations {
        uuid id PK
    }
    tasks {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users |o--o{ scenes : "archived_by"
    users ||--o{ scenes : "created_by"
    workspaces ||--o{ scenes : "workspace_id"
    screenplay_revisions |o--o{ scenes : "workspace_id, project_id, last_revision_id"
    production_locations |o--o{ scenes : "workspace_id, project_id, production_location_id"
    production_phases |o--o{ scenes : "workspace_id, project_id, production_phase_id"
    screenplays ||--o{ scenes : "workspace_id, project_id, screenplay_id"
    workspaces ||--o{ schedule_baseline_items : "workspace_id"
    schedule_baselines ||--o{ schedule_baseline_items : "workspace_id, project_id, baseline_id"
    tasks ||--o{ schedule_baseline_items : "workspace_id, project_id, task_id"
    users |o--o{ schedule_baselines : "archived_by"
    users ||--o{ schedule_baselines : "created_by"
    workspaces ||--o{ schedule_baselines : "workspace_id"
    projects ||--o{ schedule_baselines : "workspace_id, project_id"
    users ||--o{ screenplay_revisions : "created_by"
    users |o--o{ screenplay_revisions : "published_by"
    workspaces ||--o{ screenplay_revisions : "workspace_id"
    screenplays ||--o{ screenplay_revisions : "workspace_id, project_id, screenplay_id"
    users |o--o{ screenplays : "archived_by"
    users ||--o{ screenplays : "created_by"
    users |o--o{ screenplays : "updated_by"
    workspaces ||--o{ screenplays : "workspace_id"
    projects ||--o{ screenplays : "workspace_id, project_id"
    users ||--o{ script_annotations : "created_by"
    workspaces ||--o{ script_annotations : "workspace_id"
    breakdown_elements ||--o{ script_annotations : "workspace_id, project_id, element_id"
    screenplay_revisions |o--o{ script_annotations : "workspace_id, project_id, revision_id"
    scenes ||--o{ script_annotations : "workspace_id, project_id, scene_id"
```

```mermaid
erDiagram
    characters {
        uuid id PK
    }
    crew_profiles {
        uuid id PK
    }
    production_locations {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    scenes {
        uuid id PK
    }
    sessions {
        character_varying id PK
    }
    shooting_call_assignments {
        uuid id PK
    }
    shooting_days {
        uuid id PK
    }
    shooting_strip_shots {
        uuid id PK
    }
    shooting_strips {
        uuid id PK
    }
    shooting_units {
        uuid id PK
    }
    shots {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users ||--o{ shooting_call_assignments : "created_by"
    crew_profiles |o--o{ shooting_call_assignments : "workspace_id, crew_profile_id"
    workspaces ||--o{ shooting_call_assignments : "workspace_id"
    characters |o--o{ shooting_call_assignments : "workspace_id, project_id, character_id"
    shooting_days ||--o{ shooting_call_assignments : "workspace_id, project_id, shooting_day_id"
    users |o--o{ shooting_days : "archived_by"
    users ||--o{ shooting_days : "created_by"
    workspaces ||--o{ shooting_days : "workspace_id"
    projects ||--o{ shooting_days : "workspace_id, project_id"
    production_locations |o--o{ shooting_days : "workspace_id, project_id, production_location_id"
    shooting_units ||--o{ shooting_days : "workspace_id, project_id, shooting_unit_id"
    workspaces ||--o{ shooting_strip_shots : "workspace_id"
    shots ||--o{ shooting_strip_shots : "workspace_id, project_id, shot_id"
    shooting_strips ||--o{ shooting_strip_shots : "workspace_id, project_id, strip_id"
    users ||--o{ shooting_strips : "created_by"
    workspaces ||--o{ shooting_strips : "workspace_id"
    scenes |o--o{ shooting_strips : "workspace_id, project_id, scene_id"
    shooting_days ||--o{ shooting_strips : "workspace_id, project_id, shooting_day_id"
    users |o--o{ shooting_units : "archived_by"
    users ||--o{ shooting_units : "created_by"
    workspaces ||--o{ shooting_units : "workspace_id"
    projects ||--o{ shooting_units : "workspace_id, project_id"
```

```mermaid
erDiagram
    asset_upload_sessions {
        uuid id PK
    }
    scenes {
        uuid id PK
    }
    shooting_days {
        uuid id PK
    }
    shot_executions {
        uuid id PK
    }
    shot_status_histories {
        uuid id PK
    }
    shot_task_links {
        uuid id PK
    }
    shots {
        uuid id PK
    }
    storage_reservations {
        uuid id PK
    }
    takes {
        uuid id PK
    }
    tasks {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users ||--o{ shot_executions : "created_by"
    workspaces ||--o{ shot_executions : "workspace_id"
    shooting_days ||--o{ shot_executions : "workspace_id, project_id, shooting_day_id"
    shots ||--o{ shot_executions : "workspace_id, project_id, shot_id"
    users ||--o{ shot_status_histories : "actor_id"
    workspaces ||--o{ shot_status_histories : "workspace_id"
    shots ||--o{ shot_status_histories : "workspace_id, project_id, shot_id"
    users ||--o{ shot_task_links : "created_by"
    workspaces ||--o{ shot_task_links : "workspace_id"
    shots ||--o{ shot_task_links : "workspace_id, project_id, shot_id"
    tasks ||--o{ shot_task_links : "workspace_id, project_id, task_id"
    users |o--o{ shots : "approved_by"
    users |o--o{ shots : "archived_by"
    users ||--o{ shots : "created_by"
    workspaces ||--o{ shots : "workspace_id"
    scenes ||--o{ shots : "workspace_id, project_id, scene_id"
    workspaces ||--o{ storage_reservations : "workspace_id"
    asset_upload_sessions ||--o| storage_reservations : "workspace_id, project_id, session_id"
    users |o--o{ takes : "archived_by"
    users ||--o{ takes : "recorded_by"
    workspaces ||--o{ takes : "workspace_id"
    shot_executions ||--o{ takes : "workspace_id, project_id, shot_execution_id"
```

```mermaid
erDiagram
    crew_assignments {
        uuid id PK
    }
    project_members {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    task_assignees {
        uuid id PK
    }
    task_checklist_items {
        uuid id PK
    }
    task_comments {
        uuid id PK
    }
    task_dependencies {
        uuid id PK
    }
    task_label_assignments {
        uuid id PK
    }
    task_labels {
        uuid id PK
    }
    tasks {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users ||--o{ task_assignees : "assigned_by"
    workspaces ||--o{ task_assignees : "workspace_id"
    crew_assignments |o--o{ task_assignees : "workspace_id, project_id, crew_assignment_id"
    projects ||--o{ task_assignees : "workspace_id, project_id"
    tasks ||--o{ task_assignees : "workspace_id, project_id, task_id"
    project_members |o--o{ task_assignees : "workspace_id, project_member_id"
    users |o--o{ task_checklist_items : "completed_by"
    workspaces ||--o{ task_checklist_items : "workspace_id"
    tasks ||--o{ task_checklist_items : "workspace_id, project_id, task_id"
    users ||--o{ task_comments : "author_id"
    users |o--o{ task_comments : "moderated_by"
    workspaces ||--o{ task_comments : "workspace_id"
    tasks ||--o{ task_comments : "workspace_id, project_id, task_id"
    users ||--o{ task_dependencies : "created_by"
    workspaces ||--o{ task_dependencies : "workspace_id"
    tasks ||--o{ task_dependencies : "workspace_id, project_id, depends_on_task_id"
    tasks ||--o{ task_dependencies : "workspace_id, project_id, task_id"
    workspaces ||--o{ task_label_assignments : "workspace_id"
    tasks ||--o{ task_label_assignments : "workspace_id, project_id, task_id"
    task_labels ||--o{ task_label_assignments : "workspace_id, project_id, task_label_id"
    workspaces ||--o{ task_labels : "workspace_id"
    projects ||--o{ task_labels : "workspace_id, project_id"
```

```mermaid
erDiagram
    departments {
        uuid id PK
    }
    production_phases {
        uuid id PK
    }
    project_milestones {
        uuid id PK
    }
    projects {
        uuid id PK
    }
    task_status_histories {
        uuid id PK
    }
    task_statuses {
        uuid id PK
    }
    task_workflows {
        uuid id PK
    }
    tasks {
        uuid id PK
    }
    user_profiles {
        uuid id PK
    }
    users {
        bigint id PK
    }
    workspaces {
        uuid id PK
    }
    users ||--o{ task_status_histories : "changed_by"
    workspaces ||--o{ task_status_histories : "workspace_id"
    task_statuses |o--o{ task_status_histories : "workspace_id, project_id, from_status_id"
    tasks ||--o{ task_status_histories : "workspace_id, project_id, task_id"
    task_statuses ||--o{ task_status_histories : "workspace_id, project_id, to_status_id"
    users |o--o{ task_statuses : "archived_by"
    workspaces ||--o{ task_statuses : "workspace_id"
    task_workflows ||--o{ task_statuses : "workspace_id, project_id, workflow_id"
    workspaces ||--o{ task_workflows : "workspace_id"
    projects ||--o| task_workflows : "workspace_id, project_id"
    users |o--o{ tasks : "archived_by"
    users ||--o{ tasks : "created_by"
    tasks |o--o{ tasks : "workspace_id, project_id, parent_task_id"
    users |o--o{ tasks : "updated_by"
    departments |o--o{ tasks : "workspace_id, department_id"
    workspaces ||--o{ tasks : "workspace_id"
    projects ||--o{ tasks : "workspace_id, project_id"
    project_milestones |o--o{ tasks : "workspace_id, project_id, milestone_id"
    production_phases |o--o{ tasks : "workspace_id, project_id, production_phase_id"
    task_statuses ||--o{ tasks : "workspace_id, project_id, status_id"
    task_workflows ||--o{ tasks : "workspace_id, project_id, workflow_id"
    users ||--o| user_profiles : "user_id"
```

```mermaid
erDiagram
    roles {
        uuid id PK
    }
    users {
        bigint id PK
    }
    working_calendar_exceptions {
        uuid id PK
    }
    working_calendars {
        uuid id PK
    }
    workspace_invitations {
        uuid id PK
    }
    workspace_member_roles {
        uuid id PK
    }
    workspace_members {
        uuid id PK
    }
    workspace_settings {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    workspaces ||--o{ working_calendar_exceptions : "workspace_id"
    working_calendars ||--o{ working_calendar_exceptions : "workspace_id, working_calendar_id"
    users |o--o{ working_calendars : "archived_by"
    users ||--o{ working_calendars : "created_by"
    workspaces ||--o{ working_calendars : "workspace_id"
    workspaces ||--o{ workspace_invitations : "workspace_id"
    workspace_members ||--o{ workspace_invitations : "workspace_id, invited_by"
    roles |o--o{ workspace_invitations : "workspace_id, role_id"
    workspaces ||--o{ workspace_member_roles : "workspace_id"
    roles ||--o{ workspace_member_roles : "workspace_id, role_id"
    workspace_members ||--o{ workspace_member_roles : "workspace_id, workspace_member_id"
    users ||--o{ workspace_members : "user_id"
    workspaces ||--o{ workspace_members : "workspace_id"
    workspaces ||--o| workspace_settings : "workspace_id"
```

```mermaid
erDiagram
    users {
        bigint id PK
    }
    workspace_members {
        uuid id PK
    }
    workspace_storage_quotas {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    workspace_members |o--o| workspaces : "id, owner_id, owner_active"
    users |o--o{ workspace_storage_quotas : "updated_by"
    workspaces ||--o| workspace_storage_quotas : "workspace_id"
    users ||--o{ workspaces : "owner_id"
```


## cineku_engine

```mermaid
erDiagram
    processed_events {
        uuid event_id PK
    }
    processing_jobs {
        uuid id PK
    }
    schema_versions {
        integer version PK
    }
```
