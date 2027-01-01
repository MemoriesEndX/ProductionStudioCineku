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
    crew_positions {
        uuid id PK
    }
    departments {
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
    departments ||--o{ crew_positions : "workspace_id, department_id"
    workspaces ||--o{ crew_positions : "workspace_id"
```

```mermaid
erDiagram
    departments {
        uuid id PK
    }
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
    projects {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
    workspaces ||--o{ departments : "workspace_id"
    workspaces ||--o{ outbox_events : "workspace_id"
    projects |o--o{ outbox_events : "workspace_id, project_id"
```

```mermaid
erDiagram
    password_reset_tokens {
        character_varying email PK
    }
    permissions {
        uuid id PK
    }
    personal_access_tokens {
        bigint id PK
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
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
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
    permissions {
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
    role_permissions {
        uuid id PK
    }
    roles {
        uuid id PK
    }
    workspace_members {
        uuid id PK
    }
    workspaces {
        uuid id PK
    }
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
    permissions ||--o{ role_permissions : "permission_id"
    workspaces ||--o{ role_permissions : "workspace_id"
    roles ||--o{ role_permissions : "workspace_id, role_id"
```

```mermaid
erDiagram
    roles {
        uuid id PK
    }
    sessions {
        character_varying id PK
    }
    user_profiles {
        uuid id PK
    }
    users {
        bigint id PK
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
    workspaces {
        uuid id PK
    }
    workspaces |o--o{ roles : "workspace_id"
    users ||--o| user_profiles : "user_id"
    workspaces ||--o{ workspace_invitations : "workspace_id"
    workspace_members ||--o{ workspace_invitations : "workspace_id, invited_by"
    roles |o--o{ workspace_invitations : "workspace_id, role_id"
    workspaces ||--o{ workspace_member_roles : "workspace_id"
    roles ||--o{ workspace_member_roles : "workspace_id, role_id"
    workspace_members ||--o{ workspace_member_roles : "workspace_id, workspace_member_id"
```

```mermaid
erDiagram
    users {
        bigint id PK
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
