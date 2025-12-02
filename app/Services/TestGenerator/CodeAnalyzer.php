<?php

namespace App\Services\TestGenerator;

class CodeAnalyzer
{
    /**
     * Analyze code file to extract metadata and make intelligent decisions
     */
    public function analyze(string $content, string $filename, string $language): array
    {
        $linesOfCode = substr_count($content, "\n") + 1;
        $isLargeFile = $linesOfCode > 500;
        $isVeryLargeFile = $linesOfCode > 1000;
        
        return [
            'framework' => $this->detectFramework($content, $language),
            'file_type' => $this->detectFileType($content, $filename, $language),
            'complexity' => $this->calculateComplexity($content),
            'dependencies' => $this->detectDependencies($content, $language),
            'test_type' => $this->determineTestType($content, $filename, $language),
            'needs_mocking' => $this->needsMocking($content, $language),
            'needs_factories' => $this->needsFactories($content, $language),
            'edge_cases' => $this->identifyEdgeCases($content),
            'warnings' => $this->generateWarnings($content, $language, $isLargeFile, $isVeryLargeFile),
            'lines_of_code' => $linesOfCode,
            'is_large_file' => $isLargeFile,
            'is_very_large_file' => $isVeryLargeFile,
        ];
    }

    /**
     * Detect framework from code patterns
     */
    protected function detectFramework(string $content, string $language): ?string
    {
        if ($language !== 'php') {
            return $this->detectJsFramework($content);
        }

        // Laravel detection
        if (preg_match('/use Illuminate\\\\/', $content) ||
            preg_match('/extends Controller/', $content) ||
            preg_match('/extends Model/', $content)) {
            return 'laravel';
        }

        // Symfony detection
        if (preg_match('/use Symfony\\\\/', $content) ||
            preg_match('/Symfony\\\\Component/', $content)) {
            return 'symfony';
        }

        return null; // Plain PHP
    }

    /**
     * Detect JavaScript/TypeScript framework
     */
    protected function detectJsFramework(string $content): ?string
    {
        if (preg_match('/from [\'"]express[\'"]/', $content) ||
            preg_match('/require\([\'"]express[\'"]\)/', $content)) {
            return 'express';
        }

        if (preg_match('/from [\'"]@nestjs/', $content)) {
            return 'nestjs';
        }

        return null;
    }

    /**
     * Detect file type (controller, service, model, etc)
     */
    protected function detectFileType(string $content, string $filename, string $language): string
    {
        if ($language === 'php') {
            if (preg_match('/Controller\s*{/', $content) || 
                preg_match('/class.*Controller/', $content)) {
                return 'controller';
            }

            if (preg_match('/extends Model/', $content) || 
                preg_match('/use.*Eloquent/', $content)) {
                return 'model';
            }

            if (preg_match('/Service\s*{/', $content) ||
                preg_match('/class.*Service/', $content)) {
                return 'service';
            }

            if (preg_match('/Repository\s*{/', $content)) {
                return 'repository';
            }

            if (preg_match('/Helper\s*{/', $content) ||
                preg_match('/Util\s*{/', $content)) {
                return 'helper';
            }
        }

        return 'class'; // Generic class
    }

    /**
     * Calculate cyclomatic complexity (simplified)
     */
    protected function calculateComplexity(string $content): string
    {
        // Count decision points: if, for, while, foreach, case, catch, &&, ||, ?
        $complexity = 0;
        
        $complexity += preg_match_all('/\b(if|for|while|foreach|case|catch)\b/', $content);
        $complexity += preg_match_all('/(\&\&|\|\|)/', $content);
        $complexity += preg_match_all('/\?/', $content); // Ternary

        if ($complexity < 10) {
            return 'low';
        } elseif ($complexity < 20) {
            return 'medium';
        } else {
            return 'high';
        }
    }

