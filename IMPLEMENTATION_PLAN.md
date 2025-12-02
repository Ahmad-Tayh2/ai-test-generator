# 🚀 Multi-LLM Test Generation Pipeline - Implementation Plan

**Project**: AI Test Generator Enhancement  
**Objective**: Implement hybrid mini-LLM + big-LLM architecture for cost-effective, high-quality test generation  
**Start Date**: December 2, 2025  
**Status**: 🟡 In Progress

---

## 📊 Architecture Overview

```
┌─────────────────────────────────────────────────────────────────────┐
│                    MULTI-LLM PIPELINE ARCHITECTURE                   │
└─────────────────────────────────────────────────────────────────────┘

Input: Source File (PHP/JS/TS)
    ↓
┌──────────────────────────────────┐
│ PHASE 0: Pre-Processing          │
│ ✓ Validate file size (<1500 LOC) │
│ ✓ Detect language & framework    │
│ ✓ Run CodeAnalyzer                │
└──────────────────────────────────┘
    ↓
┌──────────────────────────────────┐
│ PHASE 1: Function Extraction     │
│ ✓ FileChunker: Split by function │
│ ✓ FunctionExtractor: Build rich  │
│   context packages per function  │
└──────────────────────────────────┘
    ↓
    ├─── Function 1 + Context Package ───┐
    ├─── Function 2 + Context Package ───┤ Parallel Processing
    ├─── Function 3 + Context Package ───┤ (Batches of 5)
    └─── Function N + Context Package ───┘
         ↓
    ┌────────────────────────────────────────┐
    │ PHASE 2: Per-Function Pipeline        │
    │                                        │
    │  Step 2.1: Mini-LLM Analysis           │
    │  ┌──────────────────────────────────┐  │
    │  │ OllamaClient (qwen2.5-coder:7b)  │  │
    │  │ Input: Function + Context        │  │
    │  │ Output: Test Plan JSON           │  │
    │  │ - Semantic summary               │  │
    │  │ - Test scenarios                 │  │
    │  │ - Mocks needed                   │  │
    │  │ - Edge cases                     │  │
    │  │ - Coverage targets               │  │
    │  └──────────────────────────────────┘  │
    │            ↓                            │
    │  Step 2.2: Big-LLM Test Generation     │
    │  ┌──────────────────────────────────┐  │
    │  │ GeminiClient (gemini-2.0-flash)  │  │
    │  │ Input: Test Plan + Function +    │  │
    │  │        Context Package           │  │
    │  │ Output: Complete test methods    │  │
    │  └──────────────────────────────────┘  │
    │            ↓                            │
    │  Step 2.3: Mini-LLM Validation         │
    │  ┌──────────────────────────────────┐  │
    │  │ OllamaClient (qwen2.5-coder:7b)  │  │
    │  │ Check: Scenarios, Mocks, Edge    │  │
    │  │        cases, Quality            │  │
    │  │ Output: Validation Report        │  │
    │  └──────────────────────────────────┘  │
    │            ↓                            │
    │  Step 2.4: Retry Logic (if needed)     │
    │  ┌──────────────────────────────────┐  │
    │  │ If validation fails (max 2x):    │  │
    │  │ → Retry Big-LLM with feedback    │  │
    │  │ → Always use final Big-LLM output│  │
    │  └──────────────────────────────────┘  │
    └────────────────────────────────────────┘
         ↓
    Collect all validated test methods
         ↓
┌──────────────────────────────────┐
│ PHASE 3: Test Assembly           │
│ ✓ TestMerger: Combine all tests  │
│ ✓ Deduplicate setup/teardown     │
│ ✓ Organize by test type          │
│ ✓ Add imports & class structure  │
│ ✓ Handle skipped large functions │
└──────────────────────────────────┘
         ↓
┌──────────────────────────────────┐
│ PHASE 4: Final Output            │
│ ✓ Format & validate syntax       │
│ ✓ Generate test filename         │
│ ✓ Save to storage                │
│ ✓ Update job metadata            │
└──────────────────────────────────┘
         ↓
    Complete Test File Ready to Run
```

---

