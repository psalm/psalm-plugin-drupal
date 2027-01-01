<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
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
final class CallbackReferences implements AfterExpressionAnalysisInterface
{
    /** A class of Drupal as a string */
    private const CLASS_NAME = '/^\\\\?(Drupal(?:\\\\\w+){2,})$/D';

    private static ?Project $project = null;

    /** @var array<string, string> method and variable => ID of the service whose definition the variable holds */
    private static array $definitions = [];

    public static function configure(Project $project): void
    {
        self::$project = $project;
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
                self::referenceName($event, $matches[1], $matches[2]);

                return null;
            }

            $self = $event->getContext()->self;
            if ($self !== null && \preg_match('/^::\w+$/D', $expr->value) === 1) {
                self::referenceCallback($event, $self, \substr($expr->value, 2));
            }

            return null;
        }

        if ($expr instanceof Assign && $expr->var instanceof Variable) {
            $id = self::getDefinitionId($event, $expr->expr);
            unset(self::$definitions[self::getVariable($event, $expr->var)]);
            if ($id !== null) {
                self::$definitions[self::getVariable($event, $expr->var)] = $id;
            }

            return null;
        }

        if ($expr instanceof MethodCall) {
            self::referenceMethodCall($event, $expr);

            return null;
        }

        // static::NAME . ':method'
        $constant = $expr instanceof Concat && $expr->right instanceof Scalar
            ? self::getConstant($event, $expr->left)
            : null;
        if ($constant !== null && $expr instanceof Concat) {
            $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->right);
            foreach ($type?->getLiteralStrings() ?? [] as $string) {
                if (\preg_match('/^:(\w+)$/D', $string->value, $matches) === 1) {
                    self::referenceName($event, $constant, $matches[1]);
                }
            }

            return null;
        }

        // static::class . ':method'
        if ($expr instanceof Concat
            && $expr->right instanceof String_
            && \preg_match('/^:\w+$/D', $expr->right->value) === 1
        ) {
            $type = $event->getStatementsSource()->getNodeTypeProvider()->getType($expr->left);
            if ($type !== null) {
                $method = \substr($expr->right->value, 1);
                // An object in a concatenation is not the name of its class
                foreach (self::getClasses($type, objects: false) as $class) {
                    // The container only knows an ID as it is, so a leading backslash names no service
                    self::referenceDefinition($event, $class, $method, \ltrim($class, '\\'));
                }
            }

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

    /** The value of `static::NAME`. Psalm does not tell it, as a subclass can have another one. */
    private static function getConstant(AfterExpressionAnalysisEvent $event, Expr $expr): ?string
    {
        if (!$expr instanceof ClassConstFetch || !$expr->class instanceof Name || !$expr->name instanceof Identifier) {
            return null;
        }

        /** @var string|null $resolved */
        $resolved = $expr->class->getAttribute('resolvedName');
        $class = $expr->class->isSpecialClassName() ? $event->getContext()->self : $resolved;
        $type = $class === null || $expr->class->toLowerString() === 'parent'
            ? null
            : $event->getCodebase()->classlikes->getClassConstantType($class, $expr->name->name, \ReflectionProperty::IS_PRIVATE);

        return $type?->isSingleStringLiteral() === true ? $type->getSingleStringLiteral()->value : null;
    }

    /** `$container->getDefinition('service.id')->addMethodCall('method')`, also if a variable holds the definition */
    private static function referenceMethodCall(AfterExpressionAnalysisEvent $event, MethodCall $call): void
    {
        $method = self::getFirstArgument($call, 'addmethodcall');
        $id = $method === null ? null : self::getDefinitionId($event, $call->var);
        $class = $id === null ? null : self::$project?->getServiceClass($id);
        if ($class !== null && $method !== null && self::hasPublicMethod($event->getCodebase(), $class, $method)) {
            self::reference($event, $class, $method);
        }
    }

    /** The ID of the service whose definition an expression is, null if it is not surely one */
    private static function getDefinitionId(AfterExpressionAnalysisEvent $event, Expr $expr): ?string
    {
        // The methods of a definition return it
        while ($expr instanceof MethodCall && self::getFirstArgument($expr, 'getdefinition') === null) {
            $expr = $expr->var;
        }

        return match (true) {
            $expr instanceof MethodCall => self::getFirstArgument($expr, 'getdefinition'),
            $expr instanceof Variable => self::$definitions[self::getVariable($event, $expr)] ?? null,
            default => null,
        };
    }

    /** The literal string that a call of this method gets first */
    private static function getFirstArgument(MethodCall $call, string $method): ?string
    {
        $argument = $call->name instanceof Identifier && $call->name->toLowerString() === $method && !$call->isFirstClassCallable()
            ? $call->getArgs()[0]->value ?? null
            : null;

        return $argument instanceof String_ ? $argument->value : null;
    }

    private static function getVariable(AfterExpressionAnalysisEvent $event, Variable $variable): string
    {
        $method = $event->getContext()->calling_method_id ?? $event->getStatementsSource()->getFilePath();

        return $method . '$' . (\is_string($variable->name) ? $variable->name : '');
    }

    /** A name as it is in the code: the ID of a service, or a class if it has a namespace of Drupal */
    private static function referenceName(AfterExpressionAnalysisEvent $event, string $name, string $method): void
    {
        $class = \preg_match(self::CLASS_NAME, $name, $matches) === 1 ? $matches[1] : null;
        self::referenceDefinition($event, $name, $method, $class);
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
