# Rules

- Fix the root cause and name the layer that owns the bug: a wrong PHP type or a Psalm bug belongs in [vimeo/psalm](https://github.com/vimeo/psalm), a wrong docblock in the library. No `@psalm-suppress`, baseline or special case to get `composer check` green.
- Tag a workaround for an upstream bug: `@todo-by <issue URL>` for a GitHub issue. `todo-by` cannot check a drupal.org issue, so tag a date to check again (`@todo-by 2027-06-01`) and put the URL in the comment beside it. CI fails when a tag comes due.
- No new false positives: an unsure hook reports nothing, an unsure type provider returns `null`.
- A stub before a hook. Read the [traps](https://github.com/psalm/psalm-plugin-skeleton#traps) before you write either.
- A fixture fails without the change: see it fail once.
- Run `composer check` before you finish and `composer cs` before you push. After a push, run `git pull --ff-only` before new changes, as CI may commit a style fix.

## Pull requests

- The title is a Conventional Commits header, as release notes are built from titles: `fix(properties): know the properties set after the constructor`. Lowercase, no issue number, no final period.
- The description shows any code or command example in compact blocks under **Before** and **After**, with enough context to read it and only the changed lines in **After**. Results are actual, from a regression fixture or check where applicable. Invent no example for docs-only or infrastructure work.
- A material design decision by the author, the session or a reviewer goes under `## Design decisions`, with what was chosen and why. Omit the section otherwise.
