# Smart Test Generation Features

## Overview

The test generator now includes intelligent analysis and automatic configuration to generate high-quality tests without requiring any user input. The system automatically detects:

-   **Framework**: Laravel, Symfony, Express, NestJS, or Plain
-   **File Type**: Controller, Model, Service, Repository, Helper
-   **Test Type**: Feature tests for controllers, Unit tests for everything else
-   **Dependencies**: Database, Cache, Http, Storage, Queue, Mail, Auth, Event
-   **Complexity**: Low, Medium, High (based on cyclomatic complexity)
-   **Edge Cases**: Null values, empty arrays, division by zero, invalid types, etc.

## Features Implemented

### 1. CodeAnalyzer Service

**Location**: `app/Services/TestGenerator/CodeAnalyzer.php`

Analyzes source code to extract metadata and make intelligent decisions:

```php
$analysis = $codeAnalyzer->analyze($content, $filename, $language);

// Returns:
[
    'framework' => 'laravel',           // Auto-detected framework
    'file_type' => 'controller',        // Controller, Model, Service, etc.
    'test_type' => 'feature',           // Feature or Unit test
    'complexity' => 'medium',           // Low, Medium, High
    'dependencies' => [                 // What needs mocking
        'Database', 'Cache', 'Http'
    ],
    'needs_mocking' => true,            // Whether mocks are needed
    'needs_factories' => true,          // Whether factories are needed
    'edge_cases' => [                   // Edge cases to test
        'null values', 'empty arrays'
    ],
    'warnings' => [                     // Important notices
        'Uses database - tests will use in-memory database'
    ]
]
```

**Detection Patterns**:

-   **Laravel**: `use Illuminate\\`, `extends Controller`, `extends Model`
-   **Symfony**: `use Symfony\\`, `Symfony\\Component`
-   **Express**: `from 'express'`, `require('express')`
-   **Controllers**: `extends Controller`, `class.*Controller`
-   **Models**: `extends Model`, `use.*Eloquent`
-   **Services**: `class.*Service`

### 2. DependencyDetector Service

**Location**: `app/Services/TestGenerator/DependencyDetector.php`

Generates detailed mocking instructions based on detected dependencies:

```php
$instructions = $detector->generateMockingInstructions($dependencies, $framework);
```

**Supported Dependencies**:

-   **Database**: `DB::`, `->save()`, `->create()`, `->update()`
-   **Cache**: `Cache::`, `cache()`
-   **Http**: `Http::`, `curl_`, `file_get_contents.*http`
-   **Storage**: `Storage::`, `file_put_contents`, `fopen()`
-   **Queue**: `Queue::`, `dispatch()`
-   **Mail**: `Mail::`
-   **Auth**: `Auth::`, `$request->user()`
-   **Event**: `Event::`, `event()`

**Laravel-Specific Mocking**:

-   Provides complete code examples for each dependency
-   Uses Laravel testing best practices (RefreshDatabase, Facades, Factories)
-   Includes assertions and verification patterns

### 3. Enhanced PromptBuilder

**Location**: `app/Services/TestGenerator/PromptBuilder.php`

Now generates framework-aware prompts with:

```php
$prompt = $promptBuilder->buildPrompt($code, $language, $framework, $filename, $analysis);
```

**Enhancements**:

-   **Framework Detection**: Switches between Laravel Feature/Unit tests based on file type
-   **Mocking Instructions**: Automatically includes mocking code for detected dependencies
-   **Coverage Requirements**: Enforces Statement + Branch Coverage
-   **Setup Instructions**: Generates proper setUp() methods with RefreshDatabase, actingAs(), etc.
-   **Quality Requirements**: Adds AAA pattern, assertion requirements, naming conventions

**Example for Laravel Controller**:

```php
// Automatically generates:
- tests/Feature/UserControllerTest.php
- RefreshDatabase trait
- Factory usage for test data
- actingAs() for authentication
- JSON response assertions
- Database state assertions
```

### 4. TestQualityValidator Service

**Location**: `app/Services/TestGenerator/TestQualityValidator.php`

Validates generated test quality and provides scoring:

```php
$validation = $qualityValidator->validate($testCode, $language, $analysis);

// Returns:
[
    'quality_score' => 85,              // 0-100 score
    'test_count' => 5,                  // Number of tests
    'has_assertions' => true,           // Tests have assertions
    'has_mocks' => true,                // Mocks are present
    'has_edge_cases' => true,           // Edge cases tested
    'has_proper_naming' => true,        // Good test names
    'has_setup' => true,                // Setup methods present
    'issues' => []                      // Quality issues found
]
```

**Quality Criteria**:

-   **Assertions** (-30 points): Tests must have assertions
-   **Mocks** (-20 points): Dependencies must be mocked
-   **Edge Cases** (-15 points): Must test null, empty, invalid inputs
-   **Naming** (-10 points): Descriptive test names
-   **Setup** (-10 points): Proper setUp() methods
-   **Test Count** (-15 points): At least 3 test cases

**Grading**:

-   A (90-100): Excellent
-   B (80-89): Good
-   C (70-79): Acceptable
-   D (60-69): Needs Improvement
-   F (0-59): Poor

### 5. Controller Integration

**Location**: `app/Http/Controllers/Api/TestGenerationController.php`

The `generateFromFile()` method now:

