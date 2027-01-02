<?php

namespace App\Services\Processing;

use Illuminate\Support\Facades\DB;

/**
 * Reliable transactional outbox publisher using PostgreSQL FOR UPDATE SKIP LOCKED
 * and RabbitMQ publisher confirms (at-least-once delivery with stable event_id).
 */
class OutboxPublisherService
{
    public function __construct(private RabbitMQService $rabbit) {}

    /**
     * @return array{claimed: int, published: int, failed: int}
     */
    public function publishBatch(string $publisherId, int $limit = 25): array
    {
        $claimed = $this->claimBatch($publisherId, $limit);
        $published = 0;
        $failed = 0;

        foreach ($claimed as $row) {
            try {
                $exchange = str_starts_with($row->event_type, 'media.processing.')
                    ? RabbitMQService::EXCHANGE_PROCESSING_COMMANDS
                    : RabbitMQService::EXCHANGE_STUDIO_EVENTS;

                $payload = is_string($row->payload) ? json_decode($row->payload, true, 512, JSON_THROW_ON_ERROR) : (array) $row->payload;
                $correlationId = $row->correlation_id ?: $row->event_id;

                $envelope = [
                    'event_id' => $row->event_id,
                    'event_type' => $row->event_type,
                    'schema_version' => (int) $row->schema_version,
                    'occurred_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime((string) $row->occurred_at)),
                    'producer' => 'cineku-studio',
                    'workspace_id' => $row->workspace_id,
                    'project_id' => $row->project_id,
                    'correlation_id' => $correlationId,
                    'causation_id' => $row->causation_id,
                    'aggregate_type' => $row->aggregate_type ?: 'aggregate',
                    'aggregate_id' => $row->aggregate_id,
                    'aggregate_version' => (int) ($row->aggregate_version ?? 1),
                    'payload' => $payload,
                ];

                $this->rabbit->publishConfirmed($exchange, $row->event_type, $envelope, $row->event_id, $correlationId);

                DB::table('outbox_events')
                    ->where('id', $row->id)
                    ->update([
                        'status' => 'published',
                        'published_at' => now(),
                        'claimed_by' => null,
                        'claim_expires_at' => null,
                        'updated_at' => now(),
                    ]);
                $published++;
            } catch (\Throwable $e) {
                $nextRetry = ((int) $row->retry_count) + 1;
                $maxRetries = (int) ($row->max_retries ?? 8);
                $terminal = $nextRetry >= $maxRetries;
                $delaySec = $terminal ? 0 : (int) min(300, (2 ** $nextRetry) * 5);

                DB::table('outbox_events')
                    ->where('id', $row->id)
                    ->update([
                        'status' => $terminal ? 'failed' : 'pending',
                        'retry_count' => $nextRetry,
                        'claimed_by' => null,
                        'claim_expires_at' => null,
                        'last_error_code' => 'publish_error',
                        'last_error_message' => mb_substr($e->getMessage(), 0, 480),
                        'available_at' => now()->addSeconds($delaySec),
                        'updated_at' => now(),
                    ]);
                $failed++;
            }
        }

        return [
            'claimed' => count($claimed),
            'published' => $published,
            'failed' => $failed,
        ];
    }

    /**
     * Atomically claims pending or abandoned publishing rows with SKIP LOCKED.
     *
     * @return array<int, object>
     */
    public function claimBatch(string $publisherId, int $limit = 25): array
    {
        $limit = max(1, min($limit, 100));

        return DB::transaction(function () use ($publisherId, $limit) {
            return DB::select(<<<'SQL'
WITH candidates AS (
    SELECT id FROM outbox_events
    WHERE (status = 'pending' AND available_at <= now())
       OR (status = 'publishing' AND claim_expires_at < now())
    ORDER BY available_at ASC, created_at ASC
    LIMIT ?
    FOR UPDATE SKIP LOCKED
)
UPDATE outbox_events e
SET status = 'publishing',
    claimed_by = ?,
    claim_expires_at = now() + interval '60 seconds',
    updated_at = now()
FROM candidates c
WHERE e.id = c.id
RETURNING e.id, e.event_id, e.event_type, e.schema_version, e.workspace_id,
          e.project_id, e.aggregate_type, e.aggregate_id, e.aggregate_version,
          e.correlation_id, e.causation_id, e.payload, e.occurred_at,
          e.retry_count, e.max_retries
SQL, [$limit, $publisherId]);
        });
    }
}
