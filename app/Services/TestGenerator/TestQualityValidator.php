<?php

namespace App\Services\TestGenerator;

class TestQualityValidator
{
    /**
     * Validate generated test quality
     */
    public function validate(string $testCode, string $language, array $analysis = []): array
    {
        $issues = [];
        $score = 100;
        
        // Check for assertions
        $assertionCheck = $this->checkAssertions($testCode, $language);
        if (!$assertionCheck['passed']) {
            $issues[] = $assertionCheck['message'];
            $score -= 30;
        }
        
        // Check for mocks if needed
        if (!empty($analysis['needs_mocking']) && $analysis['needs_mocking']) {
            $mockCheck = $this->checkMocks($testCode, $language, $analysis['dependencies'] ?? []);
            if (!$mockCheck['passed']) {
                $issues[] = $mockCheck['message'];
                $score -= 20;
            }
        }
        
        // Check for edge case tests
        $edgeCaseCheck = $this->checkEdgeCases($testCode, $analysis['edge_cases'] ?? []);
        if (!$edgeCaseCheck['passed']) {
            $issues[] = $edgeCaseCheck['message'];
            $score -= 15;
        }
        
        // Check test naming
        $namingCheck = $this->checkTestNaming($testCode, $language);
        if (!$namingCheck['passed']) {
            $issues[] = $namingCheck['message'];
            $score -= 10;
        }
        
        // Check for setup/teardown
        $setupCheck = $this->checkSetup($testCode, $language);
        if (!$setupCheck['passed']) {
            $issues[] = $setupCheck['message'];
            $score -= 10;
        }
        
        // Count test cases
        $testCount = $this->countTests($testCode, $language);
        
        if ($testCount < 3) {
            $issues[] = "Only {$testCount} test case(s) generated - aim for more comprehensive coverage";
            $score -= 15;
        }
        
        // Ensure score doesn't go negative
        $score = max(0, $score);
        
        return [
            'quality_score' => $score,
            'issues' => $issues,
            'test_count' => $testCount,
            'has_assertions' => $assertionCheck['passed'],
            'has_mocks' => $mockCheck['passed'] ?? null,
            'has_edge_cases' => $edgeCaseCheck['passed'],
            'has_proper_naming' => $namingCheck['passed'],
            'has_setup' => $setupCheck['passed'],
        ];
    }

    /**
     * Check for assertions in test code
     */
    protected function checkAssertions(string $testCode, string $language): array
    {
        $patterns = [
            'php' => [
                '/\$this->assert/',
                '/expect\(.*\)->/',
                '/->assert/',
            ],
            'javascript' => [
                '/expect\(.*\)\.to/',
                '/assert\./',
            ],
            'typescript' => [
                '/expect\(.*\)\.to/',
                '/assert\./',
            ],
        ];
        
        $languagePatterns = $patterns[$language] ?? $patterns['php'];
        
        foreach ($languagePatterns as $pattern) {
            if (preg_match($pattern, $testCode)) {
                return [
                    'passed' => true,
                    'message' => '',
                ];
            }
        }
        
        return [
            'passed' => false,
            'message' => 'No assertions found in tests - tests must verify outcomes',
        ];
    }

