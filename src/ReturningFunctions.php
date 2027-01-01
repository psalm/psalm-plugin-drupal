<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin;

use PhpParser\Node;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\Storage\FunctionLikeStorage;

/**
 * The functions and methods that return a value, also NULL, or that are generators. Psalm does not know it of the
 * *.api.php files, as it skips the bodies of files that it only scans for their declarations.
 */
final class ReturningFunctions
{
    /** @var array<string, array<int, true>> file => offsets of the functions */
    private array $files = [];

    public function __construct(private readonly Codebase $codebase) {}

    public function has(FunctionLikeStorage $function): bool
    {
        $location = $function->stmt_location;
        if ($location === null) {
            return true;
        }

        $this->files[$location->file_path] ??= $this->read($location->file_path);

        return isset($this->files[$location->file_path][$location->raw_file_start]);
    }

    /**
     * @return array<int, true>
     */
    private function read(string $path): array
    {
        $nodes = (new NodeFinder())->find(
            $this->codebase->getStatementsForFile($path),
            static fn(Node $node): bool => $node instanceof FunctionLike
                || $node instanceof Yield_
                || $node instanceof YieldFrom
                || ($node instanceof Return_ && $node->expr !== null),
        );
        $offsets = [];
        $functions = [];
        foreach ($nodes as $node) {
            $start = $node->getStartFilePos();
            // The nodes have the order of the text, so the last function around a node is the innermost one
            $functions = \array_filter($functions, static fn(int $end): bool => $end > $start);
            $innermost = \array_key_last($functions);
            if ($node instanceof FunctionLike) {
                $functions[$start] = $node->getEndFilePos();
            } elseif ($innermost !== null) {
                $offsets[$innermost] = true;
            }
        }

        return $offsets;
    }
}
