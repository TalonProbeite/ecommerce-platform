CREATE TABLE IF NOT EXISTS user_registrations
(
    event_id UUID,
    user_id UUID,
    occurred_at DateTime64(3)
)
ENGINE = ReplacingMergeTree
ORDER BY event_id;

CREATE TABLE IF NOT EXISTS order_events
(
    event_id UUID,
    order_id UUID,
    store_id UUID,
    stage LowCardinality(String),
    amount Decimal(18, 2),
    currency LowCardinality(String),
    occurred_at DateTime64(3)
)
ENGINE = ReplacingMergeTree
ORDER BY event_id;

CREATE TABLE IF NOT EXISTS search_events
(
    event_id UUID,
    store_id Nullable(UUID),
    query String,
    filters String,
    results_count UInt32,
    occurred_at DateTime64(3)
)
ENGINE = ReplacingMergeTree
ORDER BY event_id;
