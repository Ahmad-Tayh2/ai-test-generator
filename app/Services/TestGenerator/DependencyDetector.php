<?php

namespace App\Services\TestGenerator;

class DependencyDetector
{
    /**
     * Generate mocking instructions based on detected dependencies
     */
    public function generateMockingInstructions(array $dependencies, string $framework): string
    {
        if (empty($dependencies)) {
            return '';
        }

        $instructions = "\n\n## MOCKING REQUIREMENTS\n";
        $instructions .= "The following dependencies MUST be mocked in the tests:\n\n";

        foreach ($dependencies as $dependency) {
            $instructions .= $this->getMockingInstruction($dependency, $framework);
        }

        return $instructions;
    }

    /**
     * Get specific mocking instruction for a dependency
     */
    protected function getMockingInstruction(string $dependency, string $framework): string
    {
        if ($framework === 'laravel') {
            return $this->getLaravelMockingInstruction($dependency);
        }

        return $this->getGenericMockingInstruction($dependency);
    }

    /**
     * Laravel-specific mocking instructions
     */
    protected function getLaravelMockingInstruction(string $dependency): string
    {
        $instructions = [
            'Database' => <<<'MOCK'
### Database Mocking
```php
// Use in-memory SQLite database for feature tests
use Illuminate\Foundation\Testing\RefreshDatabase;

class MyTest extends TestCase
{
    use RefreshDatabase;
    
    public function test_example()
    {
        // Use factories to create test data
        $user = User::factory()->create();
        
        // Or mock specific queries
        DB::shouldReceive('table')->andReturn($mockQuery);
    }
}
```

MOCK,
            'Cache' => <<<'MOCK'
### Cache Mocking
```php
use Illuminate\Support\Facades\Cache;

Cache::shouldReceive('get')
    ->with('key')
    ->andReturn('mocked_value');
    
Cache::shouldReceive('put')
    ->once()
    ->andReturn(true);
```

MOCK,
            'Http' => <<<'MOCK'
### HTTP Client Mocking
```php
use Illuminate\Support\Facades\Http;

Http::fake([
    'api.example.com/*' => Http::response(['data' => 'mocked'], 200),
    'api.another.com/*' => Http::response(['error' => 'mocked'], 404),
]);

// Or fake all requests
Http::fake();
```

MOCK,
            'Storage' => <<<'MOCK'
### Storage Mocking
```php
use Illuminate\Support\Facades\Storage;

Storage::fake('local');

// Test file operations
Storage::put('file.txt', 'contents');
Storage::assertExists('file.txt');
```

MOCK,
            'Queue' => <<<'MOCK'
### Queue Mocking
```php
use Illuminate\Support\Facades\Queue;

Queue::fake();

// Test queue dispatch
dispatch(new MyJob());

Queue::assertPushed(MyJob::class);
```

MOCK,
            'Mail' => <<<'MOCK'
### Mail Mocking
```php
use Illuminate\Support\Facades\Mail;

Mail::fake();

// Test mail sending
Mail::to($user)->send(new WelcomeEmail());

Mail::assertSent(WelcomeEmail::class);
```

MOCK,
            'Auth' => <<<'MOCK'
### Auth Mocking
```php
use Illuminate\Foundation\Testing\RefreshDatabase;

// For feature tests, use actingAs()
$user = User::factory()->create();
$this->actingAs($user);

// For unit tests, mock Auth facade
Auth::shouldReceive('user')->andReturn($mockUser);
Auth::shouldReceive('check')->andReturn(true);
```

MOCK,
            'Event' => <<<'MOCK'
### Event Mocking
```php
use Illuminate\Support\Facades\Event;

Event::fake();

// Test event dispatch
event(new OrderShipped($order));

Event::assertDispatched(OrderShipped::class);
```

MOCK,
        ];

        return $instructions[$dependency] ?? '';
    }

