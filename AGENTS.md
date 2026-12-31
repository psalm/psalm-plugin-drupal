# Rules

- Fix the root cause, not the symptom. Name the layer that owns the bug: a wrong type of PHP or a bug of Psalm belongs in [vimeo/psalm](https://github.com/vimeo/psalm), a wrong docblock in the library. No `@psalm-suppress`, no baseline and no special case to get `composer check` green.
- A workaround for an upstream bug has a `@todo-by` tag, and CI fails when it comes due. For a GitHub issue the tag has the URL: `@todo-by <issue URL>`. For a drupal.org issue, which `todo-by` cannot check, the tag has a date to check again (`@todo-by 2027-06-01`) and the URL goes in the comment next to it.
- No new false positives. A hook that is not sure reports nothing, a type provider returns `null`.
- A stub before a hook.
- A fixture fails without the change: see it fail once.
- Run `composer check` before you finish.
- Run `composer cs` before you push. CI may commit a style fix to the branch, so run `git pull --ff-only` after a push and before new changes.
- The PR title is a Conventional Commits header, as release notes are built from the titles: `fix(properties): know the properties set after the constructor`. Lowercase, no issue number, no final period.

Read the [traps](https://github.com/psalm/psalm-plugin-skeleton#traps) before you write a stub or a hook.
