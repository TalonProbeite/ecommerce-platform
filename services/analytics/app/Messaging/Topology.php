<?php

declare(strict_types=1);

namespace App\Messaging;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

final class Topology
{
    public const string EXCHANGE_USER = 'user.events';

    public const string EXCHANGE_ORDER = 'order.events';

    public const string EXCHANGE_SEARCH = 'search.events';

    public const string EXCHANGE_TYPE = 'topic';

    public const bool EXCHANGE_DURABLE = true;

    public const string QUEUE_NAME = 'analytics.events';

    public const string QUEUE_TYPE = 'quorum';

    public const bool QUEUE_DURABLE = true;

    public const bool QUEUE_AUTO_DELETE = false;

    public const bool QUEUE_EXCLUSIVE = false;

    public const string DLX_EXCHANGE_NAME = 'analytics.events.dlx';

    public const string DLX_EXCHANGE_TYPE = 'direct';

    public const bool DLX_EXCHANGE_DURABLE = true;

    public const string DEAD_QUEUE_NAME = 'analytics.events.dead';

    public const string DEAD_QUEUE_TYPE = 'quorum';

    public const bool DEAD_QUEUE_DURABLE = true;

    public const int DELIVERY_LIMIT = 5;

    public const string DEAD_LETTER_STRATEGY = 'at-least-once';

    public const string OVERFLOW = 'reject-publish';

    /**
     * @return array<string, list<string>>
     */
    public static function bindings(): array
    {
        return [
            self::exchange('user', self::EXCHANGE_USER) => [
                RoutingKeys::USER_REGISTERED,
            ],
            self::exchange('order', self::EXCHANGE_ORDER) => [
                RoutingKeys::ORDER_CREATED,
                RoutingKeys::ORDER_PAID,
                RoutingKeys::ORDER_CANCELLED,
            ],
            self::exchange('search', self::EXCHANGE_SEARCH) => [
                RoutingKeys::SEARCH_PERFORMED,
            ],
        ];
    }

    public static function declareInbound(AMQPChannel $channel): void
    {
        $userExchange = self::exchange('user', self::EXCHANGE_USER);
        $orderExchange = self::exchange('order', self::EXCHANGE_ORDER);
        $searchExchange = self::exchange('search', self::EXCHANGE_SEARCH);
        $queue = (string) config('rabbitmq.inbound.queue', self::QUEUE_NAME);
        $dlxExchange = (string) config('rabbitmq.inbound.dlx_exchange', self::DLX_EXCHANGE_NAME);
        $deadQueue = (string) config('rabbitmq.inbound.dead_queue', self::DEAD_QUEUE_NAME);
        $deliveryLimit = (int) config('rabbitmq.inbound.delivery_limit', self::DELIVERY_LIMIT);

        foreach ([$userExchange, $orderExchange, $searchExchange] as $exchange) {
            $channel->exchange_declare(
                $exchange,
                self::EXCHANGE_TYPE,
                false,
                self::EXCHANGE_DURABLE,
                false,
                false,
            );
        }

        $channel->exchange_declare(
            $dlxExchange,
            self::DLX_EXCHANGE_TYPE,
            false,
            self::DLX_EXCHANGE_DURABLE,
            false,
            false,
        );

        $channel->queue_declare(
            $deadQueue,
            false,
            self::DEAD_QUEUE_DURABLE,
            self::QUEUE_EXCLUSIVE,
            self::QUEUE_AUTO_DELETE,
            false,
            new AMQPTable(['x-queue-type' => self::DEAD_QUEUE_TYPE]),
        );

        $channel->queue_bind($deadQueue, $dlxExchange, $queue);

        $channel->queue_declare(
            $queue,
            false,
            self::QUEUE_DURABLE,
            self::QUEUE_EXCLUSIVE,
            self::QUEUE_AUTO_DELETE,
            false,
            new AMQPTable([
                'x-queue-type' => self::QUEUE_TYPE,
                'x-dead-letter-exchange' => $dlxExchange,
                'x-dead-letter-routing-key' => $queue,
                'x-delivery-limit' => $deliveryLimit,
                'x-dead-letter-strategy' => self::DEAD_LETTER_STRATEGY,
                'x-overflow' => self::OVERFLOW,
            ]),
        );

        foreach (self::bindings() as $exchange => $routingKeys) {
            foreach ($routingKeys as $routingKey) {
                $channel->queue_bind($queue, $exchange, $routingKey);
            }
        }
    }

    private static function exchange(string $key, string $default): string
    {
        return (string) config('rabbitmq.exchanges.' . $key, $default);
    }

    private function __construct()
    {
    }
}
