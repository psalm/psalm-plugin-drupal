<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

// Accepted limitation: the tool does not see constants outside of classes that a package declares through its autoload files.
return (new Configuration())
    // A metapackage without code, it declares the version of the plugin API.
    ->ignoreErrorsOnPackage('psalm/psalm-plugin-api', [ErrorType::UNUSED_DEPENDENCY]);
