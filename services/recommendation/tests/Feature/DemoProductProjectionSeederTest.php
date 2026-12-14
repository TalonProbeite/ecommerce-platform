<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProductProjection;
use Database\Seeders\DemoCatalogDataset;
use Database\Seeders\DemoProductProjectionSeeder;
use Database\Seeders\DemoProductVectorFixture;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Ramsey\Uuid\Uuid;
use Tests\TestCase;

class DemoProductProjectionSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_fixture_covers_every_demo_product_with_768_dimensions(): void
    {
        $products = (new DemoCatalogDataset())->products();
        $fixture = (new DemoProductVectorFixture())->load();

        $this->assertCount(216, $products);
        $this->assertCount(216, $fixture['vectors']);
        $this->assertNotEmpty($fixture['model']);
        $this->assertSame(768, $fixture['dimensions']);

        foreach ($products as $product) {
            $vector = $fixture['vectors'][$product['product_id']] ?? null;

            $this->assertIsArray($vector);
            $this->assertCount(768, $vector);
            $this->assertContainsOnly('float', $vector);
        }
    }

    public function test_seeder_populates_all_demo_products_with_prepared_embeddings(): void
    {
        $this->makeSeeder()->run();

        $this->assertDatabaseCount('product_projections', 216);

        $productId = Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'https://rentify.example/demo/catalog/v1/product/studio/photo-video/1',
        )->toString();

        $fixture = (new DemoProductVectorFixture())->load();
        $expectedVector = $fixture['vectors'][$productId] ?? null;
        $this->assertIsArray($expectedVector);

        $projection = ProductProjection::query()->findOrFail($productId);
        $description = 'DEMO: Камера (Стандарт) — демонстрационный товар для аренды. Название, характеристики и условия вымышлены.';
        $searchText = 'DEMO Камера Стандарт ' . $description;

        $this->assertSame('DEMO Камера Стандарт', $projection->name);
        $this->assertSame($description, $projection->description);
        $this->assertSame($searchText, $projection->search_text);
        $this->assertSame(18000, $projection->price_per_hour);
        $this->assertSame(40000, $projection->deposit_amount);
        $this->assertTrue($projection->is_active);
        $this->assertTrue($projection->available);
        $this->assertSame(hash('sha256', $searchText), $projection->embedding_hash);
        $this->assertSame($fixture['model'], $projection->embedding_model);
        $this->assertNotNull($projection->embedding);
        $this->assertCount(768, $projection->embedding);
        $this->assertEqualsWithDelta($expectedVector[0], $projection->embedding[0], 0.00001);
        $this->assertEqualsWithDelta($expectedVector[767], $projection->embedding[767], 0.00001);
        $this->assertSame(216, ProductProjection::query()->whereNotNull('embedding')->count());
    }

    public function test_seeder_is_idempotent_and_restores_demo_projections(): void
    {
        $this->makeSeeder()->run();

        $productId = Uuid::uuid5(
            Uuid::NAMESPACE_URL,
            'https://rentify.example/demo/catalog/v1/product/studio/photo-video/1',
        )->toString();

        ProductProjection::query()->findOrFail($productId)->delete();

        $this->makeSeeder()->run();
        $this->makeSeeder()->run();

        $this->assertDatabaseCount('product_projections', 216);
        $projection = ProductProjection::query()->findOrFail($productId);
        $this->assertFalse($projection->trashed());
        $this->assertTrue($projection->available);
        $this->assertNotNull($projection->embedding);
    }

    public function test_seeder_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->makeSeeder()->run();

        $this->assertDatabaseCount('product_projections', 0);
    }

    private function makeSeeder(): DemoProductProjectionSeeder
    {
        return new DemoProductProjectionSeeder();
    }
}
