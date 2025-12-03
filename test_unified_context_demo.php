<?php

/**
 * DEMONSTRATION: How UnifiedTestContext and Intelligent Assembler Work
 * 
 * This shows how the two new components solve the consistency and quality problems.
 */

require_once __DIR__ . '/vendor/autoload.php';

use App\Services\TestGenerator\UniversalCodeParser;
use App\Services\TestGenerator\UnifiedTestContext;
use App\Services\TestGenerator\TestAssembler;

// Sample PHP code to test
$sampleCode = <<<'PHP'
<?php

namespace App\Services;

use PhpParser\Parser;
use PhpParser\Lexer;

class CodeAnalyzer
{
    private Parser $parser;
    private Lexer $lexer;
    
    public function __construct(Parser $parser, Lexer $lexer)
    {
        $this->parser = $parser;
        $this->lexer = $lexer;
    }
    
    public function analyze(string $code): array
    {
        $ast = $this->parser->parse($code);
        return ['ast' => $ast, 'tokens' => count($ast)];
    }
    
    public function validate(string $code): bool
    {
        try {
            $this->parser->parse($code);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}
PHP;

echo "=== UNIFIED TEST CONTEXT DEMO ===\n\n";

// Build unified context
$parser = new UniversalCodeParser();
$contextBuilder = new UnifiedTestContext($parser);

$context = $contextBuilder->buildContext($sampleCode, 'php');

echo "1. FILE OVERVIEW:\n";
print_r($context['file_overview']);

echo "\n2. IMPORTS (for assembler):\n";
print_r($context['imports']);

echo "\n3. CLASS INFO:\n";
print_r($context['class_info']);

echo "\n4. DEPENDENCIES (for mocking):\n";
print_r($context['dependencies']);

echo "\n5. ALL FUNCTION SIGNATURES:\n";
foreach ($context['all_functions'] as $func) {
    echo "  - {$func['signature']}\n";
}

echo "\n6. METADATA:\n";
print_r($context['metadata']);

echo "\n\n=== INTELLIGENT ASSEMBLER DEMO ===\n\n";

// Simulate LLM responses with nested classes (the problem!)
$badLlmResponses = [
    [
        'function_name' => 'analyze',
        'method_name' => 'testAnalyze_happy_path',
        'method_code' => <<<'PHP'
class CodeAnalyzerTest extends TestCase {
    public function testAnalyze_happy_path(): void
    {
        $analyzer = new CodeAnalyzer($this->parser, $this->lexer);
        $result = $analyzer->analyze('<?php echo "test"; ?>');
        $this->assertIsArray($result);
    }
}
PHP
    ],
    [
        'function_name' => 'validate',
        'method_name' => 'testValidate_success',
        'method_code' => <<<'PHP'
class CodeAnalyzerTest extends TestCase {
    public function testValidate_success(): void
    {
        $analyzer = new CodeAnalyzer($this->parser, $this->lexer);
        $result = $analyzer->validate('<?php echo "test"; ?>');
        $this->assertTrue($result);
    }
}
PHP
    ],
];

echo "BAD LLM RESPONSES (with nested classes):\n";
echo "Response 1: " . substr($badLlmResponses[0]['method_code'], 0, 50) . "...\n";
echo "Response 2: " . substr($badLlmResponses[1]['method_code'], 0, 50) . "...\n";

// Intelligent assembler extracts ONLY methods
$assembler = new TestAssembler();
$cleanFile = $assembler->assembleFromMethods($badLlmResponses, $context, 'phpunit');

echo "\n\nCLEAN ASSEMBLED FILE:\n";
echo $cleanFile;

echo "\n\n=== BENEFITS ===\n\n";
echo "✅ 1. SAME CONTEXT: All batches get identical file overview, imports, structure\n";
echo "✅ 2. SMART EXTRACTION: Ignores LLM class wrappers, extracts only test methods\n";
echo "✅ 3. SINGLE CLASS: Merges all methods into ONE clean class\n";
echo "✅ 4. CORRECT IMPORTS: Uses imports from UnifiedTestContext (not from LLM)\n";
echo "✅ 5. PROPER FORMATTING: Deduplicated setUp, proper spacing\n\n";
PHP
