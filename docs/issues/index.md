# Issues

These issues come from this plugin. By default, Psalm reports `DeprecatedService` as an error at [`errorLevel`](https://psalm.dev/docs/running_psalm/error_levels/) 1 and 2, and as information above that. `TaintedStoredHtml` is an error at every level, and needs [an option](../configuration.md#stored-text).

| Issue | What is wrong |
| --- | --- |
| [`DeprecatedService`](DeprecatedService.md) | The service is deprecated, a later version can remove it. |
| [`TaintedStoredHtml`](TaintedStoredHtml.md) | Text that Drupal has stored reaches HTML without an escape. |

## Silence an issue

`@psalm-suppress` is for PHP. In a YAML file, name the file in `psalm.xml` with `<file name="..."/>` in place of `<directory>` below, or use a [baseline](https://psalm.dev/docs/running_psalm/dealing_with_code_issues/#using-a-baseline-file).

One call:

```php
/** @psalm-suppress DeprecatedService */
$sender = \Drupal::service('shop.sender');
```

A directory, in `psalm.xml`. The issues of this plugin need `<PluginIssue>`:

```xml
<issueHandlers>
    <PluginIssue name="DeprecatedService">
        <errorLevel type="suppress">
            <directory name="web/modules/custom/shop_legacy"/>
        </errorLevel>
    </PluginIssue>
</issueHandlers>
```

The whole project:

```xml
<issueHandlers>
    <PluginIssue name="DeprecatedService" errorLevel="suppress"/>
</issueHandlers>
```
