#!/usr/bin/env bash
# Fixtures for the release gate (#51 AK1, DoD1): inputs that must pass, one per
# way of failing (missing, failed, cancelled, skipped, neutral, timed out,
# action required, queued, in progress, stale, re-run attempt, pull_request
# instead of push, same name from another workflow file, foreign commit,
# ambiguous job, own workflow only) and unusable input. Also the spec
# self-check and the ref resolution. Runs on every push (supply-chain.yml,
# gate core) and once more inside the release workflow before the gate is
# trusted, so a change that weakens the gate fails before it can let a
# release through.
set -uo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
dir="$(mktemp -d)"
trap 'rm -rf "$dir"' EXIT
# Fixture spec: two workflows, one with two required jobs. The real spec is
# exercised as well (all-green input generated from it must pass, and dropping
# any single job from it must refuse).
sha=0123456789abcdef0123456789abcdef01234567
other=fedcba9876543210fedcba9876543210fedcba98
ci=.github/workflows/moodle-release.yml; pw=.github/workflows/playwright.yml
printf '%s\t%s\n' "$ci" "CI complete" "$ci" "Gate core – PHP 8.4 / Static gates – PHP 8.4" "$pw" "Playwright (A)" > "$dir/spec.tsv"

# runs: id path name event sha status conclusion attempt
# jobs: run attempt name status conclusion
run() { printf '%s\t%s\t%s\t%s\t%s\t%s\t%s\t%s\n' "$@"; }
job() { printf '%s\t%s\t%s\t%s\t%s\n' "$@"; }
green_runs() { run 10 "$ci" "Moodle Plugin Release CI" push $sha completed success 1; run 11 "$pw" Playwright push $sha completed success 1; }
green_jobs() { job 10 1 "CI complete" completed success; job 10 1 "Gate core – PHP 8.4 / Static gates – PHP 8.4" completed success; job 11 1 "Playwright (A)" completed success; }
case_() { # case_ NAME WANT  (reads "runs" and "jobs" functions defined just before)
  local name=$1 want=$2 code=0
  runs > "$dir/$name.runs"; jobs > "$dir/$name.jobs"
  bash "$here/release-gate.sh" "$dir/$name.runs" "$dir/$name.jobs" "${3:-$sha}" "${4:-$dir/spec.tsv}" > "$dir/$name.out" 2>&1 || code=$?
  if [ "$code" = "$want" ]; then echo "ok   $name (exit $code)"; else echo "FAIL $name: want exit $want, got $code"; sed 's/^/       /' "$dir/$name.out"; rc=1; fi
}
rc=0

runs() { green_runs; run 12 .github/workflows/release-artefact.yml "Release artefact" push $sha in_progress pending 1; run 13 .github/workflows/load-k6.yml "Load test (k6)" workflow_dispatch $sha completed failure 1; }
jobs() { green_jobs; }
case_ pass 0
runs() { run 9 "$ci" "Moodle Plugin Release CI" push $sha completed failure 1; green_runs; }
jobs() { job 9 1 "CI complete" completed failure; green_jobs; }
case_ newer-green-run-supersedes-older-red 0
runs() { run 10 "$ci" "Moodle Plugin Release CI" push $sha completed success 2; run 11 "$pw" Playwright push $sha completed success 1; }
jobs() { job 10 1 "CI complete" completed failure; job 10 2 "CI complete" completed success; job 10 1 "Gate core – PHP 8.4 / Static gates – PHP 8.4" completed cancelled; job 10 2 "Gate core – PHP 8.4 / Static gates – PHP 8.4" completed success; job 11 1 "Playwright (A)" completed success; }
case_ rerun-attempt-2-green 0
# Refusals: exit 1.
runs() { run 10 "$ci" "Moodle Plugin Release CI" push $sha completed success 1; }
jobs() { green_jobs; }
case_ workflow-missing 1
runs() { green_runs; }
jobs() { job 10 1 "CI complete" completed success; job 11 1 "Playwright (A)" completed success; }
case_ required-job-missing 1
for state in "completed failure" "completed cancelled" "completed skipped" "completed neutral" "completed timed_out" "completed action_required" "in_progress pending" "queued pending"; do
  read -r st co <<< "$state"
  set -- "$st" "$co"
  runs() { green_runs; }
  eval "jobs() { job 10 1 'CI complete' completed success; job 10 1 'Gate core – PHP 8.4 / Static gates – PHP 8.4' $1 $2; job 11 1 'Playwright (A)' completed success; }"
  case_ "job-$1-$2" 1
  eval "runs() { run 10 '$ci' 'Moodle Plugin Release CI' push $sha $1 $2 1; run 11 '$pw' Playwright push $sha completed success 1; }"
  jobs() { green_jobs; }
  case_ "run-$1-$2" 1
