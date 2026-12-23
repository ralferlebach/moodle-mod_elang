#!/usr/bin/env python3
"""Pre-publish report manifest of a release candidate (#55 AK8, #51 DoD2).

    release-report-manifest.py select --runs runs.json --sha SHA
        prints, one per line, "<run id> <workflow path>" of the run of every
        internal evidence workflow that counts for SHA (newest push run)

    release-report-manifest.py build --sha SHA --repository OWNER/REPO --server URL
        --version V --release R --zip FILE --sbom FILE --runs runs.json
        --artifacts DIR [--jobs jobs.tsv] --spec release-gate-required.tsv
        [--quality quality.json] [--external DIR] [--require]
        --out report-manifest.json [--summary FILE]

One file that binds what the release workflow is about to publish to the
evidence it was checked with, all for exactly one commit and exactly the
runs that count for it:

  artefact     the ZIP and the SBOM, by name and SHA-256, version and release
  runs         for every internal evidence workflow, the run that counts: the
               newest push run of the commit (run number, then attempt) - its
               id, attempt, URL and conclusion, and its required artefacts by
               name, id and digest (REQUIRED below). Findings are referenced,
               never copied.
  checks       every job the release gate requires (the spec), found in
               jobs.tsv in exactly that run, completed and successful
  quality      quality.json of the quality gate: it must name this commit, the
               push event, and exactly the counted Coverage measurement run and
               attempt; its decision must be PASS
  public       Coveralls, OpenSSF Scorecard and OpenSSF Best Practices, each
               with the state the service itself publishes, read by the
               workflow from the service (DIR/coveralls.json, scorecard.json,
               bestpractices.json): "published for this commit" only when the
               service names this commit; another commit, a missing answer or
               an unreachable service are said as such. Never part of the
               decision, never an owner confirmation (the self-assessment is
               reported with the level the service shows).

With --require (tag runs) every internal part is a gate: a run missing or not
successful, a required artefact missing or expired, jobs.tsv missing, a
required job missing, duplicated, in another run or not green, quality.json
missing or not bound to the counted run and attempt, or not PASS - each
refuses the release. External services never do.

Reads files only (the workflow fetched everything with the read-only token);
exit 0 written, 1 required evidence missing, 2 usage error.
"""
import argparse
import hashlib
import json
import os
import re
import sys

# Internal evidence: workflow file -> (what it proves, artefacts that must be
# there; a trailing '*' is a prefix, as the name carries a run number).
REQUIRED = {
    '.github/workflows/moodle-release.yml': ('tests, static gates and SAST',
                                             ['sast-reports', 'coverage-MOODLE_503_STABLE']),
    '.github/workflows/supply-chain.yml': ('SCA, secret scan, workflow security, reproducible build and SBOM',
                                           ['supply-chain-sca', 'supply-chain-build', 'supply-chain-secret-scan',
                                            'supply-chain-workflow-security']),
    '.github/workflows/coverage-measure.yml': ('coverage of all scopes and mutation (quality gate)',
                                               ['quality-gate', 'gate-php', 'gate-jest', 'coverage-php-branches']),
    '.github/workflows/playwright.yml': ('browser tests and accessibility checks', ['coverage-playwright']),
    '.github/workflows/migration-v1.yml': ('migration 1.3.5 -> 2.x', ['migration-v1-*']),
}
QUALITY = '.github/workflows/coverage-measure.yml'
BEST_PRACTICES = 'https://www.bestpractices.dev/projects/17713'


def sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as handle:
        for chunk in iter(lambda: handle.read(65536), b''):
            digest.update(chunk)
    return digest.hexdigest()


def counted_runs(runs, sha):
    """The run that counts per internal workflow: newest push run of sha."""
    chosen = {}
    for run in runs:
        path = (run.get('path') or '').split('@')[0]
        if path not in REQUIRED or run.get('head_sha') != sha or run.get('event') != 'push':
            continue
        key = (int(run['run_number']), int(run.get('run_attempt', 1)))
        if path not in chosen or key > chosen[path][0]:
            chosen[path] = (key, run)
    return {path: run for path, (_, run) in chosen.items()}