1. **Analyzes Code** before generation
2. **Builds Intelligent Prompt** with analysis
3. **Validates Quality** after generation
4. **Returns Rich Metadata** including:
    - File type and complexity
    - Dependencies detected
    - Quality score and grade
    - Test type (Feature vs Unit)
    - Warnings for user awareness

## API Response Example

```json
{
    "success": true,
    "test_code": "<?php\n\nnamespace Tests\\Feature...",
    "metadata": {
        "original_filename": "UserController.php",
        "test_filename": "UserControllerTest.php",
        "language": "php",
        "framework": "laravel",
        "lines_of_code": 75,
        "test_lines_of_code": 120,
        "functions_count": 5,
        "test_cases_generated": 8,
        "processing_time_seconds": 12.45,
        "syntax_valid": true,
        "validation_errors": null,
        "file_type": "controller",
        "test_type": "feature",
        "complexity": "medium",
        "dependencies": ["Database", "Cache", "Http"],
        "quality_score": 90,
        "quality_grade": "A - Excellent",
        "warnings": [
            "Uses database - tests will use in-memory database",
            "Makes external API calls - tests will mock HTTP responses"
        ]
    },
    "download_url": "http://localhost:8000/api/tests/download/abc-123",
    "job_id": "abc-123"
}
```

## Coverage Types Explained

### Statement Coverage (Line Coverage)

Every line of code is executed at least once.

**Example**:

```php
function divide($a, $b) {
    if ($b === 0) {
        return null;  // Line 3
    }
    return $a / $b;   // Line 5
}

// Test both lines:
test('handles zero divisor')      // Tests line 3
test('divides numbers correctly') // Tests line 5
```

### Branch Coverage (Decision Coverage)

Every possible branch (if/else, true/false) is tested.

**Example**:

```php
if ($user->isAdmin()) {
    // Branch A
} else {
    // Branch B
}

// Test both branches:
test('admin user access')    // Tests Branch A
test('regular user access')  // Tests Branch B
```

## How It Works: User Perspective

### User Flow (No Configuration Needed)

1. **Upload File**: User uploads `UserController.php`

2. **Automatic Detection**:

    - ✅ Framework: Laravel
    - ✅ Type: Controller → Generate Feature Test
    - ✅ Dependencies: Database, Cache, Http
    - ✅ Complexity: Medium

3. **Smart Generation**:

    - Uses `RefreshDatabase` trait
    - Mocks `Cache::` and `Http::` facades
    - Creates test data with `User::factory()`
    - Tests all HTTP endpoints (index, show, store, update, destroy)
    - Includes edge cases (validation errors, not found, etc.)
    - Adds proper assertions for JSON responses and database state

4. **Quality Validation**:

    - Score: 90/100 (A - Excellent)
    - 8 test cases generated
    - All dependencies mocked
    - Edge cases covered

5. **User Receives**:
    - Ready-to-use test code
    - Quality grade and score
    - Warnings about database/API usage
    - Download link

## Example: Laravel Controller

**Input**: `UserController.php` (with DB, Cache, Http dependencies)

**Smart Detection Output**:

```
Framework: laravel
File Type: controller
Test Type: feature (because it's a controller)
Complexity: low
Dependencies: Database, Cache, Http
Needs Factories: Yes
Edge Cases: null values, empty arrays, division by zero
Warnings:
  - Uses database - tests will use in-memory database
  - Makes external API calls - tests will mock HTTP responses
```

**Generated Test** (automatically includes):

-   `tests/Feature/UserControllerTest.php`
-   `RefreshDatabase` trait
-   `Http::fake()` for API mocking
-   `Cache::fake()` for cache mocking
-   `User::factory()` for test data
-   8 test methods covering all endpoints
-   Edge case tests (validation, not found, errors)
-   Quality Score: 90/100

## Technical Details

### File Type Detection

```php
// Controller
preg_match('/Controller\s*{/', $content)
preg_match('/class.*Controller/', $content)

// Model
preg_match('/extends Model/', $content)

// Service
preg_match('/Service\s*{/', $content)
```

### Complexity Calculation

```php
// Count decision points
$complexity += preg_match_all('/\b(if|for|while|foreach|case|catch)\b/', $content);
$complexity += preg_match_all('/(\&\&|\|\|)/', $content);
$complexity += preg_match_all('/\?/', $content); // Ternary

// Low: < 10, Medium: 10-19, High: >= 20
```

### Dependency Detection

```php
// Database
preg_match('/DB::/', $content)
preg_match('/\$this->.*->save\(\)/', $content)

// Cache
preg_match('/Cache::/', $content)

// Http
preg_match('/Http::/', $content)
```

## Benefits

### For Users

-   ✅ **Zero Configuration**: Upload and go
-   ✅ **Smart Defaults**: Framework and test type auto-detected
-   ✅ **High Quality**: Enforced coverage and quality standards
-   ✅ **Ready to Use**: Tests work out of the box
-   ✅ **Transparency**: See quality score and warnings

### For Developers

-   ✅ **Maintainable**: Clear separation of concerns
-   ✅ **Extensible**: Easy to add new frameworks/patterns
-   ✅ **Testable**: Each service can be tested independently
-   ✅ **Observable**: Rich metadata for monitoring/analytics

## Future Enhancements

Potential additions (not implemented):

-   Path Coverage (test all possible execution paths)
-   Condition Coverage (test all boolean sub-expressions)
-   Multiple file analysis (detect inter-file dependencies)
-   Custom mocking strategies
-   Performance test generation
-   Integration test generation