done
runs() { run 10 "$ci" "Moodle Plugin Release CI" push $sha completed success 1; run 15 "$ci" "Moodle Plugin Release CI" push $sha completed failure 1; run 11 "$pw" Playwright push $sha completed success 1; }
jobs() { green_jobs; job 15 1 "CI complete" completed failure; }
case_ stale-green-behind-newer-red 1
runs() { run 10 "$ci" "Moodle Plugin Release CI" push $sha completed success 2; run 11 "$pw" Playwright push $sha completed success 1; }
jobs() { green_jobs; }
case_ rerun-jobs-of-old-attempt-only 1
runs() { run 10 "$ci" "Moodle Plugin Release CI" pull_request $sha completed success 1; run 11 "$pw" Playwright push $sha completed success 1; }
jobs() { green_jobs; }
case_ pull-request-run-only 1
runs() { run 10 .github/workflows/evil.yml "Moodle Plugin Release CI" push $sha completed success 1; run 11 "$pw" Playwright push $sha completed success 1; }
jobs() { green_jobs; }
case_ same-name-other-workflow-file 1
runs() { green_runs; run 12 "$ci" "Moodle Plugin Release CI" push $other completed success 1; }
jobs() { green_jobs; }
case_ row-for-another-commit 1
runs() { green_runs; }
jobs() { green_jobs; job 10 1 "CI complete" completed success; }
case_ duplicate-job-name-ambiguous 1
runs() { run 13 .github/workflows/release-artefact.yml "Release artefact" push $sha completed success 1; }
jobs() { :; }
case_ own-workflow-only 1
runs() { :; }
jobs() { :; }
case_ no-runs-at-all 1
# Unusable input: exit 2, never 0.
runs() { green_runs; }
jobs() { green_jobs; }
: > "$dir/empty.spec"; printf '# only a comment\n' > "$dir/comment.spec"; printf 'not a spec line\n' > "$dir/bad.spec"
case_ empty-spec 2 "$sha" "$dir/empty.spec"
case_ comment-only-spec 2 "$sha" "$dir/comment.spec"
case_ malformed-spec 2 "$sha" "$dir/bad.spec"
case_ short-sha 2 "${sha:0:7}"
runs() { printf '10\tonly-two-columns\n'; }
case_ malformed-runs 2

# The real spec: an all-green input generated from it passes; removing any one
# required job from that input is refused.
real="$here/../release-gate-required.tsv"
python3 - "$real" "$sha" "$dir/real" <<'PY'
import sys
spec, sha, out = sys.argv[1:]
pairs = [l.rstrip("\n").split("\t") for l in open(spec, encoding="utf-8") if l.strip() and not l.startswith("#")]
pairs = [p for p in pairs if not p[1].startswith("!")]
paths = list(dict.fromkeys(p for p, _ in pairs))
ids = {p: 100 + i for i, p in enumerate(paths)}
with open(out + ".runs", "w") as f:
    for p in paths:
        f.write(f"{ids[p]}\t{p}\tname\tpush\t{sha}\tcompleted\tsuccess\t1\n")
with open(out + ".jobs", "w") as f:
    for p, j in pairs:
        f.write(f"{ids[p]}\t1\t{j}\tcompleted\tsuccess\n")
