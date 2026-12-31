<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Psalm\CodeLocation\Raw;
use Psalm\DrupalPlugin\Issues\DeprecatedService;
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
        // `psalm path/to/File.php` only asks for the issues of that path
        if ($codebase->analyzer->analyzes_part_of_the_project) {
            return;
        }

        foreach (self::$project?->getServiceFiles() ?? [] as $file) {
            // The project may only be the src directory of a module
            if (!$codebase->config->isInProjectDirs(\dirname($file) . '/src/')) {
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
}
