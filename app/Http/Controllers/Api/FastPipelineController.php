<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TestGenerator\FastPipelineOrchestrator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Fast Pipeline API Controller
 * 
 * Provides REST API endpoints for fast test generation pipeline
 */
class FastPipelineController extends Controller
{
    protected FastPipelineOrchestrator $orchestrator;

    public function __construct(FastPipelineOrchestrator $orchestrator)
    {
        $this->orchestrator = $orchestrator;
    }

    /**
     * Check if fast pipeline is ready
     * 
     * GET /api/v1/fast-pipeline/status
     */
    public function status(): JsonResponse
    {
        $readiness = $this->orchestrator->isReady();
        $stats = $this->orchestrator->getPerformanceSummary();
        
        return response()->json([
            'ready' => $readiness['ready'],
            'checks' => $readiness['checks'],
            'config' => [
                'enabled' => config('gemini.use_fast_pipeline'),
                'model' => config('gemini.flash_model'),
                'max_parallel_batches' => config('gemini.max_parallel_batches', 5),
            ],
            'stats' => $stats,
        ]);
    }

    /**
     * Generate tests using fast pipeline
     * 
     * POST /api/v1/fast-pipeline/generate
     * 
     * Request body:
     * {
     *   "code": "<?php ... source code ...",
     *   "language": "php",
     *   "framework": "phpunit"
     * }
     */
    public function generate(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|max:1000000',
            'language' => 'required|string|in:php,javascript,typescript',
            'framework' => 'string|in:phpunit,pest,jest,mocha,vitest',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $code = $request->input('code');
        $language = $request->input('language');
        $framework = $request->input('framework', 'phpunit');

        // Check if fast pipeline is enabled
        if (!config('gemini.use_fast_pipeline')) {
            return response()->json([
                'success' => false,
                'error' => 'Fast pipeline is disabled. Set USE_FAST_PIPELINE=true in .env',
            ], 503);
        }

        // Check if pipeline is ready
        $readiness = $this->orchestrator->isReady();
        if (!$readiness['ready']) {
            return response()->json([
                'success' => false,
                'error' => 'Fast pipeline not ready',
                'checks' => $readiness['checks'],
            ], 503);
        }

        try {
            Log::info('Fast pipeline API request', [
                'language' => $language,
                'framework' => $framework,
                'code_size' => strlen($code),
            ]);

            $result = $this->orchestrator->execute($code, $language, $framework);

            if ($result['success']) {
                return response()->json([
                    'success' => true,
                    'test_code' => $result['test_code'],
                    'metrics' => [
                        'total_time_ms' => $result['metrics']['total_time_ms'] ?? 0,
                        'parse_time_ms' => $result['metrics']['parse_time_ms'] ?? 0,
                        'generation_time_ms' => $result['metrics']['generation_time_ms'] ?? 0,
                        'validation_time_ms' => $result['metrics']['validation_time_ms'] ?? 0,
                        'assembly_time_ms' => $result['metrics']['assembly_time_ms'] ?? 0,
                        'tests_generated' => $result['metrics']['tests_generated'] ?? 0,
                        'total_tokens' => $result['metrics']['total_tokens'] ?? 0,
                        'estimated_cost' => $result['metrics']['estimated_cost'] ?? 0,
                        'cache_hit' => $result['metrics']['cache_hit'] ?? false,
                    ],
                    'validation' => $result['validation'] ?? null,
                ]);
            } else {
                return response()->json([
                    'success' => false,
                    'error' => $result['error'] ?? 'Test generation failed',
                    'metrics' => $result['metrics'] ?? [],
                ], 500);
            }

        } catch (\Exception $e) {
            Log::error('Fast pipeline API error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get performance metrics
     * 
     * GET /api/v1/fast-pipeline/metrics
     */
    public function metrics(): JsonResponse
    {
        $summary = $this->orchestrator->getPerformanceSummary();
        
        return response()->json([
            'success' => true,
            'metrics' => $summary,
        ]);
    }
}
