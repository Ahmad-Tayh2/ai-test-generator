<?php

namespace App\Services\TestGenerator;

class FileChunker
{
    /**
     * Split large file into testable chunks by methods/functions
     */
    public function chunkByMethods(string $content, string $language): array
    {
        $chunks = [];
        
        if ($language === 'php') {
            $chunks = $this->chunkPhpByMethods($content);
        } elseif (in_array($language, ['javascript', 'typescript', 'js', 'ts'])) {
            $chunks = $this->chunkJsByFunctions($content);
        }
        
        // If chunking failed, return whole file as single chunk
        if (empty($chunks)) {
            return [
                [
                    'content' => $content,
                    'name' => 'full_file',
                    'start_line' => 1,
                    'end_line' => substr_count($content, "\n") + 1,
                ]
            ];
        }
        
        return $chunks;
    }

    /**
     * Chunk PHP file by methods
     */
    protected function chunkPhpByMethods(string $content): array
    {
        $chunks = [];
        $lines = explode("\n", $content);
        
        // Extract class header (namespace, use statements, class declaration)
        $classHeader = '';
        $classStarted = false;
        $headerEndLine = 0;
        
        foreach ($lines as $index => $line) {
            if (!$classStarted) {
                $classHeader .= $line . "\n";
                if (preg_match('/^\s*(class|trait|interface)\s+/', $line)) {
                    $classStarted = true;
                    $headerEndLine = $index;
                }
            }
        }
        
        // Find all methods
        $methodPattern = '/^\s*(public|protected|private)?\s*function\s+(\w+)\s*\(/';
        $currentMethod = null;
        $methodStart = 0;
        $braceCount = 0;
        $inMethod = false;
        
        foreach ($lines as $index => $line) {
            if ($index <= $headerEndLine) {
                continue;
            }
            
            // Detect method start
            if (preg_match($methodPattern, $line, $matches)) {
                $methodName = $matches[2];
                $currentMethod = $methodName;
                $methodStart = $index;
                $inMethod = true;
                $braceCount = 0;
            }
            
            if ($inMethod) {
                // Count braces to find method end
                $braceCount += substr_count($line, '{');
                $braceCount -= substr_count($line, '}');
                
                // Method ended
                if ($braceCount === 0 && preg_match('/}/', $line)) {
                    $methodContent = implode("\n", array_slice($lines, $methodStart, $index - $methodStart + 1));
                    
                    $chunks[] = [
                        'content' => $classHeader . "\n" . $methodContent . "\n}",
                        'name' => $currentMethod,
                        'start_line' => $methodStart + 1,
                        'end_line' => $index + 1,
                    ];
                    
                    $inMethod = false;
                    $currentMethod = null;
                }
            }
        }
        
        return $chunks;
    }

    /**
     * Chunk JavaScript/TypeScript by functions
     */
    protected function chunkJsByFunctions(string $content): array
    {
        $chunks = [];
        $lines = explode("\n", $content);
        
        // Extract imports and class/export declarations
        $header = '';
        $headerEndLine = 0;
        
        foreach ($lines as $index => $line) {
            if (preg_match('/^(import|export|const|let|var)\s+/', $line)) {
                $header .= $line . "\n";
                $headerEndLine = $index;
            } else {
                break;
            }
        }
        
        // Find all functions/methods
        $functionPattern = '/(function\s+(\w+)|(\w+)\s*:\s*function|(\w+)\s*\(.*\)\s*{|(\w+)\s*=\s*\(.*\)\s*=>)/';
        $currentFunction = null;
        $functionStart = 0;
        $braceCount = 0;
        $inFunction = false;
        
        foreach ($lines as $index => $line) {
            if ($index <= $headerEndLine) {
                continue;
            }
            
            // Detect function start
            if (preg_match($functionPattern, $line, $matches)) {
                $functionName = $matches[2] ?? $matches[3] ?? $matches[4] ?? $matches[5] ?? 'anonymous';
                $currentFunction = $functionName;
                $functionStart = $index;
                $inFunction = true;
                $braceCount = 0;
            }
            
            if ($inFunction) {
                // Count braces
                $braceCount += substr_count($line, '{');
                $braceCount -= substr_count($line, '}');
                
                // Function ended
                if ($braceCount === 0 && preg_match('/}/', $line)) {
                    $functionContent = implode("\n", array_slice($lines, $functionStart, $index - $functionStart + 1));
                    
                    $chunks[] = [
                        'content' => $header . "\n" . $functionContent,
                        'name' => $currentFunction,
                        'start_line' => $functionStart + 1,
                        'end_line' => $index + 1,
                    ];
                    
                    $inFunction = false;
                    $currentFunction = null;
                }
            }
        }
        
        return $chunks;
    }

    /**
     * Combine generated tests from chunks
     */
    public function combineTestChunks(array $testChunks, string $language): string
    {
        if (empty($testChunks)) {
            return '';
        }
        
        // Take the test class header from first chunk
        $firstTest = $testChunks[0];
        $lines = explode("\n", $firstTest);
        
        $header = [];
        $testMethods = [];
        
        // Extract all test methods from all chunks
        foreach ($testChunks as $testCode) {
            $testLines = explode("\n", $testCode);
            $inTestMethod = false;
            $methodLines = [];
            
            foreach ($testLines as $line) {
                // Detect test method start
                if (preg_match('/^\s*(public\s+)?function\s+test_/', $line) || 
                    preg_match('/^\s*it\(/', $line) ||
                    preg_match('/^\s*test\(/', $line)) {
                    $inTestMethod = true;
                    $methodLines = [$line];
                } elseif ($inTestMethod) {
                    $methodLines[] = $line;
                    
                    // Method ended
                    if (preg_match('/^\s*}\s*$/', $line)) {
                        $testMethods[] = implode("\n", $methodLines);
                        $inTestMethod = false;
                        $methodLines = [];
                    }
                }
            }
        }
        
        // Build combined test
        $combined = '';
        $headerExtracted = false;
        
        foreach ($lines as $line) {
            if (!$headerExtracted) {
                $combined .= $line . "\n";
                
                // After class declaration, add all test methods
                if (preg_match('/class.*TestCase|class.*Test\s*{/', $line)) {
                    $headerExtracted = true;
                    $combined .= "\n" . implode("\n\n", $testMethods) . "\n";
                }
            }
        }
        
        $combined .= "}\n";
        
        return $combined;
    }

    /**
     * Check if file should be chunked
     */
    public function shouldChunk(string $content, array $analysis): bool
    {
        // Chunk if:
        // 1. File is very large (1000+ lines)
        // 2. OR file is large (500+ lines) with high complexity
        
        if ($analysis['is_very_large_file'] ?? false) {
            return true;
        }
        
        if (($analysis['is_large_file'] ?? false) && $analysis['complexity'] === 'high') {
            return true;
        }
        
        return false;
    }
}
