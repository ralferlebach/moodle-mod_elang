#!/usr/bin/env bash
# Negative and positive fixtures for the coverage tooling (#49 AK3, DoD2;
# #55 AK1, AK2, AK8, DoD4; Nachtrag Coveralls). Every case runs the real
# script against an isolated, synthetic input and checks its exit status (and,
# where it matters, its message). Needs bash, git and python3 only.
#
#   gate.py          scope thresholds, unclassified code, a new untested module,
#                    missing branch measurement, critical modules, diff gate,
#                    broken input is an error, not a pass; every branch outcome
#                    accounted for (none dropped), a never loaded file counts 0
#   select_runs.py   manual start without inputs on main/development, optional
#                    historical SHA, invalid SHA, tag, wrong branch,
#                    missing/red/in-progress runs, look-alike runs, automatic
#                    trigger with non-default SHA/branch, duplicate trigger,
#                    superseded commit
#   collect.py       manifest provenance (SHA, ref, run, attempt, repository,
#                    event, workflow), unexpected artefacts and files, missing
#                    artefacts and reports, absolute or unknown paths,
#                    determinism and no double weighting
#   upload_outcome.sh  verification of the validated report, failed upload is
#                    an external error distinct from the gate
#   coverage.yml     the selection expressions and permissions the Nachtrag fixes
#   mutation_report.py  score over non-equivalent mutants, unreviewed survivors
#                    and syntax errors fail, broken input is an error
#   check_exclusions.py  every istanbul/@codeCoverageIgnore hint listed one by
#                    one in branch_exclusions.json, no stale or reasonless entry
#   stryker_report.py  the same for Stryker; both reviewed lists complete
#   check_ela.py     ELA -> issue -> tests -> CI table: missing test file,
#                    test method, CI job or finding fail; document in step
#   mutation_report.py / stryker_report.py, fail closed (#49 AK4): empty run,
#                    nothing scored, inconsistent counts, skipped/pending
#                    mutants, tool or environment errors, scope mismatch,
#                    one review covering several places (occurrence.py),
#                    unapproved Ignored, CompileError without diagnostic,
#                    RuntimeError not the mutant's own
#   mutation_gate.py a required module's report missing or invalid fails;
#                    the workflow's mutation matrix equals mutation.json
#   quality_runs.py  ready/wait/fail on the runs of exactly this event and
#                    commit; look-alikes, push runs, forks, re-runs
#   collect.py       pull request merge ref and event
#   gate.py --baseline  no regression against the released baseline, at the
#                    precision of the recorded figure; --require-diff
#   diff_base.py     verified diff base for main, development and pull requests
#   quality_manifest.py  PASS only with both gates passed, a missing part fails
#
# Optional: with COVERALLS_REPORTER_BIN pointing at the coverage reporter the
# official action uses, the failed-upload case is also run against a local
# stub service answering 500. Without it that case is reported as NOT RUN
# (not counted as passed).
#
# Not part of the plugin: excluded from release archives by .gitattributes.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
repo=$(cd "$here/../.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"; [ -n "${stubpid:-}" ] && kill "$stubpid" 2>/dev/null' EXIT
fail=0
count=0
expect() { # expect WANTED-STATUS DESCRIPTION COMMAND...
  local want=$1 what=$2; shift 2
  "$@" > "$work/out" 2>&1; local got=$?
  count=$((count + 1))
  if [[ $got == "$want" ]]; then
    echo "ok   - $what (exit $got)"
  else
    echo "FAIL - $what: expected exit $want, got $got"; sed 's/^/       /' "$work/out"; fail=1
  fi
}
expect_out() { # expect_out PATTERN DESCRIPTION: the last command's output must match
  count=$((count + 1))
  if grep -Eq "$1" "$work/out"; then
    echo "ok   - $2"
  else
    echo "FAIL - $2: output does not match /$1/"; sed 's/^/       /' "$work/out"; fail=1
  fi
}

# ---------------------------------------------------------------- gate.py ---
fx=$work/repo
mkdir -p "$fx/classes" "$fx/amd/src" "$fx/js/src" "$fx/tests"
cat > "$fx/gate.json" <<'JSON'
{
  "scopes": {
    "php": {"include": ["classes/**/*.php", "lib.php"], "exclude": [], "lines": 90.0, "branches": 80.0},
    "amd": {"include": ["amd/src/**/*.js"], "lines": 90.0, "branches": 80.0}
  },
  "excluded": [{"glob": "tests/**", "reason": "tests"}, {"glob": "gate.json", "reason": "config"}],
  "critical": [{"name": "access checks", "scope": "php", "files": ["classes/access.php"], "lines": 100.0, "branches": 100.0}],
  "diff": {"lines": 95.0}
}
JSON
printf '<?php\nfunction a() {\n  if (x()) {\n    return 1;\n  }\n  return 2;\n}\n' > "$fx/classes/access.php"
printf '<?php\nfunction l() {\n  return 3;\n}\n' > "$fx/lib.php"
printf 'export const f = (x) => {\n  return x ? 1 : 2;\n};\n' > "$fx/amd/src/m.js"
printf '<?php // test\n' > "$fx/tests/t_test.php"
git -C "$fx" init -q && git -C "$fx" add -A && git -C "$fx" -c user.email=f@x -c user.name=f commit -qm base
base=$(git -C "$fx" rev-parse HEAD)
cat > "$work/full.lcov" <<'LCOV'
SF:classes/access.php
DA:3,2
DA:4,1
DA:6,1
BRDA:3,0,0,1
BRDA:3,0,1,1
end_of_record
SF:lib.php
DA:3,1
end_of_record
SF:amd/src/m.js
DA:1,1
DA:2,2
BRDA:2,0,0,1
BRDA:2,0,1,1
end_of_record
LCOV
g() { python3 -I "$here/gate.py" --config "$fx/gate.json" --root "$fx" "$@"; }
expect 0 "gate: complete, covered reports pass" g --lcov "$work/full.lcov" --require-branches php --require-branches amd

# DoD2: the security check is no longer tested (its true branch never taken).
sed 's/^BRDA:3,0,0,1$/BRDA:3,0,0,0/; s/^DA:4,1$/DA:4,0/' "$work/full.lcov" > "$work/untested-check.lcov"
expect 1 "gate: critical module with an untested access check fails" g --lcov "$work/untested-check.lcov" --require-branches php
expect_out 'critical module access checks: (lines|branches)' "gate: names the critical module"

# DoD2: a new module nobody tests. Not in the report at all ...
printf '<?php\nfunction n() {\n  return 4;\n}\n' > "$fx/classes/newmodule.php"
git -C "$fx" add -A
expect 1 "gate: new module missing from every report fails (denominator would shrink)" g --lcov "$work/full.lcov"
expect_out 'classes/newmodule.php: in scope php but in no report' "gate: names the missing module"
# ... or in it at 0 %: the diff gate refuses the new uncovered lines.
{ cat "$work/full.lcov"; printf 'SF:classes/newmodule.php\nDA:3,0\nend_of_record\n'; } > "$work/new0.lcov"
expect 1 "gate: new module at 0 % fails the diff gate" g --lcov "$work/new0.lcov" --diff-base "$base"
expect_out 'diff gate: 0.0% of 1 new or changed' "gate: diff gate counts the new executable line"
{ cat "$work/full.lcov"; printf 'SF:classes/newmodule.php\nDA:3,5\nend_of_record\n'; } > "$work/new1.lcov"
expect 0 "gate: new module with its line covered passes the diff gate" g --lcov "$work/new1.lcov" --diff-base "$base"
rm "$fx/classes/newmodule.php"; git -C "$fx" add -A

# A new top-level folder with code must not drop out of the denominator.
mkdir -p "$fx/newdir" && printf '<?php\necho 1;\n' > "$fx/newdir/x.php" && git -C "$fx" add -A
expect 1 "gate: code in no scope and not excluded with a reason fails" g --lcov "$work/full.lcov"
expect_out 'newdir/x.php: code file in no coverage scope' "gate: names the unclassified file"
git -C "$fx" rm -rq --cached newdir && rm -rf "$fx/newdir"

grep -v '^BRDA' "$work/full.lcov" > "$work/nobranches.lcov"
expect 1 "gate: branches required but not measured fails (never counted as covered)" g --lcov "$work/nobranches.lcov" --require-branches php
expect_out 'branches not measured' "gate: says branches were not measured"
sed 's/^DA:3,1$/DA:3,0/' "$work/full.lcov" > "$work/low.lcov"
expect 1 "gate: scope below its line threshold fails" g --lcov "$work/low.lcov"
printf 'SF:/home/runner/work/classes/access.php\nDA:3,1\nend_of_record\n' > "$work/abs.lcov"
expect 2 "gate: absolute path in a report is an input error" g --lcov "$work/abs.lcov"
printf 'garbage\n' > "$work/empty.lcov"
expect 2 "gate: report without records is an input error" g --lcov "$work/empty.lcov"
expect 2 "gate: missing report file is an input error" g --lcov "$work/does-not-exist.lcov"
expect 2 "gate: no report at all is an input error" g
expect 2 "gate: unknown diff base is an input error" g --lcov "$work/full.lcov" --diff-base 0123456789abcdef0123456789abcdef01234567
echo '<?xml version="1.0"?><coverage><project><file name="/x/plugin/classes/access.php"><line num="3" type="stmt" count="1"/><line num="2" type="method" count="9"/></file></project></coverage>' > "$work/c.xml"
expect 1 "gate: Clover input is read (statement lines only) and judged" g --clover "$work/c.xml" --strip /x/plugin/ --scope php
expect_out 'lib.php: in scope php but in no report' "gate: Clover paths are made relative with --strip"

# #49 AK1/AK2: no branch outcome is dropped by the gate. Every outcome of the
# reports is accounted for: judged here, or in a scope this run does not judge.
expect 0 "gate: outcomes of a scope not judged in this run are reported, not dropped" \
  g --lcov "$work/full.lcov" --scope php --require-branches php
expect_out 'Branch outcomes in the reports: 4/4 = php 2/2 \+ amd 2/2 \(scope not judged in this run\)' \
  "gate: reconciliation adds up to all outcomes of the reports"
{ cat "$work/full.lcov"; printf 'SF:tests/t_test.php\nDA:1,1\nBRDA:1,0,0,1\nBRDA:1,0,1,0\nend_of_record\n'; } > "$work/outside.lcov"
expect 1 "gate: branch outcomes of a file outside every scope fail" g --lcov "$work/outside.lcov"
expect_out 'tests/t_test.php: 2 branch outcomes in the reports, but the file belongs to no scope' \
  "gate: names the file outside every scope"
# A file nothing loaded: its outcomes are in the report with 0 (branches.php
# instruments every production file) and lower the figure.
printf '<?php\nfunction u() {\n  return x() ? 1 : 2;\n}\n' > "$fx/classes/unused.php"
git -C "$fx" add -A
{ cat "$work/full.lcov"; printf 'SF:classes/unused.php\nDA:3,0\nBRDA:3,0,0,0\nBRDA:3,0,1,0\nend_of_record\n'; } > "$work/unused.lcov"
expect 1 "gate: a never loaded file counts with 0 in the denominator" g --lcov "$work/unused.lcov" --scope php --require-branches php
expect_out 'scope php: branches 50.0% < 80.0% \(2/4\)' "gate: the never loaded file halves the branch figure"
rm "$fx/classes/unused.php"; git -C "$fx" add -A
printf '{"classes/access.php": [[0, 3, "if", 2, "x()"]]}\n' > "$work/branchmap.json"
expect 0 "gate: writes every outcome to outcomes.json" g --lcov "$work/full.lcov" --scope php --branchmap "$work/branchmap.json" --out "$work/gateout"
count=$((count + 1))
if python3 -I -c 'import json,sys; o=json.load(open(sys.argv[1])); assert len(o) == 4; a=[x for x in o if x["file"] == "classes/access.php"]; assert all(x["kind"] == "if" and x["expression"] == "x()" and x["judged"] for x in a); assert all(not x["judged"] and x["scope"] == "amd" for x in o if x["file"] == "amd/src/m.js")' "$work/gateout/outcomes.json"; then
  echo "ok   - gate: outcomes.json lists all 4 outcomes with scope, judged flag, kind and expression"
else
  echo "FAIL - gate: outcomes.json incomplete"; cat "$work/gateout/outcomes.json"; fail=1
fi

# The real configuration classifies every code file of this repository.
expect 1 "gate: real gate.json, empty report: every scope file is reported missing, none unclassified" \
  python3 -I "$here/gate.py" --config "$here/gate.json" --root "$repo" --lcov "$work/full.lcov"
if grep -q 'code file in no coverage scope' "$work/out"; then
  echo "FAIL - gate: the repository has unclassified code files:"; grep 'code file in no coverage scope' "$work/out"; fail=1
else
  echo "ok   - gate: the repository has no unclassified code file"
fi
count=$((count + 1))

# ---------------------------------------------------------- select_runs.py ---
SHA=1111111111111111111111111111111111111111
OLD=2222222222222222222222222222222222222222
R=owner/repo
run() { # run NAME PATH ID STATUS CONCLUSION [SHA] [BRANCH] [EVENT] [REPO] [UPDATED] [ATTEMPT]
  printf '{"name":"%s","path":"%s","id":%s,"run_number":%s,"run_attempt":%s,"status":"%s","conclusion":%s,"head_sha":"%s","head_branch":"%s","event":"%s","repository":{"full_name":"%s"},"head_repository":{"full_name":"%s"},"updated_at":"%s"}\n' \
    "$1" "$2" "$3" "$3" "${11:-1}" "$4" "$( [ -n "$5" ] && echo "\"$5\"" || echo null )" "${6:-$SHA}" "${7:-main}" "${8:-push}" "${9:-$R}" "${9:-$R}" "${10:-2026-12-09T10:00:00Z}"
}
main_ok() {
  run "Moodle Plugin Release CI" .github/workflows/moodle-release.yml 101 completed success
  run "Playwright" .github/workflows/playwright.yml 102 completed success "" "" "" "" 2026-12-09T10:05:00Z
  run "Coverage measurement" .github/workflows/coverage-measure.yml 103 completed success
}
dev_ok() {
  run "Moodle Plugin CI" .github/workflows/moodle-ci.yml 201 completed success "$1" development
  run "Playwright" .github/workflows/playwright.yml 202 completed success "$1" development "" "" 2026-12-09T10:09:00Z
  run "Coverage measurement" .github/workflows/coverage-measure.yml 203 completed success "$1" development
}
sel() { # sel RUNSFILE ARGS...
  local runs=$1; shift
  : > "$work/gh_output"; : > "$work/summary"
  python3 -I "$here/select_runs.py" --repository "$R" --runs "$runs" --output "$work/gh_output" \
    --summary "$work/summary" --selected "$work/selected.json" "$@"
}
ready_is() { grep -qx "ready=$1" "$work/gh_output"; }
main_ok > "$work/main.jsonl"
expect 0 "select: manual start without inputs on main (SHA = branch head)" \
  sel "$work/main.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch main --branch-head "$SHA"
