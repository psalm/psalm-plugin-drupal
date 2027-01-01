# Contributing

This page is about work on the plugin: its checks, and how to compare its results on real Drupal projects.

## Development

```shell
composer install
composer cs      # fix the code style of the plugin
composer check   # composer.json, code style, dependencies, docs of the issues, types with Psalm, fixtures in tests/psalm, a run on one path, the values of an option
```

A nightly workflow also runs `composer check` against the development branches of Psalm and Drupal, and opens an issue when it fails, so that a break shows up before their release.

`bin/ci/install-smoke.sh 12` runs the installation steps of the [README](../../README.md#installation) in a fresh Drupal 12 project, and it takes the major version of Drupal as its argument.

## Ecosystem diff

[psalm/ecosystem-diff](https://github.com/psalm/ecosystem-diff) runs Psalm on real Drupal projects with the plugin before and after a change. A pull request that changes `src/`, `stubs/` or `composer.json` gets a comment with the difference. The run takes the projects of the group `default`, and the groups that `paths` in `tests/ecosystem/apps.yml` adds for the changed files. A member or collaborator of the repository can ask for more projects with a comment like `/ecosystem-diff full`, and `/ecosystem-diff help` lists them.

Run it locally. It needs git, PHP, Composer and [yq](https://github.com/mikefarah/yq) 4, and it measures committed changes only:

```shell
tests/ecosystem/run my-branch                        # against the merge base with master
tests/ecosystem/run --apps "full" my-branch          # all projects
tests/ecosystem/run --self-check my-branch           # the same commit twice, exit code 0 without a difference
```

The report has a table with one row per project: issues added, removed and changed, taint, type coverage, time and memory. A difference never fails a pull request. Read samples of each type that grew, because a more precise type can turn a `Mixed*` issue into a real one. The projects and all issues are in `~/.cache/psalm-ecosystem-diff/`.

To add a project, edit `tests/ecosystem/apps.yml`:

1. Pin a full commit SHA in `ref`.
2. Write one line of facts in `why`.
3. Put it in groups. `default` runs on every pull request. The whole check, that is the preparation, the slowest project and the report, takes at most five minutes. A slow project goes to `full`.
4. Run `tests/ecosystem/run --apps my-project --self-check HEAD` before the pull request.
5. Check the report: more than zero issues, your files in it, no files of core or of `contrib`.

`dirs` picks what Psalm analyses, but an ignored directory of `tests/ecosystem/psalm.xml` wins over `dirs`. With `web` ignored there, a site would have no issues at all and the check would still pass.
