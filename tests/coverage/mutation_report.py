#!/usr/bin/env python3
"""Mutation score over non-equivalent mutants, with a blocking check (#49 AK4).

Usage: mutation_report.py <infection.json> <module> <equivalents.json> <min msi> [<mutation.json>]

Reads Infection's JSON log of one module and the reviewed equivalent mutants
of tests/coverage/mutation_equivalents.json. A surviving mutant (escaped or
not covered) is equivalent only if the list names it: same file, mutator,
original line and mutated line, so a changed line needs a new review. Where
the same key occurs at more than one place of the run, the entry must also
name the enclosing function (and its occurrence there): occurrence.py. Prints
the MSI over all mutants and over non-equivalent ones, then every survivor
the list does not name.

Fail closed on a run that proves nothing (#49 AK4, Nachabnahme 11.12.2026):
no mutant at all, no non-equivalent mutant left to score, counts that do not
add up or disagree with the listed mutants, mutants skipped or with syntax
errors, and errored mutants whose output shows the tool or the environment
failing (database, Moodle bootstrap, PHPUnit configuration, missing files)
rather than the mutated code. A mutant whose own change makes PHP fail is
detected, as Infection counts it. With <mutation.json>, every mutant must
belong to the module's sources and every source must have mutants, except
the sources the module declares "without_mutants" with a reason (code no
mutator applies to); a declared one that has mutants fails as well. A run
over the wrong or an empty scope fails too.

Exit status: 0 all survivors are reviewed equivalents and the MSI over
non-equivalent mutants reaches the minimum; 1 otherwise, including every
invalid run above; 2 usage or input error (unreadable or malformed JSON). A
survivor the list does not name always fails, so a surviving security mutant
can never pass unreviewed: every survivor is either a reviewed equivalent or
must be killed by a test. With that rule the MSI over non-equivalent mutants
of a passing run is 100 %, above the agreed 90 %; the minimum stays checked
as a second guard.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import importlib.util
import json
import os
import re
import sys


def _sibling(name):
    """A module next to this script, loaded by its path: -I keeps the working
    directory (and this one) out of sys.path, and nothing else is searched."""
    spec = importlib.util.spec_from_file_location(name, os.path.join(os.path.dirname(os.path.abspath(__file__)),
                                                                      name + '.py'))
    module = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(module)
    return module


occurrence = _sibling('occurrence')

# Infection's counters and the list each of them enumerates.
COUNTS = {
    'killedCount': 'killed', 'escapedCount': 'escaped', 'notCoveredCount': 'uncovered',
    'timeOutCount': 'timeouted', 'errorCount': 'errored', 'syntaxErrorCount': 'syntaxErrors',
    'ignoredCount': 'ignored', 'skippedCount': None,
}

# Output of an errored mutant that shows the run failing, not the mutant:
# the test site, its database or PHPUnit's configuration.
ENVIRONMENT = re.compile(
    r'(could not connect|connection refused|database connection failed|dml_connection_exception'
    r'|moodle phpunit environment|phpunit environment is not initialised|util\.php --buildconfig'
    r'|could not read ["\']?.*phpunit\.xml|no such file or directory|failed to open stream'
    r'|cannot open file|class ["\']?[\w\\]+["\']? not found in .*/vendor/'
    r'|allowed memory size of \d+ bytes exhausted.*/vendor/)',
    re.IGNORECASE)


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


def bind(log, survivors, reviewed, root):
    """(equivalent, unknown) survivors, each place bound to its own review."""
    every = [dict(describe(m), _id=id(m)) for kind in COUNTS.values() if kind for m in log.get(kind, [])]
    sources = {}

    def function_of(entry):
        if root is None:
            return None
        if entry['file'] not in sources:
            try:
                with open(os.path.join(root, entry['file']), encoding='utf-8') as handle:
                    sources[entry['file']] = handle.read().split('\n')
            except OSError:
                sources[entry['file']] = None
        lines = sources[entry['file']]
        return None if lines is None else occurrence.enclosing_function(lines, entry['line'])

    located = occurrence.places(every, key, function_of)
    byid = {entry['_id']: located[id(entry)] for entry in every}
    equivalent, unknown = [], []
    for survivor in survivors:
        place = byid[survivor['_id']]
        survivor.update(function=place[1], occurrence=place[2], ambiguous=place[3])
        reviews = [entry for entry in reviewed if key(entry) == key(survivor)]
        if place[1] is None and place[3]:
            reviews = []
        (equivalent if any(occurrence.matches(entry, place) for entry in reviews) else unknown).append(survivor)
    return equivalent, unknown


def module_sources(path, module):
    """(sources, sources declared to have no mutable code) of the module in mutation.json."""
    with open(path, encoding='utf-8') as handle:
        modules = json.load(handle)['modules']
    if module not in modules:
        raise KeyError(f'module {module} not in {path}')
    without = modules[module].get('without_mutants', {})
    if any(not str(reason).strip() for reason in without.values()):
        raise ValueError(f'module {module}: every source without mutants needs its reason')
    return set(modules[module]['sources']), set(without)


def invalid_run(log, sources):
    """Why the log proves nothing (fail closed), or an empty list."""
    reasons = []
    stats = log['stats']
    total = stats['totalMutantsCount']
    if not isinstance(total, int) or total <= 0:
        return ['no mutant at all: empty or failed run']
    counted = 0
    for count, listed in COUNTS.items():
        value = stats.get(count, 0)
        if not isinstance(value, int) or value < 0:
            reasons.append(f'{count} missing or not a count')
            continue
        counted += value
        if listed is not None and len(log.get(listed, [])) != value:
            reasons.append(f'{count} = {value}, but {len(log.get(listed, []))} mutants listed under {listed}')
    if counted != total:
        reasons.append(f'counts add up to {counted}, not to the {total} mutants of the run')
    if stats.get('skippedCount', 0):
        reasons.append(f"{stats['skippedCount']} mutants skipped (never run, so never judged)")
    if stats.get('syntaxErrorCount', 0):
        reasons.append(f"{stats['syntaxErrorCount']} mutants with syntax errors")
    tool = [m for m in log.get('errored', []) if ENVIRONMENT.search(m.get('processOutput') or '')]
    if tool:
        reasons.append(f'{len(tool)} errored mutants show a tool or environment failure, not the mutant '
                       f'(first: {describe(tool[0])["file"]}:{describe(tool[0])["line"]})')
    if sources is not None:
        sources, without = sources
        files = {describe(m)['file'] for listed in COUNTS.values() if listed for m in log.get(listed, [])}
        foreign = sorted(files - sources)
        missing = sorted(sources - files - without)
        listed = sorted(without & files)
        if foreign:
            reasons.append('mutants outside the module: ' + ', '.join(foreign))
        if missing:
            reasons.append('sources of the module without any mutant: ' + ', '.join(missing))
        if listed:
            reasons.append('declared without mutants, but mutated: ' + ', '.join(listed))
    return reasons


def main(argv):
    if len(argv) not in (5, 6):
        print(__doc__.strip().splitlines()[2], file=sys.stderr)
        return 2
    try:
        with open(argv[1], encoding='utf-8') as handle:
            log = json.load(handle)
        with open(argv[3], encoding='utf-8') as handle:
            reviewed = json.load(handle)['modules'].get(argv[2], [])
        minimum = float(argv[4])
        sources = module_sources(argv[5], argv[2]) if len(argv) == 6 else None
        stats = log['stats']
        total = stats['totalMutantsCount']
        invalid = invalid_run(log, sources)
        survivors = [dict(describe(m), _id=id(m)) for kind in ('escaped', 'uncovered') for m in log.get(kind, [])]
    except (OSError, ValueError, KeyError, TypeError, AttributeError) as error:
        print(f'mutation_report: {error}', file=sys.stderr)
        return 2
    if invalid:
        for reason in invalid:
            print(f'{argv[2]}: INVALID RUN: {reason}', file=sys.stderr)
        return 1
    # Counted as Infection counts them: a mutant that times out or ends in a
    # fatal error of its own was detected by the tests.
    killed = stats['killedCount'] + stats['timeOutCount'] + stats['errorCount']
    root = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(argv[5])))) if len(argv) == 6 else None
    equivalent, unknown = bind(log, survivors, reviewed, root)
    scored = total - len(equivalent)
    if scored <= 0:
        print(f'{argv[2]}: INVALID RUN: no non-equivalent mutant left to score', file=sys.stderr)
        return 1
    msi = 100.0 * killed / total
    nonequivalent = 100.0 * killed / scored
    print(f'{argv[2]}: {total} mutants, {killed} killed, {len(equivalent)} reviewed equivalent, '
          f'{len(unknown)} unreviewed survivors')
    print(f'{argv[2]}: MSI all mutants {msi:.2f} %, non-equivalent mutants {nonequivalent:.2f} % (minimum {minimum:g} %)')
    for s in unknown:
        where = f" in {s['function'] or '(file level)'}" if s.get('ambiguous') else ''
        nth = f" occurrence {s['occurrence']}" if s.get('occurrence') else ''
        print(f"UNREVIEWED {s['file']}:{s['line']} {s['mutator']}{where}{nth}: {s['original']} => {s['mutated']}")
    return 0 if not unknown and nonequivalent >= minimum else 1


if __name__ == '__main__':
    sys.exit(main(sys.argv))