count=$((count + 1)); if ready_is true && grep -qx "runs=101 102 103" "$work/gh_output"; then echo "ok   - select: main ready with runs 101 102 103"; else echo "FAIL - select: main not ready"; cat "$work/gh_output"; fail=1; fi
dev_ok "$SHA" > "$work/dev.jsonl"
expect 0 "select: manual start without inputs on development" \
  sel "$work/dev.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch development --branch-head "$SHA"
count=$((count + 1)); if ready_is true && grep -qx "branch=development" "$work/gh_output"; then echo "ok   - select: development ready"; else echo "FAIL - select: development not ready"; fail=1; fi
dev_ok "$OLD" > "$work/devold.jsonl"
expect 0 "select: manual start with an optional historical SHA of development" \
  sel "$work/devold.jsonl" --event workflow_dispatch --ref-type branch --sha "$OLD" --branch development --branch-head "$SHA"
cp "$work/gh_output" "$work/out"
expect_out "sha=$OLD" "select: the historical SHA, not the branch head, is selected"
count=$((count + 1)); if grep -q 'historical commit' "$work/summary"; then echo "ok   - select: historical start is labelled"; else echo "FAIL - select: no label"; fail=1; fi
expect 1 "select: invalid SHA refused" sel "$work/main.jsonl" --event workflow_dispatch --ref-type branch --sha abc123 --branch main
expect 1 "select: manual start on a tag refused" sel "$work/main.jsonl" --event workflow_dispatch --ref-type tag --sha "$SHA" --branch v2.1.0
expect_out 'select a branch, not a tag' "select: says a branch must be selected"
expect 1 "select: manual start on a branch without publication refused" sel "$work/main.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch feature/x
expect 0 "select: automatic trigger on such a branch is skipped, not an error" sel "$work/main.jsonl" --event workflow_run --sha "$SHA" --branch feature/x
count=$((count + 1)); if ready_is false && grep -q 'Not published' "$work/summary"; then echo "ok   - select: labelled not published"; else echo "FAIL - select: not labelled"; fail=1; fi
expect 1 "select: wrong branch — main runs offered for development are not used" sel "$work/main.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch development
grep -v Playwright "$work/main.jsonl" > "$work/missing.jsonl"
expect 1 "select: manual start with a missing required run fails" sel "$work/missing.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch main
expect_out 'Required successful test runs missing' "select: says which runs are missing"
expect 0 "select: automatic trigger with a missing run waits (not published, green)" sel "$work/missing.jsonl" --event workflow_run --sha "$SHA" --branch main --trigger-run 101
count=$((count + 1)); if ready_is false; then echo "ok   - select: nothing selected while waiting"; else echo "FAIL - select: selected while waiting"; fail=1; fi
sed 's/"id":102,"run_number":102,"run_attempt":1,"status":"completed","conclusion":"success"/"id":102,"run_number":102,"run_attempt":1,"status":"completed","conclusion":"failure"/' "$work/main.jsonl" > "$work/red.jsonl"
expect 1 "select: manual start with a red required run fails" sel "$work/red.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch main
sed 's/"id":102,"run_number":102,"run_attempt":1,"status":"completed","conclusion":"success"/"id":102,"run_number":102,"run_attempt":1,"status":"in_progress","conclusion":null/' "$work/main.jsonl" > "$work/running.jsonl"
expect 1 "select: manual start with a required run in progress fails" sel "$work/running.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch main
{ grep -v Playwright "$work/main.jsonl"; run "Playwright" .github/workflows/evil.yml 666 completed success; run "Playwright" .github/workflows/playwright.yml 667 completed success "$OLD"; run "Playwright" .github/workflows/playwright.yml 668 completed success "" "" pull_request; run "Playwright" .github/workflows/playwright.yml 669 completed success "" "" "" fork/repo; } > "$work/lookalike.jsonl"
expect 1 "select: look-alike runs (other file, commit, event, fork) never stand in" sel "$work/lookalike.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch main
dev_ok "$OLD" > "$work/auto.jsonl"
expect 0 "select: automatic trigger for development at a non-default SHA selects that SHA and branch" \
  sel "$work/auto.jsonl" --event workflow_run --sha "$OLD" --branch development --branch-head "$OLD" --trigger-run 202
