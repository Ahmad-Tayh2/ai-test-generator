<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Log;

/**
 * Unified Test Context Builder
 * 
 * Builds consistent context object that is sent to EVERY batch generation.
 * Ensures LLM has identical "mental model" regardless of which batch it's processing.
 * 
 * Context includes:
 * - File overview and purpose
 * - All imports (for assembler)
 * - Class structure (name, namespace, extends, implements, traits)
 * - Dependencies (for mocking)
 * - All function signatures (for reference)
 */
class UnifiedTestContext
{
    protected UniversalCodeParser $parser;
    
    public function __construct(UniversalCodeParser $parser)
    {
        $this->parser = $parser;
    }
    
    /**
     * Build unified context from source code
     * 
     * @param string $code Source code
     * @param string $language Programming language
     * @return array Unified context object
     */
    public function buildContext(string $code, string $language = 'php'): array
    {
        // Parse code to get full AST analysis
        $parseResult = $this->parser->parse($code, $language);
        
        return [
            // FILE-LEVEL CONTEXT (sent to EVERY generation)
            'file_overview' => $this->generateFileOverview($parseResult),
            
            // IMPORTS (exact list for assembler)
            'imports' => $this->extractImports($parseResult),
            
            // CLASS STRUCTURE
            'class_info' => $this->extractClassInfo($parseResult),
            
            // DEPENDENCIES (for mocking)
            'dependencies' => $this->extractDependencies($parseResult),
            
            // SHARED SETUP (deduplicate later)
            'suggested_setup' => $this->generateSuggestedSetup($parseResult),
            
            // ALL FUNCTION SIGNATURES (for context, not implementations)
            'all_functions' => $this->extractAllFunctionSignatures($parseResult),
            
            // METADATA
            'metadata' => [
                'language' => $language,
                'total_functions' => count($parseResult['functions'] ?? []),
                'average_complexity' => $this->calculateAverageComplexity($parseResult),
                'has_database' => $this->detectDatabaseUsage($parseResult),
                'has_api_calls' => $this->detectApiCalls($parseResult),
            ],
        ];
    }
    
    /**
     * Generate file overview and description
     */
    protected function generateFileOverview(array $parseResult): array
    {
        $className = $parseResult['classes'][0]['name'] ?? 'Unknown';
        $namespace = $parseResult['classes'][0]['namespace'] ?? '';
        $functions = $parseResult['functions'] ?? [];
        
        // Analyze what the class does based on function names
        $functionNames = array_column($functions, 'name');
        $purpose = $this->inferPurpose($className, $functionNames);
        
        // Calculate complexity summary
        $complexities = array_column($functions, 'complexity');
        $avgComplexity = !empty($complexities) ? array_sum($complexities) / count($complexities) : 0;
        $complexitySummary = $this->getComplexitySummary($avgComplexity);
        
        return [
            'class_name' => $className,
            'namespace' => $namespace,
            'description' => $this->generateClassDescription($className, $namespace, $functions),
            'purpose' => $purpose,
            'complexity_summary' => $complexitySummary,
            'total_methods' => count($functions),
        ];
    }
    
    /**
     * Extract all imports from parsed result
     */
    protected function extractImports(array $parseResult): array
    {
        $imports = [];
        
        // Get imports from parse result
        if (isset($parseResult['classes'][0]['imports'])) {
            $imports = $parseResult['classes'][0]['imports'];
        }
        
        // Add common imports based on usage patterns
        if (isset($parseResult['classes'][0]['uses'])) {
            foreach ($parseResult['classes'][0]['uses'] as $use) {
                $imports[] = $use['name'] ?? $use;
            }
        }
        
        return array_unique(array_filter($imports));
    }
    
