<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Issues;

use Psalm\Issue\TaintedInput;

/**
 * Text that Drupal has stored, such as the title of a node, reaches HTML without an escape.
 *
 * It is no PluginIssue, as only a TaintedInput has a trace. The prefix `Tainted` makes `<TaintedInput>` in psalm.xml
 * count for it, and Psalm does not call `@psalm-suppress` unused in a run without taint analysis.
 */
final class TaintedStoredHtml extends TaintedInput
{
    public const CWE_IDS = [79];

    /** bin/ci/issue-docs-check.php compares it with the name of the class */
    public const DOCUMENTATION_URL = 'https://github.com/psalm/psalm-plugin-drupal/blob/master/docs/issues/TaintedStoredHtml.md';
}
