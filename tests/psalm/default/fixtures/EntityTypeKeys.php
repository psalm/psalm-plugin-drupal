<?php // An entity type has the keys and link templates that it says it has

// psalm-tester: requires vimeo/psalm ^7.59

declare(strict_types=1);

namespace EntityTypeKeys;

use Drupal\Core\Entity\ContentEntityType;
use Drupal\Core\Entity\EntityTypeInterface;

use function Psalm\Testing\assertType;

function definitions(EntityTypeInterface $any, ContentEntityType $type, string $key): void
{
    if ($any->hasKey('bundle') && $any->hasLinkTemplate($key)) {
        assertType('string', $any->getKey('bundle'));
        assertType('false|string', $any->getKey('label'));
        assertType('string', $any->getLinkTemplate($key));
        $any->set('entity_keys', []);
        assertType('false|string', $any->getKey('bundle'));
    }

    assertType('string', $type->hasKey($key) ? $type->getKey($key) : '');

    if (!$any->hasKey($key)) {
        assertType('false|string', $any->getKey($key)); // '' is a key that does not count
    }
}
