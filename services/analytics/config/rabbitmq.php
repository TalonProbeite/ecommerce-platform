<?php

return [
    'host' => env('RABBITMQ_HOST', 'rabbitmq'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),
    'vhost' => env('RABBITMQ_VHOST', '/'),

    'heartbeat' => (int) env('RABBITMQ_HEARTBEAT', 10),
    'connection_timeout' => (float) env('RABBITMQ_CONNECTION_TIMEOUT', 3.0),
    'read_write_timeout' => (float) env('RABBITMQ_READ_WRITE_TIMEOUT', 25.0),
    'channel_rpc_timeout' => (float) env('RABBITMQ_CHANNEL_RPC_TIMEOUT', 5.0),

    'exchanges' => [
        'user' => env('RABBITMQ_USER_EXCHANGE', 'user.events'),
        'order' => env('RABBITMQ_ORDER_EXCHANGE', 'order.events'),
        'search' => env('RABBITMQ_SEARCH_EXCHANGE', 'search.events'),
    ],

    'inbound' => [
        'queue' => env('ANALYTICS_QUEUE', 'analytics.events'),
        'dlx_exchange' => env('ANALYTICS_DLX_EXCHANGE', 'analytics.events.dlx'),
        'dead_queue' => env('ANALYTICS_DEAD_QUEUE', 'analytics.events.dead'),
        'prefetch' => (int) env('ANALYTICS_PREFETCH', 1),
        'delivery_limit' => (int) env('ANALYTICS_DELIVERY_LIMIT', 5),
        'retry_delay_ms' => (int) env('ANALYTICS_RETRY_DELAY_MS', 500),
        'reconnect_delay_ms' => (int) env('ANALYTICS_RECONNECT_DELAY_MS', 1000),
        'wait_timeout' => (float) env('ANALYTICS_WAIT_TIMEOUT', 1.0),
    ],
];
