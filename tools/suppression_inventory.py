#!/usr/bin/env python3
# This file is part of Moodle - http://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

"""Inventory of every suppression and analyser exception in mod_elang (#48 AK4).

Finds, in every tracked file, each way a finding of a quality or security tool
is silenced or a path is taken out of a tool's scope:

  inline   phpcs:ignore/disable, @codingStandardsIgnore, @SuppressWarnings,
           @psalm-suppress, @phpstan-ignore*, eslint-disable*, @ts-ignore,
           @ts-expect-error, @ts-nocheck, nosemgrep, istanbul/c8 ignore,
           @codeCoverageIgnore, shellcheck disable, noqa, pragma: no cover
  config   .phpmd-baseline.xml (each violation), psalm.xml suppress handlers
           (each file) and ignoreFiles, phpstan ignoreErrors and excludePaths,
           phpcs.xml exclude-pattern, .phpcsignore, knip ignore*, Semgrep rule
           path excludes, tools/i18n_scan_exceptions.txt, .gitleaksignore,
           .github/osv-scanner.toml, Dependabot ignore
  coverage tests/coverage/gate.json exclusions (referenced only; their
           reasons live in gate.json and docs/dev/coverage.md)

Each finding gets a stable id (no line numbers). docs/dev/dead-code-inventory.md,
section "Ausnahmen und Unterdrückungen", must hold one row per id with a
reason; --check fails on a finding without a row, a row without a reason, and
a row whose id no longer exists.

Usage: python3 -I tools/suppression_inventory.py <plugin-root> [--json out.json] [--check] [--rows]
  --rows prints a Markdown row skeleton for findings that have no row yet,
  prefilled with the reason written next to the suppression, if any.
Exit code: 0 clean, 1 --check failed, 2 not a mod_elang checkout.
"""

import json
import os
import re
import subprocess
import sys

DOC = 'docs/dev/dead-code-inventory.md'
SECTION = '## 7. Ausnahmen und Unterdrückungen'

INLINE = [
    ('phpcs', re.compile(r'phpcs:(?:ignore|disable)(?:\s+([\w.,]+))?(?:\s+--\s*(.*))?')),
    ('phpcs', re.compile(r'@codingStandardsIgnore\w*()()')),
    ('phpmd', re.compile(r'@SuppressWarnings\(([^)]*)\)()')),
    ('psalm', re.compile(r'@psalm-suppress\s+(\w+)\s*(.*)')),
    ('phpstan', re.compile(r'@phpstan-ignore[\w-]*\s*([\w.,]*)\s*(.*)')),
    ('eslint', re.compile(r'eslint-disable(?:-next-line|-line)?\s*([@\w/,\s-]*?)(?:\s+--\s*(.*?))?\s*(?:\*/|$)')),
    ('typescript', re.compile(r'@ts-(ignore|expect-error|nocheck)\s*(.*)')),
    ('semgrep', re.compile(r'nosemgrep:?\s*([\w.,-]*)\s*(.*)')),
    ('coverage-inline', re.compile(r'(?:istanbul|c8) ignore (\w+)(?::\s*([^*]*))?')),
    ('coverage-inline', re.compile(r'(?:^\s*\*|//|/\*)\s*@codeCoverageIgnore(\w*)()')),
    ('shellcheck', re.compile(r'shellcheck disable=([\w,]+)\s*(?:#\s*(.*))?')),
    ('python', re.compile(r'#\s*noqa:?\s*([\w,]*)\s*(.*)')),
    ('python', re.compile(r'pragma: (no cover)\s*-?\s*(.*)')),
]

# Files that describe or test the suppression syntax itself, not suppressions.
NOT_SUPPRESSIONS = ('tools/suppression_inventory.py', 'tools/sast/fixtures/', 'docs/', 'CHANGELOG.md')


def tracked(root):
    """The files under version control (or every file when not a git checkout)."""
    try:
        out = subprocess.run(['git', '-C', root, 'ls-files', '-z'], capture_output=True, check=True).stdout
        return sorted(p for p in out.decode().split('\0') if p)
    except (OSError, subprocess.CalledProcessError):
        files = []
        for base, dirs, names in os.walk(root):
            dirs[:] = [d for d in dirs if d not in ('.git', 'node_modules', 'vendor')]
            files += [os.path.relpath(os.path.join(base, n), root) for n in names]
        return sorted(files)


