<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\Codebase;
use Psalm\DrupalPlugin\Entity\EntityTypes;
use Psalm\DrupalPlugin\HookDeclarations;
use Psalm\DrupalPlugin\Project;
use Psalm\DrupalPlugin\ReturningFunctions;
use Psalm\Issue\LessSpecificReturnType;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Psalm\Storage\FunctionLikeStorage;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * Gives the implementation of a hook the types of its declaration, the function `hook_NAME()` in a *.api.php file:
 * to each parameter and to the result, if the implementation does not declare the type itself.
 */
final class HookTypes implements AfterCodebasePopulatedInterface, BeforeAddIssueInterface
{
    /** In the metadata of a function whose return type is from here */
    private const FILLED = 'drupal_hook_return_type';

    private static ?Project $project = null;
    private static ?EntityTypes $entity_types = null;

    public static function configure(Project $project, EntityTypes $entity_types): void
    {
        self::$project = $project;
        self::$entity_types = $entity_types;
    }

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        // Psalter writes the types that are missing
        if (self::$project === null || self::$entity_types === null || $codebase->alter_code) {
            return;
        }

        $returning = new ReturningFunctions($codebase);
        $declarations = new HookDeclarations($codebase, $returning, self::$project, self::$entity_types);
        foreach ($codebase->file_storage_provider->getAll() as $file) {
            foreach ($codebase->config->isInProjectDirs($file->file_path) ? $file->functions : [] as $function) {
                self::fill($codebase, $returning, $function, $declarations->getTypesOfFunction($function));
            }
        }

        // First all hooks of a method: several classes can inherit it, each with a #[Hook] of its own
        $methods = [];
        $hooks = [];
        foreach ($codebase->classlike_storage_provider->getAll() as $storage) {
            if ($storage->location === null || !$codebase->config->isInProjectDirs($storage->location->file_path)) {
                continue;
            }

            foreach (UsedByDrupal::getHookMethods($codebase, $storage) as $name => $names) {
                $name = $name ?: '__invoke';
                if (!UsedByDrupal::isPublic($codebase, $storage, $name)) {
                    continue;
                }

                $id = (string) $storage->declaring_method_ids[$name];
                $methods[$id] = $codebase->methods->getStorage($storage->declaring_method_ids[$name]);
                $hooks[$id] = [...$hooks[$id] ?? [], ...$names];
            }
        }

        foreach ($methods as $id => $method) {
            // The method of a subclass has to fit its parent, and may have other types
            if (!$method->overridden_somewhere) {
                self::fill($codebase, $returning, $method, $declarations->getTypes($hooks[$id]));
            }
        }
    }

    /** Nobody wrote the type that is wider than what the function returns */
    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        $codebase = $event->getCodebase();
        $path = $issue->code_location->file_path;
        if (!$issue instanceof LessSpecificReturnType || !$codebase->file_storage_provider->has($path)) {
            return null;
        }

        $file = $codebase->file_storage_provider->get($path);
        $functions = \array_values($file->functions);
        foreach ($file->classlikes_in_file as $class) {
            \array_push($functions, ...\array_values($codebase->classlike_storage_provider->get($class)->methods));
        }

        foreach ($functions as $function) {
            if (isset($function->custom_metadata[self::FILLED])
                && $function->location?->raw_file_start === $issue->code_location->raw_file_start
            ) {
                return false;
            }
        }

        return null;
    }

    /**
     * @param array<array-key, Union> $types offset of a parameter or `return` => its type
     */
    private static function fill(
        Codebase $codebase,
        ReturningFunctions $returning,
        FunctionLikeStorage $function,
        array $types,
    ): void {
        $parameters = $function->params;
        foreach ($parameters as $offset => $parameter) {
            $type = $types[$offset] ?? null;
            $default = $parameter->default_type;
            if ($type === null || $parameter->type !== null || $parameter->is_variadic
                // A constant that is not resolved yet
                || ($default !== null && !$default instanceof Union)
            ) {
                continue;
            }

            $parameter = $parameter->setType(Type::combineUnionTypes($type, $default, $codebase)->setFromDocblock());
            // Drupal does not check what a hook writes to a reference
            $parameter->out_type ??= $parameter->by_ref ? Type::getMixed() : null;
            $parameters[$offset] = $parameter;
        }

        $function->setParams($parameters);
        $type = $types['return'] ?? null;
        if ($type === null || $function->return_type !== null || ($type->isVoid() && $returning->has($function))) {
            return;
        }

        // A hook may return NULL for nothing. Code that calls the function itself knows whether it returns something.
        $function->return_type = $type->isVoid()
            ? $type->setFromDocblock()
            : Type::combineUnionTypes($type, Type::getNull(), $codebase)->setFromDocblock()
                ->setProperties(['ignore_nullable_issues' => true]);
        $function->custom_metadata[self::FILLED] = true;
    }
}
