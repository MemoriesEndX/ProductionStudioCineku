<?php

namespace App\Services\Processing;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;
use RuntimeException;

class RabbitMQService
{
    public const EXCHANGE_STUDIO_EVENTS = 'cineku.studio.events';

    public const EXCHANGE_PROCESSING_COMMANDS = 'cineku.processing.commands';

    public const EXCHANGE_ENGINE_RESULTS = 'cineku.engine.results';

    public const EXCHANGE_DLX = 'cineku.dlx';

    public const QUEUE_PROCESSING_REQUESTS = 'engine.processing.requests';

    public const QUEUE_PROCESSING_RETRY = 'engine.processing.retry';

    public const QUEUE_ANALYTICS_EVENTS = 'engine.analytics.events';

    public const QUEUE_STUDIO_RESULTS = 'studio.processing.results';

    public const QUEUE_DLQ = 'cineku.dlq';

    private ?AMQPStreamConnection $connection = null;

    private ?AMQPChannel $channel = null;

    public function isConfigured(): bool
    {
        return (string) config('processing.rabbitmq.host') !== ''
            && (string) config('processing.rabbitmq.user') !== ''
            && (string) config('processing.rabbitmq.password') !== '';
    }

    public function channel(): AMQPChannel
    {
        if ($this->channel && $this->channel->is_open()) {
            return $this->channel;
        }
        $this->connection = new AMQPStreamConnection(
            (string) config('processing.rabbitmq.host'),
            (int) config('processing.rabbitmq.port', 5672),
            (string) config('processing.rabbitmq.user'),
            (string) config('processing.rabbitmq.password'),
            (string) config('processing.rabbitmq.vhost', '/'),
            false,
            'AMQPLAIN',
            null,
            'en_US',
            5.0,
            5.0,
            null,
            false,
            15,
        );
        $ch = $this->connection->channel();
        $this->declareTopology($ch);
        $ch->confirm_select();
        $this->channel = $ch;

        return $ch;
    }

    public function declareTopology(AMQPChannel $ch): void
    {
        foreach ([self::EXCHANGE_STUDIO_EVENTS, self::EXCHANGE_PROCESSING_COMMANDS, self::EXCHANGE_ENGINE_RESULTS] as $ex) {
            $ch->exchange_declare($ex, 'topic', false, true, false);
        }
        $ch->exchange_declare(self::EXCHANGE_DLX, 'direct', false, true, false);

        $ch->queue_declare(self::QUEUE_DLQ, false, true, false, false);
        $ch->queue_bind(self::QUEUE_DLQ, self::EXCHANGE_DLX, 'dead');

        $dlArgs = new AMQPTable([
            'x-dead-letter-exchange' => self::EXCHANGE_DLX,
            'x-dead-letter-routing-key' => 'dead',
        ]);

        $ch->queue_declare(self::QUEUE_PROCESSING_REQUESTS, false, true, false, false, false, $dlArgs);
        $ch->queue_bind(self::QUEUE_PROCESSING_REQUESTS, self::EXCHANGE_PROCESSING_COMMANDS, 'media.processing.requested');
        $ch->queue_bind(self::QUEUE_PROCESSING_REQUESTS, self::EXCHANGE_PROCESSING_COMMANDS, 'media.processing.cancel_requested');

        $retryArgs = new AMQPTable([
            'x-message-ttl' => 15000,
            'x-dead-letter-exchange' => self::EXCHANGE_PROCESSING_COMMANDS,
        ]);
        $ch->queue_declare(self::QUEUE_PROCESSING_RETRY, false, true, false, false, false, $retryArgs);

        $ch->queue_declare(self::QUEUE_ANALYTICS_EVENTS, false, true, false, false, false, $dlArgs);
        $ch->queue_bind(self::QUEUE_ANALYTICS_EVENTS, self::EXCHANGE_STUDIO_EVENTS, '#');

        $ch->queue_declare(self::QUEUE_STUDIO_RESULTS, false, true, false, false, false, $dlArgs);
        $ch->queue_bind(self::QUEUE_STUDIO_RESULTS, self::EXCHANGE_ENGINE_RESULTS, 'media.processing.#');
        $ch->queue_bind(self::QUEUE_STUDIO_RESULTS, self::EXCHANGE_ENGINE_RESULTS, 'derived.artifact.#');
    }

    public function publishConfirmed(string $exchange, string $routingKey, array $envelope, string $messageId, string $correlationId): void
    {
        $ch = $this->channel();
        $nacked = false;
        $ch->set_ack_handler(function () {});
        $ch->set_nack_handler(function () use (&$nacked) {
            $nacked = true;
        });

        $body = json_encode($envelope, JSON_THROW_ON_ERROR);
        $msg = new AMQPMessage($body, [
            'content_type' => 'application/json',
            'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'timestamp' => time(),
        ]);

        $ch->basic_publish($msg, $exchange, $routingKey, true);
        $ch->wait_for_pending_acks_returns(5.0);

        if ($nacked) {
            throw new RuntimeException('RabbitMQ negatively acknowledged message.');
        }
    }

    public function close(): void
    {
        try {
            $this->channel?->close();
        } catch (\Throwable) {
        }
        try {
            $this->connection?->close();
        } catch (\Throwable) {
        }
        $this->channel = null;
        $this->connection = null;
    }
}