def read(root, path):
    with open(os.path.join(root, path), encoding='utf-8', errors='replace') as handle:
        return handle.read()


def add(found, kind, path, detail, reason, line):
    """Record a finding; the id counts repeats of the same kind/detail in one file."""
    base = f'{kind}:{path}:{detail}' if detail else f'{kind}:{path}'
    count = sum(1 for f in found if f['base'] == base) + 1
    reason = re.sub(r'\s*\\?\n\s*', ' ', (reason or '')).strip()
    found.append({'id': base if count == 1 else f'{base}#{count}', 'base': base, 'kind': kind, 'file': path,
                  'detail': detail, 'line': line, 'reason': reason})


def inline(root, files, found):
    for path in files:
        if path.startswith(NOT_SUPPRESSIONS) or not path.endswith(
                ('.php', '.js', '.ts', '.tsx', '.mjs', '.sh', '.py', '.yml', '.yaml', '.mustache')):
            continue
        lines = read(root, path).split('\n')
        marker = '#' if path.endswith(('.sh', '.py', '.yml', '.yaml')) else '//'
        for number, text in enumerate(lines, 1):
            for kind, pattern in INLINE:
                match = pattern.search(text)
                if not match:
                    continue
                if kind == 'python' and not path.endswith('.py'):
                    continue
                if kind == 'phpstan' and 'phpstan-ignore' not in text:
                    continue
                detail = re.sub(r'\s+', '', (match.group(1) or ''))
                # A reason on the same line, else the comment directly above
                # (skipping other directives of the same block).
                reason = match.group(2) or ''
                if not reason.strip():
                    above = number - 1
                    while above > 0 and any(p.search(lines[above - 1]) for _, p in INLINE):
                        above -= 1
                    reason = preceding_comment(lines, above, marker)
                add(found, kind, path, detail, reason, number)


def nearest_comment(lines, index, marker):
    """The closest comment block above lines[index], skipping sibling entries."""
    i = index
    while i > 0 and lines[i - 1].strip() and not lines[i - 1].strip().startswith(marker):
        i -= 1
    return preceding_comment(lines, i, marker)


def preceding_comment(lines, index, marker):
    """The comment directly above lines[index] (marker '#', '//' or '<!--')."""
    reason = []
    i = index - 1
    if marker == '<!--':
        if i < 0 or not lines[i].strip().endswith('-->'):
            return ''
        while i >= 0:
            stripped = lines[i].strip()
            reason.append(re.sub(r'<!--|-->', '', stripped).strip())
            if stripped.startswith('<!--'):
                break
            i -= 1
    else:
        while i >= 0 and lines[i].strip().startswith(marker):
            reason.append(lines[i].strip().lstrip(marker).strip())
            i -= 1
    return ' '.join(r for r in reversed(reason) if r)


