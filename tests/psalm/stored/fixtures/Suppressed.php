<?php // @psalm-suppress knows the type of stored text

declare(strict_types=1);

namespace Drupal\example\Suppressed;

use Drupal\Component\Utility\Html;
use Drupal\Core\Render\Markup;
use Drupal\node\NodeInterface;

function statement(NodeInterface $node): void
{
    /** @psalm-suppress TaintedStoredHtml */
    Markup::create($node->label());

    // error: UnusedPsalmSuppress
    /** @psalm-suppress TaintedHtml, TaintedStoredHtml with a reason */
    Markup::create($node->label());
}

/** @psalm-suppress TaintedStoredHtml */
function whole_function(NodeInterface $node): void
{
    Markup::create($node->label());
}

function echoed(NodeInterface $node): void
{
    echo /** @psalm-suppress TaintedStoredHtml */ $node->label();
    echo '<b>', /** @psalm-suppress TaintedStoredHtml */ $node->label(), '</b>', $node->label();
}

function unused(NodeInterface $node): void
{
    /** @psalm-suppress TaintedStoredHtml */ // error: UnusedPsalmSuppress
    Markup::create(Html::escape((string) $node->label()));
}

function other_type(NodeInterface $node): void
{
    // error: TaintedStoredHtml, UnusedPsalmSuppress
    /** @psalm-suppress TaintedHtml */
    Markup::create($node->label());
}