    /**
     * Check for proper mocking
     */
    protected function checkMocks(string $testCode, string $language, array $dependencies): array
    {
        if (empty($dependencies)) {
            return ['passed' => true, 'message' => ''];
        }
        
        $mockPatterns = [
            'php' => [
                '/->shouldReceive\(/',
                '/::fake\(\)/',
                '/Mock::/',
                '/@mock/',
                '/createMock\(/',
            ],
            'javascript' => [
                '/jest\.mock\(/',
                '/\.mockReturnValue\(/',
                '/\.mockImplementation\(/',
            ],
            'typescript' => [
                '/jest\.mock\(/',
                '/\.mockReturnValue\(/',
                '/\.mockImplementation\(/',
            ],
        ];
        
        $patterns = $mockPatterns[$language] ?? $mockPatterns['php'];
        
        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $testCode)) {
                return [
                    'passed' => true,
                    'message' => '',
                ];
            }
        }
        
        return [
            'passed' => false,
            'message' => 'No mocking detected but code has dependencies: ' . implode(', ', $dependencies),
        ];
    }

    /**
     * Check for edge case testing
     */
    protected function checkEdgeCases(string $testCode, array $edgeCases): array
    {
        $edgeCasePatterns = [
            '/null/',
            '/empty/',
            '/invalid/',
            '/error/',
            '/exception/',
            '/throw/',
            '/fail/',
        ];
        
        foreach ($edgeCasePatterns as $pattern) {
            if (preg_match($pattern, $testCode)) {
                return [
                    'passed' => true,
                    'message' => '',
                ];
            }
        }
        
        return [
            'passed' => false,
            'message' => 'No edge case tests detected - should test null, empty, invalid inputs',
        ];
    }

    /**
     * Check test naming conventions
     */
    protected function checkTestNaming(string $testCode, string $language): array
    {
        $patterns = [
            'php' => '/public function test_[a-z_]+\(\)|it\([\'"][a-z\s]+[\'"]/i',
            'javascript' => '/it\([\'"][a-z\s]+[\'"]|test\([\'"][a-z\s]+[\'"]/i',
            'typescript' => '/it\([\'"][a-z\s]+[\'"]|test\([\'"][a-z\s]+[\'"]/i',
        ];
        
        $pattern = $patterns[$language] ?? $patterns['php'];
        
        if (preg_match($pattern, $testCode)) {
            return [
                'passed' => true,
                'message' => '',
            ];
        }
        
        return [
            'passed' => false,
            'message' => 'Test naming could be more descriptive',
        ];
    }

    /**
     * Check for setup/teardown methods
     */
    protected function checkSetup(string $testCode, string $language): array
    {
        $patterns = [
            'php' => [
                '/protected function setUp\(\)/',
                '/beforeEach\(/',
            ],
            'javascript' => [
                '/beforeEach\(/',
                '/beforeAll\(/',
            ],
            'typescript' => [
                '/beforeEach\(/',
                '/beforeAll\(/',
            ],
        ];
        
        $languagePatterns = $patterns[$language] ?? $patterns['php'];
        
        // Setup is optional, so we don't penalize too much
        foreach ($languagePatterns as $pattern) {
            if (preg_match($pattern, $testCode)) {
                return [
                    'passed' => true,
                    'message' => '',
                ];
            }
        }
        
        return [
            'passed' => false,
            'message' => 'Consider using setup methods for better test organization',
        ];
    }

    /**
     * Count number of test cases
     */
    protected function countTests(string $testCode, string $language): int
    {
        $patterns = [
            'php' => [
                '/public function test_/',
                '/it\([\'"]/',
            ],
            'javascript' => [
                '/it\([\'"]/',
                '/test\([\'"]/',
            ],
            'typescript' => [
                '/it\([\'"]/',
                '/test\([\'"]/',
            ],
        ];
        
        $languagePatterns = $patterns[$language] ?? $patterns['php'];
        
        $count = 0;
        foreach ($languagePatterns as $pattern) {
            $count += preg_match_all($pattern, $testCode);
        }
        
        return $count;
    }

    /**
     * Generate quality report
     */
    public function generateReport(array $validation): string
    {
        $score = $validation['quality_score'];
        $grade = $this->getGrade($score);
        
        $report = "Quality Score: {$score}/100 ({$grade})\n";
        $report .= "Test Cases: {$validation['test_count']}\n";
        
        if (!empty($validation['issues'])) {
            $report .= "\nIssues:\n";
            foreach ($validation['issues'] as $issue) {
                $report .= "- {$issue}\n";
            }
        } else {
            $report .= "\nNo issues found - excellent test quality!\n";
        }
        
        return $report;
    }

    /**
     * Get letter grade from score
     */
    protected function getGrade(int $score): string
    {
        if ($score >= 90) return 'A';
        if ($score >= 80) return 'B';
        if ($score >= 70) return 'C';
        if ($score >= 60) return 'D';
        return 'F';
    }
}
