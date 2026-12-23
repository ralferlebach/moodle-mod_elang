#!/usr/bin/env bash
# Static application security testing for mod_elang (#54).
#
#   bash tools/sast/run.sh <check> [<check> ...]
#
# Checks:
#   prepare     build the Psalm view of Moodle core (needs ELANG_MOODLE_DIR)
#   phpstan     PHPStan level 8 against Moodle 4.5 (ELANG_MOODLE_DIR)
#   phpstan53   PHPStan level 8, 5.0+ only code, against Moodle 5.3 (ELANG_MOODLE53_DIR)
#   psalm       Psalm level 2 (after prepare)
#   taint       Psalm taint analysis (after prepare)
#   semgrep     Semgrep with the rules in tools/sast/semgrep (SEMGREP, default: semgrep on PATH)
#   fixtures    every rule must flag its bad fixtures and pass its good ones
#
# Environment:
#   ELANG_MOODLE_DIR    Moodle 4.5 code base (tag v4.5.17), with composer vendor/
#   ELANG_MOODLE53_DIR  Moodle 5.3 code base (tag v5.3.2), with composer vendor/
#   SAST_REPORT_DIR     where the machine-readable reports go (default: sast-reports)
#   SEMGREP             the semgrep executable (default: semgrep)
#
# A check passes only when the tool ran to the end, wrote its report, the
# report parses, and it holds no finding of error severity. A crash, a missing
# or unreadable report, a tool error inside the report or a finding all fail:
# exit 1. Exit 2 is a usage error. Nothing here is ever skipped silently.
set -euo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
plugin="$(cd "$here/../.." && pwd)"
reports="${SAST_REPORT_DIR:-$plugin/sast-reports}"
semgrep="${SEMGREP:-semgrep}"
mkdir -p "$reports"
reports="$(cd "$reports" && pwd)"
export ELANG_SAST_TMP="${ELANG_SAST_TMP:-$here/build/tmp}"
mkdir -p "$ELANG_SAST_TMP"

# Production paths for Semgrep. Not scanned, each for a reason (docs/dev/sast.md):
# tests/ (test code, not shipped), tools/sast/fixtures/ (deliberately bad
# fixtures, checked by "fixtures"), generated or third-party JavaScript
# (amd/build, js/vendor, node_modules).
semgrep_excludes=(--exclude tests --exclude tools/sast/fixtures --exclude amd/build
    --exclude js/vendor --exclude node_modules --exclude tools/sast/vendor --exclude tools/sast/build)

fail() { echo "SAST FAIL: $*" >&2; exit 1; }

need_dir() {
    local var="$1"
    [[ -n "${!var:-}" && -d "${!var}" ]] || fail "$var must name a Moodle code base (is '${!var:-}')."
    [[ -d "${!var}/vendor" ]] || fail "$var has no vendor/ directory (run composer install there)."
}

need_tools() {
    [[ -f "$here/vendor/bin/phpstan" && -f "$here/vendor/bin/psalm.phar" ]] \
        || fail "tools/sast/vendor is missing: composer install --no-plugins --working-dir=tools/sast"
}

