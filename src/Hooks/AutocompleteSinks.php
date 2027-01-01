<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Context;
use Psalm\DrupalPlugin\Project;
use Psalm\Internal\Analyzer\FunctionLikeAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterStatementAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterStatementAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\TaintKind;
use Psalm\Type\Union;

/**
 * The autocomplete of core prints the `label` of each match as HTML: core/misc/autocomplete.js. A JSON response is no
 * HTML elsewhere, so only the controller of a route that a form names is a sink.
 */
final class AutocompleteSinks implements AfterExpressionAnalysisInterface, AfterStatementAnalysisInterface
{
    private const KEY = '#autocomplete_route_name';
    private const RESPONSE = 'symfony\component\httpfoundation\jsonresponse';
    /**
     * The response object carries the HTML taint of its data as this one, so that serialize(), json_encode() etc. of the
     * object report nothing. It has to be an input taint, as Psalm adds none to a flow that has none left, and a taint
     * of the plugin's own cannot turn back into HTML. sleep() does not take the object.
     */
    private const CARRIER = TaintKind::INPUT_SLEEP;
    private const ESCAPING_METHODS = [
        'drupal\component\utility\html::escape',
        'drupal\component\utility\xss::filter',
        'drupal\component\utility\xss::filteradmin',
    ];

    /** @var array<array-key, string> route => its controller */
    private static array $controllers = [];

    /** @var array<string, true> the variables that a loop has escaped the labels of, by their method */
    private static array $escaped = [];

    public static function configure(Project $project): void
    {
        self::$controllers = $project->getRouteControllers();
    }

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if ($expr instanceof Array_) {
            foreach ($expr->items as $item) {
                if ($item->key instanceof String_ && $item->key->value === self::KEY) {
                    self::addSink($event, $item->value);
                }
            }
        } elseif ($expr instanceof Assign && self::isItem($expr->var, self::KEY)) {
            self::addSink($event, $expr->expr);
        } elseif ($expr instanceof Assign && $expr->var instanceof ArrayDimFetch) {
            self::forgetEscaped($event, $expr->var, $expr->expr);
        } elseif ($expr instanceof New_) {
            self::keepData($event, $expr, '__construct');
        } elseif ($expr instanceof MethodCall
            && $expr->name instanceof Identifier
            && $expr->name->toLowerString() === 'setdata'
        ) {
            self::keepData($event, $expr, 'setdata');
        }

