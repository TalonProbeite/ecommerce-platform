<?php

return [
    'exchange' => env('INBOUND_EXCHANGE', 'catalog.events'),
    'queue' => env('INBOUND_QUEUE', 'recommendation.catalog-events'),
    'dlx_exchange' => env('INBOUND_DLX_EXCHANGE', 'recommendation.catalog-events.dlx'),
    'dead_queue' => env('INBOUND_DEAD_QUEUE', 'recommendation.catalog-events.dead'),
    'prefetch' => (int) env('INBOUND_PREFETCH', 1),
    'delivery_limit' => (int) env('INBOUND_DELIVERY_LIMIT', 5),
    'retry_delay_ms' => (int) env('INBOUND_RETRY_DELAY_MS', 500),
    'reconnect_delay_ms' => (int) env('INBOUND_RECONNECT_DELAY_MS', 1000),
    'wait_timeout' => (float) env('INBOUND_WAIT_TIMEOUT', 1.0),
];
