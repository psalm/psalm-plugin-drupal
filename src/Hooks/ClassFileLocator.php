<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Override;
use Psalm\DrupalPlugin\Project;
use Psalm\Plugin\EventHandler\ClassFilePathProviderInterface;

/**
 * Composer does not know the classes of modules: Drupal adds their namespaces to the autoloader when it boots.
 */
final class ClassFileLocator implements ClassFilePathProviderInterface
{
    private static ?Project $project = null;

    public static function configure(Project $project): void
    {
        self::$project = $project;
    }

    #[Override]
    public static function getClassFilePath(string $class): ?string
    {
        return self::$project?->getClassFile($class);
    }
}