## 📋 Implementation Checklist

### **PHASE 1: Configuration & Setup** ⏳

#### Task 1.1: Install Qwen2.5-Coder Model
- [ ] Pull model: `ollama pull qwen2.5-coder:7b-instruct`
- [ ] Verify model: `ollama list`
- [ ] Test endpoint: `curl http://localhost:11434/api/generate`
- **Files**: None (System setup)
- **Estimated Time**: 15 minutes

#### Task 1.2: Create New LLM Configuration File
- [ ] Create `config/llm.php` with mini-LLM and big-LLM settings
- [ ] Add environment variables to `.env.example`
- [ ] Update `.env` with actual values
- **Files to Create**:
  - `config/llm.php`
- **Files to Update**:
  - `.env.example`
  - `.env`
- **Estimated Time**: 30 minutes

#### Task 1.3: Migrate Gemini Config
- [ ] Keep `config/gemini.php` for backward compatibility
- [ ] Update it to reference `config/llm.php` settings
- [ ] Or deprecate and point to new config
- **Files to Update**:
  - `config/gemini.php`
- **Estimated Time**: 15 minutes

---

### **PHASE 2: Core LLM Clients** ⏳

#### Task 2.1: Create OllamaClient Service
- [ ] Create `app/Services/TestGenerator/OllamaClient.php`
- [ ] Implement `analyzeFunction()` method for analysis phase
- [ ] Implement `validateTests()` method for validation phase
- [ ] Add support for `/api/chat` endpoint with conversation context
- [ ] Add error handling and timeout logic
- [ ] Add retry mechanism for failed requests
- **Files to Create**:
  - `app/Services/TestGenerator/OllamaClient.php`
- **Dependencies**: Guzzle HTTP client
- **Estimated Time**: 3 hours

**Key Methods**:
```php
public function analyzeFunction(array $contextPackage): array
public function validateTests(array $analysis, string $generatedTests): array
protected function chatRequest(array $messages): array
protected function generateRequest(string $prompt): array
```

#### Task 2.2: Refactor GeminiClient to BigLLMClient
- [ ] Rename `GeminiClient.php` to `BigLLMClient.php`
- [ ] Make it support multiple providers (Gemini, OpenAI, Claude)
- [ ] Update `generateTest()` to accept enriched context
- [ ] Add method for retry with feedback
- [ ] Update all references across codebase
- **Files to Update**:
  - `app/Services/TestGenerator/GeminiClient.php` → `BigLLMClient.php`
  - `app/Jobs/ProcessTestGeneration.php`
  - Any other files importing GeminiClient
- **Estimated Time**: 2 hours

**Key New Methods**:
```php
public function generateTestWithContext(string $function, array $testPlan, array $context): array
public function regenerateWithFeedback(string $function, array $testPlan, array $feedback): array
```

---

### **PHASE 3: Function Extraction & Context Building** ⏳

#### Task 3.1: Enhance FileChunker
- [ ] Update `extractFunctions()` to preserve class context
- [ ] Add method to extract class-level properties
- [ ] Add method to extract constructor dependencies
- [ ] Add method to detect trait usage
- [ ] Ensure private methods stay with their callers
- **Files to Update**:
  - `app/Services/TestGenerator/FileChunker.php`
- **Estimated Time**: 2 hours

**Key New Methods**:
```php
public function extractClassContext(string $content): array
public function groupRelatedMethods(array $functions): array
protected function detectMethodDependencies(string $functionBody): array
```

#### Task 3.2: Create FunctionExtractor Service
- [ ] Create `app/Services/TestGenerator/FunctionExtractor.php`
- [ ] Build rich context package for each function
- [ ] Extract function signature, body, docblock
- [ ] Detect called methods and external dependencies
- [ ] Calculate complexity metrics
- [ ] Handle edge case: very large functions (>200 LOC)
- **Files to Create**:
  - `app/Services/TestGenerator/FunctionExtractor.php`
- **Estimated Time**: 4 hours

