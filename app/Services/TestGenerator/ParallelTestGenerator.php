<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

/**
 * Parallel Test Generator
 * 
 * Generates test code using Gemini Flash in parallel batches.
 * Uses pre-computed test paths from TestPathAnalyzer for focused prompts.
 * 
 * Key features:
 * - Parallel batch processing (3-5 methods at once)
 * - Focused prompts (no whole-file analysis)
 * - Gemini Flash (3x cheaper, faster than Pro)
 * - Rate limiting and error handling
 */
class ParallelTestGenerator
{
    protected string $apiKey;
    protected string $flashModel;
    protected int $maxTokens;
    protected int $maxBatchSize;
    
    public function __construct()
    {
        $this->apiKey = config('gemini.api_key');
        $this->flashModel = config('gemini.flash_model', 'gemini-2.0-flash-exp');
        $this->maxTokens = config('gemini.flash_max_tokens', 4096);
        $this->maxBatchSize = config('gemini.max_parallel_batches', 5);
    }

    /**
     * Generate tests for multiple functions in parallel
     * 
     * @param array $testPathsData Array of test paths from TestPathAnalyzer
     * @param array $classContext Class information
     * @param string $framework Testing framework (phpunit, pest)
     * @return array Generated test code
     */
    public function generateInParallel(array $testPathsData, array $classContext, string $framework = 'phpunit'): array
    {
        $batches = $this->createBatches($testPathsData);
        $allResults = [];
        
        Log::info('Parallel test generation started', [
            'total_functions' => count($testPathsData),
            'batches' => count($batches),
            'framework' => $framework,
        ]);
        
        foreach ($batches as $batchIndex => $batch) {
            $startTime = microtime(true);
            
            // Generate tests for this batch
            $batchResults = $this->generateBatch($batch, $classContext, $framework);
            
            $duration = round((microtime(true) - $startTime) * 1000, 2);
            
            Log::info("Batch {$batchIndex} completed", [
                'batch_size' => count($batch),
                'duration_ms' => $duration,
                'success_count' => count(array_filter($batchResults, fn($r) => $r['success'])),
            ]);
            
            $allResults = array_merge($allResults, $batchResults);
            
            // Rate limiting: small delay between batches
            if ($batchIndex < count($batches) - 1) {
                usleep(100000); // 100ms delay
            }
        }
        
        return $allResults;
    }

    /**
     * Create batches from test paths
     */
    protected function createBatches(array $testPathsData): array
    {
        $batches = [];
        $currentBatch = [];
        
        foreach ($testPathsData as $testPath) {
            $currentBatch[] = $testPath;
            
            // Create batch when we reach max size
            if (count($currentBatch) >= $this->maxBatchSize) {
                $batches[] = $currentBatch;
                $currentBatch = [];
            }
        }
        
        // Add remaining items
        if (!empty($currentBatch)) {
            $batches[] = $currentBatch;
        }
        
        return $batches;
    }

    /**
     * Generate tests for a batch of functions
     */
    protected function generateBatch(array $batch, array $classContext, string $framework): array
    {
        $results = [];
        
        // Generate each test in batch (could be truly parallel with async HTTP in future)
        foreach ($batch as $testPath) {
            $results[] = $this->generateSingleTest($testPath, $classContext, $framework);
        }
        
        return $results;
    }

