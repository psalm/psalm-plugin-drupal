<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\DrupalPlugin\Config\ConfigSchema;
use Psalm\DrupalPlugin\Config\Element;
use Psalm\DrupalPlugin\Config\ValueType;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Type;
use Psalm\Type\Atomic\TArray;
use Psalm\Type\Atomic\TBool;
use Psalm\Type\Atomic\TFloat;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TInt;
use Psalm\Type\Atomic\TLiteralString;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Atomic\TString;
use Psalm\Type\Union;

/**
 * `\Drupal::config('system.site')` is an `ImmutableConfig<'system.site'>`, and what its get() returns has the type that
 * the schema of system.site gives the key.
 *
 * Like the docblocks of Drupal, a schema is a promise that PHP does not check, so the types count as docblock types.
 */
final class ConfigTypes implements MethodReturnTypeProviderInterface
{
    private const EDITABLE = 'Drupal\Core\Config\Config';
    private const IMMUTABLE = 'Drupal\Core\Config\ImmutableConfig';

    /** The methods that take the name of an object, and the classes that they document */
    private const OBJECTS = [
        'Drupal' => ['config' => [self::IMMUTABLE]],
        'Drupal\Core\Config\ConfigFactoryInterface' => ['get' => [self::IMMUTABLE], 'geteditable' => [self::EDITABLE]],
        'Drupal\Core\Config\ConfigFactory' => ['get' => [self::IMMUTABLE], 'geteditable' => [self::EDITABLE]],
        'Drupal\Core\Controller\ControllerBase' => ['config' => [self::EDITABLE]],
        'Drupal\Core\Form\FormBase' => ['config' => [self::IMMUTABLE]],
        'Drupal\Core\Form\ConfigFormBaseTrait' => ['config' => [self::EDITABLE, self::IMMUTABLE]],
    ];

    /**
     * Only a FullyValidatable schema promises a value, although nearly every key has one on a real site. So null is in
     * the type of the other keys and a check for null is fine, but Psalm does not ask for it. False makes it ask.
     */
    private const IGNORE_NULL = true;

    /** A sequence can contain itself */
    private const MAX_DEPTH = 5;

    private static ?ConfigSchema $schema = null;

    public static function configure(ConfigSchema $schema): void
    {
        self::$schema = $schema;
    }

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [...\array_keys(self::OBJECTS), self::EDITABLE, self::IMMUTABLE];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $argument = $event->getCallArgs()[0]->value ?? null;
        $literal = $argument === null
            ? null
            : self::getLiteral($event->getSource()->getNodeTypeProvider()->getType($argument));

        $class = $event->getFqClasslikeName();
        $method = $event->getMethodNameLowercase();
        if (isset(self::OBJECTS[$class])) {
            $objects = self::OBJECTS[$class][$method] ?? [];

            return $literal === null || $objects === [] ? null : self::getObjects($objects, $literal);
        }

        // A subclass is asked about as such, and its type parameters can be others
        if ($method !== 'get' || $event->getCalledFqClasslikeName() !== null) {
            return null;
        }

        $name = self::getLiteral($event->getTemplateTypeParameters()[0] ?? null);
        // get() takes '0' for an empty key
        $key = $argument === null || $literal === '0' ? '' : $literal;
        $element = $name === null || $key === null ? null : self::$schema?->find($name, $key);

        return $element instanceof Element ? self::getType($element)->setFromDocblock() : null;
    }

    /**
     * @param non-empty-list<string> $classes
     */
    private static function getObjects(array $classes, string $name): Union
    {
        $parameters = [new Union([TLiteralString::make($name)])];

        return new Union(\array_map(
            static fn(string $class): TGenericObject => new TGenericObject($class, $parameters, from_docblock: true),
            $classes,
        ));
    }

    private static function getLiteral(?Union $type): ?string
    {
        return $type !== null && $type->isSingleStringLiteral() ? $type->getSingleStringLiteral()->value : null;
    }

    private static function getType(Element $element, int $depth = 0): Union
    {
        $types = match ($element->type) {
            ValueType::String => [new TString()],
            ValueType::Integer => [new TInt()],
            ValueType::Float => [new TFloat()],
            ValueType::Boolean => [new TBool()],
            // Without the keys: a shape would say that the array is never empty, and that no key is missing
            ValueType::Mapping => [new TArray([Type::getArrayKey(), Type::getMixed()])],
            ValueType::Sequence => [new TArray([Type::getArrayKey(), self::getItemType($element, $depth)])],
        };
        if ($element->is_nullable) {
            $types[] = new TNull();
        }

        return new Union($types, ['ignore_nullable_issues' => self::IGNORE_NULL]);
    }

    private static function getItemType(Element $sequence, int $depth): Union
    {
        $item = $depth < self::MAX_DEPTH ? self::$schema?->getItem($sequence) : null;

        return $item instanceof Element ? self::getType($item, $depth + 1) : Type::getMixed();
    }
}
