<?php

declare(strict_types=1);

/**
 * Fail a change that silences a Psalm problem instead of fixing it: a new suppression, an ignored nullable or falsable
 * return, a taint escape, a looser Psalm config or a grown baseline.
 *
 * Usage, from the repository root: php bin/ci/silence-check.php <base-ref>
 * Exit codes: 0 = nothing new, 1 = something is silenced, 2 = usage error, failed git command or unparseable XML.
 *
 * What is silenced is compared as a multiset of statements over all files, so moving or renaming is not new. When a
 * statement is there several times, the reported line may be the one of an older copy.
 *
 * tests/ is not read at all, its psalm.xml included: a fixture may suppress on purpose, and its config is part of the
 * test.
 */

function fail(string $message): never
{
    fwrite(STDERR, "silence-check: {$message}\n");
    exit(2);
}

function git(string ...$arguments): string
{
    $process = proc_open(['git', ...$arguments], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    $output = $process === false ? '' : (string) stream_get_contents($pipes[1]);
    if ($process === false || proc_close($process) !== 0) {
        fail('git ' . implode(' ', $arguments) . ' failed');
    }

    return $output;
}

/** @return list<array{string, int}> what is silenced, and on which line */
function phpSilences(string $code, bool $isStub): array
{
    // In a stub, the other tags say how the Drupal API works; they are no answer to a report, and the gate has no
    // exceptions. A suppression is one everywhere.
    $tags = $isStub ? 'suppress' : 'suppress|ignore-nullable-return|ignore-falsable-return|taint-escape';
    $silences = [];
    // Psalm reads annotations from doc comments only, and only a tag at the start of a line of one.
    foreach (PhpToken::tokenize($code) as $token) {
        if (!$token->is(T_DOC_COMMENT)) {
            continue;
        }

        preg_match_all("~(?:\A/\*\*|^[ \t]*\*?)\s*@psalm-({$tags})(?![\w\\\\:-])~m", $token->text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
        foreach ($matches as [[$match, $offset], [$tag]]) {
            $end = $offset + strlen($match);
            $rest = substr($token->text, $end);
            $line = $token->line + substr_count($token->text, "\n", 0, $end);
            if ($tag === 'suppress') {
                // One statement per issue, as DocComment::parseSuppressList() reads the list, so narrowing is not new.
                preg_match('/^\s+([\w-]+(?:\s*,\s*[\w-]+)*)/', $rest, $list);
                foreach (isset($list[1]) ? explode(',', $list[1]) : [] as $issue) {
                    $silences[] = ['@psalm-suppress ' . trim($issue), $line];
                }
            } elseif ($tag === 'taint-escape') {
                preg_match('~^[ \t]*(\([^\r\n]*|[^\s*]*)~', $rest, $kind);
                $silences[] = [rtrim('@psalm-taint-escape ' . preg_replace('~\s*\*/.*~', '', $kind[1])), $line];
            } else {
                $silences[] = ["@psalm-{$tag}", $line];
            }
        }
    }

    return $silences;
}

/** @return list<array{string, int}>|null null when the XML cannot be parsed */
function xmlSilences(string $xml): ?array
{
    $document = new DOMDocument();
    if ($xml === '' || !$document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
        return null;
    }

    $xpath = new DOMXPath($document);
    $root = $document->documentElement;
    $silences = [];
    $add = static function (string $what, DOMNode $node) use (&$silences): void {
        $silences[] = [(string) preg_replace('/\s+/', ' ', $what), $node->getLineNo()];
    };

    if ($root->localName === 'files') {
        foreach ($xpath->query('/*/*[local-name()="file"]/*/*[local-name()="code"]') as $code) {
            $add("baseline entry of {$code->parentNode->localName}: " . trim($code->textContent), $code);
        }
    }

    if ($root->localName !== 'psalm') {
        return $silences;
    }

    foreach ($xpath->query('/*/*[local-name()="issueHandlers"]/*') as $handler) {
        $issue = $handler->localName === 'PluginIssue' ? "PluginIssue {$handler->getAttribute('name')}" : $handler->localName;
        if (in_array($handler->getAttribute('errorLevel'), ['info', 'suppress'], true)) {
            $add("{$issue}: errorLevel=\"{$handler->getAttribute('errorLevel')}\"", $handler);
        }

        foreach ($xpath->query('*[local-name()="errorLevel"][@type="info" or @type="suppress"]', $handler) as $level) {
            $targets = $xpath->query('*[@name]', $level);
            if ($targets->length === 0) {
                $add("{$issue}: {$level->getAttribute('type')}", $level);
            }

            foreach ($targets as $target) {
                $add("{$issue}: {$level->getAttribute('type')} for {$target->localName} {$target->getAttribute('name')}", $target);
            }
        }
    }

    foreach ($xpath->query('//*[local-name()="ignoreFiles"]/*[@name]') as $ignored) {
        $add("ignoreFiles of {$ignored->parentNode->parentNode->localName}: {$ignored->getAttribute('name')}", $ignored);
    }

    // One statement per step above the strictest level, so only raising it is new. Psalm's default is 2.
    $level = (int) ($root->getAttribute('errorLevel') ?: 2);
    for ($step = min(8, $level); $step > 1; $step--) {
        $add("errorLevel {$step} or higher", $root);
    }

    // Psalm's defaults. Mixed issues are reported unasked at levels 1 and 2 only.
    $defaults = [
        'findUnusedCode' => 'true',
        'findUnusedPsalmSuppress' => 'false',
        'reportMixedIssues' => $level < 3 ? 'true' : 'false',
        'runTaintAnalysis' => 'true',
    ];
    foreach ($defaults as $attribute => $default) {
        $value = $root->hasAttribute($attribute) ? $root->getAttribute($attribute) : $default;
        if (!in_array($value, ['true', '1'], true)) {
            $add("{$attribute} is off", $root);
        }
    }

    if ($root->hasAttribute('errorBaseline')) {
        $add('errorBaseline is set', $root);
    }

    $sources = $xpath->query('/*/*[local-name()="projectFiles"]/*[local-name()="directory"]');
    foreach ($sources as $source) {
        if (in_array(preg_replace('~^\./|/+$~', '', $source->getAttribute('name')), ['src', '.'], true)) {
            return $silences;
        }
    }

    $add('src is not in projectFiles', $root);

    return $silences;
}

/**
 * @param list<string> $files
 * @return list<array{what: string, file: string, line: int}>
 */
function silences(string $ref, array $files): array
{
    $silences = [];
    foreach ($files as $file) {
        $isXml = str_ends_with($file, '.xml') || str_ends_with($file, '.xml.dist');
        if (str_starts_with($file, 'tests/') || (!$isXml && !str_ends_with($file, '.php') && !str_ends_with($file, '.phpstub'))) {
            continue;
        }

        $contents = git('show', "{$ref}:{$file}");
        $found = $isXml ? xmlSilences($contents) : phpSilences($contents, str_starts_with($file, 'stubs/'));
        // A broken file at the base is no reason to fail the change that may well repair it.
        if ($found === null && $ref === 'HEAD') {
            fail("cannot parse {$file}");
        }

        foreach ($found ?? [] as [$what, $line]) {
            $silences[] = ['what' => $what, 'file' => $file, 'line' => $line];
        }
    }

    return $silences;
}

if ($argc !== 2) {
    fail('usage: php bin/ci/silence-check.php <base-ref>');
}

$base = trim(git('merge-base', $argv[1], 'HEAD'));
// A lowercase filter excludes: each side reads only the files it has.
$changed = static fn(string $filter): array => array_values(array_filter(
    explode("\0", git('diff', '--name-only', '-z', '--no-renames', "--diff-filter={$filter}", $base, 'HEAD')),
    static fn(string $file): bool => $file !== '',
));

$known = array_count_values(array_column(silences($base, $changed('a')), 'what'));
$new = [];
foreach (silences('HEAD', $changed('d')) as $silence) {
    if (($known[$silence['what']] ?? 0) > 0) {
        $known[$silence['what']]--;
    } else {
        $new[] = $silence;
    }
}

if ($new === []) {
    echo "Silence check: nothing new is silenced.\n";
    exit(0);
}

$inActions = getenv('GITHUB_ACTIONS') === 'true';
foreach ($new as ['what' => $what, 'file' => $file, 'line' => $line]) {
    $message = "{$file}:{$line}: {$what}";
    // The names come from the pull request: they must neither break the line nor start a workflow command.
    $plain = (string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $message);
    echo str_starts_with(ltrim($plain), '::') ? "./{$plain}" : $plain, "\n";
    if ($inActions) {
        $data = ['%' => '%25', "\r" => '%0D', "\n" => '%0A'];
        printf(
            "::error file=%s,line=%d,title=Silenced%%2C not fixed::%s\n",
            strtr($file, $data + [':' => '%3A', ',' => '%2C']),
            $line,
            strtr($message, $data),
        );
    }
}

echo "Fix the cause instead of silencing it (see AGENTS.md).\n";
exit(1);
