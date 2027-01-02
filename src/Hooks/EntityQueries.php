<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Identifier;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Scalar;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\NodeTypeProvider;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TKeyedArray;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\MutableTypeVisitor;
use Psalm\Type\TypeNode;
use Psalm\Type\Union;

/**
 * An entity query returns ids until somebody calls count(). The stub follows the calls on one variable, which is right
 * as long as nothing else holds the object. Once a second variable, a property, an array, a closure or a called
 * function has it too, the result may also be an int.
 *
 * Nothing makes a counted query return ids again, so an int stays certain.
 */
final class EntityQueries implements
    AfterExpressionAnalysisInterface,
    BeforeExpressionAnalysisInterface,
    MethodReturnTypeProviderInterface
{
    private const AGGREGATE = 'Drupal\Core\Entity\Query\QueryAggregateInterface';
    private const QUERIES = ['Drupal\Core\Entity\Query\QueryInterface', self::AGGREGATE];

    /** Attribute of an expression whose value gets another holder */
    private const SHARED = 'drupal_shared';

    /** Attribute of a call that returns the query it is called on, if it returns a query */
    private const BUILDER = 'drupal_builder';

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [self::AGGREGATE];
    }

    /**
     * Core documents only rows for an aggregate query. The template of one that is not followed stands for its bound,
     * which has the int of count(), so the answer for it is the one of core. So is the answer for an interface below
     * it, whose templates may mean anything.
     */
    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        if ($event->getMethodNameLowercase() !== 'execute' || $event->getCalledFqClasslikeName() !== null) {
            return null;
        }

        $result = $event->getTemplateTypeParameters()[0] ?? null;

        return $result?->getId() === 'array<array-key, mixed>|int' ? null : $result;
    }

    /**
     * The body of a closure may run after a later count(), and so may the method of `$query->execute(...)`. `foreach`
     * over an array gives its queries to a variable.
     */
    #[\Override]
    public static function beforeExpressionAnalysis(BeforeExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        $variables = match (true) {
            $expr instanceof Expr\Closure => \array_column($expr->uses, 'var'),
            $expr instanceof Expr\ArrowFunction => (new NodeFinder())->findInstanceOf($expr->expr, Expr\Variable::class),
            default => [],
        };
        foreach ($variables as $variable) {
            self::share(self::getVariables($variable, $event->getContext()), $expr, $event->getContext());
        }

        foreach ($expr instanceof Expr\Array_ ? $expr->items : [] as $item) {
            $item->value->setAttribute(self::SHARED, true);
        }

        if ($expr instanceof Expr\MethodCall && $expr->isFirstClassCallable()) {
            $expr->var->setAttribute(self::SHARED, true);
        }

        return null;
    }

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        $context = $event->getContext();
        $types = $event->getStatementsSource()->getNodeTypeProvider();
        if ($expr instanceof Expr\CallLike) {
            self::call($expr, $types, $event->getCodebase(), $context);
        } elseif ($expr instanceof Expr\Array_) {
            // Not with the item: in `[$query, $query->execute()]`, nobody else has the query yet
            foreach ($expr->items as $item) {
                if (self::getQueries($types->getType($item->value)) !== []) {
                    self::share(self::getVariables($item->value, $context), $expr, $context);
                }
            }
        } elseif ($expr instanceof Expr\Assign || $expr instanceof Expr\AssignRef) {
            if (self::isCertain($types->getType($expr->expr))) {
                self::assign($expr, $context);
            }
        } elseif ($expr instanceof Expr\Yield_ && $expr->value !== null && self::isCertain($types->getType($expr->value))) {
            self::share(self::getVariables($expr->value, $context), $expr, $context);
        }

        if ($expr->hasAttribute(self::SHARED)) {
            $type = $types->getType($expr);
            if ($type !== null && self::isCertain($type)) {
                $types->setType($expr, self::toShared($type));
            }
        }

        return null;
    }

    private static function call(Expr\CallLike $call, NodeTypeProvider $types, Codebase $codebase, Context $context): void
    {
        $is_builder = false;
        $takes_query = false;
        if (($call instanceof Expr\MethodCall || $call instanceof Expr\NullsafeMethodCall)
            && self::getQueries($types->getType($call->var)) !== []
        ) {
            $method = $call->name instanceof Identifier && !$call->isFirstClassCallable() ? $call->name->toLowerString() : '';
            // The interface of aggregate queries has the methods of both. getMetaData() returns what a module stored.
            $is_builder = $method !== 'getmetadata'
                && $codebase->getDeclaringMethodId(self::AGGREGATE . '::' . $method) !== null;
            if ($is_builder) {
                $call->setAttribute(self::BUILDER, true);
                self::followCount($call, $types, $context);
            } elseif ($method !== 'getmetadata') {
                $takes_query = true;
                self::share(self::getVariables($call->var, $context), $call, $context);
            }
        }

        if ($call->isFirstClassCallable()) {
            return;
        }

        foreach ($call->getArgs() as $argument) {
            $takes_query = $takes_query || self::isCertain($types->getType($argument->value));
        }

        // The function may put the query into a variable that it gets by reference, as array_push() does
        foreach ($takes_query ? $call->getArgs() : [] as $argument) {
            if (self::isPlace($argument->value)
                || self::getQueries($types->getType($argument->value)) !== []
            ) {
                self::share(self::getVariables($argument->value, $context), $call, $context);
            }
        }

        // Psalm reads the type of the query before the arguments, which may count it or share it
        $is_shared = false;
        foreach ($is_builder ? self::getVariables($call, $context) : [] as $id) {
            $type = $context->vars_in_scope[$id] ?? null;
            $is_shared = $is_shared || self::getQueries($type) !== [] && !self::isCertain($type);
        }

        $result = $is_builder && !$is_shared ? null : $types->getType($call);
        // A function may keep the queries that it returns in an array, and it may return the one that it got
        if ($result !== null && ($is_shared || $takes_query || $result->hasArray())) {
            $shared = self::toShared($result);
            // getType() resolves the type variables of Psalm (`new Box($query)`), and setType() makes that final
            if ($shared !== $result) {
                $types->setType($call, $shared);
            }
        }
    }

    private static function assign(Expr\Assign|Expr\AssignRef $expr, Context $context): void
    {
        $holders = \array_values(\array_filter(
            self::getVariables($expr->expr, $context),
            static fn(string $id): bool => self::getQueries($context->vars_in_scope[$id] ?? null) !== [],
        ));
        if (!$expr->var instanceof Expr\Variable) {
            // Other code reaches properties and elements of arrays
            foreach ($context->vars_in_scope as $id => $type) {
                if ($type->hasArray() || \strpbrk($id, '>:[') !== false) {
                    $holders[] = $id;
                }
            }

            self::share($holders, $expr, $context);
            return;
        }

        $target = self::getVariables($expr->var, $context);
        if (\array_diff($holders, $target) !== []) {
            self::share([...$holders, ...$target], $expr, $context);
        }
    }

    // @todo-by https://github.com/vimeo/psalm/issues/19039 remove followCount() when Psalm does this itself
    /**
     * `$query->accessCheck()->count()` changes $query, but Psalm applies `@psalm-this-out` only to a variable that the
     * method is called on directly, and forgets the change if it happens in the condition of an `if` that leaves.
     */
    private static function followCount(
        Expr\MethodCall|Expr\NullsafeMethodCall $call,
        NodeTypeProvider $types,
        Context $context,
    ): void {
        if (!self::isCounted($types->getType($call)) || self::isCounted($types->getType($call->var))) {
            return;
        }

        $start = $call->var;
        while ($start instanceof Expr\MethodCall || $start instanceof Expr\NullsafeMethodCall) {
            $start = $start->var;
        }

        foreach (self::getVariables($call->var, $context) as $id) {
            $type = $context->vars_in_scope[$id] ?? null;
            $queries = self::getQueries($type);
            $assigned = $context->assigned_var_ids[$id] ?? 0;
            // An argument of the chain may assign another query to the variable
            $is_other = $assigned > $start->getStartFilePos() && $assigned < $call->getEndFilePos();
            if ($type === null || $queries === [] || $is_other) {
                continue;
            }

            $atomics = $type->getAtomicTypes();
            foreach ($queries as $key => $query) {
                $atomics[$key] = new TGenericObject($query->value, [Type::getInt()], extra_types: $query->extra_types);
            }

            $counted = $type->setTypes($atomics);
            // After `($a ?? $b)->count()`, only one of the two is counted
            self::write(
                $id,
                self::isPlace($start) ? $counted : Type::combineUnionTypes($type, $counted),
                $call,
                $context,
            );
        }
    }

    /**
     * @param list<string> $ids
     */
    private static function share(array $ids, Expr $expr, Context $context): void
    {
        foreach ($ids as $id) {
            $type = $context->vars_in_scope[$id] ?? null;
            $shared = $type === null ? null : self::toShared($type);
            if ($shared !== null && $shared !== $type) {
                self::write($id, $shared, $expr, $context);
            }
        }
    }

    /**
     * Psalm has to see an assignment here, or it forgets a change in the condition of an `if` that leaves. The variable
     * has the same object as before, so the conditions that Psalm knows here still hold. After a branch, Psalm drops
     * those on a variable whose type the branch changed.
     */
    private static function write(string $id, Union $type, Expr $expr, Context $context): void
    {
        $clauses = $context->clauses;
        $context->removeVarFromConflictingClauses($id);
        $context->clauses = $clauses;
        $context->vars_in_scope[$id] = $type;
        $context->assigned_var_ids[$id] = $expr->getStartFilePos();
    }

    private static function toShared(Union $type): Union
    {
        (new class (self::QUERIES) extends MutableTypeVisitor {
            /** @param list<string> $queries */
            public function __construct(private readonly array $queries) {}

            #[\Override]
            protected function enterNode(TypeNode &$type): ?int
            {
                if ($type instanceof Union || $type instanceof TArray || $type instanceof TKeyedArray) {
                    return null;
                }

                if ($type instanceof TGenericObject
                    && \in_array($type->value, $this->queries, true)
                    && !$type->type_params[0]->hasInt()
                ) {
                    $type = $type->setTypeParams([Type::combineUnionTypes($type->type_params[0], Type::getInt())]);
                }

                // Another type argument of a class with an invariant template is another type, and a closure only
                // says what it will return
                return self::DONT_TRAVERSE_CHILDREN;
            }
        })->traverse($type);

        return $type;
    }

    private static function isPlace(Expr $expr): bool
    {
        return $expr instanceof Expr\Variable || $expr instanceof Expr\PropertyFetch || $expr instanceof Expr\ArrayDimFetch;
    }

    /**
     * The variables, with their properties and elements, that may hold the object that the expression returns: the
     * builder methods return the query itself, `clone` makes another one. The array of an element is one of them, as
     * its type has the type of the element.
     *
     * @return list<string> as Psalm names them: `$query`, `$this->query`, `$queries['a']`, `$queries[0]`
     */
    private static function getVariables(Expr $expr, Context $context): array
    {
        if (($expr instanceof Expr\PropertyFetch || $expr instanceof Expr\ArrayDimFetch)
            && ($expr->var instanceof Expr\Variable || $expr->var instanceof Expr\PropertyFetch)
        ) {
            $holder = self::getVariables($expr->var, $context)[0] ?? '';
            if ($expr instanceof Expr\PropertyFetch) {
                return $holder !== '' && $expr->name instanceof Identifier ? [$holder . '->' . $expr->name->name] : [];
            }

            $key = match (true) {
                $expr->dim instanceof Scalar\Int_ => (string) $expr->dim->value,
                $expr->dim instanceof Scalar\String_ && !\is_numeric($expr->dim->value) => "'{$expr->dim->value}'",
                default => null,
            };

            // An object with ArrayAccess may return another query each time
            return $key !== null && ($context->vars_in_scope[$holder] ?? null)?->isArray() === true
                ? [$holder, "{$holder}[{$key}]"]
                : [];
        }

        $expressions = match (true) {
            $expr instanceof Expr\MethodCall, $expr instanceof Expr\NullsafeMethodCall => $expr->hasAttribute(self::BUILDER)
                ? [$expr->var]
                : [],
            $expr instanceof Expr\Assign => [$expr->var, $expr->expr],
            $expr instanceof Expr\Ternary => [$expr->if ?? $expr->cond, $expr->else],
            $expr instanceof Expr\BinaryOp\Coalesce => [$expr->left, $expr->right],
            $expr instanceof Expr\Match_ => \array_map(static fn(MatchArm $arm): Expr => $arm->body, \array_values($expr->arms)),
            default => [],
        };

        return $expr instanceof Expr\Variable && \is_string($expr->name)
            ? ['$' . $expr->name]
            : \array_merge(...\array_map(static fn(Expr $part): array => self::getVariables($part, $context), $expressions));
    }

    /**
     * Is it a query that nobody has counted, for sure?
     */
    private static function isCertain(?Union $type): bool
    {
        foreach (self::getQueries($type) as $query) {
            if ($query instanceof TGenericObject && !$query->type_params[0]->hasInt()) {
                return true;
            }
        }

        return false;
    }

    private static function isCounted(?Union $type): bool
    {
        $queries = self::getQueries($type);
        foreach ($queries as $query) {
            if (!$query instanceof TGenericObject || !$query->type_params[0]->isInt()) {
                return false;
            }
        }

        return $queries !== [];
    }

    /**
     * @return array<string, TNamedObject> by the key of the type in the union
     */
    private static function getQueries(?Union $type): array
    {
        $queries = [];
        foreach ($type?->getAtomicTypes() ?? [] as $key => $atomic) {
            if ($atomic instanceof TNamedObject && \in_array($atomic->value, self::QUERIES, true)) {
                $queries[$key] = $atomic;
            }
        }

        return $queries;
    }
}
