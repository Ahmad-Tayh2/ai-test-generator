<?php

namespace App\Services\TestGenerator;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use Illuminate\Support\Facades\Log;

/**
 * PHP AST Parser Service
 * 
 * Parses PHP files using nikic/php-parser to extract:
 * - Functions and methods with full metadata
 * - Class information (properties, traits, extends, implements)
 * - Dependencies (DB, Cache, Http, Queue, etc.)
 * - Complexity metrics
 * 
 * Supports both PHPUnit and Pest testing frameworks.
 */
class PhpAstParser
{
    protected $parser;
    protected $traverser;

    public function __construct()
    {
        // Create parser for newest PHP version
        $this->parser = (new ParserFactory)->createForNewestSupportedVersion();
        
        // Set up traverser with name resolver
        $this->traverser = new NodeTraverser();
        $this->traverser->addVisitor(new NameResolver());
    }

    /**
     * Parse PHP code into AST
     * 
     * @param string $code PHP code to parse
     * @return array AST statements
     * @throws \Exception if parsing fails
     */
    public function parse(string $code): array
    {
        try {
            $ast = $this->parser->parse($code);
            
            if ($ast === null) {
                throw new \Exception('Failed to parse PHP code: AST is null');
            }
            
            // Resolve names (namespaces, classes, functions)
            $ast = $this->traverser->traverse($ast);
            
            return $ast;
        } catch (Error $e) {
            Log::error('PHP parsing failed', [
                'error' => $e->getMessage(),
                'line' => $e->getStartLine(),
            ]);
            
            throw new \Exception('PHP parsing error: ' . $e->getMessage());
        }
    }

    /**
     * Extract all functions and methods from AST
     * 
     * @param array $ast AST statements
     * @return array Array of function metadata
     */
    public function extractFunctions(array $ast): array
    {
        $functions = [];
        
        foreach ($ast as $node) {
            // Handle namespace (traverse into it)
            if ($node instanceof Stmt\Namespace_) {
                $functions = array_merge($functions, $this->extractFunctions($node->stmts));
                continue;
            }
            
            // Handle class methods
            if ($node instanceof Stmt\Class_) {
                $className = $node->name ? $node->name->toString() : 'AnonymousClass';
                
                foreach ($node->stmts as $stmt) {
                    if ($stmt instanceof Stmt\ClassMethod) {
                        $functions[] = $this->extractMethodMetadata($stmt, $className);
                    }
                }
            }
            
            // Handle standalone functions
            if ($node instanceof Stmt\Function_) {
                $functions[] = $this->extractFunctionMetadata($node);
            }
            
            // Handle traits
            if ($node instanceof Stmt\Trait_) {
                $traitName = $node->name ? $node->name->toString() : 'AnonymousTrait';
                
                foreach ($node->stmts as $stmt) {
                    if ($stmt instanceof Stmt\ClassMethod) {
                        $functions[] = $this->extractMethodMetadata($stmt, $traitName, true);
                    }
                }
            }
        }
        
        return $functions;
    }

    /**
     * Extract metadata from a class method
     */
    protected function extractMethodMetadata(Stmt\ClassMethod $method, string $className, bool $isTrait = false): array
    {
        $name = $method->name->toString();
        $startLine = $method->getStartLine();
        $endLine = $method->getEndLine();
        
        return [
            'name' => $name,
            'full_name' => $className . '::' . $name,
            'type' => 'method',
            'class_name' => $className,
            'is_trait_method' => $isTrait,
            'visibility' => $this->getVisibility($method),
            'is_static' => $method->isStatic(),
            'is_abstract' => $method->isAbstract(),
            'is_final' => $method->isFinal(),
            'params' => $this->extractParameters($method->params),
            'return_type' => $this->extractReturnType($method),
            'docblock' => $method->getDocComment() ? $method->getDocComment()->getText() : null,
            'body' => $this->getNodeCode($method),
            'start_line' => $startLine,
            'end_line' => $endLine,
            'lines_count' => $endLine - $startLine + 1,
            'complexity' => $this->calculateComplexity($method),
            'has_return' => $this->hasReturn($method),
            'throws' => $this->extractThrows($method),
            'calls' => $this->extractMethodCalls($method),
        ];
    }

