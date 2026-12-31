<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;

/**
 * What a visitor submits in a form is input: Drupal validates the values, but text stays the text of the visitor.
 *
 * It is not input in a form that configures the site. Those need a permission of administrators, and the Drupal
 * security team does not count what an administrator can do as a vulnerability. Everything a plugin does with its
 * configuration would be reported otherwise.
 */
final class FormValueTaints implements AfterCodebasePopulatedInterface, AfterMethodCallAnalysisInterface
{
    private const FORM_STATE = 'Drupal\Core\Form\FormStateInterface';
    private const METHODS = ['getvalue' => true, 'getvalues' => true, 'getuserinput' => true];

    private const CONFIG_FORM = 'Drupal\Core\Form\ConfigFormBase';
    private const PLUGIN_FORM = 'Drupal\Core\Plugin\PluginFormInterface';
    private const ENTITY_FORM = 'Drupal\Core\Entity\EntityForm';
    private const CONTENT_ENTITY_FORM = 'Drupal\Core\Entity\ContentEntityForm';

    /** @var array<string, bool> class in lower case => whether only administrators can open it, from the routes */
    private static array $forms = [];

    /** @var array<string, bool> the same for the classes that the forms extend too */
    private static array $restricted = [];

    public static function configure(Project $project): void
    {
        self::$forms = [];
        foreach ($project->getForms() as $form => $restricted) {
            $class = \strtolower($form);
            self::$forms[$class] = (self::$forms[$class] ?? true) && $restricted;
        }
    }

    /**
     * The code of a form also runs in the forms that extend it, so it is only for administrators if all of them are.
     */
    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        self::$restricted = [];
        foreach ($codebase->classlike_storage_provider->getAll() as $class => $storage) {
            $restricted = self::$forms[$class] ?? null;
            $in_attribute = false;
            foreach ($storage->attributes as $attribute) {
                $in_attribute = $in_attribute || UsedByDrupal::isRoute($codebase, $attribute);
            }

            if ($restricted === null && !$in_attribute) {
                continue;
            }

            foreach ([$class, ...\array_keys($storage->parent_classes)] as $name) {
                // Who can open a route in an attribute is not known, so it only counts for a class without a route in YAML
                self::$restricted[$name] = (self::$restricted[$name] ?? true)
                    && ($restricted ?? true)
                    && (!$in_attribute || isset(self::$forms[$name]));
            }
        }
    }

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        [$class, $method] = \explode('::', $event->getMethodId(), 2) + [1 => ''];
        $type = $event->getReturnTypeCandidate();
        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if ($type === null
            || !isset(self::METHODS[\strtolower($method)])
            || !$codebase->tracksTaintFlow($source)
            || !self::isA($codebase, $class, self::FORM_STATE)
        ) {
            return;
        }

        $context = $event->getContext();
        if (($context->self !== null && self::isConfiguration($codebase, $context->self))
            // In a trait for plugins, the class is the trait
            || ($context->calling_method_id !== null
                && \str_ends_with($context->calling_method_id, 'configurationform'))
        ) {
            return;
        }

        $id = 'drupal:' . self::FORM_STATE . '::' . $method;
        $location = new CodeLocation($source, $event->getExpr());
        // The method returns a reference, so Psalm writes an item read by the caller back into the parents of the type.
        // The node of the method is such a parent, and all calls share it, so the input would reach the other forms too.
        // A node of this call takes the taints of the method and becomes the parent, so nothing goes back to the method.
        // @todo-by https://github.com/vimeo/psalm/issues/19045 pass $type to addTaintSource() as it is, without the node, once a Psalm release has a fix and composer.json requires it
        $node = $codebase->getTaintNode($source, $id, $location, $type);
        $event->setReturnTypeCandidate(
            $codebase->addTaintSource($type->setParentNodes([$node->id => $node]), $id, $location),
        );
    }

    private static function isConfiguration(Codebase $codebase, string $class): bool
    {
        return (self::$restricted[\strtolower($class)] ?? false)
            || self::isA($codebase, $class, self::CONFIG_FORM)
            || self::isA($codebase, $class, self::PLUGIN_FORM)
            || (self::isA($codebase, $class, self::ENTITY_FORM)
                && !self::isA($codebase, $class, self::CONTENT_ENTITY_FORM));
    }

    private static function isA(Codebase $codebase, string $class, string $parent): bool
    {
        return \strtolower($class) === \strtolower($parent)
            || ($codebase->classOrInterfaceExists($class)
                && $codebase->classOrInterfaceExists($parent)
                && ($codebase->classExtends($class, $parent) || $codebase->classImplements($class, $parent)));
    }
}
