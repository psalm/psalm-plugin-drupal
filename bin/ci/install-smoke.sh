#!/usr/bin/env bash
# Runs the shell steps of "Installation" in README.md in a fresh Drupal project, with the package as Composer would
# ship this checkout (uncommitted changes of tracked files included), then Psalm on the module in tests/smoke:
#   bin/ci/install-smoke.sh 12
set -euo pipefail

fail() {
    echo "Install smoke failed (Drupal $major): $1" >&2
    exit 1
}

major=${1:?usage: bin/ci/install-smoke.sh <Drupal major>}
root=$(git -C "$(dirname "${BASH_SOURCE[0]}")" rev-parse --show-toplevel)
steps=$(awk '/^## /{s = $0 == "## Installation"} /^```/{f = s && $0 == "```shell"; next} f' "$root/README.md")

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
export COMPOSER_NO_INTERACTION=1
# Psalm keeps a cache for each project directory, which nothing would use again
COMPOSER_CACHE_DIR=$(composer config --global cache-dir)
export COMPOSER_CACHE_DIR XDG_CACHE_HOME="$tmp/cache"

mkdir "$tmp/package"
git -C "$root" update-index -q --refresh || true # stash create fails when only the mtime of a file is new
ref=$(git -C "$root" stash create)
git -C "$root" archive "${ref:-HEAD}" | tar -x -C "$tmp/package"

composer create-project --no-progress "drupal/recommended-project:^$major" "$tmp/project"
cd "$tmp/project"
composer config repositories.plugin "{\"type\": \"path\", \"url\": \"$tmp/package\",
    \"options\": {\"symlink\": false, \"versions\": {\"psalm/plugin-drupal\": \"dev-master\"}}}"
mkdir -p web/modules/custom
cp -R "$root/tests/smoke" web/modules/custom/

bash -euxc "$steps"

installed=$(php -r 'require "vendor/autoload.php"; echo strtok(Drupal::VERSION, ".");')
[ "$installed" = "$major" ] || fail "Drupal $installed is installed"
# Composer takes the package from Packagist if the checkout does not offer it, and the plugin skips missing stubs
for path in composer.json src stubs; do
    diff -r "$root/$path" "vendor/psalm/plugin-drupal/$path" || fail "the installed $path is not that of this checkout"
done

status=0
report=$(vendor/bin/psalm --no-cache --no-progress --output-format=text) || status=$?
echo "$report"
# file:line type, as columns and messages change between releases of Psalm. The types are checked in the module.
issues=$(sed -E 's|^.*/custom/([^:]+:[0-9]+):[0-9]+:[a-z]+ - ([A-Za-z]+):.*|\1 \2|' <<<"$report")
expected='smoke/src/Report.php:18 TaintedSql'
[[ $status = 2 && $issues = "$expected" ]] || fail "expected exit code 2 and only $expected, got exit code $status"
echo "Install smoke passed (Drupal $major)"
