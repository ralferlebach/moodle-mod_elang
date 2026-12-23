#!/usr/bin/env bash
# Fixtures for the pre-publish report manifest (#55 AK8, #51 DoD2):
# release-report-manifest.py against synthetic runs, artefact listings, a
# release-gate spec with its jobs.tsv, quality manifests and service answers.
# A tag run needs, for exactly the released commit and exactly the runs that
# count (newest push run, current attempt): every internal run green with its
# required artefacts, every required job once and green in that run, and the
# quality gate's PASS from that run and attempt. External publications are
# reported as the services publish them and never decide.
# Needs bash and python3 only. Runs in supply-chain.yml (workflow security).
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
rc=0
sha=1111111111111111111111111111111111111111
run_build() {
  python3 -I "$here/release-report-manifest.py" build --sha "$sha" --repository o/r --server https://example.invalid \
    --version 2026121701 --release 2.1.0 --zip "$work/p.zip" --sbom "$work/p.cdx.json" --runs "$work/runs.json" \
    --artifacts "$work/art" --spec "$work/spec.tsv" --out "$work/m.json" "$@" > "$work/out" 2>&1
}
expect() { # expect WANT LABEL ARGS...
  local want=$1 label=$2; shift 2; local got=0
  run_build "$@" || got=$?
  # A refusal must be a decision of the script, never a crash.
  if grep -q '^Traceback' "$work/out"; then got="$got (crashed)"; fi
  if [ "$got" = "$want" ]; then echo "ok   report manifest: $label (exit $got)"; else
    echo "FAIL report manifest: $label: want $want, got $got"; cat "$work/out"; rc=1; fi
}
expect_json() { # expect_json PYTHON-EXPRESSION LABEL
  if python3 -I -c "import json,sys; m=json.load(open(sys.argv[1])); assert $1, m" "$work/m.json" 2>/dev/null; then
    echo "ok   report manifest: $2"; else echo "FAIL report manifest: $2"; python3 -I -m json.tool "$work/m.json" | head -60; rc=1; fi
}
fixture() { # fixture PYTHON-STATEMENTS: rebuild every input, then apply the statements
  python3 -I - "$work" "$sha" "$1" <<'PY'
import json, os, sys
work, sha, change = sys.argv[1], sys.argv[2], sys.argv[3]
names = {'moodle-release': ['sast-reports', 'coverage-MOODLE_503_STABLE'],
         'supply-chain': ['supply-chain-sca', 'supply-chain-build', 'supply-chain-secret-scan',
                          'supply-chain-workflow-security'],
         'coverage-measure': ['quality-gate', 'gate-php', 'gate-jest', 'coverage-php-branches'],
         'playwright': ['coverage-playwright'], 'migration-v1': ['migration-v1-7']}
runs = [{'id': 100 + i, 'path': f'.github/workflows/{p}.yml', 'head_sha': sha, 'event': 'push', 'run_number': 5,
         'run_attempt': 1, 'status': 'completed', 'conclusion': 'success'} for i, p in enumerate(names)]
art = {100 + i: [{'name': n, 'id': 1000 + 10 * i + k, 'digest': 'sha256:' + 'a' * 64}
                 for k, n in enumerate(ns)] for i, ns in enumerate(names.values())}
spec = [('.github/workflows/moodle-release.yml', 'CI'), ('.github/workflows/moodle-release.yml', '!Experimental'),
        ('.github/workflows/coverage-measure.yml', 'Quality gate'), ('.github/workflows/supply-chain.yml', 'SCA')]
jobs = [(100, 1, 'CI', 'completed', 'success'), (102, 1, 'Quality gate', 'completed', 'success'),
        (101, 1, 'SCA', 'completed', 'success')]
quality = {'decision': 'PASS', 'repository': 'o/r', 'sha': sha, 'event': 'push', 'run': {'id': '102', 'attempt': '1'},
           'coverage': {'passed': True}, 'mutation': {'passed': True}}
external = {'coveralls.json': None, 'scorecard.json': None,
            'bestpractices.json': {'id': 17713, 'badge_level': 'in_progress'}}
writejobs = True
exec(change)
json.dump(runs, open(f'{work}/runs.json', 'w'))
os.makedirs(f'{work}/art', exist_ok=True)
for f in os.listdir(f'{work}/art'):
    os.remove(f'{work}/art/{f}')
for rid, listing in art.items():
    json.dump({'artifacts': listing}, open(f'{work}/art/{rid}.json', 'w'))
open(f'{work}/spec.tsv', 'w').write('# spec\n' + ''.join(f'{p}\t{n}\n' for p, n in spec))
if writejobs:
    open(f'{work}/jobs.tsv', 'w').write(''.join('\t'.join(map(str, j)) + '\n' for j in jobs))
elif os.path.exists(f'{work}/jobs.tsv'):
    os.remove(f'{work}/jobs.tsv')
json.dump(quality, open(f'{work}/quality.json', 'w'))
os.makedirs(f'{work}/ext', exist_ok=True)
for name, value in external.items():
    if value is None:
        if os.path.exists(f'{work}/ext/{name}'):
            os.remove(f'{work}/ext/{name}')
    else:
        json.dump(value, open(f'{work}/ext/{name}', 'w'))
PY
}
echo zip > "$work/p.zip"; echo '{}' > "$work/p.cdx.json"
req=(--require --jobs "$work/jobs.tsv" --quality "$work/quality.json" --external "$work/ext")

