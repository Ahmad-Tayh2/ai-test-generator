<?php

require __DIR__ . '/vendor/autoload.php';

use App\Services\TestGenerator\CodeAnalyzer;

$analyzer = new CodeAnalyzer();

$content = file_get_contents(__DIR__ . '/example_UserController.php');

$analysis = $analyzer->analyze($content, 'UserController.php', 'php');

echo "=== CODE ANALYSIS RESULTS ===\n\n";
echo "Framework: " . ($analysis['framework'] ?? 'none') . "\n";
echo "File Type: " . $analysis['file_type'] . "\n";
echo "Test Type: " . $analysis['test_type'] . "\n";
echo "Complexity: " . $analysis['complexity'] . "\n";
echo "Needs Mocking: " . ($analysis['needs_mocking'] ? 'Yes' : 'No') . "\n";
echo "Needs Factories: " . ($analysis['needs_factories'] ? 'Yes' : 'No') . "\n\n";

echo "Dependencies Detected:\n";
foreach ($analysis['dependencies'] as $dep) {
    echo "  - $dep\n";
}

echo "\nEdge Cases to Test:\n";
foreach ($analysis['edge_cases'] as $edge) {
    echo "  - $edge\n";
}

echo "\nWarnings:\n";
foreach ($analysis['warnings'] as $warning) {
    echo "  - $warning\n";
}

echo "\n=== END ANALYSIS ===\n";
