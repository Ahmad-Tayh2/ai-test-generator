# 🚀 Fast & Accurate Test Generation - Implementation Plan

**Project**: AI Test Generator - Latency & Accuracy Optimization  
**Goal**: Reduce generation time from 70-120s to 5-15s while maintaining 90%+ accuracy  
**Approach**: Local parsing + Test path computation + Parallel LLM calls  
**Start Date**: December 2, 2025  
**Status**: 🟢 Ready to Start

---

## 🎯 Expected Results

### **Before (Current)**

-   **Latency**: 70-120 seconds for 1000-line files
-   **Accuracy**: ~75% (LLM hallucinates, misses edge cases)
-   **Cost**: $0.03-0.08 per file
-   **Approach**: Single LLM call with full file context

### **After (New)**

-   **Latency**: 5-15 seconds for 1000-line files ⚡ (5-10x faster)
-   **Accuracy**: 90-95% (structured test paths, local analysis)
-   **Cost**: $0.02-0.05 per file 💰 (30-40% cheaper using Ollama)
-   **Approach**: Local parsing → Ollama analysis → Parallel Gemini generation

---

## 🏗️ Architecture Overview

```
┌─────────────────────────────────────────────────────────────────┐
│ INPUT: Source File (PHP/JS/TS)                                  │
└─────────────────────────────────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────────┐
│ ⚡ PHASE 1: Local AST Parsing (5-30ms) - NO LLM                 │
│ Tool: nikic/php-parser                                          │
│ Extract:                                                        │
│  ✓ Functions (name, signature, body, docblock)                 │
│  ✓ Classes (properties, methods, traits, extends)              │
│  ✓ Dependencies (DB, Cache, Http, Queue, etc.)                 │
│  ✓ Complexity (branches, loops, conditions)                    │
│  ✓ External calls (API calls, file operations)                 │
└─────────────────────────────────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────────┐
│ ⚡ PHASE 2: Local Test Path Computation (10-50ms) - NO LLM      │
│ Analyze each function's AST:                                    │
│  ✓ If conditions → test both branches                          │
│  ✓ Loops → test empty, single, multiple items                  │
│  ✓ Try-catch → test success + exception paths                  │
│  ✓ Early returns → test each return scenario                   │
│  ✓ Null checks → test null + valid values                      │
│                                                                 │
│ Output per function:                                            │
│ {                                                               │
│   "function": "createUser",                                     │
│   "test_scenarios": [                                           │
│     {"type": "happy_path", "params": {...}},                    │
│     {"type": "validation_error", "params": {...}},              │
│     {"type": "duplicate_email", "params": {...}}                │
│   ],                                                            │
│   "mocks_needed": ["UserRepository", "EmailService"],           │
│   "edge_cases": ["empty_name", "null_email", "sql_injection"]  │
│ }                                                               │
└─────────────────────────────────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────────┐
│ 🤖 PHASE 3: Ollama Enrichment (2-3s total) - FREE              │
│ Model: qwen2.5-coder:7b-instruct (LOCAL)                        │
│ For each function (batched 5 at a time):                        │
│  ✓ Validate test scenarios (are they complete?)                │
│  ✓ Suggest additional edge cases                               │
│  ✓ Identify domain-specific test patterns                      │
│  ✓ Enrich mock specifications                                  │
│                                                                 │
│ Input: Function + Test Paths from Phase 2                      │
│ Output: Enhanced Test Plan JSON                                │
└─────────────────────────────────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────────┐
│ 💎 PHASE 4: Parallel Gemini Test Generation (3-8s total)       │
│ Model: gemini-2.0-flash-exp (FAST + CHEAP)                     │
│ Batch functions into groups (total lines < 300 per batch)       │
│ Run 3-5 batches IN PARALLEL via Laravel Jobs                   │
│                                                                 │
│ Each batch receives:                                            │
│  • Function source code                                         │
│  • Enhanced test plan from Phase 3                             │
│  • Class context (imports, properties, dependencies)           │
│  • Framework requirements (PHPUnit/Pest/Jest)                  │
│                                                                 │
│ Focused prompt: "Generate ONLY test methods for these          │
│ scenarios. No explanations. No analysis."                       │
│                                                                 │
│ Output: Raw test methods (one batch per function group)        │
└─────────────────────────────────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────────┐
│ ✅ PHASE 5: Local Validation (50-100ms) - NO LLM               │
│ For each generated test:                                        │
│  ✓ Syntax check: php -l (or tsc/eslint)                        │
│  ✓ Quality score: assertions count, mock usage, edge cases     │
│  ✓ Coverage check: all scenarios from test plan covered?       │
│                                                                 │
│ If syntax error OR quality < 70:                                │
│  → Retry with Gemini (max 1 retry) with error feedback         │
│  → If still fails: mark as "needs_manual_review"               │
└─────────────────────────────────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────────┐
│ 🔧 PHASE 6: Test Assembly (10-20ms)                            │
│  ✓ Merge all test methods into single class                    │
│  ✓ Add class header (namespace, imports, extends TestCase)     │
│  ✓ Deduplicate setup/teardown methods                          │
│  ✓ Organize by test type (unit/feature/integration)            │
│  ✓ Add comments for skipped large functions (>300 lines)       │
│  ✓ Format with proper indentation                              │
└─────────────────────────────────────────────────────────────────┘
                         ↓
┌─────────────────────────────────────────────────────────────────┐
│ 📦 OUTPUT: Complete Test File Ready to Run                     │
│ Metadata: tokens_used, cost, processing_time, quality_score    │
└─────────────────────────────────────────────────────────────────┘
```

---

## 📋 Implementation Checklist

### **PHASE 1: Setup & Configuration** ✅ COMPLETED

#### ☑ Task 1.1: Install & Configure nikic/php-parser

