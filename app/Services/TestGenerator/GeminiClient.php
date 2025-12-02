<?php

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GeminiClient
{
    protected string $apiKey;
    protected string $model;
    protected string $apiUrl;

    public function __construct()
    {
        $this->apiKey = config('gemini.api_key');
        $this->model = config('gemini.model', 'gemini-2.5-pro');
        
        // If base_url is provided, use it directly; otherwise construct it
        $baseUrl = config('gemini.base_url');
        if ($baseUrl) {
            $this->apiUrl = $baseUrl;
        } else {
            $this->apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent";
        }
    }

    public function generateTest(string $prompt, int $maxOutputTokens = null): array
    {
        // Use provided max tokens or default to 32K for large files
        $maxTokens = $maxOutputTokens ?? config('gemini.max_output_tokens', 32768);
        
        try {
            $response = Http::timeout(config('gemini.request_timeout', 180))
                ->post("{$this->apiUrl}?key={$this->apiKey}", [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt]
                            ]
                        ]
                    ],
                    'generationConfig' => [
                        'temperature' => 0.7,
                        'maxOutputTokens' => $maxTokens,
                        'topP' => 0.95,
                        'topK' => 40,
                    ],
                ]);

            if ($response->failed()) {
                Log::error('Gemini API failed', [
                    'status' => $response->status(),
                    'body' => $response->body()
                ]);

                return [
                    'success' => false,
                    'error' => 'API request failed: ' . $response->body(),
                ];
            }

            $data = $response->json();

            // Extract text from Gemini response
            $generatedText = $data['candidates'][0]['content']['parts'][0]['text'] ?? null;

            if (!$generatedText) {
                return [
                    'success' => false,
                    'error' => 'No content generated',
                ];
            }

            // Get token usage
            $inputTokens = $data['usageMetadata']['promptTokenCount'] ?? 0;
            $outputTokens = $data['usageMetadata']['candidatesTokenCount'] ?? 0;
            $totalTokens = $data['usageMetadata']['totalTokenCount'] ?? 0;

            return [
                'success' => true,
                'content' => $generatedText,
                'tokens_used' => $totalTokens,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
            ];

        } catch (\Exception $e) {
            Log::error('Gemini API exception', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function isConfigured(): bool
    {
        return !empty($this->apiKey);
    }
}
