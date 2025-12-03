<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Log;

/**
 * Universal Code Parser
 * 
 * Unified interface for parsing multiple languages (PHP, JavaScript, TypeScript).
 * Routes to appropriate language-specific parser and normalizes output format.
 * 
 * Supports testing frameworks:
 * - PHP: PHPUnit, Pest
 * - JavaScript: Jest, Mocha, Vitest
 * - TypeScript: Jest, Mocha, Vitest
 */
class UniversalCodeParser
{
    protected PhpAstParser $phpParser;
    // TODO: Add JsAstParser and TsAstParser in Phase 9
    
    public function __construct()
    {
        $this->phpParser = new PhpAstParser();
    }

    /**
     * Parse code and extract metadata
     * 
     * @param string $code Source code
     * @param string $language Language (php, js, ts)
     * @return array Normalized parse result
     * @throws \Exception if language is unsupported
     */
    public function parse(string $code, string $language): array
    {
        $language = strtolower($language);
        
        try {
            switch ($language) {
                case 'php':
                    return $this->parsePhp($code);
                
                case 'js':
                case 'javascript':
                    // TODO: Implement in Phase 9
                    throw new \Exception('JavaScript parsing not yet implemented (Phase 9)');
                
                case 'ts':
                case 'typescript':
                    // TODO: Implement in Phase 9
                    throw new \Exception('TypeScript parsing not yet implemented (Phase 9)');
                
                default:
                    throw new \Exception("Unsupported language: {$language}");
            }
        } catch (\Exception $e) {
            Log::error('Universal parser error', [
                'language' => $language,
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }

    /**
     * Parse PHP code
     */
    protected function parsePhp(string $code): array
    {
        $ast = $this->phpParser->parse($code);
        
        return [
            'language' => 'php',
            'functions' => $this->phpParser->extractFunctions($ast),
            'class_info' => $this->phpParser->extractClassInfo($ast),
            'dependencies' => $this->phpParser->extractDependencies($ast),
            'test_framework' => $this->detectPhpTestFramework($code),
            'raw_ast' => $ast,
        ];
    }

    /**
     * Extract functions from parsed result
     */
    public function extractFunctions(array $parseResult): array
    {
        return $parseResult['functions'] ?? [];
    }

    /**
     * Extract class info from parsed result
     */
    public function extractClassInfo(array $parseResult): array
    {
        return $parseResult['class_info'] ?? [];
    }

    /**
     * Extract dependencies from parsed result
     */
    public function extractDependencies(array $parseResult): array
    {
        return $parseResult['dependencies'] ?? [];
    }

    /**
     * Get detected test framework
     */
    public function getTestFramework(array $parseResult): string
    {
        return $parseResult['test_framework'] ?? 'unknown';
    }

    /**
     * Detect PHP testing framework
     */
    protected function detectPhpTestFramework(string $code): string
    {
        // Check for Pest patterns
        if (preg_match('/\b(test|it|describe|beforeEach|afterEach)\s*\(/', $code)) {
            return 'pest';
        }
        
        // Check for PHPUnit patterns
        if (preg_match('/\bclass\s+\w+\s+extends\s+.*TestCase/', $code)) {
            return 'phpunit';
        }
        
        if (preg_match('/use\s+PHPUnit\\\\/', $code)) {
            return 'phpunit';
        }
        
        // Default to PHPUnit for Laravel projects
        return 'phpunit';
    }

    /**
     * Calculate total complexity across all functions
     */
    public function calculateTotalComplexity(array $parseResult): int
    {
        $functions = $this->extractFunctions($parseResult);
        
        return array_sum(array_column($functions, 'complexity'));
    }

    /**
     * Calculate total lines of code
     */
    public function calculateTotalLines(array $parseResult): int
    {
        $functions = $this->extractFunctions($parseResult);
        
        return array_sum(array_column($functions, 'lines_count'));
    }

    /**
     * Get high-complexity functions (complexity > threshold)
     */
    public function getHighComplexityFunctions(array $parseResult, int $threshold = 10): array
    {
        $functions = $this->extractFunctions($parseResult);
        
        return array_filter($functions, fn($f) => $f['complexity'] > $threshold);
    }

    /**
     * Get public methods (testable interface)
     */
    public function getPublicMethods(array $parseResult): array
    {
        $functions = $this->extractFunctions($parseResult);
        
        return array_filter($functions, fn($f) => 
            $f['type'] === 'method' && $f['visibility'] === 'public'
        );
    }

    /**
     * Generate summary statistics
     */
    public function getSummary(array $parseResult): array
    {
        $functions = $this->extractFunctions($parseResult);
        $classInfo = $this->extractClassInfo($parseResult);
        $deps = $this->extractDependencies($parseResult);
        
        $publicMethods = array_filter($functions, fn($f) => 
            $f['type'] === 'method' && $f['visibility'] === 'public'
        );
        
        $protectedMethods = array_filter($functions, fn($f) => 
            $f['type'] === 'method' && $f['visibility'] === 'protected'
        );
        
        $privateMethods = array_filter($functions, fn($f) => 
            $f['type'] === 'method' && $f['visibility'] === 'private'
        );
        
        return [
            'language' => $parseResult['language'],
            'test_framework' => $parseResult['test_framework'],
            'class_name' => $classInfo['full_name'] ?? 'N/A',
            'total_functions' => count($functions),
            'public_methods' => count($publicMethods),
            'protected_methods' => count($protectedMethods),
            'private_methods' => count($privateMethods),
            'total_complexity' => $this->calculateTotalComplexity($parseResult),
            'avg_complexity' => count($functions) > 0 ? 
                round($this->calculateTotalComplexity($parseResult) / count($functions), 2) : 0,
            'total_lines' => $this->calculateTotalLines($parseResult),
            'dependencies' => array_keys(array_filter($deps, fn($v) => $v === true)),
            'extends' => $classInfo['extends'] ?? null,
            'implements' => $classInfo['implements'] ?? [],
            'traits' => $classInfo['traits'] ?? [],
        ];
    }

    /**
     * Check if code is testable (has public methods or functions)
     */
    public function isTestable(array $parseResult): bool
    {
        $publicMethods = $this->getPublicMethods($parseResult);
        
        return count($publicMethods) > 0;
    }

    /**
     * Get supported languages
     */
    public static function getSupportedLanguages(): array
    {
        return [
            'php' => [
                'name' => 'PHP',
                'extensions' => ['php'],
                'frameworks' => ['phpunit', 'pest'],
                'status' => 'implemented',
            ],
            'js' => [
                'name' => 'JavaScript',
                'extensions' => ['js', 'jsx'],
                'frameworks' => ['jest', 'mocha', 'vitest'],
                'status' => 'planned', // Phase 9
            ],
            'ts' => [
                'name' => 'TypeScript',
                'extensions' => ['ts', 'tsx'],
                'frameworks' => ['jest', 'mocha', 'vitest'],
                'status' => 'planned', // Phase 9
            ],
        ];
    }

    /**
     * Detect language from file extension
     */
    public static function detectLanguage(string $filename): string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        
        $languageMap = [
            'php' => 'php',
            'js' => 'js',
            'jsx' => 'js',
            'ts' => 'ts',
            'tsx' => 'ts',
        ];
        
        return $languageMap[$extension] ?? 'unknown';
    }
}