    /**
     * Generic mocking instructions (non-Laravel)
     */
    protected function getGenericMockingInstruction(string $dependency): string
    {
        $instructions = [
            'Database' => <<<'MOCK'
### Database Mocking
- Mock database connections and queries
- Use in-memory database (SQLite) for integration tests
- Stub database responses for unit tests

MOCK,
            'Http' => <<<'MOCK'
### HTTP Mocking
- Mock all external HTTP/API calls
- Return predictable responses
- Test both success and error scenarios

MOCK,
            'Storage' => <<<'MOCK'
### File System Mocking
- Mock file operations (read, write, delete)
- Use temporary directories for integration tests
- Don't create actual files in unit tests

MOCK,
        ];

        return $instructions[$dependency] ?? "### {$dependency} Mocking\n- Mock {$dependency} operations\n\n";
    }

    /**
     * Generate setup instructions for tests
     */
    public function generateSetupInstructions(array $analysis): string
    {
        $instructions = '';

        if ($analysis['test_type'] === 'feature' && $analysis['framework'] === 'laravel') {
            $instructions .= "\n## TEST SETUP\n";
            $instructions .= "```php\n";
            $instructions .= "use Tests\TestCase;\n";
            
            if (in_array('Database', $analysis['dependencies'])) {
                $instructions .= "use Illuminate\Foundation\Testing\RefreshDatabase;\n";
            }
            
            $instructions .= "\nclass {ClassName}Test extends TestCase\n{\n";
            
            if (in_array('Database', $analysis['dependencies'])) {
                $instructions .= "    use RefreshDatabase;\n\n";
            }
            
            $instructions .= "    protected function setUp(): void\n";
            $instructions .= "    {\n";
            $instructions .= "        parent::setUp();\n";
            
            if ($analysis['needs_factories']) {
                $instructions .= "        // Create test data using factories\n";
            }
            
            if (in_array('Auth', $analysis['dependencies'])) {
                $instructions .= "        \$this->user = User::factory()->create();\n";
                $instructions .= "        \$this->actingAs(\$this->user);\n";
            }
            
            $instructions .= "    }\n";
            $instructions .= "}\n";
            $instructions .= "```\n";
        }

        return $instructions;
    }

    /**
     * Generate coverage instructions
     */
    public function generateCoverageInstructions(string $complexity, array $edgeCases): string
    {
        $instructions = "\n## COVERAGE REQUIREMENTS\n";
        $instructions .= "Ensure **Statement Coverage** and **Branch Coverage**:\n\n";
        $instructions .= "1. Test ALL code paths (every if, else, switch case)\n";
        $instructions .= "2. Test ALL public methods\n";
        $instructions .= "3. Test edge cases:\n";
        
        foreach ($edgeCases as $edgeCase) {
            $instructions .= "   - {$edgeCase}\n";
        }
        
        if (empty($edgeCases)) {
            $instructions .= "   - null/empty inputs\n";
            $instructions .= "   - invalid data types\n";
            $instructions .= "   - boundary conditions\n";
        }
        
        $instructions .= "4. Test success scenarios\n";
        $instructions .= "5. Test failure/error scenarios\n";
        
        if ($complexity === 'high') {
            $instructions .= "\n**NOTE**: High complexity detected. Focus on critical paths first.\n";
        }
        
        return $instructions;
    }

    /**
     * Generate quality requirements
     */
    public function generateQualityRequirements(): string
    {
        return <<<'QUALITY'

## QUALITY REQUIREMENTS
Each test MUST have:
1. Clear, descriptive test name (test_method_name_with_scenario)
2. Arrange-Act-Assert (AAA) pattern
3. At least ONE assertion per test
4. Proper setup and teardown if needed
5. Comments explaining complex test scenarios

Example:
```php
public function test_user_can_update_profile_with_valid_data()
{
    // Arrange: Setup test data
    $user = User::factory()->create();
    $data = ['name' => 'New Name'];
    
    // Act: Execute the method
    $result = $user->updateProfile($data);
    
    // Assert: Verify the outcome
    $this->assertTrue($result);
    $this->assertEquals('New Name', $user->fresh()->name);
}
```

QUALITY;
    }
}
