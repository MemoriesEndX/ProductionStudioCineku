<?php

namespace App\Services;

use App\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SecurityAudit
{
    private static function ids(): array
    {
        $request = request();
        if (! $request->attributes->has('audit_ids')) {
            $request->attributes->set('audit_ids', ['request_id' => Str::uuid7(), 'correlation_id' => Str::uuid7()]);
        }

        return ['id' => Str::uuid7()] + $request->attributes->get('audit_ids');
    }

    public static function account(string $action, ?int $id): void
    {
        DB::table('account_events')->insert(self::ids() + ['action' => $action, 'user_id' => $id]);
    }

    public static function record(Workspace $w, string $event, string $id): void
    {
        [$entity,$verb] = explode('.', $event);
        $row = ['workspace_id' => $w->id, 'actor_id' => auth()->id(), 'entity_type' => match ($entity) {
            'membership','roles' => 'member','ownership' => 'workspace',default => $entity
        }, 'entity_id' => $id, 'action' => match ($verb) {
            'created','revoked','assigned' => $verb,'removed' => 'deleted',default => 'updated'
        }];
        DB::table('audit_logs')->insert(self::ids() + $row + ['event_name' => $event]);
        DB::table('activity_logs')->insert(self::ids() + $row);
    }
}
