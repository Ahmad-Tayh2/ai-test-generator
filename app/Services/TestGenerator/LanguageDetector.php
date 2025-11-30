<?php

namespace App\Services\TestGenerator;

class LanguageDetector
{
    protected array $extensionMap = [
        'php' => 'php',
        'js' => 'javascript',
        'jsx' => 'javascript',
        'ts' => 'typescript',
        'tsx' => 'typescript',
        'py' => 'python',
        'java' => 'java',
        'go' => 'go',
        'rb' => 'ruby',
        'cs' => 'csharp',
    ];

    protected array $frameworkPatterns = [
        'php' => [
            'pest' => ['/use function Pest\\\\/', '/it\(/'],
            'phpunit' => ['/use PHPUnit\\\\/', '/class.*TestCase/', '/public function test/'],
        ],
        'javascript' => [
            'jest' => ['/describe\(/', '/test\(/', '/expect\(/'],
            'mocha' => ['/describe\(/', '/it\(/', '/assert\./'],
            'vitest' => ['/import.*vitest/', '/describe\(/', '/expect\(/'],
        ],
        'typescript' => [
            'jest' => ['/describe\(/', '/test\(/', '/expect\(/'],
            'vitest' => ['/import.*vitest/', '/describe\(/'],
        ],
    ];

    /**
     * Detect language from filename and content
     */
    public function detectLanguage(string $filename, string $content): ?string
    {
        // Try filename first
        $language = $this->detectFromFilename($filename);
        
        // If not detected, try content
        if (!$language) {
            $language = $this->detectFromContent($content);
        }

        return $language;
    }

    public function detectFromFilename(string $filename): ?string
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        return $this->extensionMap[$extension] ?? null;
    }

    public function detectFromContent(string $content): ?string
    {
        // Try to detect by shebang
        if (preg_match('/^#!.*\/(?:php|python|ruby|node)/', $content, $matches)) {
            $interpreter = basename($matches[0]);
            if ($interpreter === 'node') return 'javascript';
            return $interpreter;
        }

        // Detect by syntax patterns
        if (preg_match('/<\?php/', $content)) return 'php';
        if (preg_match('/import\s+.*from|export\s+(default|const|function)/', $content)) {
            return preg_match('/:\s*\w+(\[\])?[;,)]/', $content) ? 'typescript' : 'javascript';
        }
        if (preg_match('/def\s+\w+\(|class\s+\w+:/', $content)) return 'python';
        if (preg_match('/public\s+class\s+\w+|package\s+\w+;/', $content)) return 'java';

        return null;
    }

    public function detectFramework(string $language, string $content): string
    {
        $language = strtolower($language);
        
        if (!isset($this->frameworkPatterns[$language])) {
            return $this->getDefaultFramework($language);
        }

        foreach ($this->frameworkPatterns[$language] as $framework => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $content)) {
                    return $framework;
                }
            }
        }

        return $this->getDefaultFramework($language);
    }

    public function getDefaultFramework(string $language): string
    {
        return match(strtolower($language)) {
            'php' => 'phpunit',
            'javascript', 'js' => 'jest',
            'typescript', 'ts' => 'jest',
            'python', 'py' => 'pytest',
            'java' => 'junit',
            'go' => 'testing',
            'ruby', 'rb' => 'rspec',
            default => 'phpunit',
        };
    }

    public function estimateFunctionCount(string $content, string $language): int
    {
        $patterns = match(strtolower($language)) {
            'php' => '/(?:public|protected|private|static)?\s*function\s+\w+\s*\(/',
            'javascript', 'typescript', 'js', 'ts' => '/(?:function\s+\w+|const\s+\w+\s*=\s*(?:async\s*)?\(|(?:async\s+)?\w+\s*\([^)]*\)\s*=>)/',
            'python', 'py' => '/def\s+\w+\s*\(/',
            'java' => '/(?:public|private|protected)?\s*(?:static\s+)?[\w<>]+\s+\w+\s*\(/',
            default => '/function\s+\w+\s*\(/',
        };

        preg_match_all($patterns, $content, $matches);
        return max(count($matches[0]), 1); // At least 1
    }

    public function isSupported(string $language): bool
    {
        return in_array(strtolower($language), ['php', 'javascript', 'typescript', 'js', 'ts']);
    }
}
