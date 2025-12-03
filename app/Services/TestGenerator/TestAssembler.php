<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Str;

/**
 * Intelligent Test Assembler
 * 
 * Intelligently merges test methods from multiple batches into ONE clean test class.
 * 
 * Key features:
 * - Extracts ONLY test methods (ignores class wrappers from LLM)
 * - Uses imports from UnifiedTestContext (not from LLM responses)
 * - Deduplicates setUp/tearDown methods
 * - Merges into single class
 * - Proper formatting
 * 
 * Phase 6: Test Assembly
 */
class TestAssembler
{
    /**
     * Assemble complete test file from generated test methods
     * 
     * @param array $generatedTests Array of test results from ParallelTestGenerator
     * @param array $classInfo Original class information
     * @param string $framework Testing framework (phpunit, pest)
     * @return string Complete test file content
     */
    public function assemble(array $generatedTests, array $classInfo, string $framework = 'phpunit'): string
    {
        if ($framework === 'pest') {
            return $this->assemblePest($generatedTests, $classInfo);
        }
        
        return $this->assemblePHPUnit($generatedTests, $classInfo);
    }

    /**
     * Assemble complete test file from individual method objects
     * 
     * @param array $methods Array of individual method objects [{function_name, method_name, method_code}]
     * @param array $classInfo Original class information (or UnifiedTestContext)
     * @param string $framework Testing framework (phpunit, pest)
     * @return string Complete test file content
     */
    public function assembleFromMethods(array $methods, array $classInfo, string $framework = 'phpunit'): string
    {
        if ($framework === 'pest') {
            return $this->assemblePestFromMethods($methods, $classInfo);
        }
        
        return $this->assemblePHPUnitFromMethods($methods, $classInfo);
    }
    
    /**
     * Extract imports from LLM-generated code
     * Aggregates all 'use' statements from all method responses
     * 
     * @param array $methods Array of method objects with 'method_code'
     * @return array Array of unique import statements
     */
    protected function extractImportsFromLLMResponses(array $methods): array
    {
        $imports = [];
        
        foreach ($methods as $method) {
            $code = $method['method_code'] ?? '';
            if (empty($code)) {
                continue;
            }
            
            // Extract all 'use' statements
            if (preg_match_all('/^\s*use\s+([^;]+);/m', $code, $matches)) {
                foreach ($matches[1] as $import) {
                    $import = trim($import);
                    if (!empty($import)) {
                        $imports[] = "use {$import};";
                    }
                }
            }
        }
        
        // Return unique imports, sorted
        $imports = array_unique($imports);
        sort($imports);
        
        return $imports;
    }
    
    /**
     * INTELLIGENT ASSEMBLY: Extract pure test methods from LLM responses
     * Handles cases where LLM returns class wrappers, nested classes, etc.
     * 
     * @param array $methods Array of method objects with 'method_code'
     * @return array Array of pure test method code strings
     */
    protected function extractPureTestMethods(array $methods): array
    {
        $pureMethods = [];
        
        foreach ($methods as $method) {
            $code = $method['method_code'] ?? '';
            if (empty($code)) {
                continue;
            }
            
            // Extract ONLY test methods (public function test...)
            // Ignore class declarations, properties, setUp, tearDown from LLM
            if (preg_match_all('/(?:\/\*\*[\s\S]*?\*\/\s*)?public\s+function\s+(test\w+)\s*\([^)]*\)[^{]*\{(?:[^{}]*|\{(?:[^{}]*|\{[^{}]*\})*\})*\}/s', $code, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $pureMethods[] = trim($match[0]);
                }
            }
        }
        
        return $pureMethods;
    }
    
    /**
     * Extract setUp method if LLM included one
     * Merges multiple setUp methods intelligently
     */
    protected function extractSetUpMethod(array $methods): ?string
    {
        $setUpMethods = [];
        
        foreach ($methods as $method) {
            $code = $method['method_code'] ?? '';
            
            // Look for setUp method
            if (preg_match('/(?:protected|public)\s+function\s+setUp\s*\([^)]*\)[^{]*\{(?:[^{}]*|\{(?:[^{}]*|\{[^{}]*\})*\})*\}/s', $code, $match)) {
                $setUpMethods[] = trim($match[0]);
            }
        }
        
        if (empty($setUpMethods)) {
            return null;
        }
        
        // If only one setUp, return it
        if (count($setUpMethods) === 1) {
            return $setUpMethods[0];
        }
        
        // Multiple setUps: merge them intelligently
        return $this->mergeSetUpMethods($setUpMethods);
    }
    