fixture ''
expect 0 "tag run: every counted run green, artefacts, jobs and the quality PASS of the counted run" "${req[@]}"
expect_json "m['quality_gate']['decision'] == 'PASS' and m['artefact']['zip_sha256']" "binds the ZIP and the quality decision"
expect_json "m['internal_evidence']['.github/workflows/moodle-release.yml']['artefacts'][0]['name'] == 'sast-reports'" "references the SAST artefact by id and digest"
expect_json "len(m['release_gate_checks']) == 3 and all(c['conclusion'] == 'success' for c in m['release_gate_checks'])" "lists every required job, not the excluded one"
expect_json "m['public']['coveralls']['status'] == 'unconfirmed: service not reached'" "a service not reached is 'unconfirmed', not a failure"
expect_json "'in_progress' in m['public']['best_practices']['status'] and 'confirmed by the owner' not in m['public']['best_practices']['status']" "Best Practices: the level the service shows, never an owner confirmation"

fixture "external['coveralls.json'] = {'commit_sha': '2' * 40, 'covered_percent': 99.1, 'branch': 'main'}; external['scorecard.json'] = {'date': '2026-12-01', 'score': 7.1, 'repo': {'commit': '3' * 40}}"
expect 0 "green CI without a publication for this commit still passes the internal gate" "${req[@]}"
expect_json "m['public']['coveralls']['status'] == 'not published for this commit'" "an older Coveralls build is 'not published for this commit'"
expect_json "m['public']['scorecard']['status'].startswith('not published for this commit')" "an older Scorecard result is not shown as current"
fixture "external['coveralls.json'] = {'commit_sha': sha, 'covered_percent': 99.1, 'branch': 'main'}"
expect 0 "a Coveralls build of exactly this commit" "${req[@]}"
expect_json "m['public']['coveralls']['status'].startswith('published for this commit')" "is reported as published for this commit"

