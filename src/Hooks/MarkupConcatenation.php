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
use Psalm\Type\Atomic\TTemplateParam;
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

    /** Whether every object in the type is markup: Psalm reports the whole union, not the class it converts. */
    private static function isMarkup(Codebase $codebase, Union $type): bool
    {
        $markup = self::$markup ??= new Union([new TNamedObject('Drupal\Component\Render\MarkupInterface')]);
        foreach ($type->getAtomicTypes() as $atomic) {
            if ($atomic instanceof Scalar || $atomic instanceof TNull) {
                continue;
            }

            // Psalm may call a template contained if only one type of its bound is, so each type is checked.
            if ($atomic instanceof TTemplateParam) {
                foreach ($atomic->extra_types as $extra_type) {
                    if (self::isMarkup($codebase, new Union([$extra_type]))) {
                        continue 2;
                    }
                }

                if (!self::isMarkup($codebase, $atomic->as)) {
                    return false;
                }
            } elseif (!$codebase->isTypeContainedByType(new Union([$atomic]), $markup)) {
                return false;
            }
        }

        return true;
    }

    private static function key(string $file, int $start, int $end): string
    {
        return $file . ':' . $start . '-' . $end;
    }
}
