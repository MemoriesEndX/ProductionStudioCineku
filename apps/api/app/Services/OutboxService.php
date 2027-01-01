<?php

namespace App\Services;

use App\Enums\EventStatus;
use App\Models\OutboxEvent;
use App\Models\Workspace;
use Illuminate\Support\Str;

class OutboxService
{
    public static function record(
        Workspace $workspace,
        string $eventType,
        string $aggregateId,
        array $payload = [],
        ?string $projectId = null,
        int $schemaVersion = 1,
    ): OutboxEvent {
        $event = new OutboxEvent;
        $event->forceFill([
            'id' => Str::uuid7()->toString(),
            'event_id' => Str::uuid7()->toString(),
            'workspace_id' => $workspace->id,
            'project_id' => $projectId,
            'aggregate_id' => $aggregateId,
            'event_type' => $eventType,
            'schema_version' => $schemaVersion,
            'payload' => $payload,
            'status' => EventStatus::PENDING,
            'occurred_at' => now(),
            'available_at' => now(),
        ])->save();

        return $event;
    }
}