**Description**: Set up PHP AST parser for local code analysis  
**Time**: 30 minutes  
**Status**: ✅ COMPLETED
**Files**:

-   nikic/php-parser v5.6.2 verified installed
-   Tested basic parsing successfully

**Success Criteria**: ✅ Parser can extract functions from a sample PHP file

---

#### ☑ Task 1.2: Configure Ollama Service

**Description**: Set up local Ollama for free code analysis  
**Time**: 20 minutes  
**Status**: ✅ COMPLETED
**Files**:

-   Ollama running on localhost:11434
-   qwen2.5-coder:7b-instruct model available
-   Tested successfully (responds in ~1 second)

**Success Criteria**: ✅ Ollama responds with code analysis

---

#### ☑ Task 1.3: Update Gemini Configuration for Parallel Calls

**Description**: Configure Gemini Flash for fast parallel generation  
**Time**: 15 minutes  
**Status**: ✅ COMPLETED
**Files**:

-   `config/gemini.php` - Added flash model config
-   `.env` - Added `GEMINI_FLASH_MODEL=gemini-2.0-flash-exp`
-   `.env.example` - Updated with new variables

**Success Criteria**: ✅ Can make parallel Gemini API calls

---

### **PHASE 2: Core Services - Local Parsing** ⏳ READY TO START

#### ☐ Task 2.1: Create PhpAstParser Service

**Description**: Build service to parse PHP files using nikic/php-parser  
**Time**: 3-4 hours  
**Files to Create**:

-   `app/Services/TestGenerator/PhpAstParser.php`

**Key Methods**:

```php
class PhpAstParser
{
    // Parse PHP file into AST
    public function parse(string $code): array

    // Extract all functions with metadata
    public function extractFunctions(array $ast): array
    // Returns: [
    //   [
    //     'name' => 'createUser',
    //     'signature' => 'public function createUser(array $data): User',
    //     'params' => [['name' => 'data', 'type' => 'array']],
    //     'return_type' => 'User',
    //     'body' => '...',
    //     'docblock' => '...',
    //     'start_line' => 45,
    //     'end_line' => 78,
    //     'visibility' => 'public',
    //   ]
    // ]

    // Extract class metadata
    public function extractClassInfo(array $ast): array
    // Returns: [
    //   'name' => 'UserController',
    //   'namespace' => 'App\\Http\\Controllers',
    //   'extends' => 'Controller',
    //   'implements' => ['AuthorizesRequests'],
    //   'traits' => ['ValidatesRequests'],
    //   'properties' => [...],
    //   'imports' => ['App\\Models\\User', ...],
    // ]

    // Detect dependencies (DB, Cache, Http, etc.)
    public function extractDependencies(array $ast): array

    // Calculate cyclomatic complexity
    public function calculateComplexity(array $functionNode): int
}
```

**Example Usage**:

```php
$parser = new PhpAstParser();
$ast = $parser->parse($fileContent);
$functions = $parser->extractFunctions($ast);
$classInfo = $parser->extractClassInfo($ast);
$dependencies = $parser->extractDependencies($ast);
```

**Testing**:

-   Parse `examples/UserController.php`
-   Extract all functions
-   Verify complexity calculation

**Success Criteria**: Extracts 10+ functions from UserController in <30ms

---

#### ☐ Task 2.2: Create JsAstParser Service (Optional - Start with PHP only)

**Description**: Build service for JavaScript/TypeScript AST parsing  
**Time**: 2-3 hours (SKIP for now, do later)  
**Files to Create**:

-   `app/Services/TestGenerator/JsAstParser.php`

**Note**: Focus on PHP first, add JS/TS support in Phase 7

---

#### ☐ Task 2.3: Create UniversalCodeParser Service

**Description**: Unified interface for all language parsers  
**Time**: 1 hour  
**Files to Create**:

-   `app/Services/TestGenerator/UniversalCodeParser.php`

**Key Methods**:

```php
class UniversalCodeParser
{
    public function __construct(
        protected PhpAstParser $phpParser,
        // protected JsAstParser $jsParser, // Later
    ) {}

    public function parse(string $code, string $language): array
    {
        return match($language) {
            'php' => $this->phpParser->parse($code),
            'javascript', 'typescript' => throw new \Exception('JS parsing coming soon'),
            default => throw new \Exception("Unsupported language: {$language}"),
        };
    }

    public function extractFunctions(string $code, string $language): array
    public function extractClassInfo(string $code, string $language): array
    public function extractDependencies(string $code, string $language): array
}
```

**Success Criteria**: Can parse PHP files via unified interface

---

### **PHASE 3: Test Path Computation** ⏳

#### ☐ Task 3.1: Create TestPathAnalyzer Service

**Description**: Analyze AST to generate test scenarios locally (NO LLM)  
**Time**: 4-5 hours  
**Files to Create**:

-   `app/Services/TestGenerator/TestPathAnalyzer.php`

**Key Methods**:

