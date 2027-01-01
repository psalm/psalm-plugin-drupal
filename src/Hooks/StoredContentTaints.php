<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\DrupalPlugin\Entity\Definition;
use Psalm\DrupalPlugin\Entity\EntityTypes;
use Psalm\Internal\DataFlow\DataFlowNode;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type;
use Psalm\Type\Atomic\TFalse;
use Psalm\Type\Atomic\TGenericObject;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\TaintKind;
use Psalm\Type\Union;

/**
 * Text that Drupal has stored is input, if psalm.xml says so: Drupal stores it as it was typed, and escapes it on output.
 *
 * It only has the taint of HTML. Code reads the URI of a stored file to open the file, so other taints would report
 * what the text is for.
 *
 * Plugin registers this hook only with the option, and after EntityFieldTypes, which gives `->value` its type.
 */
final class StoredContentTaints implements AfterExpressionAnalysisInterface, AfterMethodCallAnalysisInterface
{
    /** The first step of every trace of stored text, by which StoredContentIssues knows it */
    public const SOURCE = 'drupal:stored-text';

    /** The last step of the delay, which comes before the place that reads the text */
    public const LAST_STEP = self::SOURCE . '::$' . self::DELAY;

    /**
     * How many steps stored text takes before it reaches the places that read it.
     *
     * Where two inputs meet, Psalm only follows the one that arrives first, and it moves all of them by one step at a
     * time. The input of a request has to be resolved first, or stored text would hide it. The number is a generous
     * bound: the input of a request that takes more steps can still be hidden.
     */
    private const DELAY = 1000;

    /** Method => the interfaces that document it as text of who created the content */
    private const GETTERS = [
        'label' => ['Drupal\Core\Entity\ContentEntityInterface'],
        'getalias' => ['Drupal\path_alias\PathAliasInterface'],
        'getauthorname' => ['Drupal\comment\CommentInterface'],
        'getdescription' => ['Drupal\taxonomy\TermInterface', 'Drupal\menu_link_content\MenuLinkContentInterface'],
        // Not getAccountName(): the constraint UserName allows none of `<`, `>`, `"` and `&`
        'getdisplayname' => ['Drupal\Core\Session\AccountInterface'],
        'getfilename' => ['Drupal\file\FileInterface'],
        'getfileuri' => ['Drupal\file\FileInterface'],
        'gethomepage' => ['Drupal\comment\CommentInterface'],
        'getname' => ['Drupal\taxonomy\TermInterface', 'Drupal\media\MediaInterface'],
        'getrevisionlogmessage' => ['Drupal\Core\Entity\RevisionLogInterface'],
        'getsubject' => ['Drupal\comment\CommentInterface'],
        'gettitle' => ['Drupal\node\NodeInterface', 'Drupal\menu_link_content\MenuLinkContentInterface'],
    ];

    /** Its display name is configuration */
    private const ANONYMOUS = 'Drupal\Core\Session\AnonymousUserSession';

    /** The data types of a property that take any text. Not `email`, which has a constraint. */
    private const TEXT = ['string' => true, 'uri' => true];

    /** Drupal adds the constraint AllowedValues to these, for the value or the target: lists, languages, references */
    private const OPTIONS = 'Drupal\Core\TypedData\OptionsProviderInterface';

    /** Drupal makes the strings of these itself, and does not store the other password that an item can have */
    private const NO_TEXT = [
        'Drupal\Core\Field\Plugin\Field\FieldType\PasswordItem',
        'Drupal\Core\Field\Plugin\Field\FieldType\UuidItem',
    ];

    private const LIST = 'Drupal\Core\Field\FieldItemListInterface';

    private static ?EntityTypes $entity_types = null;

    /** @var \WeakReference<object>|null the graph that has the steps of the delay */
    private static ?\WeakReference $graph = null;

    public static function configure(EntityTypes $entity_types): void
    {
        self::$entity_types = $entity_types;
    }

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $call = $event->getExpr();
        $type = $event->getReturnTypeCandidate();
        if ($type === null) {
            return;
        }

