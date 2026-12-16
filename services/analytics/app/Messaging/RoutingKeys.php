<?php

declare(strict_types=1);

namespace App\Messaging;

final class RoutingKeys
{
    public const string USER_REGISTERED = 'user.registered';

    public const string ORDER_CREATED = 'order.created';

    public const string ORDER_PAID = 'order.paid';

    public const string ORDER_CANCELLED = 'order.cancelled';

    public const string SEARCH_PERFORMED = 'search.performed';

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::USER_REGISTERED,
            self::ORDER_CREATED,
            self::ORDER_PAID,
            self::ORDER_CANCELLED,
            self::SEARCH_PERFORMED,
        ];
    }

    private function __construct()
    {
    }
}