```php
class TestPathAnalyzer
{
    // Main method: analyze function and generate test paths
    public function analyzeFunction(array $functionData, array $classContext): array
    // Returns: [
    //   'function_name' => 'createUser',
    //   'scenarios' => [
    //     [
    //       'type' => 'happy_path',
    //       'description' => 'Successfully creates user with valid data',
    //       'test_data' => ['name' => 'John', 'email' => 'john@example.com'],
    //       'expected_outcome' => 'User object returned',
    //       'assertions' => ['assertInstanceOf', 'assertDatabaseHas'],
    //     ],
    //     [
    //       'type' => 'validation_error',
    //       'description' => 'Fails when email is missing',
    //       'test_data' => ['name' => 'John', 'email' => ''],
    //       'expected_outcome' => 'ValidationException thrown',
    //       'assertions' => ['expectException'],
    //     ],
    //     [
    //       'type' => 'edge_case',
    //       'description' => 'Handles duplicate email gracefully',
    //       'test_data' => ['name' => 'John', 'email' => 'existing@example.com'],
    //       'expected_outcome' => 'DuplicateEmailException',
    //       'assertions' => ['expectException'],
    //     ],
    //   ],
    //   'mocks_needed' => [
    //     ['class' => 'UserRepository', 'methods' => ['save', 'findByEmail']],
    //     ['class' => 'EmailService', 'methods' => ['sendWelcomeEmail']],
    //   ],
    //   'setup_requirements' => [
    //     'database' => true,
    //     'factories' => ['User'],
    //     'traits' => ['RefreshDatabase'],
    //   ],
    //   'complexity_score' => 45,
    // ]

    // Detect test scenarios from if conditions
    protected function detectBranchScenarios(array $functionNode): array

    // Detect scenarios from loops
    protected function detectLoopScenarios(array $functionNode): array

    // Detect exception scenarios from try-catch
    protected function detectExceptionScenarios(array $functionNode): array

    // Detect early return scenarios
    protected function detectEarlyReturnScenarios(array $functionNode): array

    // Detect mocks needed from method calls
    protected function detectMocksNeeded(array $functionNode): array

    // Generate smart test data based on parameter types
    protected function generateTestData(array $params): array
}
```

**Algorithm for Branch Detection**:

```php
// Example: Analyze this function
public function createUser(array $data): User
{
    if (empty($data['email'])) {
        throw new ValidationException('Email required');
    }

    if ($this->userRepository->findByEmail($data['email'])) {
        throw new DuplicateEmailException();
    }

    $user = $this->userRepository->create($data);
    $this->emailService->sendWelcomeEmail($user);

    return $user;
}

// TestPathAnalyzer detects:
// 1. If empty email → ValidationException (test scenario 1)
// 2. If duplicate email → DuplicateEmailException (test scenario 2)
// 3. Happy path → User created + email sent (test scenario 3)
// 4. Mocks needed: UserRepository, EmailService
```

**Success Criteria**:

-   Generates 3-5 test scenarios per function
-   Identifies all mocks needed
-   Processing time <50ms per function

---

#### ☐ Task 3.2: Create TestPathEnricher Service

**Description**: Validate and enhance test paths using Ollama (free)  
**Time**: 2-3 hours  
**Files to Create**:

-   `app/Services/TestGenerator/TestPathEnricher.php`
-   `app/Services/TestGenerator/OllamaClient.php`

**Key Methods (OllamaClient)**:

```php
class OllamaClient
{
    protected string $baseUrl;
    protected string $model;

    public function __construct()
    {
        $this->baseUrl = config('ollama.base_url', 'http://localhost:11434');
        $this->model = config('ollama.model', 'qwen2.5-coder:7b-instruct');
    }

    // Enrich test paths with AI suggestions
    public function enrichTestPaths(array $testPaths, array $functionData): array

    // Generate request to Ollama
    protected function generate(string $prompt, int $maxTokens = 2048): array

    // Check if Ollama is available
    public function isAvailable(): bool
}
```

**Key Methods (TestPathEnricher)**:

```php
class TestPathEnricher
{
    public function __construct(protected OllamaClient $ollama) {}

    // Enrich test paths with Ollama's suggestions
    public function enrich(array $testPaths, array $functionData): array
    {
        if (!$this->ollama->isAvailable()) {
            // Fallback: return paths as-is if Ollama unavailable
            return $testPaths;
        }

        $prompt = $this->buildEnrichmentPrompt($testPaths, $functionData);
        $response = $this->ollama->enrichTestPaths($testPaths, $functionData);

        return $this->mergeEnrichments($testPaths, $response);
    }

    protected function buildEnrichmentPrompt(array $testPaths, array $functionData): string
    protected function mergeEnrichments(array $original, array $enriched): array
}
```

**Ollama Prompt Example**:

```
You are a code testing expert. Review these test scenarios and suggest improvements.

Function: createUser(array $data): User

Current test scenarios:
1. Happy path: valid data → User created
2. Validation error: empty email → ValidationException
3. Edge case: duplicate email → DuplicateEmailException

Questions:
1. Are there any missing edge cases?
2. Are the mocks sufficient?
3. Any security concerns to test (SQL injection, XSS)?
4. Any performance scenarios to test?

Respond in JSON:
{
  "additional_scenarios": [...],
  "additional_mocks": [...],
  "suggestions": [...]
}
```

**Success Criteria**:

-   Ollama adds 1-2 additional test scenarios per function
-   Processing time: 2-3 seconds for 5 functions
-   Graceful fallback if Ollama unavailable

---

### **PHASE 4: Parallel Test Generation** ⏳

#### ☐ Task 4.1: Create FunctionBatcher Service

**Description**: Smart batching of functions for parallel processing  
**Time**: 2 hours  
**Files to Create**:

-   `app/Services/TestGenerator/FunctionBatcher.php`

**Key Methods**:

```php
class FunctionBatcher
{
    // Batch functions into optimal groups for parallel processing
    public function batch(array $functions, int $maxLinesPerBatch = 300): array
    {
        $batches = [];
        $currentBatch = [];
        $currentLines = 0;

        foreach ($functions as $function) {
            $functionLines = $function['end_line'] - $function['start_line'];
            $complexity = $function['complexity'] ?? 1;

            // Weight: lines * complexity factor
            $weight = $functionLines * (1 + ($complexity / 10));

            // If adding this function exceeds limit, start new batch
            if ($currentLines + $weight > $maxLinesPerBatch && !empty($currentBatch)) {
                $batches[] = $currentBatch;
                $currentBatch = [$function];
                $currentLines = $weight;
            } else {
                $currentBatch[] = $function;
                $currentLines += $weight;
            }
        }

        if (!empty($currentBatch)) {
            $batches[] = $currentBatch;
        }

        return $batches;
    }

    // Calculate optimal batch size based on file size
    public function calculateOptimalBatchSize(int $totalFunctions, int $totalLines): int

    // Estimate parallel job count needed
    public function estimateJobCount(array $batches): int
}
```