    /**
     * Extract metadata from a standalone function
     */
    protected function extractFunctionMetadata(Stmt\Function_ $function): array
    {
        $name = $function->name->toString();
        $startLine = $function->getStartLine();
        $endLine = $function->getEndLine();
        
        return [
            'name' => $name,
            'full_name' => $name,
            'type' => 'function',
            'class_name' => null,
            'is_trait_method' => false,
            'visibility' => 'public',
            'is_static' => false,
            'is_abstract' => false,
            'is_final' => false,
            'params' => $this->extractParameters($function->params),
            'return_type' => $this->extractReturnType($function),
            'docblock' => $function->getDocComment() ? $function->getDocComment()->getText() : null,
            'body' => $this->getNodeCode($function),
            'start_line' => $startLine,
            'end_line' => $endLine,
            'lines_count' => $endLine - $startLine + 1,
            'complexity' => $this->calculateComplexity($function),
            'has_return' => $this->hasReturn($function),
            'throws' => $this->extractThrows($function),
            'calls' => $this->extractMethodCalls($function),
        ];
    }

    /**
     * Extract class information from AST
     */
    public function extractClassInfo(array $ast): array
    {
        foreach ($ast as $node) {
            if ($node instanceof Stmt\Namespace_) {
                $namespace = $node->name ? $node->name->toString() : null;
                
                foreach ($node->stmts as $stmt) {
                    if ($stmt instanceof Stmt\Class_) {
                        return $this->buildClassInfo($stmt, $namespace);
                    }
                }
            } elseif ($node instanceof Stmt\Class_) {
                return $this->buildClassInfo($node, null);
            }
        }
        
        return [
            'name' => null,
            'namespace' => null,
            'full_name' => null,
            'extends' => null,
            'implements' => [],
            'traits' => [],
            'properties' => [],
            'constants' => [],
            'is_abstract' => false,
            'is_final' => false,
            'imports' => $this->extractImports($ast),
        ];
    }

    /**
     * Build class information
     */
    protected function buildClassInfo(Stmt\Class_ $class, ?string $namespace): array
    {
        $className = $class->name ? $class->name->toString() : 'AnonymousClass';
        $fullName = $namespace ? $namespace . '\\' . $className : $className;
        
        return [
            'name' => $className,
            'namespace' => $namespace,
            'full_name' => $fullName,
            'extends' => $class->extends ? $class->extends->toString() : null,
            'implements' => $this->extractImplements($class),
            'traits' => $this->extractTraits($class),
            'properties' => $this->extractProperties($class),
            'constants' => $this->extractConstants($class),
            'is_abstract' => $class->isAbstract(),
            'is_final' => $class->isFinal(),
            'imports' => [], // Will be populated from parent scope
        ];
    }

    /**
     * Extract dependencies from AST (DB, Cache, Http, etc.)
     */
    public function extractDependencies(array $ast): array
    {
        $dependencies = [
            'database' => false,
            'cache' => false,
            'http' => false,
            'storage' => false,
            'queue' => false,
            'mail' => false,
            'auth' => false,
            'event' => false,
            'external_services' => [],
            'injected_dependencies' => [],
        ];
        
        $visitor = new class($dependencies) extends \PhpParser\NodeVisitorAbstract {
            private $deps;
            
            public function __construct(&$deps) {
                $this->deps = &$deps;
            }
            
            public function enterNode(Node $node) {
                // Check for static calls (DB::, Cache::, etc.)
                if ($node instanceof Node\Expr\StaticCall) {
                    if ($node->class instanceof Node\Name) {
                        $className = $node->class->toString();
                        $parts = $node->class->getParts();
                        $shortName = end($parts);
                        
                        if ($shortName === 'DB' || $className === 'DB') $this->deps['database'] = true;
                        if ($shortName === 'Cache' || $className === 'Cache') $this->deps['cache'] = true;
                        if ($shortName === 'Http' || $className === 'Http') $this->deps['http'] = true;
                        if ($shortName === 'Storage' || $className === 'Storage') $this->deps['storage'] = true;
                        if ($shortName === 'Queue' || $className === 'Queue') $this->deps['queue'] = true;
                        if ($shortName === 'Mail' || $className === 'Mail') $this->deps['mail'] = true;
                        if ($shortName === 'Auth' || $className === 'Auth') $this->deps['auth'] = true;
                        if ($shortName === 'Event' || $className === 'Event') $this->deps['event'] = true;
                    }
                }
                
                // Check for method calls on models (User::create, User::find, etc.)
                if ($node instanceof Node\Expr\StaticCall) {
                    if ($node->name instanceof Node\Identifier) {
                        $methodName = $node->name->toString();
                        if (in_array($methodName, ['create', 'update', 'delete', 'find', 'findOrFail', 'first', 'all', 'where'])) {
                            $this->deps['database'] = true;
                        }
                    }
                }
                
                // Check for method calls on $this
                if ($node instanceof Node\Expr\MethodCall) {
                    if ($node->var instanceof Node\Expr\Variable && $node->var->name === 'this') {
                        if ($node->name instanceof Node\Identifier) {
                            $methodName = $node->name->toString();
                            
                            // Common Laravel patterns
                            if (in_array($methodName, ['save', 'create', 'update', 'delete', 'find'])) {
                                $this->deps['database'] = true;
                            }
                            if (in_array($methodName, ['cache', 'remember'])) {
                                $this->deps['cache'] = true;
                            }
                            if (in_array($methodName, ['dispatch', 'dispatchNow'])) {
                                $this->deps['queue'] = true;
                            }
                        }
                    }
                }
                
                // Check constructor dependencies
                if ($node instanceof Stmt\ClassMethod && $node->name->toString() === '__construct') {
                    foreach ($node->params as $param) {
                        if ($param->type instanceof Node\Name) {
                            $this->deps['injected_dependencies'][] = $param->type->toString();
                        }
                    }
                }
            }
        };
        
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse($ast);
        
        return $dependencies;
    }

