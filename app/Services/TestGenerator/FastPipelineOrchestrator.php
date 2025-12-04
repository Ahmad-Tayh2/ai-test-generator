<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Fast Pipeline Orchestrator
 * 
 * Orchestrates the entire fast test generation pipeline (Phases 1-6):
 * 1. Parse code locally (UniversalCodeParser)
 * 2. Generate test paths (TestPathAnalyzer)
 * 3. Generate tests in parallel (ParallelTestGenerator)
 * 4. Validate tests (TestValidator)
 * 5. Assemble final test file (TestAssembler)
 * 6. Save to disk
 * 
 * This is the main entry point for the fast pipeline.
 */
class FastPipelineOrchestrator
{
    protected UniversalCodeParser $parser;
    protected TestPathAnalyzer $pathAnalyzer;
    protected ParallelTestGenerator $generator;
    protected TestValidator $validator;
    protected TestAssembler $assembler;
    protected ParseCache $cache;
    protected UnifiedTestContext $contextBuilder;
    protected ?QwenValidator $qwenValidator;

    public function __construct(
        UniversalCodeParser $parser,
        TestPathAnalyzer $pathAnalyzer,
        ParallelTestGenerator $generator,
        TestValidator $validator,
        TestAssembler $assembler,
        ParseCache $cache,
        UnifiedTestContext $contextBuilder,
        ?QwenValidator $qwenValidator = null
    ) {
        $this->parser = $parser;
        $this->pathAnalyzer = $pathAnalyzer;
        $this->generator = $generator;
        $this->validator = $validator;
        $this->assembler = $assembler;
        $this->cache = $cache;
        $this->contextBuilder = $contextBuilder;
        $this->qwenValidator = $qwenValidator;
    }

