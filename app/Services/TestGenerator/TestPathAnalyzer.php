<?php

namespace App\Services\TestGenerator;

use PhpParser\Node;
use PhpParser\NodeTraverser;

/**
 * Test Path Analyzer
 * 
 * Analyzes function AST to generate test scenarios locally (NO LLM).
 * Uses static analysis to detect:
 * - Branching scenarios (if/else)
 * - Loop scenarios (foreach, while)
 * - Exception scenarios (try/catch, throws)
 * - Early return scenarios
 * - Required mocks
 * - Test data generation
 * 
 * This is the CORE of our fast pipeline - zero LLM calls for path detection.
 */
class TestPathAnalyzer
{
    /**
     * Analyze function and generate test scenarios
     * 
     * @param array $functionData Function metadata from PhpAstParser
     * @param array $classContext Class metadata from PhpAstParser
     * @return array Test scenarios and metadata
     */
    public function analyzeFunction(array $functionData, array $classContext): array
    {
        // Skip protected/private methods
        if (isset($functionData['visibility']) && $functionData['visibility'] !== 'public') {
            return [
                'function_name' => $functionData['name'],
                'full_name' => $functionData['full_name'],
                'scenarios' => [],
                'mocks_needed' => [],
                'setup_requirements' => [],
                'complexity_score' => 0,
                'estimated_test_count' => 0,
                'skip_reason' => "Cannot test {$functionData['visibility']} method",
            ];
        }
        
        $scenarios = [];
        
        // Always add happy path
        $scenarios[] = $this->generateHappyPath($functionData, $classContext);
        
        // SKIP TypeError tests - PHP handles type validation automatically
        // Only test business logic exceptions
        if (!empty($functionData['throws'])) {
            $scenarios = array_merge(
                $scenarios,
                $this->detectExceptionScenarios($functionData, $classContext)
            );
        }
        
        // Only detect complexity scenarios for complex functions (complexity > 5)
        if ($functionData['complexity'] > 5) {
            $scenarios = array_merge(
                $scenarios,
                $this->detectComplexityScenarios($functionData, $classContext)
            );
        }
        
        // Detect edge cases for nullable/optional parameters (not type errors)
        $scenarios = array_merge(
            $scenarios,
            $this->detectEdgeCaseScenarios($functionData, $classContext)
        );
        
        // Limit scenarios to most critical (max 5 per function for 80% coverage)
        $scenarios = $this->prioritizeScenarios($scenarios, 5);
        
        return [
            'function_name' => $functionData['name'],
            'full_name' => $functionData['full_name'],
            'scenarios' => $scenarios,
            'mocks_needed' => $this->detectMocksNeeded($functionData, $classContext),
            'setup_requirements' => $this->detectSetupRequirements($functionData, $classContext),
            'complexity_score' => $this->calculateTestComplexity($scenarios),
            'estimated_test_count' => count($scenarios),
        ];
    }
    
    /**
     * Prioritize scenarios to focus on critical paths
     * Target: 80% coverage with minimal tests
     */
    protected function prioritizeScenarios(array $scenarios, int $maxScenarios = 5): array
    {
        // Sort by priority (lower number = higher priority)
        usort($scenarios, function($a, $b) {
            $priorityA = $a['priority'] ?? 3;
            $priorityB = $b['priority'] ?? 3;
            return $priorityA <=> $priorityB;
        });
        
        // Take top N scenarios
        return array_slice($scenarios, 0, $maxScenarios);
    }

    /**
     * Generate happy path scenario
     */
    protected function generateHappyPath(array $functionData, array $classContext): array
    {
        $testData = $this->generateTestData($functionData['params']);
        
        return [
            'type' => 'happy_path',
            'priority' => 1,
            'description' => "Successfully executes {$functionData['name']} with valid data",
            'test_data' => $testData,
            'expected_outcome' => $this->predictOutcome($functionData),
            'assertions' => $this->suggestAssertions($functionData, 'success'),
            'setup_code' => $this->generateSetupCode($functionData, $classContext),
        ];
    }

