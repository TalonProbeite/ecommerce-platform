<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Messaging\Dto\OrderCancelledData;
use App\Messaging\Dto\OrderCreatedData;
use App\Messaging\Dto\OrderPaidData;
use App\Messaging\Dto\SearchPerformedData;
use App\Messaging\Dto\UserRegisteredData;
use App\Messaging\Exceptions\InvalidMessageException;
use App\Messaging\HandlerRegistry;
use App\Messaging\Handlers\OrderCancelledHandler;
use App\Messaging\Handlers\OrderCreatedHandler;
use App\Messaging\Handlers\OrderPaidHandler;
use App\Messaging\Handlers\SearchPerformedHandler;
use App\Messaging\Handlers\UserRegisteredHandler;
use App\Messaging\MessageHandler;
use App\Messaging\MessageOutcome;
use App\Messaging\MessageRouter;
use App\Messaging\RoutingKeys;
use DateTimeImmutable;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use Tests\Support\FakeAnalyticsStore;
use Tests\TestCase;

final class MessageHandlersTest extends TestCase
{
    #[Test]
    public function handlers_store_all_documented_event_fixtures(): void
    {
        $store = new FakeAnalyticsStore();
        $from = new DateTimeImmutable('2026-11-20T00:00:00Z');
        $to = new DateTimeImmutable('2026-11-20T23:59:59Z');

        (new UserRegisteredHandler($store))->handle($this->fixture('user.registered'));
        (new OrderCreatedHandler($store))->handle($this->fixture('order.created'));
        (new OrderPaidHandler($store))->handle($this->fixture('order.paid'));
        (new OrderCancelledHandler($store))->handle($this->fixture('order.cancelled'));
        (new SearchPerformedHandler($store))->handle($this->fixture('search.performed'));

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
    public function incomplete_payload_is_rejected_by_dto_validation(): void
    {
        $payload = $this->fixture('order.paid');
        unset($payload['amount_total']);

        $this->expectException(InvalidMessageException::class);
        OrderPaidData::fromPayload($payload);
    }

    #[Test]
    public function search_performed_generates_a_stable_uuid_v7_event_id_without_producer_id(): void
    {
        $payload = $this->fixture('search.performed');
        $first = SearchPerformedData::fromPayload($payload);
        $second = SearchPerformedData::fromPayload(array_reverse($payload, true));

        self::assertSame($first->eventId, $second->eventId);
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $first->eventId,
        );
    }

    #[Test]
    public function user_registered_payload_without_schema_version_is_rejected(): void
    {
        $payload = $this->fixture('user.registered');
        unset($payload['schema_version']);

        $this->expectException(InvalidMessageException::class);
        UserRegisteredData::fromPayload($payload);
    }

    #[Test]
    public function user_registered_payload_with_an_invalid_user_id_is_rejected(): void
    {
        $payload = $this->fixture('user.registered');
        $payload['user_id'] = 'not-a-uuid';

        $this->expectException(InvalidMessageException::class);
        UserRegisteredData::fromPayload($payload);
    }

    #[Test]
    public function order_created_payload_without_rental_dates_is_rejected(): void
    {
        $payload = $this->fixture('order.created');
        unset($payload['items'][0]['rental_start_at']);

        $this->expectException(InvalidMessageException::class);
        OrderCreatedData::fromPayload($payload);
    }

    #[Test]
    public function order_cancelled_payload_with_invalid_quantity_is_rejected(): void
    {
        $payload = $this->fixture('order.cancelled');
        $payload['items'][0]['quantity'] = 0;

        $this->expectException(InvalidMessageException::class);
        OrderCancelledData::fromPayload($payload);
    }

    #[Test]
    public function order_paid_payload_with_unsupported_currency_is_rejected(): void
    {
        $payload = $this->fixture('order.paid');
        $payload['currency'] = 'USD';

        $this->expectException(InvalidMessageException::class);
        OrderPaidData::fromPayload($payload);
    }

    #[Test]
    public function search_performed_uses_an_explicit_event_id_when_present(): void
    {
        $payload = $this->fixture('search.performed');
        $payload['event_id'] = '0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a99';

        $dto = SearchPerformedData::fromPayload($payload);

        self::assertSame('0190a1b2-c3d4-7e5f-8a9b-0c1d2e3f4a99', $dto->eventId);
    }

    #[Test]
    public function search_performed_rejects_an_invalid_store_id_filter(): void
    {
        $payload = $this->fixture('search.performed');
        $payload['filters']['store_id'] = 'not-a-uuid';

        $this->expectException(InvalidMessageException::class);
        SearchPerformedData::fromPayload($payload);
    }

