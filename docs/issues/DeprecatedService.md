# DeprecatedService

A `*.services.yml` file marks the service, or the alias, that your code asks for with `deprecated`. It still works, but a later version of the module or of core can remove it, and then the call fails. Until then, Drupal only triggers a deprecation notice.

Psalm also reports an alias of a deprecated service. Drupal 11.3 does not warn about such an alias yet.

## Example

The module `shop` has this in `shop.services.yml`:

```yaml
services:
  shop.mailer:
    class: Drupal\shop\Mailer
  shop.sender:
    class: Drupal\shop\Mailer
    deprecated: 'The "%service_id%" service is deprecated in shop:2.0.0 and is removed from shop:3.0.0. Use shop.mailer instead.'
```

The comment shows what Psalm prints:

```php
// DeprecatedService: The "shop.sender" service is deprecated in shop:2.0.0 and is removed from shop:3.0.0. Use shop.mailer instead.
$sender = \Drupal::service('shop.sender');
```

Psalm reports `$container->get('shop.sender')` too.

## How to fix

The message comes from the `*.services.yml` file, and usually names the replacement. Use it, and check that it has the methods that you call:

```php
$mailer = \Drupal::service('shop.mailer');
```

## When it is not a mistake

Your module also supports an older version of `shop` or of core, which has no replacement yet. Use the old service only there:

```php
if (\Drupal::hasService('shop.mailer')) {
    $mailer = \Drupal::service('shop.mailer');
} else {
    /** @psalm-suppress DeprecatedService */
    $mailer = \Drupal::service('shop.sender');
}
```

There are [more ways to silence an issue](index.md#silence-an-issue), for example for a whole directory.

## Limits

Psalm does not report:

- a deprecated service that a YAML file passes to another service, such as `arguments: ['@shop.sender']`
- an id that is not one literal string, such as `\Drupal::service($id)` with `string $id`
- `get()` of `Drupal\Core\DependencyInjection\ContainerBuilder`
