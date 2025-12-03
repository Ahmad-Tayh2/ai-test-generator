<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Log;

/**
 * Test Validator
 * 
 * Lightweight validation for generated test code:
 * - Syntax check (php -l)
 * - AST re-parse to verify structure
 * - Framework-specific checks (PHPUnit/Pest assertions)
 * - Common issues detection
 * 
 * Fast validation without LLM (target: <100ms per file)
 */
class TestValidator
{
    protected PhpAstParser $parser;
    
    public function __construct()
    {
        $this->parser = new PhpAstParser();
    }

    /**
     * Validate generated test code
     * 
     * @param string $testCode Generated test code
     * @param string $framework Testing framework (phpunit, pest)
     * @return array Validation result
     */
    public function validate(string $testCode, string $framework = 'phpunit'): array
    {
        $errors = [];
        $warnings = [];
        
        // 1. Syntax validation (php -l)
        $syntaxResult = $this->validateSyntax($testCode);
        if (!$syntaxResult['valid']) {
            $errors[] = $syntaxResult['error'];
        }
        
        // 2. AST validation (can we parse it?)
        $astResult = $this->validateAst($testCode);
        if (!$astResult['valid']) {
            $errors[] = $astResult['error'];
        }
        
        // 3. Framework-specific validation
        $frameworkResult = $this->validateFramework($testCode, $framework);
        if (!$frameworkResult['valid']) {
            $warnings = array_merge($warnings, $frameworkResult['warnings']);
        }
        
        // 4. Common issues check
        $issuesResult = $this->checkCommonIssues($testCode);
        if (!empty($issuesResult['warnings'])) {
            $warnings = array_merge($warnings, $issuesResult['warnings']);
        }
        
        $isValid = empty($errors);
        
        return [
            'valid' => $isValid,
            'errors' => $errors,
            'warnings' => $warnings,
            'syntax_check' => $syntaxResult['valid'],
            'ast_check' => $astResult['valid'],
            'framework_check' => $frameworkResult['valid'],
        ];
    }

    /**
     * Validate PHP syntax using php -l
     * 
     * For standalone methods, wrap in temporary class for validation
     */
    protected function validateSyntax(string $code): array
    {
        // Create temporary file
        $tempFile = tempnam(sys_get_temp_dir(), 'test_');
        
        // Ensure code has PHP opening tag
        $fullCode = $this->prepareCodeForValidation($code);
        
        // DEBUG: Log what we're validating
        Log::debug('Validating syntax', [
            'original_first_100' => substr($code, 0, 100),
            'prepared_first_100' => substr($fullCode, 0, 100),
        ]);
        
        file_put_contents($tempFile, $fullCode);
        
        try {
            // Run php -l
            $output = [];
            $returnCode = 0;
            exec("php -l " . escapeshellarg($tempFile) . " 2>&1", $output, $returnCode);
            
            $outputText = implode("\n", $output);
            
            if ($returnCode !== 0) {
                // Parse error from output
                $error = $this->parseSyntaxError($outputText);
                
                return [
                    'valid' => false,
                    'error' => "Syntax error: {$error}",
                ];
            }
            
            return [
                'valid' => true,
            ];
            
        } finally {
            // Clean up temp file
            @unlink($tempFile);
        }
    }

    /**
     * Parse syntax error from php -l output
     */
    protected function parseSyntaxError(string $output): string
    {
        // Extract relevant error message
        if (preg_match('/Parse error:\s*(.+?)\s+in\s+/i', $output, $matches)) {
            return $matches[1];
        }
        
        if (preg_match('/Fatal error:\s*(.+?)\s+in\s+/i', $output, $matches)) {
            return $matches[1];
        }
        
        return 'Unknown syntax error';
    }

    /**
     * Validate code can be parsed into AST
     */
    protected function validateAst(string $code): array
    {
        try {
            // Prepare code (wrap standalone methods in class)
            $fullCode = $this->prepareCodeForValidation($code);
            $this->parser->parse($fullCode);
            
            return [
                'valid' => true,
            ];
            
        } catch (\Exception $e) {
            return [
                'valid' => false,
                'error' => "AST parsing failed: {$e->getMessage()}",
            ];
        }
    }