    /**
     * Calculate cyclomatic complexity
     */
    public function calculateComplexity($node): int
    {
        $complexity = 1; // Base complexity
        
        $visitor = new class($complexity) extends \PhpParser\NodeVisitorAbstract {
            private $complexity;
            
            public function __construct(&$complexity) {
                $this->complexity = &$complexity;
            }
            
            public function enterNode(Node $node) {
                // Decision points increase complexity
                if ($node instanceof Node\Stmt\If_) $this->complexity++;
                if ($node instanceof Node\Stmt\ElseIf_) $this->complexity++;
                if ($node instanceof Node\Stmt\For_) $this->complexity++;
                if ($node instanceof Node\Stmt\Foreach_) $this->complexity++;
                if ($node instanceof Node\Stmt\While_) $this->complexity++;
                if ($node instanceof Node\Stmt\Do_) $this->complexity++;
                if ($node instanceof Node\Stmt\Case_) $this->complexity++;
                if ($node instanceof Node\Stmt\Catch_) $this->complexity++;
                if ($node instanceof Node\Expr\Ternary) $this->complexity++;
                if ($node instanceof Node\Expr\BinaryOp\BooleanAnd) $this->complexity++;
                if ($node instanceof Node\Expr\BinaryOp\BooleanOr) $this->complexity++;
                if ($node instanceof Node\Expr\BinaryOp\LogicalAnd) $this->complexity++;
                if ($node instanceof Node\Expr\BinaryOp\LogicalOr) $this->complexity++;
            }
        };
        
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse([$node]);
        
        return $complexity;
    }

    /**
     * Get visibility of a method
     */
    protected function getVisibility(Stmt\ClassMethod $method): string
    {
        if ($method->isPublic()) return 'public';
        if ($method->isProtected()) return 'protected';
        if ($method->isPrivate()) return 'private';
        return 'public'; // Default
    }

    /**
     * Extract function/method parameters
     */
    protected function extractParameters(array $params): array
    {
        $parameters = [];
        
        foreach ($params as $param) {
            $parameters[] = [
                'name' => $param->var instanceof Node\Expr\Variable ? $param->var->name : 'unknown',
                'type' => $param->type ? $this->getTypeName($param->type) : null,
                'default' => $param->default ? $this->getNodeCode($param->default) : null,
                'is_variadic' => $param->variadic,
                'is_reference' => $param->byRef,
            ];
        }
        
        return $parameters;
    }

    /**
     * Extract return type
     */
    protected function extractReturnType($node): ?string
    {
        if (isset($node->returnType)) {
            return $this->getTypeName($node->returnType);
        }
        
        return null;
    }

    /**
     * Get type name from type node
     */
    protected function getTypeName($type): string
    {
        if ($type instanceof Node\Name) {
            return $type->toString();
        }
        
        if ($type instanceof Node\Identifier) {
            return $type->toString();
        }
        
        if ($type instanceof Node\NullableType) {
            return '?' . $this->getTypeName($type->type);
        }
        
        if ($type instanceof Node\UnionType) {
            $types = array_map(fn($t) => $this->getTypeName($t), $type->types);
            return implode('|', $types);
        }
        
        return 'mixed';
    }

    /**
     * Extract implements interfaces
     */
    protected function extractImplements(Stmt\Class_ $class): array
    {
        if (empty($class->implements)) {
            return [];
        }
        
        return array_map(fn($i) => $i->toString(), $class->implements);
    }

    /**
     * Extract used traits
     */
    protected function extractTraits(Stmt\Class_ $class): array
    {
        $traits = [];
        
        foreach ($class->stmts as $stmt) {
            if ($stmt instanceof Stmt\TraitUse) {
                foreach ($stmt->traits as $trait) {
                    $traits[] = $trait->toString();
                }
            }
        }
        
        return $traits;
    }