        return null;
    }

    #[\Override]
    public static function afterStatementAnalysis(AfterStatementAnalysisEvent $event): ?bool
    {
        $loop = $event->getStmt();
        if (!$loop instanceof Foreach_ || !$loop->expr instanceof Variable || !\is_string($loop->expr->name)) {
            return null;
        }

        // Psalm does not know that such a loop replaces the label of every match: it keeps the taints of the old ones,
        // also through every later copy of the array. So the variable is what is escaped, not its nodes.
        // @todo-by https://github.com/vimeo/psalm/issues/10789 remove this method and $escaped once a Psalm release has a fix and composer.json requires it
        foreach ($loop->stmts as $statement) {
            if ($statement instanceof Expression && self::escapesLabel($loop, $statement->expr)) {
                self::$escaped[self::getVariableKey($event->getContext(), $loop->expr->name)] = true;
            }
        }

        return null;
    }

    /** Whether it is `$match['label'] = escape(…)` by reference, or `$matches[$key]['label'] = escape(…)` */
    private static function escapesLabel(Foreach_ $loop, Expr $expr): bool
    {
        if (!$expr instanceof Assign || !$expr->var instanceof ArrayDimFetch || !self::isItem($expr->var, 'label')) {
            return false;
        }

        $match = $expr->var->var;
        $replaces = $match instanceof ArrayDimFetch
            ? self::isSameVariable($match->var, $loop->expr) && self::isSameVariable($match->dim, $loop->keyVar)
            : $loop->byRef && self::isSameVariable($match, $loop->valueVar);

        return $replaces && self::isEscape($expr->expr);
    }

    private static function getVariableKey(Context $context, string $name): string
    {
        return ($context->calling_method_id ?? $context->calling_function_id ?? '') . '$' . $name;
    }

    /** An item with input that is added to the array later is not escaped by the loop */
    private static function forgetEscaped(AfterExpressionAnalysisEvent $event, ArrayDimFetch $item, Expr $assigned): void
    {
        // The first variable in `$matches[$key]['label']` is the array
        $array = (new NodeFinder())->findFirstInstanceOf($item, Variable::class);
        $value = $event->getStatementsSource()->getNodeTypeProvider()->getType($assigned);
        $escape = static fn(Node $node): bool => $node instanceof Expr && self::isEscape($node);
        if (\is_string($array?->name) && ($value->parent_nodes ?? []) !== []
            && (new NodeFinder())->findFirst($assigned, $escape) === null
        ) {
            unset(self::$escaped[self::getVariableKey($event->getContext(), $array->name)]);
        }
    }

    private static function usesEscaped(Expr $expr, Context $context): bool
    {
        return (new NodeFinder())->findFirst($expr, static fn(Node $node): bool => $node instanceof Variable
            && \is_string($node->name) && isset(self::$escaped[self::getVariableKey($context, $node->name)])) !== null;
    }

    private static function isItem(Expr $expr, string $key): bool
    {
        return $expr instanceof ArrayDimFetch && $expr->dim instanceof String_ && $expr->dim->value === $key;
    }

    private static function isSameVariable(?Expr $first, ?Expr $second): bool
    {
        return $first instanceof Variable && $second instanceof Variable && $first->name === $second->name;
    }

    private static function isEscape(Expr $expr): bool
    {
        if ($expr instanceof FuncCall) {
            return $expr->name instanceof Name
                && \in_array($expr->name->toLowerString(), ['htmlspecialchars', 'htmlentities'], true);
        }

        if (!$expr instanceof StaticCall || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return false;
        }

        /** @var string $class */
        $class = $expr->class->getAttribute('resolvedName');

        return \in_array(\strtolower($class . '::' . $expr->name->name), self::ESCAPING_METHODS, true);
    }

    /** What a JSON response is made of stays known to the object, so that it reaches what the controller returns */
    private static function keepData(AfterExpressionAnalysisEvent $event, New_|MethodCall $call, string $method): void
    {
        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if ($call->isFirstClassCallable() || !$codebase->tracksTaintFlow($source)) {
            return;
        }

        $types = $source->getNodeTypeProvider();
        $argument = self::getDataArgument($call);
        $data = $argument === null ? null : $types->getType($argument);
        $parents = $argument !== null && $data !== null && self::canBeList($data) && !self::isSpecialized($source)
            && !self::usesEscaped($argument, $event->getContext()) ? $data->parent_nodes : [];
        $old = $call instanceof MethodCall ? $types->getType($call->var)->parent_nodes ?? [] : [];
        // Nothing to keep, and no earlier data for setData() to replace
        if ($parents === [] && $old === []) {
            return;
        }

        $type = $types->getType($call);
        $object = $call instanceof New_ ? $type : $types->getType($call->var);
        if ($type === null || $object === null || !self::isResponseMethod($codebase, $object, $method)) {
            return;
        }

        // The object as it was before setData(), which keeps every taint but the one of the data
        $nodes = $old === [] ? [] : self::addNode($codebase, $source, $call, 'JSON response', $old, self::CARRIER);

        if ($argument !== null && $parents !== []) {
            // Every other taint ends here, also the carrier that the data has from an int
            $not_html = TaintKind::ALL & ~TaintKind::INPUT_HTML;
            $html = self::addNode($codebase, $source, $argument, 'HTML of JSON data', $parents, $not_html);
            $nodes += self::addNode($codebase, $source, $argument, 'JSON data', $html, TaintKind::INPUT_HTML, self::CARRIER);
        }

        $types->setType($call, $type->addParentNodes($nodes));

        // setData() returns the object, but the variable that it is called on has its own type
        $name = $call instanceof MethodCall && $call->var instanceof Variable ? $call->var->name : null;
        $context = $event->getContext();
        if (\is_string($name) && isset($context->vars_in_scope['$' . $name])) {
            $context->vars_in_scope['$' . $name] = $context->vars_in_scope['$' . $name]->setParentNodes($nodes);
        }
    }

    /**
     * Psalm walks the body of a specialized function with all taints, so that the carrier comes back on a label that
     * the caller has escaped
     */
    private static function isSpecialized(StatementsSource $source): bool
    {
        $function = $source->getSource();

        return $function instanceof FunctionLikeAnalyzer
            && $function->getFunctionLikeStorage($source instanceof StatementsAnalyzer ? $source : null)->specialize_call;
    }

    /**
     * @param array<string, DataFlowNode> $parents
     * @return array<string, DataFlowNode> the new node, which the parents flow into
     */
    private static function addNode(
        Codebase $codebase,
        StatementsSource $source,
        Expr $expr,
        string $label,
        array $parents,
        int $removed,
        int $added = 0,
    ): array {
        $node = $codebase->getTaintNode($source, $label, new CodeLocation($source, $expr));
        foreach ($parents as $parent) {
            $codebase->addTaintPath($source, $parent, $node, '=', $added, $removed);
        }

        return [$node->id => $node];
    }

    /** A list of matches is an array, of which nothing says that it is no list */
    private static function canBeList(Union $data): bool
    {
        $has_array = false;
        foreach ($data->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TKeyedArray ? !$atomic->is_list : $atomic instanceof TArray && $atomic->type_params[0]->isString()) {
                return false;
            }

            $has_array = $has_array || $atomic instanceof TKeyedArray || $atomic instanceof TArray;
        }

        return $has_array;
    }

    /** The constructor and setData() have `$data` first */
    private static function getDataArgument(New_|MethodCall $call): ?Expr
    {
        foreach ($call->getArgs() as $position => $argument) {
            if (!$argument->unpack && ($argument->name->name ?? ($position === 0 ? 'data' : null)) === 'data') {
                return $argument->value;
            }
        }

        return null;
    }

    /** Whether the object runs the method of JsonResponse, not one of another class or an own one */
    private static function isResponseMethod(Codebase $codebase, Union $object, string $method): bool
    {
        foreach ($object->getAtomicTypes() as $atomic) {
            // getDeclaringMethodId() throws for a class that Psalm does not know
            if (!$atomic instanceof TNamedObject
                || !$codebase->classExists($atomic->value)
                || \strtolower((string) $codebase->getDeclaringMethodId($atomic->value . '::' . $method)) !== self::RESPONSE . '::' . $method
            ) {
                return false;
            }
        }

        return true;
    }

    private static function addSink(AfterExpressionAnalysisEvent $event, Expr $route): void
    {
        $controller = $route instanceof String_ ? self::$controllers[$route->value] ?? null : null;
        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if ($controller === null || !$codebase->tracksTaintFlow($source)) {
            return;
        }

        $response = $codebase->getTaintReturnNode($source, $controller);
        $location = $response?->code_location;
        if ($response === null || $location === null) {
            return;
        }

        // In the controller, as the label is to be escaped there, and as several forms can name the route
        $sink = $codebase->addTaintSink('drupal:autocomplete label', $location, TaintKind::INPUT_HTML);
        if ($sink === null) {
            return;
        }

        $carried = $codebase->getTaintNode($source, 'data of the response', $location);
        $form = $codebase->getTaintNode($source, self::KEY, new CodeLocation($source, $route));
        $label = $codebase->getTaintNode($source, 'label of a match', $location);
        // Only the carrier turns back into HTML
        $codebase->addTaintPath($source, $response, $carried, '=', 0, TaintKind::ALL & ~self::CARRIER);
        $codebase->addTaintPath($source, $carried, $form, '=', TaintKind::INPUT_HTML, self::CARRIER);
        // `#` is any integer: the matches are a list
        $codebase->addTaintPath($source, $form, $label, 'arrayvalue-fetch-#');
        $codebase->addTaintPath($source, $label, $sink, "arrayvalue-fetch-'label'");
    }
}
