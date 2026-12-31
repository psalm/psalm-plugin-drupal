<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use Psalm\Codebase;
use Psalm\Issue\ImplicitToStringCast;
use Psalm\Plugin\EventHandler\AfterFileAnalysisInterface;
use Psalm\Plugin\EventHandler\BeforeAddIssueInterface;
use Psalm\Plugin\EventHandler\BeforeExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterFileAnalysisEvent;
use Psalm\Plugin\EventHandler\Event\BeforeAddIssueEvent;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\Atomic\Scalar;
use Psalm\Type\Atomic\TNamedObject;
use Psalm\Type\Atomic\TNull;
use Psalm\Type\Union;

final class MarkupConcatenation implements
    AfterFileAnalysisInterface,
    BeforeAddIssueInterface,
    BeforeExpressionAnalysisInterface
{
    /** @var array<string, array{Expr, StatementsSource}> */
    private static array $operands = [];

    private static ?Union $markup = null;

    #[\Override]
    public static function beforeExpressionAnalysis(BeforeExpressionAnalysisEvent $event): ?bool
    {
        $concat = $event->getExpr();
        // Psalm reports this issue outside concatenations too, and analyzes `.=` as a Concat.
        if ($concat instanceof Concat) {
            $source = $event->getStatementsSource();
            $file = $source->getFilePath();
            foreach ([$concat->left, $concat->right] as $operand) {
                self::$operands[self::key($file, $operand->getStartFilePos(), $operand->getEndFilePos())] = [$operand, $source];
            }
        }

        return null;
    }

    #[\Override]
    public static function beforeAddIssue(BeforeAddIssueEvent $event): ?bool
    {
        $issue = $event->getIssue();
        if (!$issue instanceof ImplicitToStringCast) {
            return null;
        }

        $location = $issue->code_location;
        $key = self::key($location->file_path, $location->raw_file_start, $location->raw_file_end);
        if (!isset(self::$operands[$key])) {
            return null;
        }

        [$operand, $source] = self::$operands[$key];
        $type = $source->getNodeTypeProvider()->getType($operand);

        return $type !== null && self::isMarkup($event->getCodebase(), $type) ? false : null;
    }

    #[\Override]
    public static function afterAnalyzeFile(AfterFileAnalysisEvent $event): void
    {
        $source = $event->getStatementsSource();
        // A nested include can finish before the concatenation that uses it.
        if ($source->getFilePath() === $source->getRootFilePath()) {
            self::$operands = [];
        }
    }

    /** Psalm reports the whole union, not the class it converts. */
    private static function isMarkup(Codebase $codebase, Union $type): bool
    {
        $markup = self::$markup ??= new Union([new TNamedObject('Drupal\Component\Render\MarkupInterface')]);
        $has_markup = false;
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof Scalar || $atomic instanceof TNull) {
                continue;
            }

            if (!$codebase->isTypeContainedByType(new Union([$atomic]), $markup)) {
                return false;
            }

            $has_markup = true;
        }

        return $has_markup;
    }

    private static function key(string $file, int $start, int $end): string
    {
        return $file . ':' . $start . '-' . $end;
    }
}
