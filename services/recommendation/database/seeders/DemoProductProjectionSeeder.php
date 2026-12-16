<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * @phpstan-import-type ProductRow from DemoCatalogDataset
 */
final class DemoProductProjectionSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('DemoProductProjectionSeeder contains DEMO data and must not run in production.');

            return;
        }

        $products = (new DemoCatalogDataset())->products();
        $fixture = (new DemoProductVectorFixture())->load();
        $timestamp = now()->format('Y-m-d H:i:s.uP');

        $productIds = array_column($products, 'product_id');
        $existing = DB::table('product_projections')
            ->whereIn('product_id', $productIds)
            ->pluck('product_id')
            ->flip();

        DB::transaction(function () use ($products, $fixture, $timestamp, $existing): void {
            foreach ($products as $product) {
                $vector = $fixture['vectors'][$product['product_id']] ?? null;

                if ($vector === null) {
                    throw new RuntimeException('Missing DEMO embedding for product: ' . $product['product_id']);
                }

                $searchText = trim($product['name'] . ' ' . $product['description']);

                $row = [
                    'store_id' => $product['store_id'],
                    'name' => $product['name'],
                    'description' => $product['description'],
                    'price_per_hour' => $product['price_per_hour'],
                    'deposit_amount' => $product['deposit_amount'],
                    'is_active' => $product['is_active'],
                    'available' => $product['stock_quantity'] > 0,
                    'search_text' => $searchText,
                    'embedding_hash' => hash('sha256', $searchText),
                    'embedding_model' => $fixture['model'],
                    'embedding' => json_encode($vector, JSON_THROW_ON_ERROR),
                    'source_updated_at' => $timestamp,
                    'deleted_at' => null,
                    'updated_at' => $timestamp,
                ];

                if (! $existing->has($product['product_id'])) {
                    $row['created_at'] = $timestamp;
                }

                DB::table('product_projections')->updateOrInsert(
                    ['product_id' => $product['product_id']],
                    $row,
                );
            }
        });

        $this->command?->info(sprintf('Seeded %d DEMO product projections with prepared embeddings.', count($products)));
    }
}