    /**
     * Detect edge case scenarios (not type errors)
     * Focus on business logic edge cases: nulls, empty arrays, boundary values
     */
    protected function detectEdgeCaseScenarios(array $functionData, array $classContext): array
    {
        $scenarios = [];
        
        foreach ($functionData['params'] as $param) {
            // Nullable type (e.g., ?string) - test null handling
            if ($param['type'] && str_starts_with($param['type'], '?')) {
                $scenarios[] = [
                    'type' => 'null_case',
                    'priority' => 3,
                    'description' => "Handles null {$param['name']} gracefully",
                    'test_data' => $this->generateInvalidTestData($functionData['params'], $param['name'], null),
                    'expected_outcome' => 'Graceful null handling',
                    'assertions' => $this->suggestAssertions($functionData, 'null_case'),
                ];
            }
            
            // Array parameter - test empty array
            if ($param['type'] === 'array') {
                $scenarios[] = [
                    'type' => 'edge_case',
                    'priority' => 3,
                    'description' => "Handles empty {$param['name']} array",
                    'test_data' => $this->generateInvalidTestData($functionData['params'], $param['name'], []),
                    'expected_outcome' => 'Handles empty array gracefully',
                    'assertions' => $this->suggestAssertions($functionData, 'edge_case'),
                ];
            }
        }
        
        return $scenarios;
    }

    /**
     * Detect validation error scenarios
     * REMOVED - We don't test TypeError anymore, PHP handles it
     */
    protected function detectValidationScenarios(array $functionData, array $classContext): array
    {
        // Removed: TypeError tests are redundant
        return [];
    }

    /**
     * Detect exception scenarios
     */
    protected function detectExceptionScenarios(array $functionData, array $classContext): array
    {
        $scenarios = [];
        
        foreach ($functionData['throws'] as $exception) {
            $scenarios[] = [
                'type' => 'exception',
                'priority' => 2,
                'description' => "Throws {$exception} when appropriate condition is met",
                'test_data' => $this->generateTestData($functionData['params']),
                'expected_outcome' => "{$exception} thrown",
                'assertions' => ['expectException' => $exception],
            ];
        }
        
        return $scenarios;
    }

    /**
     * Detect scenarios from complexity (multiple branches)
     * Only for complex functions (complexity > 5)
     */
    protected function detectComplexityScenarios(array $functionData, array $classContext): array
    {
        $scenarios = [];
        
        // Only add edge cases for truly complex functions
        if ($functionData['complexity'] > 8) {
            $scenarios[] = [
                'type' => 'edge_case',
                'priority' => 2,
                'description' => "Handles edge case with boundary values",
                'test_data' => $this->generateBoundaryTestData($functionData['params']),
                'expected_outcome' => 'Graceful handling',
                'assertions' => $this->suggestAssertions($functionData, 'edge_case'),
            ];
        }
        
        // Add conditional branch test for moderately complex functions
        if ($functionData['complexity'] >= 6) {
            $scenarios[] = [
                'type' => 'conditional',
                'priority' => 2,
                'description' => "Tests conditional logic branches",
                'test_data' => $this->generateConditionalTestData($functionData['params']),
                'expected_outcome' => 'Correct branch taken',
                'assertions' => $this->suggestAssertions($functionData, 'conditional'),
            ];
        }
        
        return $scenarios;
    }

    /**
     * Detect nullable parameter scenarios
     * REMOVED - Moved to detectEdgeCaseScenarios
     */
    protected function detectNullableScenarios(array $functionData, array $classContext): array
    {
        // Removed: Merged into detectEdgeCaseScenarios
        return [];
    }

