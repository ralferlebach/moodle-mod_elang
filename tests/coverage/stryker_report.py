#!/usr/bin/env python3
"""Stryker mutation score over non-equivalent mutants, with a blocking check (#49 AK4).

Usage: stryker_report.py <stryker.json> <module> <equivalents.json> <min score>

The counterpart of mutation_report.py for Stryker's JSON report
(mutation-testing-report-schema). A surviving mutant (Survived or NoCoverage)
counts as equivalent only if tests/coverage/stryker_equivalents.json names it
for the module: same file, mutator, source line(s), original code (the
mutated span) and replacement, blanks collapsed, so a changed line needs a
new review. Prints
the score over all valid mutants and over non-equivalent ones, then every
survivor the list does not name.

Exit status: 0 every survivor is a reviewed equivalent and the score over
non-equivalent mutants reaches the minimum; 1 otherwise (also when the report
holds no mutant at all); 2 usage or input error.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import json
import re
import sys

DETECTED = ('Killed', 'Timeout')
SURVIVED = ('Survived', 'NoCoverage')
INVALID = ('RuntimeError', 'CompileError', 'Ignored', 'Pending')


def collapse(text):
    return re.sub(r'\s+', ' ', text).strip()


def span(source, location):
    """The original code a mutant replaces (Stryker locations are 1-based)."""
    lines = source.split('\n')
    start, end = location['start'], location['end']
    if start['line'] == end['line']:
        return collapse(lines[start['line'] - 1][start['column'] - 1:end['column'] - 1])
    parts = [lines[start['line'] - 1][start['column'] - 1:]] + lines[start['line']:end['line'] - 1]
    parts.append(lines[end['line'] - 1][:end['column'] - 1])
    return collapse('\n'.join(parts))


def lines_of(source, location):
    """The whole source lines a mutant touches, blanks collapsed: its context."""
    lines = source.split('\n')
    return collapse(' '.join(lines[location['start']['line'] - 1:location['end']['line']]))


def identity(entry):
    """What identifies a reviewed mutant independently of its line number.

    The replaced span alone is ambiguous (every `false` -> `true` of a file
    looks alike), so the whole source line(s) around it belong to the key.
    """
    return (entry['file'], entry['mutator'], entry['code'], entry['original'], entry['mutated'])


def survivors(report):
    """Surviving mutants of a report as entries like those of the list."""
    found = []
    for path, info in sorted(report['files'].items()):
        for mutant in info['mutants']:
            if mutant['status'] in SURVIVED:
                found.append({'file': path, 'line': mutant['location']['start']['line'],
                              'mutator': mutant['mutatorName'], 'code': lines_of(info['source'], mutant['location']),
                              'original': span(info['source'], mutant['location']),
                              'mutated': collapse(mutant['replacement']), 'status': mutant['status']})
    return found


def main(argv):
    if len(argv) != 5:
        print(__doc__.strip().splitlines()[2], file=sys.stderr)
        return 2
    try:
        with open(argv[1], encoding='utf-8') as handle:
            report = json.load(handle)
        with open(argv[3], encoding='utf-8') as handle:
            reviewed = json.load(handle)['modules'].get(argv[2], [])
        minimum = float(argv[4])
        statuses = [m['status'] for info in report['files'].values() for m in info['mutants']]
        found = survivors(report)
    except (OSError, ValueError, KeyError, TypeError) as error:
        print(f'stryker_report: {error}', file=sys.stderr)
        return 2
    known = {identity(entry) for entry in reviewed}
    detected = sum(1 for s in statuses if s in DETECTED)
    valid = sum(1 for s in statuses if s not in INVALID)
    equivalent = [s for s in found if identity(s) in known]
    unknown = [s for s in found if identity(s) not in known]
    if valid == 0:
        print(f'{argv[2]}: no valid mutant in the report', file=sys.stderr)
        return 1
    scored = valid - len(equivalent)
    score = 100.0 * detected / valid
    nonequivalent = 100.0 * detected / scored if scored else 100.0
    print(f'{argv[2]}: {valid} valid mutants, {detected} detected, {len(equivalent)} reviewed equivalent, '
          f'{len(unknown)} unreviewed survivors')
    print(f'{argv[2]}: score all mutants {score:.2f} %, non-equivalent mutants {nonequivalent:.2f} % '
          f'(minimum {minimum:g} %)')
    for s in unknown:
        print(f"UNREVIEWED {s['file']}:{s['line']} {s['mutator']} ({s['status']}): {s['original']} => {s['mutated']}")
    return 0 if not unknown and nonequivalent >= minimum else 1


if __name__ == '__main__':
    sys.exit(main(sys.argv))