    /**
     * Execute full pipeline
     * 
     * @param string $code Source code to generate tests for
     * @param string $language Programming language (php, js, ts)
     * @param string $framework Testing framework (phpunit, pest, jest, etc.)
     * @return array Pipeline result with test code and metrics
     */
    public function execute(string $code, string $language, string $framework = 'phpunit'): array
    {
        $startTime = microtime(true);
        $metrics = [];
        
        Log::info('Fast pipeline started', [
            'language' => $language,
            'framework' => $framework,
            'code_size' => strlen($code),
        ]);

        try {
            // PHASE 1-2: Parse Code (with caching)
            $parseStart = microtime(true);
            
            // Try cache first
            $cached = $this->cache->getParseResult($code, $language);
            
            if ($cached) {
                $parseResult = $cached['parse_result'];
                $functions = $cached['functions'];
                $classInfo = $cached['class_info'];
                $metrics['parse_time_ms'] = round((microtime(true) - $parseStart) * 1000, 2);
                $metrics['cache_hit'] = true;
                
                Log::info('Using cached parse result', [
                    'functions_found' => count($functions),
                    'time_ms' => $metrics['parse_time_ms'],
                ]);
            } else {
                // Parse fresh
                $parseResult = $this->parser->parse($code, $language);
                $functions = $this->parser->extractFunctions($parseResult);
                $classInfo = $this->parser->extractClassInfo($parseResult);
                $metrics['parse_time_ms'] = round((microtime(true) - $parseStart) * 1000, 2);
                $metrics['cache_hit'] = false;
                
                // Cache the result
                $this->cache->setParseResult($code, $language, [
                    'parse_result' => $parseResult,
                    'functions' => $functions,
                    'class_info' => $classInfo,
                ]);
                
                Log::info('Parsing complete', [
                    'functions_found' => count($functions),
                    'class' => $classInfo['full_name'] ?? 'N/A',
                    'time_ms' => $metrics['parse_time_ms'],
                ]);
            }
            
            // BUILD UNIFIED CONTEXT (sent to EVERY batch for consistency)
            $contextStart = microtime(true);
            $unifiedContext = $this->contextBuilder->buildContext($code, $language);
            $metrics['context_build_time_ms'] = round((microtime(true) - $contextStart) * 1000, 2);
            
            Log::info('Unified context built', [
                'imports' => count($unifiedContext['imports']),
                'functions' => count($unifiedContext['all_functions']),
                'complexity' => $unifiedContext['file_overview']['complexity_summary'],
                'time_ms' => $metrics['context_build_time_ms'],
            ]);

            // PHASE 3: Generate Test Paths (with caching)
            $pathStart = microtime(true);
            
            // Try cache first
            $cachedPaths = $this->cache->getTestPaths($code, $language);
            
            if ($cachedPaths) {
                $allTestPaths = $cachedPaths;
                $metrics['path_analysis_time_ms'] = round((microtime(true) - $pathStart) * 1000, 2);
                $metrics['path_cache_hit'] = true;
            } else {
                // Generate fresh
                $allTestPaths = $this->pathAnalyzer->analyzeFunctions($functions, $parseResult);
                $metrics['path_analysis_time_ms'] = round((microtime(true) - $pathStart) * 1000, 2);
                $metrics['path_cache_hit'] = false;
                
                // Cache the result
                $this->cache->setTestPaths($code, $language, $allTestPaths);
            }
            
            $metrics['total_scenarios'] = array_sum(array_column($allTestPaths, 'estimated_test_count'));
            
            Log::info('Test path analysis complete', [
                'scenarios_generated' => $metrics['total_scenarios'],
                'time_ms' => $metrics['path_analysis_time_ms'],
                'cached' => $metrics['path_cache_hit'],
            ]);

            // PHASE 4: Parallel Test Generation (WITH UNIFIED CONTEXT)
            $genStart = microtime(true);
            $generatedTests = $this->generator->generateInParallel($allTestPaths, $unifiedContext, $framework);
            $metrics['generation_time_ms'] = round((microtime(true) - $genStart) * 1000, 2);
            $metrics['tests_generated'] = count(array_filter($generatedTests, fn($t) => $t['success']));
            $metrics['generation_failures'] = count(array_filter($generatedTests, fn($t) => !$t['success']));
            $metrics['total_tokens'] = array_sum(array_column($generatedTests, 'tokens_used'));
            
            Log::info('Test generation complete', [
                'success' => $metrics['tests_generated'],
                'failures' => $metrics['generation_failures'],
                'tokens' => $metrics['total_tokens'],
                'time_ms' => $metrics['generation_time_ms'],
            ]);

            // Check if we have any tests to validate
            if (empty($generatedTests)) {
                throw new \Exception("No tests were successfully generated. All {$metrics['generation_failures']} generations failed.");
            }

            // PHASE 5: Validation (METHOD-LEVEL)
            $validStart = microtime(true);
            
            // Flatten all individual methods for validation
            $allMethods = [];
            $methodIndex = 0;
            foreach ($generatedTests as $test) {
                if ($test['success'] && isset($test['methods'])) {
                    foreach ($test['methods'] as $method) {
                        $allMethods[$methodIndex] = [
                            'function_name' => $method['function_name'],
                            'method_name' => $method['method_name'],
                            'method_code' => $method['method_code'],
                            'source_test_index' => count($allMethods),
                        ];
                        $methodIndex++;
                    }
                }
            }
            
            // Validate each method individually
            $validationResults = [];
            foreach ($allMethods as $idx => $method) {
                $validationResults[$idx] = $this->validator->validate($method['method_code'], $framework);
                $validationResults[$idx]['function_name'] = $method['function_name'];
                $validationResults[$idx]['method_name'] = $method['method_name'];
            }
            
            $metrics['validation_time_ms'] = round((microtime(true) - $validStart) * 1000, 2);
            $metrics['tests_valid'] = count(array_filter($validationResults, fn($r) => $r['valid']));
            $metrics['tests_invalid'] = count(array_filter($validationResults, fn($r) => !$r['valid']));
            $metrics['total_methods_extracted'] = count($allMethods);
            
            Log::info('Validation complete (method-level)', [
                'total_methods' => count($allMethods),
                'valid' => $metrics['tests_valid'],
                'invalid' => $metrics['tests_invalid'],
                'success_rate' => round(($metrics['tests_valid'] / max(count($allMethods), 1)) * 100, 1) . '%',
                'time_ms' => $metrics['validation_time_ms'],
            ]);

            // Filter: Keep only VALID methods
            $validMethods = [];
            foreach ($allMethods as $idx => $method) {
                if ($validationResults[$idx]['valid']) {
                    $validMethods[] = $method;
                } else {
                    Log::warning('Excluding invalid method', [
                        'method_name' => $method['method_name'],
                        'function' => $method['function_name'],
                        'errors' => $validationResults[$idx]['errors'] ?? [],
                    ]);
                }
            }

            if (empty($validMethods)) {
                throw new \Exception("No valid methods after validation. All {$metrics['tests_invalid']} methods failed validation.");
            }

            Log::info('Filtered methods for assembly', [
                'valid_methods' => count($validMethods),
                'excluded' => count($allMethods) - count($validMethods),
                'retention_rate' => round((count($validMethods) / max(count($allMethods), 1)) * 100, 1) . '%',
            ]);

            // PHASE 6: Assembly (WITH UNIFIED CONTEXT for imports)
            $assemblyStart = microtime(true);
            
            // DEBUGGING: Save raw LLM responses to file for comparison
            $this->saveRawLLMResponses($generatedTests, $validMethods, $assembledCodeBefore ?? '');
            
            $assembledCode = $this->assembler->assembleFromMethods($validMethods, $unifiedContext, $framework);
            $assembledCode = $this->assembler->format($assembledCode);
            $metrics['assembly_time_ms'] = round((microtime(true) - $assemblyStart) * 1000, 2);
            
            // DEBUGGING: Save final output for comparison
            $this->saveFinalOutput($assembledCode, $unifiedContext);
            
            // NEW: Qwen validation and fix loop
            if ($this->qwenValidator && config('testgen.enable_qwen_validation', false)) {
                $qwenStart = microtime(true);
                $assembledCode = $this->validateAndFix($assembledCode, $unifiedContext, $metrics);
                $metrics['qwen_validation_time_ms'] = round((microtime(true) - $qwenStart) * 1000, 2);
            }
            
            // Final validation
            $finalValidation = $this->assembler->quickValidate($assembledCode);
            
            Log::info('Assembly complete', [
                'final_size' => strlen($assembledCode),
                'valid' => $finalValidation['valid'],
                'time_ms' => $metrics['assembly_time_ms'],
                'qwen_validation_ms' => $metrics['qwen_validation_time_ms'] ?? 0,
            ]);

            // Calculate total time
            $metrics['total_time_ms'] = round((microtime(true) - $startTime) * 1000, 2);
            $metrics['total_time_sec'] = round($metrics['total_time_ms'] / 1000, 2);

            return [
                'success' => true,
                'test_code' => $assembledCode,
                'test_file_path' => $this->assembler->getTestFilePath($classInfo, $framework),
                'metrics' => $metrics,
                'class_info' => $classInfo,
                'validation' => $finalValidation,
                'generated_tests_count' => $metrics['tests_generated'],
                'validation_results' => $validationResults,
            ];

        } catch (\Exception $e) {
            Log::error('Fast pipeline failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'metrics' => $metrics,
            ];
        }
    }