count=$((count + 1)); if grep -qx "sha=$OLD" "$work/gh_output" && grep -qx "branch=development" "$work/gh_output" && ready_is true; then echo "ok   - select: auto trigger collects $OLD on development"; else echo "FAIL - select: wrong auto selection"; cat "$work/gh_output"; fail=1; fi
expect 0 "select: duplicate automatic trigger steps aside" sel "$work/auto.jsonl" --event workflow_run --sha "$OLD" --branch development --branch-head "$OLD" --trigger-run 201
count=$((count + 1)); if ready_is false && grep -q 'steps aside' "$work/summary"; then echo "ok   - select: step-aside labelled not published"; else echo "FAIL - select: duplicate not labelled"; fail=1; fi
expect 0 "select: automatic trigger for a superseded commit is not published as current" sel "$work/auto.jsonl" --event workflow_run --sha "$OLD" --branch development --branch-head "$SHA" --trigger-run 202
count=$((count + 1)); if ready_is false && grep -q 'no longer the head' "$work/summary"; then echo "ok   - select: superseded commit labelled"; else echo "FAIL - select: superseded not labelled"; fail=1; fi
{ main_ok; run "Playwright" .github/workflows/playwright.yml 104 completed success "" "" "" "" 2026-12-09T11:00:00Z 2; } > "$work/rerun.jsonl"
expect 0 "select: the newest run of a workflow counts" sel "$work/rerun.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch main --branch-head "$SHA"
count=$((count + 1)); if grep -qx "attempts=101=1 104=2 103=1" "$work/gh_output"; then echo "ok   - select: run 104 attempt 2 chosen"; else echo "FAIL - select: wrong run/attempt"; cat "$work/gh_output"; fail=1; fi