def artefacts(directory, run_id):
    path = os.path.join(directory, f'{run_id}.json')
    if not os.path.isfile(path):
        return None
    with open(path, encoding='utf-8') as handle:
        listing = json.load(handle)
    return [{'name': a['name'], 'id': a['id'], 'digest': a.get('digest'), 'expired': bool(a.get('expired'))}
            for a in listing.get('artifacts', [])]


def wanted(name, pattern):
    return name.startswith(pattern[:-1]) if pattern.endswith('*') else name == pattern


def spec_jobs(spec):
    """(workflow path, job name) of every required job of the spec."""
    jobs = []
    with open(spec, encoding='utf-8') as handle:
        for line in handle:
            line = line.rstrip('\n')
            if not line or line.startswith('#'):
                continue
            path, name = line.split('\t', 1)
            if not name.startswith('!'):
                jobs.append((path, name))
    return jobs


def check_jobs(jobsfile, spec, counted, problems):
    """The required jobs, each exactly once in its counted run, completed/success."""
    if not jobsfile or not os.path.isfile(jobsfile):
        problems.append('jobs.tsv of the release gate missing: the required checks are not bound')
        return 'missing'
    rows = []
    with open(jobsfile, encoding='utf-8') as handle:
        for line in handle:
            if line.strip():
                run_id, attempt, name, status, conclusion = (line.rstrip('\n').split('\t') + [''] * 5)[:5]
                rows.append({'run_id': run_id, 'attempt': attempt, 'name': name, 'status': status,
                             'conclusion': conclusion})
    checks = []
    for path, name in spec_jobs(spec):
        run = counted.get(path)
        if run is None:
            problems.append(f'{name} ({path}): no counted run')
            continue
        found = [r for r in rows if r['run_id'] == str(run['id']) and r['name'] == name]
        if len(found) != 1:
            elsewhere = [r['run_id'] for r in rows if r['name'] == name and r['run_id'] != str(run['id'])]
            problems.append(f'{name} ({path}): {len(found)} times in the counted run {run["id"]}'
                            + (f', found in other runs {elsewhere}' if elsewhere else ''))
            continue
        row = found[0]
        if row['attempt'] != str(run.get('run_attempt', 1)):
            problems.append(f'{name}: attempt {row["attempt"]}, the counted run is at attempt {run.get("run_attempt", 1)}')
        if row['status'] != 'completed' or row['conclusion'] != 'success':
            problems.append(f'{name}: {row["status"]} {row["conclusion"]}')
        checks.append(dict(row, workflow=path))
    return checks


def field(data, *keys):
    """A nested value reached only through JSON objects; None for any other shape."""
    for key in keys:
        if not isinstance(data, dict):
            return None
        data = data.get(key)
    return data


def check_quality(path, counted, repository, sha, problems):
    run = counted.get(QUALITY)
    if not path or not os.path.isfile(path):
        problems.append('quality gate manifest missing')
        return {'status': 'missing'}
    try:
        with open(path, encoding='utf-8') as handle:
            data = json.load(handle)
    except ValueError:
        data = None
    if not isinstance(data, dict):
        problems.append('quality gate manifest is not a JSON object')
        return {'status': 'unreadable', 'sha256': sha256(path)}
    named = field(data, 'run') if isinstance(field(data, 'run'), dict) else {}
    quality = {'decision': data.get('decision'), 'repository': data.get('repository'), 'sha': data.get('sha'),
               'event': data.get('event'), 'run': named, 'sha256': sha256(path),
               'coverage_passed': field(data, 'coverage', 'passed'),
               'mutation_passed': field(data, 'mutation', 'passed')}
    if data.get('repository') != repository:
        problems.append(f'quality manifest belongs to repository {data.get("repository")!r}, not {repository}')
    if data.get('sha') != sha or data.get('event') != 'push':
        problems.append(f'quality manifest belongs to {data.get("sha")} ({data.get("event")}), not to the push of {sha}')
    if run is None or str(named.get('id')) != str(run['id']) or str(named.get('attempt')) != str(run.get('run_attempt', 1)):
        counted_id = None if run is None else f'{run["id"]} attempt {run.get("run_attempt", 1)}'
        problems.append(f'quality manifest of run {named.get("id")} attempt {named.get("attempt")}, '
                        f'but the run that counts is {counted_id}')
    if data.get('decision') != 'PASS':
        problems.append(f'quality gate decision {data.get("decision")!r}')
    return quality