    /**
     * Detect required mocks from dependencies
     */
    protected function detectMocksNeeded(array $functionData, array $classContext): array
    {
        $mocks = [];
        
        // Check method calls (e.g., $this->userRepository->save())
        foreach ($functionData['calls'] as $call) {
            // Extract class and method from call string
            if (str_contains($call, '::')) {
                [$class, $method] = explode('::', $call, 2);
                $mocks[] = [
                    'class' => $class,
                    'method' => $method,
                    'type' => 'static',
                ];
            } else {
                // Instance method call
                $mocks[] = [
                    'class' => 'Unknown', // Will be enriched by Ollama
                    'method' => $call,
                    'type' => 'instance',
                ];
            }
        }
        
        // Check constructor dependencies
        if (!empty($classContext['injected_dependencies'])) {
            foreach ($classContext['injected_dependencies'] as $dep) {
                $mocks[] = [
                    'class' => $dep,
                    'method' => '*', // All methods
                    'type' => 'injected',
                ];
            }
        }
        
        return array_values(array_unique($mocks, SORT_REGULAR));
    }

    /**
     * Detect setup requirements (database, factories, etc.)
     */
    protected function detectSetupRequirements(array $functionData, array $classContext): array
    {
        $requirements = [
            'database' => false,
            'factories' => [],
            'traits' => [],
            'seeders' => [],
        ];
        
        // Check dependencies
        $deps = $classContext['dependencies'] ?? [];
        
        if ($deps['database'] ?? false) {
            $requirements['database'] = true;
            $requirements['traits'][] = 'RefreshDatabase';
        }
        
        if ($deps['cache'] ?? false) {
            $requirements['traits'][] = 'WithFaker';
        }
        
        if ($deps['queue'] ?? false) {
            $requirements['traits'][] = 'WithoutEvents';
        }
        
        // Detect factories from class name
        if ($classContext['name'] ?? false) {
            $className = $classContext['name'];
            if (str_contains($className, 'Controller')) {
                // Controllers likely use models
                $modelName = str_replace('Controller', '', $className);
                if ($modelName && $modelName !== $className) {
                    $requirements['factories'][] = $modelName;
                }
            }
        }
        
        return $requirements;
    }

    /**
     * Generate test data based on parameter types
     */
    protected function generateTestData(array $params): array
    {
        $testData = [];
        
        foreach ($params as $param) {
            $testData[$param['name']] = $this->generateValueForType($param['type'] ?? 'mixed');
        }
        
        return $testData;
    }

    /**
     * Generate invalid test data for validation testing
     */
    protected function generateInvalidTestData(array $params, string $excludeParam, $invalidValue): array
    {
        $testData = [];
        
        foreach ($params as $param) {
            if ($param['name'] === $excludeParam) {
                $testData[$param['name']] = $invalidValue;
            } else {
                $testData[$param['name']] = $this->generateValueForType($param['type'] ?? 'mixed');
            }
        }
        
        return $testData;
    }

    /**
     * Generate boundary test data (edge cases)
     */
    protected function generateBoundaryTestData(array $params): array
    {
        $testData = [];
        
        foreach ($params as $param) {
            $type = $param['type'] ?? 'mixed';
            
            $testData[$param['name']] = match ($type) {
                'int', 'integer' => 0, // Boundary: zero
                'float', 'double' => 0.0,
                'string' => '', // Boundary: empty string
                'array' => [], // Boundary: empty array
                'bool', 'boolean' => false,
                default => null,
            };
        }
        
        return $testData;
    }

    /**
     * Generate conditional test data (for branching logic)
     */
    protected function generateConditionalTestData(array $params): array
    {
        $testData = [];
        
        foreach ($params as $param) {
            $type = $param['type'] ?? 'mixed';
            
            // Generate values that trigger conditions
            $testData[$param['name']] = match ($type) {
                'int', 'integer' => 1, // Truthy
                'float', 'double' => 1.0,
                'string' => 'test',
                'array' => ['test'],
                'bool', 'boolean' => true,
                default => 'test_value',
            };
        }
        
        return $testData;
    }

