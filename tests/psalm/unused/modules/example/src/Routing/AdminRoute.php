<?php

declare(strict_types=1);

namespace Drupal\example\Routing;

use Symfony\Component\Routing\Attribute\Route;

#[\Attribute(\Attribute::TARGET_METHOD)]
final class AdminRoute extends Route
{
}