NOT_REACHED = 'unconfirmed: service not reached'
UNEXPECTED = 'unconfirmed: unexpected answer of the service'


def read_service(directory, name):
    """The service's own answer as a JSON object, or a reason why there is none.

    Returns (object, None) or (None, NOT_REACHED / UNEXPECTED). Whatever a
    service answers never raises here: an answer of another shape is
    "unconfirmed", never a success and never a crash of the gate.
    """
    if not directory:
        return None, NOT_REACHED
    path = os.path.join(directory, name)
    try:
        with open(path, encoding='utf-8') as handle:
            data = json.load(handle)
    except OSError:
        return None, NOT_REACHED
    except ValueError:
        return None, UNEXPECTED
    return (data, None) if isinstance(data, dict) else (None, UNEXPECTED)


NUMBER = re.compile(r'^-?[0-9]+(\.[0-9]+)?$')
BEST_PRACTICES_ID = 17713


def number(value):
    """A number from a service answer (also as a numeric string); None for anything else."""
    if isinstance(value, bool):
        return None
    if isinstance(value, (int, float)):
        return value
    if isinstance(value, str) and NUMBER.match(value.strip()):
        return value.strip()
    return None


def word(value):
    """A non-empty string from a service answer; None for anything else."""
    return value if isinstance(value, str) and value.strip() else None


def public_status(directory, repository, sha):
    """What each service publishes, from its own answer.

    "published for this commit" needs the commit and every field the
    statement shows, of the expected type: a report with the right commit
    but a missing or broken figure is "unconfirmed", never a success. Another
    commit is "not published for this commit". Nothing here decides the
    internal gate.
    """
    coveralls, why = read_service(directory, 'coveralls.json')
    commit = None if coveralls is None else word(coveralls.get('commit_sha'))
    if coveralls is None or commit is None:
        cstate = why or UNEXPECTED
    elif commit != sha:
        cstate = 'not published for this commit'
    elif number(coveralls.get('covered_percent')) is None or word(coveralls.get('branch')) is None:
        cstate = UNEXPECTED
    else:
        cstate = (f'published for this commit: {number(coveralls.get("covered_percent"))} % '
                  f'({word(coveralls.get("branch"))})')
    scorecard, why = read_service(directory, 'scorecard.json')
    commit = None if scorecard is None else word(field(scorecard, 'repo', 'commit'))
    if scorecard is None or commit is None:
        sstate = why or UNEXPECTED
    elif commit != sha:
        date = word(scorecard.get('date')) or 'date unknown'
        sstate = f'not published for this commit (latest analysed commit: {commit}, {date})'
    elif number(scorecard.get('score')) is None or word(scorecard.get('date')) is None:
        sstate = UNEXPECTED
    else:
        sstate = f'published for this commit: score {number(scorecard.get("score"))} ({word(scorecard.get("date"))})'
    practices, why = read_service(directory, 'bestpractices.json')
    if practices is None:
        pstate = why
    elif ('error' in practices or 'badge_level' not in practices
          or not isinstance(practices.get('badge_level'), str)
          or str(practices.get('id')) != str(BEST_PRACTICES_ID)):
        # An error answer, another project, or no level field at all: nothing
        # was published that this manifest could report.
        pstate = UNEXPECTED
    else:
        # The service's own level; an empty level is reported as such.
        pstate = (f'level published by the service: {practices.get("badge_level") or "none"} '
                  f'(self-assessment; not confirmed by this manifest)')
    return {
        'coveralls': {'link': f'https://coveralls.io/github/{repository}', 'status': cstate},
        'scorecard': {'link': f'https://scorecard.dev/viewer/?uri=github.com/{repository}', 'status': sstate},
        'best_practices': {'link': BEST_PRACTICES, 'status': pstate},
    }


