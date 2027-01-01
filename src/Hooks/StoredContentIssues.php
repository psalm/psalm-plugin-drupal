<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Stmt\Echo_;
use PhpParser\NodeFinder;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\DocComment;
use Psalm\DrupalPlugin\Issues\TaintedStoredHtml;
use Psalm\Issue\TaintedHtml;
use Psalm\Issue\TaintedInput;
use Psalm\IssueBuffer;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;

/**
 * Stored text gets an issue type of its own, as a baseline and psalm.xml only know types.
 *
 * Psalm chooses the type by the kind of taint. A kind of the plugin's own would need each escape of HTML in Psalm, in
 * the stubs and in the hooks to name it too.
 */
final class StoredContentIssues implements BeforeAddIssueInterface
{
    private const TYPE = 'TaintedStoredHtml';

    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        if (!$issue instanceof TaintedInput || ($issue->journey[0]['label'] ?? '') !== StoredContentTaints::SOURCE) {
            return null;
        }

        // Decoding entities gives input all its taints back, so the flow can also have another type
        if ($issue instanceof TaintedHtml) {
            // The trace starts where the code reads the text, after the steps of the delay
            $last = \array_search(StoredContentTaints::LAST_STEP, \array_column($issue->journey, 'label'), true);
            $text = \explode(StoredContentTaints::LAST_STEP . ' -> ', $issue->journey_text, 2);
            IssueBuffer::maybeAdd(
                new TaintedStoredHtml(
                    'Detected stored text in HTML without an escape',
                    $issue->code_location,
                    \array_slice($issue->journey, (int) $last + 1),
                    $text[1] ?? $text[0],
                ),
                self::getSuppressed($event->getCodebase(), $issue->code_location),
            );
        }

        return false;
    }

    /**
     * The event does not have the `@psalm-suppress` tags around the issue
     *
     * @return array<int, string> by the offset in the file, for Psalm to know which are used
     */
    private static function getSuppressed(Codebase $codebase, CodeLocation $location): array
    {
        if (!\str_contains($codebase->getFileContents($location->file_path), self::TYPE)) {
            return [];
        }

        $suppressed = [];
        $around = (new NodeFinder())->find(
            $codebase->getStatementsForFile($location->file_path),
            static fn(Node $node): bool => $node->getStartFilePos() <= $location->raw_file_start
                && $node->getEndFilePos() >= $location->raw_file_start,
        );
        foreach ($around as $node) {
            // Psalm counts a comment before an echoed expression for the whole statement
            $nodes = $node instanceof Echo_ ? [$node, ...\array_values($node->exprs)] : [$node];
            foreach (\array_merge(...\array_map(static fn(Node $node): array => $node->getComments(), $nodes)) as $comment) {
                $tags = $comment instanceof Doc ? DocComment::parsePreservingLength($comment, true)->tags : [];
                foreach ($tags['psalm-suppress'] ?? [] as $offset => $list) {
                    foreach (\array_keys(DocComment::parseSuppressList($list), self::TYPE, true) as $start) {
                        $suppressed[$offset + $start] = self::TYPE;
                    }
                }
            }
        }

        return $suppressed;
    }
}
