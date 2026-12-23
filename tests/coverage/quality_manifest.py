#!/usr/bin/env python3
"""Quality manifest and decision of the quality gate (#49 AK3, DoD1; #55 AK8).

Usage: quality_manifest.py --dir QUALITY --repository OWNER/REPO --sha SHA --ref REF --event EVENT
                           --run RUN_ID --attempt N --server URL --out quality.json [--summary FILE]

Reads what the quality job left in QUALITY:

  inputs.json      collect.py: every coverage report with its SHA-256, run and job
  selected.json    the runs judged (quality_runs.py)
  coverage/        gate.py: summary.json (scopes, critical modules, diff,
                   baseline, failures), gaps.txt, outcomes.json, merged.lcov
  coverage.exit    gate.py's exit status
  mutation.json    mutation_gate.py: every required module, report SHA-256, result
  mutation.exit    mutation_gate.py's exit status

and writes one JSON manifest that names the commit, ref and event, the runs
(with their URLs), the tools and the configuration that decided (by
SHA-256), the figures, every input report and the decision. The decision is
PASS only when the coverage gate and the mutation gate both passed; a
missing part is a FAIL, never a pass. The manifest is internal evidence: it
holds figures and file names, no finding text of SAST and no personal data.

Exit status: 0 PASS; 1 FAIL or a part missing; 2 usage error.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import argparse
import hashlib
import json
import os
import platform
import sys

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(os.path.dirname(HERE))


def sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as handle:
        for chunk in iter(lambda: handle.read(65536), b''):
            digest.update(chunk)
    return digest.hexdigest()


def load(path):
    with open(path, encoding='utf-8') as handle:
        return json.load(handle)


def exit_status(path):
    try:
        with open(path, encoding='utf-8') as handle:
            return int(handle.read().strip())
    except (OSError, ValueError):
        return None


def locked_version(lockfile, name):
    """Version of a package in a composer.lock or package-lock.json, or None."""
    try:
        lock = load(lockfile)
    except (OSError, ValueError):
        return None
    if 'packages' in lock and isinstance(lock['packages'], list):
        for package in lock['packages']:
            if package.get('name') == name:
                return package.get('version')
        return None
    entry = (lock.get('packages') or {}).get('node_modules/' + name)
    return entry.get('version') if entry else None


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    for name in ('dir', 'repository', 'sha', 'ref', 'event', 'run', 'attempt', 'server', 'out'):
        parser.add_argument('--' + name, required=True)
    parser.add_argument('--summary')
    args = parser.parse_args(argv)

    problems = []
    parts = {}
    for key, name in (('inputs', 'inputs.json'), ('selected', 'selected.json'),
                      ('coverage', os.path.join('coverage', 'summary.json')), ('mutation', 'mutation.json')):
        path = os.path.join(args.dir, name)
        try:
            parts[key] = load(path)
        except (OSError, ValueError) as error:
            parts[key] = None
            problems.append(f'{name}: {error}')
    coverage_exit = exit_status(os.path.join(args.dir, 'coverage.exit'))
    mutation_exit = exit_status(os.path.join(args.dir, 'mutation.exit'))
    if coverage_exit != 0:
        problems.append(f'coverage gate: exit {coverage_exit}')
    if mutation_exit != 0:
        problems.append(f'mutation gate: exit {mutation_exit}')
    if parts['inputs'] and parts['inputs'].get('sha') != args.sha:
        problems.append(f'inputs belong to {parts["inputs"].get("sha")}, not to {args.sha}')

    runurl = f'{args.server}/{args.repository}/actions/runs'
    coverage = parts['coverage'] or {}
    configs = {}
    for name in ('gate.json', 'baseline.json', 'mutation.json', 'mutation_equivalents.json',
                 'stryker_equivalents.json', 'branch_exclusions.json', 'ela_regressions.json'):
        path = os.path.join(HERE, name)
        configs[f'tests/coverage/{name}'] = sha256(path) if os.path.isfile(path) else None
    manifest = {
        'kind': 'mod_elang quality gate',
        'repository': args.repository, 'sha': args.sha, 'ref': args.ref, 'event': args.event,
        'run': {'id': args.run, 'attempt': args.attempt, 'url': f'{runurl}/{args.run}'},
        'judged_runs': {rid: dict(run, url=f'{runurl}/{rid}') for rid, run in (parts['selected'] or {}).items()},
        'tools': {
            'python': platform.python_version(),
            'infection': locked_version(os.path.join(ROOT, 'tools', 'mutation', 'composer.lock'),
                                        'infection/infection'),
            'stryker': locked_version(os.path.join(ROOT, 'tools', 'mutation', 'stryker', 'package-lock.json'),
                                      '@stryker-mutator/core'),
        },
        'configuration_sha256': configs,
        'coverage': {
            'scopes': coverage.get('scopes'), 'critical': coverage.get('critical'), 'diff': coverage.get('diff'),
            'baseline': coverage.get('baseline'), 'failures': coverage.get('failures'),
            'passed': coverage.get('passed') is True and coverage_exit == 0,
            'reports': {name: sha256(os.path.join(args.dir, 'coverage', name))
                        for name in ('summary.json', 'gaps.txt', 'outcomes.json', 'merged.lcov')
                        if os.path.isfile(os.path.join(args.dir, 'coverage', name))},
        },
        'mutation': parts['mutation'] and {
            'modules': [{k: m.get(k) for k in ('tool', 'module', 'status', 'exit', 'sha256')}
                        for m in parts['mutation']['modules']],
            'passed': parts['mutation'].get('passed') is True and mutation_exit == 0,
        },
        'inputs': (parts['inputs'] or {}).get('inputs'),
        'merged': (parts['inputs'] or {}).get('merged'),
        'external_publication': 'not part of this gate (Coveralls: coverage.yml; Scorecard: scorecard.yml)',
        'problems': problems,
    }
    manifest['decision'] = 'PASS' if not problems else 'FAIL'
    with open(args.out, 'w', encoding='utf-8') as handle:
        json.dump(manifest, handle, indent=1, sort_keys=True)
        handle.write('\n')

    lines = ['', f'### Quality gate: {manifest["decision"]}', '',
             f'Commit `{args.sha}` ({args.event}, `{args.ref}`), run {args.run} attempt {args.attempt}.', '']
    for module in (manifest['mutation'] or {}).get('modules', []):
        lines.append(f'- mutation {module["tool"]} {module["module"]}: {module["status"]}')
    lines += [f'- {p}' for p in problems]
    text = '\n'.join(lines) + '\n'
    print(text)
    if args.summary:
        with open(args.summary, 'a', encoding='utf-8') as handle:
            handle.write(text)
    return 0 if not problems else 1


if __name__ == '__main__':
    sys.exit(main())