    /**
     * Extract class structure information
     */
    protected function extractClassInfo(array $parseResult): array
    {
        $class = $parseResult['classes'][0] ?? [];
        
        return [
            'name' => $class['name'] ?? 'Unknown',
            'namespace' => $class['namespace'] ?? '',
            'full_name' => isset($class['namespace']) && $class['namespace'] 
                ? $class['namespace'] . '\\' . ($class['name'] ?? 'Unknown')
                : ($class['name'] ?? 'Unknown'),
            'extends' => $class['extends'] ?? null,
            'implements' => $class['implements'] ?? [],
            'traits' => $class['traits'] ?? [],
            'properties' => $class['properties'] ?? [],
            'constants' => $class['constants'] ?? [],
        ];
    }
    
    /**
     * Extract dependencies for mocking
     */
    protected function extractDependencies(array $parseResult): array
    {
        $dependencies = [];
        $class = $parseResult['classes'][0] ?? [];
        
        // Extract from constructor parameters
        if (isset($class['constructor_params'])) {
            foreach ($class['constructor_params'] as $param) {
                if (isset($param['type']) && $param['type']) {
                    $dependencies[$param['name']] = $param['type'];
                }
            }
        }
        
        // Extract from properties with type hints
        if (isset($class['properties'])) {
            foreach ($class['properties'] as $prop) {
                if (isset($prop['type']) && $prop['type'] && !in_array($prop['type'], ['string', 'int', 'bool', 'array', 'float'])) {
                    $dependencies[$prop['name']] = $prop['type'];
                }
            }
        }
        
        return $dependencies;
    }
    
    /**
     * Generate suggested setUp code
     */
    protected function generateSuggestedSetup(array $parseResult): array
    {
        $class = $parseResult['classes'][0] ?? [];
        $className = $class['name'] ?? 'Unknown';
        $dependencies = $this->extractDependencies($parseResult);
        
        $properties = [];
        $setupLines = [];
        
        // Generate properties for dependencies
        foreach ($dependencies as $name => $type) {
            $properties[] = "private \${$name};";
            $setupLines[] = "\$this->{$name} = \$this->createMock({$type}::class);";
        }
        
        // Add subject under test
        $properties[] = "private \${$this->camelCase($className)};";
        
        return [
            'properties' => $properties,
            'setup_code' => implode("\n        ", $setupLines),
            'needs_mocking' => !empty($dependencies),
        ];
    }
    
    /**
     * Extract all function signatures (not implementations)
     */
    protected function extractAllFunctionSignatures(array $parseResult): array
    {
        $functions = $parseResult['functions'] ?? [];
        $signatures = [];
        
        foreach ($functions as $function) {
            $params = [];
            if (isset($function['parameters'])) {
                foreach ($function['parameters'] as $param) {
                    $type = $param['type'] ?? '';
                    $name = $param['name'] ?? '';
                    $default = isset($param['default']) ? " = {$param['default']}" : '';
                    $params[] = trim("{$type} \${$name}{$default}");
                }
            }
            
            $signatures[] = [
                'name' => $function['name'],
                'params' => $params,
                'return_type' => $function['return_type'] ?? 'mixed',
                'visibility' => $function['visibility'] ?? 'public',
                'is_static' => $function['is_static'] ?? false,
                'complexity' => $function['complexity'] ?? 1,
                'signature' => $this->buildSignature($function),
            ];
        }
        
        return $signatures;
    }
    
    /**
     * Build function signature string
     */
    protected function buildSignature(array $function): string
    {
        $visibility = $function['visibility'] ?? 'public';
        $static = ($function['is_static'] ?? false) ? 'static ' : '';
        $name = $function['name'];
        
        $params = [];
        if (isset($function['parameters'])) {
            foreach ($function['parameters'] as $param) {
                $type = $param['type'] ?? '';
                $pname = $param['name'] ?? '';
                $params[] = trim("{$type} \${$pname}");
            }
        }
        
        $returnType = $function['return_type'] ?? '';
        $returnPart = $returnType ? ": {$returnType}" : '';
        
        return "{$visibility} {$static}function {$name}(" . implode(', ', $params) . "){$returnPart}";
    }
    
