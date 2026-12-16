<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging;

use App\Infrastructure\Messaging\Inbound\InboundRoutingKeys;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

final class Topology
{
    public const INBOUND_EXCHANGE_NAME = 'catalog.events';
    public const INBOUND_EXCHANGE_TYPE = 'topic';
    public const INBOUND_EXCHANGE_DURABLE = true;
    public const INBOUND_EXCHANGE_AUTO_DELETE = false;
    public const INBOUND_EXCHANGE_INTERNAL = false;

    public const INBOUND_QUEUE_NAME = 'recommendation.catalog-events';
    public const INBOUND_QUEUE_TYPE = 'quorum';
    public const INBOUND_QUEUE_DURABLE = true;
    public const INBOUND_QUEUE_AUTO_DELETE = false;
    public const INBOUND_QUEUE_EXCLUSIVE = false;

    public const DLX_EXCHANGE_NAME = 'recommendation.catalog-events.dlx';
    public const DLX_EXCHANGE_TYPE = 'direct';
    public const DLX_EXCHANGE_DURABLE = true;
    public const DLX_EXCHANGE_AUTO_DELETE = false;
    public const DLX_EXCHANGE_INTERNAL = false;

    public const DEAD_QUEUE_NAME = 'recommendation.catalog-events.dead';
    public const DEAD_QUEUE_TYPE = 'quorum';
    public const DEAD_QUEUE_DURABLE = true;
    public const DEAD_QUEUE_AUTO_DELETE = false;
    public const DEAD_QUEUE_EXCLUSIVE = false;

    public const DELIVERY_LIMIT = 5;
    public const DEAD_LETTER_STRATEGY = 'at-least-once';
    public const OVERFLOW = 'reject-publish';

    /**
     * Declare the inbound topology: catalog.events exchange,
     * recommendation.catalog-events queue, DLX exchange and dead-letter queue,
     * plus bindings.
     */
    public static function declareInbound(AMQPChannel $channel): void
    {
        $exchange = (string) config('inbound.exchange', self::INBOUND_EXCHANGE_NAME);
        $queue = (string) config('inbound.queue', self::INBOUND_QUEUE_NAME);
        $deadLetterExchange = (string) config('inbound.dlx_exchange', self::DLX_EXCHANGE_NAME);
        $deadQueue = (string) config('inbound.dead_queue', self::DEAD_QUEUE_NAME);
        $deliveryLimit = (int) config('inbound.delivery_limit', self::DELIVERY_LIMIT);

        $channel->exchange_declare(
            $exchange,
            self::INBOUND_EXCHANGE_TYPE,
            false,
            self::INBOUND_EXCHANGE_DURABLE,
            self::INBOUND_EXCHANGE_AUTO_DELETE,
            self::INBOUND_EXCHANGE_INTERNAL,
        );

        $channel->exchange_declare(
            $deadLetterExchange,
            self::DLX_EXCHANGE_TYPE,
            false,
            self::DLX_EXCHANGE_DURABLE,
            self::DLX_EXCHANGE_AUTO_DELETE,
            self::DLX_EXCHANGE_INTERNAL,
        );

        $channel->queue_declare(
            $deadQueue,
            false,
            self::DEAD_QUEUE_DURABLE,
            self::DEAD_QUEUE_EXCLUSIVE,
            self::DEAD_QUEUE_AUTO_DELETE,
            false,
            new AMQPTable(['x-queue-type' => self::DEAD_QUEUE_TYPE]),
        );

        $channel->queue_bind($deadQueue, $deadLetterExchange, $queue);

        $channel->queue_declare(
            $queue,
            false,
            self::INBOUND_QUEUE_DURABLE,
            self::INBOUND_QUEUE_EXCLUSIVE,
            self::INBOUND_QUEUE_AUTO_DELETE,
            false,
            new AMQPTable([
                'x-queue-type' => self::INBOUND_QUEUE_TYPE,
                'x-dead-letter-exchange' => $deadLetterExchange,
                'x-dead-letter-routing-key' => $queue,
                'x-delivery-limit' => $deliveryLimit,
                'x-dead-letter-strategy' => self::DEAD_LETTER_STRATEGY,
                'x-overflow' => self::OVERFLOW,
            ]),
        );

        foreach (InboundRoutingKeys::all() as $routingKey) {
            $channel->queue_bind($queue, $exchange, $routingKey);
        }
    }

    private function __construct()
    {
    }
}
