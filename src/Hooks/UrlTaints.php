<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\MatchArm;
use Psalm\Codebase;
use Psalm\CodeLocation;
use Psalm\Plugin\EventHandler\AfterMethodCallAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AfterMethodCallAnalysisEvent;
use Psalm\StatementsSource;
use Psalm\Type\TaintKind;

/**
 * A URL made of a URI redirects to where the URI says, unless its scheme keeps it on the site: `'base:' . $path`.
 * A stub cannot tell them apart.
 */
final class UrlTaints implements AfterMethodCallAnalysisInterface
{
    private const METHODS = [
        'drupal\core\url::fromuri' => true,
        'drupal\core\utility\unroutedurlassembler::assemble' => true,
        'drupal\core\utility\unroutedurlassemblerinterface::assemble' => true,
    ];

    private const ON_SITE = '/^(?:base|internal|entity|route):/i';

    #[\Override]
    public static function afterMethodCallAnalysis(AfterMethodCallAnalysisEvent $event): void
    {
        $method = $event->getDeclaringMethodId();
        $call = $event->getExpr();
        $codebase = $event->getCodebase();
        $source = $event->getStatementsSource();
        if (!isset(self::METHODS[\strtolower($method)])
            || $call->isFirstClassCallable()
            || !$codebase->tracksTaintFlow($source)
        ) {
            return;
        }

        foreach ($call->getArgs() as $index => $arg) {
            if ($arg->name === null ? $index === 0 : $arg->name->name === 'uri') {
                if (self::staysOnSite($codebase, $source, $arg->value)) {
                    return;
                }

                break;
            }
        }

        // The nodes of this call only, as the stubs have @psalm-taint-specialize. Not set on the return type of the
        // event: Psalm drops the taint nodes of that for a static call.
        $location = new CodeLocation($source, $call instanceof StaticCall ? $call : $call->name);
        $uri = $codebase->getTaintArgumentNode($source, $method, 0, $location);
        $url = $codebase->getTaintReturnNode($source, $method, $location);
        if ($uri !== null && $url !== null) {
            $codebase->addTaintPath($source, $uri, $url, '=', 0, ~TaintKind::INPUT_REDIRECT);
        }
    }

    private static function staysOnSite(Codebase $codebase, StatementsSource $source, Expr $uri): bool
    {
        // Psalm knows no start of a conditional: each value it can give needs its own
        $values = match (true) {
            $uri instanceof Ternary => [$uri->if ?? $uri->cond, $uri->else],
            $uri instanceof Coalesce => [$uri->left, $uri->right],
            $uri instanceof Match_ => \array_map(static fn(MatchArm $arm): Expr => $arm->body, $uri->arms),
            $uri instanceof Throw_ => [],
            default => null,
        };
        if ($values === null) {
            // The literals it can be, else the start shared by all the assignments reaching it
            $starts = \array_column($codebase->getTaintStoreNames($source, $uri), 1);

            return \preg_grep(self::ON_SITE, $starts, \PREG_GREP_INVERT) === [];
        }

        foreach ($values as $value) {
            if (!self::staysOnSite($codebase, $source, $value)) {
                return false;
            }
        }

        return true;
    }
}