    /**
     * Extract class properties
     */
    protected function extractProperties(Stmt\Class_ $class): array
    {
        $properties = [];
        
        foreach ($class->stmts as $stmt) {
            if ($stmt instanceof Stmt\Property) {
                $visibility = $stmt->isPublic() ? 'public' : ($stmt->isProtected() ? 'protected' : 'private');
                
                foreach ($stmt->props as $prop) {
                    $properties[] = [
                        'name' => $prop->name->toString(),
                        'visibility' => $visibility,
                        'type' => $stmt->type ? $this->getTypeName($stmt->type) : null,
                        'is_static' => $stmt->isStatic(),
                        'default' => $prop->default ? $this->getNodeCode($prop->default) : null,
                    ];
                }
            }
        }
        
        return $properties;
    }

    /**
     * Extract class constants
     */
    protected function extractConstants(Stmt\Class_ $class): array
    {
        $constants = [];
        
        foreach ($class->stmts as $stmt) {
            if ($stmt instanceof Stmt\ClassConst) {
                foreach ($stmt->consts as $const) {
                    $constants[] = [
                        'name' => $const->name->toString(),
                        'value' => $this->getNodeCode($const->value),
                    ];
                }
            }
        }
        
        return $constants;
    }

    /**
     * Extract use statements (imports)
     */
    protected function extractImports(array $ast): array
    {
        $imports = [];
        
        foreach ($ast as $node) {
            if ($node instanceof Stmt\Use_) {
                foreach ($node->uses as $use) {
                    $imports[] = $use->name->toString();
                }
            }
            
            if ($node instanceof Stmt\Namespace_) {
                foreach ($node->stmts as $stmt) {
                    if ($stmt instanceof Stmt\Use_) {
                        foreach ($stmt->uses as $use) {
                            $imports[] = $use->name->toString();
                        }
                    }
                }
            }
        }
        
        return array_unique($imports);
    }

    /**
     * Check if function/method has return statement
     */
    protected function hasReturn($node): bool
    {
        $hasReturn = false;
        
        $visitor = new class($hasReturn) extends \PhpParser\NodeVisitorAbstract {
            private $hasReturn;
            
            public function __construct(&$hasReturn) {
                $this->hasReturn = &$hasReturn;
            }
            
            public function enterNode(Node $node) {
                if ($node instanceof Node\Stmt\Return_) {
                    $this->hasReturn = true;
                }
            }
        };
        
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse([$node]);
        
        return $hasReturn;
    }

    /**
     * Extract exceptions that are thrown
     */
    protected function extractThrows($node): array
    {
        $throws = [];
        
        $visitor = new class($throws) extends \PhpParser\NodeVisitorAbstract {
            private $throws;
            
            public function __construct(&$throws) {
                $this->throws = &$throws;
            }
            
            public function enterNode(Node $node) {
                // Handle throw statements (both Throw_ for PHP 8+ and older expression throws)
                if ($node instanceof Node\Stmt\Expression && $node->expr instanceof Node\Expr\Throw_) {
                    if ($node->expr->expr instanceof Node\Expr\New_ && $node->expr->expr->class instanceof Node\Name) {
                        $this->throws[] = $node->expr->expr->class->toString();
                    }
                } elseif (method_exists($node, 'expr') && $node->expr instanceof Node\Expr\New_) {
                    // Fallback for older parser versions
                    if ($node->expr->class instanceof Node\Name) {
                        $this->throws[] = $node->expr->class->toString();
                    }
                }
            }
        };
        
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse([$node]);
        
        return array_unique($throws);
    }

    /**
     * Extract method calls
     */
    protected function extractMethodCalls($node): array
    {
        $calls = [];
        
        $visitor = new class($calls) extends \PhpParser\NodeVisitorAbstract {
            private $calls;
            
            public function __construct(&$calls) {
                $this->calls = &$calls;
            }
            
            public function enterNode(Node $node) {
                // $this->method()
                if ($node instanceof Node\Expr\MethodCall) {
                    if ($node->var instanceof Node\Expr\Variable && $node->var->name === 'this') {
                        if ($node->name instanceof Node\Identifier) {
                            $this->calls[] = $node->name->toString();
                        }
                    }
                }
                
                // Class::method()
                if ($node instanceof Node\Expr\StaticCall) {
                    if ($node->class instanceof Node\Name && $node->name instanceof Node\Identifier) {
                        $this->calls[] = $node->class->toString() . '::' . $node->name->toString();
                    }
                }
            }
        };
        
        $traverser = new NodeTraverser();
        $traverser->addVisitor($visitor);
        $traverser->traverse([$node]);
        
        return array_unique($calls);
    }

    /**
     * Get source code from a node
     */
    protected function getNodeCode($node): string
    {
        if (!$node) {
            return '';
        }
        
        $prettyPrinter = new \PhpParser\PrettyPrinter\Standard();
        return $prettyPrinter->prettyPrint([$node]);
    }
}
