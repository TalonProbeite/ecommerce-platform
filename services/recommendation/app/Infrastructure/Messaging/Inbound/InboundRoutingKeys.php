<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Inbound;

use App\Messaging\RoutingKeys;

final class InboundRoutingKeys
{
    public const PRODUCT_CREATED = RoutingKeys::PRODUCT_CREATED;
    public const PRODUCT_UPDATED = RoutingKeys::PRODUCT_UPDATED;
    public const PRODUCT_DELETED = RoutingKeys::PRODUCT_DELETED;
    public const STOCK_CHANGED = RoutingKeys::STOCK_CHANGED;

    /**
     * Routing keys that have registered handlers in Recommendation.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        return RoutingKeys::inbound();
    }

    private function __construct()
    {
    }
}
