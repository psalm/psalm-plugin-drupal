<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\DrupalPlugin\Project;
use Psalm\Exception\CircularReferenceException;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeStatementAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeStatementAnalysisEvent;
use Psalm\Type\Atomic\TClassString;
use Psalm\Type\Atomic\TDependentGetClass;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Union;

/**
 * Forms and render arrays name methods that Drupal calls later: `'#submit' => ['::save']`, a method of the form, and
 * `'#process' => [[static::class, 'processFoo']]`. Psalm only sees an array of strings, so the method looks unused.
 * The same for `'service.id:method'` and `static::class . ':method'`, which Drupal's class resolver creates.
 */
final class CallbackReferences implements AfterExpressionAnalysisInterface, BeforeStatementAnalysisInterface
{
    /** A class of Drupal as a string */
    private const CLASS_NAME = '/^\\\\?(Drupal(?:\\\\\w+){2,})$/D';

    private static ?Project $project = null;

    /** @var array<string, array{string, string}> variable => the function that set it, the service it defines */
    private static array $definitions = [];

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[\Override]
    public static function beforeStatementAnalysis(BeforeStatementAnalysisEvent $event): ?bool
    {
        $statement = $event->getStmt();
        if ($statement instanceof Foreach_) {
            self::forget($statement->valueVar);
        }

        return null;
    }

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        if ($expr instanceof String_) {
            if (\preg_match(self::CLASS_NAME, $expr->value, $matches) === 1) {
                self::referenceClass($event, $matches[1]);

                return null;
            }

            if (\preg_match('/^([\w.\\\\-]+):(\w+)$/D', $expr->value, $matches) === 1) {
                $class = \preg_match(self::CLASS_NAME, $matches[1], $parts) === 1 ? $parts[1] : null;
                self::referenceDefinition($event, $matches[1], $matches[2], $class);

                return null;
            }

            $self = $event->getContext()->self;
            if ($self !== null && \preg_match('/^::\w+$/D', $expr->value) === 1) {
                self::referenceCallback($event, $self, \substr($expr->value, 2));
            }

            return null;
        }

        if ($expr instanceof Assign && $expr->var instanceof Variable && \is_string($expr->var->name)) {
            $id = self::getDefinitionId($event, $expr->expr);
            unset(self::$definitions[$expr->var->name]);
            if ($id !== null) {
                self::$definitions[$expr->var->name] = [self::getScope($event), $id];
            }

            return null;
        }

        // [$first, $second] = ...
        if ($expr instanceof Assign && ($expr->var instanceof Array_ || $expr->var instanceof List_)) {
            self::forget($expr->var);

            return null;
        }

        // $container->getDefinition('service.id')->addMethodCall('method')
        if ($expr instanceof MethodCall) {
            $method = self::getFirstArgument($expr, 'addmethodcall');
            $class = $method === null ? null : self::$project?->getServiceClass(self::getDefinitionId($event, $expr->var) ?? '');
            if ($class !== null && $method !== null && self::hasPublicMethod($event->getCodebase(), $class, $method)) {
                self::reference($event, $class, $method);
            }

            return null;
        }

        // static::class . ':method' or static::NAME . ':method'
        if ($expr instanceof Concat && $expr->right instanceof Scalar) {
            self::referenceConcatenation($event, $expr);

            return null;
        }

        if (!$expr instanceof Array_
            || \count($expr->items) !== 2
            || $expr->items[0]->key !== null
            || !$expr->items[1]->value instanceof String_
        ) {
            return null;
        }

        // PHP can only call `[$object, 'method']` with the keys 0 and 1. A constant can be 1.
        $key = $expr->items[1]->key;
        if (($key instanceof String_ || $key instanceof Int_) && (string) $key->value !== '1') {
            return null;
        }

