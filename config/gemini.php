<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Gemini API Key
    |--------------------------------------------------------------------------
    |
    | Here you may specify your Gemini API Key and organization. This will be
    | used to authenticate with the Gemini API - you can find your API key
    | on Google AI Studio, at https://aistudio.google.com/app/apikey.
    */

    'api_key' => env('GEMINI_API_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Gemini Model
    |--------------------------------------------------------------------------
    |
    | Default model for test generation. For large files, we use the Pro model.
    | For parallel processing, we use the Flash model (faster and cheaper).
    |
    */

    'model' => env('GEMINI_MODEL', 'gemini-2.0-flash'),

    /*
    |--------------------------------------------------------------------------
    | Gemini Flash Model (for Parallel Processing)
    |--------------------------------------------------------------------------
    |
    | Flash model is faster and cheaper, ideal for parallel batch processing.
    | Uses ~20x less cost and 2-3x faster response time than Pro.
    |
    */

    'flash_model' => env('GEMINI_FLASH_MODEL', 'gemini-2.0-flash'),

    /*
    |--------------------------------------------------------------------------
    | Gemini Base URL
    |--------------------------------------------------------------------------
    |
    | If you need a specific base URL for the Gemini API, you can provide it here.
    | Otherwise, leave empty to use the default value.
    */
    'base_url' => env('GEMINI_BASE_URL'),

    /*
    |--------------------------------------------------------------------------
    | Request Timeout
    |--------------------------------------------------------------------------
    |
    | The timeout may be used to specify the maximum number of seconds to wait
    | for a response. By default, the client will time out after 30 seconds.
    */

    'request_timeout' => env('GEMINI_REQUEST_TIMEOUT', 180),
    
    /*
    |--------------------------------------------------------------------------
    | Maximum Output Tokens
    |--------------------------------------------------------------------------
    |
    | Controls how much content the LLM can generate. Higher values allow
    | longer test files but take more time and cost more.
    |
    | - 4K tokens: Small files, parallel batches
    | - 16K tokens: Medium files
    | - 32K tokens: Large files (1000+ lines)
    |
    */

    'max_output_tokens' => env('GEMINI_MAX_OUTPUT_TOKENS', 32768),

    /*
    |--------------------------------------------------------------------------
    | Flash Model Configuration
    |--------------------------------------------------------------------------
    |
    | Settings specific to Flash model for parallel processing
    |
    */

    'flash' => [
        'max_output_tokens' => env('GEMINI_FLASH_MAX_TOKENS', 4096),
        'timeout' => env('GEMINI_FLASH_TIMEOUT', 30),
        'temperature' => env('GEMINI_FLASH_TEMPERATURE', 0.3),
    ],

    /*
    |--------------------------------------------------------------------------
    | Fast Pipeline Toggle
    |--------------------------------------------------------------------------
    |
    | Enable the fast pipeline (Phases 1-6) for 5-15s test generation.
    | When false, uses legacy pipeline (70-120s).
    |
    | Fast Pipeline: Local parsing → Parallel LLM → Validation → Assembly
    | Legacy Pipeline: Full LLM-based generation
    |
    */

    'use_fast_pipeline' => env('USE_FAST_PIPELINE', false),
];
