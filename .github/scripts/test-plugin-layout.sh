#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2001  # literal PHP/sed text in single quotes on purpose; sed indents multi-line output
# Positive and negative fixtures for the plugin layout check (#50).
#
# Each case copies the plugin's own version.php, db/subplugins.json and the
# real test fixtures into an isolated directory, changes exactly one thing and
# runs .github/scripts/check-plugin-layout.py against it. The legitimate
# fixture tests/fixtures/elangscript/noclass/version.php - the one that failed
# Playwright run 48481969916 - must pass; a nested plugin anywhere else, a
# copy of the plugin parked in tests/fixtures/, a foreign root component and a
# missing directory must not. The expected exit code AND the expected message
# are checked, so a crash is not mistaken for a refusal. No network needed.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/../.." && pwd)
check="$here/check-plugin-layout.py"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
failures=0

fresh() { # fresh NAME -> prints the path of a pristine copy
    local dir="$work/$1"
    mkdir -p "$dir/db" "$dir/tests"
    cp "$repo/version.php" "$dir/"
    cp "$repo/db/subplugins.json" "$dir/db/"
    cp -a "$repo/tests/fixtures" "$dir/tests/"
    echo "$dir"
}

plugin() { # plugin FILE COMPONENT: write a minimal version.php
    mkdir -p "$(dirname "$1")"
    printf '<?php\ndefined('"'"'MOODLE_INTERNAL'"'"') || die();\n$plugin->component = '"'"'%s'"'"';\n$plugin->version = 2026120900;\n' "$2" > "$1"
}

# expect LABEL WANTED-EXIT PATTERN DIR
expect() {
    local label=$1 want=$2 pattern=$3 dir=$4 out rc
    out=$(python3 "$check" "$dir" 2>&1)
    rc=$?
    if [ "$rc" -eq "$want" ] && grep -qF -- "$pattern" <<< "$out"; then
        echo "ok      $label (exit $rc)"
    else
        echo "FAILED  $label: expected exit $want with '$pattern', got $rc"
        sed 's/^/        /' <<< "$out"
        failures=$((failures + 1))
    fi
}

# Positive controls.
expect "the checkout itself" 0 "is clean: one mod_elang" "$repo"

d=$(fresh pristine)
test -f "$d/tests/fixtures/elangscript/noclass/version.php" || { echo "FAILED  fixture noclass/version.php is gone - the case below proves nothing"; failures=$((failures + 1)); }
expect "the legitimate elangscript test fixture (run 48481969916)" 0 "1 fixture/subplugin version.php accepted" "$d"
# Why the check exists: the former count (find -name version.php | wc -l)
# finds two files in this very tree and failed both stable Playwright cells.
count=$(find "$d" -name version.php | wc -l)
if [ "$count" -eq 2 ]; then
    echo "ok      the former recursive count sees $count version.php in the clean tree (the false red)"
else
    echo "FAILED  the former recursive count sees $count version.php, expected 2"
    failures=$((failures + 1))
fi

d=$(fresh subplugin)
plugin "$d/script/demo/version.php" elangscript_demo
expect "a subplugin in the directory db/subplugins.json declares" 0 "2 fixture/subplugin version.php accepted" "$d"

# Negative cases: each one is a nested plugin the old count also caught.
d=$(fresh nestedcopy)
mkdir -p "$d/moodle-mod_elang" && cp "$repo/version.php" "$d/moodle-mod_elang/"
expect "the repository copied into the plugin directory" 1 "moodle-mod_elang/version.php: nested plugin (component 'mod_elang')" "$d"

d=$(fresh nesteddeep)
plugin "$d/classes/local/vendor/foo/version.php" local_foo
expect "a foreign plugin deep inside the tree" 1 "classes/local/vendor/foo/version.php: nested plugin (component 'local_foo')" "$d"

d=$(fresh fixturecopy)
cp "$repo/version.php" "$d/tests/fixtures/version.php"
expect "a copy of mod_elang parked in tests/fixtures/" 1 "tests/fixtures/version.php: a copy of mod_elang inside the test fixtures" "$d"

d=$(fresh otherfixtures)
plugin "$d/amd/tests/fixtures/x/version.php" local_x
expect "a 'tests/fixtures' below another directory is not exempt" 1 "amd/tests/fixtures/x/version.php: nested plugin" "$d"

d=$(fresh wrongsubplugin)
plugin "$d/script/demo/version.php" local_demo
expect "a subplugin directory holding a foreign component" 1 "script/demo/version.php: nested plugin (component 'local_demo')" "$d"

d=$(fresh undeclaredsub)
plugin "$d/report/demo/version.php" elangscript_demo
expect "a subplugin outside the declared directory" 1 "report/demo/version.php: nested plugin" "$d"

d=$(fresh wrongroot)
sed -i "s/^\$plugin->component *= *'mod_elang';/\$plugin->component = 'mod_other';/" "$d/version.php"
expect "the root declares another component" 1 "version.php: declares component 'mod_other', expected 'mod_elang'" "$d"

d=$(fresh noroot)
rm "$d/version.php"
expect "the plugin directory has no version.php" 1 "the plugin directory has no version.php of its own" "$d"

# Tool errors are never a pass.
expect "a missing directory is a tool error" 2 "cannot check" "$work/does-not-exist"

d=$(fresh brokenjson)
echo '{' > "$d/db/subplugins.json"
expect "an unreadable db/subplugins.json is a tool error" 2 "cannot check" "$d"

if [ "$failures" -ne 0 ]; then
    echo "$failures plugin-layout fixture(s) failed."
    exit 1
fi
echo "All plugin-layout fixtures passed."
