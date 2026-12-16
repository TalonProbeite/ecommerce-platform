<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Recommendation\DTO\ProductMatch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ProductMatch
 */
final class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ProductMatch $product */
        $product = $this->resource;

        return [
            'product_id' => $product->productId,
            'store_id' => $product->storeId,
            'name' => $product->name,
            'description' => $product->description,
            'price_per_hour' => $product->pricePerHour,
            'deposit_amount' => $product->depositAmount,
            'available' => $product->available,
            'link' => $product->link,
        ];
    }
}