def configs(root, files, found):
    if '.phpmd-baseline.xml' in files:
        for number, text in enumerate(read(root, '.phpmd-baseline.xml').split('\n'), 1):
            match = re.search(r'rule="PHPMD\\Rule\\(?:[A-Za-z]+\\)?(\w+)" file="([^"]+)"(?: method="([^"]+)")?', text)
            if match:
                detail = match.group(1) + (':' + match.group(3) if match.group(3) else '')
                add(found, 'phpmd-baseline', match.group(2), detail, '', number)

    psalm = 'tools/sast/psalm.xml'
    if psalm in files:
        lines = read(root, psalm).split('\n')
        issue = None
        reason = ''
        insuppress = False
        inignore = False
        for number, text in enumerate(lines, 1):
            stripped = text.strip()
            opening = re.match(r'<(\w+)>$', stripped)
            if opening and opening.group(1) not in ('errorLevel', 'issueHandlers', 'projectFiles', 'ignoreFiles'):
                issue = opening.group(1)
                reason = preceding_comment(lines, number - 1, '<!--')
            if stripped.startswith('<ignoreFiles'):
                inignore = True
            if stripped.startswith('</ignoreFiles'):
                inignore = False
            if stripped.startswith('<errorLevel type="suppress"'):
                insuppress = True
            if stripped.startswith('</errorLevel'):
                insuppress = False
            target = re.search(r'<(?:file|directory|referencedClass|referencedFunction|referencedMethod) name="([^"]+)"',
                               stripped)
            if target and insuppress:
                add(found, 'psalm-config', psalm, f'{issue}:{target.group(1)}', reason, number)
            elif target and inignore:
                add(found, 'psalm-config', psalm, 'ignoreFiles:' + target.group(1),
                    preceding_comment(lines, number - 1, '<!--'), number)

    for neon in ('tools/sast/phpstan.neon', 'tools/sast/phpstan-53.neon'):
        if neon not in files:
            continue
        lines = read(root, neon).split('\n')
        section = ''
        for number, text in enumerate(lines, 1):
            if re.match(r'\s*(ignoreErrors|excludePaths):', text):
                section = text.strip().rstrip(':').split(':')[0]
                continue
            if re.match(r'\s{0,4}\w+:', text) and not text.startswith('        '):
                section = ''
            match = re.match(r'\s*(?:message|identifier):\s*(.+)', text)
            if section == 'ignoreErrors' and match and text.strip().startswith('message'):
                block = number - 1
                while block > 0 and lines[block - 1].strip() != '-':
                    block -= 1
                identifier = ''
                for follow in lines[number:number + 4]:
                    idmatch = re.match(r'\s*identifier:\s*(\S+)', follow)
                    if idmatch:
                        identifier = idmatch.group(1)
                add(found, 'phpstan-config', neon, 'ignoreErrors:' + identifier,
                    preceding_comment(lines, number - 1, '#') or preceding_comment(lines, block, '#'), number)
            pathmatch = re.match(r'\s*-\s*(\.\./\S+)', text)
            if section == 'excludePaths' and pathmatch:
                add(found, 'phpstan-config', neon, 'excludePaths:' + pathmatch.group(1),
                    preceding_comment(lines, 0, '#') or 'see file header', number)

    if 'phpcs.xml' in files:
        for number, text in enumerate(read(root, 'phpcs.xml').split('\n'), 1):
            match = re.search(r'<exclude-pattern>([^<]+)</exclude-pattern>', text)
            if match:
                add(found, 'phpcs-config', 'phpcs.xml', 'exclude:' + match.group(1), '', number)
    if '.phpcsignore' in files:
        lines = read(root, '.phpcsignore').split('\n')
        header = preceding_comment(lines, next((i for i, l in enumerate(lines) if l and not l.startswith('#')), 0), '#')
        for number, text in enumerate(lines, 1):
            if text.strip() and not text.startswith('#'):
                add(found, 'phpcs-config', '.phpcsignore', text.strip(), header, number)

    knip = 'tools/knip.json'
    if knip in files:
        config = json.loads(read(root, knip))
        for workspace, settings in config.get('workspaces', {}).items():
            for key, values in settings.items():
                if key.startswith('ignore'):
                    for value in values:
                        add(found, 'knip', knip, f'{workspace}:{key}:{value}', '', 0)
        for key, values in config.items():
            if key.startswith('ignore'):
                for value in values:
                    add(found, 'knip', knip, f'{key}:{value}', '', 0)

    for path in files:
        if path.startswith('tools/sast/semgrep/') and path.endswith('.yml'):
            text = read(root, path)
            for rule in re.split(r'\n  - id:', text)[1:]:
                ruleid = rule.split('\n', 1)[0].strip()
                for exclude in re.findall(r'exclude:\s*\[([^\]]*)\]', rule):
                    for pattern in re.findall(r'"([^"]+)"', exclude):
                        add(found, 'semgrep-config', path, f'{ruleid}:exclude:{pattern}', '', 0)

    exceptions = 'tools/i18n_scan_exceptions.txt'
    if exceptions in files:
        for number, text in enumerate(read(root, exceptions).split('\n'), 1):
            if text and not text.startswith('#'):
                parts = text.split('|')
                add(found, 'i18n', parts[0], parts[1] if len(parts) > 1 else '', parts[2] if len(parts) > 2 else '',
                    number)

    if '.gitleaksignore' in files:
        lines = read(root, '.gitleaksignore').split('\n')
        for number, text in enumerate(lines, 1):
            if text and not text.startswith('#'):
                commit, path, rule, line = (text.split(':') + ['', '', '', ''])[:4]
                add(found, 'gitleaks', path, f'{rule}:{commit[:10]}:{line}', nearest_comment(lines, number - 1, '#'),
                    number)

    osv = '.github/osv-scanner.toml'
    if osv in files:
        text = read(root, osv)
        for block in re.split(r'\[\[IgnoredVulns\]\]', text)[1:]:
            vuln = re.search(r'id\s*=\s*"([^"]+)"', block)
            reason = re.search(r'reason\s*=\s*"""(.*?)"""', block, re.S)
            add(found, 'osv', osv, vuln.group(1) if vuln else '', reason.group(1) if reason else '', 0)

    dependabot = '.github/dependabot.yml'
    if dependabot in files:
        lines = read(root, dependabot).split('\n')
        rule = 'ignore'
        for number, text in enumerate(lines, 1):
            # "allow" narrows an entry just as "ignore" does.
            section = re.match(r'\s*(ignore|allow):\s*$', text)
            rule = section.group(1) if section else rule
            match = re.match(r'\s*-\s*dependency-name:\s*(\S+)', text)
            if match:
                add(found, 'dependabot', dependabot, rule + ':' + match.group(1),
                    nearest_comment(lines, number - 1, '#'), number)


