<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Issues;

use Psalm\Issue\PluginIssue;

/**
 * Code asks the container for a service or an alias that a *.services.yml file marks as `deprecated`.
 */
final class DeprecatedService extends PluginIssue
{
    /** As Psalm's DeprecatedMethod. The default of a plugin issue is an error at every level. */
    public const ERROR_LEVEL = 2;

    /** bin/ci/issue-docs-check.php compares it with the name of the class */
    public const DOCUMENTATION_URL = 'https://github.com/psalm/psalm-plugin-drupal/blob/master/docs/issues/DeprecatedService.md';
}
