#!/usr/bin/env bash
# Runs Psalm on the services suite of tests/psalm, as psalm-tester cannot run a suite on some paths and look at another
# file: a full run reports the YAML file of a module, and a run on one PHP file reports that file and nothing in YAML.
#   bin/ci/partial-run-check.sh
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

fail() {
    echo "$report"
    echo "Partial run check failed: $1" >&2
    exit 1
}

# Both runs have issues to report
run() {
    local status=0
    report=$(vendor/bin/psalm --config=tests/psalm/services/psalm.xml --no-cache --no-progress --output-format=text "$@") ||
        status=$?
    [[ $status = 2 ]] || fail "expected exit code 2, got $status"
}

run
grep -q 'shop\.services\.yml:.*DeprecatedService' <<<"$report" ||
    fail "a full run does not report DeprecatedService in shop.services.yml"

run tests/psalm/services/modules/autowired/src/Cart.php
grep -q 'autowired/src/Cart\.php:.*DeprecatedService' <<<"$report" ||
    fail "a run on one PHP file does not report the service that autowiring passes there"
if grep -q '\.yml:' <<<"$report"; then
    fail "a run on one PHP file reports issues in YAML files"
fi

run tests/psalm/services/fixtures/ServiceReferences.php
grep -q 'ServiceReferences\.php:.*DeprecatedService' <<<"$report" ||
    fail "a run on one PHP file does not report the DeprecatedService of that file"
if grep -q '\.yml:' <<<"$report"; then
    fail "a run on one PHP file reports issues in YAML files"
fi
if grep -q 'modules/autowired/' <<<"$report"; then
    fail "a run on one PHP file reports the constructors of another file"
fi
