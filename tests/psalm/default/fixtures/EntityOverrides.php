<?php // An entity class that declares a method itself keeps its type and its capabilities

declare(strict_types=1);

namespace EntityOverrides;

use Drupal\example\Entity\MaybeNumbered;
use Drupal\example\Entity\Numbered;
use Drupal\example\Entity\Printed;
use Drupal\example\Entity\Templated;

use function Psalm\Testing\assertType;

abstract class Renumbered extends Numbered {}

abstract class Reprinted extends Printed {}

/** @extends Templated<int> */
abstract class IntTemplated extends Templated {}

function narrower(Numbered $a, MaybeNumbered $b, Renumbered $c): void
{
    assertType('int', $a->isNew() ? 0 : $a->id());
    assertType('int', $b->isNew() ? 0 : $b->id());
    assertType('int', $c->isNew() ? 0 : $c->id());
}

/** @param Templated<int> $a */
function generic(Templated $a): int
{
    return $a->isNew() ? 0 : $a->id();
}

function bound(IntTemplated $a): int
{
    return $a->isNew() ? 0 : $a->id();
}

/** @psalm-pure */
function declared(Printed $a, Reprinted $b): array
{
    return [
        $a->id(), // error: ImpureMethodCall
        $b->id(), // error: ImpureMethodCall
    ];
}

/** @psalm-pure */
function unrelated(Numbered $entity): string
{
    return $entity->getKey(); // error: ImpureMethodCall
}
