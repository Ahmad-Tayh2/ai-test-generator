<?php

declare(strict_types=1);

namespace App\Services\TestGenerator;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Cache layer for parsed AST results
 * 
 * Caches:
 * - AST parsing results
 * - Test path analysis results
 * - Class metadata
 * 
 * Cache key: hash(file_content + language)
 * TTL: 7 days (configurable)
 */
class ParseCache
{
    protected int $ttl;
    protected bool $enabled;
    protected string $prefix = 'parse_cache:';

    public function __construct()
    {
        $this->enabled = config('cache.parse_cache_enabled', true);
        $this->ttl = config('cache.parse_cache_ttl', 10080); // 7 days in minutes
    }

    /**
     * Get cached parse result
     */
    public function getParseResult(string $code, string $language): ?array
    {
        if (!$this->enabled) {
            return null;
        }

        $key = $this->buildKey($code, $language, 'parse');
        
        try {
            $cached = Cache::get($key);
            
            if ($cached) {
                Log::debug('Parse cache hit', [
                    'key' => $key,
                    'language' => $language,
                ]);
                
                return $cached;
            }
            
            Log::debug('Parse cache miss', [
                'key' => $key,
                'language' => $language,
            ]);
            
            return null;
            
        } catch (\Exception $e) {
            Log::warning('Parse cache read failed', [
                'error' => $e->getMessage(),
            ]);
            
            return null;
        }
    }

    /**
     * Store parse result in cache
     */
    public function setParseResult(string $code, string $language, array $parseResult): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $key = $this->buildKey($code, $language, 'parse');
        
        try {
            $success = Cache::put($key, $parseResult, now()->addMinutes($this->ttl));
            
            if ($success) {
                Log::debug('Parse result cached', [
                    'key' => $key,
                    'language' => $language,
                    'size' => strlen(serialize($parseResult)),
                ]);
            }
            
            return $success;
            
        } catch (\Exception $e) {
            Log::warning('Parse cache write failed', [
                'error' => $e->getMessage(),
            ]);
            
            return false;
        }
    }

    /**
     * Get cached test path analysis
     */
    public function getTestPaths(string $code, string $language): ?array
    {
        if (!$this->enabled) {
            return null;
        }

        $key = $this->buildKey($code, $language, 'paths');
        
        try {
            $cached = Cache::get($key);
            
            if ($cached) {
                Log::debug('Test path cache hit', [
                    'key' => $key,
                    'scenarios' => count($cached),
                ]);
                
                return $cached;
            }
            
            return null;
            
        } catch (\Exception $e) {
            Log::warning('Test path cache read failed', [
                'error' => $e->getMessage(),
            ]);
            
            return null;
        }
    }

    /**
     * Store test path analysis in cache
     */
    public function setTestPaths(string $code, string $language, array $testPaths): bool
    {
        if (!$this->enabled) {
            return false;
        }

        $key = $this->buildKey($code, $language, 'paths');
        
        try {
            $success = Cache::put($key, $testPaths, now()->addMinutes($this->ttl));
            
            if ($success) {
                Log::debug('Test paths cached', [
                    'key' => $key,
                    'scenarios' => count($testPaths),
                ]);
            }
            
            return $success;
            
        } catch (\Exception $e) {
            Log::warning('Test path cache write failed', [
                'error' => $e->getMessage(),
            ]);
            
            return false;
        }
    }

    /**
     * Clear all parse cache
     */
    public function flush(): bool
    {
        try {
            // In production with Redis, use Cache::tags(['parse'])->flush()
            // For now, we'll just document this limitation
            Log::info('Parse cache flush requested (manual clear needed for file/database cache)');
            
            return true;
            
        } catch (\Exception $e) {
            Log::error('Parse cache flush failed', [
                'error' => $e->getMessage(),
            ]);
            
            return false;
        }
    }

    /**
     * Get cache statistics
     */
    public function getStats(): array
    {
        return [
            'enabled' => $this->enabled,
            'ttl_minutes' => $this->ttl,
            'driver' => config('cache.default'),
            'prefix' => $this->prefix,
        ];
    }

    /**
     * Build cache key from code content and language
     */
    protected function buildKey(string $code, string $language, string $type): string
    {
        // Use hash of code + language to create unique key
        $hash = hash('xxh3', $code . '|' . $language);
        
        return $this->prefix . $type . ':' . $language . ':' . $hash;
    }

    /**
     * Check if cache is enabled
     */
    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * Enable cache
     */
    public function enable(): void
    {
        $this->enabled = true;
    }

    /**
     * Disable cache
     */
    public function disable(): void
    {
        $this->enabled = false;
    }

    /**
     * Estimate cache hit rate (requires cache driver with stats)
     */
    public function estimateHitRate(): ?float
    {
        // This would require custom cache driver with hit/miss tracking
        // For now, return null (implement if needed)
        return null;
    }
}
