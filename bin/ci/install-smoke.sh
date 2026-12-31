#!/usr/bin/env bash
# Runs the shell steps of "Installation" in README.md in a fresh Drupal project, with the package as Composer would
# ship this checkout (uncommitted changes of tracked files included). Runs Psalm on the module in tests/smoke, and checks
# the psalm.xml that init writes, also for a site without custom code and for Drupal in the project directory. On
# Drupal 11 it runs Psalm again on a Drush command, with Drush installed:
#   bin/ci/install-smoke.sh 12
set -euo pipefail

fail() {
    echo "Install smoke failed (Drupal $major): $1" >&2
    exit 1
}

# The project directories, the ignored paths and the plugins with their options in psalm.xml, one per line
config() {
    # shellcheck disable=SC2016 # the variables are PHP's
    php -r '
        $xml = simplexml_load_file("psalm.xml");
        foreach ($xml->projectFiles->children() as $path) {
            if ($path->getName() !== "ignoreFiles") echo "source $path[name]\n";
        }
        foreach ($xml->projectFiles->ignoreFiles->children() as $path) echo "ignore $path[name]\n";
        foreach ($xml->plugins->pluginClass as $plugin) {
            echo "plugin $plugin[class]\n";
            foreach ($plugin->children() as $option) echo $option->getName(), " $option\n";
        }
    '
}

# Runs Psalm and expects only the query of the smoke module in its report
check_report() {
    local status=0 report issues
    report=$(vendor/bin/psalm --no-cache --no-progress --output-format=text) || status=$?
    echo "$report"
    # file:line type, as columns and messages change between releases of Psalm. The types are checked in the module.
    issues=$(sed -E 's|^.*/custom/([^:]+:[0-9]+):[0-9]+:[a-z]+ - ([A-Za-z]+):.*|\1 \2|' <<<"$report")
    local expected='smoke/src/Report.php:18 TaintedSql'
    [[ $status = 2 && $issues = "$expected" ]] || fail "expected exit code 2 and only $expected, got exit code $status"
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
# Composer takes the package from Packagist if the checkout does not offer it, where the files may equal those here
# shellcheck disable=SC2016 # the variables are PHP's
php -r '
    $packages = json_decode(file_get_contents("vendor/composer/installed.json"), true)["packages"];
    $dist = array_column($packages, "dist", "name")["psalm/plugin-drupal"];
    exit($dist["type"] === "path" && realpath($dist["url"]) === realpath($argv[1]) ? 0 : 1);
' "$tmp/package" || fail "Composer did not take the plugin from this checkout"
# The package of the checkout lacks what export-ignore matches, and the plugin skips missing stubs
count=0
while IFS= read -r -d '' file; do
    [ -f "vendor/psalm/plugin-drupal/$file" ] || fail "the installed package has no $file"
    count=$((count + 1))
done < <(git -C "$root" ls-tree -r -z --name-only "${ref:-HEAD}" -- composer.json src stubs)
[ "$count" -gt 0 ] || fail "no tracked files of the plugin to look for"

expected='source web/modules/custom
source web/themes
source web/profiles
ignore vendor
ignore web/modules/custom/**/tests
ignore web/themes/contrib
ignore web/themes/**/tests
ignore web/profiles/contrib
ignore web/profiles/**/tests
plugin Psalm\DrupalPlugin\Plugin'
written=$(config)
[ "$written" = "$expected" ] || fail "init wrote: $written"

check_report

# Drush includes the files with its functions itself. Drupal 11 only, as Drush does not install with Drupal 12.0.
if [ "$major" = 11 ]; then
    composer require --no-progress drush/drush:^13
    mkdir -p web/modules/custom/smoke/src/Drush/Commands
    cat >web/modules/custom/smoke/src/Drush/Commands/DoneCommand.php <<'PHP'
<?php

declare(strict_types=1);

namespace Drupal\smoke\Drush\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'smoke:done')]
final class DoneCommand extends Command
{
    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $message = dt('Done.');
        /** @psalm-check-type-exact $message = string */
        $output->writeln($message);

        return self::SUCCESS;
    }
}
PHP
    check_report
fi

# A site without custom code, which exports its configuration to an unusual place
rm -r web/modules/custom
mkdir -p config/common
echo 'module: {}' >config/common/core.extension.yml
output=$(vendor/bin/psalm --init --force --error-level=1)
echo "$output"
grep -qF 'No custom directory in web/modules, web/themes or web/profiles.' <<<"$output" ||
    fail "init did not say that there is no custom directory"
expected='source web/modules
source web/themes
source web/profiles
ignore vendor
ignore web/modules/contrib
ignore web/modules/**/tests
ignore web/themes/contrib
ignore web/themes/**/tests
ignore web/profiles/contrib
ignore web/profiles/**/tests
plugin Psalm\DrupalPlugin\Plugin
configDirectory config/common'
written=$(config)
[ "$written" = "$expected" ] || fail "init for a site without custom code wrote: $written"

# Drupal in the project directory, where composer.json names directories that Psalm also guesses for Drupal
mv web/* .
ln -s ../core web/core # Composer's autoloader still requires files of core from there
mkdir -p themes/custom
# shellcheck disable=SC2016 # the variables are PHP's
php -r '
    $composer = json_decode(file_get_contents("composer.json"));
    $composer->autoload = ["psr-4" => ["Drupal\\" => ["core/", "modules/"]]];
    file_put_contents("composer.json", json_encode($composer));
'
output=$(vendor/bin/psalm --init --force --error-level=1)
echo "$output"
expected='source core
source modules
source themes/custom
source profiles
ignore vendor
ignore themes/custom/**/tests
ignore profiles/contrib
ignore profiles/**/tests
plugin Psalm\DrupalPlugin\Plugin
configDirectory config/common'
written=$(config)
[ "$written" = "$expected" ] || fail "init for Drupal in the project directory wrote: $written"
echo "Install smoke passed (Drupal $major)"