    /**
     * Execute pipeline and save to file
     * 
     * @param string $code Source code
     * @param string $language Programming language
     * @param string $framework Testing framework
     * @param string|null $outputPath Optional custom output path
     * @return array Result with file path
     */
    public function executeAndSave(string $code, string $language, string $framework = 'phpunit', ?string $outputPath = null): array
    {
        $result = $this->execute($code, $language, $framework);
        
        if (!$result['success']) {
            return $result;
        }

        // Determine output path
        $filePath = $outputPath ?? $result['test_file_path'];
        
        // Ensure directory exists
        $directory = dirname($filePath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        // Save file
        file_put_contents($filePath, $result['test_code']);
        
        Log::info('Test file saved', [
            'path' => $filePath,
            'size' => filesize($filePath),
        ]);

        $result['saved_to'] = $filePath;
        return $result;
    }

    /**
     * Get performance summary
     */
    public function getPerformanceSummary(array $metrics): string
    {
        $summary = "Performance Summary:\n";
        $summary .= "  Total Time: {$metrics['total_time_ms']}ms ({$metrics['total_time_sec']}s)\n";
        $summary .= "  - Parsing: {$metrics['parse_time_ms']}ms\n";
        $summary .= "  - Path Analysis: {$metrics['path_analysis_time_ms']}ms\n";
        $summary .= "  - Generation: {$metrics['generation_time_ms']}ms\n";
        $summary .= "  - Validation: {$metrics['validation_time_ms']}ms\n";
        $summary .= "  - Assembly: {$metrics['assembly_time_ms']}ms\n";
        $summary .= "\n";
        $summary .= "  Tests Generated: {$metrics['tests_generated']}\n";
        $summary .= "  Tests Valid: {$metrics['tests_valid']}\n";
        $summary .= "  Total Tokens: {$metrics['total_tokens']}\n";
        
        return $summary;
    }

    /**
     * Check if pipeline is ready to run
     */
    public function isReady(): array
    {
        $checks = [
            'gemini_configured' => $this->generator->isConfigured(),
        ];
        
        $allReady = !in_array(false, $checks, true);
        
        return [
            'ready' => $allReady,
            'checks' => $checks,
        ];
    }
    
    /**
     * Save raw LLM responses for debugging/comparison
     */
    protected function saveRawLLMResponses(array $generatedTests, array $validMethods, string $before): void
    {
        $debugDir = storage_path('app/debug/llm_responses');
        if (!file_exists($debugDir)) {
            mkdir($debugDir, 0755, true);
        }
        
        $timestamp = now()->format('Y-m-d_His');
        $filePath = "{$debugDir}/raw_llm_{$timestamp}.txt";
        
        $content = "=== RAW LLM RESPONSES (Sequential Order) ===\n";
        $content .= "Generated at: " . now()->toDateTimeString() . "\n";
        $content .= "Total responses: " . count($generatedTests) . "\n";
        $content .= str_repeat("=", 80) . "\n\n";
        
        foreach ($generatedTests as $index => $test) {
            if (!$test['success']) {
                continue;
            }
            
            $content .= "--- Response #" . ($index + 1) . " ---\n";
            $content .= "Function: {$test['function_name']}\n";
            $content .= "Methods extracted: " . ($test['method_count'] ?? 'N/A') . "\n";
            $content .= "Tokens used: " . ($test['tokens_used'] ?? 0) . "\n";
            $content .= str_repeat("-", 80) . "\n";
            $content .= $test['test_code'] . "\n";
            $content .= str_repeat("=", 80) . "\n\n";
        }
        
        $content .= "\n\n=== VALID METHODS AFTER VALIDATION ===\n";
        $content .= "Total valid methods: " . count($validMethods) . "\n";
        $content .= str_repeat("=", 80) . "\n\n";
        
        foreach ($validMethods as $index => $method) {
            $content .= "--- Method #" . ($index + 1) . " ---\n";
            $content .= "Function: {$method['function_name']}\n";
            $content .= "Method name: {$method['method_name']}\n";
            $content .= str_repeat("-", 80) . "\n";
            $content .= $method['method_code'] . "\n";
            $content .= str_repeat("=", 80) . "\n\n";
        }
        
        file_put_contents($filePath, $content);
        
        Log::info('Saved raw LLM responses for debugging', [
            'file' => $filePath,
            'total_responses' => count($generatedTests),
            'valid_methods' => count($validMethods),
        ]);
    }
    
    /**
     * Save final assembled output for comparison
     */
    protected function saveFinalOutput(string $assembledCode, array $context): void
    {
        $debugDir = storage_path('app/debug/llm_responses');
        if (!file_exists($debugDir)) {
            mkdir($debugDir, 0755, true);
        }
        
        $timestamp = now()->format('Y-m-d_His');
        $filePath = "{$debugDir}/final_output_{$timestamp}.php";
        
        file_put_contents($filePath, $assembledCode);
        
        Log::info('Saved final assembled output', [
            'file' => $filePath,
            'size' => strlen($assembledCode),
            'class_name' => $context['class_info']['name'] ?? 'Unknown',
        ]);
    }
    
    /**
     * Validate assembled test with Qwen and apply fixes
     * Max 2 attempts to fix issues
     */
    protected function validateAndFix(string $testCode, array $context, array &$metrics): string
    {
        $maxAttempts = 2;
        $metrics['qwen_issues_found'] = 0;
        $metrics['qwen_fixes_applied'] = 0;
        
        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            Log::info("Qwen validation attempt {$attempt}/{$maxAttempts}");
            
            $issues = $this->qwenValidator->validate($testCode, $context);
            
            if (empty($issues)) {
                Log::info("Qwen validation passed on attempt {$attempt}");
                $metrics['qwen_attempts'] = $attempt;
                return $testCode;
            }
            
            Log::info("Qwen found issues", [
                'attempt' => $attempt,
                'issues' => count($issues),
                'types' => array_count_values(array_column($issues, 'type')),
            ]);
            
            $metrics['qwen_issues_found'] += count($issues);
            
            // Apply quick fixes
            $beforeFix = $testCode;
            $testCode = $this->applyQuickFixes($testCode, $issues, $context);
            
            if ($testCode !== $beforeFix) {
                $metrics['qwen_fixes_applied']++;
            }
        }
        
        // After max attempts, return best effort
        Log::warning("Qwen validation completed after {$maxAttempts} attempts, some issues may remain");
        $metrics['qwen_attempts'] = $maxAttempts;
        
        return $testCode;
    }
    