def coverage_exclusions(root, files):
    gate = 'tests/coverage/gate.json'
    if gate not in files:
        return []
    data = json.loads(read(root, gate))
    return [{'path': e.get('path'), 'reason': e.get('reason', '')} for e in data.get('excluded', [])]


def documented(root):
    """Rows of the doc section: id -> reason."""
    path = os.path.join(root, DOC)
    if not os.path.isfile(path):
        return None
    text = read(root, DOC)
    start = text.find(SECTION)
    if start < 0:
        return {}
    section = text[start + len(SECTION):]
    end = section.find('\n## ')
    section = section if end < 0 else section[:end]
    rows = {}
    for line in section.split('\n'):
        match = re.match(r'\| `([^`]+)` \|[^|]*\|\s*(.*?)\s*\|\s*$', line)
        if match:
            rows[match.group(1)] = match.group(2)
    return rows


def main(argv):
    if len(argv) < 2:
        print(__doc__)
        return 2
    root = os.path.abspath(argv[1])
    if not os.path.isfile(os.path.join(root, 'version.php')) or 'mod_elang' not in read(root, 'version.php'):
        print('not a mod_elang checkout: ' + root, file=sys.stderr)
        return 2
    files = tracked(root)
    found = []
    inline(root, files, found)
    configs(root, files, found)
    for finding in found:
        del finding['base']

    counts = {}
    for finding in found:
        counts[finding['kind']] = counts.get(finding['kind'], 0) + 1
    report = {'counts': counts, 'total': len(found), 'suppressions': found,
              'coverage_exclusions_referenced': coverage_exclusions(root, files)}
    if '--json' in argv:
        with open(argv[argv.index('--json') + 1], 'w', encoding='utf-8') as handle:
            json.dump(report, handle, indent=1, sort_keys=True)
    print(json.dumps({'total': len(found), 'counts': counts}, sort_keys=True))

    rows = documented(root)
    if '--rows' in argv:
        for finding in found:
            if rows is None or finding['id'] not in rows:
                where = finding['file'] + (f":{finding['line']}" if finding['line'] else '')
                print(f"| `{finding['id']}` | {where} | {finding['reason'].replace('|', '/')} |")

    if '--check' in argv:
        if rows is None:
            print(f'{DOC} missing: nothing to check against', file=sys.stderr)
            return 1
        failures = []
        ids = {f['id'] for f in found}
        for finding in found:
            if finding['id'] not in rows:
                failures.append(f"UNJUSTIFIED {finding['id']} ({finding['file']}:{finding['line']})")
        for rowid, reason in rows.items():
            if rowid not in ids:
                failures.append(f'STALE       {rowid}')
            elif not reason.strip():
                failures.append(f'NO REASON   {rowid}')
        for failure in failures:
            print(failure)
        return 1 if failures else 0
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
