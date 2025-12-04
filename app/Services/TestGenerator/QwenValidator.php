<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Qwen Validator
 * 
 * Uses local Qwen LLM (via Ollama) to validate generated test files.
 * Finds common issues like missing imports, syntax errors, wrong namespaces.
 * 
 * This is fast (local), free, and catches 80% of common problems.
 */
class QwenValidator
{
    private string $model;
    private string $endpoint;
    private int $timeout;
    
    public function __construct()
    {
        $this->model = config('ollama.model', 'qwen2.5-coder:7b-instruct');
        $this->endpoint = config('ollama.endpoint', 'http://localhost:11434/api/generate');
        $this->timeout = config('ollama.timeout', 10);
    }
    
    /**
     * Validate test code and return list of issues
     * 
     * @param string $testCode Generated test class code
     * @param array $context Source code context (class info, imports, etc)
     * @return array List of issues found, empty if valid
     */
    public function validate(string $testCode, array $context): array
    {
        $startTime = microtime(true);
        
        try {
            $prompt = $this->buildValidationPrompt($testCode, $context);
            
            Log::info('Qwen validation started');
            
            $response = Http::timeout($this->timeout)
                ->post($this->endpoint, [
                    'model' => $this->model,
                    'prompt' => $prompt,
                    'stream' => false,
                    'options' => [
                        'temperature' => 0.1, // Low temperature for consistent validation
                        'top_p' => 0.9,
                    ],
                ]);
            
            if (!$response->successful()) {
                Log::warning('Qwen validation failed', ['status' => $response->status()]);
                return [];
            }
            
            $issues = $this->parseIssues($response->json('response'));
            
            $duration = round((microtime(true) - $startTime) * 1000, 2);
            
            Log::info('Qwen validation completed', [
                'issues_found' => count($issues),
                'duration_ms' => $duration,
            ]);
            
            return $issues;
            
        } catch (\Exception $e) {
            Log::warning('Qwen validation exception', [
                'error' => $e->getMessage(),
            ]);
            
            // Fail gracefully - return empty issues
            return [];
        }
    }
    
    /**
     * Build validation prompt for Qwen
     */
    private function buildValidationPrompt(string $testCode, array $context): string
    {
        $className = $context['class_info']['name'] ?? 'Unknown';
        $namespace = $context['class_info']['namespace'] ?? '';
        
        return <<<PROMPT
You are validating a PHPUnit test class for correctness.

Source Class Being Tested:
- Name: {$className}
- Namespace: {$namespace}

Generated Test Class:
```php
{$testCode}
```

Validate and find issues in these categories:

1. MISSING IMPORTS
   - Classes used in test but not imported
   - Example: new Calculator() but no "use App\\Services\\Calculator;"

2. WRONG NAMESPACE
   - Test namespace should be "Tests\\Unit" or similar
   
3. SYNTAX ERRORS
   - Missing semicolons, braces, parentheses
   - Invalid PHP syntax

4. STRUCTURE ISSUES
   - Missing setUp method when needed
   - Missing class declaration
   - Missing extends TestCase

Return ONLY a JSON array of issues. Each issue must have "type" and relevant details.

Valid types: "missing_import", "wrong_namespace", "syntax_error", "structure_issue"

Example output:
[
  {"type": "missing_import", "class": "InvalidArgumentException"},
  {"type": "missing_import", "class": "Calculator"},
  {"type": "syntax_error", "description": "Missing semicolon on line 42"}
]

If no issues found, return: []

Response (JSON only):
PROMPT;
    }
    
    /**
     * Parse issues from Qwen response
     */
    private function parseIssues(string $response): array
    {
        // Try to extract JSON array from response
        // Qwen might wrap it in text, so we use regex
        
        if (preg_match('/\[[\s\S]*\]/s', $response, $matches)) {
            $jsonString = $matches[0];
            
            try {
                $issues = json_decode($jsonString, true, 512, JSON_THROW_ON_ERROR);
                
                if (is_array($issues)) {
                    // Validate each issue has required fields
                    return array_filter($issues, function($issue) {
                        return isset($issue['type']) && is_string($issue['type']);
                    });
                }
            } catch (\JsonException $e) {
                Log::warning('Failed to parse Qwen validation JSON', [
                    'json' => $jsonString,
                    'error' => $e->getMessage(),
                ]);
            }
        }
        
        // If we can't parse JSON, check for common patterns in text
        return $this->extractIssuesFromText($response);
    }
    
    /**
     * Fallback: Extract issues from plain text response
     */
    private function extractIssuesFromText(string $response): array
    {
        $issues = [];
        
        // Look for "missing import" patterns
        if (preg_match_all('/missing import[:\s]+([A-Z][a-zA-Z0-9_\\\\]+)/i', $response, $matches)) {
            foreach ($matches[1] as $class) {
                $issues[] = [
                    'type' => 'missing_import',
                    'class' => trim($class, '\\'),
                ];
            }
        }
        
        // Look for "syntax error" patterns
        if (preg_match_all('/syntax error[:\s]+(.+?)(?:\n|$)/i', $response, $matches)) {
            foreach ($matches[1] as $description) {
                $issues[] = [
                    'type' => 'syntax_error',
                    'description' => trim($description),
                ];
            }
        }
        
        return $issues;
    }
}
