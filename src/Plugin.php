<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin;

use Composer\InstalledVersions;
use Composer\Semver\VersionParser;
use Psalm\DrupalPlugin\Config\ConfigSchema;
use Psalm\DrupalPlugin\Entity\EntityTypes;
use Psalm\Exception\ConfigException;
use Psalm\Internal\Analyzer\FileAnalyzer;
use Psalm\Internal\Scanner\FileScanner;
use Psalm\Plugin\FileExtensionsInterface;
use Psalm\Plugin\InitConfig;
use Psalm\Plugin\PluginEntryPointInterface;
use Psalm\Plugin\PluginFileExtensionsInterface;
use Psalm\Plugin\PluginFileReads;
use Psalm\Plugin\PluginFileReadsInterface;
use Psalm\Plugin\PluginInitConfigInterface;
use Psalm\PluginRegistrationSocket;

/**
 * @api
 */
final class Plugin implements
    PluginEntryPointInterface,
    PluginFileExtensionsInterface,
    PluginFileReadsInterface,
    PluginInitConfigInterface
{
    private const HANDLERS = [
        Hooks\ClassFileLocator::class,
        Hooks\ServiceReturnTypeProvider::class,
        Hooks\ServiceReferences::class,
        Hooks\QueryExtenders::class,
        Hooks\AttributeUrls::class,
        Hooks\RouteParameterTaints::class,
        Hooks\ResponseContentTypes::class,
        Hooks\FormValueTaints::class,
        Hooks\UrlTaints::class,
        Hooks\RedirectSinks::class,
        Hooks\RenderArraySinks::class,
        Hooks\PlaceholderTaints::class,
        Hooks\CallbackReferences::class,
        Hooks\RequiredParameters::class,
        Hooks\UsedByDrupal::class,
        Hooks\EntityHandlerTypes::class,
        Hooks\EntityFieldTypes::class,
        Hooks\ConfigTypes::class,
        Hooks\RenderArrayTypes::class,
        Hooks\MagicFieldIssues::class,
        Hooks\MarkupConversions::class,
        Hooks\AssertedResults::class,
        Hooks\InitializedByDrupal::class,
        Hooks\HookTypes::class,
    ];

    /** Registered only with the option `storedContentIsInput`. The first needs the types that EntityFieldTypes sets. */
    private const STORED_CONTENT_HANDLERS = [
        Hooks\StoredContentTaints::class,
        Hooks\StoredContentIssues::class,
    ];

    /** The extensions of PHP files in Drupal, besides .php */
    public const FILE_EXTENSIONS = ['module', 'inc', 'install', 'theme', 'profile', 'engine'];

    #[\Override]
    public function __invoke(PluginRegistrationSocket $registration, ?\SimpleXMLElement $config = null): void
    {
        $root = (string) ($config->drupalRoot ?? '');
        $directory = (string) ($config->configDirectory ?? '');
        $stored_content_is_input = \trim((string) ($config->storedContentIsInput ?? 'false'));
        if (!\in_array($stored_content_is_input, ['true', 'false'], true)) {
            throw new ConfigException(
                "<storedContentIsInput> of the Drupal plugin must be `true` or `false`, not `$stored_content_is_input`",
            );
        }

        $project = Project::find(
            $registration->config->base_dir,
            $root === '' ? null : $root,
            $directory === '' ? null : $directory,
        );

        foreach (Project::glob(__DIR__ . '/../stubs/*.phpstub') as $stub) {
            $registration->addStubFile($stub);
        }

        $parser = new VersionParser();

        // Not for Drupal 12: it declares the parameter of the tag checks, which the stub would take away, and other
        // names for some parameters of constructors
        if (
            InstalledVersions::isInstalled('drupal/core')
            && InstalledVersions::satisfies($parser, 'drupal/core', '<12')
        ) {
            $registration->addStubFile(__DIR__ . '/../stubs/drupal-11/Database.phpstub');
            $registration->addStubFile(__DIR__ . '/../stubs/drupal-11/Constructors.phpstub');
        }

        // Registered last, so that it wins. Older releases throw a TypeError for the type that it allows.
        // symfony/symfony replaces the package. A range that also allows an older release does not count.
        $package = 'symfony/http-foundation';
        if (
            InstalledVersions::isInstalled($package)
            && InstalledVersions::satisfies($parser, $package, '>=8.1')
            && !InstalledVersions::satisfies($parser, $package, '<8.1')
        ) {
            $registration->addStubFile(__DIR__ . '/../stubs/symfony-8.1/Response.phpstub');
        }

        // Older releases do not have the class, and the stub would declare it
        if ($project->core !== null && \is_file($project->core . '/lib/Drupal/Core/Database/Expression.php')) {
            $registration->addStubFile(__DIR__ . '/../stubs/drupal-11.5/Expression.phpstub');
        }

        $entity_types = EntityTypes::read($project);

        // Before the registration, which asks some handlers for the classes of the project
        Hooks\ClassFileLocator::configure($project);
        Hooks\ServiceReturnTypeProvider::configure($project);
        Hooks\ServiceReferences::configure($project);
        Hooks\CallbackReferences::configure($project);
        Hooks\RouteParameterTaints::configure($project);
        Hooks\FormValueTaints::configure($project);
        Hooks\UsedByDrupal::configure($project);
        Hooks\EntityHandlerTypes::configure($entity_types);
        Hooks\EntityFieldTypes::configure($entity_types, $registration->codebase);
        Hooks\AssertedResults::configure($entity_types);
        Hooks\HookTypes::configure($project, $entity_types);
        Hooks\ConfigTypes::configure(new ConfigSchema($project));

        $handlers = self::HANDLERS;
        if ($stored_content_is_input === 'true') {
            Hooks\StoredContentTaints::configure($entity_types);
            $handlers = [...$handlers, ...self::STORED_CONTENT_HANDLERS];
        }

        foreach ($handlers as $handler) {
            \class_exists($handler); // Psalm only registers a class that is already loaded
            $registration->registerHooksFromClass($handler);
        }

        // Drupal and Drush include these files themselves, so their functions and constants are known everywhere
        $codebase = $registration->codebase;
        $codebase->all_functions_global = true;
        $codebase->all_constants_global = true;
        $files = [...$project->getProceduralFiles(), ...$project->getApiFiles()];
        $codebase->scanner->addFilesToShallowScan(\array_combine($files, $files));

        // extend() can name an extender of core in a string only, and Psalm does not scan a class for that
        $extenders = [
            'Drupal\Core\Database\Query\PagerSelectExtender',
            'Drupal\Core\Database\Query\TableSortExtender',
        ];
        // An open form tells that the form it extends is open, also if Psalm does not analyze it
        $open_forms = \array_keys($project->getForms(), false, true);
        $classes = [...\array_values($project->getServices()), ...$entity_types->getClasses(), ...$extenders, ...$open_forms];
        foreach ($classes as $class) {
            $codebase->queueClassLikeForScanning($class, false, false);
        }
    }

    #[\Override]
    public function configureInit(InitConfig $init): void
    {
        InitialConfig::configure($init);
    }

    #[\Override]
    public function processFileExtensions(FileExtensionsInterface $fileExtensions, ?\SimpleXMLElement $config = null): void
    {
        foreach (self::FILE_EXTENSIONS as $extension) {
            $fileExtensions->addFileTypeScanner($extension, FileScanner::class);
            $fileExtensions->addFileTypeAnalyzer($extension, FileAnalyzer::class);
        }
    }

    #[\Override]
    public function getFileReads(?\SimpleXMLElement $config = null): PluginFileReads
    {
        // Where core and the modules are depends on the project, so this cannot be a complete list
        return PluginFileReads::atLeast([]);
    }
}
