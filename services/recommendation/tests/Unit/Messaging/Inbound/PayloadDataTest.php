<?php

declare(strict_types=1);

namespace Tests\Unit\Messaging\Inbound;

use App\Infrastructure\Messaging\Inbound\Exceptions\InvalidMessageException;
use App\Infrastructure\Messaging\Inbound\Data\ProductDeletedData;
use App\Infrastructure\Messaging\Inbound\Data\ProductUpsertData;
use App\Infrastructure\Messaging\Inbound\Data\StockChangedData;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EventFixtures;
use Tests\TestCase;

final class PayloadDataTest extends TestCase
{
    #[Test]
    public function it_maps_a_real_product_created_fixture(): void
    {
        $dto = ProductUpsertData::fromPayload(EventFixtures::payload('product_created'));

        self::assertSame('018f3c52-6b0e-7f5a-9c1d-2f3a4b5c6d7e', $dto->eventId);
        self::assertSame('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', $dto->productId);
        self::assertSame('3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f', $dto->storeId);
        self::assertSame('a1a2a3a4-b1b2-4c1c-8d1d-1e1f20212223', $dto->categoryId);
        self::assertSame('Drill', $dto->name);
        self::assertSame(1500, $dto->pricePerHour);
        self::assertSame(5000, $dto->depositAmount);
        self::assertTrue($dto->isActive);
        self::assertNull($dto->sourceUpdatedAt);
        self::assertSame('2026-11-20T10:00:00.123456+00:00', $dto->occurredAt->format('Y-m-d\TH:i:s.uP'));
    }

    #[Test]
    public function it_maps_an_explicit_source_updated_at(): void
    {
        $dto = ProductUpsertData::fromPayload(EventFixtures::payloadWith('product_created', [
            'source_updated_at' => '2026-11-20T10:00:00.123456+00:00',
        ]));

        self::assertNotNull($dto->sourceUpdatedAt);
        self::assertSame(
            '2026-11-20T10:00:00.123456+00:00',
            $dto->sourceUpdatedAt->format('Y-m-d\TH:i:s.uP'),
        );
    }

    #[Test]
    public function it_maps_a_real_product_deleted_fixture(): void
    {
        $dto = ProductDeletedData::fromPayload(EventFixtures::payload('product_deleted'));

        self::assertSame('018f3c54-2a3b-7c4d-9e5f-6a7b8c9d0e1f', $dto->eventId);
        self::assertSame('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', $dto->productId);
        self::assertSame('3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f', $dto->storeId);
    }

    #[Test]
    public function it_maps_a_real_stock_changed_fixture(): void
    {
        $dto = StockChangedData::fromPayload(EventFixtures::payload('stock_changed'));

        self::assertSame('9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d', $dto->productId);
        self::assertSame('3d9a1c2e-4b5f-4a6d-9e8f-1a2b3c4d5e6f', $dto->storeId);
        self::assertSame(10, $dto->quantity);
        self::assertSame(3, $dto->reserved);
        self::assertSame(7, $dto->available);
        self::assertNull($dto->sourceUpdatedAt);
    }

    #[Test]
    public function it_rejects_a_schema_version_other_than_one(): void
    {
        $this->expectException(InvalidMessageException::class);

        ProductUpsertData::fromPayload(EventFixtures::payloadWith('product_created', [
            'schema_version' => 2,
        ]));
    }

    #[Test]
    public function it_rejects_a_z_timestamp_suffix(): void
    {
        $this->expectException(InvalidMessageException::class);

        ProductUpsertData::fromPayload(EventFixtures::payloadWith('product_created', [
            'occurred_at' => '2026-11-20T10:00:00.123456Z',
        ]));
    }

    #[Test]
    public function it_rejects_a_negative_stock_count(): void
    {
        $this->expectException(InvalidMessageException::class);

        StockChangedData::fromPayload(EventFixtures::payloadWith('stock_changed', [
            'available' => -1,
        ]));
    }

    #[Test]
    public function it_rejects_inconsistent_stock_availability(): void
    {
        $this->expectException(InvalidMessageException::class);

        StockChangedData::fromPayload(EventFixtures::payloadWith('stock_changed', [
            'quantity' => 10,
            'reserved' => 3,
            'available' => 6,
        ]));
    }
}