    #[Test]
    public function search_performed_rejects_an_out_of_range_timestamp(): void
    {
        $payload = $this->fixture('search.performed');
        $payload['timestamp'] = 253402300800;

        $this->expectException(InvalidMessageException::class);
        SearchPerformedData::fromPayload($payload);
    }

    #[Test]
    public function search_performed_generates_different_ids_for_different_payloads(): void
    {
        $payload = $this->fixture('search.performed');
        $other = $payload;
        $other['query'] = 'saw';

        self::assertNotSame(
            SearchPerformedData::fromPayload($payload)->eventId,
            SearchPerformedData::fromPayload($other)->eventId,
        );
    }

    #[Test]
    public function search_performed_rejects_payloads_that_cannot_be_json_encoded(): void
    {
        $payload = $this->fixture('search.performed');
        $payload['query'] = "\xB1\x31";

        $this->expectException(InvalidMessageException::class);
        SearchPerformedData::fromPayload($payload);
    }

    #[Test]
    public function router_rejects_malformed_json_non_object_bodies_and_unsupported_schema_versions(): void
    {
        $store = new FakeAnalyticsStore();
        $logger = new class () extends AbstractLogger {
            /** @var list<array{level: string, message: string}> */
            public array $records = [];

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $this->records[] = ['level' => (string) $level, 'message' => (string) $message];
            }
        };

        $router = new MessageRouter(new HandlerRegistry([new OrderPaidHandler($store)]), $logger);

        $messages = [
            new AMQPMessage('{not-json'),
            new AMQPMessage('[1,2,3]'),
        ];

        $unsupportedSchema = $this->fixture('order.paid');
        $unsupportedSchema['schema_version'] = 2;
        $messages[] = new AMQPMessage(json_encode($unsupportedSchema, JSON_THROW_ON_ERROR));

        foreach ($messages as $index => $message) {
            $message->setDeliveryInfo($index + 1, false, 'order.events', RoutingKeys::ORDER_PAID);
            self::assertSame(MessageOutcome::Reject, $router->dispatch($message));
        }

        self::assertCount(3, $logger->records);
    }

    #[Test]
    public function router_requests_retry_when_a_handler_fails_unexpectedly(): void
    {
        $handler = new class () implements MessageHandler {
            public function routingKey(): string
            {
                return RoutingKeys::ORDER_PAID;
            }

            public function handle(array $payload): void
            {
                throw new RuntimeException('Store is unavailable.');
            }
        };

        $logger = new class () extends AbstractLogger {
            /** @var list<array{level: string, message: string}> */
            public array $records = [];

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $this->records[] = ['level' => (string) $level, 'message' => (string) $message];
            }
        };

        $router = new MessageRouter(new HandlerRegistry([$handler]), $logger);
        $message = new AMQPMessage(json_encode($this->fixture('order.paid'), JSON_THROW_ON_ERROR));
        $message->setDeliveryInfo(1, false, 'order.events', RoutingKeys::ORDER_PAID);

        self::assertSame(MessageOutcome::Retry, $router->dispatch($message));
        self::assertSame('error', $logger->records[0]['level']);
    }

    #[Test]
    public function router_logs_and_rejects_unknown_routing_keys_and_invalid_payloads(): void
    {
        $store = new FakeAnalyticsStore();
        $logger = new class () extends AbstractLogger {
            /** @var list<array{level: string, message: string}> */
            public array $records = [];

            public function log($level, Stringable|string $message, array $context = []): void
            {
                $this->records[] = ['level' => (string) $level, 'message' => (string) $message];
            }
        };

        $router = new MessageRouter(
            new HandlerRegistry([new OrderPaidHandler($store)]),
            $logger,
        );

        $incomplete = $this->fixture('order.paid');
        unset($incomplete['amount_total']);
        $invalidMessage = new AMQPMessage(json_encode($incomplete, JSON_THROW_ON_ERROR));
        $invalidMessage->setDeliveryInfo(1, false, 'order.events', RoutingKeys::ORDER_PAID);

        $unknownMessage = new AMQPMessage('{}');
        $unknownMessage->setDeliveryInfo(2, false, 'order.events', 'order.unknown');

        self::assertSame(MessageOutcome::Reject, $router->dispatch($invalidMessage));
        self::assertSame(MessageOutcome::Reject, $router->dispatch($unknownMessage));
        self::assertSame([], $store->orderStageSummary(
            new DateTimeImmutable('2026-11-20T00:00:00Z'),
            new DateTimeImmutable('2026-11-20T23:59:59Z'),
        ));
        self::assertCount(2, $logger->records);
        self::assertSame('warning', $logger->records[0]['level']);
        self::assertSame('warning', $logger->records[1]['level']);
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
}
