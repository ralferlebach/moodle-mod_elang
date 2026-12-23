#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2001  # PHP text in single quotes on purpose; sed indents multi-line output
# Web exposure of a checkout and of the release archive (#60).
#
# tools/web_exposure.php must accept both trees as they are: the tracked files
# of this checkout, and the archive release-artefact.yml builds from HEAD.
# Then one defect at a time is planted in a copy, and each must be refused for
# the stated reason. A setup that cannot test anything must be exit 2, never a
# pass. Everything runs on 127.0.0.1 with a stand-in config.php: no Moodle, no
# database, no network.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/../.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
failures=0

# expect LABEL WANTED-EXIT PATTERN DIR [PHP...]
expect() {
    local label=$1 want=$2 pattern=$3 dir=$4 out rc
    out=$(php "$repo/tools/web_exposure.php" "$dir" 2>&1)
    rc=$?
    if [ "$rc" -eq "$want" ] && grep -qF -- "$pattern" <<< "$out"; then
        echo "ok      $label (exit $rc)"
        if [ "$want" -eq 0 ]; then sed 's/^/        /' <<< "$out"; fi
    else
        echo "FAILED  $label: expected exit $want with '$pattern', got $rc"
        printf '%s\n' "$out" | head -20 | sed 's/^/        /'
        failures=$((failures + 1))
    fi
}

mkdir "$work/checkout" "$work/zip"
(cd "$repo" && git ls-files -z | tar --null -T - -cf -) | tar -xf - -C "$work/checkout" || { echo "FAILED  copy of the checkout"; exit 2; }
git -C "$repo" archive --format=tar HEAD | tar -xf - -C "$work/zip" || { echo "FAILED  git archive"; exit 2; }
expect "the checkout, development files included" 0 "Only the pages do anything over HTTP." "$work/checkout"
expect "the release archive" 0 "Only the pages do anything over HTTP." "$work/zip"
if [ -e "$work/zip/tools" ]; then echo "FAILED  the archive holds tools/"; failures=$((failures + 1)); fi

# plant LABEL FILE PATTERN CONTENT: one defect in the checkout copy, then undone.
plant() {
    local file="$work/checkout/$2" keep="$work/keep"
    rm -f "$keep"
    if [ -e "$file" ]; then cp "$file" "$keep"; fi
    mkdir -p "$(dirname "$file")"
    printf '%s' "$4" > "$file"
    expect "$1" 1 "$3" "$work/checkout"
    if [ -e "$keep" ]; then cp "$keep" "$file"; else rm -f "$file"; fi
}
guard=$'<?php\nif (PHP_SAPI !== \'cli\') {\n    http_response_code(404);\n    exit;\n}\n'
config="require(__DIR__ . '/../../../config.php');"
plant "a script that prints a request parameter" tools/planted.php "tools/planted.php: returns request data unescaped over HTTP" \
    '<?php echo "<p>" . $_GET["q"] . "</p>";'
plant "a silent script without a guard" tools/planted.php "tools/planted.php: runs code without a guard" \
    '<?php $x = 1;'
plant "output behind PHP tags" tests/planted.php "tests/planted.php: returns output over HTTP" \
    $'<?php\nfunction planted() {}\n?>\nplain text\n'
plant "a command-line script that relies on Moodle's own check" cli/planted.php "cli/planted.php: loads config.php over HTTP" \
    "<?php define('CLI_SCRIPT', true); $config"
plant "a guard that comes after config.php" cli/planted.php "cli/planted.php: loads config.php over HTTP" \
    "<?php define('CLI_SCRIPT', true); $config${guard#<?php}"
plant "a guard that does not end the request" cli/planted.php "cli/planted.php: loads config.php over HTTP" \
    "<?php if (PHP_SAPI !== 'cli') { http_response_code(404); } define('CLI_SCRIPT', true); $config"
plant "a guard that refuses with status 200" cli/planted.php "cli/planted.php: runs code without a guard" \
    "<?php if (PHP_SAPI !== 'cli') { exit; } define('CLI_SCRIPT', true); $config"
plant "a guard that also blocks the command line" cli/planted.php "cli/planted.php: does not reach config.php on the command line" \
    "$guard exit; $config"
plant "a request that writes a file" classes/planted.php "changed by a request" \
    '<?php file_put_contents(__DIR__ . "/written.txt", "x");'
plant "a page nobody registered" planted.php "planted.php: loads config.php over HTTP" \
    "<?php require(__DIR__ . '/../../config.php');"
plant "a name some web servers run as PHP" tools/planted.php.txt "tools/planted.php.txt: an extension some web servers run as PHP" 'x'

# Setups that prove nothing.
mkdir "$work/empty"
expect "an empty directory" 2 "does not hold the pages of mod_elang" "$work/empty"
expect "a directory that does not exist" 2 "usage:" "$work/missing"
mv "$work/checkout/view.php" "$work/view.php"
expect "a tree without one of the pages" 2 "does not hold the pages of mod_elang" "$work/checkout"
printf '<?php exit;\n' > "$work/checkout/view.php"
expect "a page that never reaches config.php (dead positive control)" 2 "control: view.php did not reach config.php" "$work/checkout"
mv "$work/view.php" "$work/checkout/view.php"
expect "the checkout again, after undoing every defect" 0 "Only the pages do anything over HTTP." "$work/checkout"

if [ "$failures" -ne 0 ]; then echo "$failures web exposure fixture(s) failed"; exit 1; fi
echo "All web exposure fixtures passed."
