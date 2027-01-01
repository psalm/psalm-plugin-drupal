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
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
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
    /** A part of an annotation in braces or parentheses, with the parts in it. Those in a string do not count. */
    private const BLOCK = '([{(](?:"[^"]*"|[^{}()"]++|(?-1))*+[})])';

    /** The constraints that allow no free text */
    private const RESTRICTIONS = ['AllowedValues', 'UserName'];

    /** Constraints that allow any text, unless an option says more. Another one can be a list of values, such as `Choice`. */
    private const NO_RESTRICTIONS = ['Length', 'NotBlank', 'NotNull'];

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

        return $key === null ? null : $this->readArray($definition, $path)[0][$key] ?? null;
    }

    /**
     * The items of an array in the definition, null for a value that is neither a string nor the name of a class
     *
     * @return array<string, string|null>|null null if the array is written but cannot be read in full
     */
    public function getItems(string $definition, string ...$path): ?array
    {
        [$items, $is_complete] = $this->readArray($definition, $path);

        return $is_complete ? $items : null;
    }

    /**
     * @param array<string> $path
     * @return array{array<string, string|null>, bool} the items with a readable key, and whether these are all
     */
    private function readArray(string $definition, array $path): array
    {
        $value = $this->getArguments($definition);
        if ($value !== null) {
            foreach ($path as $key) {
                $value = $value instanceof Array_ ? self::getItem($value, $key) : null;
            }

            if (!$value instanceof Array_) {
                return [[], $value === null];
            }

            $items = [];
            $is_complete = true;
            foreach ($value->items as $item) {
                $key = self::getString($item->key);
                if ($key !== null) {
                    $items[$key] = self::getString($item->value);
                } elseif (($item->key !== null && !$item->key instanceof Int_) || $item->unpack) {
                    $is_complete = false;
                }
            }

            return [$items, $is_complete];
        }

        $value = $this->getAnnotation($definition);
        foreach ($path as $key) {
            $value = self::parse($value)[0][$key] ?? null;
        }

        [$items, $is_complete] = self::parse($value);
        $strings = \array_map(
            static fn(string $item): ?string => \str_starts_with($item, '"') ? \ltrim(\substr($item, 1, -1), '\\') : null,
            $items,
        );

        return [$strings, $is_complete];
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
        $calls = [];
        while ($expr instanceof MethodCall) {
            $name = $expr->name instanceof Identifier ? $expr->name->name : '';
            $arguments = $expr->isFirstClassCallable() ? [] : $expr->getArgs();
            if ($name === 'setSetting' && self::getString($arguments[0]->value ?? null) === 'target_type') {
                $target ??= self::getString($arguments[1]->value ?? null);
            }

            $has_class = $has_class || $name === 'setClass';
            $calls[] = $expr;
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

        if ($type === null) {
            return null;
        }

        // A subclass can have a setter that does not replace
        $is_known = $expr->class->toString() === 'Drupal\Core\Field\BaseFieldDefinition' && self::keepsItem($calls);

        return new Definition($type, $target, $has_class, self::getRestricted($calls, $is_known));
    }

    /**
     * Whether the calls leave alone the definition of the items, which has the constraints of the properties
     *
     * @param list<MethodCall> $calls
     */
    private static function keepsItem(array $calls): bool
    {
        foreach ($calls as $call) {
            $method = $call->name instanceof Identifier ? $call->name->name : '';
            if (\preg_match('/^(?:set|add)(?:PropertyConstraints$|(?!(?i)PropertyConstraints|ItemDefinition))/', $method) !== 1) {
                return false;
            }
        }

        return true;
    }

    /**
     * The properties that hold no free text
     *
     * @param list<MethodCall> $calls that change a definition, the last one first
     * @param bool $is_known whether nothing else can change the constraints of a property
     * @return list<string>
     */
    private static function getRestricted(array $calls, bool $is_known): array
    {
        $restricted = [];
        $replaced = [];
        foreach ($calls as $call) {
            $method = $call->name instanceof Identifier ? $call->name->name : '';
            $arguments = $call->isFirstClassCallable() ? [] : $call->getArgs();
            $is_property = $method === 'addPropertyConstraints' || $method === 'setPropertyConstraints';
            $property = $is_property ? self::getString($arguments[0]->value ?? null) : null;
            if ($property === null || !($replaced[$property] ?? false)) {
                $restricted = [...$restricted, ...self::getRestrictedBy($method, $arguments)];
            }

            // setPropertyConstraints() replaces what earlier calls said of the property. But if this or a later call may
            // restrict the text in another way, the earlier calls still count.
            $is_free = !($arguments[1]->unpack ?? true) && self::allowsAnyText($arguments[1]->value);
            if ($property !== null && ($method === 'setPropertyConstraints' || !$is_free)) {
                $replaced[$property] ??= $is_free && $is_known;
            }

            // Without its name, it can be any property
            $is_known = $is_known && (!$is_property || $property !== null);
        }

        return $restricted;
    }

    /**
     * The properties of which a method that changes a definition says that they hold no free text
     *
     * @param array<Node\Arg> $arguments
     * @return list<string>
     */
    private static function getRestrictedBy(string $method, array $arguments): array
    {
        $first = $arguments[0]->value ?? null;
        $second = $arguments[1]->value ?? null;
        $name = self::getString($first);
        $is_property = $method === 'addPropertyConstraints' || $method === 'setPropertyConstraints';
        $constraints = match (true) {
            $is_property => self::getKeys($second),
            $method === 'addConstraint' => [$name],
            $method === 'setConstraints' => self::getKeys($first),
            default => [],
        };

        // Core sets `is_ascii` for machine names and MIME types
        $is_ascii = $method === 'setSetting'
            && $name === 'is_ascii'
            && $second instanceof ConstFetch
            && $second->name->toLowerString() === 'true';
        if (!$is_ascii && \array_intersect($constraints, self::RESTRICTIONS) === []) {
            return [];
        }

        return $is_property ? [$name ?? ''] : Definition::MAIN_PROPERTIES;
    }

    private static function allowsAnyText(Expr $constraints): bool
    {
        if (!$constraints instanceof Array_) {
            return false;
        }

        foreach ($constraints->items as $item) {
            if (!\in_array(self::getString($item->key), self::NO_RESTRICTIONS, true) || !$item->value instanceof Array_) {
                return false;
            }

            foreach ($item->value->items as $option) {
                if (self::getString($option->key) !== 'max' || !$option->value instanceof Int_ || $option->value->value < 1) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * @return list<string|null>
     */
    private static function getKeys(?Expr $array): array
    {
        return $array instanceof Array_
            ? \array_map(static fn(ArrayItem $item): ?string => self::getString($item->key), \array_values($array->items))
            : [];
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
        // Without the stars of the lines, which may stand between any two tokens
        $comment = \preg_replace('/^\s*\*/m', '', $this->class->getDocComment()?->getText() ?? '') ?? '';

        $pattern = '/^\s*@' . \preg_quote($definition, '/') . '(?=\()' . self::BLOCK . '/m';

        return \preg_match($pattern, $comment, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * The items of an annotation or of an array in it, as they are written. A nested array or annotation is read as
     * a whole, so its keys stay in it.
     *
     * @param string|null $value the value as written, with its braces or parentheses, or null if it is absent
     * @return array{array<string, string>, bool} key => a string or a block, or '' for any other value, and whether
     *                                            these are all items
     */
    private static function parse(?string $value): array
    {
        if ($value === null || $value === '' || $value[0] === '"') {
            return [[], $value === null];
        }

        // Every string is matched as a whole, so nothing in it is taken for a key
        \preg_match_all(
            '/(?:"([^"]*)"|((?:[\w\\\\-]|::)++))(\s*(?:=|:(?!:))\s*("[^"]*"|' . self::BLOCK . ')?)?|(?5)/',
            \substr($value, 1, -1),
            $matches,
            \PREG_SET_ORDER | \PREG_UNMATCHED_AS_NULL,
        );

        $items = [];
        $is_complete = true;
        foreach ($matches as $match) {
            $key = $match[1] ?? $match[2] ?? null;
            if ($key === null || !isset($match[3])) {
                continue;
            }

            // An unquoted key of an array is a constant, unless it is a number
            if (isset($match[2]) && $value[0] === '{' && !\is_numeric($match[2])) {
                $is_complete = false;
            } else {
                $items[$key] = $match[4] ?? '';
            }
        }

        return [$items, $is_complete];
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
