#!/usr/bin/env php
<?php

/**
 * Fast Pipeline End-to-End Test
 * 
 * Tests the complete fast pipeline (Phases 1-6) with a real Laravel controller
 * Verifies: parsing → analysis → generation → validation → assembly
 */

require __DIR__ . '/../vendor/autoload.php';

use App\Services\TestGenerator\FastPipelineOrchestrator;
use Illuminate\Support\Facades\App;

// Bootstrap Laravel
$app = require_once __DIR__ . '/../bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

echo "\n" . str_repeat('=', 80) . "\n";
echo "FAST PIPELINE END-TO-END TEST\n";
echo str_repeat('=', 80) . "\n\n";

// Check if fast pipeline is enabled
$useFastPipeline = config('gemini.use_fast_pipeline');
echo "📋 Config Check:\n";
echo "  - USE_FAST_PIPELINE: " . ($useFastPipeline ? 'ENABLED ✓' : 'DISABLED ✗') . "\n";
echo "  - GEMINI_API_KEY: " . (config('gemini.api_key') ? 'SET ✓' : 'NOT SET ✗') . "\n";
echo "\n";

// Check orchestrator readiness
$orchestrator = App::make(FastPipelineOrchestrator::class);
$readiness = $orchestrator->isReady();

echo "🔧 Pipeline Readiness:\n";
foreach ($readiness['checks'] as $check => $status) {
    echo "  - {$check}: " . ($status ? '✓' : '✗') . "\n";
}
echo "  - Overall: " . ($readiness['ready'] ? 'READY ✓' : 'NOT READY ✗') . "\n";

if (!$readiness['ready']) {
    echo "\n❌ Pipeline not ready. Failed checks: " . implode(', ', array_keys(array_filter($readiness['checks'], fn($s) => !$s))) . "\n";
    exit(1);
}

echo "\n";

// Test with example controller
$testFile = __DIR__ . '/../examples/UserController.php';

if (!file_exists($testFile)) {
    echo "❌ Test file not found: {$testFile}\n";
    exit(1);
}

$sourceCode = file_get_contents($testFile);
$fileSize = strlen($sourceCode);
$lineCount = substr_count($sourceCode, "\n") + 1;

echo "📄 Test File: examples/UserController.php\n";
echo "  - Size: " . number_format($fileSize) . " bytes\n";
echo "  - Lines: {$lineCount}\n";
echo "\n";

// Run the pipeline
echo "🚀 Running Fast Pipeline...\n\n";

$startTime = microtime(true);

