<?php // Known wrong reports about the id of an entity, so that a change of them is visible

declare(strict_types=1);

namespace EntityStateLimitations;

use Drupal\node\Entity\NodeType;
use Drupal\node\NodeInterface;

/** The code is correct and the report is wrong: set() took the id away after the check */
function savedCheck(NodeInterface $node): bool
{
    $new = $node->isNew();
    $node->set('nid', null);

    return !$new && $node->id() === null; // error: DocblockTypeContradiction
}

/** The code is correct and the report is wrong: ConfigEntityBase::isNew() looks only at the flag that create() sets */
function madeWithNew(): bool
{
    $type = new NodeType([], 'node_type');

    return !$type->isNew() && $type->id() === null; // error: DocblockTypeContradiction
}
