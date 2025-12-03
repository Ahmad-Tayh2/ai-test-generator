<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Ollama Base URL
    |--------------------------------------------------------------------------
    |
    | The base URL for your local Ollama instance. By default, Ollama runs
    | on localhost:11434. Update this if you're running Ollama on a different
    | host or port.
    |
    */

    'base_url' => env('OLLAMA_BASE_URL', 'http://localhost:11434'),

    /*
    |--------------------------------------------------------------------------
    | Ollama Model
    |--------------------------------------------------------------------------
    |
    | The model to use for code analysis and test enrichment. We recommend
    | qwen2.5-coder:7b-instruct for optimal code understanding.
    |
    | Available models:
    | - qwen2.5-coder:7b-instruct (recommended for code)
    | - phi3:latest (lightweight alternative)
    | - codellama:7b (code-specific)
    |
    */

    'model' => env('OLLAMA_MODEL', 'qwen2.5-coder:7b-instruct'),

    /*
    |--------------------------------------------------------------------------
    | Enable/Disable Ollama
    |--------------------------------------------------------------------------
    |
    | Whether to use Ollama for test path enrichment. If disabled, the system
    | will skip the enrichment phase and use only local AST analysis.
    |
    | ⚠️ Performance Trade-off:
    | - WITH Ollama: +2-2.5 seconds, but 60-70% cost savings & 10-15% better quality
    | - WITHOUT Ollama: Faster, but higher API costs & slightly lower quality
    |
    | Recommendation: Enable for large/complex files, disable for small files
    |
    */

    'enabled' => env('OLLAMA_ENABLED', false),

    /*
    |--------------------------------------------------------------------------
    | Enable Ollama for Large Files Only
    |--------------------------------------------------------------------------
    |
    | Automatically enable Ollama enrichment for files larger than a threshold.
    | This balances speed (small files) with quality (large files).
    |
    */

    'enable_for_large_files' => env('OLLAMA_ENABLE_FOR_LARGE_FILES', true),
    'large_file_threshold' => env('OLLAMA_LARGE_FILE_THRESHOLD', 500), // lines

    /*
    |--------------------------------------------------------------------------
    | Request Timeout
    |--------------------------------------------------------------------------
    |
    | Maximum time (in seconds) to wait for Ollama to respond. If Ollama
    | doesn't respond within this time, the request will fail and fall back
    | to using non-enriched test paths.
    |
    */

    'timeout' => env('OLLAMA_TIMEOUT', 30),

    /*
    |--------------------------------------------------------------------------
    | Max Tokens
    |--------------------------------------------------------------------------
    |
    | Maximum number of tokens to generate in Ollama responses. This helps
    | control response length and processing time.
    |
    */

    'max_tokens' => env('OLLAMA_MAX_TOKENS', 2048),

    /*
    |--------------------------------------------------------------------------
    | Temperature
    |--------------------------------------------------------------------------
    |
    | Controls randomness in Ollama's responses. Lower values (0.1-0.3) are
    | more deterministic and focused, higher values (0.7-1.0) are more creative.
    | For code analysis, we recommend lower values.
    |
    */

    'temperature' => env('OLLAMA_TEMPERATURE', 0.2),

    /*
    |--------------------------------------------------------------------------
    | Batch Size
    |--------------------------------------------------------------------------
    |
    | Number of functions to analyze in parallel with Ollama. Higher values
    | are faster but use more resources. Recommended: 5-10.
    |
    */

    'batch_size' => env('OLLAMA_BATCH_SIZE', 5),

    /*
    |--------------------------------------------------------------------------
    | Retry Configuration
    |--------------------------------------------------------------------------
    |
    | If Ollama fails, should we retry? And how many times?
    |
    */

    'retry' => [
        'enabled' => env('OLLAMA_RETRY_ENABLED', true),
        'max_attempts' => env('OLLAMA_RETRY_MAX_ATTEMPTS', 2),
        'delay_ms' => env('OLLAMA_RETRY_DELAY_MS', 1000),
    ],

    /*
    |--------------------------------------------------------------------------
    | Graceful Degradation
    |--------------------------------------------------------------------------
    |
    | If Ollama is unavailable or fails, should we continue with the pipeline
    | or throw an error? If true, we'll skip enrichment and use local analysis.
    |
    */

    'graceful_degradation' => env('OLLAMA_GRACEFUL_DEGRADATION', true),

];
