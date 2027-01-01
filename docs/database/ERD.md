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
    audit_logs {
        uuid id PK
    }
    cache {
        character_varying key PK
    }
    cache_locks {
        character_varying key PK
    }
    crew_assignments {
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
    workspace_members |o--o{ audit_logs : "workspace_id, actor_id"
    workspaces ||--o{ audit_logs : "workspace_id"
    users |o--o{ crew_assignments : "cancelled_by"
    users ||--o{ crew_assignments : "created_by"
    crew_profiles ||--o{ crew_assignments : "workspace_id, crew_profile_id"
    crew_positions ||--o{ crew_assignments : "workspace_id, department_id, crew_position_id"
    departments ||--o{ crew_assignments : "workspace_id, department_id"
    workspaces ||--o{ crew_assignments : "workspace_id"
    projects ||--o{ crew_assignments : "workspace_id, project_id"
```

```mermaid
erDiagram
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
    crew_rates {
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
    users |o--o{ departments : "archived_by"
    workspaces ||--o{ departments : "workspace_id"
```

```mermaid
erDiagram
    failed_jobs {
        bigint id PK
    }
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
    permissions {
        uuid id PK
    }
    personal_access_tokens {
        bigint id PK
    }
    production_calendar_events {
        uuid id PK
    }
    production_phases {
        uuid id PK
    }
    project_members {
        uuid id PK
    }
    project_milestones {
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
    users |o--o{ production_calendar_events : "archived_by"
    users ||--o{ production_calendar_events : "created_by"
    workspaces ||--o{ production_calendar_events : "workspace_id"
    projects |o--o{ production_calendar_events : "workspace_id, project_id"
    production_phases |o--o{ production_calendar_events : "workspace_id, project_id, production_phase_id"
    workspaces ||--o{ production_phases : "workspace_id"
    projects ||--o{ production_phases : "workspace_id, project_id"
    workspaces ||--o{ project_members : "workspace_id"
    projects ||--o{ project_members : "workspace_id, project_id"
    workspace_members ||--o{ project_members : "workspace_id, workspace_member_id"
    project_members |o--o{ project_milestones : "workspace_id, assigned_project_member_id"
    workspace_members |o--o{ project_milestones : "workspace_id, completed_by"
    workspaces ||--o{ project_milestones : "workspace_id"
    projects ||--o{ project_milestones : "workspace_id, project_id"
    production_phases |o--o{ project_milestones : "workspace_id, project_id, production_phase_id"
```

```mermaid
erDiagram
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
    workspace_members |o--o{ projects : "workspace_id, archived_by"
    workspace_members ||--o{ projects : "workspace_id, created_by"
    workspaces ||--o{ projects : "workspace_id"
```

```mermaid
erDiagram
    crew_assignments {
        uuid id PK
    }
    permissions {
        uuid id PK
    }
    project_members {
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
    schedule_baseline_items {
        uuid id PK
    }
    schedule_baselines {
        uuid id PK
    }
    sessions {
        character_varying id PK
    }
    task_assignees {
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
    permissions ||--o{ role_permissions : "permission_id"
    workspaces ||--o{ role_permissions : "workspace_id"
    roles ||--o{ role_permissions : "workspace_id, role_id"
    workspaces |o--o{ roles : "workspace_id"
    workspaces ||--o{ schedule_baseline_items : "workspace_id"
    schedule_baselines ||--o{ schedule_baseline_items : "workspace_id, project_id, baseline_id"
    tasks ||--o{ schedule_baseline_items : "workspace_id, project_id, task_id"
    users |o--o{ schedule_baselines : "archived_by"
    users ||--o{ schedule_baselines : "created_by"
    workspaces ||--o{ schedule_baselines : "workspace_id"
    projects ||--o{ schedule_baselines : "workspace_id, project_id"
    users ||--o{ task_assignees : "assigned_by"
    workspaces ||--o{ task_assignees : "workspace_id"
    crew_assignments |o--o{ task_assignees : "workspace_id, project_id, crew_assignment_id"
    projects ||--o{ task_assignees : "workspace_id, project_id"
    tasks ||--o{ task_assignees : "workspace_id, project_id, task_id"
    project_members |o--o{ task_assignees : "workspace_id, project_member_id"
```

```mermaid
erDiagram
    projects {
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
    task_status_histories {
        uuid id PK
    }
    task_statuses {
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
    users ||--o{ task_status_histories : "changed_by"
    workspaces ||--o{ task_status_histories : "workspace_id"
    task_statuses |o--o{ task_status_histories : "workspace_id, project_id, from_status_id"
    tasks ||--o{ task_status_histories : "workspace_id, project_id, task_id"
    task_statuses ||--o{ task_status_histories : "workspace_id, project_id, to_status_id"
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
    working_calendar_exceptions {
        uuid id PK
    }
    working_calendars {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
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
    workspaces ||--o{ working_calendar_exceptions : "workspace_id"
    working_calendars ||--o{ working_calendar_exceptions : "workspace_id, working_calendar_id"
```

```mermaid
erDiagram
    roles {
        uuid id PK
    }
    users {
        bigint id PK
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
    workspace_members |o--o| workspaces : "id, owner_id, owner_active"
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
