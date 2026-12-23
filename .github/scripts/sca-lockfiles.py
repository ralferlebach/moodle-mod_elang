#!/usr/bin/env python3
"""Dependency audit over every lockfile, and proof that it was every one (#51 AK3).

    sca-lockfiles.py check [--root DIR]
    sca-lockfiles.py scan  [--root DIR] --osv PATH [--config FILE]

.github/sca-lockfiles.tsv is the one list. "check" compares it with the files
git tracks and with .github/dependabot.yml, in both directions. "scan" does the
same first, then runs osv-scanner on exactly the listed files and compares what
the scanner says it read with what each file pins: a lockfile the scanner
skipped, could not read or read only in part fails, whatever its exit status.

Exit: 0 all listed, all read, no finding; 1 a gap or a finding; 2 the audit did
not run properly.
"""
import argparse
import json
import os
import re
import subprocess
import sys

import yaml

LIST = '.github/sca-lockfiles.tsv'
DEPENDABOT = '.github/dependabot.yml'
# Files that pin dependencies, by name, whatever ecosystem turns up next.
LOCKFILE = re.compile(
    r'(^|/)(package-lock\.json|npm-shrinkwrap\.json|yarn\.lock|pnpm-lock\.yaml|bun\.lockb?|composer\.lock'
    r'|[^/]*requirements[^/]*\.(txt|in)|constraints[^/]*\.txt|requirements/[^/]+\.txt|Pipfile\.lock|poetry\.lock|uv\.lock|pdm\.lock'
    r'|pylock[^/]*\.toml|Gemfile\.lock|go\.(mod|sum)|Cargo\.lock|pom\.xml|gradle\.lockfile|packages\.lock\.json)$')
# A manifest needs an inventoried lockfile beside it, or its packages float.
MANIFEST = {'package.json': ('package-lock.json',), 'composer.json': ('composer.lock',),
            'pyproject.toml': ('uv.lock', 'poetry.lock', 'pdm.lock', 'pylock.toml'), 'Pipfile': ('Pipfile.lock',),
            'Gemfile': ('Gemfile.lock',), 'Cargo.toml': ('Cargo.lock',)}


class Broken(Exception):
    """The audit itself cannot run."""


def read_list(root):
    rows = {}
    try:
        with open(os.path.join(root, LIST), encoding='utf-8') as f:
            lines = f.read().split('\n')
    except OSError as e:
        raise Broken(f'{LIST}: {e.strerror}') from e
    for number, line in enumerate(lines, 1):
        if not line.strip() or line.startswith('#'):
            continue
        cells = line.split('\t')
        if len(cells) != 4 or not all(c.strip() for c in cells):
            raise Broken(f'{LIST}:{number}: expected path, parser, ecosystem and purpose, tab separated')
        if cells[0] in rows:
            raise Broken(f'{LIST}:{number}: {cells[0]} is listed twice')
        rows[cells[0]] = cells[1:]
    if not rows:
        raise Broken(f'{LIST} lists nothing')
    return rows


def tracked(root):
    run = subprocess.run(['git', '-C', root, 'ls-files', '-z'], capture_output=True, text=True, check=False)
    if run.returncode != 0 or not run.stdout:
        raise Broken(f'git ls-files in {root}: {run.stderr.strip() or "no tracked file"}')
    return [p for p in run.stdout.split('\0') if p]


def dependabot(root):
    """(ecosystem, directory) of every update entry except the workflow actions."""
    try:
        with open(os.path.join(root, DEPENDABOT), encoding='utf-8') as f:
            entries = yaml.safe_load(f)['updates']
        found = {(e['package-ecosystem'], '/' + e['directory'].strip('/')) for e in entries}
    except (OSError, yaml.YAMLError, KeyError, TypeError, AttributeError) as e:
        raise Broken(f'{DEPENDABOT} is not readable: {e}') from e
    return {e for e in found if e[0] != 'github-actions'}


