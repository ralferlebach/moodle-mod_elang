#!/usr/bin/env python3
"""Validate and merge the coverage artefacts of one commit before publication (#55 AK1, AK8).

The Coverage workflow downloads the coverage-* artefacts of the test runs of
one pushed commit into reports/<run id>/<artefact name>/. Before anything is
sent to Coveralls this script checks that every artefact is one the trusted
workflows promise and that it belongs to exactly that commit, then merges the
reports into one deterministic LCOV file:

  * only allowed artefact names, each exactly once, from the expected run of
    the expected workflow; every file in an artefact is a declared report or
    its manifest — anything else is refused, not ignored;
  * every manifest names the expected repository, commit SHA, ref
    (refs/heads/<branch>), push event, run id (the run the artefact was
    downloaded from), the run's current attempt (an artefact left over from
    an earlier attempt is refused) and workflow;
  * report paths are repository-relative, without '..', and exist in the
    checkout of that SHA; paths outside the coverage scopes of
    tests/coverage/gate.json (the Moodle test generator, for instance) are
    dropped and listed;
  * reports are merged per file and line (a line is covered when any report
    covered it; branches the same), so a file measured by PHPUnit, Behat and
    Playwright counts once, with one denominator — no double weighting;
  * every production file of a scope must appear in some report; a missing
    one is refused, because the published figure would cover less code than
    the plugin has;
  * output is sorted and therefore byte-identical for identical inputs.

Writes the merged LCOV and a publish manifest (JSON) that lists every input
with its SHA-256, run and job, and the merged totals. Reads data only: no
artefact content is executed or evaluated, and the script never sees a token.

Exit status: 0 valid, 1 refused (with the reasons on stderr).

Usage:
  collect.py --reports DIR --src CHECKOUT --sha SHA --branch BRANCH --repository OWNER/REPO
             --selected selected.json --out merged.lcov --manifest publish.json
             [--event pull_request --ref refs/pull/N/merge]

--event and --ref are for the quality gate of a pull request (quality_runs.py):
the reports of its exact merge candidate carry that event and ref, and
--branch is then the base branch that decides which workflows deliver them.
The default is a push to --branch, as the Coveralls collector uses it.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import argparse
import hashlib
import json
import os
import re
import sys

sys.dont_write_bytecode = True
sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import gate  # noqa: E402  (same directory; data-only helpers)

# Which artefacts each workflow (identified by its file, not its display name)
# uploads, and which reports each artefact holds. The collector accepts these
# and nothing else.
# The browser suites deliver two reports each: lines (behat.lcov,
# playwright.lcov) and the branches of the entry points and everything they
# reach (behatbranches.lcov, playwrightbranches.lcov) — scope php_entry is
# judged over them (docs/dev/coverage.md section 8).
EXPECTED = {
    'main': {
        '.github/workflows/moodle-release.yml': {
            'coverage-MOODLE_503_STABLE': ['phpunit.xml', 'behat.lcov', 'behatbranches.lcov', 'jest.lcov']},
        '.github/workflows/playwright.yml': {'coverage-playwright': ['playwright.lcov', 'playwrightbranches.lcov']},
        '.github/workflows/coverage-measure.yml': {'coverage-php-branches': ['phpbranches.lcov']},
    },
    'development': {
        '.github/workflows/moodle-ci.yml': {'coverage-phpunit': ['phpunit.xml'],
                                            'coverage-behat': ['behat.lcov', 'behatbranches.lcov'],
                                            'coverage-jest': ['jest.lcov']},
        '.github/workflows/playwright.yml': {'coverage-playwright': ['playwright.lcov', 'playwrightbranches.lcov']},
        '.github/workflows/coverage-measure.yml': {'coverage-php-branches': ['phpbranches.lcov']},
    },
}
MANIFEST_KEYS = ('report', 'sha', 'ref', 'workflow', 'run_id', 'run_attempt', 'job', 'repository', 'event')


class Refused(Exception):
    """The inputs must not be published."""


def read_manifest(path):
    values = {}
    with open(path, encoding='utf-8') as handle:
        for line in handle:
            line = line.rstrip('\n')
            if not line:
                continue
            if '=' not in line:
                raise Refused(f'{path}: malformed manifest line {line!r}')
            key, value = line.split('=', 1)
            if key in values:
                raise Refused(f'{path}: {key} given twice')
            values[key] = value
    return values


def sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as handle:
        for chunk in iter(lambda: handle.read(65536), b''):
            digest.update(chunk)
    return digest.hexdigest()


def collect(args):
    errors = []
    if not re.fullmatch(r'[0-9a-f]{40}', args.sha):
        raise Refused(f'not a full commit SHA: {args.sha}')
    if args.event not in ('push', 'pull_request'):
        raise Refused(f'unexpected event {args.event!r}')
    ref = args.ref or f'refs/heads/{args.branch}'
    if args.event == 'push' and ref != f'refs/heads/{args.branch}':
        raise Refused(f'a push of {args.branch} has the ref refs/heads/{args.branch}, not {ref}')
    if args.event == 'pull_request' and not re.fullmatch(r'refs/pull/[0-9]+/merge', ref):
        raise Refused(f'not the merge ref of a pull request: {ref!r}')
    if args.branch not in EXPECTED:
        raise Refused(f'no coverage publication is defined for branch {args.branch!r}')
    expected = EXPECTED[args.branch]
    with open(args.selected, encoding='utf-8') as handle:
        selected = json.load(handle)
    runs = {}
    paths = {}
    attempts = {}
    for run_id, run in selected.items():
        if not run_id.isdigit():
            raise Refused(f'malformed run id {run_id!r}')
        runs[run_id] = run['workflow']
        paths[run_id] = run['path']
        attempts[run_id] = str(run['attempt'])
    if sorted(paths.values()) != sorted(expected):
        raise Refused(f'runs of {sorted(paths.values())} do not match the workflow files expected for '
                      f'{args.branch}: {sorted(expected)}')

    with open(args.config, encoding='utf-8') as handle:
        config = json.load(handle)
    files = gate.list_code_files(args.src)
    scopes, _excluded, _unclassified = gate.classify(files, config)
    inscope = {p for paths in scopes.values() for p in paths}

    present = sorted(os.listdir(args.reports)) if os.path.isdir(args.reports) else []
    for entry in present:
        if entry not in runs:
            errors.append(f'reports/{entry}: not one of the expected runs {sorted(runs)}')
    inputs = []
    merged = {}
    dropped = set()
    for run_id, workflow in sorted(runs.items()):
        rundir = os.path.join(args.reports, run_id)
        artefacts = sorted(os.listdir(rundir)) if os.path.isdir(rundir) else []
        wanted = expected[paths[run_id]]
        for name in artefacts:
            if name not in wanted:
                errors.append(f'run {run_id} ({workflow}): unexpected artefact {name!r}')
        for name, reports in sorted(wanted.items()):
            artdir = os.path.join(rundir, name)
            if not os.path.isdir(artdir):
                errors.append(f'run {run_id} ({workflow}): artefact {name} missing')
                continue
            declared = set()
            for report in reports:
                declared.add(report)
                declared.add(report.rsplit('.', 1)[0] + '.manifest')
            for base, dirs, names in os.walk(artdir):
                for entry in dirs + names:
                    relative = os.path.relpath(os.path.join(base, entry), artdir)
                    full = os.path.join(base, entry)
                    if os.path.islink(full) or relative not in declared:
                        errors.append(f'{name}: unexpected file {relative!r}')
            for report in reports:
                path = os.path.join(artdir, report)
                manifestpath = os.path.join(artdir, report.rsplit('.', 1)[0] + '.manifest')
                if not os.path.isfile(path) or not os.path.isfile(manifestpath):
                    errors.append(f'{name}: {report} or its manifest missing')
                    continue
                try:
                    manifest = read_manifest(manifestpath)
                except Refused as error:
                    errors.append(str(error))
                    continue
                wrong = []
                for key in MANIFEST_KEYS:
                    if key not in manifest:
                        wrong.append(f'{key} missing')
                want = {'report': report, 'sha': args.sha, 'ref': ref,
                        'workflow': workflow, 'run_id': run_id, 'run_attempt': attempts[run_id],
                        'repository': args.repository, 'event': args.event}
                for key, value in want.items():
                    if key in manifest and manifest[key] != value:
                        wrong.append(f'{key}={manifest[key]!r}, expected {value!r}')
                if wrong:
                    errors.append(f'{name}/{report}: manifest refused: ' + '; '.join(wrong))
                    continue
                try:
                    records = gate.parse_clover(path) if report.endswith('.xml') else gate.parse_lcov(path)
                except (Refused, gate.InputError) as error:
                    errors.append(str(error))
                    continue
                for filename in sorted(records):
                    if filename.startswith('/') or '..' in filename.split('/') or '\\' in filename:
                        errors.append(f'{name}/{report}: path not repository-relative: {filename}')
                        continue
                    if not os.path.isfile(os.path.join(args.src, filename)):
                        errors.append(f'{name}/{report}: {filename} does not exist at {args.sha}')
                        continue
                    if filename not in inscope:
                        dropped.add(filename)
                        del records[filename]
                gate.merge(merged, records)
                inputs.append({
                    'workflow': workflow, 'run_id': run_id, 'artefact': name, 'report': report,
                    'job': manifest['job'], 'moodle': manifest.get('moodle', ''), 'sha256': sha256(path),
                    'files': len(records),
                })
    if errors:
        raise Refused('\n'.join(errors))

    lcov = []
    totals = {'files': 0, 'lines': 0, 'hit_lines': 0, 'branches': 0, 'hit_branches': 0}
    for filename in sorted(merged):
        data = merged[filename]
        lcov.append('TN:')
        lcov.append(f'SF:{filename}')
        for number in sorted(data['lines']):
            lcov.append(f'DA:{number},{data["lines"][number]}')
        hit = sum(1 for h in data['lines'].values() if h > 0)
        lcov.append(f'LF:{len(data["lines"])}')
        lcov.append(f'LH:{hit}')
        if data['branches']:
            for key in sorted(data['branches'], key=lambda k: (k[0], k[1], k[2])):
                lcov.append(f'BRDA:{key[0]},{key[1]},{key[2]},{data["branches"][key]}')
            bhit = sum(1 for t in data['branches'].values() if t > 0)
            lcov.append(f'BRF:{len(data["branches"])}')
            lcov.append(f'BRH:{bhit}')
            totals['branches'] += len(data['branches'])
            totals['hit_branches'] += bhit
        lcov.append('end_of_record')
        totals['files'] += 1
        totals['lines'] += len(data['lines'])
        totals['hit_lines'] += hit
    missing = sorted(inscope - set(merged))
    if missing:
        # Publishing without them would report a figure over less code than
        # the plugin has.
        raise Refused('production files in no report: ' + ', '.join(missing))
    with open(args.out, 'w', encoding='utf-8') as handle:
        handle.write('\n'.join(lcov) + '\n')
    publish = {
        'repository': args.repository, 'sha': args.sha, 'branch': args.branch, 'ref': ref, 'event': args.event,
        'runs': [{'workflow': w, 'path': paths[r], 'run_id': r, 'run_attempt': attempts[r]}
                 for r, w in sorted(runs.items())],
        'inputs': inputs, 'merged': dict(totals, sha256=sha256(args.out), file=os.path.basename(args.out)),
        'dropped_out_of_scope': sorted(dropped),
    }
    with open(args.manifest, 'w', encoding='utf-8') as handle:
        json.dump(publish, handle, indent=1, sort_keys=True)
        handle.write('\n')
    return publish


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--reports', required=True)
    parser.add_argument('--src', required=True)
    parser.add_argument('--sha', required=True)
    parser.add_argument('--branch', required=True)
    parser.add_argument('--repository', required=True)
    parser.add_argument('--selected', required=True, help='runs chosen by select_runs.py or quality_runs.py (JSON)')
    parser.add_argument('--event', default='push', help='push (default) or pull_request')
    parser.add_argument('--ref', default='', help='expected ref of the reports (default refs/heads/BRANCH)')
    parser.add_argument('--config', default=os.path.join(os.path.dirname(os.path.abspath(__file__)), 'gate.json'))
    parser.add_argument('--out', required=True)
    parser.add_argument('--manifest', required=True)
    args = parser.parse_args(argv)
    try:
        publish = collect(args)
    except Refused as error:
        print('coverage collector: refused:\n' + str(error), file=sys.stderr)
        return 1
    except (OSError, ValueError) as error:
        print(f'coverage collector: refused: {error}', file=sys.stderr)
        return 1
    merged = publish['merged']
    print(f'{len(publish["inputs"])} reports from {len(publish["runs"])} runs merged: {merged["files"]} files, '
          f'{merged["hit_lines"]}/{merged["lines"]} lines; sha256 {merged["sha256"]}')
    return 0


if __name__ == '__main__':
    sys.exit(main())