**Context Package Structure**:
```php
[
    'function' => [
        'name' => 'createUser',
        'signature' => 'public function createUser(array $data): User',
        'body' => '...',
        'docblock' => '...',
        'line_range' => [45, 78],
        'is_too_large' => false,
    ],
    'class_context' => [...],
    'imports' => [...],
    'called_methods' => [...],
    'external_calls' => [...],
    'complexity_metrics' => [...],
]
```

---

### **PHASE 4: Test Analysis & Planning** ⏳

#### Task 4.1: Create TestPlanAnalyzer Service
- [ ] Create `app/Services/TestGenerator/TestPlanAnalyzer.php`
- [ ] Coordinate mini-LLM to analyze functions
- [ ] Build analysis prompts with context
- [ ] Parse JSON responses from mini-LLM
- [ ] Handle malformed JSON responses
- [ ] Validate analysis output structure
- **Files to Create**:
  - `app/Services/TestGenerator/TestPlanAnalyzer.php`
- **Estimated Time**: 3 hours

**Key Methods**:
```php
public function analyze(array $contextPackage): array
protected function buildAnalysisPrompt(array $contextPackage): string
protected function parseAnalysisResponse(string $response): array
protected function validateAnalysisStructure(array $analysis): bool
```

#### Task 4.2: Update PromptBuilder for Multi-LLM
- [ ] Add `buildMiniLLMAnalysisPrompt()` method
- [ ] Add `buildBigLLMGenerationPrompt()` method  
- [ ] Add `buildMiniLLMValidationPrompt()` method
- [ ] Include example test patterns in prompts
- [ ] Make prompts context-aware and concise
- **Files to Update**:
  - `app/Services/TestGenerator/PromptBuilder.php`
- **Estimated Time**: 2 hours

**New Prompt Templates**: Analysis, Generation with Test Plan, Validation

---

### **PHASE 5: Test Validation** ⏳

#### Task 5.1: Create TestValidator Service
- [ ] Create `app/Services/TestGenerator/TestValidator.php`
- [ ] Coordinate mini-LLM validation
- [ ] Check test scenarios coverage
- [ ] Check mock implementations
- [ ] Check edge case handling
- [ ] Generate quality score
- [ ] Create feedback for retry
- **Files to Create**:
  - `app/Services/TestGenerator/TestValidator.php`
- **Estimated Time**: 2 hours

**Key Methods**:
```php
public function validate(array $testPlan, string $generatedTests): array
protected function buildValidationPrompt(array $testPlan, string $tests): string
protected function parseValidationResponse(string $response): array
public function generateRetryFeedback(array $validationResult): string
```

#### Task 5.2: Update TestQualityValidator
- [ ] Integrate with new TestValidator
- [ ] Add checks for mini-LLM quality criteria
- [ ] Keep existing syntax validation
- [ ] Add new metrics tracking
- **Files to Update**:
  - `app/Services/TestGenerator/TestQualityValidator.php`
- **Estimated Time**: 1 hour

---

### **PHASE 6: Pipeline Orchestration** ⏳

#### Task 6.1: Create LLMOrchestrator Service
- [ ] Create `app/Services/TestGenerator/LLMOrchestrator.php`
- [ ] Implement main pipeline coordination
- [ ] Handle parallel processing (batches of 5 functions)
- [ ] Implement retry logic (max 2 retries)
- [ ] Track progress for each function
- [ ] Handle errors gracefully
- [ ] Collect all results
- **Files to Create**:
  - `app/Services/TestGenerator/LLMOrchestrator.php`
- **Estimated Time**: 5 hours

**Pipeline Flow**:
```php
public function processFile(string $fileContent, array $metadata): array
protected function extractFunctions(string $content): array
protected function processInParallel(array $functions): array
protected function processSingleFunction(array $contextPackage): array
protected function retryWithFeedback(array $context, array $feedback, int $attempt): array
```

#### Task 6.2: Create TestMerger Service
- [ ] Create `app/Services/TestGenerator/TestMerger.php`
- [ ] Merge test methods into single class
- [ ] Deduplicate setUp/tearDown methods
- [ ] Organize tests by type (happy path, edge cases, errors)
- [ ] Add proper imports and use statements
- [ ] Generate class header and namespace
- [ ] Add comments for skipped large functions
- [ ] Format final output
- **Files to Create**:
  - `app/Services/TestGenerator/TestMerger.php`