    /**
     * Generate test data without a specific parameter
     */
    protected function generateTestDataWithoutParam(array $params, string $excludeParam): array
    {
        $testData = [];
        
        foreach ($params as $param) {
            if ($param['name'] !== $excludeParam) {
                $testData[$param['name']] = $this->generateValueForType($param['type'] ?? 'mixed');
            }
        }
        
        return $testData;
    }

    /**
     * Generate value based on type
     */
    protected function generateValueForType(string $type): mixed
    {
        // Handle nullable types
        if (str_starts_with($type, '?')) {
            $type = substr($type, 1);
        }
        
        return match ($type) {
            'int', 'integer' => 42,
            'float', 'double' => 3.14,
            'string' => 'test_value',
            'array' => ['key' => 'value'],
            'bool', 'boolean' => true,
            'object' => new \stdClass(),
            'Request' => ['name' => 'John', 'email' => 'john@example.com'],
            default => 'test_value',
        };
    }

    /**
     * Predict expected outcome based on function signature
     */
    protected function predictOutcome(array $functionData): string
    {
        $returnType = $functionData['return_type'];
        
        if (!$returnType) {
            return 'void or mixed';
        }
        
        if (str_contains($returnType, 'JsonResponse')) {
            return 'JSON response with 200 status';
        }
        
        if (str_contains($returnType, 'Response')) {
            return 'HTTP response';
        }
        
        if (str_contains($returnType, 'bool')) {
            return 'true';
        }
        
        return "{$returnType} returned";
    }

    /**
     * Suggest assertions based on context
     */
    protected function suggestAssertions(array $functionData, string $context): array
    {
        $assertions = [];
        $returnType = $functionData['return_type'] ?? 'mixed';
        
        switch ($context) {
            case 'success':
                if (str_contains($returnType, 'JsonResponse')) {
                    $assertions = ['assertStatus' => 200, 'assertJsonStructure'];
                } elseif (str_contains($returnType, 'bool')) {
                    $assertions = ['assertTrue'];
                } elseif ($returnType !== 'void') {
                    $assertions = ['assertNotNull', 'assertInstanceOf' => $returnType];
                }
                break;
                
            case 'edge_case':
                $assertions = ['assertNotNull', 'assertIsArray'];
                break;
                
            case 'conditional':
                $assertions = ['assertTrue', 'assertEquals'];
                break;
                
            case 'null_case':
                $assertions = ['assertNull'];
                break;
                
            case 'default':
                $assertions = ['assertEquals'];
                break;
        }
        
        return $assertions;
    }

    /**
     * Generate setup code for test
     */
    protected function generateSetupCode(array $functionData, array $classContext): string
    {
        $setup = [];
        
        // Setup for database dependencies
        if ($classContext['dependencies']['database'] ?? false) {
            $setup[] = '// Create test database records';
            $setup[] = '$user = User::factory()->create();';
        }
        
        // Setup for cache dependencies
        if ($classContext['dependencies']['cache'] ?? false) {
            $setup[] = '// Clear cache before test';
            $setup[] = 'Cache::flush();';
        }
        
        return implode("\n", $setup);
    }

    /**
     * Calculate test complexity score
     */
    protected function calculateTestComplexity(array $scenarios): int
    {
        $score = count($scenarios) * 10; // Base: 10 points per scenario
        
        foreach ($scenarios as $scenario) {
            // Add complexity for mocking
            if (!empty($scenario['mocks_needed'])) {
                $score += count($scenario['mocks_needed']) * 5;
            }
            
            // Add complexity for setup
            if (!empty($scenario['setup_code'])) {
                $score += 5;
            }
        }
        
        return $score;
    }

    /**
     * Batch analyze multiple functions
     */
    public function analyzeFunctions(array $functionsData, array $classContext): array
    {
        $results = [];
        
        foreach ($functionsData as $functionData) {
            $results[] = $this->analyzeFunction($functionData, $classContext);
        }
        
        return $results;
    }
}