    /**
     * Apply quick fixes for common issues
     */
    protected function applyQuickFixes(string $code, array $issues, array $context): string
    {
        foreach ($issues as $issue) {
            $type = $issue['type'] ?? null;
            
            switch ($type) {
                case 'missing_import':
                    $className = $issue['class'] ?? null;
                    if ($className) {
                        $code = $this->addMissingImport($code, $className, $context);
                    }
                    break;
                    
                case 'wrong_namespace':
                    $code = $this->fixNamespace($code, $context);
                    break;
                    
                case 'syntax_error':
                    $code = $this->fixCommonSyntax($code, $issue);
                    break;
            }
        }
        
        return $code;
    }
    
    /**
     * Add missing import statement
     */
    protected function addMissingImport(string $code, string $className, array $context): string
    {
        // Check if already imported
        if (preg_match('/use\s+.*' . preg_quote($className, '/') . '\s*;/', $code)) {
            return $code; // Already imported
        }
        
        // Determine full class name
        $fullClassName = $this->resolveFullClassName($className, $context);
        
        // Find the last import statement
        if (preg_match('/^(namespace\s+[^;]+;\s*\n)(.*)$/s', $code, $matches)) {
            $namespace = $matches[1];
            $rest = $matches[2];
            
            // Find existing imports
            if (preg_match('/((?:use\s+[^;]+;\s*\n)+)/s', $rest, $importMatches)) {
                // Add after existing imports
                $imports = $importMatches[1];
                $newImport = "use {$fullClassName};\n";
                
                // Check if already exists
                if (!str_contains($imports, $newImport)) {
                    $imports .= $newImport;
                }
                
                $rest = str_replace($importMatches[1], $imports, $rest);
                $code = $namespace . $rest;
            } else {
                // No existing imports, add after namespace
                $code = $namespace . "\nuse {$fullClassName};\n" . $rest;
            }
        }
        
        Log::info("Added missing import: {$fullClassName}");
        
        return $code;
    }
    
