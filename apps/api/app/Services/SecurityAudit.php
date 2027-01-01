<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AuditLog;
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

    public static function record(
        Workspace $w,
        string $event,
        string $id,
        array $previous = [],
        array $new = [],
        array $metadata = [],
    ): void {
        [$entity, $verb] = explode('.', $event);
        $entityType = match ($entity) {
            'membership', 'roles' => 'member',
            'ownership' => 'workspace',
            default => match (true) {
                str_starts_with($verb, 'member_') => 'member',
                str_starts_with($verb, 'tags_') => 'tag',
                default => $entity,
            },
        };
        $action = match ($verb) {
            'created', 'revoked', 'assigned', 'restored' => $verb,
            'removed', 'deleted' => 'deleted',
            'member_assigned' => 'assigned',
            'member_removed' => 'deleted',
            'archived', 'cancelled' => 'updated',
            default => 'updated',
        };

        $base = [
            'workspace_id' => $w->id,
            'actor_id' => auth()->id(),
            'entity_type' => $entityType,
            'entity_id' => $id,
            'action' => $action,
            'event_name' => $event,
            'previous_values' => $previous,
            'new_values' => $new,
            'metadata' => $metadata,
        ];

        $audit = new AuditLog;
        $audit->forceFill(self::ids() + $base)->save();

        $activity = new ActivityLog;
        $activity->forceFill(self::ids() + $base)->save();
    }
}
