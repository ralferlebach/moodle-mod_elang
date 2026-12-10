#!/usr/bin/env python3
"""Mutation score over non-equivalent mutants, with a blocking check (#49 AK4).

Usage: mutation_report.py <infection.json> <module> <equivalents.json> <min msi>

Reads Infection's JSON log of one module and the reviewed equivalent mutants
of tests/coverage/mutation_equivalents.json. A surviving mutant (escaped or
not covered) is equivalent only if the list names it: same file, mutator,
original line and mutated line, so a changed line needs a new review. Prints
the MSI over all mutants and over non-equivalent ones, then every survivor
the list does not name.

Exit status: 0 all survivors are reviewed equivalents and the MSI over
non-equivalent mutants reaches the minimum; 1 otherwise; 2 usage or input
error. A survivor the list does not name always fails, so a surviving
security mutant can never pass unreviewed: every survivor is either a
reviewed equivalent or must be killed by a test. With that rule the MSI over
non-equivalent mutants of a passing run is 100 %, above the agreed 90 %; the
minimum stays checked as a second guard.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import json
import sys


def changed_lines(diff):
    """The removed and added code lines of an Infection diff, comments left out."""
    minus, plus = [], []
    for line in diff.splitlines():
        if line.startswith(('---', '+++')) or line[:1] not in '+-':
            continue
        text = line[1:].strip()
        if text.startswith(('//', '*', '/*')):
            continue
        (minus if line[0] == '-' else plus).append(text)
    return ' '.join(minus), ' '.join(plus)


def key(entry):
    """What identifies a reviewed mutant independently of its line number."""
    return (entry['file'], entry['mutator'], entry['original'], entry['mutated'])


def describe(mutant):
    """The identifying fields of a mutant in Infection's log."""
    mutator = mutant['mutator']
    original, mutated = changed_lines(mutant['diff'])
    return {
        'file': mutator['originalFilePath'].split('/mod/elang/')[-1],
        'line': mutator['originalStartLine'],
        'mutator': mutator['mutatorName'],
        'original': original,
        'mutated': mutated,
    }


def main(argv):
    if len(argv) != 5:
        print(__doc__.strip().splitlines()[2], file=sys.stderr)
        return 2
    try:
        log = json.load(open(argv[1], encoding='utf-8'))
        reviewed = json.load(open(argv[3], encoding='utf-8'))['modules'].get(argv[2], [])
        minimum = float(argv[4])
    except (OSError, ValueError, KeyError) as error:
        print(f'mutation_report: {error}', file=sys.stderr)
        return 2
    known = {key(entry) for entry in reviewed}
    stats = log['stats']
    total = stats['totalMutantsCount']
    # Counted as Infection counts them: a mutant that times out or ends in a
    # fatal error was detected by the tests.
    killed = stats['killedCount'] + stats['timeOutCount'] + stats['errorCount']
    survivors = [describe(m) for kind in ('escaped', 'uncovered') for m in log.get(kind, [])]
    equivalent = [s for s in survivors if key(s) in known]
    unknown = [s for s in survivors if key(s) not in known]
    if stats['syntaxErrorCount']:
        print(f"mutation_report: {stats['syntaxErrorCount']} mutants with syntax errors", file=sys.stderr)
        return 1
    scored = total - len(equivalent)
    msi = 100.0 * killed / total if total else 0.0
    nonequivalent = 100.0 * killed / scored if scored else 100.0
    print(f'{argv[2]}: {total} mutants, {killed} killed, {len(equivalent)} reviewed equivalent, '
          f'{len(unknown)} unreviewed survivors')
    print(f'{argv[2]}: MSI all mutants {msi:.2f} %, non-equivalent mutants {nonequivalent:.2f} % (minimum {minimum:g} %)')
    for s in unknown:
        print(f"UNREVIEWED {s['file']}:{s['line']} {s['mutator']}: {s['original']} => {s['mutated']}")
    return 0 if not unknown and nonequivalent >= minimum else 1


if __name__ == '__main__':
    sys.exit(main(sys.argv))