**Success Criteria**:

-   Batches 20 functions into 3-5 groups
-   Each batch has <300 lines total
-   Balanced distribution (no batch with 1 function if avoidable)

---

#### ☐ Task 4.2: Refactor GeminiClient for Parallel Calls

**Description**: Update GeminiClient to support parallel generation  
**Time**: 2 hours  
**Files to Update**:

-   `app/Services/TestGenerator/GeminiClient.php`

**New Methods**:

````php
class GeminiClient
{
    // Existing method (keep for backward compatibility)
    public function generateTest(string $prompt, int $maxOutputTokens = null): array

    // NEW: Generate tests from structured test paths (focused prompt)
    public function generateFromTestPaths(
        array $functions,
        array $testPaths,
        string $language,
        string $framework
    ): array
    {
        $prompt = $this->buildFocusedPrompt($functions, $testPaths, $framework);

        // Use Gemini Flash for speed + cost savings
        $model = config('gemini.flash_model', 'gemini-2.0-flash-exp');

        return $this->generate($prompt, $model, 4096); // Smaller max tokens
    }

    // NEW: Build focused prompt (no analysis, just generation)
    protected function buildFocusedPrompt(
        array $functions,
        array $testPaths,
        string $framework
    ): string
    {
        $prompt = "Generate ONLY test methods. No explanations. No analysis.\n\n";
        $prompt .= "Framework: {$framework}\n\n";

        foreach ($functions as $i => $function) {
            $prompt .= "Function {$i}:\n";
            $prompt .= "```php\n{$function['body']}\n```\n\n";
            $prompt .= "Test scenarios:\n";
            $prompt .= json_encode($testPaths[$function['name']], JSON_PRETTY_PRINT);
            $prompt .= "\n\n";
        }

        $prompt .= "Generate test methods for ALL scenarios above.";

        return $prompt;
    }

    // NEW: Regenerate with feedback (for failed validations)
    public function regenerateWithFeedback(
        array $functions,
        array $testPaths,
        string $previousAttempt,
        array $validationErrors
    ): array
}
````

**Success Criteria**:

-   Focused prompts are 50-70% smaller than full-context prompts
-   Response time <3 seconds per batch
-   Token usage reduced by 40-50%

---

#### ☐ Task 4.3: Create ParallelTestGenerationJob

**Description**: Laravel job for parallel test generation  
**Time**: 3 hours  
**Files to Create**:

-   `app/Jobs/GenerateBatchTests.php` (new parallel job)

**Files to Update**:

-   `app/Jobs/ProcessTestGeneration.php` (orchestrator)

**New Job Structure**:

```php
class GenerateBatchTests implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $batchId,
        public array $functions,
        public array $testPaths,
        public string $language,
        public string $framework,
        public string $testGenerationJobId,
    ) {}

    public function handle(GeminiClient $gemini): void
    {
        try {
            // Generate tests for this batch
            $result = $gemini->generateFromTestPaths(
                $this->functions,
                $this->testPaths,
                $this->language,
                $this->framework
            );

            // Store result in cache with batch ID
            Cache::put(
                "batch_result_{$this->batchId}",
                $result,
                now()->addMinutes(10)
            );

            // Notify orchestrator
            event(new BatchCompleted($this->batchId, $this->testGenerationJobId));

        } catch (\Exception $e) {
            Log::error("Batch generation failed", [
                'batch_id' => $this->batchId,
                'error' => $e->getMessage(),
            ]);

            // Store error
            Cache::put("batch_error_{$this->batchId}", $e->getMessage(), now()->addMinutes(10));
        }
    }
}
```

**Updated Orchestrator** (`ProcessTestGeneration.php`):

```php
public function handle(
    UniversalCodeParser $parser,
    TestPathAnalyzer $pathAnalyzer,
    TestPathEnricher $enricher,
    FunctionBatcher $batcher,
    GeminiClient $gemini,
    OutputFormatter $formatter
): void
{
    // Phase 1: Parse code locally (5-30ms)
    $uploadedFile = $this->testGenerationJob->uploadedFile;
    $fileContent = Storage::disk('local')->get($uploadedFile->file_path);

    $ast = $parser->parse($fileContent, $uploadedFile->language);
    $functions = $parser->extractFunctions($fileContent, $uploadedFile->language);
    $classInfo = $parser->extractClassInfo($fileContent, $uploadedFile->language);

    // Phase 2: Compute test paths locally (10-50ms)
    $testPaths = [];
    foreach ($functions as $function) {
        $testPaths[$function['name']] = $pathAnalyzer->analyzeFunction($function, $classInfo);
    }

    // Phase 3: Enrich with Ollama (2-3s, optional)
    foreach ($testPaths as $funcName => $paths) {
        $testPaths[$funcName] = $enricher->enrich($paths, $functions[$funcName]);
    }

    // Phase 4: Batch functions for parallel processing
    $batches = $batcher->batch($functions, 300);

    // Phase 5: Dispatch parallel jobs
    $batchIds = [];
    foreach ($batches as $i => $batch) {
        $batchId = Str::uuid();
        $batchIds[] = $batchId;

        // Extract test paths for this batch
        $batchTestPaths = [];
        foreach ($batch as $func) {
            $batchTestPaths[$func['name']] = $testPaths[$func['name']];
        }

        // Dispatch job
        GenerateBatchTests::dispatch(
            $batchId,
            $batch,
            $batchTestPaths,
            $uploadedFile->language,
            $this->testGenerationJob->framework,
            $this->testGenerationJob->id
        );
    }

    // Phase 6: Wait for all batches to complete (using events)
    $this->waitForBatches($batchIds);

    // Phase 7: Collect and merge results
    $allTests = $this->collectBatchResults($batchIds);

    // Phase 8: Validate and assemble
    $finalTest = $this->assembleTests($allTests, $classInfo, $uploadedFile->language);

    // Save and complete...
}

protected function waitForBatches(array $batchIds): void
{
    $timeout = 60; // 60 seconds max wait
    $start = time();

    while (time() - $start < $timeout) {
        $completed = 0;

        foreach ($batchIds as $batchId) {
            if (Cache::has("batch_result_{$batchId}") || Cache::has("batch_error_{$batchId}")) {
                $completed++;
            }
        }

        if ($completed === count($batchIds)) {
            return; // All done!
        }

        sleep(1); // Wait 1 second before checking again
    }

    throw new \Exception("Batch processing timeout");
}
```

