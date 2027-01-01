<?php // Without storedContentIsInput in psalm.xml, stored text is not reported

declare(strict_types=1);

namespace Drupal\example\StoredContentIsNoInput;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Render\Markup;
use Drupal\node\Entity\Node;
use Drupal\taxonomy\TermInterface;

function stored(Node $node, TermInterface $term, ContentEntityInterface $entity): void
{
    Markup::create($node->get('title')->value);
    Markup::create($node->title->value);
    Markup::create($term->get('description')->getString());
    /** @var array<array{value: string}> $descriptions */
    $descriptions = $term->get('description')->getValue();
    Markup::create($descriptions[0]['value']);
    Markup::create($term->getName());
    Markup::create($entity->label());
}