    /**
     * Calculate average complexity
     */
    protected function calculateAverageComplexity(array $parseResult): float
    {
        $functions = $parseResult['functions'] ?? [];
        if (empty($functions)) {
            return 0;
        }
        
        $complexities = array_column($functions, 'complexity');
        return round(array_sum($complexities) / count($complexities), 2);
    }
    
    /**
     * Detect if code uses database
     */
    protected function detectDatabaseUsage(array $parseResult): bool
    {
        $class = $parseResult['classes'][0] ?? [];
        
        // Check for Eloquent model
        if (($class['extends'] ?? '') === 'Model') {
            return true;
        }
        
        // Check for database-related traits
        $traits = $class['traits'] ?? [];
        foreach ($traits as $trait) {
            if (str_contains($trait, 'Database') || str_contains($trait, 'Migration')) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Detect if code makes API calls
     */
    protected function detectApiCalls(array $parseResult): bool
    {
        $imports = $this->extractImports($parseResult);
        
        foreach ($imports as $import) {
            if (str_contains($import, 'Http') || 
                str_contains($import, 'Guzzle') || 
                str_contains($import, 'Client')) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Generate class description
     */
    protected function generateClassDescription(string $className, string $namespace, array $functions): string
    {
        $functionCount = count($functions);
        $functionNames = array_column($functions, 'name');
        
        // Analyze function patterns
        $hasGetters = count(array_filter($functionNames, fn($n) => str_starts_with($n, 'get'))) > 0;
        $hasSetters = count(array_filter($functionNames, fn($n) => str_starts_with($n, 'set'))) > 0;
        $hasValidation = count(array_filter($functionNames, fn($n) => str_contains($n, 'validate') || str_contains($n, 'check'))) > 0;
        
        $parts = [];
        if ($hasGetters || $hasSetters) {
            $parts[] = 'data access';
        }
        if ($hasValidation) {
            $parts[] = 'validation';
        }
        
        $description = "Class {$className} with {$functionCount} methods";
        if (!empty($parts)) {
            $description .= ' handling ' . implode(' and ', $parts);
        }
        
        return $description;
    }
    
    /**
     * Infer purpose from class name and functions
     */
    protected function inferPurpose(string $className, array $functionNames): string
    {
        // Check class name patterns
        if (str_contains($className, 'Parser')) return 'Code parsing and analysis';
        if (str_contains($className, 'Generator')) return 'Code or content generation';
        if (str_contains($className, 'Validator')) return 'Data validation';
        if (str_contains($className, 'Controller')) return 'HTTP request handling';
        if (str_contains($className, 'Service')) return 'Business logic implementation';
        if (str_contains($className, 'Repository')) return 'Data repository pattern';
        if (str_contains($className, 'Transformer')) return 'Data transformation';
        
        // Check function name patterns
        $hasCreate = in_array('create', $functionNames) || in_array('store', $functionNames);
        $hasUpdate = in_array('update', $functionNames);
        $hasDelete = in_array('delete', $functionNames) || in_array('destroy', $functionNames);
        
        if ($hasCreate && $hasUpdate && $hasDelete) {
            return 'CRUD operations';
        }
        
        return 'General purpose class';
    }
    
    /**
     * Get complexity summary text
     */
    protected function getComplexitySummary(float $avgComplexity): string
    {
        if ($avgComplexity < 2) return 'Low complexity (avg ' . number_format($avgComplexity, 1) . '/10)';
        if ($avgComplexity < 5) return 'Medium complexity (avg ' . number_format($avgComplexity, 1) . '/10)';
        if ($avgComplexity < 8) return 'High complexity (avg ' . number_format($avgComplexity, 1) . '/10)';
        return 'Very high complexity (avg ' . number_format($avgComplexity, 1) . '/10)';
    }
    
    /**
     * Convert to camelCase
     */
    protected function camelCase(string $string): string
    {
        return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $string))));
    }
}