# -------------------------------------------------------------- collect.py ---
src=$work/src
mkdir -p "$src/classes" "$src/amd/src" "$src/tests/coverage"
printf '<?php\n' > "$src/classes/a.php"; printf '<?php\n' > "$src/lib.php"; printf 'x\n' > "$src/amd/src/m.js"
printf '<?php\n' > "$src/tests/generator.php"
cp "$fx/gate.json" "$src/tests/coverage/gate.json"
sel "$work/main.jsonl" --event workflow_dispatch --ref-type branch --sha "$SHA" --branch main --branch-head "$SHA" > /dev/null
cp "$work/selected.json" "$work/main-selected.json"
manifest() { # manifest DIR NAME REPORT WORKFLOW RUN [key=value overrides...]
  local dir=$1 name=$2 report=$3 workflow=$4 runid=$5; shift 5
  local -A m=([report]=$report [sha]=$SHA [ref]=refs/heads/main [workflow]=$workflow [run_id]=$runid [run_attempt]=1
              [job]=job [repository]=$R [event]=push [moodle]=MOODLE_503_STABLE)
  for kv in "$@"; do m[${kv%%=*}]=${kv#*=}; done
  for k in report sha ref workflow run_id run_attempt job repository event moodle; do echo "$k=${m[$k]}"; done > "$dir/$name.manifest"
}
mkreports() {
  rm -rf "$work/reports"
  local a=$work/reports/101/coverage-MOODLE_503_STABLE p=$work/reports/102/coverage-playwright b=$work/reports/103/coverage-php-branches
  mkdir -p "$a" "$p" "$b"
  printf '<?xml version="1.0"?><coverage><project><file name="classes/a.php"><line num="2" type="stmt" count="1"/><line num="3" type="stmt" count="0"/></file><file name="lib.php"><line num="2" type="stmt" count="0"/></file><file name="tests/generator.php"><line num="1" type="stmt" count="1"/></file></project></coverage>\n' > "$a/phpunit.xml"
  printf 'SF:classes/a.php\nDA:3,4\nDA:4,0\nend_of_record\n' > "$a/behat.lcov"
  printf 'SF:classes/a.php\nBRDA:3,0,0,0\nBRDA:3,0,1,1\nend_of_record\n' > "$a/behatbranches.lcov"
  printf 'SF:amd/src/m.js\nDA:1,1\nBRDA:1,0,0,1\nBRDA:1,0,1,0\nend_of_record\n' > "$a/jest.lcov"
  printf 'SF:lib.php\nDA:2,1\nend_of_record\n' > "$p/playwright.lcov"
  printf 'SF:lib.php\nBRDA:2,0,0,1\nBRDA:2,0,1,0\nend_of_record\n' > "$p/playwrightbranches.lcov"
  printf 'SF:classes/a.php\nBRDA:3,0,0,1\nBRDA:3,0,1,0\nend_of_record\n' > "$b/phpbranches.lcov"
  manifest "$a" phpunit phpunit.xml "Moodle Plugin Release CI" 101
  manifest "$a" behat behat.lcov "Moodle Plugin Release CI" 101
  manifest "$a" behatbranches behatbranches.lcov "Moodle Plugin Release CI" 101
  manifest "$a" jest jest.lcov "Moodle Plugin Release CI" 101
  manifest "$p" playwright playwright.lcov Playwright 102
  manifest "$p" playwrightbranches playwrightbranches.lcov Playwright 102
  manifest "$b" phpbranches phpbranches.lcov "Coverage measurement" 103
}
c() {
  python3 -I "$here/collect.py" --reports "$work/reports" --src "$src" --sha "$SHA" --branch main --repository "$R" \
    --selected "$work/main-selected.json" --config "$src/tests/coverage/gate.json" --out "$work/merged.lcov" --manifest "$work/publish.json"
}
mkreports
expect 0 "collect: the expected artefacts of the selected runs are accepted" c
cp "$work/merged.lcov" "$work/merged1.lcov"
count=$((count + 1))
if grep -q 'tests/generator.php' "$work/publish.json" && ! grep -q 'SF:tests/generator.php' "$work/merged.lcov"; then
  echo "ok   - collect: out-of-scope paths are dropped and listed in the manifest"; else echo "FAIL - collect: out-of-scope handling"; fail=1; fi
count=$((count + 1))
# classes/a.php: PHPUnit lines 2,3 + Behat 3,4 -> one record with lines 2,3,4; 3 counted once.
if [ "$(awk '/^SF:classes\/a.php/{f=1} f&&/^LF:/{print; exit}' "$work/merged.lcov")" = "LF:3" ] \
   && [ "$(grep -c '^SF:classes/a.php' "$work/merged.lcov")" = 1 ]; then
  echo "ok   - collect: a file measured by several suites counts once (no double weighting)"; else echo "FAIL - collect: double weighting"; cat "$work/merged.lcov"; fail=1; fi
expect 0 "collect: second run on the same input" c
count=$((count + 1)); if cmp -s "$work/merged.lcov" "$work/merged1.lcov"; then echo "ok   - collect: output is byte-identical (deterministic)"; else echo "FAIL - collect: not deterministic"; fail=1; fi
mkreports; manifest "$work/reports/102/coverage-playwright" playwright playwright.lcov Playwright 102 sha=$OLD
expect 1 "collect: report of another commit refused" c
expect_out "sha='$OLD'" "collect: names the wrong SHA"
mkreports; manifest "$work/reports/102/coverage-playwright" playwright playwright.lcov Playwright 102 ref=refs/heads/feature
expect 1 "collect: report of another ref refused" c
mkreports; manifest "$work/reports/102/coverage-playwright" playwright playwright.lcov Playwright 999
expect 1 "collect: report claiming another run refused" c
mkreports; manifest "$work/reports/102/coverage-playwright" playwright playwright.lcov Playwright 102 run_attempt=0
expect 1 "collect: report from an earlier run attempt refused" c
mkreports; manifest "$work/reports/102/coverage-playwright" playwright playwright.lcov Playwright 102 repository=fork/repo
expect 1 "collect: report from another repository refused" c
mkreports; manifest "$work/reports/102/coverage-playwright" playwright playwright.lcov Playwright 102 event=pull_request
expect 1 "collect: report from a pull request run refused" c
mkreports; manifest "$work/reports/102/coverage-playwright" playwright playwright.lcov "Moodle Plugin CI" 102
expect 1 "collect: report claiming another workflow refused" c
mkreports; mkdir -p "$work/reports/102/coverage-evil" && printf 'SF:lib.php\nDA:2,1\nend_of_record\n' > "$work/reports/102/coverage-evil/x.lcov"
expect 1 "collect: unexpected artefact refused" c
expect_out "unexpected artefact 'coverage-evil'" "collect: names the unexpected artefact"
mkreports; printf '#!/bin/sh\n' > "$work/reports/101/coverage-MOODLE_503_STABLE/run.sh"
expect 1 "collect: unexpected file inside an artefact refused" c
mkreports; ln -s /etc/passwd "$work/reports/101/coverage-MOODLE_503_STABLE/link"
expect 1 "collect: symbolic link inside an artefact refused" c
mkreports; rm -rf "$work/reports/102"
expect 1 "collect: missing artefact refused (nothing is uploaded)" c
mkreports; rm "$work/reports/101/coverage-MOODLE_503_STABLE/behat.lcov"
expect 1 "collect: missing report refused" c
mkreports; rm "$work/reports/102/coverage-playwright/playwrightbranches.lcov" "$work/reports/102/coverage-playwright/playwrightbranches.manifest"
expect 1 "collect: missing branch report of a browser suite refused (entry points unmeasured)" c
expect_out 'playwrightbranches.lcov or its manifest missing' "collect: names the missing branch report"
mkreports
expect 0 "collect: branch reports of both browser suites merged" c
count=$((count + 1))
# classes/a.php: PHPUnit branch 0 taken, Behat branch 1 taken -> both outcomes covered once.
if grep -q '^BRDA:3,0,0,1$' "$work/merged.lcov" && grep -q '^BRDA:3,0,1,1$' "$work/merged.lcov" \
   && grep -q '^BRDA:2,0,0,1$' "$work/merged.lcov"; then
  echo "ok   - collect: browser branch outcomes are merged per outcome with the PHPUnit ones"; else echo "FAIL - collect: branch merge"; cat "$work/merged.lcov"; fail=1; fi
mkreports; mkdir -p "$work/reports/555/coverage-phpunit"
expect 1 "collect: artefacts of a run nobody selected refused" c
mkreports; printf 'SF:/home/runner/work/lib.php\nDA:2,1\nend_of_record\n' > "$work/reports/102/coverage-playwright/playwright.lcov"
expect 1 "collect: absolute path refused" c
mkreports; printf 'SF:classes/ghost.php\nDA:2,1\nend_of_record\n' > "$work/reports/102/coverage-playwright/playwright.lcov"
expect 1 "collect: path that does not exist at the tested commit refused" c
mkreports; printf 'SF:../../etc/passwd\nDA:2,1\nend_of_record\n' > "$work/reports/102/coverage-playwright/playwright.lcov"
expect 1 "collect: path escaping the checkout refused" c
mkreports; printf '<?php\n' > "$src/classes/b.php"
expect 1 "collect: production file in no report refused (figure would cover less code)" c
expect_out 'production files in no report: classes/b.php' "collect: names the file no report covers"
rm "$src/classes/b.php"
mkreports
expect 1 "collect: branch other than main/development refused" \
  python3 -I "$here/collect.py" --reports "$work/reports" --src "$src" --sha "$SHA" --branch feature --repository "$R" \
    --selected "$work/main-selected.json" --config "$src/tests/coverage/gate.json" --out "$work/m.lcov" --manifest "$work/p.json"

# ------------------------------------------------------- upload_outcome.sh ---
mkreports; c > /dev/null 2>&1
expect 0 "upload: the validated report passes verification" bash "$here/upload_outcome.sh" verify "$work/merged.lcov" "$work/publish.json"
echo "DA:99,1" >> "$work/merged.lcov"
expect 2 "upload: a report changed after validation is not sent (internal error)" bash "$here/upload_outcome.sh" verify "$work/merged.lcov" "$work/publish.json"
expect 0 "upload: successful upload reported as published" bash "$here/upload_outcome.sh" outcome success "$work/publish.json"
expect 3 "upload: failed upload is an external error (exit 3)" bash "$here/upload_outcome.sh" outcome failure "$work/publish.json"
expect_out 'Coveralls \(external service\)' "upload: message names the external service"
expect_out 'not a coverage result' "upload: message separates it from the coverage result"
expect_out 'internal coverage gate .* separate result' "upload: message points to the separate internal gate"
expect_out 'badge still shows an older build' "upload: message says nothing current was published"
expect 3 "upload: cancelled upload is an external error" bash "$here/upload_outcome.sh" outcome cancelled "$work/publish.json"
expect 3 "upload: missing outcome is an external error, never success" bash "$here/upload_outcome.sh" outcome "" "$work/publish.json"

if [ -n "${COVERALLS_REPORTER_BIN:-}" ] && [ -x "$COVERALLS_REPORTER_BIN" ]; then
  # The reporter the official action runs, against a local service that fails.
  port=$(python3 -I -c 'import socket; s=socket.socket(); s.bind(("127.0.0.1",0)); print(s.getsockname()[1])')
  python3 -I -c '
import http.server, sys
class H(http.server.BaseHTTPRequestHandler):
    def do_POST(self):
        self.rfile.read(int(self.headers.get("Content-Length", 0) or 0))
        self.send_response(500); self.end_headers(); self.wfile.write(b"{\"message\":\"service failure\"}")
    do_GET = do_POST
    def log_message(self, *a): pass
http.server.HTTPServer(("127.0.0.1", int(sys.argv[1])), H).serve_forever()' "$port" &
  stubpid=$!
  sleep 1
  mkreports; c > /dev/null 2>&1
  ( cd "$src" && git init -q 2>/dev/null; COVERALLS_ENDPOINT="http://127.0.0.1:$port" COVERALLS_REPO_TOKEN=fixture-dummy \
      COVERALLS_GIT_COMMIT="$SHA" COVERALLS_GIT_BRANCH=main GITHUB_ACTIONS= CI= \
      timeout 60 "$COVERALLS_REPORTER_BIN" report "$work/merged.lcov" --format=lcov --base-path="$src" --no-logo ) > "$work/out" 2>&1
  rc=$?
  sed 's/^/       reporter: /' "$work/out"
  count=$((count + 1))
  if [ "$rc" -ne 0 ]; then echo "ok   - upload: real reporter against a failing service exits non-zero ($rc)"; else echo "FAIL - upload: reporter exit 0 against a failing service"; fail=1; fi
  outcome=$([ "$rc" -eq 0 ] && echo success || echo failure)
  expect 3 "upload: that failure becomes the external error" bash "$here/upload_outcome.sh" outcome "$outcome" "$work/publish.json"
else
  echo "NOT RUN - upload: real reporter against a failing stub service (set COVERALLS_REPORTER_BIN); not counted"
fi

# ------------------------------------------------------------ coverage.yml ---
wf=$repo/.github/workflows/coverage.yml
check_wf() { # check_wf DESCRIPTION FIXED-STRING
  count=$((count + 1))
  if grep -qF -- "$2" "$wf"; then echo "ok   - coverage.yml: $1"; else echo "FAIL - coverage.yml: $1 (missing: $2)"; fail=1; fi
}
check_wf "SHA from the triggering run, the optional input, or the selected ref" 'SHA: ${{ github.event.workflow_run.head_sha || inputs.sha || github.sha }}'
check_wf "branch from the triggering run or the selected ref" 'BRANCH: ${{ github.event.workflow_run.head_branch || github.ref_name }}'
check_wf "concurrency per branch and commit" 'group: coverage-${{ github.event.workflow_run.head_branch || github.ref_name }}-${{ github.event.workflow_run.head_sha || inputs.sha || github.sha }}'
check_wf "manual input sha is optional" 'required: false'
check_wf "tag refs refused on manual start" 'GITHUB_REF_TYPE" != branch'
check_wf "runs filtered by head_sha, branch and push" '-f head_sha="$SHA" -f branch="$BRANCH" -f event=push'
check_wf "paginated run query" 'gh api --paginate --method GET'
check_wf "official Coveralls action pinned by commit" 'coverallsapp/github-action@8d6379e14d29928660c4ba802d8e85393440b329'
check_wf "only the workflow token for Coveralls" 'github-token: ${{ secrets.GITHUB_TOKEN }}'
check_wf "build attributed to the tested commit" 'git-commit: ${{ needs.collect.outputs.sha }}'
check_wf "branches of the entry points are required, never assumed" '--require-branches php_entry'
count=$((count + 1))
if python3 -I - "$wf" <<'PY'
import re, sys
text = open(sys.argv[1]).read()
secrets = set(re.findall(r'secrets\.([A-Z_]+)', text))
assert secrets == {'GITHUB_TOKEN'}, secrets
assert 'inputs.branch' not in text
assert re.search(r'^permissions:\n  contents: read\n(?!  )', text, re.M), 'top-level permissions'
for line in re.findall(r'uses: (\S+)', text):
    assert re.search(r'@[0-9a-f]{40}$', line), f'not pinned by SHA: {line}'
assert text.count('persist-credentials: false') == text.count('actions/checkout@'), 'checkout keeps credentials'
assert 'pull_request' not in re.search(r'\non:\n(.*?)\n\S', text, re.S).group(1)
PY
then echo "ok   - coverage.yml: only GITHUB_TOKEN, no branch input, no pull_request trigger, read-only default, SHA-pinned actions, no persisted credentials"
else echo "FAIL - coverage.yml: secret/trigger check"; fail=1; fi

# mutation_report.py: score over non-equivalent mutants, unreviewed survivors block;
# a run that proves nothing fails closed (#49 AK4).
mx="$work/mutation"
mkdir -p "$mx"
python3 -I - "$mx" <<'PY'
import json, sys
out = sys.argv[1]
def mutant(line, original, mutated, name='LogicalNot', path='classes/access.php', output=''):
    return {'mutator': {'mutatorName': name, 'originalFilePath': f'/m/mod/elang/{path}',
                        'originalStartLine': line},
            'diff': f'--- Original\n+++ New\n@@ @@\n-        {original}\n+        {mutated}\n',
            'processOutput': output}
def log(name, escaped, killed, syntax=0, errored=(), skipped=0, total=None, lists=True):
    killedlist = [mutant(9, 'return 1;', 'return 0;', 'DecrementInteger')] * killed
    stats = {'totalMutantsCount': killed + len(escaped) + syntax + len(errored) + skipped,
             'killedCount': killed, 'escapedCount': len(escaped), 'notCoveredCount': 0, 'timeOutCount': 0,
             'errorCount': len(errored), 'syntaxErrorCount': syntax, 'skippedCount': skipped, 'ignoredCount': 0}
    if total is not None:
        stats['totalMutantsCount'] = total
    data = {'stats': stats, 'escaped': escaped, 'uncovered': [], 'timeouted': [], 'errored': list(errored),
            'syntaxErrors': [mutant(4, 'a;', 'a', 'X')] * syntax, 'ignored': []}
    data['killed'] = killedlist if lists else []
    json.dump(data, open(f'{out}/{name}.json', 'w'))
cast = mutant(7, 'return (int) $a;', 'return $a;', 'CastInt')
check = mutant(3, 'if (!has_capability($c)) {', 'if (has_capability($c)) {')
log('reviewed', [cast], 9)
log('unreviewed', [cast, check], 9)
log('syntax', [], 9, syntax=1)
log('empty', [], 0)
log('allequivalent', [cast], 0)
log('inconsistent', [cast], 9, lists=False)
log('skipped', [cast], 9, skipped=2)
log('toolerror', [cast], 8, errored=[mutant(5, 'x;', 'y;', 'X', output='PHP Warning: pg_connect(): Connection refused')])
log('mutanterror', [cast], 8, errored=[mutant(5, 'x;', 'y;', 'X', output='PHP Fatal error: Uncaught TypeError in classes/access.php')])
log('foreign', [cast, mutant(2, 'a;', 'b;', 'X', path='classes/other.php')], 9)
json.dump({'modules': {'access': [{'file': 'classes/access.php', 'line': 1, 'mutator': 'CastInt',
                                   'original': 'return (int) $a;', 'mutated': 'return $a;', 'reason': 'x'}]}},
          open(f'{out}/equivalents.json', 'w'))
json.dump({'min_msi': 90, 'modules': {'access': {'sources': ['classes/access.php'], 'tests': []}}},
          open(f'{out}/mutation.json', 'w'))
PY
mr() { python3 -I "$here/mutation_report.py" "$mx/$1.json" access "$mx/equivalents.json" 90 "$mx/mutation.json"; }
expect 0 "mutation: reviewed equivalent survivor passes, scored over non-equivalent mutants" mr reviewed
expect_out 'non-equivalent mutants 100.00 %' "mutation: reports the score over non-equivalent mutants"
expect 1 "mutation: a surviving check that nobody reviewed fails" mr unreviewed
expect_out 'UNREVIEWED classes/access.php:3 LogicalNot' "mutation: names the unreviewed survivor"
expect 1 "mutation: a mutant with a syntax error is a tool failure, not a pass" mr syntax
expect 2 "mutation: unreadable log is an input error" python3 -I "$here/mutation_report.py" "$mx/none.json" access "$mx/equivalents.json" 90
expect 1 "mutation: an empty run (no mutant) is no pass" mr empty
expect_out 'INVALID RUN: no mutant at all' "mutation: says the run is empty"
expect 1 "mutation: only reviewed equivalents, nothing scored, is no 100 %" mr allequivalent
expect_out 'no non-equivalent mutant left to score' "mutation: says nothing was scored"
expect 1 "mutation: counts that disagree with the listed mutants fail" mr inconsistent
expect_out 'killedCount = 9, but 0 mutants listed' "mutation: names the inconsistent count"
expect 1 "mutation: skipped mutants leave the denominator only as a failure" mr skipped
expect 1 "mutation: an errored mutant showing an environment failure invalidates the run" mr toolerror
expect_out 'tool or environment failure' "mutation: names the environment failure"
expect 0 "mutation: an errored mutant failing on its own change counts as detected" mr mutanterror
expect 1 "mutation: mutants outside the module's sources fail the scope check" mr foreign
expect_out 'mutants outside the module: classes/other.php' "mutation: names the foreign file"
# The same reviewed code in two functions of a file (#49 AK4): bound to its place.
ar=$mx/root
mkdir -p "$ar/tests/coverage" "$ar/classes"
printf '<?php\nfunction one($a) {\n    return (int) $a;\n}\nfunction two($a) {\n    return (int) $a;\n}\n' > "$ar/classes/access.php"
python3 -I - "$mx" "$ar" <<'PY'
import json, sys
mx, root = sys.argv[1], sys.argv[2]
def mutant(line):
    return {'mutator': {'mutatorName': 'CastInt', 'originalFilePath': '/m/mod/elang/classes/access.php',
                        'originalStartLine': line},
            'diff': '--- Original\n+++ New\n@@ @@\n-    return (int) $a;\n+    return $a;\n', 'processOutput': ''}
kill = {'mutator': {'mutatorName': 'X', 'originalFilePath': '/m/mod/elang/classes/access.php', 'originalStartLine': 2},
        'diff': '--- Original\n+++ New\n@@ @@\n-function one($a) {\n+function one($b) {\n', 'processOutput': ''}
stats = {'totalMutantsCount': 11, 'killedCount': 9, 'escapedCount': 2, 'notCoveredCount': 0, 'timeOutCount': 0,
         'errorCount': 0, 'syntaxErrorCount': 0, 'skippedCount': 0, 'ignoredCount': 0}
json.dump({'stats': stats, 'escaped': [mutant(3), mutant(6)], 'killed': [kill] * 9, 'uncovered': [], 'timeouted': [],
           'errored': [], 'syntaxErrors': [], 'ignored': []}, open(f'{mx}/twice.json', 'w'))
json.dump({'min_msi': 90, 'modules': {'access': {'sources': ['classes/access.php'], 'tests': []}}},
          open(f'{root}/tests/coverage/mutation.json', 'w'))
entry = {'file': 'classes/access.php', 'line': 3, 'mutator': 'CastInt', 'original': 'return (int) $a;',
         'mutated': 'return $a;', 'reason': 'x'}
for name, entries in (('unbound', [entry]), ('one', [dict(entry, function='one')]),
                      ('both', [dict(entry, function='one'), dict(entry, line=6, function='two')])):
    json.dump({'modules': {'access': entries}}, open(f'{mx}/eq-{name}.json', 'w'))
PY
mt() { python3 -I "$here/mutation_report.py" "$mx/twice.json" access "$mx/eq-$1.json" 0 "$ar/tests/coverage/mutation.json"; }
expect 1 "mutation: one review for the same code in two functions covers neither place" mt unbound
expect_out 'UNREVIEWED classes/access.php:3 CastInt in one' "mutation: names the place by its function"
expect 1 "mutation: a review bound to one function does not cover the other" mt one
expect_out 'UNREVIEWED classes/access.php:6 CastInt in two' "mutation: names the uncovered place"
expect 0 "mutation: each place reviewed and bound passes" mt both

# ------------------------------------------------------ check_exclusions.py ---
# #49 AK2: every coverage exclusion is listed one by one; no hint outside the list.
expect 0 "exclusions: every exclusion of the repository is listed individually" python3 -I "$here/check_exclusions.py" "$repo"
xx=$work/excl
mkdir -p "$xx/tests/coverage" "$xx/js/src" "$xx/classes"
cp "$here/gate.json" "$xx/tests/coverage/gate.json"
# The hint is assembled so that this fixture is not itself a suppression
# (tools/suppression_inventory.py scans every tracked file).
hint='/* istanbul'' ignore if */'
printf 'export const f = (a?: number) => {\n    %s\n    if (a === undefined) {\n        return 0;\n    }\n    return a;\n};\n' "$hint" > "$xx/js/src/f.ts"
printf '<?php\nfunction g() {\n    return 1;\n}\n' > "$xx/classes/g.php"
git -C "$xx" init -q && git -C "$xx" add -A
excl() { python3 -I - "$xx/tests/coverage/branch_exclusions.json" "$1" <<'PY'
import json, sys
entry = {'file': 'js/src/f.ts', 'line': 2, 'hint': '/* istanbul' + ' ignore if */', 'code': 'if (a === undefined) {',
         'outcome': 'then', 'category': 'c', 'reason': 'r'}
data = {'categories': {'c': 'category'}, 'outcomes': [], 'istanbul': [entry], 'php_ignore': []}
exec(sys.argv[2])
json.dump(data, open(sys.argv[1], 'w'))
PY
}
excl ""
expect 0 "exclusions: a listed hint passes" python3 -I "$here/check_exclusions.py" "$xx"
excl "data['istanbul'] = []"
expect 1 "exclusions: a hint in the code that is not listed fails" python3 -I "$here/check_exclusions.py" "$xx"
expect_out 'js/src/f.ts:2: istanbul hint not listed' "exclusions: names the unlisted hint"
excl "entry['code'] = 'if (a === null) {'"
expect 1 "exclusions: a listed hint whose guarded code changed fails" python3 -I "$here/check_exclusions.py" "$xx"
excl "entry['reason'] = ''"
expect 1 "exclusions: an entry without a reason fails" python3 -I "$here/check_exclusions.py" "$xx"
excl "data['outcomes'] = [{'file': 'classes/g.php', 'line': 2, 'kind': 'if', 'expression': 'x', 'outcome': 0, 'category': 'nope', 'reason': 'r'}]"
expect 1 "exclusions: a PHP outcome with an unknown category fails" python3 -I "$here/check_exclusions.py" "$xx"
excl ""
printf '<?php\nfunction g() {\n    // @%sStart\n    return 1;\n}\n' 'codeCoverage''Ignore' > "$xx/classes/g.php"
expect 1 "exclusions: @codeCoverageIgnore in production PHP that is not listed fails" python3 -I "$here/check_exclusions.py" "$xx"
expect_out 'classes/g.php:3: @codeCoverageIgnore hint not listed' "exclusions: names the PHP ignore"

# -------------------------------------------------------- stryker_report.py ---
# #49 AK4: Stryker survivors are reviewed equivalents or fail; same rule as Infection.
sx=$work/stryker
mkdir -p "$sx"
python3 -I - "$sx" <<'PY'
import json, sys
out = sys.argv[1]
source = 'export const f = (a) => {\n    if (a > 1) {\n        return true;\n    }\n    return false;\n};\n'
def mutant(status, mutator, line, c1, c2, replacement):
    return {'id': '1', 'status': status, 'mutatorName': mutator, 'replacement': replacement,
            'location': {'start': {'line': line, 'column': c1}, 'end': {'line': line, 'column': c2}}}
def report(name, mutants):
    json.dump({'schemaVersion': '1', 'files': {'amd/src/m.js': {'language': 'javascript', 'source': source,
               'mutants': mutants}}}, open(f'{out}/{name}.json', 'w'))
killed = [mutant('Killed', 'ConditionalExpression', 2, 9, 14, 'true')] * 18
eq = mutant('Survived', 'EqualityOperator', 2, 9, 14, 'a >= 1')
report('reviewed', killed + [eq, mutant('Timeout', 'BooleanLiteral', 3, 16, 20, 'false')])
report('unreviewed', killed + [eq, mutant('NoCoverage', 'BooleanLiteral', 5, 12, 17, 'true')])
report('empty', [mutant('RuntimeError', 'BooleanLiteral', 5, 12, 17, 'true')])
report('pending', killed + [mutant('Pending', 'BooleanLiteral', 5, 12, 17, 'true')])
crash = dict(mutant('RuntimeError', 'BooleanLiteral', 5, 12, 17, 'true'),
             statusReason='Test runner crashed: /tmp/sandbox/amd/src/m.js:5 TypeError')
report('crash', killed + [crash])
envfail = dict(mutant('RuntimeError', 'BooleanLiteral', 5, 12, 17, 'true'), statusReason='spawn ENOMEM')
report('envfail', killed + [envfail])
report('compile', killed + [dict(mutant('CompileError', 'BooleanLiteral', 5, 12, 17, 'true'),
                                 statusReason="error TS2322: Type 'boolean' is not assignable to type 'never'.")])
report('compilebare', killed + [mutant('CompileError', 'BooleanLiteral', 5, 12, 17, 'true')])
hitlimit = dict(mutant('RuntimeError', 'BooleanLiteral', 5, 12, 17, 'true'),
                statusReason="Error: Stryker: Hit count limit reached (100000)")
report('hitlimit', killed + [hitlimit])
otherfile = dict(mutant('RuntimeError', 'BooleanLiteral', 5, 12, 17, 'true'),
                 statusReason='Test runner crashed: /tmp/sandbox/amd/src/other.js:3 TypeError')
report('otherfile', killed + [otherfile])
report('ignored', killed + [eq, dict(mutant('Ignored', 'BooleanLiteral', 5, 12, 17, 'true'), statusReason='Ignored')])
json.dump({'modules': {'m': [{'file': 'amd/src/m.js', 'line': 2, 'mutator': 'EqualityOperator', 'code': 'if (a > 1) {',
           'original': 'a > 1', 'mutated': 'a >= 1', 'reason': 'x'}]},
           'ignored': {'m': [{'file': 'amd/src/m.js', 'line': 5, 'mutator': 'BooleanLiteral', 'code': 'return false;',
                              'original': 'false', 'mutated': 'true', 'reason': 'approved exclusion'}]}},
          open(f'{out}/equivalents-ignored.json', 'w'))
# The same reviewed code in two functions: each place needs its own review.
twice = ('export const f = (a) => {\n    if (a > 1) {\n        return true;\n    }\n};\n'
         'export const g = (a) => {\n    if (a > 1) {\n        return false;\n    }\n};\n')
json.dump({'schemaVersion': '1', 'files': {'amd/src/m.js': {'language': 'javascript', 'source': twice,
           'mutants': killed + [mutant('Survived', 'EqualityOperator', 2, 9, 14, 'a >= 1'),
                                mutant('Survived', 'EqualityOperator', 7, 9, 14, 'a >= 1')]}}},
          open(f'{out}/twice.json', 'w'))
entry = {'file': 'amd/src/m.js', 'line': 2, 'mutator': 'EqualityOperator', 'code': 'if (a > 1) {',
         'original': 'a > 1', 'mutated': 'a >= 1', 'reason': 'x'}
json.dump({'modules': {'m': [entry]}}, open(f'{out}/eq-unbound.json', 'w'))
json.dump({'modules': {'m': [dict(entry, function='f')]}}, open(f'{out}/eq-f.json', 'w'))
json.dump({'modules': {'m': [dict(entry, function='f'), dict(entry, line=7, function='g')]}},
          open(f'{out}/eq-fg.json', 'w'))
json.dump({'mutate': ['amd/src/m.js', 'amd/src/n.js:1-9']}, open(f'{out}/conf-missing.json', 'w'))
json.dump({'mutate': ['amd/src/m.js']}, open(f'{out}/conf.json', 'w'))
json.dump({'modules': {'m': [{'file': 'amd/src/m.js', 'line': 2, 'mutator': 'EqualityOperator', 'code': 'if (a > 1) {',
           'original': 'a > 1', 'mutated': 'a >= 1', 'reason': 'x'}]}}, open(f'{out}/equivalents.json', 'w'))
PY
sr() { python3 -I "$here/stryker_report.py" "$sx/$1.json" m "$sx/equivalents.json" 90; }
expect 0 "stryker: reviewed equivalent survivor passes, scored over non-equivalent mutants" sr reviewed
expect_out 'non-equivalent mutants 100.00 %' "stryker: reports the score over non-equivalent mutants"
expect 1 "stryker: an unreviewed survivor (also without coverage) fails" sr unreviewed
expect_out 'UNREVIEWED amd/src/m.js:5 BooleanLiteral \(NoCoverage\): false => true' "stryker: names the unreviewed survivor"
expect 1 "stryker: a report without a valid mutant is no pass" sr empty
expect 2 "stryker: unreadable report is an input error" python3 -I "$here/stryker_report.py" "$sx/none.json" m "$sx/equivalents.json" 90
expect 1 "stryker: a Pending mutant (never ran) invalidates the run" sr pending
expect_out "status 'Pending'" "stryker: names the pending mutant"
expect 0 "stryker: a RuntimeError the mutant causes in its own file counts as detected" sr crash
expect 1 "stryker: a RuntimeError of the tool or environment invalidates the run" sr envfail
expect_out 'tool or environment' "stryker: names the environment failure"
expect 0 "stryker: a CompileError with a compiler diagnostic is counted and listed, not silently dropped" sr compile
expect_out 'not scored: 1 CompileError' "stryker: lists the compile error"
expect 1 "stryker: a CompileError without a compiler diagnostic invalidates the run" sr compilebare
expect 0 "stryker: Stryker's endless-loop guard (hit count limit) counts as detected" sr hitlimit
expect 1 "stryker: a RuntimeError pointing into another file is not the mutant's (no substring match)" sr otherfile
expect 1 "stryker: an Ignored mutant without an approved exclusion invalidates the run" sr ignored
expect_out 'Ignored without an approved exclusion' "stryker: names the unapproved exclusion"
expect 0 "stryker: an approved exclusion with its reason is counted, not scored" python3 -I "$here/stryker_report.py" "$sx/ignored.json" m "$sx/equivalents-ignored.json" 90
expect 1 "stryker: one review for the same code in two functions covers neither" python3 -I "$here/stryker_report.py" "$sx/twice.json" m "$sx/eq-unbound.json" 90
expect_out 'UNREVIEWED amd/src/m.js:2 EqualityOperator .Survived. in f' "stryker: names the place by its function"
expect 1 "stryker: a review bound to f does not cover the same code in g" python3 -I "$here/stryker_report.py" "$sx/twice.json" m "$sx/eq-f.json" 90
expect_out 'UNREVIEWED amd/src/m.js:7 EqualityOperator .Survived. in g' "stryker: names the place in g"
expect 0 "stryker: each place reviewed and bound passes" python3 -I "$here/stryker_report.py" "$sx/twice.json" m "$sx/eq-fg.json" 90
expect 0 "stryker: every configured file has mutants" python3 -I "$here/stryker_report.py" "$sx/reviewed.json" m "$sx/equivalents.json" 90 "$sx/conf.json"
expect 1 "stryker: a configured file without mutants fails the scope check" python3 -I "$here/stryker_report.py" "$sx/reviewed.json" m "$sx/equivalents.json" 90 "$sx/conf-missing.json"
expect_out 'configured files without any mutant: amd/src/n.js' "stryker: names the file without mutants"
# The reviewed lists themselves: every entry complete, every reason defined.
count=$((count + 1))
if python3 -I - "$here" <<'PY'
import json, sys
here = sys.argv[1]
for name, fields in (('mutation_equivalents.json', ('file', 'line', 'mutator', 'original', 'mutated', 'reason')),
                     ('stryker_equivalents.json', ('file', 'line', 'mutator', 'code', 'original', 'mutated', 'reason'))):
    data = json.load(open(f'{here}/{name}'))
    for module, entries in data['modules'].items():
        for entry in entries:
            # A removal mutant (e.g. MethodCallRemoval) has an empty mutated line.
            missing = [f for f in fields if entry.get(f) is None or (entry[f] == '' and f != 'mutated')]
            assert not missing, f'{name} {module}: entry {entry} lacks {missing}'
            assert entry['reason'] in data['reasons'], f'{name} {module}: reason {entry["reason"]} undefined'
    unused = set(data['reasons']) - {e['reason'] for es in data['modules'].values() for e in es}
    assert not unused, f'{name}: reasons nobody uses: {sorted(unused)}'
PY
then echo "ok   - equivalents: both reviewed lists are complete, every reason defined and used"
else echo "FAIL - equivalents: a reviewed list is incomplete"; fail=1; fi

# ----------------------------------------------------------- check_ela.py ---
# #49 DoD3: every ELA finding names existing regression tests and CI jobs.
expect 0 "ela: the repository's ELA table is complete, every test and CI job exists" python3 -I "$here/check_ela.py" "$repo"
ex=$work/ela
mkdir -p "$ex/tests/coverage" "$ex/docs/dev" "$ex/.github/workflows" "$ex/tests/t"
printf 'jobs:\n  unit:\n    runs-on: x\n' > "$ex/.github/workflows/ci.yml"
printf 'function test_one() {}\n' > "$ex/tests/t/one_test.php"
python3 -I - "$ex" <<'PY'
import json, sys
findings = [{'id': f'ELA-{n:02d}', 'issue': 31 + n, 'source': 'title', 'subject': 's',
             'tests': ['tests/t/one_test.php::test_one'], 'ci': ['ci.yml:unit']} for n in range(1, 25)]
json.dump({'findings': findings}, open(f'{sys.argv[1]}/tests/coverage/ela_regressions.json', 'w'))
PY
ela_doc() { { echo '<!-- ela-table:start -->'; python3 -I "$here/check_ela.py" "$ex" --render; echo '<!-- ela-table:end -->'; } > "$ex/docs/dev/coverage.md"; }
ela_doc
expect 0 "ela: consistent fixture passes" python3 -I "$here/check_ela.py" "$ex"
ela_edit() { python3 -I - "$ex" "$1" <<'PY'
import json, sys
path = f'{sys.argv[1]}/tests/coverage/ela_regressions.json'
data = json.load(open(path))
exec(sys.argv[2])
json.dump(data, open(path, 'w'))
PY
}
cp "$ex/tests/coverage/ela_regressions.json" "$work/ela.json"
ela_edit "data['findings'][3]['tests'] = ['tests/t/gone_test.php']"; ela_doc
expect 1 "ela: a missing test file fails" python3 -I "$here/check_ela.py" "$ex"
expect_out 'ELA-04: test tests/t/gone_test.php does not exist' "ela: names the missing test file"
cp "$work/ela.json" "$ex/tests/coverage/ela_regressions.json"
ela_edit "data['findings'][4]['tests'] = ['tests/t/one_test.php::test_two']"; ela_doc
expect 1 "ela: a missing test method fails" python3 -I "$here/check_ela.py" "$ex"
expect_out 'ELA-05: tests/t/one_test.php has no test named test_two' "ela: names the missing test method"
cp "$work/ela.json" "$ex/tests/coverage/ela_regressions.json"
ela_edit "data['findings'][5]['ci'] = ['ci.yml:behat']"; ela_doc
expect 1 "ela: a CI job that does not exist fails" python3 -I "$here/check_ela.py" "$ex"
expect_out 'ELA-06: workflow ci.yml has no job behat' "ela: names the missing CI job"
cp "$work/ela.json" "$ex/tests/coverage/ela_regressions.json"
ela_edit "del data['findings'][23]"; ela_doc
expect 1 "ela: a finding without regression tests (missing id) fails" python3 -I "$here/check_ela.py" "$ex"
expect_out 'ELA-24: listed 0 times' "ela: names the missing finding"
cp "$work/ela.json" "$ex/tests/coverage/ela_regressions.json"
ela_doc; ela_edit "data['findings'][0]['subject'] = 'changed'"
expect 1 "ela: a document that differs from the JSON fails" python3 -I "$here/check_ela.py" "$ex"

# -------------------------------------------------------- mutation_gate.py ---
# #49 AK3/AK4: every required module needs its report; a missing one fails.
gx=$work/mgate
mkdir -p "$gx/root/tests/coverage" "$gx/reports/mutation-php-access" "$gx/reports/mutation-js-editor" \
  "$gx/reports/mutation-js-player"
cp "$mx/mutation.json" "$mx/equivalents.json" "$gx/root/tests/coverage/"
mv "$gx/root/tests/coverage/equivalents.json" "$gx/root/tests/coverage/mutation_equivalents.json"
cp "$sx/equivalents.json" "$gx/root/tests/coverage/stryker_equivalents.json"
for c in stryker.conf.json stryker-player.conf.json; do
  printf '{"mutate": ["amd/src/m.js"], "thresholds": {"break": 90}}' > "$gx/root/tests/coverage/$c"
done
python3 -I - "$sx" "$gx/root/tests/coverage/stryker_equivalents.json" <<'PY'
import json, sys
data = json.load(open(sys.argv[2]))
data['modules']['editor'] = data['modules']['player'] = data['modules'].pop('m')
json.dump(data, open(sys.argv[2], 'w'))
PY
cp "$mx/reviewed.json" "$gx/reports/mutation-php-access/infection.json"
cp "$sx/reviewed.json" "$gx/reports/mutation-js-editor/stryker.json"
cp "$sx/reviewed.json" "$gx/reports/mutation-js-player/stryker.json"
mg() { python3 -I "$here/mutation_gate.py" --reports "$gx/reports" --root "$gx/root" --out "$gx/summary.json"; }
expect 0 "mutation gate: every required module present and passing" mg
rm "$gx/reports/mutation-js-player/stryker.json"
expect 1 "mutation gate: a required report that is missing fails (never read as a pass)" mg
expect_out 'stryker player: required report mutation-js-player/stryker.json missing' "mutation gate: names the missing report"
cp "$sx/pending.json" "$gx/reports/mutation-js-player/stryker.json"
expect 1 "mutation gate: an invalid report fails" mg
cp "$sx/reviewed.json" "$gx/reports/mutation-js-player/stryker.json"
cp "$mx/empty.json" "$gx/reports/mutation-php-access/infection.json"
expect 1 "mutation gate: an empty Infection run fails" mg
# The workflow runs exactly the modules mutation.json requires.
count=$((count + 1))
if python3 -I - "$repo" <<'PY'
import json, re, sys
repo = sys.argv[1]
config = json.load(open(f'{repo}/tests/coverage/mutation.json'))
text = open(f'{repo}/.github/workflows/coverage-measure.yml', encoding='utf-8').read()
php = text[text.index('\n  mutation-php:\n'):text.index('\n  mutation-js:\n')]
modules = re.search(r'^        module: \[([^\]]*)\]', php, re.M).group(1).replace(' ', '').split(',')
assert sorted(modules) == sorted(config['modules']), (modules, sorted(config['modules']))
js = text[text.index('\n  mutation-js:\n'):text.index('\n  quality:\n')]
assert sorted(re.findall(r'^          - module: (\w+)$', js, re.M)) == ['editor', 'player']
quality = text[text.index('\n  quality:\n'):]
assert 'needs: [php, js, mutation-php, mutation-js]' in quality
assert re.search(r'if: >-\n\s+always\(\) && \(', quality)
PY
then echo "ok   - coverage-measure.yml: mutation matrix = mutation.json modules, quality gate needs every measurement and always decides"
else echo "FAIL - coverage-measure.yml: mutation matrix or quality gate wiring"; fail=1; fi

# --------------------------------------------------------- quality_runs.py ---
# #49 AK3, #51 AK-BL2-2: the gate judges the runs of exactly its event and commit.
qx=$work/quality
mkdir -p "$qx"
QSHA=1111111111111111111111111111111111111111
python3 -I - "$qx" "$QSHA" <<'PY'
import json, sys
out, sha = sys.argv[1], sys.argv[2]
def run(i, name, path, status='completed', conclusion='success', event='pull_request', head=sha, branch='feature',
        repo='o/r', headrepo='o/r', number=None):
    return {'id': i, 'name': name, 'path': path, 'status': status, 'conclusion': conclusion, 'event': event,
            'head_sha': head, 'head_branch': branch, 'run_number': number or i, 'run_attempt': 1,
            'repository': {'full_name': repo}, 'head_repository': {'full_name': headrepo}}
rel = ('Moodle Plugin Release CI', '.github/workflows/moodle-release.yml')
pw = ('Playwright', '.github/workflows/playwright.yml')
def write(name, runs):
    with open(f'{out}/{name}.jsonl', 'w') as handle:
        for r in runs:
            handle.write(json.dumps(r) + '\n')
write('ready', [run(1, *rel), run(2, *pw)])
write('waiting', [run(1, *rel), run(2, *pw, status='in_progress', conclusion=None)])
write('red', [run(1, *rel, conclusion='failure'), run(2, *pw)])
write('lookalike', [run(1, 'Moodle Plugin Release CI', '.github/workflows/other.yml'), run(2, *pw),
                    run(3, *rel, event='push'), run(4, *rel, head='2' * 40), run(5, *rel, headrepo='fork/r')])
write('rerun', [run(1, *rel, conclusion='failure', number=7), run(9, *rel, number=8), run(2, *pw)])
PY
qr() { rm -f "$qx/out" "$qx/sel.json"; python3 -I "$here/quality_runs.py" --event pull_request --base main --head-sha "$QSHA" \
  --head-branch feature --repository o/r --head-repository o/r --own-run 77 --runs "$qx/$1.jsonl" \
  --output "$qx/out" --selected "$qx/sel.json"; }
expect 0 "quality runs: every required run of this event and commit green -> ready" qr ready
expect_out '^ready' "quality runs: says ready"
expect 0 "quality runs: a run still going -> wait (polled again)" qr waiting
expect_out '^wait' "quality runs: says wait"
expect 1 "quality runs: a red required run fails the gate" qr red
expect 0 "quality runs: look-alike workflow, push run, other commit or fork do not count" qr lookalike
expect_out '^wait: Moodle Plugin Release CI: no run yet' "quality runs: still waits for the real run"
expect 0 "quality runs: the newest run counts (green re-run after a red one)" qr rerun
expect_out '^ready' "quality runs: the re-run is ready"
expect 1 "quality runs: an unknown base branch is refused" python3 -I "$here/quality_runs.py" --event pull_request \
  --base feature --head-sha "$QSHA" --head-branch x --repository o/r --head-repository o/r --own-run 7 \
  --runs "$qx/ready.jsonl" --output "$qx/out" --selected "$qx/sel.json"

# ------------------------------------------------- collect.py, pull_request ---
# The reports of a merge candidate carry its event and merge ref.
expect 1 "collector: a pull request needs its merge ref" python3 -I "$here/collect.py" --reports "$qx" --src "$repo" \
  --sha "$QSHA" --branch main --repository o/r --selected "$qx/sel.json" --event pull_request --ref refs/heads/main \
  --out "$qx/m.lcov" --manifest "$qx/m.json"
expect_out 'not the merge ref of a pull request' "collector: names the wrong ref"
expect 1 "collector: an unknown event is refused" python3 -I "$here/collect.py" --reports "$qx" --src "$repo" \
  --sha "$QSHA" --branch main --repository o/r --selected "$qx/sel.json" --event workflow_run \
  --out "$qx/m.lcov" --manifest "$qx/m.json"

# ------------------------------------------------------- gate.py --baseline ---
# #49 AK3: no regression against the released baseline, at the precision of
# the recorded figure (exact counts or two printed decimals), no tolerance.
bl() { printf '{"commit": "%s", "recorded_decimals": 2, "scopes": {%s}}' "$QSHA" "$1" > "$work/$2.json"; }
bl '"php": {"lines": 50, "branches": 50}, "amd": {"lines": 50, "branches": 50}' baseline-low
bl '"php": {"lines": 100.0, "branches": 50}, "amd": {"lines": 100.0, "branches": 50}' baseline-equal
bl '"php": {"lines": 100.01, "branches": 50}, "amd": {"lines": 50, "branches": 50}' baseline-high
bl '"php": {"lines": {"hit": 1, "of": 1}, "branches": 50}, "amd": {"lines": 50, "branches": 50}' baseline-counts
bl '"php": {"lines": 50, "branches": 50}' baseline-partial
expect 0 "gate: above the released baseline passes" g --lcov "$work/full.lcov" --require-branches php --require-branches amd --baseline "$work/baseline-low.json"
expect 0 "gate: exactly the released baseline passes" g --lcov "$work/full.lcov" --require-branches php --require-branches amd --baseline "$work/baseline-equal.json"
expect 1 "gate: 0.01 pp below the released baseline fails (no tolerance beyond its precision)" g --lcov "$work/full.lcov" --require-branches php --require-branches amd --baseline "$work/baseline-high.json"
expect_out 'scope php: lines .* below the released baseline 100.01%' "gate: names the regression"
expect 1 "gate: a real regression against exact counts fails" g --lcov "$work/low.lcov" --require-branches php --require-branches amd --baseline "$work/baseline-counts.json"
expect_out 'below the released baseline 1/1' "gate: names the counts"
expect 2 "gate: a judged scope without a baseline is an input error" g --lcov "$work/full.lcov" --baseline "$work/baseline-partial.json"
expect 2 "gate: --require-diff without a base is an input error, never a pass" g --lcov "$work/full.lcov" --require-diff
expect_out 'no base commit for the diff gate' "gate: says the base is missing"

# ------------------------------------------------------------ diff_base.py ---
# #49 AK3: a release- or merge-relevant run needs a verified base commit.
HEADSHA=$(git -C "$repo" rev-parse HEAD)
db() { python3 -I "$here/diff_base.py" --root "$repo" "$@"; }
expect 0 "diff base: the commit before a push to development, present in the checkout" db --event push --ref-name development --before "$HEADSHA"
expect_out "^$HEADSHA" "diff base: prints it"
expect 1 "diff base: a push to main without a previous commit (zeros) is refused" db --event push --ref-name main --before 0000000000000000000000000000000000000000
expect 1 "diff base: a push to development whose previous commit is not in the checkout is refused" db --event push --ref-name development --before 1234567890123456789012345678901234567890
expect 1 "diff base: a pull request without a base is refused" db --event pull_request --ref-name feature --pr-base ''
expect 0 "diff base: a new feature branch may go without one (not release-relevant)" db --event push --ref-name feature --before 0000000000000000000000000000000000000000
expect 1 "diff base: an unknown event is refused" db --event workflow_run --ref-name main --before "$HEADSHA"

# ---------------------------------------------------- quality_manifest.py ---
# #55 AK8: PASS only when coverage and mutation both passed; a missing part fails.
mq=$work/qm
mkdir -p "$mq/coverage"
echo '{"passed": true, "scopes": {}, "failures": []}' > "$mq/coverage/summary.json"
echo "{\"sha\": \"$QSHA\", \"inputs\": [], \"merged\": {}}" > "$mq/inputs.json"
echo '{}' > "$mq/selected.json"
echo '{"passed": true, "modules": []}' > "$mq/mutation.json"
echo 0 > "$mq/coverage.exit"; echo 0 > "$mq/mutation.exit"
qm() { python3 -I "$here/quality_manifest.py" --dir "$mq" --repository o/r --sha "$QSHA" --ref refs/pull/1/merge \
  --event pull_request --run 5 --attempt 1 --server https://example.invalid --out "$mq/q.json"; }
expect 0 "quality manifest: both gates passed -> PASS" qm
echo 1 > "$mq/mutation.exit"
expect 1 "quality manifest: a failed mutation gate -> FAIL" qm
echo 0 > "$mq/mutation.exit"; rm "$mq/coverage/summary.json"
expect 1 "quality manifest: a missing coverage summary -> FAIL, never PASS" qm

echo "$count checks, $( [ "$fail" -eq 0 ] && echo 'all passed' || echo 'FAILURES' )"
exit "$fail"
