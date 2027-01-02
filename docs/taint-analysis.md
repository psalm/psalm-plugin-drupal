# Taint analysis

[Psalm tracks user input](https://psalm.dev/docs/security_analysis/) through the code. This page lists what counts as input in Drupal, where Psalm reports it and [what it can miss](limitations.md#taint-analysis).

## User input

| Input | Not input |
|---|---|
| query string, POST data, cookies and body of the request | route attributes |
| headers of the request | headers of a response |
| parameters of a path, as arguments of controllers, title callbacks, forms and access callbacks | parameters converted to an object |
| values of forms | forms that configure the site |
| names and types of uploaded files | configuration |
| [stored text](#stored-text), only with an option | |

A form configures the site if it extends `ConfigFormBase`, belongs to a plugin or to a configuration entity, or if all of its routes ask for a permission with `restrict access: true`. The routes of the forms that extend it count too. The Drupal security team does not treat what such a permission allows as a vulnerability.

## Stored text

Drupal stores text as a person typed it, and escapes it on output. With the option [`storedContentIsInput`](configuration.md#stored-text), Psalm reports stored text that reaches HTML without an escape as [`TaintedStoredHtml`](issues/TaintedStoredHtml.md). Without the option, Psalm does not report it. This does not mean that the text is safe.

| Stored text | Not stored text |
|---|---|
| properties of field items that hold text, such as `value`, `summary`, `title`, `alt` and `uri` | numbers, dates, references, `processed`, `format`, `langcode` |
| `getString()` and `getValue()` of these items and of their lists | fields with allowed values, names of users, machine names, MIME types, email addresses, passwords and UUIDs |
| `label()` of a content entity | `label()` of a configuration entity, and configuration values |
| `getTitle()` of a node | `getAccountName()` and `getEmail()` of an account |
| `getTitle()` and `getDescription()` of a menu link | `getMimeType()` of a file |
| `getName()` and `getDescription()` of a term, `getName()` of a media item | |
| `getSubject()`, `getAuthorName()` and `getHomepage()` of a comment | |
| `getFilename()` and `getFileUri()` of a file | |
| `getDisplayName()` of an account, but not of `AnonymousUserSession`, `getAlias()` of a path alias, `getRevisionLogMessage()` | |

Psalm must know the type: an `EntityInterface` can also be configuration, so its `label()` does not count. The same is true for other wide types, such as `getString()` of a `FieldItemInterface`. If a variable can have several types, each of them, apart from `null` and `false`, must have stored text for the call to count by itself. If a class of the project overrides one of these methods, Psalm looks at what that method returns. Then a call on a wide type or on several types also counts, if the override returns stored text.

Where the input of a request and stored text reach the same place, Psalm reports the input of the request, as `TaintedHtml`. The stored text can show up once that is fixed. This has [a limit](limitations.md#taint-analysis): the input must not take a very long way through the code.

Stored text is only followed into HTML, not into SQL, file names or other [dangerous places](#dangerous-places).

## Dangerous places

| Reported | Not reported |
|---|---|
| `Markup::create()`, `FormattableMarkup`, `Response` | `#markup`, `#prefix`, `#suffix`: the renderer filters them |
| the text of `t()` and `TranslatableMarkup`, and their `@`, `%` and `:` arguments in SQL | those arguments in HTML, unless `@` or `%` holds markup: core escapes them |
| `Connection::query()`, `prepareStatement()`, `queryTemporary()`, `where()`, `having()`, `addExpression()`, `expression()`, joins, `new UpsertUpdateExpression()` | placeholders and `condition()` |
| `#template` of an `inline_template` | its `#context` |
| `Response` with another type or without one | `JsonResponse`, and a `Response` whose constructor gets an attachment or the type `text/plain`, `text/csv`, `text/css`, `application/json` or `application/pdf` |
| `#pre_render`, `#lazy_builder` and other callbacks in a render array | |
| `TrustedRedirectResponse`, also through `Url::fromUri()` and `assemble()` (not for `base:` URIs) | `RedirectResponse`: Drupal keeps it on the site |
| `FileSystemInterface::delete()`, `deleteRecursive()`, `unlink()` | |
| names, and URLs in `href`, `xlink:href`, `src`, `action` and `formaction`, set on an `Attribute` with `[]` or `setAttribute()` | its other values: core escapes them |

## Report a vulnerability

Report a vulnerability in a module to the [Drupal Security Team](https://www.drupal.org/drupal-security-team/general-information), not in a public issue.