PY
code=0; bash "$here/release-gate.sh" "$dir/real.runs" "$dir/real.jobs" "$sha" > "$dir/real.out" 2>&1 || code=$?
if [ "$code" = 0 ]; then echo "ok   real spec: all required jobs green passes"; else echo "FAIL real spec all green: exit $code"; cat "$dir/real.out"; rc=1; fi
total=$(wc -l < "$dir/real.jobs"); dropped_ok=0
for n in $(seq 1 "$total"); do
  sed "${n}d" "$dir/real.jobs" > "$dir/drop.jobs"
  code=0; bash "$here/release-gate.sh" "$dir/real.runs" "$dir/drop.jobs" "$sha" > /dev/null 2>&1 || code=$?
  if [ "$code" = 1 ]; then dropped_ok=$((dropped_ok + 1)); else echo "FAIL real spec: dropping job line $n gave exit $code"; rc=1; fi
done
echo "ok   real spec: each of $dropped_ok/$total required jobs, when missing, is refused"

# Spec self-check (release-gate-spec-check.py): the real spec matches the
# workflows; a renamed job, a workflow that does not run on push to main or
# not on pull requests into main, a missing file and an empty spec are rejected.
code=0; python3 "$here/release-gate-spec-check.py" "$here/../release-gate-required.tsv" "$here/../.." > "$dir/spec.out" 2>&1 || code=$?
if [ "$code" = 0 ]; then echo "ok   spec check: real spec matches the workflows"; else echo "FAIL spec check on the real spec: exit $code"; cat "$dir/spec.out"; rc=1; fi
fake="$dir/fake"; mkdir -p "$fake/.github/workflows"
cat > "$fake/.github/workflows/a.yml" <<'YML'
on:
  push:
    branches: [main]
  pull_request:
    branches: [main]
jobs:
  build:
    name: "Build ${{ matrix.v }}"
    strategy:
      matrix:
        v: ['1', '2']
    runs-on: ubuntu-24.04
    steps: [{run: 'true'}]
  call:
    name: "Core ${{ matrix.p }}"
    strategy:
      matrix:
        include: [{p: '8.4'}]
    uses: ./.github/workflows/b.yml
    with:
      php: ${{ matrix.p }}
YML
cat > "$fake/.github/workflows/b.yml" <<'YML'
on:
  workflow_call:
    inputs:
      php: {type: string}
jobs:
  s:
    name: "Static ${{ inputs.php }}"
    runs-on: ubuntu-24.04
    steps: [{run: 'true'}]
YML
cat > "$fake/.github/workflows/dev.yml" <<'YML'
on:
  push:
    branches-ignore: [main]
jobs:
  j:
    runs-on: ubuntu-24.04
    steps: [{run: 'true'}]
YML
specfx() { printf '%s\n' "$@" > "$dir/fx.spec"; local code=0; python3 "$here/release-gate-spec-check.py" "$dir/fx.spec" "$fake" > "$dir/fx.out" 2>&1 || code=$?; echo "$code"; }
expect_spec() { local label=$1 want=$2; shift 2; local got; got=$(specfx "$@"); if [ "$got" = "$want" ]; then echo "ok   spec check: $label (exit $got)"; else echo "FAIL spec check: $label: want $want, got $got"; cat "$dir/fx.out"; rc=1; fi; }
T=$'\t'
expect_spec "matrix and reusable-workflow names expand" 0 ".github/workflows/a.yml${T}Build 1" ".github/workflows/a.yml${T}Build 2" ".github/workflows/a.yml${T}Core 8.4 / Static 8.4"
expect_spec "a job neither required nor excluded is refused (completeness)" 1 ".github/workflows/a.yml${T}Build 1" ".github/workflows/a.yml${T}Core 8.4 / Static 8.4"
expect_spec "an explicitly excluded job satisfies completeness" 0 ".github/workflows/a.yml${T}Build 1" ".github/workflows/a.yml${T}!Build 2" ".github/workflows/a.yml${T}Core 8.4 / Static 8.4"
expect_spec "a stale exclusion is refused" 1 ".github/workflows/a.yml${T}Build 1" ".github/workflows/a.yml${T}Build 2" ".github/workflows/a.yml${T}Core 8.4 / Static 8.4" ".github/workflows/a.yml${T}!Build 9"
expect_spec "a renamed or unknown job is refused" 1 ".github/workflows/a.yml${T}Build 3"
expect_spec "a workflow that never runs on push to main is refused" 1 ".github/workflows/dev.yml${T}j"
cat > "$fake/.github/workflows/pushonly.yml" <<'YML'
on:
  push:
    branches: [main]
