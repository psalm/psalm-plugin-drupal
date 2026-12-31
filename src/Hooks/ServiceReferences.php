<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\CodeLocation\Raw;
use Psalm\Config;
use Psalm\DrupalPlugin\Issues\DeprecatedService;
use Psalm\DrupalPlugin\Plugin;
use Psalm\DrupalPlugin\Project;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\AfterCodebasePopulatedInterface;
use Psalm\Plugin\EventHandler\Event\AfterCodebasePopulatedEvent;

/**
 * Reports deprecated services that the *.services.yml files of the analyzed modules pass to other services.
 */
final class ServiceReferences implements AfterCodebasePopulatedInterface
{
    private static ?Project $project = null;

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[\Override]
    public static function afterCodebasePopulated(AfterCodebasePopulatedEvent $event): void
    {
        $codebase = $event->getCodebase();
        // `psalm path/to/File.php` only asks for the issues of that path. The field that tells it is internal.
        // @todo-by https://github.com/vimeo/psalm/issues/19062 use the public way to ask, once a Psalm release has it
        if ($codebase->analyzer->analyzes_part_of_the_project) {
            return;
        }

        foreach (self::$project?->getServiceFiles() ?? [] as $file) {
            // Psalm compares paths as they are, and on Windows these have `\` except before the file name
            $file = \str_replace('/', \DIRECTORY_SEPARATOR, $file);
            if (!self::isAnalyzed($codebase->config, $file)) {
                continue;
            }

            $text = (string) \file_get_contents($file);
            foreach (Project::getServiceReferences($text) as $offset => $id) {
                $deprecation = self::$project?->getServiceDeprecation($id);
                if ($deprecation === null) {
                    continue;
                }

                $end = $offset + \strcspn($text, "'\",]} \t\r\n", $offset) - 1;
                $codebase->addReportableFiles([$file]);
                IssueBuffer::maybeAdd(new DeprecatedService(
                    $deprecation,
                    new Raw($text, $file, $codebase->config->shortenFileName($file), $offset, $end),
                ));
            }
        }
    }

    /**
     * Whether the project has code of the module of a *.services.yml file. It may list the src or includes directory
     * alone, or a file such as `<name>.module`.
     */
    private static function isAnalyzed(Config $config, string $file): bool
    {
        $directory = \dirname($file) . \DIRECTORY_SEPARATOR;
        $paths = [$file, $directory . 'src' . \DIRECTORY_SEPARATOR, $directory . 'includes' . \DIRECTORY_SEPARATOR];
        foreach (Plugin::FILE_EXTENSIONS as $extension) {
            $paths[] = $directory . \basename($file, 'services.yml') . $extension;
        }

        return \array_filter($paths, $config->isInProjectDirs(...)) !== [];
    }
}
