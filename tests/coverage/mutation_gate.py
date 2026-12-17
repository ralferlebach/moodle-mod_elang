#!/usr/bin/env python3
"""Mutation part of the quality gate: every required module, every report (#49 AK3/AK4, #51 AK1).

Usage: mutation_gate.py --reports DIR --root CHECKOUT --out SUMMARY.json

The quality gate's mutation jobs leave one directory per module:

  DIR/mutation-php-<module>/infection.json   Infection, one per module of
                                              tests/coverage/mutation.json
  DIR/mutation-js-<module>/stryker.json      Stryker, one per entry of STRYKER

The required modules are read from the checkout being judged (mutation.json
and the Stryker configurations), not from the reports: a module whose report
is missing, unreadable or invalid fails the gate as surely as a module below
its threshold, so a mutation job that did not run, crashed or uploaded
nothing can never be read as a pass. Each report is judged by the same
scripts the local runs use (mutation_report.py, stryker_report.py), with the
scope check against the module's sources.

Writes SUMMARY.json: per module the tool, the report's SHA-256, the exit
status and the output of the report script. Exit status: 0 every required
module present and passing; 1 otherwise; 2 usage error.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import argparse
import hashlib
import json
import os
import subprocess
import sys

HERE = os.path.dirname(os.path.abspath(__file__))

# Stryker modules: name -> configuration, relative to the checkout.
STRYKER = {
    'editor': 'tests/coverage/stryker.conf.json',
    'player': 'tests/coverage/stryker-player.conf.json',
}


def sha256(path):
    digest = hashlib.sha256()
    with open(path, 'rb') as handle:
        for chunk in iter(lambda: handle.read(65536), b''):
            digest.update(chunk)
    return digest.hexdigest()


def required(root):
    """(tool, module, report path, command) of every required module."""
    config = os.path.join(root, 'tests', 'coverage', 'mutation.json')
    with open(config, encoding='utf-8') as handle:
        mutation = json.load(handle)
    minimum = str(mutation['min_msi'])
    checks = []
    for module in sorted(mutation['modules']):
        report = os.path.join('mutation-php-' + module, 'infection.json')
        checks.append(('infection', module, report, [
            os.path.join(HERE, 'mutation_report.py'), None, module,
            os.path.join(root, 'tests', 'coverage', 'mutation_equivalents.json'), minimum, config]))
    for module, conf in sorted(STRYKER.items()):
        with open(os.path.join(root, conf), encoding='utf-8') as handle:
            stryker = json.load(handle)
        report = os.path.join('mutation-js-' + module, 'stryker.json')
        checks.append(('stryker', module, report, [
            os.path.join(HERE, 'stryker_report.py'), None, module,
            os.path.join(root, 'tests', 'coverage', 'stryker_equivalents.json'),
            str(stryker['thresholds']['break']), os.path.join(root, conf)]))
    return checks


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--reports', required=True)
    parser.add_argument('--root', required=True)
    parser.add_argument('--out', required=True)
    args = parser.parse_args(argv)
    try:
        checks = required(args.root)
    except (OSError, ValueError, KeyError) as error:
        print(f'mutation gate: cannot read the required modules: {error}', file=sys.stderr)
        return 2
    results = []
    failed = []
    for tool, module, report, command in checks:
        path = os.path.join(args.reports, report)
        entry = {'tool': tool, 'module': module, 'report': report}
        if not os.path.isfile(path) or os.path.islink(path):
            entry.update(status='missing', exit=None, output='required report missing')
            failed.append(f'{tool} {module}: required report {report} missing')
            results.append(entry)
            continue
        command = list(command)
        command[1] = path
        done = subprocess.run([sys.executable, '-I'] + command, capture_output=True, text=True, check=False)
        output = (done.stdout + done.stderr).strip()
        entry.update(status='pass' if done.returncode == 0 else 'fail', exit=done.returncode,
                     sha256=sha256(path), output=output)
        if done.returncode != 0:
            failed.append(f'{tool} {module}: exit {done.returncode}')
        results.append(entry)
    summary = {'modules': results, 'passed': not failed}
    with open(args.out, 'w', encoding='utf-8') as handle:
        json.dump(summary, handle, indent=1, sort_keys=True)
        handle.write('\n')
    for entry in results:
        print(f"{entry['status'].upper():7} {entry['tool']:9} {entry['module']}")
        for line in (entry['output'] or '').splitlines():
            print(f'        {line}')
    if failed:
        print('mutation gate: FAILED\n  ' + '\n  '.join(failed), file=sys.stderr)
        return 1
    print(f'mutation gate: all {len(results)} required modules present and passing')
    return 0


if __name__ == '__main__':
    sys.exit(main())
