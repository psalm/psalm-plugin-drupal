<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Identifier;
use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\TaintKind;

/**
 * The SQL that a handler of Views passes to `$this->query`, which core documents as QueryPluginBase. Only its subclass
 * Sql has the methods, so the sinks in stubs/Views.phpstub are not reached. A stub with another type would be wrong
 * for other backends, such as Search API, and would make a check for Sql redundant.
 */
final class ViewsQuerySinks implements AfterExpressionAnalysisInterface
{
    private const QUERY = 'Drupal\views\Plugin\views\query\QueryPluginBase';
    private const METHODS = ['addwhereexpression' => true, 'addhavingexpression' => true];
    // The two taints of `sql`, as the sinks of the stub: in quotes and outside of them
    private const SQL = TaintKind::INPUT_SQL | TaintKind::INPUT_SQL_UNQUOTED;

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $call = $event->getExpr();
        if (!$call instanceof MethodCall
            || !$call->name instanceof Identifier
            || !isset(self::METHODS[$call->name->toLowerString()])
            || $call->isFirstClassCallable()
        ) {
            return null;
        }

        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        $types = $source->getNodeTypeProvider();
        $snippet = $call->getArg('snippet', 1)?->value;
        $type = $snippet === null ? null : $types->getType($snippet);
        $query = $types->getType($call->var)?->getAtomicTypes()[self::QUERY] ?? null;
        // A subclass has the sinks of the stub, or takes no SQL
        if ($snippet === null || $type === null || !$query instanceof TNamedObject || !$codebase->tracksTaintFlow($source)) {
            return null;
        }

        $id = 'drupal:' . self::QUERY . '::' . $call->name->name;
        $sink = $codebase->addTaintSink($id, new CodeLocation($source, $snippet), self::SQL);
        if ($sink !== null) {
            foreach ($type->parent_nodes as $node) {
                $codebase->addTaintPath($source, $node, $sink, 'arg', 0, $type->getTaintsToRemove(self::SQL));
            }
        }

        return null;
    }
}
