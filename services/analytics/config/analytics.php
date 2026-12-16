<?php

return [

    'clickhouse' => [

        'host' => env('CLICKHOUSE_HOST', 'clickhouse'),

        'port' => (int) env('CLICKHOUSE_PORT', 8123),

        'database' => env('CLICKHOUSE_DATABASE', 'analytics'),

        'username' => env('CLICKHOUSE_USER', 'default'),

        'password' => env('CLICKHOUSE_PASSWORD', ''),

        'timeout' => (float) env('CLICKHOUSE_TIMEOUT', 10),

    ],

    'rabbitmq' => [

        'host' => env('RABBITMQ_HOST', 'rabbitmq'),

        'port' => (int) env('RABBITMQ_PORT', 5672),

        'user' => env('RABBITMQ_USER', 'guest'),

        'password' => env('RABBITMQ_PASSWORD', 'guest'),

        'vhost' => env('RABBITMQ_VHOST', '/'),

    ],

    'jwt' => [

        'public_key_b64' => env('JWT_PUBLIC_KEY_B64'),

        'algo' => env('JWT_ALGO', 'RS256'),

    ],

    'roles' => array_values(array_filter(array_map(
        static fn (string $role): string => trim($role),
        explode(',', (string) env('ANALYTICS_ROLES', 'analyst,admin')),
    ))),

];
