#!/usr/bin/env bash
# Fixtures for the pre-publish report manifest (#55 AK8, #51 DoD2):
# release-report-manifest.py against synthetic runs, artefact listings and
# quality manifests. A tag run needs a PASS of the quality gate for exactly
# the released commit and every internal evidence run green; external
# publications are reported with their status and never decide.
# Needs bash and python3 only. Runs in supply-chain.yml (workflow security).
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
rc=0
sha=1111111111111111111111111111111111111111
expect() { # expect WANT LABEL ARGS...
  local want=$1 label=$2; shift 2; local got=0
  python3 -I "$here/release-report-manifest.py" --sha "$sha" --repository o/r --server https://example.invalid \
    --version 2026121700 --release 2.1.0 --zip "$work/p.zip" --sbom "$work/p.cdx.json" --runs "$work/runs.json" \
    --artifacts "$work/art" --out "$work/m.json" "$@" > "$work/out" 2>&1 || got=$?
  if [ "$got" = "$want" ]; then echo "ok   report manifest: $label (exit $got)"; else
    echo "FAIL report manifest: $label: want $want, got $got"; cat "$work/out"; rc=1; fi
}
expect_json() { # expect_json PYTHON-EXPRESSION LABEL
  if python3 -I -c "import json,sys; m=json.load(open(sys.argv[1])); assert $1, m" "$work/m.json" 2>/dev/null; then
    echo "ok   report manifest: $2"; else echo "FAIL report manifest: $2"; rc=1; fi
}
echo zip > "$work/p.zip"; echo '{}' > "$work/p.cdx.json"; mkdir -p "$work/art"
python3 -I - "$work" "$sha" <<'PY'
import json, sys
work, sha = sys.argv[1], sys.argv[2]
paths = ['moodle-release', 'supply-chain', 'coverage-measure', 'playwright', 'migration-v1']
runs = [{'id': i + 1, 'path': f'.github/workflows/{p}.yml', 'head_sha': sha, 'event': 'push', 'run_number': 1,
         'run_attempt': 1, 'status': 'completed', 'conclusion': 'success'} for i, p in enumerate(paths)]
json.dump(runs, open(f'{work}/runs.json', 'w'))
json.dump({'artifacts': [{'name': 'sast-reports', 'id': 10, 'digest': 'sha256:aa'}]}, open(f'{work}/art/1.json', 'w'))
json.dump({'artifacts': [{'name': 'quality-gate', 'id': 30, 'digest': 'sha256:cc'}]}, open(f'{work}/art/3.json', 'w'))
def quality(name, decision='PASS', s=sha, event='push'):
    json.dump({'decision': decision, 'sha': s, 'event': event, 'run': {'id': '3'},
               'coverage': {'passed': True}, 'mutation': {'passed': True}}, open(f'{work}/{name}.json', 'w'))
quality('pass'); quality('fail', decision='FAIL'); quality('other', s='2' * 40); quality('pr', event='pull_request')
red = json.load(open(f'{work}/runs.json')); red[1]['conclusion'] = 'failure'
json.dump(red, open(f'{work}/runs-red.json', 'w'))
PY
expect 0 "tag run: quality PASS for this commit, evidence green" --require --quality "$work/pass.json"
expect_json "m['public']['coveralls']['status'] == 'not published for this commit'" "an external service without a run is 'not published', not a failure"
expect_json "m['quality_gate']['decision'] == 'PASS' and m['artefact']['zip_sha256']" "binds the ZIP and the quality decision"
expect_json "m['internal_evidence']['.github/workflows/moodle-release.yml']['artefacts'][0]['name'] == 'sast-reports'" "references the SAST artefact by id and digest"
expect 1 "tag run: no quality manifest -> refused" --require
expect 1 "tag run: quality gate FAIL -> refused" --require --quality "$work/fail.json"
expect 1 "tag run: quality manifest of another commit -> refused" --require --quality "$work/other.json"
expect 1 "tag run: quality manifest of a pull request instead of the push -> refused" --require --quality "$work/pr.json"
cp "$work/runs.json" "$work/runs-green.json"; cp "$work/runs-red.json" "$work/runs.json"
expect 1 "tag run: a red internal evidence run -> refused" --require --quality "$work/pass.json"
cp "$work/runs-green.json" "$work/runs.json"; rm "$work/art/1.json"
expect 1 "tag run: the SAST artefact missing -> refused" --require --quality "$work/pass.json"
expect 0 "branch run: the manifest is written and reports what is missing" 
expect_json "'quality gate manifest missing' in m['problems'] and m['required'] is False" "a branch run lists the gap instead of hiding it"
if [ "$rc" -eq 0 ]; then echo 'all report manifest fixtures passed'; else echo 'FAILURES'; fi
exit "$rc"
