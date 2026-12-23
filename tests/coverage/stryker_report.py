#!/usr/bin/env python3
"""Stryker mutation score over non-equivalent mutants, with a blocking check (#49 AK4).

Usage: stryker_report.py <stryker.json> <module> <equivalents.json> <min score> [<stryker config>]

The counterpart of mutation_report.py for Stryker's JSON report
(mutation-testing-report-schema). A surviving mutant (Survived or NoCoverage)
counts as equivalent only if tests/coverage/stryker_equivalents.json names it
for the module: same file, mutator, source line(s), original code (the
mutated span) and replacement, blanks collapsed, so a changed line needs a
new review. Prints the score over all scored mutants and over non-equivalent
ones, then every survivor the list does not name.

No result leaves the denominator silently (#49 AK4, Nachabnahme 11.12.2026):

  Killed, Timeout          detected
  Survived, NoCoverage     survived (unless a reviewed equivalent)
  RuntimeError             detected when its reason points into a mutated
                           source file (the mutant itself crashes the module
                           under test); otherwise a tool or environment
                           failure, and the run is invalid
  CompileError             the mutant does not compile: no mutant exists to
                           test. Left out of the score, counted and listed
  Ignored                  left out by the reviewed configuration; counted
  Pending, anything else   never ran: the run is invalid

A report without any mutant, without a non-equivalent mutant to score, or
with a status missing is invalid as well. With <stryker config>, every
mutant must belong to a file of its "mutate" list and every file of that
list must have mutants: a run over the wrong or an empty scope fails.

Exit status: 0 every survivor is a reviewed equivalent and the score over
non-equivalent mutants reaches the minimum; 1 otherwise, including every
invalid run; 2 usage or input error.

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

DETECTED = ('Killed', 'Timeout')
SURVIVED = ('Survived', 'NoCoverage')
UNSCORED = ('CompileError', 'Ignored')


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
                              'column': mutant['location']['start']['column'],
                              'mutator': mutant['mutatorName'], 'code': lines_of(info['source'], mutant['location']),
                              'original': span(info['source'], mutant['location']),
                              'mutated': collapse(mutant['replacement']), 'status': mutant['status']})
    return found


# A RuntimeError of the tool or the environment, never of the mutant.
ENVIRONMENT = re.compile(r'ENOMEM|ECONNREFUSED|EADDRINUSE|EMFILE|heap out of memory|out of memory|'
                         r"Cannot find module ['\"]@stryker|jest-worker|spawn \S+ ENOENT|SIGKILL", re.IGNORECASE)
# Stryker's guard against an endless loop the mutant made: detected, as a Timeout is.
HITLIMIT = 'Stryker: Hit count limit reached'
# A CompileError is a mutant the TypeScript compiler rejects: no mutant exists.
TYPESCRIPT = re.compile(r'\bTS\d{4}\b|error TS|is not assignable to|Cannot find name')


def runtime_error_detected(path, reason):
    """Whether a RuntimeError is the mutant's own: Stryker's endless-loop guard,
    or a crash whose stack points into this mutant's file; never when the reason
    shows the tool or the environment failing."""
    if ENVIRONMENT.search(reason):
        return False
    return HITLIMIT in reason or re.search(re.escape(path) + r':\d+', reason) is not None


def approved_ignore(path, mutant, source, approved):
    """Whether an Ignored mutant is an explicitly approved exclusion with its reason."""
    found = {'file': path, 'mutator': mutant['mutatorName'], 'code': lines_of(source, mutant['location']),
             'original': span(source, mutant['location']), 'mutated': collapse(mutant.get('replacement', ''))}
    return any(identity(entry) == identity(found) and str(entry.get('reason', '')).strip() for entry in approved)


def places(report):
    """Every mutant of the report (any status) with its review key, function and occurrence."""
    every = []
    for path, info in report['files'].items():
        lines = info['source'].split('\n')
        for mutant in info['mutants']:
            every.append({'file': path, 'line': mutant['location']['start']['line'],
                          'column': mutant['location']['start']['column'], 'mutator': mutant['mutatorName'],
                          'code': lines_of(info['source'], mutant['location']),
                          'original': span(info['source'], mutant['location']),
                          'mutated': collapse(mutant.get('replacement', '')), '_lines': lines})
    located = occurrence.places(every, identity, lambda m: occurrence.enclosing_function(m['_lines'], m['line']))
    return {(m['file'], m['line'], m['column'], m['mutator'], m['mutated']): located[id(m)] for m in every}


def classify(report, approved=()):
    """Detected, scored and unscored counts, and the reasons the run is invalid."""
    detected = scored = 0
    unscored = {}
    invalid = []
    for path in sorted(report['files']):
        info = report['files'][path]
        for mutant in info['mutants']:
            status = mutant.get('status')
            line = mutant['location']['start']['line']
            reason = mutant.get('statusReason') or ''
            if status in DETECTED:
                detected += 1
                scored += 1
            elif status in SURVIVED:
                scored += 1
            elif status == 'RuntimeError' and runtime_error_detected(path, reason):
                detected += 1
                scored += 1
            elif status == 'RuntimeError':
                invalid.append(f'{path}:{line} RuntimeError of the tool or environment, not of the mutant: '
                               f'{reason[:160]!r}')
            elif status == 'CompileError' and TYPESCRIPT.search(reason):
                unscored['CompileError'] = unscored.get('CompileError', 0) + 1
            elif status == 'CompileError':
                invalid.append(f'{path}:{line} CompileError without a compiler diagnostic: {reason[:160]!r}')
            elif status == 'Ignored' and approved_ignore(path, mutant, info['source'], approved):
                unscored['Ignored'] = unscored.get('Ignored', 0) + 1
            elif status == 'Ignored':
                invalid.append(f'{path}:{line} Ignored without an approved exclusion (stryker_equivalents.json '
                               f'"ignored"): {reason[:120]!r}')
            else:
                invalid.append(f'{path}:{line}: status {status!r} (never judged)')
    return detected, scored, unscored, invalid


def mutate_files(path):
    """The files of a Stryker configuration's mutate list (line ranges cut off)."""
    with open(path, encoding='utf-8') as handle:
        config = json.load(handle)
    return {re.sub(r':\d+-\d+$', '', entry) for entry in config['mutate']}


