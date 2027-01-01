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
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Storage\FunctionLikeStorage;
use Psalm\Type;
use Psalm\Type\Union;

/**
 * Gives the implementation of a hook the types of its declaration, the function `hook_NAME()` in a *.api.php file:
 * to each parameter and to the result, if the implementation does not declare the type itself.
 */
final class HookTypes implements AfterCodebasePopulatedInterface, BeforeAddIssueInterface
{
    private static ?Project $project = null;
    private static ?EntityTypes $entity_types = null;

    /**
     * The functions with types from here => their own parameters and return type
     *
     * @var \WeakMap<FunctionLikeStorage, array{list<FunctionLikeParameter>, ?Union}>|null
     */
    private static ?\WeakMap $filled = null;

    public static function configure(Project $project, EntityTypes $entity_types): void
    {
        self::$project = $project;
        self::$entity_types = $entity_types;
    }

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        // A session of the MCP server keeps the functions of the files that did not change
        foreach (self::$filled ?? [] as $function => [$parameters, $return]) {
            $function->setParams($parameters);
            $function->return_type = $return;
        }

        self::$filled = new \WeakMap();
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

        foreach ($codebase->classlike_storage_provider->getAll() as $storage) {
            if ($storage->is_trait
                || $storage->location === null
                || !$codebase->config->isInProjectDirs($storage->location->file_path)
            ) {
                continue;
            }

            $methods = UsedByDrupal::getHookMethods($codebase, $storage);
            if (isset($methods[''])) {
                $methods['__invoke'] = [...$methods[''], ...$methods['__invoke'] ?? []];
                unset($methods['']);
            }

            foreach ($methods as $name => $hooks) {
                // Null for a method of a trait or a parent, which other classes share
                $method = $storage->methods[$name] ?? null;
                // A method that overrides another one, or is overridden, has to fit that one
                if ($method?->overridden_somewhere === false
                    && ($storage->overridden_method_ids[$name] ?? []) === []
                    && UsedByDrupal::isPublic($codebase, $storage, $name)
                ) {
                    self::fill($codebase, $returning, $method, $declarations->getTypes($hooks));
                }
            }
        }
    }

    /** Nobody wrote the type that is wider than what the function returns */
    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        if (!$issue instanceof LessSpecificReturnType) {
            return null;
        }

        foreach (self::$filled ?? [] as $function => [$_, $return]) {
            if ($return === null
                && $function->return_type !== null
                && $function->location?->file_path === $issue->code_location->file_path
                && $function->location->raw_file_start === $issue->code_location->raw_file_start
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
        if ($types === []) {
            return;
        }

        self::$filled?->offsetSet($function, [$function->params, $function->return_type]);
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
    }
}
