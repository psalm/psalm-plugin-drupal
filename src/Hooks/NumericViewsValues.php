<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Internal\Analyzer\Statements\Expression\Fetch\VariableFetchAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type;
use Psalm\Type\TaintKind;

/**
 * Psalm keeps the taint of a property or array item that is_numeric() made numeric, when the code joins it into a
 * string. In the handlers of Views, such a number loses the SQL taint here.
 *
 * @todo-by https://github.com/vimeo/psalm/issues/19098 remove this class once a Psalm release has a fix and composer.json requires it
 */
final class NumericViewsValues implements AfterExpressionAnalysisInterface
{
    /** The base class whose property holds input, by the name of the property */
    private const BASES = [
        'value' => 'Drupal\views\Plugin\views\filter\FilterPluginBase',
        'argument' => 'Drupal\views\Plugin\views\argument\ArgumentPluginBase',
    ];
    // The two taints of `sql`: in quotes and outside of them
    private const SQL = TaintKind::INPUT_SQL | TaintKind::INPUT_SQL_UNQUOTED;

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if (!$expr instanceof PropertyFetch && !$expr instanceof ArrayDimFetch) {
            return null;
        }

        $bases = self::getBases($expr);
        if ($bases === []) {
            return null;
        }

        $self = $event->getContext()->self;
        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if ($self === null
            || !$source instanceof StatementsAnalyzer
            || !$codebase->tracksTaintFlow($source)
            || !self::isSubclass($codebase, $self, $bases)
        ) {
            return null;
        }

        $types = $source->getNodeTypeProvider();
        $type = $types->getType($expr);
        // int, float and numeric strings only, so not mixed, string, bool or null
        // @todo-by https://github.com/vimeo/psalm/issues/19099 remove this limitation: an item of a mixed value stays reported after is_numeric() alone, as Psalm does not narrow it without isset() or !empty() before
        if ($type === null || $type->parent_nodes === [] || !$codebase->isTypeContainedByType($type, Type::getNumeric())) {
            return null;
        }

        // Also the graph of the variable uses: without the path there, the variable that is read counts as unused
        $graph = $source->getDataFlowGraphWithSuppressed();
        if ($graph === null) {
            return null;
        }

        // The value goes on through a new node, which only the SQL taint does not pass
        $node = $codebase->getTaintNode($source, 'drupal:numeric', new CodeLocation($source, $expr));
        $graph->addNode($node);
        foreach ($type->parent_nodes as $parent) {
            $graph->addPath($parent, $node, '=', 0, self::SQL);
        }

        $types->setType($expr, $type->setParentNodes([$node->id => $node]));

        return null;
    }

    /**
     * The classes in whose subclasses the expression may hold the value or the argument of a handler: `$this->value`,
     * `$this->argument`, their items, and the items of a local variable, which may be a copy of them
     *
     * @return array<string, string>
     */
    private static function getBases(PropertyFetch|ArrayDimFetch $expr): array
    {
        $root = $expr;
        while ($root instanceof ArrayDimFetch) {
            $root = $root->var;
        }

        if ($root instanceof PropertyFetch) {
            $name = $root->var instanceof Variable && $root->var->name === 'this' && $root->name instanceof Identifier
                ? $root->name->name
                : '';

            return isset(self::BASES[$name]) ? [$name => self::BASES[$name]] : [];
        }

        return $root instanceof Variable
            && \is_string($root->name)
            && $root->name !== 'this'
            && !VariableFetchAnalyzer::isSuperGlobal('$' . $root->name)
                ? self::BASES
                : [];
    }

    /** @param array<string, string> $bases */
    private static function isSubclass(Codebase $codebase, string $class, array $bases): bool
    {
        if (!$codebase->classExists($class)) {
            return false;
        }

        foreach ($bases as $base) {
            if ($codebase->classExtends($class, $base)) {
                return true;
            }
        }

        return false;
    }
}
