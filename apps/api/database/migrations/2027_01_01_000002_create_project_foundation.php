<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE projects (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    created_by bigint NOT NULL,
    FOREIGN KEY(workspace_id,created_by) REFERENCES workspace_members(workspace_id,user_id),
    title text NOT NULL CHECK(btrim(title)<>''),
    slug text NOT NULL CHECK(slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    project_code text NOT NULL CHECK(btrim(project_code)<>''),
    logline text,
    synopsis text,
    project_type text NOT NULL DEFAULT 'film',
    genre text,
    status text NOT NULL DEFAULT 'draft' CHECK(status IN ('draft','active','on_hold','completed','cancelled','archived')),
    priority text NOT NULL DEFAULT 'normal' CHECK(priority IN ('normal','low','high','urgent')),
    start_date date,
    target_completion_date date,
    estimated_budget numeric(20,2) CHECK(estimated_budget>=0 AND estimated_budget<>'NaN'::numeric),
    currency char(3) NOT NULL DEFAULT 'IDR' CHECK(currency ~ '^[A-Z]{3}$'),
    metadata jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(metadata)='object'),
    archived_at timestamptz,
    CHECK(target_completion_date>=start_date),
    UNIQUE(workspace_id,slug),
    UNIQUE(workspace_id,project_code),
    UNIQUE(workspace_id,id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    deleted_at timestamptz
);

CREATE INDEX ON projects (workspace_id,created_by);

CREATE INDEX ON projects (workspace_id,status);

CREATE TABLE project_settings (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,project_id) REFERENCES projects(workspace_id,id),
    UNIQUE(project_id),
    frame_rate numeric(6,3) NOT NULL DEFAULT 24 CHECK(frame_rate BETWEEN 1 AND 240),
    aspect_ratio text NOT NULL DEFAULT '16:9',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE project_members (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,project_id) REFERENCES projects(workspace_id,id),
    workspace_member_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,workspace_member_id) REFERENCES workspace_members(workspace_id,id),
    joined_at timestamptz NOT NULL DEFAULT now(),
    UNIQUE(project_id,workspace_member_id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON project_members (workspace_id,workspace_member_id);

CREATE TABLE production_phases (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,project_id) REFERENCES projects(workspace_id,id),
    code text NOT NULL DEFAULT 'development' CHECK(code IN ('development','pre_production','production','post_production','distribution','completed')),
    sort_order integer NOT NULL DEFAULT 0 CHECK(sort_order>=0),
    start_date date,
    end_date date,
    CHECK(end_date>=start_date),
    UNIQUE(project_id,code),
    UNIQUE(workspace_id,project_id,id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE project_milestones (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,project_id) REFERENCES projects(workspace_id,id),
    production_phase_id uuid,
    FOREIGN KEY(workspace_id,project_id,production_phase_id) REFERENCES production_phases(workspace_id,project_id,id),
    title text NOT NULL,
    description text,
    due_date date NOT NULL,
    status text NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','in_progress','completed','cancelled')),
    completed_at timestamptz,
    CHECK((status='completed')=(completed_at IS NOT NULL)),
    sort_order integer NOT NULL DEFAULT 0 CHECK(sort_order>=0),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON project_milestones (workspace_id,project_id,production_phase_id);

CREATE INDEX ON project_milestones (project_id,status,due_date);

CREATE TABLE project_status_histories (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,project_id) REFERENCES projects(workspace_id,id),
    changed_by bigint NOT NULL,
    FOREIGN KEY(workspace_id,changed_by) REFERENCES workspace_members(workspace_id,user_id),
    from_status text NOT NULL DEFAULT 'draft' CHECK(from_status IN ('draft','active','on_hold','completed','cancelled','archived')),
    to_status text NOT NULL DEFAULT 'draft' CHECK(to_status IN ('draft','active','on_hold','completed','cancelled','archived')),
    CHECK(from_status<>to_status),
    changed_at timestamptz NOT NULL DEFAULT now(),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON project_status_histories (project_id,changed_at);

CREATE INDEX ON project_status_histories (workspace_id,changed_by);

CREATE TABLE departments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    name text NOT NULL,
    UNIQUE(workspace_id,name),
    UNIQUE(workspace_id,id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE project_tags (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    name text NOT NULL,
    UNIQUE(workspace_id,name),
    UNIQUE(workspace_id,id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE crew_positions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    department_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,department_id) REFERENCES departments(workspace_id,id),
    name text NOT NULL,
    UNIQUE(department_id,name),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON crew_positions (workspace_id,department_id);

CREATE TABLE project_tag_assignments (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    project_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,project_id) REFERENCES projects(workspace_id,id),
    project_tag_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,project_tag_id) REFERENCES project_tags(workspace_id,id),
    UNIQUE(project_id,project_tag_id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON project_tag_assignments (workspace_id,project_tag_id);

SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TABLE project_tag_assignments, crew_positions, project_tags, departments, project_status_histories, project_milestones, production_phases, project_members, project_settings, projects;
SQL);
    }
};