def main(argv):
    if len(argv) not in (5, 6):
        print(__doc__.strip().splitlines()[2], file=sys.stderr)
        return 2
    try:
        with open(argv[1], encoding='utf-8') as handle:
            report = json.load(handle)
        with open(argv[3], encoding='utf-8') as handle:
            lists = json.load(handle)
        reviewed = lists['modules'].get(argv[2], [])
        minimum = float(argv[4])
        expected = mutate_files(argv[5]) if len(argv) == 6 else None
        detected, scored, unscored, invalid = classify(report, lists.get('ignored', {}).get(argv[2], []))
        found = survivors(report)
        located = places(report)
        present = {path for path, info in report['files'].items() if info['mutants']}
    except (OSError, ValueError, KeyError, TypeError, AttributeError) as error:
        print(f'stryker_report: {error}', file=sys.stderr)
        return 2
    if scored == 0:
        invalid.append('no scored mutant in the report: empty or failed run')
    if expected is not None:
        if present - expected:
            invalid.append('mutants outside the configured files: ' + ', '.join(sorted(present - expected)))
        if expected - present:
            invalid.append('configured files without any mutant: ' + ', '.join(sorted(expected - present)))
    equivalent, unknown = [], []
    for survivor in found:
        place = located[(survivor['file'], survivor['line'], survivor['column'], survivor['mutator'], survivor['mutated'])]
        survivor.update(function=place[1], occurrence=place[2], ambiguous=place[3])
        covered = any(identity(entry) == identity(survivor) and occurrence.matches(entry, place) for entry in reviewed)
        (equivalent if covered else unknown).append(survivor)
    if scored and scored - len(equivalent) <= 0:
        invalid.append('no non-equivalent mutant left to score')
    if invalid:
        for reason in invalid:
            print(f'{argv[2]}: INVALID RUN: {reason}', file=sys.stderr)
        return 1
    nonequivalent = 100.0 * detected / (scored - len(equivalent))
    score = 100.0 * detected / scored
    left = ', '.join(f'{count} {status}' for status, count in sorted(unscored.items())) or 'none'
    print(f'{argv[2]}: {scored} scored mutants, {detected} detected, {len(equivalent)} reviewed equivalent, '
          f'{len(unknown)} unreviewed survivors; not scored: {left}')
    print(f'{argv[2]}: score all mutants {score:.2f} %, non-equivalent mutants {nonequivalent:.2f} % '
          f'(minimum {minimum:g} %)')
    for s in unknown:
        where = f" in {s['function'] or '(file level)'}" if s['ambiguous'] else ''
        nth = f" occurrence {s['occurrence']}" if s['occurrence'] else ''
        print(f"UNREVIEWED {s['file']}:{s['line']} {s['mutator']} ({s['status']}){where}{nth}: "
              f"{s['original']} => {s['mutated']}")
    return 0 if not unknown and nonequivalent >= minimum else 1


if __name__ == '__main__':
    sys.exit(main(sys.argv))
