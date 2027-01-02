#!/usr/bin/env bash
# Runs Psalm on one fixture of the stored suite of tests/psalm with other values of <storedContentIsInput>, as
# psalm-tester cannot expect that Psalm stops: `false` reports nothing, and an unknown value is an error.
#   bin/ci/stored-content-option-check.sh
set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/../.."

config=tests/psalm/stored/.psalm-tester-option.xml # .gitignore has this pattern
trap 'rm -f "$config"' EXIT

fail() {
    echo "$report"
    echo "Stored content option check failed: $1" >&2
    exit 1
}

run() {
    status=0
    sed "s~\(<storedContentIsInput>\)true~\1$1~" tests/psalm/stored/psalm.xml >"$config"
    report=$(vendor/bin/psalm --config="$config" --no-cache --no-progress --output-format=text \
        tests/psalm/stored/fixtures/Sinks.php 2>&1) || status=$?
}

run true
[[ $status = 2 ]] || fail "expected exit code 2 for true, got $status"

run false
[[ $status = 0 ]] || fail "expected exit code 0 for false, got $status"

for value in '' 1 TRUE yes; do
    run "$value"
    [[ $status = 1 ]] && grep -qF "must be \`true\` or \`false\`, not \`$value\`" <<<"$report" ||
        fail "'$value' is not refused"
done
