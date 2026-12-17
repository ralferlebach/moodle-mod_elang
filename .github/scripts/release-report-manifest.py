#!/usr/bin/env python3
"""Pre-publish report manifest of a release candidate (#55 AK8, #51 DoD2).

    release-report-manifest.py --sha SHA --repository OWNER/REPO --server URL
        --version V --release R --zip FILE --sbom FILE --runs runs.json
        --artifacts DIR [--jobs jobs.tsv] [--quality quality.json]
        [--require] --out report-manifest.json [--summary FILE]

One file that binds what the release workflow is about to publish to the
evidence it was checked with, all for exactly one commit:

  artefact     the ZIP and the SBOM, by name and SHA-256, version and release
  checks       every job of the release gate (jobs.tsv of the gate step: run,
               attempt, name, status, conclusion) - present on tag runs, where
               the gate ran; "not run" otherwise
  quality      the quality gate's manifest (coverage of all scopes, mutation,
               diff, baseline; tests/coverage/quality_manifest.py) of the
               Coverage measurement push run of this commit: decision, run,
               SHA-256 of the manifest
  sast, sca, sbom, build
               the runs of this commit that produced them and their artefacts
               (name, id, SHA-256 digest as GitHub records it) - referenced, not
               copied: no finding text leaves its run
  public       external publications, each with its own status, never folded
               into the decision: Coveralls (Coverage workflow run of this
               commit), OpenSSF Scorecard (scorecard.yml run of this commit),
               OpenSSF Best Practices (project page). "not published" is a
               status, not an error, and no older value stands in for it.

With --require (tag runs) the manifest is a gate: it fails when the quality
gate's manifest is missing, belongs to another commit or is not PASS, or
when an internal evidence run is missing or not successful. External
services never fail it.

Reads files only (the workflow fetched runs.json and the artefact listings
with the read-only token); exit 0 written, 1 required evidence missing,
2 usage error.
"""
import argparse
import hashlib
import json
import os
import sys

# Internal evidence: workflow file -> (what it proves, artefacts to reference).
INTERNAL = {
    '.github/workflows/moodle-release.yml': ('tests, static gates and SAST', ['sast-reports']),
    '.github/workflows/supply-chain.yml': ('SCA, secret scan, reproducible build and SBOM', None),
    '.github/workflows/coverage-measure.yml': ('coverage and mutation (quality gate)', ['quality-gate']),
    '.github/workflows/playwright.yml': ('browser tests and accessibility checks', None),
    '.github/workflows/migration-v1.yml': ('migration 1.3.5 -> 2.x', None),
}
EXTERNAL = {
    'coveralls': ('.github/workflows/coverage.yml', 'https://coveralls.io/github/{repo}'),
    'scorecard': ('.github/workflows/scorecard.yml', 'https://scorecard.dev/viewer/?uri=github.com/{repo}'),
}
BEST_PRACTICES = 'https://www.bestpractices.dev/projects/17713'


def sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as handle:
        for chunk in iter(lambda: handle.read(65536), b''):
            digest.update(chunk)
    return digest.hexdigest()


def newest_push_run(runs, path, sha):
    candidates = [r for r in runs if (r.get('path') or '').split('@')[0] == path and r.get('head_sha') == sha
                  and r.get('event') == 'push']
    return max(candidates, key=lambda r: (int(r['run_number']), int(r.get('run_attempt', 1))), default=None)


def newest_run(runs, path, sha):
    candidates = [r for r in runs if (r.get('path') or '').split('@')[0] == path and r.get('head_sha') == sha]
    return max(candidates, key=lambda r: (int(r['run_number']), int(r.get('run_attempt', 1))), default=None)


