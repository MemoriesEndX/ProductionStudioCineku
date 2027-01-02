<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ADDED = [
        "'asset.processing_requested'::text",
        "'asset.processing_cancelled'::text",
        "'asset.processing_retried'::text",
    ];

    public function up(): void
    {
        foreach ([
            ['audit_logs', 'audit_logs_event_name_check'],
            ['activity_logs', 'activity_logs_event_name_check'],
        ] as [$table, $constraint]) {
            $def = DB::selectOne('SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = ?', [$constraint])?->def;
            if (! $def) {
                continue;
            }
            $missing = array_filter(self::ADDED, fn ($item) => ! str_contains($def, $item));
            if (empty($missing)) {
                continue;
            }
            $updated = str_replace(']))', ', '.implode(', ', $missing).']))', $def);
            DB::unprepared("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$constraint}");
            DB::unprepared("ALTER TABLE {$table} ADD CONSTRAINT {$constraint} {$updated}");
        }
    }

    public function down(): void
    {
        $removed = array_map(fn ($item) => ", {$item}", self::ADDED);
        foreach ([
            ['audit_logs', 'audit_logs_event_name_check'],
            ['activity_logs', 'activity_logs_event_name_check'],
        ] as [$table, $constraint]) {
            $def = DB::selectOne('SELECT pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = ?', [$constraint])?->def;
            if (! $def) {
                continue;
            }
            $updated = str_replace($removed, '', $def);
            DB::unprepared("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$constraint}");
            DB::unprepared("ALTER TABLE {$table} ADD CONSTRAINT {$constraint} {$updated}");
        }
    }
};
