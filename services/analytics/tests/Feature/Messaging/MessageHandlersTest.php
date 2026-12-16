<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging;

use App\Messaging\Dto\OrderPaidData;
use App\Messaging\Exceptions\InvalidMessageException;
use App\Messaging\HandlerRegistry;
use App\Messaging\Handlers\OrderCancelledHandler;
use App\Messaging\Handlers\OrderCreatedHandler;
use App\Messaging\Handlers\OrderPaidHandler;
use App\Messaging\Handlers\SearchPerformedHandler;
use App\Messaging\Handlers\UserRegisteredHandler;
use App\Messaging\MessageOutcome;
use App\Messaging\MessageRouter;
use App\Messaging\RoutingKeys;
use DateTimeImmutable;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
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
