<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Analytics\Contracts\AnalyticsStore;
use App\Messaging\RoutingKeys;
use App\Messaging\Topology;
use DateTimeImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

final class ConsumerIntegrationTest extends TestCase
{
    private string $clickHouseDatabase;

    private string $clickHouseHost;

    private int $clickHousePort;

    private string $clickHouseUsername;

    private string $clickHousePassword;

    private string $rabbitHost;

    private int $rabbitPort;

    private string $rabbitUser;

    private string $rabbitPassword;

    private string $rabbitVhost;

    private string $queue;

    private string $deadQueue;

    private string $dlx;

    protected function setUp(): void
    {
        parent::setUp();

        $this->clickHouseHost = (string) env('CLICKHOUSE_HOST', '127.0.0.1');
        $this->clickHousePort = (int) env('CLICKHOUSE_PORT', 8123);
        $this->clickHouseUsername = (string) env('CLICKHOUSE_USER', 'analytics');
        $this->clickHousePassword = (string) env('CLICKHOUSE_PASSWORD', 'analytics_secret');
        $this->clickHouseDatabase = 'analytics_consumer_test_' . bin2hex(random_bytes(5));

        $this->rabbitHost = (string) env('RABBITMQ_HOST', '127.0.0.1');
        $this->rabbitPort = (int) env('RABBITMQ_PORT', 5677);
        $this->rabbitUser = (string) env('RABBITMQ_USER', 'guest');
        $this->rabbitPassword = (string) env('RABBITMQ_PASSWORD', 'guest');
        $this->rabbitVhost = (string) env('RABBITMQ_VHOST', '/');

        $suffix = bin2hex(random_bytes(5));
        $this->queue = 'analytics.test.' . $suffix;
        $this->dlx = 'analytics.test.' . $suffix . '.dlx';
        $this->deadQueue = 'analytics.test.' . $suffix . '.dead';

        config([
            'analytics.clickhouse.host' => $this->clickHouseHost,
            'analytics.clickhouse.port' => $this->clickHousePort,
            'analytics.clickhouse.database' => $this->clickHouseDatabase,
            'analytics.clickhouse.username' => $this->clickHouseUsername,
            'analytics.clickhouse.password' => $this->clickHousePassword,
            'rabbitmq.host' => $this->rabbitHost,
            'rabbitmq.port' => $this->rabbitPort,
            'rabbitmq.user' => $this->rabbitUser,
            'rabbitmq.password' => $this->rabbitPassword,
            'rabbitmq.vhost' => $this->rabbitVhost,
            'rabbitmq.inbound.queue' => $this->queue,
            'rabbitmq.inbound.dlx_exchange' => $this->dlx,
            'rabbitmq.inbound.dead_queue' => $this->deadQueue,
            'rabbitmq.inbound.prefetch' => 1,
            'rabbitmq.inbound.retry_delay_ms' => 10,
            'rabbitmq.inbound.reconnect_delay_ms' => 100,
            'rabbitmq.inbound.wait_timeout' => 0.1,
        ]);

        if (! $this->clickHouseAvailable() || ! $this->rabbitAvailable()) {
            $this->markTestSkipped('ClickHouse and RabbitMQ are required for consumer integration tests.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->clickHouseAvailable()) {
            try {
                Http::withBasicAuth($this->clickHouseUsername, $this->clickHousePassword)
                    ->timeout(10)
                    ->withBody(sprintf('DROP DATABASE IF EXISTS %s', $this->clickHouseDatabase), 'text/plain')
                    ->post(sprintf('http://%s:%d/', $this->clickHouseHost, $this->clickHousePort))
                    ->throw();
            } catch (Throwable) {
            }
        }

        $this->cleanupRabbit();

        parent::tearDown();
    }

    #[Test]
    public function consumes_all_supported_routing_keys_into_clickhouse(): void
    {
        $this->migrateDatabase();

        $this->publish([
            [RoutingKeys::USER_REGISTERED, $this->fixture('user.registered')],
            [RoutingKeys::ORDER_CREATED, $this->fixture('order.created')],
            [RoutingKeys::ORDER_PAID, $this->fixture('order.paid')],
            [RoutingKeys::ORDER_CANCELLED, $this->fixture('order.cancelled')],
            [RoutingKeys::SEARCH_PERFORMED, $this->fixture('search.performed')],
        ]);

        $this->artisan('analytics:consume', ['--max-messages' => 5])->assertSuccessful();

        $store = $this->store();
        $from = new DateTimeImmutable('2026-11-20T00:00:00Z');
        $to = new DateTimeImmutable('2026-11-20T23:59:59Z');

        self::assertSame(1, $store->countUserRegistrations($from, $to));
        self::assertSame([
            ['stage' => 'cancelled', 'count' => 1, 'amount' => '0.00'],
            ['stage' => 'created', 'count' => 1, 'amount' => '0.00'],
            ['stage' => 'paid', 'count' => 1, 'amount' => '140.00'],
        ], $store->orderStageSummary($from, $to));
        self::assertSame(1, $store->searchSummary($from, $to)['total_searches']);
        self::assertSame([
            ['query' => 'drill', 'searches' => 1],
        ], $store->topSearchQueries($from, $to));
    }

    #[Test]
    public function duplicate_delivery_does_not_create_duplicate_and_invalid_payload_is_not_stored(): void
    {
        $this->migrateDatabase();
        $paid = $this->fixture('order.paid');
        $invalidPaid = $paid;
        unset($invalidPaid['amount_total']);
        $search = $this->fixture('search.performed');

        $this->publish([
            [RoutingKeys::ORDER_PAID, $paid],
            [RoutingKeys::ORDER_PAID, $paid],
            [RoutingKeys::ORDER_PAID, $invalidPaid],
            [RoutingKeys::SEARCH_PERFORMED, $search],
            [RoutingKeys::SEARCH_PERFORMED, $search],
        ]);

        $this->artisan('analytics:consume', ['--max-messages' => 5])->assertSuccessful();

        $this->rawClickHouseQuery('OPTIMIZE TABLE order_events FINAL');
        $this->rawClickHouseQuery('OPTIMIZE TABLE search_events FINAL');

        self::assertSame('1', trim($this->rawClickHouseQuery('SELECT count() FROM order_events')->body()));
        self::assertSame('1', trim($this->rawClickHouseQuery('SELECT count() FROM search_events')->body()));

        $store = $this->store();
        $from = new DateTimeImmutable('2026-11-20T00:00:00Z');
        $to = new DateTimeImmutable('2026-11-20T23:59:59Z');
        self::assertSame([
            ['stage' => 'paid', 'count' => 1, 'amount' => '140.00'],
        ], $store->orderStageSummary($from, $to));
        self::assertSame(1, $store->searchSummary($from, $to)['total_searches']);
    }

    private function migrateDatabase(): void
    {
        $this->artisan('analytics:clickhouse:migrate')->assertSuccessful();
    }

    private function store(): AnalyticsStore
    {
        $store = $this->app->make(AnalyticsStore::class);
        self::assertInstanceOf(AnalyticsStore::class, $store);

        return $store;
    }

    /**
     * @param  list<array{0: string, 1: array<string, mixed>}>  $messages
     */
    private function publish(array $messages): void
    {
        $connection = $this->rabbitConnection();
        $channel = $connection->channel();
        Topology::declareInbound($channel);

        foreach ($messages as [$routingKey, $payload]) {
            $body = json_encode($payload, JSON_THROW_ON_ERROR);
            $message = new AMQPMessage($body, [
                'content_type' => 'application/json',
                'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                'message_id' => isset($payload['event_id']) && is_string($payload['event_id'])
                    ? $payload['event_id']
                    : null,
            ]);
            $channel->basic_publish($message, $this->exchangeFor($routingKey), $routingKey);
        }

        $channel->close();
        $connection->close();
    }

    private function exchangeFor(string $routingKey): string
    {
        return match ($routingKey) {
            RoutingKeys::USER_REGISTERED => (string) config('rabbitmq.exchanges.user', Topology::EXCHANGE_USER),
            RoutingKeys::ORDER_CREATED,
            RoutingKeys::ORDER_PAID,
            RoutingKeys::ORDER_CANCELLED => (string) config('rabbitmq.exchanges.order', Topology::EXCHANGE_ORDER),
            RoutingKeys::SEARCH_PERFORMED => (string) config('rabbitmq.exchanges.search', Topology::EXCHANGE_SEARCH),
            default => throw new \InvalidArgumentException(sprintf('Unknown routing key %s.', $routingKey)),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(string $name): array
    {
        $path = dirname(__DIR__, 2) . '/Fixtures/messages/' . $name . '.json';
        $contents = file_get_contents($path);
        self::assertIsString($contents, sprintf('Fixture %s was not found.', $path));

        $decoded = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        /** @var array<string, mixed> $decoded */
        return $decoded;
    }

    private function rabbitConnection(): AMQPStreamConnection
    {
        return new AMQPStreamConnection(
            $this->rabbitHost,
            $this->rabbitPort,
            $this->rabbitUser,
            $this->rabbitPassword,
            $this->rabbitVhost,
            connection_timeout: 3.0,
        );
    }

    private function rawClickHouseQuery(string $sql): Response
    {
        $response = Http::withBasicAuth($this->clickHouseUsername, $this->clickHousePassword)
            ->timeout(10)
            ->withBody($sql, 'text/plain')
            ->post(sprintf(
                'http://%s:%d/?database=%s',
                $this->clickHouseHost,
                $this->clickHousePort,
                $this->clickHouseDatabase,
            ));
        $response->throw();

        return $response;
    }

    private function clickHouseAvailable(): bool
    {
        try {
            return Http::timeout(2)
                ->get(sprintf('http://%s:%d/ping', $this->clickHouseHost, $this->clickHousePort))
                ->successful();
        } catch (Throwable) {
            return false;
        }
    }

    private function rabbitAvailable(): bool
    {
        try {
            $connection = $this->rabbitConnection();
            $connection->close();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function cleanupRabbit(): void
    {
        if (! isset($this->queue, $this->deadQueue, $this->dlx)) {
            return;
        }

        try {
            $connection = $this->rabbitConnection();
            $channel = $connection->channel();
            $channel->queue_delete($this->queue);
            $channel->queue_delete($this->deadQueue);
            $channel->exchange_delete($this->dlx);
            $channel->close();
            $connection->close();
        } catch (Throwable) {
        }
    }
}