**Success Criteria**:

-   5 batches process in parallel
-   Total processing time: 5-8 seconds
-   All results collected successfully

---

### **PHASE 5: Validation & Quality** ⏳

#### ☐ Task 5.1: Create FastSyntaxValidator Service

**Description**: Lightning-fast syntax validation (no LLM)  
**Time**: 1.5 hours  
**Files to Create**:

-   `app/Services/TestGenerator/FastSyntaxValidator.php`

**Key Methods**:

```php
class FastSyntaxValidator
{
    // Validate PHP syntax using php -l
    public function validatePhp(string $code): array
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
            'time_ms' => 0, // Track validation time
        ];
    }

    // Validate based on language
    public function validate(string $code, string $language): array
    {
        $startTime = microtime(true);

        $result = match($language) {
            'php' => $this->validatePhp($code),
            'javascript', 'js' => $this->validateJavaScript($code),
            'typescript', 'ts' => $this->validateTypeScript($code),
            default => ['valid' => true, 'errors' => []],
        };

        $result['time_ms'] = round((microtime(true) - $startTime) * 1000, 2);

        return $result;
    }
}
```

**Success Criteria**: Validates test file in <50ms

---

#### ☐ Task 5.2: Create TestQualityScorer Service

**Description**: Fast quality scoring without LLM  
**Time**: 2 hours  
**Files to Create**:

-   `app/Services/TestGenerator/TestQualityScorer.php`

**Key Methods**:

```php
class TestQualityScorer
{
    // Score test quality (0-100)
    public function score(string $testCode, array $testPlan, string $language): array
    {
        $score = 0;
        $maxScore = 100;
        $breakdown = [];

        // 1. Assertion count (20 points)
        $assertionCount = $this->countAssertions($testCode, $language);
        $expectedAssertions = $this->countExpectedAssertions($testPlan);
        $assertionScore = min(20, ($assertionCount / max($expectedAssertions, 1)) * 20);
        $score += $assertionScore;
        $breakdown['assertions'] = [
            'score' => $assertionScore,
            'found' => $assertionCount,
            'expected' => $expectedAssertions,
        ];

        // 2. Mock usage (20 points)
        $mockCount = $this->countMocks($testCode, $language);
        $expectedMocks = count($testPlan['mocks_needed'] ?? []);
        $mockScore = min(20, ($mockCount / max($expectedMocks, 1)) * 20);
        $score += $mockScore;
        $breakdown['mocks'] = [
            'score' => $mockScore,
            'found' => $mockCount,
            'expected' => $expectedMocks,
        ];

        // 3. Scenario coverage (30 points)
        $scenarioCoverage = $this->checkScenarioCoverage($testCode, $testPlan);
        $scenarioScore = ($scenarioCoverage / 100) * 30;
        $score += $scenarioScore;
        $breakdown['scenarios'] = [
            'score' => $scenarioScore,
            'coverage_percent' => $scenarioCoverage,
        ];

        // 4. Edge case coverage (20 points)
        $edgeCaseCoverage = $this->checkEdgeCaseCoverage($testCode, $testPlan);
        $edgeCaseScore = ($edgeCaseCoverage / 100) * 20;
        $score += $edgeCaseScore;
        $breakdown['edge_cases'] = [
            'score' => $edgeCaseScore,
            'coverage_percent' => $edgeCaseCoverage,
        ];

        // 5. Test naming quality (10 points)
        $namingScore = $this->scoreNaming($testCode, $language);
        $score += $namingScore;
        $breakdown['naming'] = ['score' => $namingScore];

        return [
            'score' => round($score, 2),
            'max_score' => $maxScore,
            'grade' => $this->getGrade($score),
            'breakdown' => $breakdown,
            'passed' => $score >= 70, // Threshold for acceptance
        ];
    }

    protected function countAssertions(string $testCode, string $language): int
    protected function countMocks(string $testCode, string $language): int
    protected function checkScenarioCoverage(string $testCode, array $testPlan): int
    protected function checkEdgeCaseCoverage(string $testCode, array $testPlan): int
    protected function scoreNaming(string $testCode, string $language): int
    protected function getGrade(float $score): string
}
```

**Success Criteria**:

-   Scoring completes in <100ms
-   Identifies low-quality tests (<70 score)
-   Accurate coverage detection

---

#### ☐ Task 5.3: Implement Retry Logic with Feedback

**Description**: Smart retry for failed/low-quality tests  
**Time**: 1.5 hours  
**Files to Update**:

-   `app/Jobs/ProcessTestGeneration.php`

**Retry Logic**:

