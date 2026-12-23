#!/usr/bin/env bash
# shellcheck disable=SC2016,SC2001  # the sed expressions are literal PHP source (single quotes on purpose); sed prefixes multi-line output
# Negative fixtures for the support-contract check (#50 DoD).
#
# Each case copies version.php, README.md, the contract and the workflows into
# an isolated directory, breaks exactly one thing and runs the real check
# against it. The check must refuse with the expected finding: a matrix without
# the stable Moodle 5.3, a dropped PHP bound or database family, an image below
# the official minimum, version.php and README out of step, a gate that no
# longer waits for a blocking job. A missing input is a tool error (exit 2) and
# never a pass. Runs without network or database.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/../.." && pwd)
check="$here/check-support-matrix.py"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
failures=0

fresh() { # fresh NAME -> prints the path of a pristine copy
    local dir="$work/$1"
    mkdir -p "$dir/.github/workflows"
    cp "$repo/version.php" "$repo/README.md" "$dir/"
    cp "$repo/.github/support-matrix.json" "$dir/.github/"
    cp "$repo"/.github/workflows/*.yml "$dir/.github/workflows/"
    echo "$dir"
}

# mutate DIR WORKFLOW PYTHON: edit a workflow as data; `w` is the parsed YAML.
mutate() {
    python3 - "$1/.github/workflows/$2" "$3" <<'PY'
import sys, yaml
path, code = sys.argv[1], sys.argv[2]
w = yaml.safe_load(open(path))
exec(code)
yaml.safe_dump(w, open(path, "w"), sort_keys=False)
PY
}

# expect LABEL WANTED-EXIT PATTERN DIR
expect() {
    local label=$1 want=$2 pattern=$3 dir=$4 out rc
    out=$(python3 "$check" --root "$dir" 2>&1)
    rc=$?
    if [ "$rc" -eq "$want" ] && { [ -z "$pattern" ] || grep -qF -- "$pattern" <<< "$out"; }; then
        echo "ok      $label (exit $rc)"
    else
        echo "FAILED  $label: expected exit $want${pattern:+ with '$pattern'}, got $rc"
        sed 's/^/        /' <<< "$out"
        failures=$((failures + 1))
    fi
}

d=$(fresh pristine)
expect "the repository as it is" 0 "Support contract consistent" "$d"

d=$(fresh no53phpunit)
mutate "$d" moodle-ci.yml 'm=w["jobs"]["phpunit"]["strategy"]["matrix"]; m["include"]=[c for c in m["include"] if c["moodle"]!="MOODLE_503_STABLE"]'
expect "stable 5.3 missing from the PHPUnit matrix" 1 "moodle-ci.yml/phpunit: declared release MOODLE_503_STABLE is not tested" "$d"

d=$(fresh no53behat)
mutate "$d" moodle-ci.yml 'm=w["jobs"]["behat"]["strategy"]["matrix"]; m["include"]=[c for c in m["include"] if c["moodle"]!="MOODLE_503_STABLE"]'
expect "stable 5.3 missing from the Behat matrix" 1 "declared release MOODLE_503_STABLE has no browser (Behat) run" "$d"

d=$(fresh no53release)
mutate "$d" moodle-release.yml 'm=w["jobs"]["ci"]["strategy"]["matrix"]; m["include"]=[c for c in m["include"] if c["moodle-branch"]!="MOODLE_503_STABLE"]'
expect "stable 5.3 missing from the release CI matrix" 1 "moodle-release.yml/ci: declared release MOODLE_503_STABLE is not tested" "$d"

d=$(fresh no53playwright)
mutate "$d" playwright.yml 'm=w["jobs"]["playwright"]["strategy"]["matrix"]; m["include"]=[c for c in m["include"] if c["moodle"]!="MOODLE_503_STABLE"]'
expect "stable 5.3 missing from Playwright" 1 "highest declared release MOODLE_503_STABLE is not covered" "$d"

d=$(fresh no53zip)
mutate "$d" release-artefact.yml 'm=w["jobs"]["install"]["strategy"]["matrix"]; m["include"]=[c for c in m["include"] if c["moodle"]!="MOODLE_503_STABLE"]'
expect "stable 5.3 missing from the ZIP install/restore" 1 "release-artefact.yml/install: the highest declared release MOODLE_503_STABLE is not covered" "$d"

d=$(fresh pg16on53)
mutate "$d" moodle-ci.yml '[c["db"].update(image="postgres:16") for c in w["jobs"]["phpunit"]["strategy"]["matrix"]["include"] if c["moodle"]=="MOODLE_503_STABLE" and c["db"]["engine"]=="pgsql"]'
expect "5.3 on PostgreSQL 16 (below the official 17)" 1 "runs postgres:16, below the official minimum pgsql 17" "$d"

d=$(fresh no81)
mutate "$d" moodle-ci.yml 'm=w["jobs"]["phpunit"]["strategy"]["matrix"]; m["include"]=[c for c in m["include"] if c["php"]!="8.1"]'
expect "PHP 8.1 lower bound dropped silently (#31)" 1 "MOODLE_405_STABLE is not executed with PHP 8.1 (official bound)" "$d"

d=$(fresh php84on45)
mutate "$d" moodle-ci.yml '[c.update(php="8.4") for c in w["jobs"]["phpunit"]["strategy"]["matrix"]["include"] if c["moodle"]=="MOODLE_405_STABLE" and c["php"]=="8.3"]'
expect "PHP 8.4 on Moodle 4.5 (outside the official 8.1-8.3)" 1 "MOODLE_405_STABLE with PHP 8.4 is outside the official 8.1–8.3" "$d"

d=$(fresh nomysql53)
mutate "$d" moodle-ci.yml 'm=w["jobs"]["phpunit"]["strategy"]["matrix"]; m["include"]=[c for c in m["include"] if not (c["moodle"]=="MOODLE_503_STABLE" and c["db"]["engine"]=="mysql")]'
expect "MySQL dropped for 5.3 although declared" 1 "MOODLE_503_STABLE is not executed on mysql" "$d"

d=$(fresh hardcodedimage)
mutate "$d" moodle-ci.yml 'w["jobs"]["phpunit"]["services"]["pgsql"]["image"]="postgres:16"'
expect "service image no longer taken from the cell" 1 "service 'pgsql' does not take its image from matrix.db.image" "$d"

d=$(fresh mainblocking)
mutate "$d" moodle-ci.yml 'w["jobs"]["behat"]["strategy"]["matrix"]["include"].append({"moodle": "main", "php": "8.4", "dbimage": "mariadb:11.4"})'
expect "Moodle main inside a blocking matrix" 1 "experimental branch main sits in a blocking matrix" "$d"

d=$(fresh undeclared44)
mutate "$d" moodle-ci.yml 'w["jobs"]["behat"]["strategy"]["matrix"]["include"].append({"moodle": "MOODLE_404_STABLE", "php": "8.3", "dbimage": "mariadb:10.11"})'
expect "undeclared release 4.4 in a matrix" 1 "MOODLE_404_STABLE is in the matrix but not declared in version.php" "$d"

d=$(fresh supported502)
sed -i 's/^\$plugin->supported    = \[405, 503\];/$plugin->supported    = [405, 502];/' "$d/version.php"
expect "version.php declares only up to 5.2" 1 "version.php: supported = [405, 502], contract says [405, 503]" "$d"

d=$(fresh supported504)
sed -i 's/^\$plugin->supported    = \[405, 503\];/$plugin->supported    = [405, 504];/' "$d/version.php"
expect "version.php declares 5.4, which nothing tests" 1 "version.php: supported = [405, 504]" "$d"

d=$(fresh readme)
sed -i 's/^| 5\.3 LTS | .*$//; s/Moodle 5\.3 LTS/Moodle 5.x/g; s/5\.2 and 5\.3/5.2/' "$d/README.md"
expect "README no longer names 5.3" 1 "README.md: the Requirements section does not mention 'Moodle 5.3'" "$d"

d=$(fresh gate)
mutate "$d" moodle-ci.yml 'w["jobs"]["ci-complete"]["needs"]=[n for n in w["jobs"]["ci-complete"]["needs"] if n!="support-contract"]'
expect "ci-complete stops waiting for the contract check" 1 "moodle-ci.yml/ci-complete: does not wait for blocking job 'support-contract'" "$d"

# Stable 5.3 must stay blocking (#50 DoD2): a red 5.3 cell has to turn the
# job red, and the gate has to turn a red job into a red CI.
d=$(fresh coe53job)
mutate "$d" moodle-ci.yml 'w["jobs"]["phpunit"]["continue-on-error"]="${{ matrix.moodle == '"'"'MOODLE_503_STABLE'"'"' }}"'
expect "PHPUnit 5.3 cells made non-blocking (job continue-on-error)" 1 "moodle-ci.yml/phpunit: continue-on-error (\"\${{ matrix.moodle == 'MOODLE_503_STABLE' }}\") makes a failing cell non-blocking" "$d"

d=$(fresh coe53behat)
mutate "$d" moodle-ci.yml '[s.update({"continue-on-error": "${{ matrix.moodle == '"'"'MOODLE_503_STABLE'"'"' }}"}) for s in w["jobs"]["behat"]["steps"] if "moodle-plugin-ci behat" in str(s.get("run", ""))]'
expect "Behat 5.3 run step made non-blocking (step continue-on-error)" 1 "(Behat): step 'Behat – plugin scenarios' has continue-on-error" "$d"

d=$(fresh coe53release)
mutate "$d" moodle-release.yml 'w["jobs"]["ci"]["continue-on-error"]=True'
expect "release CI cells made non-blocking" 1 "moodle-release.yml/ci: continue-on-error (True) makes a failing cell non-blocking" "$d"

d=$(fresh coe53playwright)
mutate "$d" playwright.yml 'w["jobs"]["playwright"]["continue-on-error"]=True'
expect "Playwright made non-blocking" 1 "playwright.yml/playwright: continue-on-error (True)" "$d"

d=$(fresh gateblind)
mutate "$d" moodle-ci.yml '[s.update(run=s["run"].replace("${{ needs.phpunit.result }}", "success")) for s in w["jobs"]["ci-complete"]["steps"]]'
expect "ci-complete waits for phpunit but hard-codes its result" 1 "waits for 'phpunit' but never reads needs.phpunit.result" "$d"

# The gate script itself, executed with the results GitHub hands it: a
# failed (or cancelled, or skipped) Moodle 5.3 cell makes the matrix job's
# result non-success, and the gate must then exit non-zero.
gate_script() { # gate_script WORKFLOW JOB -> the gate's run script
    python3 - "$repo/.github/workflows/$1" "$2" <<'PY'
import sys, yaml
w = yaml.safe_load(open(sys.argv[1]))
print("\n".join(s["run"] for s in w["jobs"][sys.argv[2]]["steps"] if "run" in s))
PY
}
# simulate LABEL WANTED-EXIT WORKFLOW JOB NEED=RESULT...
simulate() {
    local label=$1 want=$2 wf=$3 job=$4 script rc pair; shift 4
    script=$(gate_script "$wf" "$job")
    for pair in "$@"; do
        script=${script//"\${{ needs.${pair%%=*}.result }}"/${pair#*=}}
    done
    if grep -q '\${{' <<< "$script"; then
        echo "FAILED  $label: unresolved expression left in the gate script"
        failures=$((failures + 1)); return
    fi
    bash -e -c "$script" > "$work/gate.out" 2>&1
    rc=$?
    if { [ "$want" -eq 0 ] && [ "$rc" -eq 0 ]; } || { [ "$want" -ne 0 ] && [ "$rc" -ne 0 ]; }; then
        echo "ok      $label (exit $rc)"
    else
        echo "FAILED  $label: expected $( [ "$want" -eq 0 ] && echo success || echo failure ), got exit $rc"
        sed 's/^/        /' "$work/gate.out"
        failures=$((failures + 1))
    fi
}
ok="lint-php=success lint-js=success support-contract=success behat=success"
# shellcheck disable=SC2086  # $ok is a list of NEED=RESULT words on purpose
{
simulate "CI complete: every blocking job green" 0 moodle-ci.yml ci-complete $ok phpunit=success
simulate "CI complete: a failed PHPUnit 5.3 cell (phpunit=failure) blocks" 1 moodle-ci.yml ci-complete $ok phpunit=failure
simulate "CI complete: a cancelled PHPUnit 5.3 cell blocks" 1 moodle-ci.yml ci-complete $ok phpunit=cancelled
simulate "CI complete: a skipped PHPUnit job blocks" 1 moodle-ci.yml ci-complete $ok phpunit=skipped
simulate "CI complete: a failed Behat 5.3 cell blocks" 1 moodle-ci.yml ci-complete lint-php=success lint-js=success support-contract=success phpunit=success behat=failure
simulate "Release CI complete: every blocking job green" 0 moodle-release.yml ci-complete gate-core=success ci=success
simulate "Release CI complete: a failed 5.3 cell (ci=failure) blocks" 1 moodle-release.yml ci-complete gate-core=success ci=failure
simulate "Release CI complete: a failed quality gate (gate-core=failure) blocks" 1 moodle-release.yml ci-complete gate-core=failure ci=success
}

d=$(fresh migration)
mutate "$d" migration-v1.yml 'w[True]["workflow_dispatch"]["inputs"]["moodle"]["options"].append("MOODLE_404_STABLE")'
expect "V1 migration offers an undeclared release" 1 "selectable release MOODLE_404_STABLE is not declared" "$d"

d=$(fresh missing)
rm "$d/.github/workflows/playwright.yml"
expect "a missing workflow is a tool error, not a pass" 2 "cannot check" "$d"

d=$(fresh brokenjson)
echo '{' > "$d/.github/support-matrix.json"
expect "an unreadable contract is a tool error, not a pass" 2 "cannot check" "$d"

if [ "$failures" -ne 0 ]; then
    echo "$failures support-contract fixture(s) failed."
    exit 1
fi
echo "All support-contract fixtures passed."