fixture "quality['run'] = {'id': '99', 'attempt': '1'}; runs.append(dict(runs[2], id=99, run_number=4))"
expect 1 "tag run: quality manifest of an older run of the same commit -> refused" "${req[@]}"
fixture "quality['run']['attempt'] = '1'; runs[2]['run_attempt'] = 2"
expect 1 "tag run: quality manifest of an earlier attempt of the counted run -> refused" "${req[@]}"
fixture "quality['decision'] = 'FAIL'"
expect 1 "tag run: quality gate FAIL -> refused" "${req[@]}"
fixture "quality['sha'] = '2' * 40"
expect 1 "tag run: quality manifest of another commit -> refused" "${req[@]}"
fixture "quality['event'] = 'pull_request'"
expect 1 "tag run: quality manifest of a pull request instead of the push -> refused" "${req[@]}"
fixture ''
expect 1 "tag run: no quality manifest -> refused" --require --jobs "$work/jobs.tsv" --external "$work/ext"
fixture 'writejobs = False'
expect 1 "tag run: no jobs.tsv (required checks unbound) -> refused" --require --quality "$work/quality.json"
fixture "jobs = [j for j in jobs if j[2] != 'SCA']"
expect 1 "tag run: a required job missing -> refused" "${req[@]}"
fixture "jobs = [j for j in jobs if j[2] != 'SCA'] + [(555, 1, 'SCA', 'completed', 'success')]"
expect 1 "tag run: a required job green only in another run -> refused" "${req[@]}"
fixture "jobs.append((100, 1, 'CI', 'completed', 'failure'))"
expect 1 "tag run: a required job twice in the counted run -> refused" "${req[@]}"
fixture "runs[1]['conclusion'] = 'failure'"
expect 1 "tag run: a red internal evidence run -> refused" "${req[@]}"
fixture "art[101] = [a for a in art[101] if a['name'] != 'supply-chain-sca']"
expect 1 "tag run: the SCA artefact missing -> refused" "${req[@]}"
fixture "art[101] = [a for a in art[101] if a['name'] != 'supply-chain-build']"
expect 1 "tag run: the build/SBOM artefact missing -> refused" "${req[@]}"
fixture "art[100] = [dict(a, expired=True) for a in art[100]]"
expect 1 "tag run: an expired SAST artefact -> refused" "${req[@]}"
fixture "del art[104]"
expect 1 "tag run: the artefact listing of a run missing -> refused" "${req[@]}"
# Service answers of an unexpected shape (#55 AK8): never a crash, never a success.
fixture "external['coveralls.json'] = []; external['scorecard.json'] = {'repo': 'github.com/o/r', 'date': '2026-12-17'}; external['bestpractices.json'] = 'in_progress'"
expect 0 "a service answering a JSON array, a string or a non-object 'repo' does not stop the internal gate" "${req[@]}"
expect_json "all(m['public'][k]['status'] == 'unconfirmed: unexpected answer of the service' for k in ('coveralls', 'scorecard', 'best_practices'))" "each such answer is 'unconfirmed', not published"
fixture "external['coveralls.json'] = {'commit_sha': {'value': sha}}; external['scorecard.json'] = {'repo': {'commit': [sha]}, 'score': {'x': 1}}; external['bestpractices.json'] = {'badge_level': ['passing']}"
expect 0 "nested fields of an unexpected type do not stop the internal gate" "${req[@]}"
expect_json "m['public']['coveralls']['status'].startswith('unconfirmed') and not m['public']['scorecard']['status'].startswith('published') and m['public']['best_practices']['status'].startswith('unconfirmed')" "a commit hidden in an object or list is never taken as published"
fixture ''
printf '{not json' > "$work/ext/coveralls.json"
expect 0 "a service answer that is not JSON does not stop the internal gate" "${req[@]}"
expect_json "m['public']['coveralls']['status'] == 'unconfirmed: unexpected answer of the service'" "an unreadable answer is 'unconfirmed'"
# The right commit with a broken or incomplete report (#55 AK8, re-audit 2026121702):
# "unconfirmed", never "published ... None".
fixture "external['coveralls.json'] = {'commit_sha': sha, 'covered_percent': {'error': 'missing'}, 'branch': []}; external['scorecard.json'] = {'repo': {'commit': sha}, 'score': {}, 'date': []}; external['bestpractices.json'] = {'error': 'unavailable'}"
expect 0 "the right commit with broken report fields does not stop the internal gate" "${req[@]}"
expect_json "all(m['public'][k]['status'] == 'unconfirmed: unexpected answer of the service' for k in ('coveralls', 'scorecard', 'best_practices'))" "the right commit with broken fields or an error answer is 'unconfirmed', not published"
fixture "external['coveralls.json'] = {'commit_sha': sha, 'branch': 'main'}; external['scorecard.json'] = {'repo': {'commit': sha}, 'score': 7.1}; external['bestpractices.json'] = {'id': 17713}"
expect 0 "the right commit with a missing figure, date or level" "${req[@]}"
expect_json "all(m['public'][k]['status'].startswith('unconfirmed') for k in ('coveralls', 'scorecard', 'best_practices'))" "a missing figure, date or level is 'unconfirmed'"
fixture "external['bestpractices.json'] = {'id': 99999, 'badge_level': 'passing'}"
expect 0 "a Best Practices answer for another project" "${req[@]}"
expect_json "m['public']['best_practices']['status'].startswith('unconfirmed')" "another project's level is not reported"
fixture "external['coveralls.json'] = {'commit_sha': sha, 'covered_percent': '99.68', 'branch': 'main'}; external['scorecard.json'] = {'repo': {'commit': sha}, 'score': '7.4', 'date': '2026-12-17'}; external['bestpractices.json'] = {'id': '17713', 'badge_level': ''}"
expect 0 "numeric strings and an empty level of the right commit and project" "${req[@]}"
expect_json "m['public']['coveralls']['status'] == 'published for this commit: 99.68 % (main)' and m['public']['scorecard']['status'] == 'published for this commit: score 7.4 (2026-12-17)'" "a valid report given as numeric strings is published"
expect_json "m['public']['best_practices']['status'].startswith('level published by the service: none')" "an empty level is reported as the service's own 'none', not as unconfirmed"
fixture "external['scorecard.json'] = {'repo': {'commit': '2' * 40}, 'score': {}, 'date': []}"
expect 0 "another commit with broken fields" "${req[@]}"
expect_json "m['public']['scorecard']['status'].startswith('not published for this commit') and 'date unknown' in m['public']['scorecard']['status']" "another commit stays 'not published', a broken date is not shown"

fixture "quality['repository'] = 'someone/else'"
expect 1 "tag run: quality manifest of another repository (same SHA, run and attempt) -> refused" "${req[@]}"
fixture "del quality['repository']"
expect 1 "tag run: quality manifest without a repository -> refused" "${req[@]}"
fixture "quality = [quality]"
expect 1 "tag run: quality manifest that is not a JSON object -> refused, no crash" "${req[@]}"

fixture ''
expect 0 "branch run: the manifest is written and lists what is missing" --external "$work/ext"
expect_json "'quality gate manifest missing' in m['problems'] and m['required'] is False" "a branch run lists the gaps instead of hiding them"
if python3 -I "$here/release-report-manifest.py" select --runs "$work/runs.json" --sha "$sha" | grep -qx '102 .github/workflows/coverage-measure.yml'; then
  echo "ok   report manifest: select names the counted run per workflow"; else echo "FAIL report manifest: select"; rc=1; fi
if [ "$rc" -eq 0 ]; then echo 'all report manifest fixtures passed'; else echo 'FAILURES'; fi
exit "$rc"