def build(args):
    with open(args.runs, encoding='utf-8') as handle:
        runs = json.load(handle)
    zipsum, sbomsum = sha256(args.zip), sha256(args.sbom)
    url = f'{args.server}/{args.repository}/actions/runs'
    problems = []
    counted = counted_runs(runs, args.sha)
    internal = {}
    for path, (proves, names) in REQUIRED.items():
        run = counted.get(path)
        if run is None:
            internal[path] = {'proves': proves, 'status': 'no push run for this commit'}
            problems.append(f'{path}: no push run for {args.sha}')
            continue
        listed = artefacts(args.artifacts, run['id'])
        entry = {'proves': proves, 'run_id': run['id'], 'attempt': run.get('run_attempt', 1),
                 'url': f'{url}/{run["id"]}', 'status': run.get('status'), 'conclusion': run.get('conclusion'),
                 'artefacts': [a for a in (listed or []) if any(wanted(a['name'], n) for n in names)]}
        internal[path] = entry
        if run.get('status') != 'completed' or run.get('conclusion') != 'success':
            problems.append(f'{path}: run {run["id"]} is {run.get("status")} {run.get("conclusion")}')
        if listed is None:
            problems.append(f'{path}: artefact listing of run {run["id"]} missing')
        for name in names:
            if not any(wanted(a['name'], name) and not a['expired'] and a['digest'] for a in listed or []):
                problems.append(f'{path}: artefact {name} missing, expired or without digest in run {run["id"]}')
    checks = check_jobs(args.jobs, args.spec, counted, problems)
    quality = check_quality(args.quality, counted, args.repository, args.sha, problems)
    manifest = {
        'kind': 'mod_elang pre-publish report manifest',
        'repository': args.repository, 'sha': args.sha, 'version': args.version, 'release': args.release,
        'artefact': {'zip': os.path.basename(args.zip), 'zip_sha256': zipsum,
                     'sbom': os.path.basename(args.sbom), 'sbom_sha256': sbomsum},
        'release_gate_checks': checks,
        'quality_gate': quality,
        'internal_evidence': internal,
        'public': public_status(args.external, args.repository, args.sha),
        'note': 'External publications are reported as the services publish them and never decide; '
                '"not published" and "unconfirmed" are states, not failures.',
        'problems': problems,
        'required': args.require,
    }
    with open(args.out, 'w', encoding='utf-8') as handle:
        json.dump(manifest, handle, indent=1, sort_keys=True)
        handle.write('\n')
    lines = ['', '### Pre-publish report manifest', '',
             f'Commit `{args.sha}`, `{os.path.basename(args.zip)}` SHA-256 `{zipsum}`.',
             f'Quality gate: {quality.get("decision", "missing")}.']
    lines += [f'- {name}: {value["status"]} ({value["link"]})' for name, value in manifest['public'].items()]
    lines += [f'- problem: {p}' for p in problems]
    text = '\n'.join(lines) + '\n'
    print(text)
    if args.summary:
        with open(args.summary, 'a', encoding='utf-8') as handle:
            handle.write(text)
    return 1 if args.require and problems else 0


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    sub = parser.add_subparsers(dest='command', required=True)
    select = sub.add_parser('select')
    select.add_argument('--runs', required=True)
    select.add_argument('--sha', required=True)
    make = sub.add_parser('build')
    for name in ('sha', 'repository', 'server', 'version', 'release', 'zip', 'sbom', 'runs', 'artifacts', 'out',
                 'spec'):
        make.add_argument('--' + name, required=True)
    for name in ('jobs', 'quality', 'external', 'summary'):
        make.add_argument('--' + name)
    make.add_argument('--require', action='store_true')
    args = parser.parse_args(argv)
    if not re.fullmatch(r'[0-9a-f]{40}', args.sha):
        print(f'release report manifest: not a commit SHA: {args.sha!r}', file=sys.stderr)
        return 2
    try:
        if args.command == 'select':
            with open(args.runs, encoding='utf-8') as handle:
                for path, run in sorted(counted_runs(json.load(handle), args.sha).items()):
                    print(run['id'], path)
            return 0
        return build(args)
    except (OSError, ValueError, KeyError) as error:
        print(f'release report manifest: {error}', file=sys.stderr)
        return 2


if __name__ == '__main__':
    sys.exit(main())