    /**
     * Detect dependencies that need mocking
     */
    protected function detectDependencies(string $content, string $language): array
    {
        $dependencies = [];

        if ($language === 'php') {
            // Database
            if (preg_match('/DB::/', $content) ||
                preg_match('/\$this->.*->save\(\)/', $content) ||
                preg_match('/\$this->.*->create\(\)/', $content) ||
                preg_match('/\$this->.*->update\(\)/', $content)) {
                $dependencies[] = 'Database';
            }

            // Cache
            if (preg_match('/Cache::/', $content) ||
                preg_match('/cache\(/', $content)) {
                $dependencies[] = 'Cache';
            }

            // HTTP/API calls
            if (preg_match('/Http::/', $content) ||
                preg_match('/curl_/', $content) ||
                preg_match('/file_get_contents.*http/', $content)) {
                $dependencies[] = 'Http';
            }

            // Storage/File
            if (preg_match('/Storage::/', $content) ||
                preg_match('/file_put_contents/', $content) ||
                preg_match('/fopen\(/', $content)) {
                $dependencies[] = 'Storage';
            }

            // Queue
            if (preg_match('/Queue::/', $content) ||
                preg_match('/dispatch\(/', $content)) {
                $dependencies[] = 'Queue';
            }

            // Mail
            if (preg_match('/Mail::/', $content)) {
                $dependencies[] = 'Mail';
            }

            // Auth
            if (preg_match('/Auth::/', $content) ||
                preg_match('/\$request->user\(\)/', $content)) {
                $dependencies[] = 'Auth';
            }

            // Events
            if (preg_match('/Event::/', $content) ||
                preg_match('/event\(/', $content)) {
                $dependencies[] = 'Event';
            }
        }

        return array_unique($dependencies);
    }

    /**
     * Determine appropriate test type
     */
    protected function determineTestType(string $content, string $filename, string $language): string
    {
        $framework = $this->detectFramework($content, $language);
        $fileType = $this->detectFileType($content, $filename, $language);

        // Laravel controllers should use Feature tests
        if ($framework === 'laravel' && $fileType === 'controller') {
            return 'feature';
        }

        // Everything else gets unit tests
        return 'unit';
    }

    /**
     * Check if code needs mocking
     */
    protected function needsMocking(string $content, string $language): bool
    {
        $dependencies = $this->detectDependencies($content, $language);
        return count($dependencies) > 0;
    }

    /**
     * Check if code needs factories (Laravel)
     */
    protected function needsFactories(string $content, string $language): bool
    {
        if ($language !== 'php') {
            return false;
        }

        // Check for model usage
        return preg_match('/extends Model/', $content) ||
               preg_match('/::create\(/', $content) ||
               preg_match('/::factory\(\)/', $content);
    }

    /**
     * Identify edge cases to test
     */
    protected function identifyEdgeCases(string $content): array
    {
        $edgeCases = [];

        // Check for null handling
        if (preg_match('/\?\?/', $content) || 
            preg_match('/is_null/', $content)) {
            $edgeCases[] = 'null values';
        }

        // Check for empty checks
        if (preg_match('/empty\(/', $content) ||
            preg_match('/!.*count/', $content)) {
            $edgeCases[] = 'empty arrays/strings';
        }

        // Check for division
        if (preg_match('/\//', $content)) {
            $edgeCases[] = 'division by zero';
        }

        // Check for array access
        if (preg_match('/\[.*\]/', $content)) {
            $edgeCases[] = 'invalid array keys';
        }

        // Check for type checks
        if (preg_match('/is_array|is_string|is_int|is_bool/', $content)) {
            $edgeCases[] = 'wrong types';
        }

        return $edgeCases;
    }

    /**
     * Generate warnings for the user
     */
    protected function generateWarnings(string $content, string $language, bool $isLargeFile = false, bool $isVeryLargeFile = false): array
    {
        $warnings = [];

        // Large file warnings
        if ($isVeryLargeFile) {
            $warnings[] = 'Very large file (1000+ lines) - test generation may take 60-120 seconds and might be incomplete. Consider splitting into smaller files.';
        } elseif ($isLargeFile) {
            $warnings[] = 'Large file (500+ lines) - test generation may take 45-90 seconds';
        }

        // High complexity warning
        $complexity = $this->calculateComplexity($content);
        if ($complexity === 'high') {
            $warnings[] = 'High complexity detected - tests may not cover all paths';
        }

        // Auth usage warning
        if (preg_match('/Auth::/', $content) || 
            preg_match('/\$request->user\(\)/', $content)) {
            $warnings[] = 'Uses authentication - tests will mock authenticated user';
        }

        // Database warning
        if (preg_match('/DB::/', $content)) {
            $warnings[] = 'Uses database - tests will use in-memory database or mocks';
        }

        // External API warning
        if (preg_match('/Http::/', $content) ||
            preg_match('/curl_/', $content)) {
            $warnings[] = 'Makes external API calls - tests will mock HTTP responses';
        }

        return $warnings;
    }
}