    /**
     * Validate framework-specific requirements
     */
    protected function validateFramework(string $code, string $framework): array
    {
        $warnings = [];
        
        if ($framework === 'phpunit') {
            // Check for PHPUnit test methods
            if (!preg_match('/public\s+function\s+test\w+/', $code)) {
                $warnings[] = 'No test methods found (should start with "test" or have @test annotation)';
            }
            
            // Check for assertions
            if (!preg_match('/\$this->assert/', $code)) {
                $warnings[] = 'No PHPUnit assertions found ($this->assert...)';
            }
            
        } elseif ($framework === 'pest') {
            // Check for Pest test functions
            if (!preg_match('/(test|it)\s*\(/', $code)) {
                $warnings[] = 'No Pest tests found (should use test() or it())';
            }
            
            // Check for Pest expectations
            if (!preg_match('/expect\s*\(/', $code)) {
                $warnings[] = 'No Pest expectations found (expect(...))';
            }
        }
        
        return [
            'valid' => true, // Framework issues are warnings, not errors
            'warnings' => $warnings,
        ];
    }

    /**
     * Check for common issues in test code
     */
    protected function checkCommonIssues(string $code): array
    {
        $warnings = [];
        
        // Check for missing namespace
        if (!preg_match('/namespace\s+/', $code)) {
            $warnings[] = 'Missing namespace declaration';
        }
        
        // Check for missing use statements
        if (!preg_match('/use\s+Tests\\\\TestCase/', $code) && !preg_match('/use\s+PHPUnit/', $code)) {
            $warnings[] = 'Missing TestCase import';
        }
        
        // Check for hardcoded values that should be dynamic
        if (preg_match('/assert.*?\(\s*true\s*\)/', $code)) {
            $warnings[] = 'Found assertTrue(true) - might be placeholder';
        }
        
        // Check for incomplete mocking
        if (preg_match('/\$this->mock\(/', $code)) {
            if (!preg_match('/shouldReceive|allows|expects/', $code)) {
                $warnings[] = 'Mock created but no expectations set';
            }
        }
        
        return [
            'warnings' => $warnings,
        ];
    }

    /**
     * Quick syntax check only (faster than full validation)
     */
    public function quickSyntaxCheck(string $code): bool
    {
        $result = $this->validateSyntax($code);
        return $result['valid'];
    }

    /**
     * Batch validate multiple test files
     */
    public function validateBatch(array $testCodes, string $framework = 'phpunit'): array
    {
        $results = [];
        
        foreach ($testCodes as $identifier => $code) {
            $results[$identifier] = $this->validate($code, $framework);
        }
        
        return [
            'results' => $results,
            'total' => count($testCodes),
            'valid' => count(array_filter($results, fn($r) => $r['valid'])),
            'invalid' => count(array_filter($results, fn($r) => !$r['valid'])),
        ];
    }

    /**
     * Get validation summary
     */
    public function getSummary(array $validationResult): string
    {
        if ($validationResult['valid']) {
            $warningCount = count($validationResult['warnings']);
            
            if ($warningCount === 0) {
                return '✅ Valid (no issues)';
            }
            
            return "✅ Valid ({$warningCount} warnings)";
        }
        
        $errorCount = count($validationResult['errors']);
        return "❌ Invalid ({$errorCount} errors)";
    }
    
    /**
     * Prepare code for validation
     * 
     * If code is a standalone method (no class wrapper), wrap it in temporary class
     */
    protected function prepareCodeForValidation(string $code): string
    {
        $trimmed = trim($code);
        
        // Check if code is a standalone method (starts with public/protected/private function)
        if (preg_match('/^(?:\/\*\*[\s\S]*?\*\/\s*)?(public|protected|private)\s+function\s+/i', $trimmed)) {
            // Wrap in temporary class for validation
            return <<<PHP
<?php

use Tests\TestCase;
use PHPUnit\Framework\TestCase as BaseTestCase;

class TemporaryTestClass extends TestCase
{
    {$trimmed}
}
PHP;
        }
        
        // Code already has class or is complete file
        if (!str_starts_with($trimmed, '<?php')) {
            return "<?php\n\n" . $trimmed;
        }
        
        return $trimmed;
    }
}