def artefacts(directory, run_id):
    path = os.path.join(directory, f'{run_id}.json')
    if not os.path.isfile(path):
        return []
    with open(path, encoding='utf-8') as handle:
        listing = json.load(handle)
    return [{'name': a['name'], 'id': a['id'], 'digest': a.get('digest'), 'expired': a.get('expired', False)}
            for a in listing.get('artifacts', [])]


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    for name in ('sha', 'repository', 'server', 'version', 'release', 'zip', 'sbom', 'runs', 'artifacts', 'out'):
        parser.add_argument('--' + name, required=True)
    parser.add_argument('--jobs')
    parser.add_argument('--quality')
    parser.add_argument('--require', action='store_true')
    parser.add_argument('--summary')
    args = parser.parse_args(argv)
    try:
        with open(args.runs, encoding='utf-8') as handle:
            runs = json.load(handle)
        zipsum, sbomsum = sha256(args.zip), sha256(args.sbom)
    except (OSError, ValueError) as error:
        print(f'release report manifest: {error}', file=sys.stderr)
        return 2
    url = f'{args.server}/{args.repository}/actions/runs'
    problems = []

    checks = 'not run (no tag: the release gate only runs for a tag)'
    if args.jobs and os.path.isfile(args.jobs):
        with open(args.jobs, encoding='utf-8') as handle:
            checks = [dict(zip(('run_id', 'attempt', 'name', 'status', 'conclusion'), line.rstrip('\n').split('\t')),
                           url=f'{url}/{line.split(chr(9))[0]}') for line in handle if line.strip()]

    internal = {}
    for path, (proves, wanted) in INTERNAL.items():
        run = newest_push_run(runs, path, args.sha)
        if run is None:
            internal[path] = {'proves': proves, 'status': 'no push run for this commit'}
            problems.append(f'{path}: no push run for {args.sha}')
            continue
        listed = artefacts(args.artifacts, run['id'])
        entry = {'proves': proves, 'run_id': run['id'], 'attempt': run.get('run_attempt', 1),
                 'url': f'{url}/{run["id"]}', 'status': run.get('status'), 'conclusion': run.get('conclusion'),
                 'artefacts': [a for a in listed if wanted is None or a['name'] in wanted]}
        internal[path] = entry
        if run.get('status') != 'completed' or run.get('conclusion') != 'success':
            problems.append(f'{path}: run {run["id"]} is {run.get("status")} {run.get("conclusion")}')
        for name in wanted or []:
            if not any(a['name'] == name and not a['expired'] for a in listed):
                problems.append(f'{path}: artefact {name} missing or expired in run {run["id"]}')

    quality = {'status': 'missing'}
    if args.quality and os.path.isfile(args.quality):
        with open(args.quality, encoding='utf-8') as handle:
            data = json.load(handle)
        quality = {'decision': data.get('decision'), 'sha': data.get('sha'), 'event': data.get('event'),
                   'run': data.get('run'), 'sha256': sha256(args.quality),
                   'coverage_passed': (data.get('coverage') or {}).get('passed'),
                   'mutation_passed': (data.get('mutation') or {}).get('passed')}
        if data.get('sha') != args.sha or data.get('event') != 'push':
            problems.append(f'quality manifest belongs to {data.get("sha")} ({data.get("event")}), not to the push of '
                            f'{args.sha}')
        if data.get('decision') != 'PASS':
            problems.append(f'quality gate decision {data.get("decision")!r}')
    else:
        problems.append('quality gate manifest missing')

    public = {}
    for service, (path, link) in EXTERNAL.items():
        run = newest_run(runs, path, args.sha)
        public[service] = {
            'link': link.format(repo=args.repository),
            'status': 'not published for this commit' if run is None else
            f'{run.get("status")} {run.get("conclusion") or ""}'.strip(),
            'run': None if run is None else f'{url}/{run["id"]}',
        }
    public['best_practices'] = {'link': BEST_PRACTICES,
                                'status': 'self-assessment, confirmed by the owner (docs/dev/openssf-passing.md)'}

    manifest = {
        'kind': 'mod_elang pre-publish report manifest',
        'repository': args.repository, 'sha': args.sha, 'version': args.version, 'release': args.release,
        'artefact': {'zip': os.path.basename(args.zip), 'zip_sha256': zipsum,
                     'sbom': os.path.basename(args.sbom), 'sbom_sha256': sbomsum},
        'release_gate_checks': checks,
        'quality_gate': quality,
        'internal_evidence': internal,
        'public': public,
        'note': 'External publications are reported, never part of the decision; a missing one is "not published".',
        'problems': problems,
        'required': args.require,
    }
    with open(args.out, 'w', encoding='utf-8') as handle:
        json.dump(manifest, handle, indent=1, sort_keys=True)
        handle.write('\n')
    lines = ['', '### Pre-publish report manifest', '',
             f'Commit `{args.sha}`, `{os.path.basename(args.zip)}` SHA-256 `{zipsum}`.',
             f'Quality gate: {quality.get("decision", "missing")}.']
    lines += [f'- {name}: {value["status"]} ({value["link"]})' for name, value in public.items()]
    lines += [f'- problem: {p}' for p in problems]
    text = '\n'.join(lines) + '\n'
    print(text)
    if args.summary:
        with open(args.summary, 'a', encoding='utf-8') as handle:
            handle.write(text)
    return 1 if args.require and problems else 0


if __name__ == '__main__':
    sys.exit(main())
