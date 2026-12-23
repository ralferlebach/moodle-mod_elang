#!/usr/bin/env bash
# Release gate fixtures for the SAST job (#54 DoD3).
#
# The SAST job runs in the gate core of the release pipeline. A release must be
# refused when that job is missing, red, skipped, cancelled, neutral, timed out
# or still running, and pass only when it completed successfully.
#
# Written against the release gate of #51 AK1:
#   release-gate.sh RUNS JOBS SHA [SPEC]
#   runs: <run id> <workflow path> <workflow name> <event> <sha> <status> <conclusion> <attempt>
#   jobs: <run id> <attempt> <job name> <status> <conclusion>
#   spec: .github/release-gate-required.tsv, <workflow path><TAB><job name> or "!<job name>"
#
# Two parts:
#  1. A fixture spec holding exactly the SAST identity: each way the SAST job
#     can fail must be refused (exit 1); green must pass (exit 0); unusable
#     input never passes.
#  2. The real spec must require the SAST job of the release pipeline and
#     must exclude (not forget) the job's skipped twin in the PHP 8.2 call.
#
# Exit 0 when every case behaves, 1 otherwise.
set -uo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
gate="$here/release-gate.sh"
realspec="$here/../release-gate-required.tsv"
dir="$(mktemp -d)"
trap 'rm -rf "$dir"' EXIT

sha=0123456789abcdef0123456789abcdef01234567
ci=.github/workflows/moodle-release.yml
sast="Gate core – PHP 8.4 / SAST"
sastskipped="Gate core – PHP 8.2 / SAST"
static="Gate core – PHP 8.4 / Static gates – PHP 8.4"
printf '%s\t%s\n' "$ci" "$static" "$ci" "$sast" "$ci" "!$sastskipped" > "$dir/spec.tsv"

run() { printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$@"; }
job() { printf '%s\t%s\t%s\t%s\t%s\n' "$@"; }
green_run() { run 10 "$ci" "Moodle Plugin Release CI" push "$sha" completed success 1; }

rc=0
check() { # check NAME WANT RUNSFILE JOBSFILE
    local name="$1" want="$2" code=0
    bash "$gate" "$3" "$4" "$sha" "$dir/spec.tsv" > "$dir/$name.out" 2>&1 || code=$?
    if [ "$code" = "$want" ]; then
        echo "ok   $name (exit $code)"
    else
        echo "FAIL $name: want exit $want, got $code"
        sed 's/^/       /' "$dir/$name.out"
        rc=1
    fi
}

green_run > "$dir/green.runs"

# Green: the SAST job succeeded; its skipped 8.2 twin is excluded, not required.
{ job 10 1 "$static" completed success; job 10 1 "$sast" completed success
  job 10 1 "$sastskipped" completed skipped; } > "$dir/pass.jobs"
check sast-green 0 "$dir/green.runs" "$dir/pass.jobs"

# Missing: the gate core ran without the SAST job.
job 10 1 "$static" completed success > "$dir/missing.jobs"
check sast-missing 1 "$dir/green.runs" "$dir/missing.jobs"

# Red, skipped and every other non-success state of the SAST job.
for state in "completed failure" "completed skipped" "completed cancelled" "completed neutral" \
        "completed timed_out" "completed action_required" "in_progress pending" "queued pending"; do
    read -r st co <<< "$state"
    { job 10 1 "$static" completed success; job 10 1 "$sast" "$st" "$co"; } > "$dir/state.jobs"
    check "sast-$st-$co" 1 "$dir/green.runs" "$dir/state.jobs"
done

# Re-run: a green SAST job of an earlier attempt does not cover a red one of
# the current attempt.
run 10 "$ci" "Moodle Plugin Release CI" push "$sha" completed success 2 > "$dir/rerun.runs"
{ job 10 1 "$static" completed success; job 10 1 "$sast" completed success
  job 10 2 "$static" completed success; job 10 2 "$sast" completed failure; } > "$dir/rerun.jobs"
check sast-red-in-current-attempt 1 "$dir/rerun.runs" "$dir/rerun.jobs"

# The SAST job of the pull_request run is no evidence for the pushed commit.
run 10 "$ci" "Moodle Plugin Release CI" pull_request "$sha" completed success 1 > "$dir/pr.runs"
check sast-green-only-in-pull-request 1 "$dir/pr.runs" "$dir/pass.jobs"

# Unusable input is never a pass.
printf 'broken\n' > "$dir/broken.jobs"
code=0; bash "$gate" "$dir/green.runs" "$dir/broken.jobs" "$sha" "$dir/spec.tsv" > /dev/null 2>&1 || code=$?
if [ "$code" = 2 ]; then echo "ok   malformed jobs input (exit 2)"; else echo "FAIL malformed jobs input: want exit 2, got $code"; rc=1; fi

# The real spec requires the SAST job and excludes its skipped twin explicitly.
if grep -qxF "$(printf '%s\t%s' "$ci" "$sast")" "$realspec"; then
    echo "ok   real spec requires '$sast'"
else
    echo "FAIL real spec does not require '$sast' ($ci)"
    rc=1
fi
if grep -qxF "$(printf '%s\t!%s' "$ci" "$sastskipped")" "$realspec"; then
    echo "ok   real spec excludes the skipped '$sastskipped'"
else
    echo "FAIL real spec does not list '!$sastskipped' ($ci)"
    rc=1
fi
exit $rc
