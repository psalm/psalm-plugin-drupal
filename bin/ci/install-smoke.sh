#!/usr/bin/env bash
# Runs the shell steps of "Installation" in README.md in a fresh Drupal project, with the package as Composer would
# ship this checkout (uncommitted changes of tracked files included). Runs Psalm on the module in tests/smoke, and checks
# the psalm.xml that init writes, also for a site without the files of Composer's scaffold, for one without custom code,
# for Drupal in the project directory and for the repository of a module. On Drupal 11 it runs Psalm again on a Drush
# command, with Drush installed:
#   bin/ci/install-smoke.sh 12
set -euo pipefail

fail() {
    echo "Install smoke failed (Drupal $major): $1" >&2
    exit 1
}

# Two options of Psalm, the project directories, the ignored paths and the plugins with their options in psalm.xml, one
# per line
config() {
    # shellcheck disable=SC2016 # the variables are PHP's
    php -r '
        $xml = simplexml_load_file("psalm.xml");
        echo "findUnusedCode $xml[findUnusedCode], ensureOverrideAttribute $xml[ensureOverrideAttribute]\n";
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

# Maps each directory with a psr-4 prefix of its own in composer.json
autoload() {
    # shellcheck disable=SC2016 # the variables are PHP's
    php -r '
        $composer = json_decode(file_get_contents("composer.json"));
        $psr4 = [];
        foreach (array_slice($argv, 1) as $i => $path) $psr4["Drupal$i\\"] = $path;
        $composer->autoload = ["psr-4" => $psr4];
        file_put_contents("composer.json", json_encode($composer));
    ' -- "$@"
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

# A stable version, as the README names none and the projects accept only stable packages. Composer does not look for the
# package on Packagist if this repository has it, and no release has a version this high.
repository="{\"type\": \"path\", \"url\": \"$tmp/package\",
    \"options\": {\"symlink\": false, \"versions\": {\"psalm/plugin-drupal\": \"999.0.0\"}}}"

composer create-project --no-progress "drupal/recommended-project:^$major" "$tmp/project"
cd "$tmp/project"
composer config repositories.plugin "$repository"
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

expected='findUnusedCode false, ensureOverrideAttribute false
source web/modules/custom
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

# Turned on as in docs/unused-code.md, Psalm reports nothing that Drupal uses. It stays on for the Drush command below.
sed -i.bak 's/findUnusedCode="false"/findUnusedCode="true"/' psalm.xml
grep -qF 'findUnusedCode="true"' psalm.xml || fail "could not turn on the detection of unused code"
check_report

# Turned on as in docs/configuration.md, Psalm asks for the attribute
sed -i.bak 's/ensureOverrideAttribute="false"/ensureOverrideAttribute="true"/' psalm.xml
report=$(vendor/bin/psalm --no-cache --no-progress --output-format=text) || true
grep -qF MissingOverrideAttribute <<<"$report" || fail "Psalm did not ask for #[\\Override]: $report"
mv psalm.xml.bak psalm.xml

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

# A site where Composer's scaffold has not written index.php and the other PHP files
mkdir "$tmp/scaffold"
mv web/*.php "$tmp/scaffold"
vendor/bin/psalm --init --force --error-level=1
written=$(config)
[ "$written" = "$expected" ] || fail "init for a site without index.php wrote: $written"
# composer.json names all of web/, which the guess of its "" path repeats
cp composer.json "$tmp/scaffold"
autoload web/ ''
vendor/bin/psalm --init --force --error-level=1
written=$(config)
[[ $written = 'findUnusedCode false, ensureOverrideAttribute false
source web
ignore vendor
plugin Psalm\DrupalPlugin\Plugin' ]] || fail "init for a named web/ wrote: $written"
mv "$tmp/scaffold/composer.json" .
mv "$tmp/scaffold"/*.php web

# A site without custom code, which exports its configuration to an unusual place
rm -r web/modules/custom
mkdir -p config/common
echo 'module: {}' >config/common/core.extension.yml
output=$(vendor/bin/psalm --init --force --error-level=1)
echo "$output"
grep -qF 'No custom directory in web/modules, web/themes or web/profiles.' <<<"$output" ||
    fail "init did not say that there is no custom directory"
expected='findUnusedCode false, ensureOverrideAttribute false
source web/modules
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
autoload core/ modules/
output=$(vendor/bin/psalm --init --force --error-level=1)
echo "$output"
expected='findUnusedCode false, ensureOverrideAttribute false
source core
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
vendor/bin/psalm --init . --force --error-level=1
grep -qxF 'findUnusedCode false, ensureOverrideAttribute false' <<<"$(config)" ||
    fail "init of the whole project directory lost the options for Drupal"

# Drupal in the project directory without index.php, where Psalm alone lists core
mkdir -p "$tmp/site/core/lib" "$tmp/site/modules/custom"
cd "$tmp/site"
echo '<?php' >core/lib/Drupal.php
composer init --quiet --name=drupal/site
composer config repositories.plugin "$repository"
composer require --quiet --dev psalm/plugin-drupal
vendor/bin/psalm --init --error-level=1
expected='findUnusedCode false, ensureOverrideAttribute false
source modules/custom
ignore vendor
ignore modules/custom/**/tests
ignore themes/contrib
ignore themes/**/tests
ignore profiles/contrib
ignore profiles/**/tests
plugin Psalm\DrupalPlugin\Plugin'
written=$(config)
[ "$written" = "$expected" ] || fail "init for Drupal in the project directory without index.php wrote: $written"

# composer.json names modules, and its "" path adds the guess of Psalm, which lists core
autoload modules/ ''
vendor/bin/psalm --init --force --error-level=1
expected='findUnusedCode false, ensureOverrideAttribute false
source modules
source modules/custom
ignore vendor
ignore themes/contrib
ignore themes/**/tests
ignore profiles/contrib
ignore profiles/**/tests
plugin Psalm\DrupalPlugin\Plugin'
written=$(config)
[ "$written" = "$expected" ] || fail "init for a named directory next to a guess wrote: $written"

# The repository of a module without src, where Psalm alone finds no code. Then composer.json names a part of a submodule.
mkdir -p "$tmp/module/modules/example_ui/src" "$tmp/module/modules/example_ui/tests" "$tmp/module/example_top"
cd "$tmp/module"
for extension in example modules/example_ui/example_ui example_top/example_top; do
    printf 'name: Example\ntype: module\n' >"$extension.info.yml"
done
echo '<?php' >example.module
echo '<?php' >modules/example_ui/src/ExampleUi.php
composer init --quiet --name=drupal/example
composer config repositories.plugin "$repository"
composer require --quiet --dev psalm/plugin-drupal
vendor/bin/psalm --init --error-level=1 || fail "init failed in the repository of a module"
grep -qxF 'source example.module' <<<"$(config)" || fail "init did not list the module file"
autoload modules/example_ui/src/
vendor/bin/psalm --init --force --error-level=1
expected='findUnusedCode false, ensureOverrideAttribute false
source modules/example_ui/src
source modules
source example_top
source example.module
ignore vendor
ignore modules/example_ui/tests
ignore example_top/**/tests
plugin Psalm\DrupalPlugin\Plugin'
written=$(config)
[ "$written" = "$expected" ] || fail "init for the repository of a module wrote: $written"
vendor/bin/psalm --init . --force --error-level=1
grep -qxF 'findUnusedCode false, ensureOverrideAttribute false' <<<"$(config)" ||
    fail "init of a whole module lost the options for Drupal"

# Without an info file it is no Drupal project, so the default of Psalm stays
rm ./*.info.yml ./*/*.info.yml
vendor/bin/psalm --init --force --error-level=1
grep -qxF 'findUnusedCode true, ensureOverrideAttribute ' <<<"$(config)" ||
    fail "init changed a project that is not for Drupal"
echo "Install smoke passed (Drupal $major)"