- **Estimated Time**: 3 hours

**Key Methods**:
```php
public function mergeTests(array $testMethods, array $metadata): string
protected function deduplicateSetup(array $testMethods): array
protected function organizeByType(array $testMethods): array
protected function generateClassHeader(array $metadata): string
protected function addSkippedFunctionsComments(array $skipped): string
```

---

### **PHASE 7: Job Integration** ⏳

#### Task 7.1: Update ProcessTestGeneration Job
- [ ] Replace current flow with LLMOrchestrator
- [ ] Add file size validation (max 1500 lines)
- [ ] Add progress tracking
- [ ] Update error handling
- [ ] Update metadata collection
- [ ] Update token usage tracking
- **Files to Update**:
  - `app/Jobs/ProcessTestGeneration.php`
- **Estimated Time**: 2 hours

**New Flow**:
```php
1. Validate file size
2. Call LLMOrchestrator->processFile()
3. Get merged test output
4. Save to storage
5. Update job status with detailed metrics
```

#### Task 7.2: Add Progress Tracking Endpoint
- [ ] Create simple polling endpoint
- [ ] Return progress: "Analyzed 3/10 functions, Generated 2/10 tests"
- [ ] Store progress in cache/database
- [ ] Update progress during pipeline execution
- **Files to Create/Update**:
  - `routes/api.php` - Add progress endpoint
  - `app/Http/Controllers/TestGenerationController.php` - Add method
  - `app/Models/TestGenerationJob.php` - Add progress field
- **Estimated Time**: 2 hours

---

### **PHASE 8: Validation & Error Handling** ⏳

#### Task 8.1: Add File Size Validation
- [ ] Add validation in upload controller
- [ ] Count lines before processing
- [ ] Return clear error message for oversized files
- [ ] Update API documentation
- **Files to Update**:
  - Upload controller (wherever files are received)
  - Request validation class
- **Estimated Time**: 30 minutes

#### Task 8.2: Add Large Function Handling
- [ ] Skip functions >200 lines
- [ ] Add comment in final test file: `// Function tooLargeFunction() skipped: 250 LOC`
- [ ] Track skipped functions in metadata
- [ ] Log skipped functions for analysis
- **Files to Update**:
  - `app/Services/TestGenerator/FunctionExtractor.php`
  - `app/Services/TestGenerator/TestMerger.php`
- **Estimated Time**: 1 hour

#### Task 8.3: Enhanced Error Handling
- [ ] Add try-catch blocks for each LLM call
- [ ] Log detailed error information
- [ ] Graceful degradation (continue with other functions if one fails)
- [ ] Return partial results if needed
- [ ] Add fallback: use only big-LLM if mini-LLM fails
- **Files to Update**:
  - All LLM client classes
  - `LLMOrchestrator.php`
- **Estimated Time**: 2 hours

---

### **PHASE 9: Testing & Validation** ⏳

#### Task 9.1: Create Unit Tests
- [ ] Test OllamaClient methods
- [ ] Test FunctionExtractor context building
- [ ] Test TestPlanAnalyzer
- [ ] Test TestValidator
- [ ] Test TestMerger
- **Files to Create**:
  - `tests/Unit/Services/TestGenerator/OllamaClientTest.php`
  - `tests/Unit/Services/TestGenerator/FunctionExtractorTest.php`
  - `tests/Unit/Services/TestGenerator/TestPlanAnalyzerTest.php`
  - `tests/Unit/Services/TestGenerator/TestValidatorTest.php`
  - `tests/Unit/Services/TestGenerator/TestMergerTest.php`
- **Estimated Time**: 4 hours

#### Task 9.2: Create Integration Tests
- [ ] Test full pipeline with sample files
- [ ] Test parallel processing
- [ ] Test retry logic
- [ ] Test error scenarios
- [ ] Validate final output quality
- **Files to Create**:
  - `tests/Feature/TestGenerationPipelineTest.php`
- **Estimated Time**: 3 hours