```php
protected function validateAndRetry(
    string $testCode,
    array $testPlan,
    array $functionData,
    GeminiClient $gemini
): string
{
    // Syntax validation
    $syntaxResult = $this->syntaxValidator->validate($testCode, $this->language);

    if (!$syntaxResult['valid']) {
        Log::warning("Syntax validation failed, retrying...", [
            'errors' => $syntaxResult['errors'],
        ]);

        // Retry with syntax error feedback
        $feedback = "Syntax errors found:\n" . implode("\n", $syntaxResult['errors']);
        $testCode = $gemini->regenerateWithFeedback($functionData, $testPlan, $testCode, $feedback);

        // Re-validate
        $syntaxResult = $this->syntaxValidator->validate($testCode, $this->language);
        if (!$syntaxResult['valid']) {
            throw new \Exception("Test generation failed after retry: syntax still invalid");
        }
    }

    // Quality scoring
    $qualityResult = $this->qualityScorer->score($testCode, $testPlan, $this->language);

    if (!$qualityResult['passed']) {
        Log::warning("Quality check failed", [
            'score' => $qualityResult['score'],
            'grade' => $qualityResult['grade'],
        ]);

        // If score < 70, retry once
        if ($qualityResult['score'] < 70) {
            $feedback = $this->buildQualityFeedback($qualityResult);
            $testCode = $gemini->regenerateWithFeedback($functionData, $testPlan, $testCode, $feedback);

            // Re-score
            $qualityResult = $this->qualityScorer->score($testCode, $testPlan, $this->language);
        }
    }

    return $testCode;
}

protected function buildQualityFeedback(array $qualityResult): string
{
    $feedback = "Quality issues detected:\n";

    if ($qualityResult['breakdown']['assertions']['found'] < $qualityResult['breakdown']['assertions']['expected']) {
        $feedback .= "- Missing assertions\n";
    }

    if ($qualityResult['breakdown']['mocks']['found'] < $qualityResult['breakdown']['mocks']['expected']) {
        $feedback .= "- Missing mocks\n";
    }

    if ($qualityResult['breakdown']['scenarios']['coverage_percent'] < 80) {
        $feedback .= "- Incomplete scenario coverage\n";
    }

    return $feedback;
}
```

**Success Criteria**:

-   Retry only when necessary (<30% of cases)
-   Quality improves from 65 → 85+ after retry
-   Max 1 retry per batch

---

### **PHASE 6: Test Assembly & Merging** ⏳

#### ☐ Task 6.1: Create TestAssembler Service

**Description**: Merge parallel test results into single file  
**Time**: 2.5 hours  
**Files to Create**:

-   `app/Services/TestGenerator/TestAssembler.php`

**Key Methods**:

```php
class TestAssembler
{
    // Merge multiple test batches into single test class
    public function assemble(
        array $testBatches,
        array $classInfo,
        string $language,
        string $framework
    ): string
    {
        $mergedTests = [];
        $setupMethods = [];
        $teardownMethods = [];
        $imports = new Set();

        // 1. Extract imports from all batches
        foreach ($testBatches as $batch) {
            $batchImports = $this->extractImports($batch['code']);
            $imports->merge($batchImports);
        }

        // 2. Extract and deduplicate setup/teardown
        foreach ($testBatches as $batch) {
            $setup = $this->extractSetup($batch['code']);
            if ($setup) {
                $setupMethods[] = $setup;
            }

            $teardown = $this->extractTeardown($batch['code']);
            if ($teardown) {
                $teardownMethods[] = $teardown;
            }
        }

        $finalSetup = $this->mergeSetupMethods($setupMethods);
        $finalTeardown = $this->mergeTeardownMethods($teardownMethods);

        // 3. Extract test methods
        foreach ($testBatches as $batch) {
            $methods = $this->extractTestMethods($batch['code']);
            $mergedTests = array_merge($mergedTests, $methods);
        }

        // 4. Build final test class
        return $this->buildTestClass(
            $classInfo,
            $imports->toArray(),
            $finalSetup,
            $finalTeardown,
            $mergedTests,
            $framework
        );
    }

    protected function extractImports(string $code): array
    protected function extractSetup(string $code): ?string
    protected function extractTeardown(string $code): ?string
    protected function extractTestMethods(string $code): array
    protected function mergeSetupMethods(array $setups): string
    protected function mergeTeardownMethods(array $teardowns): string

    protected function buildTestClass(
        array $classInfo,
        array $imports,
        string $setup,
        string $teardown,
        array $testMethods,
        string $framework
    ): string
    {
        $output = "<?php\n\n";

        // Namespace
        $testNamespace = $this->generateTestNamespace($classInfo['namespace']);
        $output .= "namespace {$testNamespace};\n\n";

        // Imports
        foreach ($imports as $import) {
            $output .= "use {$import};\n";
        }
        $output .= "\n";

        // Class declaration
        $testClassName = $classInfo['name'] . 'Test';
        $output .= "class {$testClassName} extends TestCase\n{\n";

        // Traits
        $output .= "    use RefreshDatabase;\n\n";

        // Setup
        if ($setup) {
            $output .= $this->indent($setup, 1) . "\n\n";
        }

        // Teardown
        if ($teardown) {
            $output .= $this->indent($teardown, 1) . "\n\n";
        }

        // Test methods
        foreach ($testMethods as $method) {
            $output .= $this->indent($method, 1) . "\n\n";
        }

        $output .= "}\n";

        return $output;
    }
}
```

**Success Criteria**:

-   Merges 5 batches into 1 clean test file
-   No duplicate setup/teardown
-   All imports included
-   Proper formatting

---

### **PHASE 7: Integration & Testing** ⏳

#### ☐ Task 7.1: Update API Controllers

**Description**: Wire new pipeline into existing API  
**Time**: 1.5 hours  
**Files to Update**:

-   `app/Http/Controllers/Api/TestGenerationController.php`

**Changes**:

```php
// Update generateFromFile method to use new pipeline
public function generateFromFile(Request $request, ...)
{
    // ... existing validation ...

    // NEW: Use fast pipeline
    $useFastPipeline = config('app.use_fast_pipeline', true);

    if ($useFastPipeline) {
        // Dispatch new fast job
        ProcessTestGenerationFast::dispatch($job);
    } else {
        // Fallback to old method
        ProcessTestGeneration::dispatch($job);
    }

    // ... rest of method ...
}
```

