<?php // Drupal does not load the *.api.php files, so their functions do not exist

declare(strict_types=1);

use function Psalm\Testing\assertType;

hook_cron(); // error: UndefinedFunction
hook_example_list(); // error: UndefinedFunction

// example.module declares it too
assertType('int', example_runtime());