#### Task 9.3: Manual Testing
- [ ] Test with simple PHP controller (5 methods)
- [ ] Test with complex service class (15 methods)
- [ ] Test with model class
- [ ] Test with JavaScript/TypeScript files
- [ ] Verify generated tests run successfully
- [ ] Measure token usage and cost
- [ ] Measure processing time
- **Estimated Time**: 3 hours

---

### **PHASE 10: Documentation & Optimization** ⏳

#### Task 10.1: Update API Documentation
- [ ] Document new configuration options
- [ ] Update Swagger docs with progress endpoint
- [ ] Add examples of generated tests
- [ ] Document error responses
- [ ] Add cost calculation examples
- **Files to Update**:
  - `SWAGGER_DOCS.md` or OpenAPI spec
  - `README.md`
- **Estimated Time**: 2 hours

#### Task 10.2: Performance Optimization
- [ ] Profile pipeline bottlenecks
- [ ] Optimize parallel batch size
- [ ] Add caching for repeated analyses
- [ ] Optimize prompt sizes
- [ ] Monitor memory usage
- **Estimated Time**: 3 hours

#### Task 10.3: Add Metrics & Monitoring
- [ ] Track mini-LLM vs big-LLM token usage
- [ ] Track retry rates
- [ ] Track quality scores
- [ ] Track processing time per function
- [ ] Add dashboard/logging
- **Files to Create**:
  - Metrics collection service
- **Estimated Time**: 2 hours

---

## 📁 File Structure

### New Files to Create:
```
config/
  └── llm.php                                          ✓ LLM configuration

app/Services/TestGenerator/
  ├── OllamaClient.php                                 ✓ Mini-LLM client
  ├── BigLLMClient.php                                 ✓ Renamed from GeminiClient
  ├── FunctionExtractor.php                            ✓ Extract functions with context
  ├── TestPlanAnalyzer.php                             ✓ Coordinate analysis
  ├── TestValidator.php                                ✓ Coordinate validation
  ├── LLMOrchestrator.php                              ✓ Main pipeline coordinator
  └── TestMerger.php                                   ✓ Merge tests into final class

tests/Unit/Services/TestGenerator/
  ├── OllamaClientTest.php                             ✓ Unit tests
  ├── FunctionExtractorTest.php
  ├── TestPlanAnalyzerTest.php
  ├── TestValidatorTest.php
  └── TestMergerTest.php

tests/Feature/
  └── TestGenerationPipelineTest.php                   ✓ Integration tests
```

### Files to Modify:
```
config/
  └── gemini.php                                       ↻ Update/deprecate

app/Services/TestGenerator/
  ├── FileChunker.php                                  ↻ Enhance context preservation
  ├── PromptBuilder.php                                ↻ Add multi-LLM prompts
  ├── TestQualityValidator.php                         ↻ Integrate new validation
  └── CodeAnalyzer.php                                 ↻ Add function-level analysis

app/Jobs/
  └── ProcessTestGeneration.php                        ↻ Use new pipeline

app/Models/
  └── TestGenerationJob.php                            ↻ Add progress field

routes/
  └── api.php                                          ↻ Add progress endpoint

.env.example                                           ↻ Add LLM config vars
```

---

## 🔧 Configuration Reference

### Environment Variables (.env):

```bash
# Mini-LLM Configuration (Ollama)
MINI_LLM_URL=http://localhost:11434
MINI_LLM_MODEL=qwen2.5-coder:7b-instruct
MINI_LLM_TIMEOUT=60
MINI_LLM_MAX_TOKENS=2048

# Big-LLM Configuration (Gemini)
BIG_LLM_PROVIDER=gemini
GEMINI_API_KEY=your_key_here
GEMINI_MODEL=gemini-2.0-flash-exp
GEMINI_MAX_OUTPUT_TOKENS=8192
GEMINI_REQUEST_TIMEOUT=180

# Processing Settings
LLM_PARALLEL_BATCH_SIZE=5
LLM_MAX_RETRIES=2
LLM_MAX_FILE_LINES=1500
LLM_MAX_FUNCTION_LINES=200
```

---

## 📊 Success Metrics

