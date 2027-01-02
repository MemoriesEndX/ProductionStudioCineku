<?php

namespace App\Console\Commands;

use App\Services\Processing\ProcessingService;
use App\Services\Processing\RabbitMQService;
use Illuminate\Console\Command;
use PhpAmqpLib\Message\AMQPMessage;

class ResultsConsumeCommand extends Command
{
    protected $signature = 'cineku:results-consume {--once : Process available messages briefly and exit}';

    protected $description = 'Consume Engine processing result events from RabbitMQ idempotently';

    public function handle(ProcessingService $processing, RabbitMQService $rabbit): int
    {
        if (! $rabbit->isConfigured()) {
            $this->warn('RabbitMQ credentials are not configured; skipping consume.');

            return self::SUCCESS;
        }

        $once = (bool) $this->option('once');
        while (true) {
            try {
                $ch = $rabbit->channel();
                $ch->basic_qos(0, 8, false);
                $ch->basic_consume(
                    RabbitMQService::QUEUE_STUDIO_RESULTS,
                    '',
                    false,
                    false,
                    false,
                    false,
                    function (AMQPMessage $msg) use ($processing) {
                        $body = json_decode($msg->getBody(), true);
                        if (! is_array($body)) {
                            $msg->reject(false);

                            return;
                        }
                        try {
                            $processing->consumeEngineResult($body);
                            $msg->ack();
                        } catch (\Throwable $e) {
                            $this->error('Result consume error: '.$e->getMessage());
                            $msg->nack(true);
                        }
                    }
                );

                $start = time();
                while ($ch->is_consuming()) {
                    $ch->wait(null, false, 2);
                    if ($once && (time() - $start) >= 2) {
                        return self::SUCCESS;
                    }
                }
            } catch (\Throwable $e) {
                if ($once) {
                    $this->warn('Consume cycle ended: '.$e->getMessage());

                    return self::SUCCESS;
                }
                sleep(3);
            }
        }
    }
}
