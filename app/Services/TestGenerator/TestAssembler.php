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
     * Build imports from UnifiedTestContext (NOT from LLM responses)
     * Uses pre-analyzed imports from PhpAstParser for reliability
     * 
     * HYBRID: Also scans LLM-generated methods for additional exceptions/types
     * 
     * @param array $context UnifiedTestContext with imports
     * @param array $methods LLM-generated methods to scan for additional imports
     * @return array Array of unique import statements
     */
    protected function buildImportsFromContext(array $context, array $methods = []): array
    {
        $imports = [
            'use PHPUnit\\Framework\\TestCase;',
        ];
        
        // Add imports from UnifiedTestContext (analyzed by PhpAstParser)
        if (isset($context['imports']) && is_array($context['imports'])) {
            foreach ($context['imports'] as $import) {
                $import = trim($import);
                if (empty($import)) {
                    continue;
                }
                
                // Format import statement
                if (!str_starts_with($import, 'use ')) {
                    $import = "use {$import};";
                }
                if (!str_ends_with($import, ';')) {
                    $import .= ';';
                }
                
                $imports[] = $import;
            }
        }
        
        // Add class under test
        if (isset($context['class_info']['full_name'])) {
            $imports[] = "use {$context['class_info']['full_name']};";
        } elseif (isset($context['file_overview']['class_name'])) {
            $className = $context['file_overview']['class_name'];
            $namespace = $context['class_info']['namespace'] ?? 'App';
            $imports[] = "use {$namespace}\\{$className};";
        }
        
        // Add Laravel testing imports based on metadata
        if ($context['metadata']['has_database'] ?? false) {
            $imports[] = 'use Illuminate\\Foundation\\Testing\\RefreshDatabase;';
        }
        
        // Add common testing utilities
        $imports[] = 'use Illuminate\\Foundation\\Testing\\WithFaker;';
        
        // HYBRID: Extract additional imports from LLM-generated code
        $llmImports = $this->extractImportsFromLLMCode($methods);
        $imports = array_merge($imports, $llmImports);
        
        // Return unique imports, sorted
        $imports = array_unique($imports);
        sort($imports);
        
        return $imports;
    }
    
    /**
     * HYBRID: Extract imports from LLM-generated test methods
     * Scans for exception types, custom classes, etc. that LLM used
     * 
     * @param array $methods Array of method objects
     * @return array Additional import statements
     */
    protected function extractImportsFromLLMCode(array $methods): array
    {
        $imports = [];
        $allCode = '';
        
        // Combine all method code
        foreach ($methods as $method) {
            $allCode .= ($method['method_code'] ?? '') . "\n";
        }
        
        if (empty($allCode)) {
            return [];
        }
        
        // Extract exception types used in expectException()
        if (preg_match_all('/expectException\(([^:)]+)::class\)/', $allCode, $matches)) {
            foreach ($matches[1] as $exceptionClass) {
                $exceptionClass = trim($exceptionClass);
                
                // Skip if already has backslash (fully qualified)
                if (str_contains($exceptionClass, '\\')) {
                    continue;
                }
                
                // Add backslash for built-in exceptions
                if (in_array($exceptionClass, ['Exception', 'TypeError', 'ValueError', 'ArgumentCountError', 'InvalidArgumentException'])) {
                    $imports[] = "use {$exceptionClass};";
                }
            }
        }
        
        // Extract createMock() types
        if (preg_match_all('/createMock\(([^:)]+)::class\)/', $allCode, $matches)) {
            foreach ($matches[1] as $mockClass) {
                $mockClass = trim($mockClass);
                if (!str_contains($mockClass, '\\') && !empty($mockClass)) {
                    // Assume it's in the same namespace or needs to be imported
                    // Skip - we'll get these from context dependencies
                }
            }
        }
        
        return array_unique($imports);
    }
    
    /**
     * Build setUp method and traits from UnifiedTestContext
     * Template-based approach ensures proper structure
     * 
     * @param array $context UnifiedTestContext
     * @return array [traits, setupCode]
     */
    protected function buildSetupFromContext(array $context): array
    {
        $traits = [];
        $setupLines = [];
        
        // Add traits based on metadata
        if ($context['metadata']['has_database'] ?? false) {
            $traits[] = 'use RefreshDatabase;';
        }
        
        // Build setUp from suggested_setup (includes subject instantiation!)
        if (isset($context['suggested_setup']['setup_code']) && !empty($context['suggested_setup']['setup_code'])) {
            $setupLines[] = $context['suggested_setup']['setup_code'];
        }
        
        $setupCode = !empty($setupLines) ? implode("\n        ", $setupLines) : '';
        
        return [$traits, $setupCode];
    }
    
    /**
     * INTELLIGENT ASSEMBLY: Extract pure test methods from LLM responses
     * Handles cases where LLM returns class wrappers, nested classes, etc.
     * 
     * HYBRID: Also qualifies unqualified exception references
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
                    $methodCode = trim($match[0]);
                    // HYBRID: Qualify exception references
                    $methodCode = $this->qualifyExceptionReferences($methodCode);
                    $pureMethods[] = $methodCode;
                }
            }
        }
        
        return $pureMethods;
    }
    
    /**
     * HYBRID: Qualify unqualified exception class references
     * Fixes: expectException(TypeError::class) -> expectException(\TypeError::class)
     * 
     * @param string $code Test method code
     * @return string Code with qualified exception references
     */
    protected function qualifyExceptionReferences(string $code): string
    {
        // Built-in exceptions that need global namespace qualifier
        $builtInExceptions = [
            'Exception', 'TypeError', 'ValueError', 'ArgumentCountError',
            'InvalidArgumentException', 'LogicException', 'RuntimeException',
            'DomainException', 'OutOfBoundsException', 'OverflowException',
            'RangeException', 'UnderflowException', 'BadFunctionCallException',
            'BadMethodCallException', 'LengthException'
        ];
        
        foreach ($builtInExceptions as $exception) {
            // Replace unqualified references (not already prefixed with \)
            // Matches: expectException(TypeError::class) but not expectException(\TypeError::class)
            $code = preg_replace(
                '/expectException\((?!\\\\)' . preg_quote($exception, '/') . '::class\)/',
                'expectException(\\' . $exception . '::class)',
                $code
            );
        }
        
        return $code;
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
     * Assemble complete test file from individual method objects
     * TEMPLATE-FIRST APPROACH: Uses UnifiedTestContext for structure
     */
    protected function assemblePHPUnitFromMethods(array $methods, array $context): string
    {
        // 1. Extract pure test methods (existing logic is OK)
        $pureMethods = $this->extractPureTestMethods($methods);
        
        if (empty($pureMethods)) {
            throw new \Exception('No valid test methods extracted from LLM responses');
        }
        
        // 2. Build components from CONTEXT (not LLM) + HYBRID extraction from methods
        $imports = $this->buildImportsFromContext($context, $methods);
        list($traits, $setupCode) = $this->buildSetupFromContext($context);
        
        // 3. Get class info and properties from context
        $className = $context['class_info']['name'] ?? $context['file_overview']['class_name'] ?? 'Unknown';
        $namespace = $this->getTestNamespace($context);
        $testClassName = $className . 'Test';
        $properties = $context['suggested_setup']['properties'] ?? [];
        
        // 4. TEMPLATE ASSEMBLY (guaranteed structure)
        $code = "<?php\n\n";
        $code .= "namespace {$namespace};\n\n";
        $code .= implode("\n", $imports) . "\n\n";
        $code .= "class {$testClassName} extends TestCase\n";
        $code .= "{\n";
        
        // Add traits at class level
        if (!empty($traits)) {
            $code .= "    " . implode("\n    ", $traits) . "\n\n";
        }
        
        // Add property declarations (CRITICAL!)
        if (!empty($properties)) {
            foreach ($properties as $property) {
                $code .= "    {$property}\n";
            }
            $code .= "\n";
        }
        
        // Add setUp method with proper structure
        if (!empty($setupCode)) {
            $code .= "    protected function setUp(): void\n";
            $code .= "    {\n";
            $code .= "        parent::setUp();\n";
            $code .= "        " . str_replace("\n", "\n        ", $setupCode) . "\n";
            $code .= "    }\n\n";
        }
        
        // Add test methods
        foreach ($pureMethods as $method) {
            $code .= $this->indent($method, 1) . "\n\n";
        }
        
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
     * TEMPLATE-FIRST APPROACH: Uses UnifiedTestContext for structure
     */
    protected function assemblePestFromMethods(array $methods, array $context): string
    {
        // 1. Extract pure test methods
        $pureMethods = $this->extractPureTestMethods($methods);
        
        if (empty($pureMethods)) {
            throw new \Exception('No valid test methods extracted from LLM responses');
        }
        
        // 2. Build imports from CONTEXT (not LLM) + HYBRID extraction from methods
        $imports = $this->buildImportsFromContext($context, $methods);
        
        // Remove PHPUnit-specific imports for Pest
        $imports = array_filter($imports, function($import) {
            return !str_contains($import, 'PHPUnit\\Framework\\TestCase');
        });
        
        // Add Pest-specific imports
        $pestImports = [
            'use function Pest\\Laravel\\{get, post, put, delete};',
        ];
        
        if ($context['metadata']['has_database'] ?? false) {
            $pestImports[] = 'use Illuminate\\Foundation\\Testing\\RefreshDatabase;';
        }
        
        $imports = array_unique(array_merge($pestImports, $imports));
        sort($imports);
        
        // 3. TEMPLATE ASSEMBLY
        $code = "<?php\n\n";
        $code .= implode("\n", $imports) . "\n\n";
        
        // Add beforeEach if needed
        list($traits, $setupCode) = $this->buildSetupFromContext($context);
        if (!empty($setupCode)) {
            $code .= "beforeEach(function () {\n";
            $code .= "    " . str_replace("\n", "\n    ", $setupCode) . "\n";
            $code .= "});\n\n";
        }
        
        // Add test methods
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
