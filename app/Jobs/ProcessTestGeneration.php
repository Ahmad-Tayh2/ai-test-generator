<?php

namespace App\Jobs;

use App\Models\TestGenerationJob;
use App\Models\UsageLog;
use App\Services\TestGenerator\GeminiClient;
use App\Services\TestGenerator\OutputFormatter;
use App\Services\TestGenerator\PromptBuilder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessTestGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 300;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public TestGenerationJob $testGenerationJob
    ) {}

    /**
     * Execute the job.
     */
    public function handle(
        GeminiClient $geminiClient,
        PromptBuilder $promptBuilder,
        OutputFormatter $formatter
    ): void
    {
        try {
            $this->testGenerationJob->markAsProcessing();

            // Get the uploaded file
            $uploadedFile = $this->testGenerationJob->uploadedFile;
            
            if (!$uploadedFile) {
                throw new \Exception('Uploaded file not found');
            }

            // Read file content
            $fileContent = Storage::disk('local')->get($uploadedFile->file_path);

            if (!$fileContent) {
                throw new \Exception('Could not read file content');
            }

            // Build prompt
            $prompt = $promptBuilder->buildPrompt(
                $fileContent,
                $uploadedFile->language,
                $this->testGenerationJob->framework,
                $uploadedFile->original_filename
            );

            // Generate test via LLM
            $response = $geminiClient->generateTest($prompt);

            if (!$response['success']) {
                throw new \Exception($response['error'] ?? 'Test generation failed');
            }

            // Extract and format the generated code
            $generatedCode = $formatter->extractCode($response['content']);
            $formattedCode = $formatter->formatCode($generatedCode, $uploadedFile->language);

            // Validate syntax
            $validation = $formatter->validateSyntax($formattedCode, $uploadedFile->language);
            
            if (!$validation['valid']) {
                Log::warning('Generated test has syntax errors', [
                    'job_id' => $this->testGenerationJob->id,
                    'errors' => $validation['errors']
                ]);
            }

            // Generate test filename
            $testFilename = $formatter->generateTestFilename(
                $uploadedFile->original_filename,
                $uploadedFile->language,
                $this->testGenerationJob->framework
            );

            // Save the generated test
            $testPath = "tests/generated/{$this->testGenerationJob->user_id}/{$this->testGenerationJob->job_uuid}/{$testFilename}";
            Storage::disk('local')->put($testPath, $formattedCode);

            // Calculate cost (example: $0.01 per 1000 tokens)
            $tokensUsed = $response['tokens_used'] ?? 0;
            $cost = ($tokensUsed / 1000) * 0.01;

            // Prepare metadata
            $metadata = [
                'test_filename' => $testFilename,
                'tokens_used' => $tokensUsed,
                'input_tokens' => $response['input_tokens'] ?? 0,
                'output_tokens' => $response['output_tokens'] ?? 0,
                'syntax_valid' => $validation['valid'],
                'syntax_errors' => $validation['errors'],
                'estimated_functions' => $uploadedFile->estimated_functions,
            ];

            // Update job status
            $this->testGenerationJob->update([
                'tokens_used' => $tokensUsed,
                'cost' => $cost,
            ]);

            $this->testGenerationJob->markAsCompleted($testPath, $metadata);

            // Log usage
            UsageLog::create([
                'user_id' => $this->testGenerationJob->user_id,
                'test_generation_job_id' => $this->testGenerationJob->id,
                'action' => 'test_generation',
                'files_count' => 1,
                'functions_count' => $uploadedFile->estimated_functions,
                'tokens_consumed' => $tokensUsed,
                'cost' => $cost,
                'details' => $metadata,
            ]);

            // Increment user usage
            $this->testGenerationJob->user->incrementUsage(1, $uploadedFile->estimated_functions);

            Log::info('Test generation completed', [
                'job_id' => $this->testGenerationJob->id,
                'tokens_used' => $tokensUsed,
            ]);

        } catch (\Exception $e) {
            Log::error('Test generation failed', [
                'job_id' => $this->testGenerationJob->id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            $this->testGenerationJob->markAsFailed($e->getMessage());
            
            throw $e;
        }
    }

    /**
     * Handle a job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('Test generation job failed permanently', [
            'job_id' => $this->testGenerationJob->id,
            'error' => $exception->getMessage(),
        ]);

        $this->testGenerationJob->markAsFailed($exception->getMessage());
    }
}