    /**
     * Generate test for a single function
     */
    protected function generateSingleTest(array $testPath, array $classContext, string $framework, int $attempt = 1): array
    {
        $maxAttempts = 3;
        $prompt = $this->buildFocusedPrompt($testPath, $classContext, $framework);
        
        try {
            $response = $this->callGeminiFlash($prompt, $attempt);
            
            if (!$response['success']) {
                // Log the actual error
                Log::error('Gemini API call failed', [
                    'function' => $testPath['function_name'],
                    'error' => $response['error'] ?? 'Unknown error',
                    'attempt' => $attempt,
                ]);
                
                // Retry with exponential backoff for rate limits
                if ($attempt < $maxAttempts && $this->isRetryableError($response['error'] ?? '')) {
                    $delayMs = $this->calculateBackoff($attempt);
                    usleep($delayMs * 1000);
                    
                    Log::info('Retrying test generation', [
                        'function' => $testPath['function_name'],
                        'attempt' => $attempt + 1,
                        'delay_ms' => $delayMs,
                    ]);
                    
                    return $this->generateSingleTest($testPath, $classContext, $framework, $attempt + 1);
                }
                
                return [
                    'success' => false,
                    'function_name' => $testPath['function_name'],
                    'error' => $response['error'] ?? 'Unknown error',
                    'attempts' => $attempt,
                ];
            }
            
            // Extract code from markdown if present
            $testCode = $this->extractCodeFromResponse($response['content']);
            
            // Extract individual methods from the blob
            $individualMethods = $this->extractIndividualMethods($testCode, $testPath['function_name']);
            
            // Return structure with individual methods
            return [
                'success' => true,
                'function_name' => $testPath['function_name'],
                'test_code' => $testCode, // Keep for backward compatibility
                'methods' => $individualMethods, // NEW: Individual methods
                'method_count' => count($individualMethods),
                'tokens_used' => $response['tokens_used'] ?? 0,
                'scenarios_covered' => count($testPath['scenarios']),
                'attempts' => $attempt,
            ];
            
        } catch (\Exception $e) {
            Log::error('Test generation failed', [
                'function' => $testPath['function_name'],
                'error' => $e->getMessage(),
            ]);
            
            return [
                'success' => false,
                'function_name' => $testPath['function_name'],
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Build focused prompt for single function
     */
    protected function buildFocusedPrompt(array $testPath, array $classContext, string $framework): string
    {
        $functionName = $testPath['function_name'];
        $scenarios = $testPath['scenarios'];
        $mocks = $testPath['mocks_needed'] ?? [];
        $setup = $testPath['setup_requirements'] ?? [];
        
        // Get subject variable name from context
        $className = $classContext['class_info']['name'] ?? $classContext['file_overview']['class_name'] ?? 'MyClass';
        $subjectVar = $classContext['suggested_setup']['subject_var'] ?? lcfirst($className);
        
        $prompt = "Generate {$framework} tests for the function: {$functionName}\n\n";
        
        // Add environment context
        if (!empty($classContext['environment'])) {
            $env = $classContext['environment'];
            $prompt .= "=== ENVIRONMENT ===\n";
            $prompt .= "PHP: " . ($env['php_major_minor'] ?? $env['php_version'] ?? 'unknown') . "\n";
            
            if (isset($env['phpunit_version'])) {
                $prompt .= "PHPUnit: " . $env['phpunit_version'] . "\n";
                
                // Add version-specific warnings
                if (isset($env['phpunit_major']) && $env['phpunit_major'] >= 10) {
                    $prompt .= "⚠️ PHPUnit 10+: Use createMock(), createStub(), createPartialMock()\n";
                    $prompt .= "   AVOID deprecated: getMock(), setMethods(), getMockBuilder()->setMethods()\n";
                }
            }
            
            if (isset($env['laravel_version'])) {
                $prompt .= "Laravel: " . $env['laravel_version'] . "\n";
            }
            
            if (!empty($env['mockery_available'])) {
                $prompt .= "Mockery: Available (use Mockery::mock() for complex mocks)\n";
            }
            
            $prompt .= "\n";
        }
        
        // Add general class context
        $prompt .= "=== CLASS CONTEXT ===\n";
        $prompt .= "Class: {$className}\n";
        $prompt .= "Namespace: " . ($classContext['class_info']['namespace'] ?? 'None') . "\n";
        $prompt .= "Test instance available as: \$this->{$subjectVar}\n";
        if (isset($classContext['class_info']['extends']) && $classContext['class_info']['extends']) {
            $prompt .= "Extends: {$classContext['class_info']['extends']}\n";
        }
        if (!empty($classContext['class_info']['implements'])) {
            $prompt .= "Implements: " . implode(', ', $classContext['class_info']['implements']) . "\n";
        }
        if (!empty($classContext['class_info']['traits'])) {
            $prompt .= "Uses traits: " . implode(', ', $classContext['class_info']['traits']) . "\n";
        }
        $prompt .= "\n";
        
        // Add function signature and implementation
        $functionData = $this->findFunctionData($functionName, $classContext);
        if ($functionData) {
            $prompt .= "=== FUNCTION TO TEST ===\n";
            $prompt .= "Visibility: " . ($functionData['visibility'] ?? 'public') . "\n";
            $prompt .= "Signature: {$functionData['signature']}\n";
            
            // Add docblock if available
            if (!empty($functionData['docblock'])) {
                $prompt .= "\nDocumentation:\n{$functionData['docblock']}\n";
            }
            
            $prompt .= "\nFull Implementation:\n";
            $prompt .= "```php\n";
            $prompt .= $functionData['body'];
            $prompt .= "\n```\n\n";
            
            // Add visibility warning
            if (isset($functionData['visibility']) && $functionData['visibility'] !== 'public') {
                $prompt .= "⚠️ NOTE: This is a {$functionData['visibility']} method. ";
                $prompt .= "Add a comment in tests: // Cannot test: {$functionData['visibility']} method\n\n";
            }
        }
        
        // Add test scenarios
        $prompt .= "=== TEST SCENARIOS ===\n";
        $prompt .= "You are provided with " . count($scenarios) . " potential test scenarios.\n";
        $prompt .= "⚠️ IMPORTANT: Generate tests for the MOST CRITICAL scenarios only.\n";
        $prompt .= "Target: 80% code coverage with minimal tests (typically 2-5 tests per function).\n\n";
        
        $prompt .= "Prioritization Guide:\n";
        $prompt .= "- Priority 1 (MUST test): Happy path, core business logic\n";
        $prompt .= "- Priority 2 (SHOULD test): Real exceptions (from throws), complex branches\n";
        $prompt .= "- Priority 3 (MAY test): Edge cases (null, empty arrays) - only if critical\n";
        $prompt .= "- SKIP: TypeError tests (PHP handles this), trivial validations, getter/setter tests\n\n";
        
        $prompt .= "Available Scenarios:\n";
        foreach ($scenarios as $i => $scenario) {
            $num = $i + 1;
            $priority = $scenario['priority'] ?? 3;
            $priorityLabel = ['', 'MUST', 'SHOULD', 'MAY'][$priority] ?? 'MAY';
            
            $prompt .= "{$num}. [Priority {$priority} - {$priorityLabel}] [{$scenario['type']}]\n";
            $prompt .= "   Description: {$scenario['description']}\n";
            $prompt .= "   Expected: {$scenario['expected_outcome']}\n";
            
            if (!empty($scenario['assertions'])) {
                $assertions = is_array($scenario['assertions']) 
                    ? implode(', ', array_keys($scenario['assertions'])) 
                    : $scenario['assertions'];
                $prompt .= "   Assertions: {$assertions}\n";
            }
        }
        $prompt .= "\n";
        $prompt .= "👉 Select and implement 2-3 MOST IMPORTANT scenarios from the list above.\n";
        $prompt .= "Focus on scenarios that catch real bugs, not redundant type checks.\n\n";
        
        // Add mocks
        if (!empty($mocks)) {
            $prompt .= "Required Mocks:\n";
            foreach (array_slice($mocks, 0, 5) as $mock) {
                $prompt .= "- {$mock['class']}::{$mock['method']} ({$mock['type']})\n";
            }
            $prompt .= "\n";
        }
        
        // Add setup requirements
        if (!empty($setup['database']) && $setup['database']) {
            $prompt .= "Setup: Use RefreshDatabase trait, create test data with factories\n\n";
        }
        
        // Framework-specific instructions
        if ($framework === 'pest') {
            $prompt .= "Use Pest syntax (test(), expect(), etc.)\n";
        } else {
            $prompt .= "Use PHPUnit syntax (public function testMethodName)\n";
        }
        
        $prompt .= "\n=== CRITICAL REQUIREMENTS ===\n";
        $prompt .= "1. Generate 2-3 MOST CRITICAL tests only (quality over quantity - aim for 80% coverage)\n";
        $prompt .= "2. Output ONLY test method code (no class wrapper, no imports, no setUp)\n";
        $prompt .= "3. Call methods using: \$this->{$subjectVar}->methodName()\n";
        $prompt .= "4. Each test method MUST have a UNIQUE name (include function name: test" . ucfirst($functionName) . "SomeCase)\n";
        $prompt .= "5. NO markdown code blocks (```php)\n";
        $prompt .= "6. Use proper indentation (4 spaces)\n";
        $prompt .= "7. ONLY test PUBLIC methods - if method is protected/private, add comment: // Cannot test: protected method\n";
        $prompt .= "8. DO NOT mock the subject class (\$this->{$subjectVar}) - only mock external dependencies\n";
        $prompt .= "9. For mocking: \$mock = \$this->createMock(ClassName::class); then \$mock->method('name')->willReturn('value');\n";
        $prompt .= "10. Use EXACT method names and signatures from the implementation above\n";
        $prompt .= "11. DO NOT generate TypeError tests for type-hinted parameters (PHP handles this automatically)\n";
        $prompt .= "12. DO NOT call non-existent methods - only use methods shown in the implementation\n";
        $prompt .= "13. For assertions: Use simple assertEquals(), assertTrue(), assertInstanceOf() - avoid complex matchers\n";
        $prompt .= "14. Focus on testing actual business logic, edge cases, and error handling\n";
        $prompt .= "15. Prefer Priority 1-2 scenarios; skip Priority 3 unless essential for coverage\n\n";
        
        $prompt .= "Example output format:\n";
        $prompt .= "public function test" . ucfirst($functionName) . "SuccessCase(): void\n";
        $prompt .= "{\n";
        $prompt .= "    \$result = \$this->{$subjectVar}->{$functionName}('arg1', 'arg2');\n";
        $prompt .= "    \$this->assertEquals('expected', \$result);\n";
        $prompt .= "}\n\n";
        $prompt .= "public function test" . ucfirst($functionName) . "ErrorCase(): void\n";
        $prompt .= "{\n";
        $prompt .= "    \$this->expectException(Exception::class);\n";
        $prompt .= "    \$this->{$subjectVar}->{$functionName}('invalid');\n";
        $prompt .= "}\n\n";
        
        $prompt .= "Now generate ONLY the test methods (no class wrapper):";
        
        return $prompt;
    }

    /**
     * Call Gemini Flash API
     */
    protected function callGeminiFlash(string $prompt, int $attempt = 1): array
    {
        $apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/{$this->flashModel}:generateContent";
        
        try {
            $response = Http::timeout(30)->post("{$apiUrl}?key={$this->apiKey}", [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ],
                'generationConfig' => [
                    'temperature' => 0.7,
                    'maxOutputTokens' => $this->maxTokens,
                    'topP' => 0.95,
                    'topK' => 40,
                ],
            ]);

            if ($response->failed()) {
                $errorBody = $response->body();
                Log::error('Gemini Flash API HTTP error', [
                    'status' => $response->status(),
                    'body' => substr($errorBody, 0, 500),
                    'attempt' => $attempt,
                ]);
                
                return [
                    'success' => false,
                    'error' => 'Gemini Flash API failed: ' . $errorBody,
                ];
            }

            $data = $response->json();
            $generatedText = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

            if (!$generatedText) {
                return [
                    'success' => false,
                    'error' => 'No content generated',
                ];
            }

            return [
                'success' => true,
                'content' => $generatedText,
                'tokens_used' => $data['usageMetadata']['totalTokenCount'] ?? 0,
                'input_tokens' => $data['usageMetadata']['promptTokenCount'] ?? 0,
                'output_tokens' => $data['usageMetadata']['candidatesTokenCount'] ?? 0,
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Extract individual test methods from generated code blob
     * 
     * @param string $code Test code (may contain multiple methods)
     * @param string $functionName Source function being tested
     * @return array Array of individual methods with metadata
     */
    protected function extractIndividualMethods(string $code, string $functionName): array
    {
        $methods = [];
        $lines = explode("\n", $code);
        $currentMethod = [];
        $currentMethodName = null;
        $braceCount = 0;
        $inMethod = false;
        
        foreach ($lines as $lineNum => $line) {
            // Detect test method start
            if (preg_match('/^\s*(?:public\s+)?function\s+(test\w+)\s*\(/i', $line, $matches)) {
                // Save previous method if exists
                if ($inMethod && !empty($currentMethod)) {
                    $methods[] = [
                        'function_name' => $functionName,
                        'method_name' => $currentMethodName,
                        'method_code' => implode("\n", $currentMethod),
                        'line_start' => $lineNum - count($currentMethod) + 1,
                        'line_end' => $lineNum,
                    ];
                }
                
                // Start new method
                $currentMethodName = $matches[1];
                $currentMethod = [$line];
                $braceCount = substr_count($line, '{') - substr_count($line, '}');
                $inMethod = true;
                continue;
            }
            
            if ($inMethod) {
                $currentMethod[] = $line;
                $braceCount += substr_count($line, '{') - substr_count($line, '}');
                
                // Method complete when braces balance
                if ($braceCount === 0 && count($currentMethod) > 1) {
                    $methods[] = [
                        'function_name' => $functionName,
                        'method_name' => $currentMethodName,
                        'method_code' => implode("\n", $currentMethod),
                        'line_start' => $lineNum - count($currentMethod) + 1,
                        'line_end' => $lineNum,
                    ];
                    $currentMethod = [];
                    $currentMethodName = null;
                    $inMethod = false;
                }
            }
        }
        
        // Handle last method if incomplete
        if ($inMethod && !empty($currentMethod)) {
            $methods[] = [
                'function_name' => $functionName,
                'method_name' => $currentMethodName,
                'method_code' => implode("\n", $currentMethod),
                'line_start' => count($lines) - count($currentMethod),
                'line_end' => count($lines) - 1,
            ];
        }
        
        return $methods;
    }
    
    /**
     * Extract PHP code from markdown response
     * Intelligently removes markdown, class wrappers, and extracts only test methods
     */
    protected function extractCodeFromResponse(string $content): string
    {
        $content = trim($content);
        
        // Remove markdown code fences (```php ... ``` or ``` ... ```)
        if (preg_match('/```(?:php)?\\s*([\\s\\S]*?)```/i', $content, $matches)) {
            $content = trim($matches[1]);
        } else {
            // Try line-by-line fence removal
            $lines = explode("\n", $content);
            if (count($lines) > 2 && str_starts_with(trim($lines[0]), '```')) {
                array_shift($lines);
                if (str_contains(trim($lines[count($lines) - 1]), '```')) {
                    array_pop($lines);
                }
                $content = implode("\n", $lines);
            }
        }
        
        // Remove <?php tags
        $content = preg_replace('/^<\\?php\\s*/mi', '', $content);
        
        // Remove namespace declarations
        $content = preg_replace('/^namespace\\s+[^;]+;\\s*/m', '', $content);
        
        // Remove use statements
        $content = preg_replace('/^use\\s+[^;]+;\\s*/m', '', $content);
        
        // AGGRESSIVE EXTRACTION: Extract ALL test methods regardless of class wrappers
        // This handles cases where Gemini returns multiple classes or nested structures
        $extractedMethods = [];
        $lines = explode("\n", $content);
        $currentMethod = [];
        $braceCount = 0;
        $inMethod = false;
        
        foreach ($lines as $line) {
            // Skip class declarations completely
            if (preg_match('/^\\s*class\\s+\\w+/i', $line)) {
                continue;
            }
            
            // Skip property declarations
            if (preg_match('/^\\s*(?:private|protected|public)\\s+(?:static\\s+)?\\$/i', $line)) {
                continue;
            }
            
            // Skip setUp, tearDown, and other non-test methods
            if (preg_match('/^\\s*(?:protected|public)\\s+function\\s+(?:setUp|tearDown|set)/i', $line) && 
                !preg_match('/^\\s*(?:protected|public)\\s+function\\s+test/i', $line)) {
                continue;
            }
            
            // Detect test method start (public function test... or protected function test...)
            if (preg_match('/^\\s*(?:public|protected)\\s+function\\s+test/i', $line)) {
                // Save previous method if exists
                if ($inMethod && !empty($currentMethod)) {
                    $extractedMethods[] = implode("\n", $currentMethod);
                }
                
                $inMethod = true;
                $currentMethod = [$line];
                $braceCount = substr_count($line, '{') - substr_count($line, '}');
                continue;
            }
            
            if ($inMethod) {
                // Skip closing braces that belong to class, not method
                if (trim($line) === '}' && $braceCount === 0) {
                    // This is likely a class closing brace, save method and reset
                    if (!empty($currentMethod)) {
                        $extractedMethods[] = implode("\n", $currentMethod);
                    }
                    $currentMethod = [];
                    $inMethod = false;
                    continue;
                }
                
                $currentMethod[] = $line;
                $braceCount += substr_count($line, '{') - substr_count($line, '}');
                
                // Method complete when braces balance
                if ($braceCount === 0 && count($currentMethod) > 1) {
                    $extractedMethods[] = implode("\n", $currentMethod);
                    $currentMethod = [];
                    $inMethod = false;
                }
            }
        }
        
        // Save last method if incomplete
        if ($inMethod && !empty($currentMethod)) {
            $extractedMethods[] = implode("\n", $currentMethod);
        }
        
        // If we extracted methods, use them; otherwise return cleaned content
        if (!empty($extractedMethods)) {
            return implode("\n\n", $extractedMethods);
        }
        
        return trim($content);
    }

    /**
     * Check if error is retryable (rate limits, timeouts, etc.)
     */
    protected function isRetryableError(string $error): bool
    {
        $retryablePatterns = [
            'quota',
            'rate limit',
            'timeout',
            '429',
            '503',
            '502',
            'resource exhausted',
        ];
        
        $errorLower = strtolower($error);
        
        foreach ($retryablePatterns as $pattern) {
            if (str_contains($errorLower, $pattern)) {
                return true;
            }
        }
        
        return false;
    }

    /**
     * Calculate exponential backoff delay
     */
    protected function calculateBackoff(int $attempt): int
    {
        // Base delay: 100ms
        // Exponential: 100ms, 200ms, 400ms, 800ms, etc.
        // Max: 10 seconds
        $baseDelay = 100;
        $maxDelay = 10000;
        
        $delay = $baseDelay * pow(2, $attempt - 1);
        
        return min($delay, $maxDelay);
    }
    
    /**
     * Find function data (signature and body) from context
     */
    protected function findFunctionData(string $functionName, array $classContext): ?array
    {
        $allFunctions = $classContext['all_functions'] ?? [];
        
        foreach ($allFunctions as $function) {
            if ($function['name'] === $functionName) {
                return [
                    'signature' => $function['signature'] ?? '',
                    'body' => $function['body'] ?? '',
                    'visibility' => $function['visibility'] ?? 'public',
                    'docblock' => $function['docblock'] ?? '',
                ];
            }
        }
        
        return null;
    }

    /**
     * Calculate estimated tokens for prompt
     */
    protected function estimateTokens(string $prompt): int
    {
        // Rough estimate: 1 token ≈ 4 characters
        return (int) (strlen($prompt) / 4);
    }

    /**
     * Check if API is configured
     */
    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }
}
