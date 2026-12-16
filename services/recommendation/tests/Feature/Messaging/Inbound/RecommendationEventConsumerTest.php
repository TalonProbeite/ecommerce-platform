<?php

declare(strict_types=1);

namespace Tests\Feature\Messaging\Inbound;

use App\Infrastructure\Messaging\Inbound\InboundMessageRouterInterface;
use App\Infrastructure\Messaging\Inbound\InboundOutcome;
use App\Messaging\RoutingKeys;
use App\Models\ProductProjection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Embeddings;
use Laravel\Ai\Prompts\EmbeddingsPrompt;
use PhpAmqpLib\Message\AMQPMessage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EventFixtures;
use Tests\TestCase;

final class RecommendationEventConsumerTest extends TestCase
{
    use RefreshDatabase;

    private int $embeddingCalls = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeEmbeddings();
    }

    #[Test]
    public function a_product_created_event_is_indexed(): void
    {
        $outcome = $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payload('product_created'));

        self::assertSame(InboundOutcome::Ack, $outcome);
        self::assertDatabaseHas('product_projections', [
            'product_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
            'store_id' => '3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f',
            'name' => 'Drill',
            'price_per_hour' => 1500,
            'deposit_amount' => 5000,
            'is_active' => true,
            'available' => false,
            'search_text' => 'Drill',
        ]);

        $projection = ProductProjection::query()->findOrFail('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d');

        self::assertNotNull($projection->embedding);
        self::assertSame(1, $this->embeddingCalls);
        self::assertSame(
            '2026-11-20T10:00:00.123456+00:00',
            $projection->source_updated_at->format('Y-m-d\TH:i:s.uP'),
        );
    }

    #[Test]
    public function a_repeated_delivery_does_not_duplicate_the_projection(): void
    {
        $payload = EventFixtures::payload('product_created');

        self::assertSame(InboundOutcome::Ack, $this->dispatch(RoutingKeys::PRODUCT_CREATED, $payload));
        self::assertSame(InboundOutcome::Ack, $this->dispatch(RoutingKeys::PRODUCT_CREATED, $payload));

        self::assertSame(1, ProductProjection::withTrashed()->count());
        self::assertSame(1, $this->embeddingCalls);
    }

    #[Test]
    public function a_product_updated_event_replaces_the_snapshot(): void
    {
        $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payload('product_created'));

        $outcome = $this->dispatch(RoutingKeys::PRODUCT_UPDATED, EventFixtures::payload('product_updated'));

        self::assertSame(InboundOutcome::Ack, $outcome);
        self::assertSame(1, ProductProjection::withTrashed()->count());

        $projection = ProductProjection::query()->findOrFail('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d');

        self::assertSame('Hammer Drill', $projection->name);
        self::assertSame(1700, $projection->price_per_hour);
        self::assertSame(5500, $projection->deposit_amount);
        self::assertFalse($projection->is_active);
        self::assertSame('Hammer Drill', $projection->search_text);
        self::assertSame(2, $this->embeddingCalls);
    }

    #[Test]
    public function a_product_deleted_event_soft_deletes_the_projection(): void
    {
        $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payload('product_created'));

        $outcome = $this->dispatch(RoutingKeys::PRODUCT_DELETED, EventFixtures::payload('product_deleted'));

        self::assertSame(InboundOutcome::Ack, $outcome);
        self::assertSoftDeleted('product_projections', [
            'product_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
        ]);
    }

    #[Test]
    public function a_stale_product_deleted_event_does_not_hide_a_newer_projection(): void
    {
        $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payloadWith('product_created', [
            'source_updated_at' => '2027-01-01T00:00:00.123456+00:00',
        ]));

        $outcome = $this->dispatch(RoutingKeys::PRODUCT_DELETED, EventFixtures::payload('product_deleted'));

        self::assertSame(InboundOutcome::Ack, $outcome);
        $this->assertNotSoftDeleted('product_projections', [
            'product_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
        ]);
    }

    #[Test]
    public function a_stale_product_updated_event_does_not_restore_a_newer_delete(): void
    {
        $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payload('product_created'));
        $this->dispatch(RoutingKeys::PRODUCT_DELETED, EventFixtures::payload('product_deleted'));

        $outcome = $this->dispatch(RoutingKeys::PRODUCT_UPDATED, EventFixtures::payloadWith('product_updated', [
            'source_updated_at' => '2026-11-21T09:30:00.654321+00:00',
        ]));

        self::assertSame(InboundOutcome::Ack, $outcome);
        $this->assertSoftDeleted('product_projections', [
            'product_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
        ]);
    }

    #[Test]
    public function a_stock_changed_event_updates_availability(): void
    {
        $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payload('product_created'));

        $outcome = $this->dispatch(RoutingKeys::STOCK_CHANGED, EventFixtures::payload('stock_changed'));

        self::assertSame(InboundOutcome::Ack, $outcome);
        self::assertTrue(
            ProductProjection::query()->findOrFail('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d')->available,
        );
    }

    #[Test]
    public function a_stock_changed_event_with_zero_available_marks_the_product_unavailable(): void
    {
        $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payload('product_created'));
        $this->dispatch(RoutingKeys::STOCK_CHANGED, EventFixtures::payload('stock_changed'));

        $outcome = $this->dispatch(
            RoutingKeys::STOCK_CHANGED,
            EventFixtures::payload('stock_changed_unavailable'),
        );

        self::assertSame(InboundOutcome::Ack, $outcome);
        self::assertFalse(
            ProductProjection::query()->findOrFail('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d')->available,
        );
    }

    #[Test]
    public function a_stock_changed_event_for_an_unknown_product_is_logged_and_acked(): void
    {
        Log::spy();

        $outcome = $this->dispatch(RoutingKeys::STOCK_CHANGED, EventFixtures::payload('stock_changed'));

        self::assertSame(InboundOutcome::Ack, $outcome);
        self::assertDatabaseMissing('product_projections', [
            'product_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d',
        ]);
        Log::shouldHaveReceived('warning')->once();
    }

    #[Test]
    public function an_explicit_source_updated_at_is_used_for_ordering(): void
    {
        $this->dispatch(RoutingKeys::PRODUCT_CREATED, EventFixtures::payloadWith('product_created', [
            'source_updated_at' => '2027-01-01T00:00:00.123456+00:00',
        ]));

        $outcome = $this->dispatch(RoutingKeys::STOCK_CHANGED, EventFixtures::payloadWith('stock_changed', [
            'source_updated_at' => '2026-12-01T00:00:00.123456+00:00',
        ]));

        self::assertSame(InboundOutcome::Ack, $outcome);

        $projection = ProductProjection::query()->findOrFail('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d');

        self::assertFalse($projection->available);
        self::assertSame(
            '2027-01-01T00:00:00.123456+00:00',
            $projection->source_updated_at->format('Y-m-d\TH:i:s.uP'),
        );
    }

    #[Test]
    public function an_invalid_payload_is_rejected_for_dead_lettering(): void
    {
        $payload = EventFixtures::payload('product_created');
        unset($payload['name']);

        $outcome = $this->dispatch(RoutingKeys::PRODUCT_CREATED, $payload);

        self::assertSame(InboundOutcome::Reject, $outcome);
        self::assertDatabaseCount('product_projections', 0);
    }

    #[Test]
    public function an_unbound_routing_key_is_rejected(): void
    {
        $outcome = $this->dispatch('product.image.added', EventFixtures::payload('product_created'));

        self::assertSame(InboundOutcome::Reject, $outcome);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function dispatch(string $routingKey, array $payload): InboundOutcome
    {
        $message = new AMQPMessage((string) json_encode($payload, JSON_THROW_ON_ERROR), [
            'content_type' => 'application/json',
            'message_id' => is_string($payload['event_id'] ?? null) ? $payload['event_id'] : null,
        ]);
        $message->setDeliveryInfo(1, false, (string) config('inbound.exchange'), $routingKey);

        return $this->app->make(InboundMessageRouterInterface::class)->dispatch($message);
    }

    private function fakeEmbeddings(): void
    {
        $this->embeddingCalls = 0;

        Embeddings::fake(function (EmbeddingsPrompt $prompt): array {
            $this->embeddingCalls++;

            return array_map(
                fn (string $input): array => $this->vector(crc32($input) % 16),
                $prompt->inputs,
            );
        });
    }

    /**
     * @return array<int, float>
     */
    private function vector(int $index): array
    {
        $vector = array_fill(0, 768, 0.0);
        $vector[$index] = 1.0;

        return $vector;
    }
}
