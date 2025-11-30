<?php

namespace App\Services\TestGenerator;

class OutputFormatter
{
    public function cleanOutput(string $content): string
    {
        // Remove markdown code blocks
        $content = preg_replace('/^```[\w]*\n/m', '', $content);
        $content = preg_replace('/\n```$/m', '', $content);
        
        // Remove leading/trailing whitespace
        $content = trim($content);
        
        return $content;
    }

    public function extractCode(string $content): string
    {
        // Try to extract code from markdown blocks
        if (preg_match('/```[\w]*\n(.*?)\n```/s', $content, $matches)) {
            return trim($matches[1]);
        }

        // If no markdown, return as is
        return $this->cleanOutput($content);
    }

    public function validateSyntax(string $code, string $language): array
    {
        $validator = match(strtolower($language)) {
            'php' => $this->validatePhpSyntax($code),
            'javascript', 'js' => $this->validateJavaScriptSyntax($code),
            'typescript', 'ts' => $this->validateTypeScriptSyntax($code),
            default => ['valid' => true, 'errors' => []],
        };

        return $validator;
    }

    protected function validatePhpSyntax(string $code): array
    {
        $tempFile = tempnam(sys_get_temp_dir(), 'php_test_');
        file_put_contents($tempFile, $code);

        $output = [];
        $returnCode = 0;
        exec("php -l " . escapeshellarg($tempFile) . " 2>&1", $output, $returnCode);

        unlink($tempFile);

        return [
            'valid' => $returnCode === 0,
            'errors' => $returnCode !== 0 ? $output : [],
        ];
    }

    protected function validateJavaScriptSyntax(string $code): array
    {
        // Basic syntax check - looking for common issues
        $errors = [];

        // Check for unclosed brackets
        $openBrackets = substr_count($code, '{') - substr_count($code, '}');
        if ($openBrackets !== 0) {
            $errors[] = 'Unclosed curly brackets detected';
        }

        $openParens = substr_count($code, '(') - substr_count($code, ')');
        if ($openParens !== 0) {
            $errors[] = 'Unclosed parentheses detected';
        }

        return [
            'valid' => empty($errors),
            'errors' => $errors,
        ];
    }

    protected function validateTypeScriptSyntax(string $code): array
    {
        return $this->validateJavaScriptSyntax($code);
    }

    public function formatCode(string $code, string $language): string
    {
        // Basic formatting
        $code = $this->cleanOutput($code);
        
        // Ensure consistent line endings
        $code = str_replace("\r\n", "\n", $code);
        
        // Remove multiple consecutive blank lines
        $code = preg_replace("/\n{3,}/", "\n\n", $code);
        
        return trim($code) . "\n";
    }

    public function generateTestFilename(string $originalFilename, string $language, string $framework): string
    {
        $baseName = pathinfo($originalFilename, PATHINFO_FILENAME);
        $extension = pathinfo($originalFilename, PATHINFO_EXTENSION);

        return match(strtolower($language)) {
            'php' => $baseName . 'Test.php',
            'javascript', 'js' => $baseName . '.test.js',
            'typescript', 'ts' => $baseName . '.test.ts',
            default => $baseName . '.test.' . $extension,
        };
    }
}
