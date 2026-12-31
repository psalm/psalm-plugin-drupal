<?php

declare(strict_types=1);

/**
 * Fail if a class in src/Issues/ has no page or no row in docs/issues/index.md, or the other way round, or if its
 * DOCUMENTATION_URL is not that of its page.
 *
 * Usage: php bin/ci/issue-docs-check.php
 */

$root = dirname(__DIR__, 2);
require "{$root}/vendor/autoload.php";

$names = static fn(string $directory, string $extension): array => array_map(
    static fn(string $file): string => basename($file, $extension),
    glob("{$root}/{$directory}/*{$extension}") ?: [],
);
$errors = [];
$rows = [];
// The table of issues, which ends at the first blank line
preg_match('/^\| *Issue *\|.*\n.*\n((?:.+\n?)*)/m', (string) file_get_contents("{$root}/docs/issues/index.md"), $table);
foreach (preg_split('/\n/', $table[1] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [] as $row) {
    if (preg_match('/^\| *\[`(\w+)`\]\(\1\.md\) *\|/', $row, $match)) {
        $rows[] = $match[1];
    } else {
        $errors[] = "docs/issues/index.md has a row without a matching label and link: {$row}";
    }
}

$found = [
    'class in src/Issues/' => $names('src/Issues', '.php'),
    'page in docs/issues/' => array_diff($names('docs/issues', '.md'), ['index']),
    'row in docs/issues/index.md' => $rows,
];

$issues = array_unique(array_merge(...array_values($found)));
foreach ($found as $what => $known) {
    foreach (array_diff($issues, $known) as $issue) {
        $errors[] = "{$issue} has no {$what}";
    }
}

foreach ($found['class in src/Issues/'] as $issue) {
    $url = "https://github.com/psalm/psalm-plugin-drupal/blob/master/docs/issues/{$issue}.md";
    if (constant("Psalm\\DrupalPlugin\\Issues\\{$issue}::DOCUMENTATION_URL") !== $url) {
        $errors[] = "{$issue}::DOCUMENTATION_URL is not {$url}";
    }
}

foreach ($errors as $error) {
    fwrite(STDERR, "{$error}\n");
}

exit($errors === [] ? 0 : 1);
