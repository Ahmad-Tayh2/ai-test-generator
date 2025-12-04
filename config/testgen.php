<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Test Generator Configuration
    |--------------------------------------------------------------------------
    */

    // Enable Qwen validation after test generation
    'enable_qwen_validation' => env('TESTGEN_ENABLE_QWEN_VALIDATION', false),
    
    // Maximum validation attempts
    'max_validation_attempts' => env('TESTGEN_MAX_VALIDATION_ATTEMPTS', 2),
];