# json_count FILE KIND: number of error findings in a report, or exit 1 when
# the report is missing or unreadable.
json_count() {
    python3 -I - "$1" "$2" <<'PY'
import json, sys
path, kind = sys.argv[1], sys.argv[2]
try:
    with open(path, encoding='utf-8') as f:
        data = json.load(f)
except (OSError, ValueError) as e:
    print(f'unreadable report {path}: {e}', file=sys.stderr)
    sys.exit(1)
if kind == 'phpstan':
    errors = data.get('totals', {}).get('errors')
    files = data.get('totals', {}).get('file_errors')
    if errors is None or files is None:
        print(f'{path} is not a PHPStan JSON report', file=sys.stderr)
        sys.exit(1)
    if errors:
        print('\n'.join(data.get('errors', [])), file=sys.stderr)
    print(errors + files)
elif kind == 'psalm':
    if not isinstance(data, list):
        print(f'{path} is not a Psalm JSON report', file=sys.stderr)
        sys.exit(1)
    errs = [x for x in data if x.get('severity') == 'error']
    for x in errs:
        print(f"{x['file_name']}:{x['line_from']} {x['type']}: {x['message']}", file=sys.stderr)
    print(len(errs))
elif kind == 'semgrep':
    if 'results' not in data or 'errors' not in data:
        print(f'{path} is not a Semgrep JSON report', file=sys.stderr)
        sys.exit(1)
    for e in data['errors']:
        print(f"semgrep error: {e.get('type')} {e.get('message', '')[:300]}", file=sys.stderr)
    for r in data['results']:
        print(f"{r['path']}:{r['start']['line']} {r['check_id']}", file=sys.stderr)
    if data['errors']:
        # A rule that timed out or a file that did not parse was not checked.
        print(-1)
    else:
        print(len(data['results']))
PY
}

verdict() {
    local name="$1" count="$2"
    if [[ "$count" != 0 ]]; then
        fail "$name: $count finding(s) or tool error(s); see the report in $reports."
    fi
    echo "SAST PASS: $name (0 findings)"
}

run_phpstan() {
    local config="$1" report="$2" var="$3"
    need_tools; need_dir "$var"
    local status=0
    php -d memory_limit=4G "$here/vendor/bin/phpstan" analyse -c "$here/$config" --no-progress \
        --error-format=json > "$reports/$report" || status=$?
    # 0 clean, 1 findings; anything else is a crash and never a pass.
    [[ $status -le 1 ]] || fail "PHPStan ($config) did not run properly (exit $status)."
    local count; count="$(json_count "$reports/$report" phpstan)" || fail "PHPStan ($config) wrote no usable report."
    [[ $status -eq 0 || $count -gt 0 ]] || fail "PHPStan ($config) exit $status without findings in its report."
    verdict "PHPStan level 8 ($config)" "$count"
}

run_psalm() {
    local name="$1" report="$2"; shift 2
    need_tools
    [[ -f "$here/build/moodle-aliases.phpstub" ]] || fail "Run 'prepare' first."
    local status=0
    # One process: the parallel workers need several GB each.
    php -d memory_limit=3G "$here/vendor/bin/psalm.phar" -c "$here/psalm.xml" --no-progress --no-cache \
        --threads=1 --scan-threads=1 --show-info=true "$@" --report="$reports/$report.sarif" \
        --output-format=json > "$reports/$report.json" || status=$?
    # Psalm: 0 clean, 2 issues found; 1 and anything else is a crash.
    [[ $status -eq 0 || $status -eq 2 ]] || fail "$name did not run properly (exit $status)."
    [[ -s "$reports/$report.sarif" ]] || fail "$name wrote no SARIF report."
    local count; count="$(json_count "$reports/$report.json" psalm)" || fail "$name wrote no usable report."
    [[ $status -eq 0 || $count -gt 0 ]] || fail "$name exit $status without errors in its report."
    verdict "$name" "$count"
}

run_semgrep() {
    command -v "$semgrep" > /dev/null || fail "semgrep not found (pip install --require-hashes -r tools/sast/requirements-semgrep.txt)."
    local status=0
    (cd "$plugin" && "$semgrep" scan --metrics=off --disable-version-check --config "$here/semgrep/" \
        --timeout 120 --timeout-threshold 0 --no-git-ignore "${semgrep_excludes[@]}" \
        --json-output="$reports/semgrep.json" --sarif-output="$reports/semgrep.sarif" --quiet .) \
        > /dev/null || status=$?
    # Without --error semgrep exits 0 with findings; anything else is an error.
    [[ $status -eq 0 ]] || fail "Semgrep did not run properly (exit $status)."
    [[ -s "$reports/semgrep.sarif" ]] || fail "Semgrep wrote no SARIF report."
    local count; count="$(json_count "$reports/semgrep.json" semgrep)" || fail "Semgrep wrote no usable report."
    verdict "Semgrep $("$semgrep" --version)" "$count"
}

