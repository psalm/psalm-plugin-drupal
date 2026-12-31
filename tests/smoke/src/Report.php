<?php

declare(strict_types=1);

namespace Drupal\smoke;

final class Report
{
    /** @return array{'#plain_text': string} */
    public function build(string $type): array
    {
        $service = \Drupal::service('smoke.report');
        /** @psalm-check-type-exact $service = \Drupal\smoke\Report */
        $storage = \Drupal::entityTypeManager()->getStorage('node');
        /** @psalm-check-type-exact $storage = \Drupal\node\NodeStorage<\Drupal\node\Entity\Node> */
        $node = $storage->load(1);
        /** @psalm-check-type-exact $node = \Drupal\node\Entity\Node|null */
        \Drupal::database()->query("SELECT nid FROM {node} WHERE type = '$type'");

        return ['#plain_text' => $service::class . (string) $node?->label()];
    }
}