    /**
     * Merge multiple setUp methods into one
     */
    protected function mergeSetUpMethods(array $setUpMethods): string
    {
        $allStatements = [];
        
        foreach ($setUpMethods as $setUp) {
            // Extract statements from setUp body
            if (preg_match('/\{([\s\S]*)\}/s', $setUp, $match)) {
                $body = trim($match[1]);
                $lines = explode("\n", $body);
                
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (!empty($line) && $line !== 'parent::setUp();') {
                        $allStatements[] = $line;
                    }
                }
            }
        }
        
        // Deduplicate statements
        $allStatements = array_unique($allStatements);
        
        // Build merged setUp
        $statementsCode = implode("\n        ", $allStatements);
        
        return <<<PHP
protected function setUp(): void
    {
        parent::setUp();
        {$statementsCode}
    }
PHP;
    }

    
    /**
     * Assemble PHPUnit test class from individual methods
     * INTELLIGENT VERSION: Extracts and aggregates imports from LLM responses
     */
    protected function assemblePHPUnitFromMethods(array $methods, array $contextOrClassInfo): string
    {
        // Extract pure test methods (ignore class wrappers)
        $pureMethods = $this->extractPureTestMethods($methods);
        
        // Extract setUp if present
        $setUp = $this->extractSetUpMethod($methods);
        
        // Get class info (handle both old classInfo and new UnifiedTestContext)
        $className = $contextOrClassInfo['class_info']['name'] ?? $contextOrClassInfo['name'] ?? 'Unknown';
        $namespace = $this->getTestNamespace($contextOrClassInfo);
        $testClassName = $className . 'Test';
        
        // IMPORTANT: Extract imports from LLM responses (NOT from our context)
        $imports = $this->extractImportsFromLLMResponses($methods);
        
        // Ensure essential imports are present
        $essentialImports = [
            'use Tests\\TestCase;',
        ];
        
        // Add class under test if available
        if (isset($contextOrClassInfo['class_info']['full_name'])) {
            $essentialImports[] = "use {$contextOrClassInfo['class_info']['full_name']};";
        } elseif (isset($contextOrClassInfo['full_name'])) {
            $essentialImports[] = "use {$contextOrClassInfo['full_name']};";
        }
        
        // Merge essential imports with extracted imports
        $imports = array_unique(array_merge($essentialImports, $imports));
        sort($imports);
        
        // Build single clean class
        $code = "<?php\n\n";
        $code .= "namespace {$namespace};\n\n";
        $code .= implode("\n", $imports) . "\n\n";
        $code .= "class {$testClassName} extends TestCase\n";
        $code .= "{\n";
        
        if ($setUp) {
            $code .= $this->indent($setUp, 1) . "\n\n";
        }
        
        $code .= $this->indent(implode("\n\n", $pureMethods), 1) . "\n";
        $code .= "}\n";
        
        return $code;
    }
    
    /**
     * Get imports from UnifiedTestContext or classInfo
     */
    protected function getImportsFromContext(array $contextOrClassInfo): array
    {
        $imports = ['use Tests\\TestCase;'];
        
        // Check if this is UnifiedTestContext
        if (isset($contextOrClassInfo['imports'])) {
            // Use imports from UnifiedTestContext
            foreach ($contextOrClassInfo['imports'] as $import) {
                $imports[] = "use {$import};";
            }
        }
        
        // Add class under test
        if (isset($contextOrClassInfo['class_info']['full_name'])) {
            $imports[] = "use {$contextOrClassInfo['class_info']['full_name']};";
        } elseif (isset($contextOrClassInfo['full_name'])) {
            $imports[] = "use {$contextOrClassInfo['full_name']};";
        }
        
        // Always add common testing imports
        $imports[] = 'use Illuminate\\Foundation\\Testing\\RefreshDatabase;';
        $imports[] = 'use PHPUnit\\Framework\\MockObject\\MockObject;';
        
        return array_unique($imports);
    }

    /**
     * Assemble Pest test file from individual methods
     * Extracts and aggregates imports from LLM responses
     */
    protected function assemblePestFromMethods(array $methods, array $contextOrClassInfo): string
    {
        $pureMethods = $this->extractPureTestMethods($methods);
        
        // Extract imports from LLM responses
        $imports = $this->extractImportsFromLLMResponses($methods);
        
        // Add class under test if available
        if (isset($contextOrClassInfo['class_info']['full_name'])) {
            $imports[] = "use {$contextOrClassInfo['class_info']['full_name']};";
        } elseif (isset($contextOrClassInfo['full_name'])) {
            $imports[] = "use {$contextOrClassInfo['full_name']};";
        }
        
        $imports = array_unique($imports);
        sort($imports);
        
        $code = "<?php\n\n";
        $code .= implode("\n", $imports) . "\n\n";
        $code .= implode("\n\n", $pureMethods) . "\n";
        
        return $code;
    }

    /**
     * Merge individual method objects into code string
     */
    protected function mergeIndividualMethods(array $methods): string
    {
        $mergedCode = '';
        
        foreach ($methods as $method) {
            $methodCode = trim($method['method_code']);
            
            // Ensure proper spacing between methods
            if (!empty($mergedCode)) {
                $mergedCode .= "\n\n";
            }
            
            $mergedCode .= $methodCode;
        }
        
        return $mergedCode;
    }

    /**
     * Generate imports from individual methods
     */
    protected function generateImportsFromMethods(array $classInfo, array $methods, string $framework): array
    {
        $imports = [
            'use Tests\\TestCase;',
        ];
        
        // Add class under test
        if (isset($classInfo['full_name'])) {
            $imports[] = "use {$classInfo['full_name']};";
        }
        
        // Scan methods for common imports
        $allCode = implode("\n", array_column($methods, 'method_code'));
        
        if (str_contains($allCode, 'RefreshDatabase')) {
            $imports[] = 'use Illuminate\\Foundation\\Testing\\RefreshDatabase;';
        }
        
        if (str_contains($allCode, 'WithFaker')) {
            $imports[] = 'use Illuminate\\Foundation\\Testing\\WithFaker;';
        }
        
        if (str_contains($allCode, 'Mockery')) {
            $imports[] = 'use Mockery;';
        }
        
        return array_unique($imports);
    }

    /**
     * Assemble PHPUnit test class
     */
    protected function assemblePHPUnit(array $generatedTests, array $classInfo): string
    {
        $className = $classInfo['name'] ?? 'Unknown';
        $namespace = $this->getTestNamespace($classInfo);
        $testClassName = $className . 'Test';
        
        $imports = $this->generateImports($classInfo, $generatedTests, 'phpunit');
        $setUp = $this->generateSetUp($generatedTests);
        $testMethods = $this->mergeTestMethods($generatedTests);
        
        $code = "<?php\n\n";
        $code .= "namespace {$namespace};\n\n";
        $code .= implode("\n", $imports) . "\n\n";
        $code .= "class {$testClassName} extends TestCase\n";
        $code .= "{\n";
        
        if (!empty($setUp)) {
            $code .= $this->indent($setUp, 1) . "\n\n";
        }
        
        $code .= $this->indent($testMethods, 1) . "\n";
        $code .= "}\n";
        
        return $code;
    }

    /**
     * Assemble Pest test file
     */
    protected function assemblePest(array $generatedTests, array $classInfo): string
    {
        $imports = $this->generateImports($classInfo, $generatedTests, 'pest');
        $testMethods = $this->mergeTestMethods($generatedTests);
        
        $code = "<?php\n\n";
        $code .= implode("\n", $imports) . "\n\n";
        $code .= $testMethods . "\n";
        
        return $code;
    }

    /**
     * Get test namespace from class info or UnifiedTestContext
     */
    protected function getTestNamespace(array $contextOrClassInfo): string
    {
        // Handle UnifiedTestContext format
        if (isset($contextOrClassInfo['class_info']['namespace'])) {
            $originalNamespace = $contextOrClassInfo['class_info']['namespace'];
        } else {
            $originalNamespace = $contextOrClassInfo['namespace'] ?? 'App';
        }
        
        // Convert App\Http\Controllers to Tests\Feature
        // Convert App\Services to Tests\Unit
        if (str_starts_with($originalNamespace, 'App\\Http\\Controllers')) {
            return 'Tests\\Feature';
        }
        
        if (str_starts_with($originalNamespace, 'App\\Services')) {
            return 'Tests\\Unit';
        }
        
        if (str_starts_with($originalNamespace, 'App\\Models')) {
            return 'Tests\\Unit';
        }
        
        return 'Tests\\Unit';
    }

    /**
     * Generate import statements
     */
    protected function generateImports(array $classInfo, array $generatedTests, string $framework): array
    {
        $imports = [];
        
        if ($framework === 'phpunit') {
            $imports[] = 'use Tests\TestCase;';
            $imports[] = 'use Illuminate\Foundation\Testing\RefreshDatabase;';
        } else {
            $imports[] = 'use function Pest\Laravel\{get, post, put, delete};';
        }
        
        // Import the class being tested
        if (isset($classInfo['full_name'])) {
            $imports[] = "use {$classInfo['full_name']};";
        }
        
        // Check if any test needs database
        $needsDatabase = false;
        foreach ($generatedTests as $test) {
            if (isset($test['test_code']) && str_contains($test['test_code'], 'factory') || str_contains($test['test_code'], 'create(')) {
                $needsDatabase = true;
                break;
            }
        }
        
        // Add common testing imports
        if ($needsDatabase) {
            $imports[] = 'use Illuminate\Foundation\Testing\WithFaker;';
        }
        
        return array_unique($imports);
    }

    /**
     * Generate setUp method if needed
     */
    protected function generateSetUp(array $generatedTests): string
    {
        $traits = [];
        
        // Check what traits we need
        foreach ($generatedTests as $test) {
            if (isset($test['test_code'])) {
                if (str_contains($test['test_code'], 'factory') || str_contains($test['test_code'], 'database')) {
                    $traits[] = 'RefreshDatabase';
                }
                if (str_contains($test['test_code'], 'fake')) {
                    $traits[] = 'WithFaker';
                }
            }
        }
        
        if (empty($traits)) {
            return '';
        }
        
        $traitsList = implode(', ', array_unique($traits));
        
        return "use {$traitsList};\n\nprotected function setUp(): void\n{\n    parent::setUp();\n}";
    }

    /**
     * Merge all test methods into one string
     */
    protected function mergeTestMethods(array $generatedTests): string
    {
        $methods = [];
        
        foreach ($generatedTests as $test) {
            if (isset($test['test_code']) && !empty($test['test_code'])) {
                $methods[] = trim($test['test_code']);
            }
        }
        
        return implode("\n\n", $methods);
    }

    /**
     * Indent code by specified levels
     */
    protected function indent(string $code, int $levels = 1): string
    {
        $indent = str_repeat('    ', $levels);
        $lines = explode("\n", $code);
        
        return implode("\n", array_map(fn($line) => $indent . $line, $lines));
    }

    /**
     * Format code with proper spacing
     */
    public function format(string $code): string
    {
        // Remove excessive blank lines
        $code = preg_replace('/\n{3,}/', "\n\n", $code);
        
        // Ensure proper spacing around methods
        $code = preg_replace('/}\n(public|protected|private)/', "}\n\n$1", $code);
        
        return trim($code);
    }

    /**
     * Get test file path from class info
     */
    public function getTestFilePath(array $classInfo, string $framework = 'phpunit'): string
    {
        $className = $classInfo['name'] ?? 'Unknown';
        $namespace = $classInfo['namespace'] ?? 'App';
        
        // Determine if Feature or Unit test
        if (str_contains($namespace, 'Controller')) {
            $directory = 'tests/Feature';
        } else {
            $directory = 'tests/Unit';
        }
        
        return "{$directory}/{$className}Test.php";
    }

    /**
     * Quick validation of assembled test
     */
    public function quickValidate(string $assembledCode): array
    {
        $errors = [];
        
        if (!str_contains($assembledCode, 'namespace')) {
            $errors[] = 'Missing namespace declaration';
        }
        
        if (!str_contains($assembledCode, 'class') && !str_contains($assembledCode, 'test(')) {
            $errors[] = 'No test class or test functions found';
        }
        
        if (!str_contains($assembledCode, 'function test') && !str_contains($assembledCode, 'test(')) {
            $errors[] = 'No test methods found';
        }
        
        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }
}