**Success Criteria**: API works with new pipeline enabled

---

#### ☐ Task 7.2: Add Feature Flag for Gradual Rollout

**Description**: Allow switching between old/new pipeline  
**Time**: 30 minutes  
**Files to Update**:

-   `.env`
-   `config/app.php`

**Configuration**:

```php
// config/app.php
'use_fast_pipeline' => env('USE_FAST_PIPELINE', false),
'ollama_enabled' => env('OLLAMA_ENABLED', true),
```

```env
# .env
USE_FAST_PIPELINE=true
OLLAMA_ENABLED=true
OLLAMA_BASE_URL=http://localhost:11434
OLLAMA_MODEL=qwen2.5-coder:7b-instruct
```

**Success Criteria**: Can toggle between old/new system

---

#### ☐ Task 7.3: Create Test Suite for New Pipeline

**Description**: Comprehensive tests for all new services  
**Time**: 4 hours  
**Files to Create**:

-   `tests/Unit/PhpAstParserTest.php`
-   `tests/Unit/TestPathAnalyzerTest.php`
-   `tests/Unit/TestQualityScorerTest.php`
-   `tests/Feature/FastPipelineTest.php`

**Test Cases**:

```php
class FastPipelineTest extends TestCase
{
    public function test_parses_php_file_in_under_50ms()
    public function test_generates_test_paths_locally()
    public function test_enriches_with_ollama()
    public function test_batches_functions_optimally()
    public function test_generates_tests_in_parallel()
    public function test_validates_syntax_quickly()
    public function test_scores_quality_accurately()
    public function test_assembles_final_test_correctly()
    public function test_full_pipeline_under_15_seconds()
}
```

**Success Criteria**: All tests pass, pipeline <15s

---

#### ☐ Task 7.4: Benchmark Performance

**Description**: Compare old vs new pipeline  
**Time**: 2 hours  
**Files to Create**:

-   `tests/Performance/PipelineBenchmarkTest.php`

**Benchmarks**:

```php
// Test with various file sizes
$fileSizes = [
    'small' => 100,   // lines
    'medium' => 500,
    'large' => 1000,
    'very_large' => 2000,
];

foreach ($fileSizes as $size => $lines) {
    // Old pipeline
    $oldTime = $this->benchmarkOldPipeline($lines);

    // New pipeline
    $newTime = $this->benchmarkNewPipeline($lines);

    // Assert improvement
    $this->assertLessThan($oldTime * 0.3, $newTime); // 70% faster
}
```

**Target Metrics**:

-   Small (100 lines): 2-3s (was 10-15s)
-   Medium (500 lines): 5-8s (was 30-45s)
-   Large (1000 lines): 8-15s (was 70-120s)
-   Very large (2000 lines): 15-25s (was 150-200s)

**Success Criteria**: 5-10x speed improvement verified

---

### **PHASE 8: Optimization & Polish** ⏳

#### ☐ Task 8.1: Add Caching for Common Patterns

**Description**: Cache frequently used test templates  
**Time**: 1.5 hours  
**Files to Update**:

-   `app/Services/TestGenerator/TestAssembler.php`

**Caching Strategy**:

```php
// Cache common setup patterns
protected function getCachedSetup(string $framework, array $dependencies): string
{
    $cacheKey = "test_setup_{$framework}_" . md5(json_encode($dependencies));

    return Cache::remember($cacheKey, now()->addDays(7), function() use ($framework, $dependencies) {
        return $this->generateSetup($framework, $dependencies);
    });
}
```

**Success Criteria**: 20-30% faster test assembly

---

#### ☐ Task 8.2: Add Detailed Logging & Metrics

**Description**: Track performance and quality metrics  
**Time**: 2 hours  
**Files to Update**:

-   `app/Jobs/ProcessTestGeneration.php`

**Metrics to Track**:

```php
[
    'pipeline' => 'fast',
    'total_time_ms' => 8543,
    'phase_timings' => [
        'parsing' => 23,
        'path_analysis' => 45,
        'ollama_enrichment' => 2340,
        'parallel_generation' => 5234,
        'validation' => 67,
        'assembly' => 34,
    ],
    'function_count' => 15,
    'batch_count' => 3,
    'parallel_jobs' => 3,
    'quality_score' => 87,
    'retry_count' => 1,
    'tokens_used' => 8234,
    'cost' => 0.032,
    'ollama_enabled' => true,
]
```

**Success Criteria**: Complete metrics available for analysis

---

#### ☐ Task 8.3: Add User Documentation

**Description**: Document new features and improvements  
**Time**: 1.5 hours  
**Files to Create/Update**:

-   `FAST_PIPELINE_DOCS.md`
-   `README.md` (update)

**Documentation Sections**:

-   How it works (architecture diagram)
-   Performance comparison
-   Configuration options
-   Troubleshooting
-   FAQ

**Success Criteria**: Clear documentation available

---

#### ☐ Task 8.4: Add Error Handling & Graceful Degradation

**Description**: Handle failures gracefully  
**Time**: 2 hours  
**Files to Update**:

-   All service classes

**Graceful Degradation Examples**:

```php
// If Ollama is down, skip enrichment
if (!$this->ollama->isAvailable()) {
    Log::warning('Ollama unavailable, skipping enrichment');
    return $testPaths; // Use paths as-is
}

// If parallel generation fails, fall back to sequential
try {
    $results = $this->generateParallel($batches);
} catch (\Exception $e) {
    Log::warning('Parallel generation failed, falling back to sequential');
    $results = $this->generateSequential($batches);
}

// If nikic parser fails, fall back to regex parsing
try {
    $functions = $this->phpAstParser->extractFunctions($code);
} catch (\Exception $e) {
    Log::warning('AST parsing failed, using regex fallback');
    $functions = $this->regexParser->extractFunctions($code);
}
```