jobs:
  j:
    runs-on: ubuntu-24.04
    steps: [{run: 'true'}]
YML
expect_spec "a push-only workflow is refused (its check never appears on a merge candidate)" 1 ".github/workflows/pushonly.yml${T}j"
rm "$fake/.github/workflows/pushonly.yml"
expect_spec "a missing workflow file is refused" 1 ".github/workflows/gone.yml${T}x"
expect_spec "an empty spec is unusable" 2 "# nothing"

# The main ruleset (applied by the owner, docs/dev/rulesets/main-branch.json)
# must require exactly the jobs the release gate requires: the pre-merge check
# and the release check are one list, not two that drift (#51 AK-BL2-2).
code=0; python3 - "$here/../release-gate-required.tsv" "$here/../../docs/dev/rulesets/main-branch.json" > "$dir/ruleset.out" 2>&1 <<'PY' || code=$?
import json, sys
spec = {l.rstrip("\n").split("\t")[1] for l in open(sys.argv[1], encoding="utf-8") if l.strip() and not l.startswith("#")}
spec = {j for j in spec if not j.startswith("!")}
rules = json.load(open(sys.argv[2], encoding="utf-8"))["rules"]
checks = [r for r in rules if r["type"] == "required_status_checks"]
ctx = {c["context"] for c in checks[0]["parameters"]["required_status_checks"]} if checks else set()
strict = bool(checks) and checks[0]["parameters"].get("strict_required_status_checks_policy") is True
if ctx != spec or not strict:
    print("only in gate spec:", sorted(spec - ctx)); print("only in ruleset:", sorted(ctx - spec)); print("strict:", strict)
    sys.exit(1)
PY
if [ "$code" = 0 ]; then echo "ok   ruleset: required status checks == release gate spec, strict (up to date with main)"; else echo "FAIL ruleset and gate spec differ"; cat "$dir/ruleset.out"; rc=1; fi

# Which commit a release builds (resolve-release-ref.sh): a scratch repository
# with two commits, a tag on the first and a branch at the second.
repo="$dir/repo"
git init -q "$repo"
git -C "$repo" -c user.email=t@example.invalid -c user.name=t commit -q --allow-empty -m one
git -C "$repo" tag v2.9.0
first=$(git -C "$repo" rev-parse HEAD)
git -C "$repo" -c user.email=t@example.invalid -c user.name=t commit -q --allow-empty -m two
second=$(git -C "$repo" rev-parse HEAD)
git -C "$repo" branch -q topic
resolve() { local code=0 out; out=$(bash "$here/resolve-release-ref.sh" "$repo" "$@" 2>/dev/null) || code=$?; echo "$code $out"; }
expect_ref() {
  local label="$1" want="$2"; shift 2
  local got; got=$(resolve "$@")
  if [ "$got" = "$want" ]; then echo "ok   ref: $label"; else echo "FAIL ref: $label (got '$got', want '$want')"; rc=1; fi
}
expect_ref "tag run builds the tagged commit" "0 $first" "" refs/tags/v2.9.0 "$first"
expect_ref "tag run with the tag as input" "0 $first" "v2.9.0" refs/tags/v2.9.0 "$first"
expect_ref "tag run asked for another commit is refused" "1 " "$second" refs/tags/v2.9.0 "$first"
expect_ref "tag run whose event sha is not the tag is refused" "1 " "" refs/tags/v2.9.0 "$second"
expect_ref "dispatch on a branch" "0 $second" "" refs/heads/topic "$second"
expect_ref "dispatch naming a short hash" "0 $first" "${first:0:7}" refs/heads/topic "$second"
expect_ref "unknown ref is refused" "1 " "nope" refs/heads/topic "$second"
expect_ref "option-like input is refused" "1 " "--upload-pack=touch /tmp/x" refs/heads/topic "$second"
expect_ref "command substitution is refused" "1 " "\$(id)" refs/heads/topic "$second"
expect_ref "range syntax is refused" "1 " "v2.9.0..topic" refs/heads/topic "$second"
exit $rc
