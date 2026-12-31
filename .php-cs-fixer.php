<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;
use PhpCsFixer\Runner\Parallel\ParallelConfigFactory;

return (new Config())
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRiskyAllowed(false)
    ->setRules([
        '@PER-CS3x0' => true,
        'binary_operator_spaces' => ['default' => 'single_space'],
        // import
        'global_namespace_import' => [
            'import_classes' => false,
            'import_constants' => false,
            'import_functions' => false,
        ],
        'no_unused_imports' => true,
        'ordered_imports' => true,
    ])
    ->setFinder(
        // tests/psalm is left out: the line numbers and odd code of its psalm-tester fixtures are what they test.
        (new Finder())
            ->in([__DIR__ . '/bin', __DIR__ . '/src', __DIR__ . '/tests/smoke'])
            ->append([
                __FILE__,
            ]),
    )
    ->setParallelConfig(ParallelConfigFactory::detect());
