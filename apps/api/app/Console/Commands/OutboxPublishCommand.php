<?php

namespace App\Console\Commands;

use App\Services\Processing\OutboxPublisherService;
use App\Services\Processing\RabbitMQService;
use Illuminate\Console\Command;

class OutboxPublishCommand extends Command
{
    protected $signature = 'cineku:outbox-publish {--once : Publish one batch and exit} {--limit=25 : Max events per batch}';

    protected $description = 'Publish pending transactional outbox events to RabbitMQ with publisher confirms';

    public function handle(OutboxPublisherService $publisher, RabbitMQService $rabbit): int
    {
        if (! $rabbit->isConfigured()) {
            $this->warn('RabbitMQ credentials are not configured; skipping publish.');

            return self::SUCCESS;
        }

        $publisherId = gethostname().':'.getmypid();
        $limit = max(1, min((int) $this->option('limit'), 100));

        do {
            $stats = $publisher->publishBatch($publisherId, $limit);
            if ($this->option('once')) {
                $this->info("claimed={$stats['claimed']} published={$stats['published']} failed={$stats['failed']}");

                return self::SUCCESS;
            }
            if ($stats['claimed'] === 0) {
                sleep(1);
            }
        } while (true);
    }
}