**Success Criteria**: System degrades gracefully without crashes

---

### **PHASE 9: JavaScript/TypeScript Support** ⏳ (OPTIONAL - Later)

#### ☐ Task 9.1: Integrate @babel/parser for JS/TS

**Time**: 3-4 hours  
**Status**: Deferred to Phase 2

#### ☐ Task 9.2: Create JsAstParser Service

**Time**: 3-4 hours  
**Status**: Deferred to Phase 2

#### ☐ Task 9.3: Update TestPathAnalyzer for JS/TS

**Time**: 2-3 hours  
**Status**: Deferred to Phase 2

---

## 📊 Progress Tracking

### **Completion Status**

-   Phase 1: ✅ COMPLETED (3/3 tasks) - December 2, 2025
-   Phase 2: ☐ Not Started (0/3 tasks)
-   Phase 3: ☐ Not Started (0/2 tasks)
-   Phase 4: ☐ Not Started (0/3 tasks)
-   Phase 5: ☐ Not Started (0/3 tasks)
-   Phase 6: ☐ Not Started (0/1 tasks)
-   Phase 7: ☐ Not Started (0/4 tasks)
-   Phase 8: ☐ Not Started (0/4 tasks)
-   Phase 9: ☐ Deferred

**Overall Progress**: 12% (3/26 tasks completed)

---

## 🎯 Success Metrics

### **Performance Targets**

-   [x] Define: Reduce latency by 80-90%
-   [ ] Measure: Benchmark before/after
-   [ ] Achieve: <15s for 1000-line files

### **Quality Targets**

-   [x] Define: Maintain 90%+ accuracy
-   [ ] Measure: Quality score ≥85
-   [ ] Achieve: Pass user acceptance testing

### **Cost Targets**

-   [x] Define: Reduce cost by 30-40%
-   [ ] Measure: Track token usage
-   [ ] Achieve: <$0.05 per file

---

## 📝 Notes & Learnings

### **Architecture Decisions**

1. **Why Ollama for enrichment?**

    - Free local processing
    - qwen2.5-coder is specialized for code analysis
    - Reduces API costs by 60-70%

2. **Why parallel processing?**

    - 5-10x latency reduction
    - Better resource utilization
    - Scalable architecture

3. **Why local test path computation?**
    - Eliminates 70% of LLM latency
    - More accurate than LLM analysis
    - Consistent, deterministic results

### **Challenges Encountered**

-   [ ] Document challenges as they arise

### **Optimizations Applied**

-   [ ] Document optimizations as they're implemented

---

## 🔧 Configuration Reference

### **Environment Variables**

```env
# Fast Pipeline
USE_FAST_PIPELINE=true

# Ollama (Local LLM - Free)
OLLAMA_ENABLED=true
OLLAMA_BASE_URL=http://localhost:11434
OLLAMA_MODEL=qwen2.5-coder:7b-instruct
OLLAMA_TIMEOUT=30

# Gemini (Cloud LLM - Paid)
GEMINI_API_KEY=your_api_key
GEMINI_MODEL=gemini-2.0-flash-exp
GEMINI_MAX_OUTPUT_TOKENS=4096
GEMINI_REQUEST_TIMEOUT=30

# Performance Tuning
MAX_PARALLEL_BATCHES=5
MAX_LINES_PER_BATCH=300
MAX_COMPLEXITY_PER_BATCH=500
ENABLE_QUALITY_RETRY=true
MIN_QUALITY_SCORE=70

# Caching
ENABLE_TEST_TEMPLATE_CACHE=true
TEST_TEMPLATE_CACHE_TTL=10080  # 7 days in minutes
```

### **Service Dependencies**

```
Ollama: http://localhost:11434 (qwen2.5-coder:7b-instruct)
Gemini API: https://generativelanguage.googleapis.com/v1beta
Database: MySQL/PostgreSQL
Queue: Database (migrate to Redis later)
Cache: File/Database (migrate to Redis later)
```

---

## 🚀 Quick Start Commands

### **Setup**

```bash
# Install dependencies
composer install

# Verify nikic/php-parser
composer show nikic/php-parser

# Start Ollama
ollama serve

# Verify Ollama model
ollama list | grep qwen2.5-coder

# Test Ollama
curl http://localhost:11434/api/tags

# Run migrations
php artisan migrate

# Enable fast pipeline
echo "USE_FAST_PIPELINE=true" >> .env
echo "OLLAMA_ENABLED=true" >> .env
```

### **Testing**

```bash
# Run unit tests
php artisan test --filter=PhpAstParser

# Run feature tests
php artisan test --filter=FastPipeline

# Run performance benchmarks
php artisan test --filter=PipelineBenchmark

# Test with example file
php artisan tinker
>>> $job = ProcessTestGeneration::dispatch($testJob);
```

### **Monitoring**

```bash
# Watch queue
php artisan queue:work --verbose

# Monitor logs
tail -f storage/logs/laravel.log

# Check metrics
php artisan tinker
>>> DB::table('test_generation_jobs')->latest()->first()->metadata;
```

---

## 🎓 Learning Resources

### **nikic/php-parser**

-   Docs: https://github.com/nikic/PHP-Parser
-   Tutorial: https://github.com/nikic/PHP-Parser/blob/master/doc/0_Introduction.markdown
-   AST Explorer: https://php-ast-explorer.com/

### **Ollama**

-   Docs: https://ollama.ai/docs
-   API Reference: https://github.com/ollama/ollama/blob/main/docs/api.md
-   Models: https://ollama.ai/library/qwen2.5-coder

### **Laravel Parallel Jobs**

-   Queues: https://laravel.com/docs/queues
-   Jobs: https://laravel.com/docs/queues#creating-jobs
-   Events: https://laravel.com/docs/events

---

**Let's build this! 🚀**

Mark tasks as complete by changing `☐` to `☑` as we progress.
