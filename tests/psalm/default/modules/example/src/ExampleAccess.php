<?php

declare(strict_types=1);

namespace Drupal\example;

use Drupal\Core\Entity\EntityAccessControlHandler;

/** Only the annotation of Example names this class */
class ExampleAccess extends EntityAccessControlHandler {}
