<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\TestGenerator\GeminiClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;

class SystemController extends Controller
{
    /**
     * @OA\Get(
     *     path="/api/system/health",
     *     tags={"System"},
     *     summary="System health check",
     *     description="Get the health status of all system components (DB, Redis, LLM, Storage)",
     *     @OA\Response(
     *         response=200,
     *         description="System healthy or degraded",
     *         @OA\JsonContent(
     *             @OA\Property(property="status", type="string", enum={"healthy","degraded","unhealthy"}),
     *             @OA\Property(property="services", type="object",
     *                 @OA\Property(property="database", type="string"),
     *                 @OA\Property(property="redis", type="string"),
     *                 @OA\Property(property="llm", type="string"),
     *                 @OA\Property(property="storage", type="string"),
     *             ),
     *         )
     *     ),
     *     @OA\Response(response=503, description="System unhealthy")
     * )
     */
    public function health(GeminiClient $geminiClient)
    {
        $health = [
            'status' => 'healthy',
            'timestamp' => now()->toIso8601String(),
            'services' => [],
        ];

        // Check database
        try {
            DB::connection()->getPdo();
            $health['services']['database'] = 'up';
        } catch (\Exception $e) {
            $health['services']['database'] = 'down';
            $health['status'] = 'unhealthy';
        }

        // Check Redis/Queue
        try {
            Cache::store('redis')->get('health_check');
            $health['services']['redis'] = 'up';
            $health['services']['queue'] = 'up';
        } catch (\Exception $e) {
            $health['services']['redis'] = 'down';
            $health['services']['queue'] = 'down';
        }

        // Check LLM
        if ($geminiClient->isConfigured()) {
            $health['services']['llm'] = 'configured';
        } else {
            $health['services']['llm'] = 'not_configured';
            $health['status'] = 'degraded';
        }

        // Check storage
        try {
            Storage::disk('local')->exists('.');
            $health['services']['storage'] = 'up';
        } catch (\Exception $e) {
            $health['services']['storage'] = 'down';
            $health['status'] = 'unhealthy';
        }

        $statusCode = match($health['status']) {
            'healthy' => 200,
            'degraded' => 200,
            'unhealthy' => 503,
            default => 500,
        };

        return response()->json($health, $statusCode);
    }

    /**
     * @OA\Get(
     *     path="/api/system/models",
     *     tags={"System"},
     *     summary="List available AI models",
     *     description="Get list of available LLM models and supported languages/frameworks",
     *     @OA\Response(
     *         response=200,
     *         description="Models and languages list",
     *         @OA\JsonContent(
     *             @OA\Property(property="available_models", type="array", @OA\Items(type="object")),
     *             @OA\Property(property="supported_languages", type="array", @OA\Items(type="object")),
     *         )
     *     )
     * )
     */
    public function models()
    {
        return response()->json([
            'available_models' => [
                [
                    'name' => 'Gemini 2.0 Flash (Experimental)',
                    'id' => 'gemini-2.0-flash-exp',
                    'provider' => 'Google',
                    'status' => 'active',
                    'default' => true,
                ],
            ],
            'supported_languages' => [
                [
                    'name' => 'PHP',
                    'id' => 'php',
                    'frameworks' => ['PHPUnit', 'Pest'],
                ],
                [
                    'name' => 'JavaScript',
                    'id' => 'javascript',
                    'frameworks' => ['Jest', 'Mocha', 'Vitest'],
                ],
                [
                    'name' => 'TypeScript',
                    'id' => 'typescript',
                    'frameworks' => ['Jest', 'Vitest'],
                ],
            ],
        ]);
    }
}
