<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
ALTER TABLE asset_upload_sessions
    ADD COLUMN staging_object_key varchar(512) NULL;

CREATE UNIQUE INDEX aus_staging_key_unique
    ON asset_upload_sessions (staging_object_key)
    WHERE staging_object_key IS NOT NULL;
SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
DROP INDEX IF EXISTS aus_staging_key_unique;
ALTER TABLE asset_upload_sessions DROP COLUMN IF EXISTS staging_object_key;
SQL);
    }
};
