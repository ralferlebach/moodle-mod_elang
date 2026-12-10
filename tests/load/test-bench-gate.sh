#!/bin/bash
# Negative fixtures for the performance-budget gate of tests/load/bench.php (#52).
#
# Builds measurements that sit exactly on every budget in budgets.json, proves
# that bench.php --checkonly accepts them, then breaks one thing at a time —
# a query count, a p95, a peak, an error, a statement count that grows with
# the activity (N+1), an answer that costs more than the first, a failed
# concurrent process, a missing operation, a plan without an index, a missing
# budget file — and proves that each is refused. Run from the Moodle root of
# an initialised PHPUnit site (bench.php connects to it, measures nothing).
set -uo pipefail
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
failures=0

python3 -I - "$here/budgets.json" "$work/ok.json" <<'PY'
import json, sys
budgets = json.load(open(sys.argv[1]))
results = {'env': {}, 'explain': [], 'sizes': {}}
for size in ('small', 'large'):
    ops = {}
    for op, b in budgets['ops'].items():
        if size not in b['queries']:
            continue
        ops[op] = {'n': 5, 'p50': 1, 'p95': b['p95_ms'][size], 'p99': b['p95_ms'][size], 'max': b['p95_ms'][size],
                   'errors': 0, 'errorkinds': {}, 'qmin': 1, 'qmax': b['queries'][size], 'reads': 1, 'writes': 0,
                   'peakmb': b['peak_mb'][size]}
    results['sizes'][size] = {'ops': ops, 'nplus1_submit': {'first': 26, 'last': 26, 'answers': 50},
                              'concurrency': {'workers': 8, 'wallms': 1, 'failedprocesses': 0}}
# Flat operations: the large activity costs exactly as much as the small one.
for op in budgets['flat_queries']:
    for size in ('small', 'large'):
        if op in results['sizes'][size]['ops']:
            results['sizes'][size]['ops'][op]['qmax'] = min(budgets['ops'][op]['queries']['small'],
                                                            budgets['ops'][op]['queries']['large'])
json.dump(results, open(sys.argv[2], 'w'))
PY

# variant NAME PYTHON: a copy of ok.json changed by the code (r = results, b = budgets).
variant() {
    python3 -I - "$work/ok.json" "$work/$1.json" "$2" "$here/budgets.json" <<'PY'
import json, sys
r = json.load(open(sys.argv[1]))
b = json.load(open(sys.argv[4]))
exec(sys.argv[3])
json.dump(r, open(sys.argv[2], 'w'))
PY
}

# expect LABEL EXIT PATTERN RESULTS [BUDGETS]
expect() {
    local out rc
    out=$(php "$here/bench.php" --checkonly="$4" --budgets="${5:-$here/budgets.json}" 2>&1)
    rc=$?
    if [ "$rc" -eq "$2" ] && grep -qF -- "$3" <<< "$out"; then
        echo "ok      $1 (exit $rc)"
    else
        echo "FAILED  $1: expected exit $2 with '$3', got $rc"
        sed 's/^/        /' <<< "$out" | head -10
        failures=$((failures + 1))
    fi
}

expect "measurements exactly on every budget" 0 "All budgets met." "$work/ok.json"
variant queries "r['sizes']['small']['ops']['write.submit_response']['qmax'] = b['ops']['write.submit_response']['queries']['small'] + 1"
expect "one statement more per answer" 1 "small write.submit_response: queries" "$work/queries.json"
variant p95 "r['sizes']['large']['ops']['read.get_attempt_cues']['p95'] += 1"
expect "p95 above budget" 1 "large read.get_attempt_cues: p95_ms" "$work/p95.json"
variant peak "r['sizes']['large']['ops']['authoring.get_version_content']['peakmb'] += 1"
expect "peak memory above budget" 1 "large authoring.get_version_content: peak_mb" "$work/peak.json"
variant error "r['sizes']['small']['ops']['write.finish_attempt'].update(errors=1, errorkinds={'ws:x': 1})"
expect "a single error" 1 "small write.finish_attempt: 1 error(s)" "$work/error.json"
variant grows "r['sizes']['large']['ops']['read.get_attempt_exercise']['qmax'] = r['sizes']['small']['ops']['read.get_attempt_exercise']['qmax'] + 4"
expect "statements grow with the activity (N+1)" 1 "(grows with size)" "$work/grows.json"
variant nplus1 "r['sizes']['large']['nplus1_submit'].update(last=27, answers=2000)"
expect "the 2000th answer costs more than the first" 1 "(N+1)" "$work/nplus1.json"
variant workers "r['sizes']['small']['concurrency']['failedprocesses'] = 1"
expect "a concurrent learner process failed" 1 "worker process(es) failed" "$work/workers.json"
variant missing "del r['sizes']['large']['ops']['restore.activity']"
expect "an operation was not measured" 1 "large restore.activity: not measured" "$work/missing.json"
variant plan "r['explain'] = {'findings': ['elang_response: no usable index for SELECT ...']}"
expect "a hot statement without a usable index" 1 "query plan: elang_response: no usable index" "$work/plan.json"
expect "unreadable budgets are a harness error" 2 "unreadable" "$work/ok.json" "$work/none.json"

if [ "$failures" -ne 0 ]; then
    echo "$failures bench-gate fixture(s) failed."
    exit 1
fi
echo "All bench-gate fixtures passed."
