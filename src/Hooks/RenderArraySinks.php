<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use Override;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Scalar\String_;
use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterExpressionAnalysisEvent;
use Psalm\Type\TaintKind;

use function str_starts_with;

/**
 * The keys of a render array that run what they are given.
 *
 * `#markup`, `#prefix` and `#suffix` are no sinks: Drupal\Core\Render\Renderer passes them through Xss::filterAdmin(),
 * unless they are a MarkupInterface, and creating that object from a string is the sink (see stubs/Markup.phpstub).
 */
final class RenderArraySinks implements AfterExpressionAnalysisInterface
{
    private const CALLBACKS = [
        '#access_callback' => true,
        '#element_validate' => true,
        '#lazy_builder' => true,
        '#post_render' => true,
        '#pre_render' => true,
        '#process' => true,
        '#submit' => true,
        '#validate' => true,
        '#value_callback' => true,
    ];

    #[Override]
    public static function afterExpressionAnalysis(AfterExpressionAnalysisEvent $event): ?bool
    {
        $array = $event->getExpr();
        if (!$array instanceof Array_) {
            return null;
        }

        $values = [];
        foreach ($array->items as $item) {
            if ($item->key instanceof String_ && str_starts_with($item->key->value, '#')) {
                $values[$item->key->value] = $item->value;
            }
        }

        if ($values === [] || !$event->getCodebase()->tracksTaintFlow($event->getStatementsSource())) {
            return null;
        }

        $type = $values['#type'] ?? null;
        if (isset($values['#template']) && $type instanceof String_ && $type->value === 'inline_template') {
            self::addSink($event, '#template', $values['#template'], TaintKind::INPUT_EVAL);
        }

        foreach ($values as $key => $value) {
            if (isset(self::CALLBACKS[$key])) {
                self::addSink($event, $key, $value, TaintKind::INPUT_CALLABLE);
            }
        }

        return null;
    }

    private static function addSink(AfterExpressionAnalysisEvent $event, string $key, Expr $value, int $taints): void
    {
        $source = $event->getStatementsSource();
        $nodes = $source->getNodeTypeProvider()->getType($value)->parent_nodes ?? [];
        if ($nodes === []) {
            return;
        }

        $codebase = $event->getCodebase();
        $sink = $codebase->addTaintSink('drupal:' . $key, new CodeLocation($source, $value), $taints);
        if ($sink === null) {
            return;
        }

        foreach ($nodes as $node) {
            $codebase->addTaintPath($source, $node, $sink);
        }
    }
}
