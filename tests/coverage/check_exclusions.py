#!/usr/bin/env python3
"""Every coverage exclusion in the code is listed, one by one (#49 AK2).

Usage: check_exclusions.py <repository root>

Reads tests/coverage/branch_exclusions.json and fails (exit 1) when

  * an `istanbul ignore` (or c8/v8 ignore) hint in js/src or amd/src is not
    an entry of "istanbul" with the same file, hint line and the next
    non-blank code line (blanks collapsed), or an entry's hint is no longer in the code;
  * a production PHP file (scopes php and php_entry of gate.json) contains
    @codeCoverageIgnore that "php_ignore" does not list the same way;
  * an entry lacks a field, names an unknown category or has no reason;
  * an entry of "outcomes" (PHP branch outcomes) is incomplete. Whether it
    matches exactly one outcome of the code is checked where the code is
    instrumented: tests/coverage_instrumentation_test.php and every
    branches.php report.

Exit status: 0 consistent, 1 inconsistent, 2 usage or input error.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import json
import os
import re
import subprocess
import sys

HINT = re.compile(r'(istanbul|c8|v8)\s+ignore')
PHPHINT = re.compile(r'@codeCoverageIgnore')
OUTCOME_FIELDS = ('file', 'line', 'kind', 'expression', 'outcome', 'category', 'reason')
HINT_FIELDS = ('file', 'line', 'hint', 'code', 'outcome', 'category', 'reason')


def collapse(text):
    return re.sub(r'\s+', ' ', text).strip()


def repository_files(root):
    try:
        out = subprocess.run(['git', '-C', root, 'ls-files', '-z'], check=True, capture_output=True).stdout.decode()
        return sorted(f for f in out.split('\0') if f)
    except (OSError, subprocess.CalledProcessError):
        found = []
        for base, dirs, names in os.walk(root):
            dirs[:] = [d for d in dirs if d not in ('.git', 'node_modules', 'vendor')]
            found += [os.path.relpath(os.path.join(base, n), root) for n in names]
        return sorted(found)


def occurrences(root, files, pattern):
    """(file, line number, hint line, next non-blank line) for every match, blanks collapsed."""
    found = []
    for path in files:
        try:
            with open(os.path.join(root, path), encoding='utf-8') as handle:
                lines = handle.read().split('\n')
        except (OSError, UnicodeDecodeError):
            continue
        for number, line in enumerate(lines, 1):
            if pattern.search(line):
                following = next((l for l in lines[number:] if l.strip()), '')
                found.append((path, number, collapse(line), collapse(following)))
    return found


def compare(kind, found, entries, problems):
    """Each occurrence must be exactly one entry and each entry an occurrence."""
    keys = {}
    for entry in entries:
        key = (entry['file'], collapse(entry['hint']), collapse(entry['code']))
        keys[key] = keys.get(key, 0) + 1
    seen = {}
    for path, number, hint, code in found:
        key = (path, hint, code)
        seen[key] = seen.get(key, 0) + 1
        if key not in keys:
            problems.append(f'{path}:{number}: {kind} hint not listed in tests/coverage/branch_exclusions.json: {hint}')
    for key, wanted in keys.items():
        if seen.get(key, 0) != wanted:
            problems.append(f'{key[0]}: listed {kind} hint "{key[1]}" before "{key[2]}" occurs {seen.get(key, 0)} '
                            f'times in the code, listed {wanted} times')


def main(argv):
    if len(argv) != 2:
        print(__doc__.strip().splitlines()[2], file=sys.stderr)
        return 2
    root = argv[1]
    sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
    try:
        import gate  # pylint: disable=import-outside-toplevel
        with open(os.path.join(root, 'tests', 'coverage', 'branch_exclusions.json'), encoding='utf-8') as handle:
            data = json.load(handle)
        with open(os.path.join(root, 'tests', 'coverage', 'gate.json'), encoding='utf-8') as handle:
            config = json.load(handle)
        categories = data['categories']
        lists = {'outcomes': (data['outcomes'], OUTCOME_FIELDS), 'istanbul': (data['istanbul'], HINT_FIELDS),
                 'php_ignore': (data['php_ignore'], HINT_FIELDS)}
    except (OSError, ValueError, KeyError) as error:
        print(f'check_exclusions: {error}', file=sys.stderr)
        return 2

    problems = []
    for name, (entries, fields) in lists.items():
        for index, entry in enumerate(entries):
            missing = [f for f in fields if entry.get(f) in (None, '')]
            if missing:
                problems.append(f'{name}[{index}]: missing {", ".join(missing)}')
            elif entry['category'] not in categories:
                problems.append(f'{name}[{index}]: unknown category {entry["category"]}')

    files = repository_files(root)
    scripts = [f for f in files if f.startswith(('js/src/', 'amd/src/')) and f.endswith(('.ts', '.tsx', '.js'))]
    complete = [e for e in data['istanbul'] if all(e.get(f) not in (None, '') for f in HINT_FIELDS)]
    compare('istanbul', occurrences(root, scripts, HINT), complete, problems)

    scopes, _, _ = gate.classify([f for f in files if f.endswith('.php')], config)
    production = sorted(scopes.get('php', []) + scopes.get('php_entry', []))
    complete = [e for e in data['php_ignore'] if all(e.get(f) not in (None, '') for f in HINT_FIELDS)]
    compare('@codeCoverageIgnore', occurrences(root, production, PHPHINT), complete, problems)

    for problem in problems:
        print(f'exclusions: {problem}')
    if not problems:
        print(f'exclusions: {len(data["outcomes"])} PHP branch outcomes, {len(data["istanbul"])} istanbul hints, '
              f'{len(data["php_ignore"])} @codeCoverageIgnore; every one listed individually')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