### Cost Reduction:
- **Target**: 60-70% reduction in big-LLM token usage
- **Measure**: Compare token counts before/after for same files

### Quality Improvement:
- **Target**: Quality score >85 for 90% of generated tests
- **Measure**: TestQualityValidator scores

### Performance:
- **Target**: Process 10-function file in <3 minutes
- **Measure**: End-to-end pipeline time

### Coverage:
- **Target**: Generated tests achieve >80% code coverage
- **Measure**: Run PHPUnit with coverage on generated tests

---

## 🚦 Progress Tracking

### Overall Status: 🟡 Not Started

| Phase | Tasks | Status | Completion |
|-------|-------|--------|------------|
| Phase 1: Configuration & Setup | 3 | ⏳ Pending | 0% |
| Phase 2: Core LLM Clients | 2 | ⏳ Pending | 0% |
| Phase 3: Function Extraction | 2 | ⏳ Pending | 0% |
| Phase 4: Test Analysis | 2 | ⏳ Pending | 0% |
| Phase 5: Test Validation | 2 | ⏳ Pending | 0% |
| Phase 6: Pipeline Orchestration | 2 | ⏳ Pending | 0% |
| Phase 7: Job Integration | 2 | ⏳ Pending | 0% |
| Phase 8: Validation & Error Handling | 3 | ⏳ Pending | 0% |
| Phase 9: Testing & Validation | 3 | ⏳ Pending | 0% |
| Phase 10: Documentation | 3 | ⏳ Pending | 0% |

**Total Estimated Time**: ~40 hours

---

## 🎯 Next Steps

1. **Immediate**: Install Qwen2.5-Coder model
2. **Today**: Create configuration files (Phase 1)
3. **This Week**: Implement core services (Phases 2-3)
4. **Next Week**: Build pipeline (Phases 4-6)
5. **Week 3**: Integration & testing (Phases 7-9)
6. **Week 4**: Polish & deployment (Phase 10)

---

## 📝 Notes & Decisions

### Architectural Decisions:
1. **Pipeline Pattern**: Chose sequential stages with parallel function processing for clarity
2. **Retry Strategy**: Max 2 retries, always use big-LLM final output for quality
3. **Context Package**: Rich JSON structure to minimize context loss
4. **Batch Size**: 5 functions in parallel to balance speed vs resource usage

### Tech Stack Choices:
- **Mini-LLM**: Qwen2.5-Coder-7B (32K context, code-specialized)
- **Big-LLM**: Gemini 2.0 Flash (fast, cost-effective)
- **HTTP Client**: Laravel HTTP/Guzzle for async requests
- **Queue**: Laravel queues for background processing

### Future Enhancements (Post-MVP):
- [ ] Support for full project context (when API v2 ready)
- [ ] ML-based quality prediction
- [ ] Test pattern learning from existing tests
- [ ] Multi-language expansion (Python, Java, Go)
- [ ] Integration with CI/CD pipelines
- [ ] Real-time WebSocket progress updates
- [ ] Test execution and feedback loop
- [ ] Automated coverage analysis

---

## 🐛 Known Issues & Risks

### Risks:
1. **Mini-LLM hallucination**: Qwen might suggest unrealistic test scenarios
   - *Mitigation*: Big-LLM does final generation, validation is advisory
   
2. **Context loss**: Function isolation might miss dependencies
   - *Mitigation*: Rich context packages with class/import metadata
   
3. **Performance**: 3 LLM calls per function might be slow
   - *Mitigation*: Parallel processing, caching analyses

4. **Ollama availability**: Local model might not be running
   - *Mitigation*: Fallback to big-LLM-only mode

### Issues to Monitor:
- Token usage patterns (mini vs big)
- Quality score trends
- Retry rates (should be <10%)
- Processing time per function

---

## 🔄 Changelog

| Date | Version | Changes |
|------|---------|---------|
| 2025-12-02 | 1.0 | Initial implementation plan created |

---

**Last Updated**: December 2, 2025  
**Maintained By**: Ahmad  
**Status Legend**: ✅ Done | ⏳ Pending | 🚧 In Progress | ❌ Blocked
