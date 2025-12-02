<?php

namespace App\Services\TestGenerator;

class PromptBuilder
{
    public function buildPrompt(
        string $code,
        string $language,
        string $framework,
        string $filename,
        array $analysis = []
    ): string {
        $basePrompt = $this->getBasePrompt();
        $languageInstructions = $this->getLanguageInstructions($language, $framework, $analysis);
        
        // Add smart analysis-based instructions
        $analysisInstructions = '';
        if (!empty($analysis)) {
            $analysisInstructions = $this->buildAnalysisInstructions($analysis);
        }
        
        return <<<PROMPT
{$basePrompt}

{$languageInstructions}

{$analysisInstructions}

## Source Code to Test
**Filename:** `{$filename}`
**Language:** {$language}
**Framework:** {$framework}

```{$language}
{$code}
```

## Requirements:
1. Generate comprehensive tests with **Statement + Branch Coverage**
2. Use proper mocking for dependencies
3. Test edge cases and error scenarios
4. Follow {$framework} best practices
5. Include setup and teardown if needed
6. Add descriptive test names
7. Ensure each test has clear assertions

## Output Format:
Return ONLY the test code, properly formatted and ready to use.
Do NOT include explanations, markdown formatting, or any additional text.
Start directly with the test file code.
PROMPT;
    }

    /**
     * Build instructions based on code analysis
     */
    protected function buildAnalysisInstructions(array $analysis): string
    {
        $detector = new DependencyDetector();
        $instructions = '';
        
        // Add mocking instructions
        if (!empty($analysis['dependencies'])) {
            $instructions .= $detector->generateMockingInstructions(
                $analysis['dependencies'],
                $analysis['framework'] ?? 'generic'
            );
        }
        
        // Add setup instructions
        if (!empty($analysis['test_type'])) {
            $instructions .= $detector->generateSetupInstructions($analysis);
        }
        
        // Add coverage instructions
        if (isset($analysis['complexity']) || !empty($analysis['edge_cases'])) {
            $instructions .= $detector->generateCoverageInstructions(
                $analysis['complexity'] ?? 'low',
                $analysis['edge_cases'] ?? []
            );
        }
        
        // Add quality requirements
        $instructions .= $detector->generateQualityRequirements();
        
        return $instructions;
    }

    protected function getBasePrompt(): string
    {
        return <<<'BASE'
You are an expert software testing engineer specialized in generating high-quality unit tests.
Your task is to analyze the provided source code and generate comprehensive, production-ready tests.
BASE;
    }

    protected function getLanguageInstructions(string $language, string $framework, array $analysis = []): string
    {
        return match(strtolower($language)) {
            'php' => $this->getPhpInstructions($framework, $analysis),
            'javascript', 'js' => $this->getJavaScriptInstructions($framework),
            'typescript', 'ts' => $this->getTypeScriptInstructions($framework),
            default => $this->getGenericInstructions($framework),
        };
    }

    protected function getPhpInstructions(string $framework, array $analysis = []): string
    {
        $isPest = strtolower($framework) === 'pest';
        $isLaravel = strtolower($framework) === 'laravel';
        
        // Determine test type
        $testType = $analysis['test_type'] ?? 'unit';
        
        if ($isPest) {
            return <<<'PHP'
## PHP/Pest Testing Instructions:
- Use Pest syntax (it(), expect(), etc.)
- Group related tests using describe() blocks
- Use beforeEach() and afterEach() for setup/teardown
- Mock dependencies using Mockery
- Follow PSR-12 coding standards
- Use proper type hints and return types
- Test both happy paths and exceptions

Example structure:
```php
<?php

use App\YourClass;

beforeEach(function () {
    // Setup
});

it('does something', function () {
    expect(true)->toBeTrue();
});

it('handles errors', function () {
    expect(fn() => throw new Exception())->toThrow(Exception::class);
});
```
PHP;
        }
        
        // Laravel Feature Test
        if ($isLaravel && $testType === 'feature') {
            return <<<'PHP'
## Laravel Feature Testing Instructions:
- Place test in tests/Feature directory
- Extend Tests\TestCase class
- Use RefreshDatabase trait for database tests
- Use actingAs() for authenticated requests
- Test HTTP routes and responses
- Use factories for test data
- Assert JSON responses and database state
- Test middleware and authorization

Example structure:
```php
<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use App\Models\User;

class YourFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_perform_action()
    {
        $user = User::factory()->create();
        
        $response = $this->actingAs($user)->postJson('/api/endpoint', [
            'key' => 'value'
        ]);
        
        $response->assertStatus(200)
                 ->assertJson(['success' => true]);
                 
        $this->assertDatabaseHas('table', ['key' => 'value']);
    }
}
```
PHP;
        }

        // Laravel Unit Test or generic PHPUnit
        return <<<'PHP'
## PHP/PHPUnit Testing Instructions:
- Extend TestCase class
- Use setUp() and tearDown() methods
- Create test methods prefixed with 'test'
- Use PHPUnit assertions (assertEquals, assertTrue, etc.)
- Mock dependencies using PHPUnit mocks or Mockery
- Follow PSR-12 coding standards
- Add @test annotation or test prefix

Example structure:
```php
<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

class YourClassTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Setup
    }

    public function test_it_does_something()
    {
        $this->assertTrue(true);
    }
}
```
PHP;
    }

    protected function getJavaScriptInstructions(string $framework): string
    {
        return <<<'JS'
## JavaScript/Jest Testing Instructions:
- Use describe() and it() blocks
- Use beforeEach() and afterEach() for setup
- Mock modules using jest.mock()
- Use expect() assertions
- Test async code with async/await
- Cover edge cases and errors

Example structure:
```javascript
describe('YourClass', () => {
    beforeEach(() => {
        // Setup
    });

    it('should do something', () => {
        expect(true).toBe(true);
    });

    it('should handle errors', () => {
        expect(() => throwError()).toThrow();
    });
});
```
JS;
    }

    protected function getTypeScriptInstructions(string $framework): string
    {
        return <<<'TS'
## TypeScript/Jest Testing Instructions:
- Use proper TypeScript types
- Import types and interfaces
- Use describe() and it() blocks
- Mock with jest.mock() and type assertions
- Test type safety scenarios
- Use beforeEach() for setup

Example structure:
```typescript
import { YourClass } from './YourClass';

describe('YourClass', () => {
    let instance: YourClass;

    beforeEach(() => {
        instance = new YourClass();
    });

    it('should do something', () => {
        expect(instance.method()).toBe(expected);
    });
});
```
TS;
    }

    protected function getGenericInstructions(string $framework): string
    {
        return <<<GENERIC
## General Testing Instructions for {$framework}:
- Follow {$framework} conventions
- Use appropriate assertions
- Mock external dependencies
- Test edge cases and errors
- Write clear, descriptive test names
- Ensure tests are independent
GENERIC;
    }
}
