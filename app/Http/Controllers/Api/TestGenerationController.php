<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessTestGeneration;
use App\Models\TestGenerationJob;
use App\Models\UploadedFile;
use App\Services\TestGenerator\CodeAnalyzer;
use App\Services\TestGenerator\FileChunker;
use App\Services\TestGenerator\GeminiClient;
use App\Services\TestGenerator\LanguageDetector;
use App\Services\TestGenerator\OutputFormatter;
use App\Services\TestGenerator\PromptBuilder;
use App\Services\TestGenerator\TestQualityValidator;
use App\Models\UsageLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TestGenerationController extends Controller
{
    public function __construct(
        protected LanguageDetector $languageDetector
    ) {}

    /**
     * @OA\Post(
     *     path="/api/tests/generate",
     *     tags={"Test Generation"},
     *     summary="Generate tests for uploaded file",
     *     description="Queue a background job to generate unit tests using AI",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             required={"file_id"},
     *             @OA\Property(property="file_id", type="integer", example=1),
     *             @OA\Property(property="framework", type="string", enum={"phpunit","pest","jest","mocha","vitest"}),
     *             @OA\Property(property="test_type", type="string", enum={"unit","integration"}, example="unit"),
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Test generation job created",
     *         @OA\JsonContent(
     *             @OA\Property(property="message", type="string"),
     *             @OA\Property(property="job", type="object",
     *                 @OA\Property(property="id", type="integer"),
     *                 @OA\Property(property="status", type="string", example="pending"),
     *             ),
     *         )
     *     ),
     *     @OA\Response(response=403, description="Function limit reached or unauthorized"),
     *     @OA\Response(response=410, description="File expired")
     * )
     */
    public function generate(Request $request)
    {
        $request->validate([
            'file_id' => 'required|exists:uploaded_files,id',
            'framework' => 'nullable|string|in:phpunit,pest,jest,mocha,vitest',
            'test_type' => 'nullable|string|in:unit,integration',
        ]);

        $user = $request->user();
        $uploadedFile = UploadedFile::findOrFail($request->file_id);

        // Verify ownership
        if ($uploadedFile->user_id !== $user->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        // Check if file is expired
        if ($uploadedFile->isExpired()) {
            return response()->json(['message' => 'File has expired'], 410);
        }

        // Check user limits
        if (!$user->canGenerateTest()) {
            return response()->json([
                'message' => 'You have reached your monthly limit',
                'files_used' => $user->files_used_this_month,
                'files_limit' => $user->plan->files_limit,
            ], 403);
        }

        // Determine framework
        $framework = $request->input('framework');
        if (!$framework) {
            $fileContent = Storage::disk('local')->get($uploadedFile->file_path);
            $framework = $this->languageDetector->detectFramework(
                $uploadedFile->language,
                $fileContent
            );
        }

        // Create job record
        $job = TestGenerationJob::create([
            'user_id' => $user->id,
            'uploaded_file_id' => $uploadedFile->id,
            'framework' => $framework,
            'test_type' => $request->input('test_type', 'unit'),
            'status' => 'queued',
        ]);

        // Dispatch to queue
        ProcessTestGeneration::dispatch($job);

        return response()->json([
            'message' => 'Test generation started',
            'job_id' => $job->job_uuid,
            'status' => 'queued',
        ], 202);
    }

    /**
     * @OA\Get(
     *     path="/api/tests/status/{jobId}",
     *     tags={"Test Generation"},
     *     summary="Check test generation status",
     *     description="Get the status of a test generation job",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="jobId", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\Response(
     *         response=200,
     *         description="Job status",
     *         @OA\JsonContent(
     *             @OA\Property(property="job_id", type="string"),
     *             @OA\Property(property="status", type="string", enum={"queued","processing","completed","failed"}),
     *             @OA\Property(property="progress", type="integer"),
     *         )
     *     ),
     *     @OA\Response(response=404, description="Job not found")
     * )
     */
    public function status(Request $request, string $jobId)
    {
        $job = TestGenerationJob::where('job_uuid', $jobId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $response = [
            'job_id' => $job->job_uuid,
            'status' => $job->status,
            'created_at' => $job->created_at,
            'started_at' => $job->started_at,
            'completed_at' => $job->completed_at,
        ];

        if ($job->isCompleted()) {
            $response['download_url'] = route('api.tests.download', ['jobId' => $job->job_uuid]);
            $response['metadata'] = $job->metadata;
            
            // Include test code content for client-side display
            if (Storage::disk('local')->exists($job->result_file_path)) {
                $response['test_code'] = Storage::disk('local')->get($job->result_file_path);
            }
        }

        if ($job->isFailed()) {
            $response['error'] = $job->error_message;
        }

        return response()->json($response);
    }

    /**
     * @OA\Get(
     *     path="/api/tests/download/{jobId}",
     *     tags={"Test Generation"},
     *     summary="Download generated test file",
     *     description="Download the generated test file for a completed job",
     *     security={{"sanctum":{}}},
     *     @OA\Parameter(name="jobId", in="path", required=true, @OA\Schema(type="string")),
     *     @OA\Response(
     *         response=200,
     *         description="Test file download",
     *         @OA\MediaType(mediaType="application/octet-stream")
     *     ),
     *     @OA\Response(response=400, description="Job not completed"),
     *     @OA\Response(response=404, description="Job or file not found")
     * )
     */
    public function download(Request $request, string $jobId)
    {
        $job = TestGenerationJob::where('job_uuid', $jobId)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        if (!$job->isCompleted()) {
            return response()->json([
                'message' => 'Test generation is not completed yet',
                'status' => $job->status,
            ], 400);
        }

        if (!Storage::disk('local')->exists($job->result_file_path)) {
            return response()->json(['message' => 'Generated test file not found'], 404);
        }

        $filename = $job->metadata['test_filename'] ?? 'test.txt';
        $content = Storage::disk('local')->get($job->result_file_path);

        return response($content, 200, [
            'Content-Type' => 'text/plain',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ]);
    }

    /**
     * @OA\Get(
     *     path="/api/tests",
     *     tags={"Test Generation"},
     *     summary="List test generation jobs",
     *     description="Get list of all test generation jobs for authenticated user",
     *     security={{"sanctum":{}}},
     *     @OA\Response(
     *         response=200,
     *         description="Jobs list",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", type="array", @OA\Items(type="object"))
     *         )
     *     )
     * )
     */
    public function index(Request $request)
    {
        $jobs = $request->user()
            ->testGenerationJobs()
            ->with('uploadedFile')
            ->latest()
            ->paginate(20);

        return response()->json($jobs);
    }

    /**
     * @OA\Post(
     *     path="/api/tests/generate-from-file",
     *     tags={"Test Generation"},
     *     summary="Upload file and generate tests immediately",
     *     description="Upload a code file and get generated tests synchronously (30-60s processing time). Returns test code and metadata.",
     *     security={{"sanctum":{}}},
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\MediaType(
     *             mediaType="multipart/form-data",
     *             @OA\Schema(
     *                 required={"file"},
     *                 @OA\Property(property="file", type="file", description="Code file to generate tests for"),
     *                 @OA\Property(property="framework", type="string", enum={"phpunit","pest","jest","mocha","vitest"}, description="Testing framework"),
     *                 @OA\Property(property="language", type="string", enum={"php","javascript","typescript"}, description="Optional: specify language"),
     *             )
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Tests generated successfully",
     *         @OA\JsonContent(
     *             @OA\Property(property="success", type="boolean", example=true),
     *             @OA\Property(property="test_code", type="string", description="Generated test code"),
     *             @OA\Property(property="metadata", type="object",
     *                 @OA\Property(property="original_filename", type="string"),
     *                 @OA\Property(property="test_filename", type="string"),
     *                 @OA\Property(property="language", type="string"),
     *                 @OA\Property(property="framework", type="string"),
     *                 @OA\Property(property="lines_of_code", type="integer"),
     *                 @OA\Property(property="functions_count", type="integer"),
     *                 @OA\Property(property="test_cases_generated", type="integer"),
     *                 @OA\Property(property="processing_time_seconds", type="number"),
     *             ),
     *             @OA\Property(property="download_url", type="string", description="URL to download test file"),
     *         )
     *     ),
     *     @OA\Response(response=403, description="Limit reached"),
     *     @OA\Response(response=422, description="Validation error"),
     *     @OA\Response(response=500, description="Generation failed")
     * )
     */
    public function generateFromFile(
        Request $request,
        GeminiClient $geminiClient,
        PromptBuilder $promptBuilder,
        OutputFormatter $formatter,
        CodeAnalyzer $codeAnalyzer,
        TestQualityValidator $qualityValidator,
        FileChunker $fileChunker
    ) {
        $startTime = microtime(true);

        // Validate request
        $request->validate([
            'file' => 'required|file|max:' . (config('app.max_file_size_mb', 10) * 1024),
            'language' => 'nullable|string|in:php,javascript,typescript,js,ts',
            'framework' => 'nullable|string|in:phpunit,pest,jest,mocha,vitest',
        ]);

        $file = $request->file('file');
        $user = $request->user();

        // Check user limits
        if (!$user->canGenerateTest()) {
            return response()->json([
                'success' => false,
                'message' => 'You have reached your monthly limit. Please upgrade your plan.',
                'usage' => [
                    'files_used' => $user->files_used_this_month,
                    'files_limit' => $user->plan->files_limit,
                ],
            ], 403);
        }

        // Read file content
        $content = file_get_contents($file->getRealPath());

        // Detect language
        $language = $request->input('language') 
            ?? $this->languageDetector->detectLanguage($file->getClientOriginalName(), $content);

        if (!$language) {
            return response()->json([
                'success' => false,
                'message' => 'Unsupported file type. Please upload PHP, JavaScript, or TypeScript files.',
            ], 422);
        }

        // Estimate functions
        $estimatedFunctions = $this->languageDetector->estimateFunctionCount($content, $language);

        // Check functions limit
        if ($user->functions_used_this_month + $estimatedFunctions > $user->plan->functions_limit) {
            return response()->json([
                'success' => false,
                'message' => 'This file would exceed your monthly functions limit. Please upgrade your plan.',
                'estimated_functions' => $estimatedFunctions,
                'usage' => [
                    'functions_used' => $user->functions_used_this_month,
                    'functions_limit' => $user->plan->functions_limit,
                ],
            ], 403);
        }

        // Determine framework
        $framework = $request->input('framework') 
            ?? $this->languageDetector->detectFramework($content, $language);

        // SMART ANALYSIS: Analyze code to detect dependencies, complexity, etc.
        $analysis = $codeAnalyzer->analyze($content, $file->getClientOriginalName(), $language);
        
        // Add detected framework to analysis
        $analysis['framework'] = $framework;
        
        // Check if file should be chunked for better handling
        $useChunking = $fileChunker->shouldChunk($content, $analysis);

        // Store file
        $storedFilename = Str::uuid() . '_' . $file->getClientOriginalName();
        $filePath = "uploads/{$user->id}/{$storedFilename}";
        Storage::disk('local')->put($filePath, $content);

        // Create database record
        $uploadedFile = UploadedFile::create([
            'user_id' => $user->id,
            'original_filename' => $file->getClientOriginalName(),
            'stored_filename' => $storedFilename,
            'file_path' => $filePath,
            'language' => $language,
            'file_size' => $file->getSize(),
            'estimated_functions' => $estimatedFunctions,
            'mime_type' => $file->getMimeType(),
            'expires_at' => now()->addDays(config('app.file_retention_days', 30)),
        ]);

        try {
            $formattedCode = '';
            $totalTokensUsed = 0;
            $chunksProcessed = 0;
            
            // LARGE FILE HANDLING: Use chunking for very large files
            if ($useChunking) {
                Log::info('Using chunking for large file', [
                    'file' => $file->getClientOriginalName(),
                    'lines' => $analysis['lines_of_code']
                ]);
                
                $chunks = $fileChunker->chunkByMethods($content, $language);
                $testChunks = [];
                
                foreach ($chunks as $chunk) {
                    // Build prompt for this chunk
                    $chunkPrompt = $promptBuilder->buildPrompt(
                        $chunk['content'],
                        $language,
                        $framework,
                        $chunk['name'] . '_' . $file->getClientOriginalName(),
                        $analysis
                    );
                    
                    // Generate test for chunk with higher token limit
                    $chunkResponse = $geminiClient->generateTest($chunkPrompt, 32768);
                    
                    if ($chunkResponse['success']) {
                        $testChunks[] = $formatter->extractCode($chunkResponse['content']);
                        $totalTokensUsed += $chunkResponse['tokens_used'] ?? 0;
                        $chunksProcessed++;
                    }
                }
                
                // Combine all test chunks
                if (!empty($testChunks)) {
                    $formattedCode = $fileChunker->combineTestChunks($testChunks, $language);
                    $formattedCode = $formatter->formatCode($formattedCode, $language);
                } else {
                    throw new \Exception('Failed to generate tests for any chunk');
                }
                
                $response = ['tokens_used' => $totalTokensUsed];
                
            } else {
                // NORMAL FLOW: Generate for whole file
                $prompt = $promptBuilder->buildPrompt(
                    $content,
                    $language,
                    $framework,
                    $file->getClientOriginalName(),
                    $analysis
                );

                // Use higher token limit for large files
                $maxTokens = ($analysis['is_large_file'] ?? false) ? 32768 : 16384;
                $response = $geminiClient->generateTest($prompt, $maxTokens);

                if (!$response['success']) {
                    throw new \Exception($response['error'] ?? 'Test generation failed');
                }

                // Extract and format the generated code
                $generatedCode = $formatter->extractCode($response['content']);
                $formattedCode = $formatter->formatCode($generatedCode, $language);
            }

            // Validate syntax
            $validation = $formatter->validateSyntax($formattedCode, $language);
            
            // QUALITY VALIDATION: Check test quality
            $qualityValidation = $qualityValidator->validate($formattedCode, $language, $analysis);
            
            if (!$validation['valid']) {
                Log::warning('Generated test has syntax errors', [
                    'file' => $file->getClientOriginalName(),
                    'language' => $language,
                    'errors' => $validation['errors']
                ]);
                // Still continue but include validation info in metadata
            }
            
            if ($qualityValidation['quality_score'] < 60) {
                Log::warning('Generated test has low quality score', [
                    'file' => $file->getClientOriginalName(),
                    'score' => $qualityValidation['quality_score'],
                    'issues' => $qualityValidation['issues']
                ]);
            }

            // Calculate metadata
            $linesOfCode = substr_count($content, "\n") + 1;
            $testLinesOfCode = substr_count($formattedCode, "\n") + 1;
            $testCasesGenerated = $qualityValidation['test_count'] ?? $this->countTestCases($formattedCode, $framework);
            $processingTime = round(microtime(true) - $startTime, 2);

            // Generate test filename
            $testFilename = $this->generateTestFilename($file->getClientOriginalName(), $framework);

            // Store generated test
            $testFilePath = "tests/{$user->id}/" . Str::uuid() . '_' . $testFilename;
            Storage::disk('local')->put($testFilePath, $formattedCode);

            // Create job record for history
            $job = TestGenerationJob::create([
                'user_id' => $user->id,
                'uploaded_file_id' => $uploadedFile->id,
                'job_uuid' => Str::uuid(),
                'framework' => $framework,
                'test_type' => $analysis['test_type'] ?? 'unit',
                'status' => 'completed',
                'started_at' => now()->subSeconds((int)$processingTime),
                'completed_at' => now(),
                'result_file_path' => $testFilePath,
                'metadata' => [
                    'original_filename' => $file->getClientOriginalName(),
                    'test_filename' => $testFilename,
                    'language' => $language,
                    'framework' => $framework,
                    'lines_of_code' => $linesOfCode,
                    'test_lines_of_code' => $testLinesOfCode,
                    'functions_count' => $estimatedFunctions,
                    'test_cases_generated' => $testCasesGenerated,
                    'processing_time_seconds' => $processingTime,
                    'tokens_used' => $response['tokens_used'] ?? 0,
                    'syntax_valid' => $validation['valid'],
                    'validation_errors' => $validation['valid'] ? null : $validation['errors'],
                    // Add smart analysis metadata
                    'detected_file_type' => $analysis['file_type'] ?? 'class',
                    'detected_test_type' => $analysis['test_type'] ?? 'unit',
                    'complexity' => $analysis['complexity'] ?? 'low',
                    'dependencies_detected' => $analysis['dependencies'] ?? [],
                    'quality_score' => $qualityValidation['quality_score'],
                    'quality_issues' => $qualityValidation['issues'],
                    'warnings' => $analysis['warnings'] ?? [],
                    'used_chunking' => $useChunking,
                    'chunks_processed' => $useChunking ? $chunksProcessed : null,
                ],
            ]);

            // Log usage
            UsageLog::create([
                'user_id' => $user->id,
                'test_generation_job_id' => $job->id,
                'action' => 'test_generated',
                'tokens_used' => $response['tokens_used'] ?? 0,
                'metadata' => [
                    'language' => $language,
                    'framework' => $framework,
                    'functions_count' => $estimatedFunctions,
                    'quality_score' => $qualityValidation['quality_score'],
                    'used_chunking' => $useChunking,
                ],
            ]);

            // Increment user usage
            $user->incrementUsage($estimatedFunctions);

            return response()->json([
                'success' => true,
                'test_code' => $formattedCode,
                'metadata' => [
                    'original_filename' => $file->getClientOriginalName(),
                    'test_filename' => $testFilename,
                    'language' => $language,
                    'framework' => $framework,
                    'lines_of_code' => $linesOfCode,
                    'test_lines_of_code' => $testLinesOfCode,
                    'functions_count' => $estimatedFunctions,
                    'test_cases_generated' => $testCasesGenerated,
                    'processing_time_seconds' => $processingTime,
                    'syntax_valid' => $validation['valid'],
                    'validation_errors' => $validation['valid'] ? null : $validation['errors'],
                    // Include analysis insights
                    'file_type' => $analysis['file_type'],
                    'test_type' => $analysis['test_type'],
                    'complexity' => $analysis['complexity'],
                    'dependencies' => $analysis['dependencies'],
                    'quality_score' => $qualityValidation['quality_score'],
                    'quality_grade' => $this->getQualityGrade($qualityValidation['quality_score']),
                    'warnings' => $analysis['warnings'],
                ],
                'download_url' => route('api.tests.download', ['jobId' => $job->job_uuid]),
                'job_id' => $job->job_uuid,
            ]);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Test generation failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get quality grade from score
     */
    private function getQualityGrade(int $score): string
    {
        if ($score >= 90) return 'A - Excellent';
        if ($score >= 80) return 'B - Good';
        if ($score >= 70) return 'C - Acceptable';
        if ($score >= 60) return 'D - Needs Improvement';
        return 'F - Poor';
    }

    /**
     * Count test cases in generated code
     */
    private function countTestCases(string $code, string $framework): int
    {
        $count = 0;

        switch ($framework) {
            case 'phpunit':
            case 'pest':
                // Count test methods/functions
                preg_match_all('/^\s*(public\s+)?function\s+test/m', $code, $matches);
                $count += count($matches[0]);
                preg_match_all('/^\s*test\s*\(/m', $code, $matches);
                $count += count($matches[0]);
                preg_match_all('/^\s*it\s*\(/m', $code, $matches);
                $count += count($matches[0]);
                break;

            case 'jest':
            case 'mocha':
            case 'vitest':
                // Count test/it blocks
                preg_match_all('/\b(test|it)\s*\(/m', $code, $matches);
                $count = count($matches[0]);
                break;
        }

        return max(1, $count); // At least 1 if we can't detect
    }

    /**
     * Generate test filename based on original file and framework
     */
    private function generateTestFilename(string $originalFilename, string $framework): string
    {
        $pathInfo = pathinfo($originalFilename);
        $basename = $pathInfo['filename'];
        $extension = $pathInfo['extension'] ?? 'php';

        switch ($framework) {
            case 'phpunit':
                return $basename . 'Test.php';
            case 'pest':
                return $basename . '.test.php';
            case 'jest':
            case 'vitest':
                return $basename . '.test.' . $extension;
            case 'mocha':
                return $basename . '.spec.' . $extension;
            default:
                return $basename . '.test.' . $extension;
        }
    }
}
