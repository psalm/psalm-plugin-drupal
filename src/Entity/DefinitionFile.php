<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Entity;

use PhpParser\Error;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

use function array_pop;
use function file_get_contents;
use function ltrim;
use function preg_match;
use function preg_quote;
use function str_ends_with;
use function strrpos;
use function substr;

/**
 * A PHP file with a class that Drupal discovers by an attribute, or by the annotation that attributes replaced.
 * It is only parsed: loading the class would need Drupal's autoloader.
 */
final class DefinitionFile
{
    private function __construct(
        private readonly Class_ $class,
        public readonly string $name,
    ) {
    }

    public static function read(string $file): ?self
    {
        try {
            $statements = (new ParserFactory())->createForHostVersion()->parse((string) file_get_contents($file));
        } catch (Error) {
            return null;
        }

        $traverser = new NodeTraverser(new NameResolver());
        $class = (new NodeFinder())->findFirstInstanceOf($traverser->traverse($statements ?? []), Class_::class);

        return $class?->namespacedName === null ? null : new self($class, $class->namespacedName->toString());
    }

    public function getParent(): ?string
    {
        return $this->class->extends?->toString();
    }

    /**
     * @return list<string>
     */
    public function getInterfaces(): array
    {
        $interfaces = [];
        foreach ($this->class->implements as $interface) {
            $interfaces[] = $interface->toString();
        }

        return $interfaces;
    }

    /**
     * Whether the class has the attribute or the annotation, given by the short name
     */
    public function has(string $definition): bool
    {
        return $this->getArguments($definition) !== null || $this->getAnnotation($definition) !== null;
    }

    /**
     * A string or the name of a class in the definition. `$path` leads into nested arrays: `handlers`, `storage`.
     */
    public function get(string $definition, string ...$path): ?string
    {
        $value = $this->getArguments($definition);
        if ($value !== null) {
            foreach ($path as $key) {
                $value = $value instanceof Array_ ? self::getItem($value, $key) : null;
            }

            return self::getString($value);
        }

        $annotation = $this->getAnnotation($definition);
        $last = array_pop($path);
        foreach ($path as $key) {
            $annotation = self::match($key, '\{((?:[^{}]|\{[^{}]*\})*)\}', $annotation);
        }

        $value = $last === null ? null : self::match($last, '"([^"]*)"', $annotation);

        return $value === null ? null : ltrim($value, '\\');
    }

    /**
     * The definitions that a method builds under literal keys: `$fields['title'] = BaseFieldDefinition::create('string')`
     *
     * @param non-empty-string $class the short name of the class with create()
     * @return array<string, Definition>
     */
    public function getCreated(string $class): array
    {
        $created = [];
        foreach ((new NodeFinder())->find($this->class, static fn(Node $node): bool => $node instanceof Assign || $node instanceof ArrayItem) as $node) {
            [$key, $value] = match (true) {
                $node instanceof ArrayItem => [$node->key, $node->value],
                $node instanceof Assign && $node->var instanceof ArrayDimFetch => [$node->var->dim, $node->expr],
                default => [null, null],
            };

            $key = self::getString($key);
            $definition = $key === null || $value === null ? null : self::getDefinition($value, $class);
            if ($key !== null && $definition !== null) {
                $created[$key] = $definition;
            }
        }

        return $created;
    }

    /**
     * @param non-empty-string $class
     */
    private static function getDefinition(Expr $expr, string $class): ?Definition
    {
        $target = null;
        $has_class = false;
        while ($expr instanceof MethodCall) {
            $name = $expr->name instanceof Identifier ? $expr->name->name : '';
            $arguments = $expr->isFirstClassCallable() ? [] : $expr->getArgs();
            if ($name === 'setSetting' && self::getString($arguments[0]->value ?? null) === 'target_type') {
                $target ??= self::getString($arguments[1]->value ?? null);
            }

            $has_class = $has_class || $name === 'setClass';
            $expr = $expr->var;
        }

        if (!$expr instanceof StaticCall
            || !$expr->class instanceof Name
            || !str_ends_with('\\' . $expr->class->toString(), $class)
            || !$expr->name instanceof Identifier
            || $expr->name->name !== 'create'
            || $expr->isFirstClassCallable()
        ) {
            return null;
        }

        $type = self::getString($expr->getArgs()[0]->value ?? null);

        return $type === null ? null : new Definition($type, $target, $has_class);
    }

    private function getArguments(string $definition): ?Array_
    {
        foreach ($this->class->attrGroups as $group) {
            foreach ($group->attrs as $attribute) {
                $name = $attribute->name->toString();
                $separator = strrpos($name, '\\');
                if (($separator === false ? $name : substr($name, $separator + 1)) !== $definition) {
                    continue;
                }

                $items = [];
                foreach ($attribute->args as $position => $argument) {
                    // The first parameter of all these attributes is the id
                    $key = $argument->name->name ?? ($position === 0 ? 'id' : null);
                    if ($key !== null) {
                        $items[] = new ArrayItem($argument->value, new String_($key));
                    }
                }

                return new Array_($items);
            }
        }

        return null;
    }

    private function getAnnotation(string $definition): ?string
    {
        $comment = $this->class->getDocComment()?->getText() ?? '';

        return preg_match('/^\s*\*\s*@' . preg_quote($definition, '/') . '\((.*)\)/ms', $comment, $matches) === 1
            ? $matches[1]
            : null;
    }

    /**
     * The value of a key in the text of an annotation, in the form that the pattern describes
     */
    private static function match(string $key, string $value, ?string $annotation): ?string
    {
        $pattern = '/(?:^|[\s,{(*])"?' . preg_quote($key, '/') . '"?\s*=\s*' . $value . '/';

        return $annotation !== null && preg_match($pattern, $annotation, $matches) === 1 ? $matches[1] : null;
    }

    private static function getItem(Array_ $array, string $key): ?Expr
    {
        foreach ($array->items as $item) {
            if (self::getString($item->key) === $key) {
                return $item->value;
            }
        }

        return null;
    }

    private static function getString(?Expr $expr): ?string
    {
        return match (true) {
            $expr instanceof String_ => ltrim($expr->value, '\\'),
            $expr instanceof ClassConstFetch
                && $expr->class instanceof Name
                && $expr->name instanceof Identifier
                && $expr->name->name === 'class' => $expr->class->toString(),
            default => null,
        };
    }
}
