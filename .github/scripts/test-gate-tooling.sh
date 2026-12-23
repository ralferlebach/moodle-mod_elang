#!/usr/bin/env bash
# Negative fixtures for the tooling that decides whether a check passed
# (#50/#54: no tool error, skipped check or misreported exit status may count
# as PASS). Each case runs the real tool against an isolated input.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
fail=0
expect() { # expect WANTED-STATUS DESCRIPTION COMMAND...
  local want=$1 what=$2; shift 2
  "$@" > "$work/out" 2>&1; local got=$?
  if { [[ $want == 0 ]] && [[ $got == 0 ]]; } || { [[ $want != 0 ]] && [[ $got != 0 ]]; }; then
    echo "ok   - $what (exit $got)"
  else
    echo "FAIL - $what: expected $( [[ $want == 0 ]] && echo success || echo failure ), got exit $got"; sed 's/^/       /' "$work/out"; fail=1
  fi
}

# Why the checks exist: without pipefail, tee hides the failure.
expect 0 "bash -e: 'false | tee' is green without pipefail (the false green itself)" bash -e -c 'false | tee /dev/null'
expect 1 "bash -e -o pipefail: 'false | tee' fails" bash -e -o pipefail -c 'false | tee /dev/null'

# run-check.sh
log=$work/check.log
expect 0 "run-check: a passing command is PASS" bash "$here/run-check.sh" ok "$log" -- true
expect 1 "run-check: a failing command is FAIL" bash "$here/run-check.sh" failing "$log" -- false
expect 1 "run-check: a failure inside a pipeline is FAIL" bash "$here/run-check.sh" piped "$log" -- bash -o pipefail -c 'false | cat'
expect 1 "run-check: exit 0 with Moodle's fatal marker is FAIL" bash "$here/run-check.sh" fatal "$log" --fail-on '^!!! ' -- \
  bash -c 'echo "!!! Coding error detected, it must be fixed by a programmer: Invalid component specified in renderer request !!!"; exit 0'
expect 1 "run-check: exit 0 with a TypeScript configuration error is FAIL" bash "$here/run-check.sh" tsconfig "$log" --fail-on 'error TS[0-9]+' -- \
  bash -c 'echo "error TS5057: Cannot find a tsconfig.json file at the specified directory: '"'"'.'"'"'."; exit 0'
expect 1 "run-check: N/A without a reason is FAIL" bash "$here/run-check.sh" skipped "$log" --na ""
expect 0 "run-check: N/A with a reason is accepted" bash "$here/run-check.sh" na "$log" --na "not applicable: reason given"
expect 1 "run-check: no command is FAIL" bash "$here/run-check.sh" nocommand "$log" --
if [[ ! -x "$here/../../tests/playwright/node_modules/.bin/tsc" ]]; then
  echo "skip - tsc on a directory without tsconfig.json: tests/playwright dependencies not installed in this job (the TypeScript job runs it)"
else
  mkdir -p "$work/empty"
  expect 1 "tsc -p on a directory without tsconfig.json fails" bash "$here/run-check.sh" tsc-missing "$log" --fail-on 'error TS[0-9]+' -- \
    "$here/../../tests/playwright/node_modules/.bin/tsc" --noEmit -p "$work/empty"
fi

# check-workflow-shells.py
wf() { mkdir -p "$work/$1"; cat > "$work/$1/w.yml"; }
wf tee <<'YML'
on: push
jobs:
  j:
    runs-on: ubuntu-latest
    steps:
      - run: ./check.sh 2>&1 | tee log
YML
expect 1 "workflow: a check piped into tee without pipefail is refused" python3 "$here/check-workflow-shells.py" "$work/tee"
wf pipefail <<'YML'
on: push
jobs:
  j:
    runs-on: ubuntu-latest
    steps:
      - run: set -o pipefail; ./check.sh 2>&1 | tee log
YML
expect 0 "workflow: set -o pipefail is accepted" python3 "$here/check-workflow-shells.py" "$work/pipefail"
wf stepshell <<'YML'
on: push
jobs:
  j:
    runs-on: ubuntu-latest
    steps:
      - shell: bash
        run: ./check.sh 2>&1 | tee log
YML
expect 0 "workflow: shell: bash on the step is accepted" python3 "$here/check-workflow-shells.py" "$work/stepshell"
wf defaults <<'YML'
on: push
defaults:
  run:
    shell: bash
jobs:
  j:
    runs-on: ubuntu-latest
    steps:
      - run: ./check.sh 2>&1 | tee log
YML
expect 0 "workflow: workflow-wide shell: bash is accepted" python3 "$here/check-workflow-shells.py" "$work/defaults"
wf counted <<'YML'
on: push
jobs:
  j:
    runs-on: ubuntu-latest
    steps:
      - run: n=$(./list.sh | tee -a "$GITHUB_ENV" | wc -l)
YML
expect 0 "workflow: tee inside a counting pipeline is not the final stage" python3 "$here/check-workflow-shells.py" "$work/counted"
mkdir -p "$work/none"
expect 1 "workflow: no workflow files is an error, not a pass" python3 "$here/check-workflow-shells.py" "$work/none"
expect 0 "workflow: this repository's workflows" python3 "$here/check-workflow-shells.py" "$here/../workflows"

exit $fail