def gaps(root, rows):
    """What the list, the repository and Dependabot do not agree on."""
    files = tracked(root)
    out = [f'{p}: pins dependencies but is not in {LIST}, so nothing audits it'
           for p in files if LOCKFILE.search(p) and p not in rows]
    out += [f'{p}: listed in {LIST} but not tracked' for p in rows if p not in files]
    for path in files:
        folder, name = os.path.split(path)
        if name in MANIFEST and not any(os.path.join(folder, lock) in rows for lock in MANIFEST[name]):
            out.append(f'{path}: a manifest without a listed lockfile beside it')
    wanted = {(eco, '/' + os.path.dirname(p)) for p, (_, eco, _) in rows.items()}
    covered = dependabot(root)
    out += [f'{DEPENDABOT}: no {eco} entry for {folder}' for eco, folder in sorted(wanted - covered)]
    out += [f'{DEPENDABOT}: {eco} entry for {folder} matches no file in {LIST}' for eco, folder in sorted(covered - wanted)]
    return out


def pinned(root, path, parser):
    """How many packages a file pins, counted as osv-scanner counts them."""
    try:
        with open(os.path.join(root, path), encoding='utf-8') as f:
            text = f.read()
        if parser == 'requirements.txt':
            # One "name==version" per package; every other line is a hash, a comment or a mistake.
            count = 0
            for line in text.replace('\\\n', ' ').split('\n'):
                line = line.split(' #')[0].strip()
                if not line or line.startswith('#'):
                    continue
                if not re.match(r'[A-Za-z0-9][A-Za-z0-9._-]*(\[[^\]]+\])?==[^\s*]+( |$)', line):
                    raise Broken(f'{path}: "{line[:60]}" is not pinned to one version')
                count += 1
            return count
        data = json.loads(text)
        if parser == 'composer.lock':
            return len(data['packages']) + len(data['packages-dev'])
        if parser == 'package-lock.json':
            names = set()
            for where, entry in data['packages'].items():
                if where and not entry.get('link'):
                    names.add((entry.get('name') or where.rsplit('node_modules/', 1)[-1], entry.get('version')))
            return len(names)
    except (OSError, ValueError, KeyError, TypeError) as e:
        raise Broken(f'{path} is not a readable {parser}: {e}') from e
    raise Broken(f'{path}: no counter for the parser {parser}')


def scan(root, rows, osv, config):
    expected = {p: pinned(root, p, parser) for p, (parser, _, _) in rows.items()}
    command = [osv, 'scan', 'source', '--config', config]
    for path, (parser, _, _) in rows.items():
        command += ['--lockfile', f'{parser}:{os.path.abspath(os.path.join(root, path))}']
    try:
        run = subprocess.run(command, stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True, check=False)
    except OSError as e:
        raise Broken(f'{osv}: {e.strerror}') from e
    print(run.stdout, end='')
    if run.returncode not in (0, 1):
        raise Broken(f'osv-scanner did not run properly (exit {run.returncode})')
    read = {m[1]: int(m[2]) for m in re.finditer(r'^Scanned (.+) file and found (\d+) packages?$', run.stdout, re.M)}
    out = []
    print('\nAudited files:')
    for path, count in expected.items():
        got = read.get(os.path.realpath(os.path.join(root, path)), read.get(os.path.abspath(os.path.join(root, path))))
        print(f'  {path}: {got if got is not None else "NOT SCANNED"} of {count} packages')
        if got is None:
            out.append(f'{path}: osv-scanner did not report scanning it')
        elif count == 0 or got != count:
            out.append(f'{path}: osv-scanner read {got} packages, the file pins {count}')
    print(f'  {len(expected)} files, {sum(read.values())} packages')
    if run.returncode == 1:
        out.append('osv-scanner reported findings (see above)')
    return out


def main():
    args = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    args.add_argument('command', choices=['check', 'scan'])
    args.add_argument('--root', default=os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))
    args.add_argument('--osv')
    args.add_argument('--config')
    opts = args.parse_args()
    root = os.path.realpath(opts.root)
    try:
        rows = read_list(root)
        out = gaps(root, rows)
        if not out:
            print(f'{len(rows)} lockfiles: listed, tracked and covered by Dependabot.')
        # A gap does not keep the listed files from being scanned.
        if opts.command == 'scan':
            if not opts.osv:
                raise Broken('scan needs --osv')
            out += scan(root, rows, opts.osv, opts.config or os.path.join(root, '.github/osv-scanner.toml'))
    except Broken as e:
        print(f'::error::SCA did not run properly: {e}')
        return 2
    for line in out:
        print(f'::error::{line}')
    return 1 if out else 0


if __name__ == '__main__':
    sys.exit(main())
