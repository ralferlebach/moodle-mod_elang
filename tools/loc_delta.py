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

"""Lines of code and bundle sizes of mod_elang at two commits (#48 DoD1).

Reads both trees straight from git (git ls-tree / git cat-file), so neither
the working tree nor .gitattributes export rules affect the numbers. Counts
non-blank lines per category and the size and SHA-256 of the generated
bundles, and prints the delta as JSON and as a Markdown table.

Usage: python3 -I tools/loc_delta.py <plugin-root> <from-rev> <to-rev> [--json out.json]
"""

import hashlib
import json
import subprocess
import sys

CATEGORIES = [
    ('PHP (Produktion)', lambda p: p.endswith('.php') and not p.startswith(('tests/', 'tools/', 'lang/', '.github/'))),
    ('PHP (Tests)', lambda p: p.endswith('.php') and p.startswith('tests/')),
    ('AMD-Quellen (amd/src)', lambda p: p.startswith('amd/src/') and p.endswith('.js')),
    ('TypeScript/React (js/src)', lambda p: p.startswith('js/src/') and p.endswith(('.ts', '.tsx'))),
    ('TypeScript-Tests (js/tests, Playwright)', lambda p: p.endswith(('.ts', '.tsx')) and p.startswith(('js/tests/', 'tests/'))),
    ('Templates (templates/)', lambda p: p.startswith('templates/') and p.endswith('.mustache')),
    ('Sprachstrings Englisch (lang/en)', lambda p: p.startswith('lang/en/')),
    ('Sprachpakete übrige (lang/xx)', lambda p: p.startswith('lang/') and not p.startswith('lang/en/')),
    ('Behat-Features', lambda p: p.endswith('.feature')),
]
BUNDLES = ('amd/build/', 'js/vendor/react/editor.bundle.js')


def git(root, *args, data=None):
    return subprocess.run(['git', '-C', root, *args], input=data, capture_output=True, check=True).stdout


def tree(root, rev):
    """path -> (blob id, size) of every file at rev."""
    files = {}
    for line in git(root, 'ls-tree', '-r', '-l', '-z', rev).split(b'\0'):
        if not line:
            continue
        meta, path = line.split(b'\t', 1)
        _, kind, blob, size = meta.split()
        if kind == b'blob':
            files[path.decode()] = (blob.decode(), int(size) if size != b'-' else 0)
    return files


def blobs(root, ids):
    """Contents of the given blob ids, read in one git cat-file --batch run."""
    out = git(root, 'cat-file', '--batch', data=('\n'.join(ids) + '\n').encode())
    contents = {}
    pos = 0
    for blob in ids:
        header_end = out.index(b'\n', pos)
        size = int(out[pos:header_end].split()[2])
        contents[blob] = out[header_end + 1:header_end + 1 + size]
        pos = header_end + 1 + size + 1
    return contents


def measure(root, rev):
    files = tree(root, rev)
    wanted = [p for p in files if any(test(p) for _, test in CATEGORIES) or p.startswith(BUNDLES)]
    contents = blobs(root, [files[p][0] for p in wanted])
    lines = {name: 0 for name, _ in CATEGORIES}
    counts = {name: 0 for name, _ in CATEGORIES}
    for path in wanted:
        for name, test in CATEGORIES:
            if test(path):
                text = contents[files[path][0]].decode('utf-8', 'replace')
                lines[name] += sum(1 for line in text.split('\n') if line.strip())
                counts[name] += 1
                break
    strings = contents.get(files.get('lang/en/elang.php', ('', 0))[0], b'').decode('utf-8', 'replace').count("$string['")
    bundles = {p: {'bytes': files[p][1], 'sha256': hashlib.sha256(contents[files[p][0]]).hexdigest()}
               for p in sorted(wanted) if p.startswith(BUNDLES)}
    return {'rev': git(root, 'rev-parse', rev).decode().strip(), 'lines': lines, 'files': counts,
            'english_strings': strings, 'bundles': bundles}


def main(argv):
    if len(argv) < 4:
        print(__doc__)
        return 2
    root, old, new = argv[1:4]
    before, after = measure(root, old), measure(root, new)
    report = {'from': before, 'to': after}
    if '--json' in argv:
        with open(argv[argv.index('--json') + 1], 'w', encoding='utf-8') as handle:
            json.dump(report, handle, indent=1, sort_keys=True)
    print(f"| Kategorie | {before['rev'][:7]} | {after['rev'][:7]} | Delta |")
    print('|---|---|---|---|')
    for name, _ in CATEGORIES:
        a, b = before['lines'][name], after['lines'][name]
        print(f'| {name} (Zeilen ohne Leerzeilen; Dateien {before["files"][name]} → {after["files"][name]}) | {a} | {b} | {b - a:+d} |')
    print(f"| Englische Strings (Anzahl) | {before['english_strings']} | {after['english_strings']} | "
          f"{after['english_strings'] - before['english_strings']:+d} |")
    print()
    print(f"| Bundle | Bytes {before['rev'][:7]} | Bytes {after['rev'][:7]} | Delta | SHA-256 gleich |")
    print('|---|---|---|---|---|')
    for path in sorted(set(before['bundles']) | set(after['bundles'])):
        a = before['bundles'].get(path, {'bytes': 0, 'sha256': ''})
        b = after['bundles'].get(path, {'bytes': 0, 'sha256': ''})
        print(f"| `{path}` | {a['bytes']} | {b['bytes']} | {b['bytes'] - a['bytes']:+d} | "
              f"{'ja' if a['sha256'] == b['sha256'] else 'nein'} |")
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
