# Taint analysis

[Psalm tracks user input](https://psalm.dev/docs/security_analysis/) through the code. This page lists what counts as input in Drupal, where Psalm reports it and [what it can miss](limitations.md#taint-analysis).

## User input

| Input | Not input |
|---|---|
| query string, POST data, cookies and body of the request | route attributes |
| headers of the request | headers of a response |
| parameters of a path, as arguments of controllers and forms | parameters converted to an object |
| values of forms | forms that configure the site |
| names and types of uploaded files | configuration and stored content |

A form configures the site if it extends `ConfigFormBase`, belongs to a plugin or to a configuration entity, or if all of its routes ask for a permission with `restrict access: true`. The routes of the forms that extend it count too. The Drupal security team does not treat what such a permission allows as a vulnerability.

## Dangerous places

| Reported | Not reported |
|---|---|
| `Markup::create()`, `FormattableMarkup`, `Response` | `#markup`, `#prefix`, `#suffix`: the renderer filters them |
| the text of `t()` and `TranslatableMarkup`, and their `@`, `%` and `:` arguments in SQL | those arguments in HTML, unless `@` or `%` holds markup: core escapes them |
| `Connection::query()`, `prepareStatement()`, `queryTemporary()`, `where()`, `having()`, `addExpression()`, `expression()`, joins, `new UpsertUpdateExpression()` | placeholders and `condition()` |
| `#template` of an `inline_template` | its `#context` |
| `Response` with another type or without one | `JsonResponse`, and a `Response` whose constructor gets an attachment or the type `text/plain`, `text/csv`, `text/css`, `application/json` or `application/pdf` |
| `#pre_render`, `#lazy_builder` and other callbacks in a render array | |
| `TrustedRedirectResponse`, also through `Url::fromUri()` and `assemble()` (not for `base:` URIs) | `RedirectResponse` that a controller returns: Drupal keeps it on the site |
| `RedirectResponse` that the code sends itself with `send()` or `sendHeaders()`, and a `SecuredRedirectResponse` whose `isSafe()` only returns `true` | the same, if the code checks the URL in a condition |
| `FileSystemInterface::delete()`, `deleteRecursive()`, `unlink()` | |
| names, and URLs in `href`, `xlink:href`, `src`, `action` and `formaction`, set on an `Attribute` with `[]` or `setAttribute()` | its other values: core escapes them |

## Report a vulnerability

Report a vulnerability in a module to the [Drupal Security Team](https://www.drupal.org/drupal-security-team/general-information), not in a public issue.
