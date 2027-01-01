# TaintedStoredHtml

Text that Drupal has stored, such as the title of a node or the name of a file, reaches HTML without an escape. Drupal stores text as it was typed and escapes it on output. If your code skips the escape, a person who can edit the text can add HTML and scripts to the page.

Psalm reports this only with the option [`storedContentIsInput`](../configuration.md#stored-text). [Taint analysis](../taint-analysis.md#stored-text) lists what counts as stored text.

## Example

The comment shows what Psalm prints:

```php
function heading(NodeInterface $node): MarkupInterface|string
{
    // TaintedStoredHtml: Detected stored text in HTML without an escape
    return Markup::create('<h2>' . (string) $node->label() . '</h2>');
}
```

Below the message, Psalm shows the way of the text from the place that reads it.

## How to fix

Let Drupal escape the text. In a render array, `#plain_text` does:

```php
$build = ['#prefix' => '<h2>', '#plain_text' => $node->label(), '#suffix' => '</h2>'];
```

Where you need an object with markup, use a placeholder with `@`, or escape the text yourself:

```php
new FormattableMarkup('<h2>@title</h2>', ['@title' => $node->label()]);
Markup::create('<h2>' . Html::escape((string) $node->label()) . '</h2>');
```

For text with a text format, use `processed` in place of `value`: `$term->get('description')->processed`.

## Set the severity

The input of a request has the type `TaintedHtml`, so you can treat the two apart. This shows stored text as information, and keeps errors for the input of a request:

```xml
<issueHandlers>
    <PluginIssue name="TaintedStoredHtml" errorLevel="info"/>
</issueHandlers>
```

Use `suppress` in place of `info` to hide it. What else in `psalm.xml` counts for this type:

| In `psalm.xml` | Counts for `TaintedStoredHtml` |
| --- | --- |
| `<PluginIssue name="TaintedStoredHtml">` | yes, and for nothing else |
| `<TaintedHtml>` | no |
| `<TaintedInput>` with `info` or `suppress` | yes, as for all taint issues, even if `<PluginIssue>` says `error` |
| `errorLevel` of `<psalm>` | no, it is an error at every level |

In the code, use `@psalm-suppress TaintedStoredHtml` at the place that Psalm reports. `@psalm-suppress TaintedHtml` does not hide it.

## Use a baseline

A [baseline](https://psalm.dev/docs/running_psalm/dealing_with_code_issues/#using-a-baseline-file) has the type of each issue. An entry for `TaintedStoredHtml` does not hide a `TaintedHtml` in the same code, and the other way round.

`vendor/bin/psalm --set-baseline` writes all errors of the project. To keep only the stored text in it, remove the other elements from the file.

## Limits

[Limitations](../limitations.md#taint-analysis) lists the stored text that Psalm does not see.