        $nodes = self::readMethod($event->getCodebase(), $event->getStatementsSource(), $call, $event->getMethodId(), $type);
        if ($nodes !== []) {
            $event->setReturnTypeCandidate($type->addParentNodes($nodes));
        }
    }

    #[\Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $expr = $event->getExpr();
        $name = $expr instanceof PropertyFetch || $expr instanceof StaticCall ? $expr->name : null;
        if (!$name instanceof Identifier) {
            return null;
        }

        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        $types = $source->getNodeTypeProvider();
        $type = $types->getType($expr);
        if ($type === null || !$codebase->tracksTaintFlow($source)) {
            return null;
        }

        $nodes = [];
        if ($expr instanceof PropertyFetch) {
            $nodes = self::readProperty($codebase, $source, $expr, $name->name);
        } elseif ($expr instanceof StaticCall && $expr->class instanceof Name && $expr->class->toLowerString() === 'parent') {
            // Psalm drops the nodes that a handler gives to a static call in afterMethodCallAnalysis()
            $self = $event->getContext()->self;
            $parent = $self === null ? null : $codebase->classlike_storage_provider->get($self)->parent_class;
            $nodes = $parent === null
                ? []
                : self::readMethod($codebase, $source, $expr, $parent . '::' . $name->name, $type);
        }

        if ($nodes !== []) {
            $types->setType($expr, $type->addParentNodes($nodes));
        }

        return null;
    }

    /**
     * @return array<string, DataFlowNode>
     */
    private static function readProperty(Codebase $codebase, StatementsSource $source, PropertyFetch $fetch, string $name): array
    {
        $object = $source->getNodeTypeProvider()->getType($fetch->var);
        [$items, $names] = self::getTextItems($codebase, $object, EntityFieldTypes::getField($source, $fetch->var));

        return \in_array($name, $names, true)
            ? self::read($codebase, $source, $fetch, \implode('|', \array_column($items, 0)) . '::$' . $name)
            : [];
    }

    /**
     * @return array<string, DataFlowNode>
     */
    private static function readMethod(
        Codebase $codebase,
        StatementsSource $source,
        MethodCall|StaticCall $call,
        string $method_id,
        Union $type,
    ): array {
        [$class, $method] = \explode('::', $method_id, 2) + [1 => ''];
        $method = \strtolower($method);
        $interfaces = self::GETTERS[$method] ?? [];
        if (($interfaces === [] && $method !== 'getstring' && $method !== 'getvalue')
            || !$codebase->tracksTaintFlow($source)
            || self::isAnalyzed($codebase, $method_id)
        ) {
            return [];
        }

        $object = $call instanceof MethodCall
            ? $source->getNodeTypeProvider()->getType($call->var)
            : self::getObjectType([$class]);
        if ($object === null) {
            return [];
        }

        if ($interfaces !== []) {
            return $codebase->isTypeContainedByType($object, self::getObjectType($interfaces), true, true)
                && !$codebase->canTypeBeContainedByType($object, self::getObjectType([self::ANONYMOUS]))
                // An override can return markup only
                && $codebase->canTypeBeContainedByType($type, Type::getString())
                    ? self::read($codebase, $source, $call, $method_id . '()')
                    : [];
        }

        $field = $call instanceof MethodCall ? EntityFieldTypes::getField($source, $call->var) : null;
        [$items, $names] = self::getTextItems($codebase, $object, $field);
        foreach ($items as [$item]) {
            // A list asks its items
            if (self::isAnalyzed($codebase, $item . '::' . $method)) {
                return [];
            }
        }

        return $items === [] || $method === 'getvalue'
            ? self::readValues($codebase, $source, $call, $items, $names)
            : self::read($codebase, $source, $call, $method_id . '()');
    }

    /**
     * @param non-empty-list<string> $classes
     */
    private static function getObjectType(array $classes): Union
    {
        return new Union(\array_map(static fn(string $class): TNamedObject => new TNamedObject($class), $classes));
    }

    /**
     * @return non-empty-array<string, DataFlowNode> the node of stored text at the expression, by its id
     */
    private static function read(Codebase $codebase, StatementsSource $source, Expr $expr, string $from): array
    {
        $location = new CodeLocation($source, $expr);
        if ($codebase->taint_flow_graph !== null && self::$graph?->get() !== $codebase->taint_flow_graph) {
            self::$graph = \WeakReference::create($codebase->taint_flow_graph);
            $start = $codebase->addTaintSource(Type::getString(), self::SOURCE, $location, TaintKind::INPUT_HTML);
            $previous = $start->parent_nodes;
            for ($i = 1; $i <= self::DELAY; $i++) {
                // Psalm skips a node with one way in and out, but not the node of a property
                $step = Codebase::getTaintPropertyNode(self::SOURCE . '::$' . $i);
                foreach ($previous as $node) {
                    $codebase->addTaintPath($source, $node, $step);
                }

                $previous = [$step];
            }
        }

        $node = $codebase->getTaintNode($source, 'text stored in ' . $from, $location);
        $codebase->addTaintPath($source, Codebase::getTaintPropertyNode(self::LAST_STEP), $node);

        return [$node->id => $node];
    }

    /**
     * What getValue() returns: only the text in it is input, not the format, the width or the target next to it
     *
     * @param list<array{string, bool}> $items
     * @param array<string> $names
     * @return array<string, DataFlowNode>
     */
    private static function readValues(
        Codebase $codebase,
        StatementsSource $source,
        Expr $call,
        array $items,
        array $names,
    ): array {
        $location = new CodeLocation($source, $call);
        $nodes = [];
        foreach ($items as [$item, $is_list]) {
            foreach ($names as $name) {
                $values = $codebase->getTaintNode($source, "values of \$$name", $location);
                foreach (self::read($codebase, $source, $call, $item . '::$' . $name) as $text) {
                    $codebase->addTaintPath($source, $text, $values, "arrayvalue-assignment-'$name'");
                }

                if ($is_list) {
                    $list = $codebase->getTaintNode($source, "values of each \$$name", $location);
                    $codebase->addTaintPath($source, $values, $list, 'arrayvalue-assignment');
                    $values = $list;
                }

                $nodes[$values->id] = $values;
            }
        }

        return $nodes;
    }

    /**
     * The items that an object is or lists, if each of them has text
     *
     * @return array{list<array{string, bool}>, array<string>} the class of each and whether it is in a list, and the
     *                                                         properties that are text in all of them
     */
    private static function getTextItems(Codebase $codebase, ?Union $object, ?Definition $field): array
    {
        $items = [];
        $common = null;
        foreach ($object?->getAtomicTypes() ?? [] as $atomic) {
            if ($atomic instanceof TNull || $atomic instanceof TFalse) {
                continue;
            }

            $is_list = $atomic instanceof TGenericObject && self::isA($codebase, $atomic->value, self::LIST);
            foreach ($is_list ? $atomic->type_params[0]->getAtomicTypes() : [$atomic] as $item) {
                $class = $item instanceof TNamedObject ? $item->value : '';
                $names = self::getTextProperties($codebase, $class, $field->restricted ?? []);
                if ($names === []) {
                    return [[], []];
                }

                $items[] = [$class, $is_list];
                $common = \array_intersect($common ?? $names, $names);
            }
        }

        return [$items, $common ?? []];
    }

    /**
     * @param list<string> $restricted
     * @return array<string>
     */
    private static function getTextProperties(Codebase $codebase, string $item, array $restricted): array
    {
        $names = [];
        foreach (self::$entity_types?->getProperties($item) ?? [] as $name => $definition) {
            // A class computes `processed` and the like. `langcode` names a language.
            if (isset(self::TEXT[$definition->type]) && !$definition->has_class && $definition->restricted === [] && $name !== 'langcode') {
                $names[] = $name;
            }
        }

        foreach ($names === [] ? [] : self::NO_TEXT as $class) {
            if (self::isA($codebase, $item, $class)) {
                return [];
            }
        }

        if ($names !== [] && self::isA($codebase, $item, self::OPTIONS)) {
            $restricted = [...$restricted, ...Definition::MAIN_PROPERTIES];
        }

        return \array_diff($names, $restricted);
    }

    /** Psalm sees what the body of such a method returns */
    private static function isAnalyzed(Codebase $codebase, string $method_id): bool
    {
        $class = \explode('::', $codebase->getDeclaringMethodId($method_id) ?? '')[0];
        $location = $codebase->classlike_storage_provider->has($class)
            ? $codebase->classlike_storage_provider->get($class)->location
            : null;

        return $location !== null
            && !$codebase->interfaceExists($class)
            && $codebase->config->isInProjectDirs($location->file_path);
    }

    private static function isA(Codebase $codebase, string $class, string $parent): bool
    {
        return \strtolower($class) === \strtolower($parent)
            || ($codebase->classOrInterfaceExists($class)
                && $codebase->classOrInterfaceExists($parent)
                && ($codebase->classExtends($class, $parent)
                    || $codebase->classImplements($class, $parent)
                    || ($codebase->interfaceExists($class) && $codebase->interfaceExtends($class, $parent))));
    }
}
