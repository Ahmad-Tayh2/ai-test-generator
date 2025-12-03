<?php

namespace App\Jobs;

use App\Models\TestGenerationJob;
use App\Models\UsageLog;
use App\Services\TestGenerator\FastPipelineOrchestrator;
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

    public int $tries = 1;
    public int $timeout = 300;

    public function __construct(
        public TestGenerationJob $testGenerationJob
    ) {}

    public function handle(
        FastPipelineOrchestrator $orchestrator,
        GeminiClient $geminiClient,
        PromptBuilder $promptBuilder,
        OutputFormatter $formatter
    ): void
    {
        try {
            $this->testGenerationJob->markAsProcessing();

            $uploadedFile = $this->testGenerationJob->uploadedFile;
            
            if (!$uploadedFile) {
                throw new \Exception('Uploaded file not found');
            }

            $fileContent = Storage::disk('local')->get($uploadedFile->file_path);

            if (!$fileContent) {
                throw new \Exception('Could not read file content');
            }

            $useFastPipeline = config('gemini.use_fast_pipeline', false);
            
            if ($useFastPipeline && $orchestrator->isReady()['ready']) {
                $this->handleFastPipeline($orchestrator, $uploadedFile, $fileContent);
            } else {
                $this->handleLegacyPipeline($geminiClient, $promptBuilder, $formatter, $uploadedFile, $fileContent);
            }

        } catch (\Exception $e) {
            Log::error('Test generation failed', [
                'job_id' => $this->testGenerationJob->id,
                'error' => $e->getMessage(),
            ]);

            $this->testGenerationJob->markAsFailed($e->getMessage());
            throw $e;
        }
    }

    protected function handleFastPipeline($orchestrator, $uploadedFile, string $fileContent): void
    {
        $result = $orchestrator->execute(
            $fileContent,
            $uploadedFile->language,
            $this->testGenerationJob->framework
        );

        if (!$result['success']) {
            throw new \Exception($result['error'] ?? 'Fast pipeline failed');
        }

        $testFilename = str_replace('.php', 'Test.php', $uploadedFile->original_filename);
        $testPath = "tests/generated/{$this->testGenerationJob->user_id}/{$this->testGenerationJob->job_uuid}/{$testFilename}";
        Storage::disk('local')->put($testPath, $result['test_code']);

        $tokensUsed = $result['metrics']['total_tokens'] ?? 0;
        $cost = ($tokensUsed / 1000) * 0.01;

        $metadata = [
            'test_filename' => $testFilename,
            'tokens_used' => $tokensUsed,
            'tests_generated' => $result['generated_tests_count'] ?? 0,
            'pipeline_type' => 'fast',
            'pipeline_metrics' => $result['metrics'],
        ];

        $this->testGenerationJob->update(['tokens_used' => $tokensUsed, 'cost' => $cost]);
        $this->testGenerationJob->markAsCompleted($testPath, $metadata);

        UsageLog::create([
            'user_id' => $this->testGenerationJob->user_id,
            'test_generation_job_id' => $this->testGenerationJob->id,
            'action' => 'test_generation_fast',
            'files_count' => 1,
            'functions_count' => $result['generated_tests_count'] ?? 0,
            'tokens_consumed' => $tokensUsed,
            'cost' => $cost,
            'details' => $metadata,
        ]);

        $this->testGenerationJob->user->incrementUsage(1, $result['generated_tests_count'] ?? 0);
    }

    protected function handleLegacyPipeline($geminiClient, $promptBuilder, $formatter, $uploadedFile, string $fileContent): void
    {
        $prompt = $promptBuilder->buildPrompt(
            $fileContent,
            $uploadedFile->language,
            $this->testGenerationJob->framework,
            $uploadedFile->original_filename
        );

        $response = $geminiClient->generateTest($prompt);

        if (!$response['success']) {
            throw new \Exception($response['error'] ?? 'Test generation failed');
        }

        $generatedCode = $formatter->extractCode($response['content']);
        $formattedCode = $formatter->formatCode($generatedCode, $uploadedFile->language);
        $validation = $formatter->validateSyntax($formattedCode, $uploadedFile->language);

        $testFilename = $formatter->generateTestFilename(
            $uploadedFile->original_filename,
            $uploadedFile->language,
            $this->testGenerationJob->framework
        );

        $testPath = "tests/generated/{$this->testGenerationJob->user_id}/{$this->testGenerationJob->job_uuid}/{$testFilename}";
        Storage::disk('local')->put($testPath, $formattedCode);

        $tokensUsed = $response['tokens_used'] ?? 0;
        $cost = ($tokensUsed / 1000) * 0.01;

        $metadata = [
            'test_filename' => $testFilename,
            'tokens_used' => $tokensUsed,
            'syntax_valid' => $validation['valid'],
            'pipeline_type' => 'legacy',
        ];

        $this->testGenerationJob->update(['tokens_used' => $tokensUsed, 'cost' => $cost]);
        $this->testGenerationJob->markAsCompleted($testPath, $metadata);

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

        $this->testGenerationJob->user->incrementUsage(1, $uploadedFile->estimated_functions);
    }

    public function failed(\Throwable $exception): void
    {
        $this->testGenerationJob->markAsFailed($exception->getMessage());
    }
}
