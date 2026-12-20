<?php

declare(strict_types=1);

namespace Iconshed\Tests\Architecture;

use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Enforces the size limits in AGENTS.md for the files in one directory.
 *
 * Nesting counts control structures, not "match" or ternaries. A closure starts again at zero.
 *
 * @implements Rule<FileNode>
 */
final readonly class SizeLimitsRule implements Rule
{
    private const NESTING = [Stmt\If_::class, Stmt\For_::class, Stmt\Foreach_::class, Stmt\While_::class, Stmt\Do_::class, Stmt\Switch_::class, Stmt\TryCatch::class];

    private string $directory;

    // standards-exception(4 parameters): one per limit, set by name in phpstan.neon, S-109
    public function __construct(
        string $directory,
        private int $maxFileLines = 300,
        private int $maxBodyLines = 40,
        private int $maxParameters = 4,
        private int $maxNesting = 3,
    ) {
        $this->directory = $this->normalize((string) realpath($directory)).'/';
    }

    public function getNodeType(): string
    {
        return FileNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if (! str_starts_with($this->normalize($scope->getFile()), $this->directory)) {
            return [];
        }

        $errors = [];
        $lines = count((array) file($scope->getFile()));

        if ($lines > $this->maxFileLines) {
            $errors[] = $this->error("File has {$lines} lines, the limit is {$this->maxFileLines}.", 1, 'fileLines');
        }

        $errors = [...$errors, ...$this->checkNesting($node->getNodes())];

        foreach ((new NodeFinder)->findInstanceOf($node->getNodes(), FunctionLike::class) as $function) {
            $errors = [...$errors, ...$this->checkFunction($function)];
        }

        return $errors;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    private function checkFunction(FunctionLike $function): array
    {
        $errors = [];
        $body = $function->getStmts() ?? [];
        $parameters = count($function->getParams());

        if ($parameters > $this->maxParameters) {
            $errors[] = $this->error("Function has {$parameters} parameters, the limit is {$this->maxParameters}.", $function->getStartLine(), 'parameters');
        }

        if ($body === []) {
            return $errors;
        }

        $first = reset($body);
        $start = ($first->getComments()[0] ?? $first)->getStartLine();
        $lines = end($body)->getEndLine() - $start + 1;

        if ($lines > $this->maxBodyLines) {
            $errors[] = $this->error("Function body has {$lines} lines, the limit is {$this->maxBodyLines}.", $function->getStartLine(), 'bodyLines');
        }

        return [...$errors, ...$this->checkNesting($body)];
    }

    /**
     * @param  array<Node>  $nodes
     * @return list<IdentifierRuleError>
     */
    private function checkNesting(array $nodes): array
    {
        $depth = $this->maxNesting + 1;

        return array_map(fn (Node $node): IdentifierRuleError => $this->error(
            "Code is nested {$depth} levels deep, the limit is {$this->maxNesting}.",
            $node->getStartLine(),
            'nesting',
        ), $this->tooDeep($nodes, 0));
    }

    /**
     * The first node on each path that is nested too deep.
     *
     * @param  array<mixed>  $nodes
     * @return list<Node>
     */
    private function tooDeep(array $nodes, int $depth): array
    {
        $found = [];

        foreach ($nodes as $node) {
            if (is_array($node)) {
                $found = [...$found, ...$this->tooDeep($node, $depth)];
            }

            // A closure is checked as a function of its own.
            if (! $node instanceof Node || $node instanceof FunctionLike) {
                continue;
            }

            $nodeDepth = $depth + (in_array($node::class, self::NESTING, true) ? 1 : 0);

            $found = $nodeDepth > $this->maxNesting
                ? [...$found, $node]
                : [...$found, ...$this->tooDeep($this->children($node), $nodeDepth)];
        }

        return $found;
    }

    /**
     * @return array<mixed>
     */
    private function children(Node $node): array
    {
        return array_intersect_key(get_object_vars($node), array_flip($node->getSubNodeNames()));
    }

    private function error(string $message, int $line, string $limit): IdentifierRuleError
    {
        return RuleErrorBuilder::message($message)->line($line)->identifier("iconshed.{$limit}")->build();
    }

    private function normalize(string $path): string
    {
        return str_replace('\\', '/', $path);
    }
}
