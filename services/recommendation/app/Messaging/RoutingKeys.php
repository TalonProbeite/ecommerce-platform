<?php

declare(strict_types=1);

namespace App\Messaging;

final class RoutingKeys
{
    public const PRODUCT_CREATED = 'product.created';
    public const PRODUCT_UPDATED = 'product.updated';
    public const PRODUCT_DELETED = 'product.deleted';
    public const STOCK_CHANGED = 'stock.changed';

    /**
     * Routing keys consumed by the Recommendation service.
     *
     * @return list<string>
     */
    public static function inbound(): array
    {
        return [
            self::PRODUCT_CREATED,
            self::PRODUCT_UPDATED,
            self::PRODUCT_DELETED,
            self::STOCK_CHANGED,
        ];
    }

    private function __construct()
    {
    }
}
