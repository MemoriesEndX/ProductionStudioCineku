<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE UNIQUE INDEX users_normalized_email ON users(lower(btrim(email)));
ALTER TABLE users ADD COLUMN status text NOT NULL DEFAULT 'active' CHECK(status IN ('active','disabled','suspended')),
 ADD COLUMN session_version bigint NOT NULL DEFAULT 1;
ALTER TABLE user_profiles ADD COLUMN timezone text NOT NULL DEFAULT 'Asia/Jakarta';
ALTER TABLE workspace_invitations ADD COLUMN role_id uuid,
 ADD FOREIGN KEY(workspace_id,role_id) REFERENCES roles(workspace_id,id);
CREATE INDEX ON workspace_invitations(workspace_id,role_id);
CREATE TABLE account_events (
 id uuid PRIMARY KEY,
 user_id bigint REFERENCES users(id),
 action text NOT NULL CHECK(action IN ('registered','login','login_failed','logout','password_reset','password_changed','verified','profile_updated')),
 request_id uuid NOT NULL, correlation_id uuid NOT NULL,
 occurred_at timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX ON account_events(user_id,occurred_at);
ALTER TABLE audit_logs ADD COLUMN event_name text CHECK(event_name IN ('workspace.created','workspace.updated','ownership.transferred','invitation.created','invitation.resent','invitation.revoked','invitation.accepted','membership.updated','membership.removed','roles.assigned'));
SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE audit_logs DROP COLUMN event_name; DROP TABLE account_events; ALTER TABLE workspace_invitations DROP COLUMN role_id; ALTER TABLE user_profiles DROP COLUMN timezone; ALTER TABLE users DROP COLUMN session_version, DROP COLUMN status; DROP INDEX users_normalized_email;');
    }
};
