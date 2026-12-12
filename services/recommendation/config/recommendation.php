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
