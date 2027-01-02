<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Psalm\Codebase;
use Psalm\Context;
use Psalm\Internal\Analyzer\ClassLikeAnalyzer;
use Psalm\Internal\Analyzer\MethodAnalyzer;
use Psalm\Internal\Analyzer\StatementsAnalyzer;
use Psalm\Internal\Codebase\InternalCallMapHandler;
use Psalm\Internal\MethodIdentifier;
use Psalm\Issue\ImplicitToStringCast;
use Psalm\Node\VirtualNode;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\BeforeExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Type\Atomic\Scalar;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TTemplateParam;
use Psalm\Type\Union;

/**
 * Lets PHP convert markup to a string: in a concatenation, and in an argument for the native type string.
 */
final class MarkupConversions implements
    AfterFileAnalysisInterface,
    BeforeAddIssueInterface,
    BeforeExpressionAnalysisInterface
{
    /**
     * What an argument has besides: the call, its position or name, and the class of the code
     *
     * @var array<string, array{Expr, StatementsSource, array{CallLike, int|string, ?string}|null}>
     */
    private static array $operands = [];

    private static ?Union $markup = null;

    #[\Override]
    public static function beforeExpressionAnalysis(BeforeExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        $source = $event->getStatementsSource();
        $context = $event->getContext();
        // Psalm reports this issue in other places too, and analyzes `.=` as a Concat.
        if ($expr instanceof Concat) {
            self::remember($source, $expr->left);
            self::remember($source, $expr->right);
        } elseif ($expr instanceof CallLike && !$expr instanceof VirtualNode && !$context->strict_types) {
            // For `$function()`, Psalm also analyzes a node of its own for each function that it can call. For a `?->`
            // with more calls after it, it analyzes only such a node, so this also remembers the calls before this one.
            do {
                foreach ($expr->getRawArgs() as $position => $argument) {
                    if ($argument instanceof Arg && !$argument->unpack) {
                        self::remember($source, $argument->value, [$expr, $argument->name->name ?? $position, $context->self]);
                    }
                }

                $expr = $expr instanceof MethodCall || $expr instanceof NullsafeMethodCall ? $expr->var : null;
            } while ($expr instanceof CallLike);
        }

        return null;
    }

    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        if (!$issue instanceof ImplicitToStringCast) {
            return null;
        }

        $location = $issue->code_location;
        $key = self::key($location->file_path, $location->raw_file_start, $location->raw_file_end);
        if (!isset(self::$operands[$key])) {
            return null;
        }

        [$operand, $source, $argument] = self::$operands[$key];
        $type = $source->getNodeTypeProvider()->getType($operand);

        return $type !== null && self::isMarkup($event->getCodebase(), $type)
            && ($argument === null || ($source instanceof StatementsAnalyzer && self::takesString($source, ...$argument)))
                ? false
                : null;
    }

    #[\Override]
    public static function afterAnalyzeFile(AfterFileAnalysisEvent $event): void
    {
        $source = $event->getStatementsSource();
        // A nested include can finish before the code that uses it.
        if ($source->getFilePath() === $source->getRootFilePath()) {
            self::$operands = [];
        }
    }

    /** @param array{CallLike, int|string, ?string}|null $argument */
    private static function remember(StatementsSource $source, Expr $operand, ?array $argument = null): void
    {
        $key = self::key($source->getFilePath(), $operand->getStartFilePos(), $operand->getEndFilePos());
        self::$operands[$key] = [$operand, $source, $argument];
    }

    /**
     * Whether the parameter has the native type string in all that the call can run: a docblock type converts nothing
     */
    private static function takesString(StatementsAnalyzer $source, CallLike $call, int|string $argument, ?string $self): bool
    {
        if ($call instanceof FuncCall) {
            return $call->name instanceof Name && self::isString(self::getFunctionParameters($source, $call->name), $argument);
        }

        [$receiver, $method] = match (true) {
            $call instanceof MethodCall,
            $call instanceof NullsafeMethodCall => [$source->getNodeTypeProvider()->getType($call->var), $call->name],
            $call instanceof StaticCall => [self::getNamedClass($source, $call->class, $self), $call->name],
            $call instanceof New_ => [self::getNamedClass($source, $call->class, $self), new Identifier('__construct')],
            default => [null, null],
        };
        if ($receiver === null || !$method instanceof Identifier) {
            return false;
        }

        $codebase = $source->getCodebase();
        $is_static = $call instanceof StaticCall || $call instanceof New_;
        foreach ($receiver->getAtomicTypes() as $atomic) {
            if ($atomic instanceof TNull) {
                continue;
            }

            // An object of an intersection has the widest parameter of its types
            if (!$atomic instanceof TNamedObject || $atomic->extra_types !== []) {
                return false;
            }

            $class = $codebase->classlikes->getUnAliasedName($atomic->value);
            $id = $codebase->methods->getCalledMethodId($class, $method->toLowerString(), $self, $is_static);
            if (!self::isString(self::getMethodParameters($source, $id, $self), $argument)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, FunctionLikeParameter|\ReflectionParameter> $parameters
     */
    private static function isString(array $parameters, int|string $argument): bool
    {
        foreach ($parameters as $position => $parameter) {
            [$type, $is_variadic] = $parameter instanceof \ReflectionParameter
                ? [(string) $parameter->getType(), $parameter->isVariadic()]
                : [$parameter->signature_type?->getId(), $parameter->is_variadic];
            if ($position === $argument || $parameter->name === $argument || $is_variadic) {
                return \in_array($type, ['string', '?string', 'null|string'], true);
            }
        }

        return false;
    }

    /**
     * @return array<int, FunctionLikeParameter|\ReflectionParameter> none if the native types are not known
     */
    private static function getFunctionParameters(StatementsAnalyzer $source, Name $name): array
    {
        $functions = $source->getCodebase()->functions;
        $function = $functions->getCalledFunctionId($name, $source);
        // Psalm has its own types: string for ctype_digit(), which returns false for an object and does not convert it
        if (\function_exists($function) && ($reflection = new \ReflectionFunction($function))->isInternal()) {
            return $reflection->getParameters();
        }

        return InternalCallMapHandler::inCallMap($function) ? [] : $functions->findStorage($source, $function)->params ?? [];
    }

    /**
     * @return array<int, FunctionLikeParameter> none if the native types are not known
     */
    private static function getMethodParameters(StatementsAnalyzer $source, MethodIdentifier $id, ?string $self): array
    {
        $codebase = $source->getCodebase();
        $class = $codebase->classlikes->getStorageFor($id->fq_class_name);
        $declaring_id = $class === null ? null : $codebase->methods->getDeclaringMethodId($id);

        // `__call()` gets the object as it is: a tag `@method` can describe it, and a hidden method does not run
        return $declaring_id === null
            || isset($class->pseudo_methods[$id->method_name])
            || isset($class->pseudo_static_methods[$id->method_name])
            || !MethodAnalyzer::isMethodVisible($id, new Context($self), $source)
                ? []
                : $codebase->methods->getStorage($declaring_id)->params;
    }

    private static function getNamedClass(StatementsAnalyzer $source, Node $name, ?string $self): ?Union
    {
        // `$this` can be of a subclass, whose method has other types
        if (!$name instanceof Name || $name->toLowerString() === 'static') {
            return null;
        }

        $class = match ($name->toLowerString()) {
            'self' => $self,
            'parent' => $source->getCodebase()->classlikes->getStorageFor($self ?? '')?->parent_class,
            default => ClassLikeAnalyzer::getFQCLNFromNameObject($name, $source->getAliases()),
        };

        return $class === null ? null : new Union([new TNamedObject($class)]);
    }

    /** Whether every object in the type is markup: Psalm reports the whole union, not the class it converts. */
    private static function isMarkup(Codebase $codebase, Union $type): bool
    {
        $markup = self::$markup ??= new Union([new TNamedObject('Drupal\Component\Render\MarkupInterface')]);
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof Scalar || $atomic instanceof TNull) {
                continue;
            }

            // Psalm may call a template contained if only one type of its bound is, so each type is checked.
            if ($atomic instanceof TTemplateParam) {
                foreach ($atomic->extra_types as $extra_type) {
                    if (self::isMarkup($codebase, new Union([$extra_type]))) {
                        continue 2;
                    }
                }

                if (!self::isMarkup($codebase, $atomic->as)) {
                    return false;
                }
            } elseif (!$codebase->isTypeContainedByType(new Union([$atomic]), $markup)) {
                return false;
            }
        }

        return true;
    }

    private static function key(string $file, int $start, int $end): string
    {
        return $file . ':' . $start . '-' . $end;
    }
}
