<?php

declare(strict_types=1);

namespace Drupal\example;

use Drupal\Core\Entity\Sql\SqlContentEntityStorage;

class OwnStorage extends SqlContentEntityStorage
{
    /**
     * {@inheritdoc}
     */
    public function getQuery($conjunction = 'AND')
    {
        return parent::getQuery($conjunction)->count();
    }
}
