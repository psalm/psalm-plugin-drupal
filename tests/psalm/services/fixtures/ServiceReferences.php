<?php // Deprecated services in modules/shop/shop.services.yml are reported there, as in PHP

declare(strict_types=1);

\Drupal::service('shop.old'); // error: DeprecatedService "The "shop.old" service is deprecated."
\Drupal::service('shop.cart');
