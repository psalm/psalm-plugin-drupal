<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin;

use Psalm\Codebase;
use Psalm\DrupalPlugin\Entity\EntityTypes;
use Psalm\Internal\Provider\ClassLikeStorageProvider;
use Psalm\Storage\FunctionLikeParameter;
use Psalm\Storage\FunctionStorage;
use Psalm\Type;
use Psalm\Type\Atomic\TClassConstant;
use Psalm\Type\Atomic\TLiteralClassString;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\TypeNode;
use Psalm\Type\TypeVisitor;
use Psalm\Type\Union;

/**
 * The functions `hook_NAME()` in *.api.php files, with which core and the extensions declare their hooks.
 *
 * The types of a hook are an array: the offset of a parameter or `return` => its type. An unknown type is not in it.
 */
final class HookDeclarations
{
    /** A part of a name that stands for others: `FORM_ID` in `form_FORM_ID_alter` */
    private const PLACEHOLDER = '/(?<![A-Za-z])[A-Z]+(?:_[A-Z]+)*(?![A-Za-z])/';

    private const CONTENT_ENTITY = 'Drupal\Core\Entity\ContentEntityInterface';

    /** The types of core that its declarations do not have, null for one that stays unknown */
    private const CORRECTED = [
        // AjaxResponse passes commands that are rendered, not objects
        'ajax_render_alter' => ['array'],
        // EntityCreateAnyAccessCheck asks without a bundle
        'ENTITY_TYPE_create_access' => [2 => 'string|null'],
        'entity_create_access' => [2 => 'string|null'],
        // CountryManager passes strings and translated text, not arrays
        'countries_alter' => ['array'],
        // The examples call setters, which the declared interfaces do not have
        'entity_base_field_info_alter' => ['array'],
        'entity_bundle_field_info_alter' => ['array'],
        'entity_field_storage_info_alter' => ['array'],
        // Only ContentEntityStorageBase invokes these hooks, and the examples call methods of a content entity
        'ENTITY_TYPE_revision_create' => [self::CONTENT_ENTITY, self::CONTENT_ENTITY],
        'entity_revision_create' => [self::CONTENT_ENTITY, self::CONTENT_ENTITY],
        'ENTITY_TYPE_revision_delete' => [self::CONTENT_ENTITY],
        'entity_revision_delete' => [self::CONTENT_ENTITY],
        'ENTITY_TYPE_translation_insert' => [self::CONTENT_ENTITY],
        'entity_translation_insert' => [self::CONTENT_ENTITY],
        // The entity itself invokes the hook, and the example calls a method that the declared interface does not have
        'field_storage_config_update_forbid' => [
            'Drupal\field\Entity\FieldStorageConfig',
            'Drupal\field\Entity\FieldStorageConfig',
        ],
        // The examples use what only the usual SQL class has, not the declared type
        'migrate_MIGRATION_ID_prepare_row' => [1 => null],
        'migrate_prepare_row' => [1 => null],
        'query_TAG_alter' => [null],
        'query_alter' => [null],
        'views_query_alter' => [1 => null],
        // The purged field can also be a base field
        'field_purge_field' => ['Drupal\Core\Field\FieldDefinitionInterface'],
        'field_purge_field_storage' => ['Drupal\Core\Field\FieldStorageDefinitionInterface'],
        // The installer passes an array for each task, not a string
        'install_tasks_alter' => ['array'],
        // The examples return translated text
        'post_update_NAME' => ['return' => 'string|Stringable|null'],
        'update_N' => ['return' => 'string|Stringable|null'],
        // Drupal still accepts an array instead of the declared object
        'schema' => ['return' => null],
        // ViewEditForm passes a render array, which can have `#markup`, and no ViewExecutable
        'views_ui_display_tab_alter' => ['array'],
        'views_ui_display_top_links_alter' => [1 => 'Drupal\views_ui\ViewUI'],
    ];

    /** @var array<string, non-empty-list<FunctionStorage>> name without `hook_` => its declarations */
    private array $functions = [];

    /** @var array<string, string> name with placeholders => regular expression */
    private array $patterns = [];

    public function __construct(
        private readonly Codebase $codebase,
        private readonly ReturningFunctions $returning,
        Project $project,
        EntityTypes $entity_types,
    ) {
        foreach (\array_filter($project->getApiFiles(), $codebase->file_storage_provider->has(...)) as $path) {
            foreach ($codebase->file_storage_provider->get($path)->functions as $function) {
                if (\str_starts_with($function->cased_name ?? '', 'hook_')) {
                    $this->functions[\substr((string) $function->cased_name, 5)][] = $function;
                }
            }
        }

        // `hook_foo_delete()` may be the hook of a module. Only a known type proves `hook_ENTITY_TYPE_delete()`.
        $types = \implode('|', \array_map(\preg_quote(...), \array_keys($entity_types->types)));
        foreach (\preg_grep(self::PLACEHOLDER, \array_keys($this->functions)) ?: [] as $name) {
            $this->patterns[$name] = (string) \preg_replace_callback(
                self::PLACEHOLDER,
                static fn(array $match): string => ['ENTITY_TYPE' => "(?:$types)", 'N' => '\d+'][$match[0]] ?? '\w+',
                $name,
            );
        }
    }

