<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Embedding dimensions
    |--------------------------------------------------------------------------
    |
    | Must match the dimensions of the pgvector column in the
    | product_projections table and the Gemini embedding model output.
    |
    */

    'embedding_dimensions' => (int) env('AI_EMBEDDING_DIMENSIONS', 768),

    /*
    |--------------------------------------------------------------------------
    | Search thresholds
    |--------------------------------------------------------------------------
    */

    'min_similarity' => (float) env('RECOMMENDATION_MIN_SIMILARITY', 0.4),

    'result_limit' => (int) env('RECOMMENDATION_RESULT_LIMIT', 5),

    'chat_rate_limit' => (int) env('RECOMMENDATION_CHAT_RATE_LIMIT', 20),

    /*
    |--------------------------------------------------------------------------
    | LLM
    |--------------------------------------------------------------------------
    |
    | The model and timeout are passed to every agent invocation. The provider
    | itself comes from config/ai.php (Gemini by default).
    |
    */

    'llm_model' => env('RECOMMENDATION_LLM_MODEL', 'gemini-3.1-flash-lite'),

    'llm_timeout_seconds' => (int) env('RECOMMENDATION_LLM_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Gemini retries
    |--------------------------------------------------------------------------
    |
    | Total attempts, including the initial call, are capped by AiCallRunner.
    | Only transient transport, rate-limit and overload failures are retried.
    |
    */

    'ai_max_attempts' => (int) env('RECOMMENDATION_AI_MAX_ATTEMPTS', 3),

    'ai_retry_delay_ms' => (int) env('RECOMMENDATION_AI_RETRY_DELAY_MS', 200),

    'embedding_timeout_seconds' => (int) env('RECOMMENDATION_EMBEDDING_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Product link
    |--------------------------------------------------------------------------
    |
    | The {product_id} placeholder is replaced with the product UUID. Prices,
    | availability and names are always read from the database, never from the
    | LLM response.
    |
    */

    'product_url_template' => env(
        'RECOMMENDATION_PRODUCT_URL_TEMPLATE',
        'https://localhost/equipment/{product_id}',
    ),

];