    /**
     * Resolve full class name from short name
     */
    protected function resolveFullClassName(string $className, array $context): string
    {
        // Built-in exceptions
        $builtInExceptions = [
            'Exception', 'TypeError', 'ValueError', 'InvalidArgumentException',
            'LogicException', 'RuntimeException', 'DomainException',
        ];
        
        if (in_array($className, $builtInExceptions)) {
            return '\\' . $className;
        }
        
        // Check context imports for this class
        foreach ($context['imports'] ?? [] as $import) {
            if (str_ends_with($import, '\\' . $className) || $import === $className) {
                return $import;
            }
        }
        
        // Check if it's the class under test
        if ($className === ($context['class_info']['name'] ?? null)) {
            return $context['class_info']['full_name'] ?? $className;
        }
        
        // Default: assume it's in the same namespace as source
        $namespace = $context['class_info']['namespace'] ?? 'App';
        return $namespace . '\\' . $className;
    }
    
    /**
     * Fix namespace if incorrect
     */
    protected function fixNamespace(string $code, array $context): string
    {
        // Expected test namespace
        $expectedNamespace = 'Tests\\Unit';
        
        // Replace incorrect namespace
        $code = preg_replace(
            '/^namespace\s+[^;]+;/m',
            "namespace {$expectedNamespace};",
            $code,
            1
        );
        
        Log::info("Fixed namespace to: {$expectedNamespace}");
        
        return $code;
    }
    
    /**
     * Fix common syntax errors
     */
    protected function fixCommonSyntax(string $code, array $issue): string
    {
        $description = $issue['description'] ?? '';
        
        // Missing semicolons
        if (str_contains($description, 'semicolon')) {
            // This is complex, skip for now
            Log::info("Syntax error detected but auto-fix skipped", ['issue' => $description]);
        }
        
        return $code;
    }
}