        $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->items[0]->value);
        if ($type !== null) {
            // `[$object, 'method']`, on each class that the type of the object can be
            foreach (self::getClasses($type) as $class) {
                self::referenceCallback($event, \ltrim($class, '\\'), $expr->items[1]->value->value);
            }
        }

        return null;
    }

    /**
     * The classes that a type names, as an object or as the name of a class
     *
     * @param bool $objects whether an object names its class
     * @return \Generator<int, string, mixed, void>
     */
    private static function getClasses(Union $type, bool $objects = true): \Generator
    {
        foreach ($type->getAtomicTypes() as $atomic) {
            // get_class($this)
            if ($atomic instanceof TDependentGetClass) {
                yield from self::getClasses($atomic->as_type);

                continue;
            }

            $class = match (true) {
                $atomic instanceof TNamedObject && $objects, $atomic instanceof TLiteralClassString => $atomic->value,
                $atomic instanceof TClassString => $atomic->as_type?->value,
                // Another string is not surely the name of a class
                $atomic instanceof TLiteralString && \preg_match('/^\\\\?Drupal\\\\/', $atomic->value) === 1
                    => $atomic->value,
                default => null,
            };
            if ($class !== null) {
                yield $class;
            }
        }
    }

    private static function referenceConcatenation(AfterExpressionAnalysisEvent $event, Concat $expr): void
    {
        $types = $event->getStatementsSource()->getNodeTypeProvider();
        // Psalm does not keep the value of a long string in its type
        $suffixes = $expr->right instanceof String_
            ? [$expr->right]
            : $types->getType($expr->right)?->getLiteralStrings() ?? [];
        $methods = [];
        foreach ($suffixes as $suffix) {
            if (\preg_match('/^:(\w+)$/D', $suffix->value, $matches) === 1) {
                $methods[] = $matches[1];
            }
        }

        if ($methods === []) {
            return;
        }

        $type = $types->getType($expr->left);
        // An object in a concatenation is not the name of its class
        $classes = $type === null ? [] : [...self::getClasses($type, objects: false)];
        $constant = $classes === [] ? self::getConstant($event, $expr->left) : null;
        if ($constant !== null) {
            $classes = [...self::getClasses($constant, objects: false)];
        }

        foreach ($methods as $method) {
            foreach ($classes as $class) {
                // The container only knows an ID as it is, so a leading backslash names no service
                self::referenceDefinition($event, $class, $method, \ltrim($class, '\\'));
            }

            if ($classes === [] && $constant !== null) {
                self::referenceDefinition($event, $constant->getSingleStringLiteral()->value, $method, null);
            }
        }
    }

    /** The literal string that `static::NAME` is. Psalm does not tell it, as a subclass can have another one. */
    private static function getConstant(AfterExpressionAnalysisEvent $event, Expr $expr): ?Union
    {
        if (!$expr instanceof ClassConstFetch || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return null;
        }

        /** @var string|null $resolved */
        $resolved = $expr->class->getAttribute('resolvedName');
        $class = $expr->class->isSpecialClassName() ? $event->getContext()->self : $resolved;
        if ($class === null || $expr->class->toLowerString() === 'parent') {
            return null;
        }

        try {
            $type = $event->getCodebase()->classlikes
                ->getClassConstantType($class, $expr->name->name, \ReflectionProperty::IS_PRIVATE);
        } catch (CircularReferenceException) {
            return null;
        }

        return $type?->isSingleStringLiteral() === true ? $type : null;
    }

    /** The ID of the service whose definition an expression is. The methods of a definition return it. */
    private static function getDefinitionId(AfterExpressionAnalysisEvent $event, Expr $expr): ?string
    {
        if ($expr instanceof MethodCall) {
            return self::getFirstArgument($expr, 'getdefinition') ?? self::getDefinitionId($event, $expr->var);
        }

        [$scope, $id] = $expr instanceof Variable && \is_string($expr->name) ? self::$definitions[$expr->name] ?? null : null;

        return $scope === self::getScope($event) ? $id : null;
    }

    /** The method, the function or the file that the code is in */
    private static function getScope(AfterExpressionAnalysisEvent $event): string
    {
        $context = $event->getContext();

        return $context->calling_method_id ?? $context->calling_function_id ?? $event->getStatementsSource()->getFilePath();
    }

    /** What the variables of a loop or a list get is not known */
    private static function forget(Expr $target): void
    {
        foreach ((new NodeFinder())->findInstanceOf($target, Variable::class) as $variable) {
            if (\is_string($variable->name)) {
                unset(self::$definitions[$variable->name]);
            }
        }
    }

    /** The literal string that a call of this method gets first */
    private static function getFirstArgument(MethodCall $call, string $method): ?string
    {
        $is_call = $call->name instanceof Identifier && $call->name->toLowerString() === $method;
        $argument = $is_call && !$call->isFirstClassCallable() ? $call->getArgs()[0]->value ?? null : null;

        return $argument instanceof String_ ? $argument->value : null;
    }

    /**
     * `'name:method'`, as the class resolver reads it: a service wins over a class
     *
     * @param string|null $class the class that the name is, null if it is not surely one
     */
    private static function referenceDefinition(
        AfterExpressionAnalysisEvent $event,
        string $name,
        string $method,
        ?string $class,
    ): void {
        $service = self::$project?->getServiceClass($name);
        $target = $service ?? $class;
        // The resolver only calls a public method, so nothing is used without one
        if ($target === null || !self::hasPublicMethod($event->getCodebase(), $target, $method)) {
            return;
        }

        if ($service === null) {
            self::referenceClass($event, $target);
        } else {
            // The container creates the service. Its YAML file may not be read, such as one of core.
            self::reference($event, $target, '__construct');
        }

        self::referenceCallback($event, $target, $method);
    }

    /** Unlike Codebase::methodExists(), which also records a use of the class if the method is missing */
    private static function hasPublicMethod(Codebase $codebase, string $class, string $method): bool
    {
        $class = $codebase->classlikes->getUnAliasedName($class);

        return $codebase->classlike_storage_provider->has($class) && UsedByDrupal::isPublic(
            $codebase,
            $codebase->classlike_storage_provider->get($class),
            \strtolower($method),
        );
    }

    /**
     * The name of a class as a string, such as `$form_builder->getForm('Drupal\foo\Form\BarForm')`
     */
    private static function referenceClass(AfterExpressionAnalysisEvent $event, string $class): void
    {
        $codebase = $event->getCodebase();
        if (!$codebase->classOrInterfaceExists($class)) {
            return;
        }

        $location = new CodeLocation($event->getStatementsSource(), $event->getExpr());
        $codebase->addReferenceToClass(\strtolower($class), $location, $event->getContext());
        self::reference($event, $class, '__construct');
        self::reference($event, $class, 'create');
    }

    /** A method that Drupal calls with the arguments that it decides */
    private static function referenceCallback(
        AfterExpressionAnalysisEvent $event,
        string $class,
        string $method,
    ): void {
        self::reference($event, $class, $method);
        $file = $event->getStatementsSource()->getFilePath();
        $referencing = $event->getContext()->calling_method_id ?? $file;
        RequiredParameters::record($event->getCodebase(), $class, $method, $referencing, $file);
    }

    private static function reference(AfterExpressionAnalysisEvent $event, string $class, string $method): void
    {
        $codebase = $event->getCodebase();
        if (\preg_match('/^\w+$/D', $method) === 1 && $codebase->classOrInterfaceExists($class)) {
            $source = $event->getStatementsSource();
            $codebase->methodExists(
                $class . '::' . $method,
                $event->getContext()->calling_method_id,
                new CodeLocation($source, $event->getExpr()),
                $source,
                $source->getFilePath(),
            );
        }
    }
}