    /**
     * The name of the hook in the docblock of a function, without `hook_`
     */
    public static function getDocumentedHook(FunctionStorage $function): ?string
    {
        \preg_match('/^\s*Implements hook_(\w+)\(\)/', $function->description ?? '', $match);

        return $match[1] ?? null;
    }

    /**
     * The types of a function that implements the hooks: a type only if each hook has it, the union of them
     *
     * @param non-empty-list<string> $hooks without `hook_`, as an attribute or a docblock has it: `node_presave` or
     *     `ENTITY_TYPE_presave`
     * @return array<array-key, Union>
     */
    public function getTypes(array $hooks): array
    {
        $union = $this->find($hooks[0]);
        foreach (\array_slice($hooks, 1) as $hook) {
            $types = $this->find($hook);
            $union = \array_intersect_key($union, $types);
            foreach ($union as $key => $type) {
                $union[$key] = Type::combineUnionTypes($type, $types[$key], $this->codebase);
            }
        }

        return $union;
    }

    /**
     * The types of the hook that the docblock of a function names, none if the function has the name of another hook:
     * Drupal calls it by its name.
     *
     * @return array<array-key, Union>
     */
    public function getTypesOfFunction(FunctionStorage $function): array
    {
        $hook = self::getDocumentedHook($function);
        if ($hook === null) {
            return [];
        }

        foreach ($this->getNames($hook) as $name) {
            if (self::matches('\w+_' . ($this->patterns[$name] ?? $name), $function->cased_name ?? '')) {
                return $this->find($hook);
            }
        }

        return [];
    }

    /**
     * @return array<array-key, Union> none if no declaration fits, or several that do not have the same types
     */
    private function find(string $hook): array
    {
        $found = [];
        foreach ($this->getNames($hook) as $name) {
            foreach ($this->functions[$name] as $function) {
                $types = $this->read($function);
                $corrected = self::CORRECTED[$name] ?? [];
                // Both as declared: a correction and an unknown class would hide that two declarations differ
                $ids = \array_map(static fn(?Union $type): ?string => $type?->getId(), $types);
                $found[\serialize([$ids, $corrected])] = [$types, $corrected];
            }
        }

        if (\count($found) !== 1) {
            return [];
        }

        [$types, $corrected] = \reset($found);
        foreach ($corrected as $key => $type) {
            // Code can know from the other parameters that it does not get NULL
            $types[$key] = $type === null
                ? null
                : Type::parseString($type)->setProperties(['ignore_nullable_issues' => true]);
        }

        return \array_filter($types, fn(?Union $type): bool => $type !== null && $this->isKnown($type));
    }

    /**
     * The name of the declaration that fits a hook best, all that fit if none is more specific than the others
     *
     * @return list<string>
     */
    private function getNames(string $hook): array
    {
        if (isset($this->functions[$hook])) {
            return [$hook];
        }

        $patterns = \array_filter($this->patterns, static fn(string $pattern): bool => self::matches($pattern, $hook));
        $names = [];
        foreach ($patterns as $name => $own) {
            // `theme_suggestions_HOOK_alter` is also a `theme_suggestions_HOOK`, so it is the more specific of the two
            foreach ($patterns as $pattern) {
                if ($pattern !== $own && !self::matches($pattern, $name)) {
                    continue 2;
                }
            }

            $names[] = $name;
        }

        return $names === [] ? \array_keys($patterns) : $names;
    }

    /**
     * @return array<array-key, ?Union>
     */
    private function read(FunctionStorage $function): array
    {
        $types = \array_map(
            static fn(FunctionLikeParameter $parameter): ?Union => $parameter->is_variadic ? null : $parameter->type,
            $function->params,
        );
        // The native type first: the tag can describe the usual value, not all that Drupal accepts.
        // Not each declaration without a type is `void`: modules forget the tag.
        $types['return'] = $function->signature_return_type
            ?? $function->return_type
            ?? ($this->returning->has($function) ? null : Type::getVoid());

        return $types;
    }

    /** Whether Psalm knows each class of a type: the module of the class may not be installed */
    private function isKnown(Union $type): bool
    {
        $visitor = new class ($this->codebase->classlike_storage_provider) extends TypeVisitor {
            public function __construct(private readonly ClassLikeStorageProvider $classes) {}

            /** @psalm-external-mutation-free */
            #[\Override]
            protected function enterNode(TypeNode $type): ?int
            {
                $class = match (true) {
                    $type instanceof TNamedObject, $type instanceof TLiteralClassString => $type->value,
                    $type instanceof TClassConstant => $type->fq_classlike_name,
                    default => null,
                };

                return $class !== null && !$this->classes->has($class) ? self::STOP_TRAVERSAL : null;
            }
        };

        return $visitor->traverse($type);
    }

    private static function matches(string $pattern, string $name): bool
    {
        return \preg_match("#^$pattern\$#D", $name) === 1;
    }
}