# materialise_fixtures DEST: copy the rule fixtures to DEST, PHP ones as .php.
# In the repository every PHP fixture is stored as .txt, because a checkout may
# lie below a web root and deliberately insecure PHP must not run there (#60).
# DEST is therefore a temporary directory outside the checkout. A fixture still
# stored as .php, a .txt that is no PHP, or a name clash fails.
materialise_fixtures() {
    local dest="$1" file
    file="$(find "$here/fixtures" -type f \( -iname '*.php' -o -iname '*.phtml' -o -iname '*.phar' \) | head -1)"
    [[ -z "$file" ]] || fail "$file: PHP fixtures are stored as .txt, never as executable PHP (#60)."
    cp -R "$here/fixtures/." "$dest/"
    while IFS= read -r file; do
        [[ "$(head -c 5 "$file")" == '<?php' ]] || fail "$file is stored as .txt but holds no PHP."
        [[ ! -e "${file%.txt}.php" ]] || fail "$file: ${file%.txt}.php exists already."
        mv "$file" "${file%.txt}.php"
    done < <(find "$dest" -type f -name '*.txt')
    [[ -n "$(find "$dest" -type f -name '*.php' -print -quit)" ]] || fail "no PHP fixture was materialised."
}

run_fixtures() {
    need_tools
    command -v "$semgrep" > /dev/null || fail "semgrep not found."
    local rc=0 dir rule file status out
    # Not below ELANG_SAST_TMP: its default lies in the checkout.
    fixtures="$(mktemp -d "${TMPDIR:-/tmp}/elang-sast-fixtures.XXXXXX")"
    trap 'rm -rf "$fixtures"' EXIT
    case "$(cd "$fixtures" && pwd -P)/" in "$(cd "$plugin" && pwd -P)"/*) fail "the fixture directory $fixtures lies inside the checkout." ;; esac
    materialise_fixtures "$fixtures"
    # Semgrep: fixtures/semgrep/<rule id>/{bad*,good*} (also below
    # .github/workflows/ for the workflow rules, whose paths filter needs it).
    for dir in "$fixtures"/semgrep/*/; do
        rule="$(basename "$dir")"
        grep -q -- "- id: $rule\$" "$here"/semgrep/*.yml || { echo "FAIL fixture dir $rule names no rule"; rc=1; continue; }
        while IFS= read -r file; do
            out="$ELANG_SAST_TMP/fixture.json"
            status=0
            (cd "$dir" && "$semgrep" scan --metrics=off --disable-version-check --config "$here/semgrep/" \
                --timeout 120 --timeout-threshold 0 --no-git-ignore --json --quiet "$file") > "$out" || status=$?
            if [[ $status -ne 0 ]]; then echo "FAIL $rule/$file: semgrep exit $status"; rc=1; continue; fi
            local hits others
            read -r hits others < <(python3 -I - "$out" "$rule" <<'PY'
import json, sys
d = json.load(open(sys.argv[1]))
if d['errors'] or not d['paths']['scanned']:
    print(-1, -1)
    sys.exit(0)
ids = [r['check_id'].rsplit('.', 1)[-1] for r in d['results']]
print(ids.count(sys.argv[2]), len(ids) - ids.count(sys.argv[2]))
PY
)
            case "$(basename "$file")" in
                bad*)
                    if [[ $hits -ge 1 ]]; then echo "ok   $rule/$file is flagged ($hits)"
                    else echo "FAIL $rule/$file must be flagged by $rule (hits $hits)"; rc=1; fi ;;
                good*)
                    if [[ $hits -eq 0 && $others -eq 0 ]]; then echo "ok   $rule/$file passes"
                    else echo "FAIL $rule/$file must pass (hits $hits, other rules $others)"; rc=1; fi ;;
                *) echo "FAIL $rule/$file is neither bad* nor good*"; rc=1 ;;
            esac
        done < <(cd "$dir" && find . -type f | sed 's|^\./||' | sort)
    done

    # Psalm taint: the same configuration, the fixtures as the only project files.
    [[ -f "$here/build/moodle-aliases.phpstub" ]] || fail "Run 'prepare' first."
    python3 -I - "$here/psalm.xml" "$here/build/psalm-fixtures.xml" "$fixtures/psalm-taint" <<'PY'
import re, sys
s = open(sys.argv[1]).read()
s = re.sub(r'<projectFiles>.*?</projectFiles>',
           lambda m: f'<projectFiles>\n        <directory name="{sys.argv[3]}"/>\n    </projectFiles>', s, flags=re.S)
s = re.sub(r'<issueHandlers>.*?</issueHandlers>', '', s, flags=re.S)
# The generated file lives in build/: every relative path moves one level down.
s = re.sub(r'name="((?:\.\./|build/|fixtures/|stubs/)[^"]*)"', r'name="../\1"', s)
s = s.replace('cacheDirectory="build/psalm-cache"', 'cacheDirectory="psalm-cache"')
open(sys.argv[2], 'w').write(s)
PY
    status=0
    out="$ELANG_SAST_TMP/taint-fixtures.json"
    php -d memory_limit=3G "$here/vendor/bin/psalm.phar" -c "$here/build/psalm-fixtures.xml" --no-progress --no-cache \
        --threads=1 --scan-threads=1 --taint-analysis --output-format=json > "$out" || status=$?
    if [[ $status -ne 0 && $status -ne 2 ]]; then echo "FAIL psalm taint fixtures: exit $status"; rc=1
    else
        local expect
        for expect in bad-sql.php:TaintedSql bad-html.php:TaintedHtml bad-echo.php:TaintedHtml \
                bad-redirect.php:TaintedHeader good.php:-; do
            local f="${expect%%:*}" t="${expect##*:}" n
            n="$(python3 -I - "$out" "$f" "$t" <<'PY'
import json, sys
d = json.load(open(sys.argv[1]))
hits = [x for x in d if x['file_name'].endswith('/' + sys.argv[2]) and x['severity'] == 'error']
if sys.argv[3] != '-':
    hits = [x for x in hits if x['type'] == sys.argv[3]]
print(len(hits))
PY
)"
            if [[ "$t" == - ]]; then
                if [[ $n -eq 0 ]]; then echo "ok   psalm-taint/$f passes"; else echo "FAIL psalm-taint/$f must pass ($n)"; rc=1; fi
            else
                if [[ $n -ge 1 ]]; then echo "ok   psalm-taint/$f is flagged ($t)"; else echo "FAIL psalm-taint/$f must raise $t"; rc=1; fi
            fi
        done
    fi
    [[ $rc -eq 0 ]] || fail "rule fixtures"
    echo "SAST PASS: rule fixtures"
}

[[ $# -gt 0 ]] || { echo "usage: run.sh <prepare|phpstan|phpstan53|psalm|taint|semgrep|fixtures>..." >&2; exit 2; }
for check in "$@"; do
    case "$check" in
        prepare)
            need_dir ELANG_MOODLE_DIR
            php "$here/psalm-prepare.php" "$ELANG_MOODLE_DIR" "$here/build" || fail "psalm-prepare.php"
            ;;
        phpstan) run_phpstan phpstan.neon phpstan.json ELANG_MOODLE_DIR ;;
        phpstan53) run_phpstan phpstan-53.neon phpstan-53.json ELANG_MOODLE53_DIR ;;
        psalm) run_psalm "Psalm level 2" psalm ;;
        taint) run_psalm "Psalm taint analysis" psalm-taint --taint-analysis ;;
        semgrep) run_semgrep ;;
        fixtures) run_fixtures ;;
        *) echo "unknown check: $check" >&2; exit 2 ;;
    esac
done
