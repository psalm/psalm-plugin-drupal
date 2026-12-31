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

/**
 * A PHP file with a class that Drupal discovers by an attribute, or by the annotation that attributes replaced.
 * It is only parsed: loading the class would need Drupal's autoloader.
 */
final class DefinitionFile
{
    /** An array of an annotation with the arrays in it. A brace in a string does not count. */
    private const ARRAY = '(\{(?:"[^"]*"|[^{}"]++|(?5))*+\})';

    private function __construct(
        private readonly Class_ $class,
        public readonly string $name,
    ) {}

    public static function read(string $file): ?self
    {
        try {
            $statements = (new ParserFactory())->createForHostVersion()->parse((string) \file_get_contents($file));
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
        $key = \array_pop($path);

        return $key === null ? null : $this->getItems($definition, ...$path)[$key] ?? null;
    }

    /**
     * The items of an array in the definition, null for a value that is neither a string nor the name of a class
     *
     * @return array<string, string|null>
     */
    public function getItems(string $definition, string ...$path): array
    {
        $value = $this->getArguments($definition);
        if ($value !== null) {
            foreach ($path as $key) {
                $value = $value instanceof Array_ ? self::getItem($value, $key) : null;
            }

            $items = [];
            foreach ($value instanceof Array_ ? $value->items : [] as $item) {
                $key = self::getString($item->key);
                if ($key !== null) {
                    $items[$key] = self::getString($item->value);
                }
            }

            return $items;
        }

        $items = self::parse($this->getAnnotation($definition) ?? '');
        foreach ($path as $key) {
            $items = self::parse($items[$key][1] ?? '');
        }

        return \array_map(static fn(array $item): ?string => $item[0], $items);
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
            || !\str_ends_with('\\' . $expr->class->toString(), $class)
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
                $separator = \strrpos($name, '\\');
                if (($separator === false ? $name : \substr($name, $separator + 1)) !== $definition) {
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

        return \preg_match('/^\s*\*\s*@' . \preg_quote($definition, '/') . '\((.*)\)/ms', $comment, $matches) === 1
            ? $matches[1]
            : null;
    }

    /**
     * The items of an array in an annotation. A nested array is read as one value, so its keys stay in it.
     *
     * @return array<string, array{string|null, string}> key => the string, and the content of the nested array
     */
    private static function parse(string $array): array
    {
        // Every string is matched as a whole, so nothing in it is taken for a key
        \preg_match_all(
            '/(?:"([^"]*)"|([\w-]+))(\s*=\s*(?:"([^"]*)"|' . self::ARRAY . ')?)?|(?5)/',
            $array,
            $matches,
            \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL,
        );

        $items = [];
        foreach ($matches as $match) {
            $key = $match[1] ?? $match[2] ?? null;
            if ($key !== null && isset($match[3])) {
                $items[$key] = [
                    isset($match[4]) ? \ltrim($match[4], '\\') : null,
                    \substr($match[5] ?? '', 1, -1),
                ];
            }
        }

        return $items;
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
            $expr instanceof String_ => \ltrim($expr->value, '\\'),
            $expr instanceof ClassConstFetch
                && $expr->class instanceof Name
                && $expr->name instanceof Identifier
                && $expr->name->name === 'class' => $expr->class->toString(),
            default => null,
        };
    }
}
