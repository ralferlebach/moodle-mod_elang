#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2001  # literal PHP/sed text in single quotes on purpose; sed indents multi-line output
# Fixtures for the release ZIP content check (#54 AK7/DoD4, #41).
#
# The positive case builds the ZIP exactly as release-artefact.yml does
# (git archive --format=zip --prefix=elang/ HEAD, i.e. .gitattributes
# export-ignore decides) and requires check-release-zip.py to accept it: no
# SAST toolchain, no analysis dependencies, no CI/coverage tooling, every
# tracked runtime file present. The negative cases plant exactly one defect -
# in the archive, or in .gitattributes of a scratch repository so the archive
# itself goes wrong - and require the expected finding. Tool errors must be
# exit 2, never a pass. No network needed.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/../.." && pwd)
check="$here/check-release-zip.py"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
failures=0

# expect LABEL WANTED-EXIT PATTERN ZIP REPO
expect() {
    local label=$1 want=$2 pattern=$3 zip=$4 src=$5 out rc
    out=$(python3 "$check" "$zip" --repo "$src" 2>&1)
    rc=$?
    if [ "$rc" -eq "$want" ] && grep -qF -- "$pattern" <<< "$out"; then
        echo "ok      $label (exit $rc)"
    else
        echo "FAILED  $label: expected exit $want with '$pattern', got $rc"
        sed 's/^/        /' <<< "$out" | head -20
        failures=$((failures + 1))
    fi
}

# edit ZIP-IN ZIP-OUT PYTHON: rewrite an archive; `names` maps entry -> bytes.
edit() {
    python3 - "$1" "$2" "$3" <<'PY'
import sys, zipfile
src, dst, code = sys.argv[1:4]
with zipfile.ZipFile(src) as z:
    names = {n: z.read(n) for n in z.namelist()}
exec(code)
with zipfile.ZipFile(dst, "w", zipfile.ZIP_DEFLATED) as z:
    for n, data in names.items():
        z.writestr(n, data)
PY
}

# Positive: the archive release-artefact.yml publishes.
git -C "$repo" archive --format=zip --prefix=elang/ -o "$work/release.zip" HEAD || { echo "FAILED  git archive"; exit 2; }
expect "the release ZIP as release-artefact.yml builds it" 0 "is clean" "$work/release.zip" "$repo"

# Negative: something that must not ship is in the archive.
slug() { echo "${1//[^a-zA-Z0-9]/_}"; }
plant() { # plant LABEL ENTRY PATTERN
    local z; z="$work/$(slug "$1").zip"
    edit "$work/release.zip" "$z" "names['$2'] = b'x'"
    expect "$1" 1 "$3" "$z" "$repo"
}
plant "SAST toolchain vendor directory" elang/tools/sast/vendor/autoload.php "elang/tools/sast/vendor/autoload.php: must not ship"
plant "SAST rule fixture" elang/tools/sast/fixtures/semgrep/sql.php "elang/tools/sast/fixtures/semgrep/sql.php: must not ship"
plant "Psalm configuration outside tools/" elang/psalm.xml "elang/psalm.xml: must not ship - SAST configuration"
plant "PHPStan configuration outside tools/" elang/phpstan.neon "elang/phpstan.neon: must not ship - SAST configuration"
plant "Semgrep rules outside tools/" elang/.semgrep.yml "elang/.semgrep.yml: must not ship - SAST configuration"
plant "Composer lock of an analysis toolchain" elang/composer.lock "elang/composer.lock: must not ship"
plant "Composer vendor directory" elang/vendor/phpstan/phpstan/phpstan.phar "elang/vendor/phpstan/phpstan/phpstan.phar: must not ship - installed dependencies"
plant "node_modules" elang/node_modules/eslint/package.json "must not ship - installed Node dependencies"
plant "coverage gate configuration" elang/tests/coverage/gate.json "elang/tests/coverage/gate.json: must not ship"
plant "coverage CLI launcher" elang/tests/coverage/cli_launcher.php "elang/tests/coverage/cli_launcher.php: must not ship"
plant "mutation-testing configuration" elang/infection.json5 "elang/infection.json5: must not ship"
plant "workflow" elang/.github/workflows/moodle-ci.yml "elang/.github/workflows/moodle-ci.yml: must not ship"
plant "concurrency test child process" elang/tests/fixtures/barrier_race.php "a child process of the concurrency tests"
plant "test media" elang/tests/fixtures/media/clip.mp4 "elang/tests/fixtures/media/clip.mp4: must not ship - test media"
plant "bundle source map" elang/js/vendor/react/editor.bundle.js.map "a source map of the shipped bundle"
plant "German language pack" elang/lang/de/elang.php "a language pack other than English"

# Negative: a runtime file is missing.
drop() { # drop LABEL ENTRY
    local z; z="$work/$(slug "$1").zip"
    edit "$work/release.zip" "$z" "names.pop('$2')"
    expect "$1" 1 "$2: runtime file missing from the archive" "$z" "$repo"
}
drop "React editor bundle missing" elang/js/vendor/react/editor.bundle.js
drop "English strings missing" elang/lang/en/elang.php
drop "install.xml missing" elang/db/install.xml
drop "an AMD build missing" "elang/$(cd "$repo" && git ls-files 'amd/build/*' | head -n 1)"
drop "a class missing" "elang/$(cd "$repo" && git ls-files 'classes/*' | head -n 1)"

edit "$work/release.zip" "$work/root.zip" "names['moodle-mod_elang-main/version.php'] = b'x'"
expect "an entry outside the elang/ root" 1 "moodle-mod_elang-main/version.php: outside the elang/ root directory" "$work/root.zip" "$repo"

# Negative: .gitattributes regresses, so the archive itself is wrong.
scratch="$work/scratch"
mkdir -p "$scratch"
(cd "$repo" && git ls-files -z | tar --null -T - -cf -) | tar -xf - -C "$scratch"
git -C "$scratch" init -q
git -C "$scratch" add -A
git -C "$scratch" -c user.name=fixture -c user.email=fixture@invalid commit -qm base || { echo "FAILED  scratch repository"; exit 2; }
regress() { # regress LABEL SED-EXPRESSION PATTERN
    git -C "$scratch" checkout -q -- .gitattributes
    sed -i "$2" "$scratch/.gitattributes"
    git -C "$scratch" -c user.name=fixture -c user.email=fixture@invalid commit -qam "$1"
    local z; z="$work/$(slug "$1").zip"
    git -C "$scratch" archive --format=zip --prefix=elang/ -o "$z" HEAD
    expect "$1 (.gitattributes)" 1 "$3" "$z" "$scratch"
    git -C "$scratch" reset -q --hard HEAD~1
}
regress "tools no longer export-ignored" 's#^tools/ *export-ignore#\# removed#' "elang/tools/sast/run.sh: must not ship"
regress "tests-coverage no longer export-ignored" 's#^tests/coverage/ *export-ignore#\# removed#' "elang/tests/coverage/gate.json: must not ship"
regress "amd excluded by mistake" '$a amd/ export-ignore' "runtime file missing from the archive"

# Tool errors are never a pass.
expect "a missing ZIP is a tool error" 2 "cannot check" "$work/missing.zip" "$repo"
printf 'not a zip' > "$work/broken.zip"
expect "a corrupt ZIP is a tool error" 2 "cannot check" "$work/broken.zip" "$repo"
expect "a directory that is no repository is a tool error" 2 "cannot check" "$work/release.zip" "$work/empty-$$"

if [ "$failures" -ne 0 ]; then
    echo "$failures release-ZIP fixture(s) failed."
    exit 1
fi
echo "All release-ZIP fixtures passed."
