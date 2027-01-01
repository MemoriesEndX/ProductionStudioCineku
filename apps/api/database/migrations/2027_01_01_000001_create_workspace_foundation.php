<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE TABLE user_profiles (
    id uuid PRIMARY KEY,
    user_id bigint NOT NULL UNIQUE REFERENCES users(id),
    display_name varchar(120) NOT NULL,
    bio text,
    locale text NOT NULL DEFAULT 'id-ID',
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE workspaces (
    id uuid PRIMARY KEY,
    owner_id bigint NOT NULL REFERENCES users(id),
    name text NOT NULL CHECK(btrim(name)<>''),
    slug text NOT NULL UNIQUE CHECK(slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
    description text,
    status text NOT NULL DEFAULT 'active' CHECK(status IN ('active','suspended','archived')),
    locale text NOT NULL DEFAULT 'id-ID',
    timezone text NOT NULL DEFAULT 'Asia/Jakarta',
    default_currency char(3) NOT NULL DEFAULT 'IDR' CHECK(default_currency ~ '^[A-Z]{3}$'),
    metadata jsonb NOT NULL DEFAULT '{}' CHECK(jsonb_typeof(metadata)='object'),
    owner_active boolean GENERATED ALWAYS AS (true) STORED,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now(),
    deleted_at timestamptz
);

CREATE INDEX ON workspaces (owner_id);

CREATE TABLE workspace_settings (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    UNIQUE(workspace_id),
    week_start smallint NOT NULL DEFAULT 1 CHECK(week_start BETWEEN 1 AND 7),
    allow_invitations boolean NOT NULL DEFAULT true,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE workspace_members (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    user_id bigint NOT NULL REFERENCES users(id),
    status text NOT NULL DEFAULT 'active' CHECK(status IN ('active','suspended','left')),
    joined_at timestamptz NOT NULL DEFAULT now(),
    is_active boolean GENERATED ALWAYS AS (status='active') STORED,
    UNIQUE(workspace_id,user_id),
    UNIQUE(workspace_id,user_id,is_active),
    UNIQUE(workspace_id,id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON workspace_members (user_id,status);

CREATE TABLE workspace_invitations (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    email text NOT NULL CHECK(position('@' in email)>1),
    token_hash text UNIQUE NOT NULL CHECK(token_hash ~ '^[0-9a-f]{64}$'),
    invited_by bigint NOT NULL,
    FOREIGN KEY(workspace_id,invited_by) REFERENCES workspace_members(workspace_id,user_id),
    status text NOT NULL DEFAULT 'pending' CHECK(status IN ('pending','accepted','revoked','expired')),
    expires_at timestamptz NOT NULL,
    accepted_at timestamptz,
    CHECK(expires_at>created_at),
    CHECK((status='accepted')=(accepted_at IS NOT NULL) AND (accepted_at IS NULL OR accepted_at BETWEEN created_at AND expires_at)),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON workspace_invitations (workspace_id,invited_by);

CREATE INDEX ON workspace_invitations (workspace_id,status,expires_at);

CREATE TABLE roles (
    id uuid PRIMARY KEY,
    workspace_id uuid REFERENCES workspaces(id),
    code text NOT NULL,
    name text NOT NULL,
    is_template boolean NOT NULL DEFAULT false,
    CHECK(is_template = (workspace_id IS NULL)),
    UNIQUE(workspace_id,code),
    UNIQUE(workspace_id,id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE UNIQUE INDEX system_role_code ON roles(code) WHERE is_template;

CREATE TABLE permissions (
    id uuid PRIMARY KEY,
    code text NOT NULL UNIQUE,
    name text NOT NULL,
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE TABLE role_permissions (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    role_id uuid NOT NULL,
    permission_id uuid NOT NULL REFERENCES permissions(id),
    FOREIGN KEY(workspace_id,role_id) REFERENCES roles(workspace_id,id),
    UNIQUE(role_id,permission_id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON role_permissions (permission_id);

CREATE INDEX ON role_permissions (workspace_id,role_id);

CREATE TABLE workspace_member_roles (
    id uuid PRIMARY KEY,
    workspace_id uuid NOT NULL REFERENCES workspaces(id),
    workspace_member_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,workspace_member_id) REFERENCES workspace_members(workspace_id,id),
    role_id uuid NOT NULL,
    FOREIGN KEY(workspace_id,role_id) REFERENCES roles(workspace_id,id),
    UNIQUE(workspace_member_id,role_id),
    created_at timestamptz NOT NULL DEFAULT now(),
    updated_at timestamptz NOT NULL DEFAULT now()
);

CREATE INDEX ON workspace_member_roles (workspace_id,role_id);

CREATE INDEX ON workspace_member_roles (workspace_id,workspace_member_id);
CREATE UNIQUE INDEX pending_invitation ON workspace_invitations(workspace_id,lower(email)) WHERE status='pending';

CREATE FUNCTION add_owner_membership() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    INSERT INTO workspace_members(id,workspace_id,user_id) VALUES(gen_random_uuid(),NEW.id,NEW.owner_id);
    RETURN NEW;
END $$;
CREATE TRIGGER workspace_owner AFTER INSERT ON workspaces FOR EACH ROW EXECUTE FUNCTION add_owner_membership();
ALTER TABLE workspaces ADD CONSTRAINT active_owner FOREIGN KEY(id,owner_id,owner_active)
    REFERENCES workspace_members(workspace_id,user_id,is_active) DEFERRABLE INITIALLY DEFERRED;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP TRIGGER workspace_owner ON workspaces;
DROP FUNCTION add_owner_membership();
DROP TABLE workspace_member_roles, role_permissions, permissions, roles, workspace_invitations, workspace_members, workspace_settings, workspaces, user_profiles;
SQL);
    }
};
