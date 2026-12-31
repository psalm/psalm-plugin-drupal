<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Scalar\String_;
use Psalm\DrupalPlugin\Entity\EntityTypes;
use Psalm\Internal\Analyzer\SourceAnalyzer;
use Psalm\Internal\Analyzer\Statements\Expression\ExpressionIdentifier;
use Psalm\Internal\MethodIdentifier;
use Psalm\Plugin\EventHandler\Event\MethodCapabilitiesProviderEvent;
use Psalm\Plugin\EventHandler\Event\MethodReturnTypeProviderEvent;
use Psalm\Plugin\EventHandler\MethodCapabilitiesProviderInterface;
use Psalm\Plugin\EventHandler\MethodReturnTypeProviderInterface;
use Psalm\Storage\Capabilities;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * Applies the assertions of stubs/Entity.phpstub to `id()`, `getKey()` and `getLinkTemplate()`.
 *
 * Psalm itself applies them only to methods that it knows to be free of mutation. An annotation on the interface would
 * tell it so, but then it reports the classes of the project that do not have compatible capabilities.
 */
final class AssertedResults implements MethodReturnTypeProviderInterface, MethodCapabilitiesProviderInterface
{
    private const ENTITY_TYPE_CLASSES = [
        'Drupal\Core\Entity\EntityTypeInterface',
        'Drupal\Core\Entity\EntityType',
    ];

    /** The getters and checks of entities */
    private const OF_ENTITY = ['id', 'isnew'];

    /** Those of entity types */
    private const OF_ENTITY_TYPE = ['getkey', 'haskey', 'getlinktemplate', 'haslinktemplate'];

    /** @var list<string> */
    private static array $entity_classes = [];

    public static function configure(EntityTypes $entity_types): void
    {
        self::$entity_classes = \array_values(\array_map(static fn($type) => $type->class, $entity_types->types));
    }

    #[\Override]
    public static function getClassLikeNames(): array
    {
        return [
            'Drupal\Core\Entity\EntityInterface',
            'Drupal\Core\Entity\EntityBase',
            'Drupal\Core\Entity\ContentEntityBase',
            ...self::ENTITY_TYPE_CLASSES,
            // An entity class may declare `id()` itself, as NodeType does, and Psalm then asks for that class
            ...self::$entity_classes,
        ];
    }

    #[\Override]
    public static function getMethodReturnType(MethodReturnTypeProviderEvent $event): ?Union
    {
        $call = $event->getStmt();
        $method = $event->getMethodNameLowercase();
        if (!$call instanceof MethodCall || !self::isHandled($event->getFqClasslikeName(), $method)) {
            return null;
        }

        $source = $event->getSource();
        $argument = $event->getCallArgs()[0]->value ?? null;
        $receiver = ExpressionIdentifier::getExtendedVarId($call->var, $source->getFQCLN(), $source);
        // Psalm has no helper for this in all the releases that composer.json allows
        $id = match (true) {
            $argument === null => '',
            $argument instanceof String_ => "'" . $argument->value . "'",
            default => ExpressionIdentifier::getExtendedVarId($argument, $source->getFQCLN(), $source),
        };

        // Only an assertion, or a call that Psalm remembers anyway, leaves a type under this name
        $asserted = $receiver === null || $id === null
            ? null
            : $event->getContext()->vars_in_scope[$receiver . '->' . $method . '(' . $id . ')'] ?? null;
        if ($asserted === null) {
            return null;
        }

        // That type starts from the docblock of the interface, and the method of the receiver may return less
        $codebase = $source->getCodebase();
        $class = $event->getCalledFqClasslikeName() ?? $event->getFqClasslikeName();
        $self = $class;
        // Without the analyzer, Psalm gives the docblock of the interface also for `id(): int`
        $own = $codebase->methods->getMethodReturnType(
            $codebase,
            new MethodIdentifier($class, $method),
            $self,
            $source instanceof SourceAnalyzer ? $source : null,
        );

        // A class template is not bound here, and Psalm binds it when the hook gives no type
        return $own?->hasTemplate() ? null : Type::intersectUnionTypes($own, $asserted, $codebase);
    }

    /** These calls do not end what an assertion told */
    #[\Override]
    public static function getMethodCapabilities(MethodCapabilitiesProviderEvent $event): ?int
    {
        $method = $event->getMethodNameLowercase();
        $class = $event->getFqClasslikeName();
        if (!self::isHandled($class, $method)) {
            return null;
        }

        $storage = $event->getSource()->getCodebase()->methods->getStorage(new MethodIdentifier($class, $method));

        return $storage->has_mutations_annotation ? null : Capabilities::READ_PROPS;
    }

    private static function isHandled(string $class, string $method): bool
    {
        $methods = \in_array($class, self::ENTITY_TYPE_CLASSES, true) ? self::OF_ENTITY_TYPE : self::OF_ENTITY;

        return \in_array($method, $methods, true);
    }
}
