<?php

declare(strict_types=1);

namespace Psalm\DrupalPlugin\Hooks;

use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\InterpolatedStringPart;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use Psalm\Plugin\EventHandler\BeforeExpressionAnalysisInterface;
use Psalm\Plugin\EventHandler\Event\AddRemoveTaintsEvent;
use Psalm\Plugin\EventHandler\Event\BeforeExpressionAnalysisEvent;
use Psalm\Plugin\EventHandler\RemoveTaintsInterface;
use Psalm\Type\TaintKind;

/**
 * The content of a response is no HTML if the same call gives it a type that no browser shows as HTML, or makes the
 * browser save it. A conditional `@psalm-taint-sink` cannot do this: it cannot ignore the case of a header name or
 * allow a parameter of a type, it takes both branches for what it does not know, and it misses an object with
 * `__toString()`.
 */
final class ResponseContentTypes implements BeforeExpressionAnalysisInterface, RemoveTaintsInterface
{
    private const CONSTRUCTOR = 'symfony\component\httpfoundation\response::__construct';
    private const NO_HTML = 'drupalNoHtml';
    /** A comma starts another type, unless it is in a quoted parameter, where a backslash escapes a quote */
    private const TYPES = '~^(?:text/(?:plain|csv|css)|application/(?:json|pdf))\s*(?:;(?:[^",]|"(?:[^"\\\\]|\\\\.)*")*)?$~iD';

    #[\Override]
    public static function beforeExpressionAnalysis(BeforeExpressionAnalysisEvent $event): ?bool
    {
        $new = $event->getExpr();
        if (!$new instanceof New_ || !$new->class instanceof Name) {
            return null;
        }

        $arguments = [];
        foreach ($new->getArgs() as $position => $argument) {
            // What follows an unpacked argument has no known position
            if ($argument->unpack) {
                return null;
            }

            $arguments[$argument->name->name ?? $position] = $argument->value;
        }

        $content = $arguments['content'] ?? $arguments[0] ?? null;
        $headers = $arguments['headers'] ?? $arguments[2] ?? null;
        /** @var string $class */
        $class = $new->class->getAttribute('resolvedName');
        $codebase = $event->getCodebase();
        if ($content !== null
            && $headers instanceof Array_
            && self::isNoDocument($headers)
            && $codebase->classExists($class)
            // The arguments of another constructor can mean something else
            && \strtolower((string) $codebase->getDeclaringMethodId($class . '::__construct')) === self::CONSTRUCTOR
        ) {
            // Psalm copies the attributes of `.=` to the concatenation that it analyzes for it, which is not the content
            $content->setAttribute(self::NO_HTML, \spl_object_id($content));
        }

        return null;
    }

    #[\Override]
    public static function removeTaints(AddRemoveTaintsEvent $event): int
    {
        $expr = $event->getExpr();

        return $expr->getAttribute(self::NO_HTML) === \spl_object_id($expr) ? TaintKind::INPUT_HTML : 0;
    }

    private static function isNoDocument(Array_ $headers): bool
    {
        $safe = [];
        foreach ($headers->items as $item) {
            if (!$item->key instanceof String_) {
                return false; // It can be a second value of one of the headers
            }

            $value = $item->value;
            if ($value instanceof Array_ && \count($value->items) === 1) {
                $value = $value->items[0]->value;
            }

            // HeaderBag compares names like this, and the last value wins. PHP keeps the place of a repeated key, so
            // the last value in the code may not be it: each one has to be safe. HeaderBag sends the name as written,
            // and no browser reads it with an underscore
            $name = \strtr(\strtolower($item->key->value), '_', '-');
            $safe[$name] = ($safe[$name] ?? true) && !\str_contains($item->key->value, '_') && match ($name) {
                'content-type' => $value instanceof String_ && \preg_match(self::TYPES, $value->value) === 1,
                'content-disposition' => self::isAttachment($value),
                default => false,
            };
        }

        return \in_array(true, $safe, true);
    }

    /** What follows `attachment;` does not change that the browser saves the response, so it may be unknown */
    private static function isAttachment(Expr $value): bool
    {
        $start = $value;
        while ($start instanceof Concat || $start instanceof InterpolatedString) {
            $start = $start instanceof Concat ? $start->left : $start->parts[0];
        }

        return ($start instanceof String_ || $start instanceof InterpolatedStringPart)
            && \preg_match($start === $value ? '~^attachment\s*(?:;|$)~iD' : '~^attachment\s*;~i', $start->value) === 1;
    }
}