try {
    $result = $orchestrator->executeAndSave(
        $sourceCode,
        'php',
        'phpunit',
        'UserControllerTest.php'
    );
    
    $totalTime = (microtime(true) - $startTime) * 1000;
    
    if ($result['success']) {
        echo "✅ SUCCESS!\n\n";
        
        // Display results
        echo "📊 Results:\n";
        echo "  - Generated Tests: {$result['generated_tests_count']}\n";
        echo "  - Test File: {$result['test_file_path']}\n";
        echo "  - File Size: " . number_format(strlen($result['test_code'])) . " bytes\n";
        echo "\n";
        
        // Display performance metrics
        $metrics = $result['metrics'];
        echo "⚡ Performance Metrics:\n";
        echo "  - Total Time: " . number_format($totalTime, 2) . "ms\n";
        echo "  - Parse Time: " . number_format($metrics['parse_time_ms'] ?? 0, 2) . "ms\n";
        echo "  - Analysis Time: " . number_format($metrics['analysis_time_ms'] ?? 0, 2) . "ms\n";
        echo "  - Generation Time: " . number_format($metrics['generation_time_ms'] ?? 0, 2) . "ms\n";
        echo "  - Validation Time: " . number_format($metrics['validation_time_ms'] ?? 0, 2) . "ms\n";
        echo "  - Assembly Time: " . number_format($metrics['assembly_time_ms'] ?? 0, 2) . "ms\n";
        echo "\n";
        
        // Display cost metrics
        echo "💰 Cost Metrics:\n";
        echo "  - Total Tokens: " . number_format($metrics['total_tokens'] ?? 0) . "\n";
        echo "  - Estimated Cost: $" . number_format($metrics['estimated_cost'] ?? 0, 4) . "\n";
        echo "\n";
        
        // Display validation summary
        if (isset($metrics['validation_summary'])) {
            $valid = $metrics['validation_summary']['tests_passed'] ?? 0;
            $total = $metrics['validation_summary']['tests_validated'] ?? 0;
            $percentage = $total > 0 ? ($valid / $total * 100) : 0;
            
            echo "✓ Validation Summary:\n";
            echo "  - Tests Validated: {$total}\n";
            echo "  - Tests Passed: {$valid}\n";
            echo "  - Pass Rate: " . number_format($percentage, 1) . "%\n";
            echo "\n";
        }
        
        // Show sample of generated code
        echo "📝 Generated Test Preview (first 30 lines):\n";
        echo str_repeat('-', 80) . "\n";
        $lines = explode("\n", $result['test_code']);
        echo implode("\n", array_slice($lines, 0, 30));
        if (count($lines) > 30) {
            echo "\n... (" . (count($lines) - 30) . " more lines)\n";
        }
        echo "\n" . str_repeat('-', 80) . "\n\n";
        
        // Performance comparison
        $legacyEstimate = 85000; // 85 seconds average for legacy pipeline
        $speedup = $legacyEstimate / $totalTime;
        $timeSaved = ($legacyEstimate - $totalTime) / 1000;
        
        echo "📈 Performance Comparison:\n";
        echo "  - Fast Pipeline: " . number_format($totalTime, 0) . "ms\n";
        echo "  - Legacy Estimate: ~85,000ms\n";
        echo "  - Speedup: " . number_format($speedup, 1) . "x faster\n";
        echo "  - Time Saved: ~" . number_format($timeSaved, 1) . " seconds\n";
        echo "\n";
        
        // Target achievement
        $targetMin = 5000;  // 5s
        $targetMax = 15000; // 15s
        $meetsTarget = $totalTime >= $targetMin && $totalTime <= $targetMax;
        
        echo "🎯 Target Achievement:\n";
        echo "  - Target Range: 5-15 seconds\n";
        echo "  - Actual Time: " . number_format($totalTime / 1000, 2) . " seconds\n";
        echo "  - Status: " . ($meetsTarget ? '✓ TARGET MET' : ($totalTime < $targetMin ? '✓ EXCEEDED TARGET' : '✗ ABOVE TARGET')) . "\n";
        echo "\n";
        
        exit(0);
        
    } else {
        echo "❌ FAILED!\n\n";
        echo "Error: {$result['error']}\n";
        
        if (isset($result['metrics'])) {
            echo "\nPartial Metrics:\n";
            
            $m = $result['metrics'];
            if (isset($m['parse_time_ms'])) {
                echo "  ✓ Parsing: " . number_format($m['parse_time_ms'], 2) . "ms\n";
            }
            if (isset($m['path_analysis_time_ms'])) {
                echo "  ✓ Analysis: " . number_format($m['path_analysis_time_ms'], 2) . "ms\n";
                echo "  ✓ Scenarios: " . ($m['total_scenarios'] ?? 0) . "\n";
            }
            if (isset($m['generation_failures']) && $m['generation_failures'] > 0) {
                echo "  ✗ Generation: {$m['generation_failures']} failures\n";
                echo "\n💡 This is likely due to Gemini API quota exhaustion.\n";
                echo "   Wait for quota refresh or upgrade to paid tier.\n";
            }
        }
        
        exit(1);
    }
    
} catch (\Exception $e) {
    $totalTime = (microtime(true) - $startTime) * 1000;
    
    echo "❌ EXCEPTION!\n\n";
    echo "Error: {$e->getMessage()}\n";
    echo "File: {$e->getFile()}:{$e->getLine()}\n";
    echo "\nStack Trace:\n{$e->getTraceAsString()}\n";
    echo "\nTime before failure: " . number_format($totalTime, 2) . "ms\n";
    
    exit(1);
}
