#!/usr/bin/env python3
"""Coverage gate for mod_elang (#49 AK1-AK3).

Reads LCOV reports (PHP from cov2lcov.php, AMD and TypeScript from Jest),
assigns every file to a scope from tests/coverage/gate.json, and fails when

  * a code file of the repository belongs to no scope and to no documented
    exclusion (a new top-level folder must not drop out of the figure);
  * a file of a scope has no record in the reports (a report that left code
    out would raise the figure by shrinking the denominator);
  * a scope, or a critical module, is below its line or branch threshold;
  * branches are required for a scope and the reports hold none for it
    (not measured is never counted as covered);
  * fewer than the configured share of the new or changed executable lines
    between --diff-base and the working tree are covered (diff gate);
  * a report holds branch outcomes of a file that belongs to no scope;
  * with --baseline, a judged scope falls below the figures of the released
    baseline (tests/coverage/baseline.json; exact counts, or the printed
    percentage at its own precision, no further tolerance);
  * with --require-diff, no --diff-base was given: a release- or
    merge-relevant run without a verifiable base never passes.

Branch outcomes are never dropped here: every outcome of the reports is
accounted for (summary "branch_reconciliation"): it counts in a judged scope,
or it belongs to a scope of the config that this run does not judge (e.g.
php_entry in the PHPUnit job: judged by coverage.yml over the browser
reports). Outcomes leave the reports only in tests/coverage/branches.php
report, and only as entries of tests/coverage/branch_exclusions.json.

Exit status: 0 gate passed, 1 gate failed, 2 usage or input error (a broken
input is an error, not a pass).

Writes, with --out DIR: summary.json (all figures), summary.md (tables for
the job summary), gaps.txt (uncovered lines and branches per file),
merged.lcov (the judged files, all reports merged; input for genhtml) and
outcomes.json (every branch outcome of the reports: file, line, decision,
outcome, taken, scope, judged; with --branchmap also kind and expression).

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import argparse
import fnmatch
import json
import os
import re
import subprocess
import sys
import xml.etree.ElementTree as ElementTree

CODE_EXTENSIONS = ('.php', '.js', '.mjs', '.cjs', '.ts', '.tsx')


class InputError(Exception):
    """An input the gate cannot judge: usage error, unreadable report."""


def glob_match(path, pattern):
    """fnmatch with '**' spanning directories and '*' staying inside one."""
    regex = ''
    i = 0
    while i < len(pattern):
        if pattern.startswith('**/', i):
            regex += '(?:.*/)?'
            i += 3
        elif pattern.startswith('**', i):
            regex += '.*'
            i += 2
        elif pattern[i] == '*':
            regex += '[^/]*'
            i += 1
        elif pattern[i] == '?':
            regex += '[^/]'
            i += 1
        else:
            regex += re.escape(pattern[i])
            i += 1
    return re.fullmatch(regex, path) is not None


def parse_lcov(path, strip=''):
    """Return {file: {'lines': {n: hits}, 'branches': {(line, block, id): taken}}}."""
    records = {}
    current = None
    try:
        with open(path, encoding='utf-8') as handle:
            for raw in handle:
                line = raw.rstrip('\n')
                if line.startswith('SF:'):
                    name = line[3:]
                    if strip and name.startswith(strip):
                        name = name[len(strip):]
                    if name.startswith('/') or '..' in name.split('/'):
                        raise InputError(f'{path}: path is not repository-relative: {name}')
                    current = records.setdefault(name, {'lines': {}, 'branches': {}})
                elif line.startswith('DA:'):
                    if current is None:
                        raise InputError(f'{path}: DA before SF')
                    number, hits = line[3:].split(',')[:2]
                    number = int(number)
                    current['lines'][number] = max(current['lines'].get(number, 0), int(hits))
                elif line.startswith('BRDA:'):
                    if current is None:
                        raise InputError(f'{path}: BRDA before SF')
                    number, block, branch, taken = line[5:].split(',')
                    key = (int(number), block, branch)
                    count = 0 if taken == '-' else int(taken)
                    current['branches'][key] = max(current['branches'].get(key, 0), count)
                elif line == 'end_of_record':
                    current = None
    except OSError as error:
        raise InputError(f'cannot read {path}: {error}') from error
    except ValueError as error:
        raise InputError(f'{path}: malformed record: {error}') from error
    if not records:
        raise InputError(f'{path}: no coverage records')
    return records


def parse_clover(path, strip=''):
    """Clover XML (PHPUnit) -> records like parse_lcov; method lines are skipped.

    Statement lines carry the coverage; a method line repeats the declaration's
    hit count and would count the same code twice.
    """
    records = {}
    try:
        tree = ElementTree.parse(path)
    except (OSError, ElementTree.ParseError) as error:
        raise InputError(f'{path}: not a readable Clover file: {error}') from error
    for element in tree.iter('file'):
        name = element.get('name', '')
        if strip and name.startswith(strip):
            name = name[len(strip):]
        if name.startswith('/') or '..' in name.split('/'):
            raise InputError(f'{path}: path is not repository-relative: {name}')
        lines = {}
        for line in element.iter('line'):
            if line.get('type') == 'stmt':
                lines[int(line.get('num'))] = int(line.get('count'))
        records[name] = {'lines': lines, 'branches': {}}
    if not records:
        raise InputError(f'{path}: no file records')
    return records


def merge(into, records):
    """Union per line and per branch: covered when any report covered it."""
    for name, data in records.items():
        target = into.setdefault(name, {'lines': {}, 'branches': {}})
        for number, hits in data['lines'].items():
            target['lines'][number] = max(target['lines'].get(number, 0), hits)
        for key, taken in data['branches'].items():
            target['branches'][key] = max(target['branches'].get(key, 0), taken)


def list_code_files(root):
    """Code files of the checkout, repository-relative and sorted."""
    try:
        out = subprocess.run(['git', '-C', root, 'ls-files', '-z'], check=True,
                             capture_output=True).stdout.decode()
        files = [f for f in out.split('\0') if f]
    except (OSError, subprocess.CalledProcessError):
        files = []
        for base, dirs, names in os.walk(root):
            dirs[:] = [d for d in dirs if d not in ('.git', 'node_modules')]
            for name in names:
                files.append(os.path.relpath(os.path.join(base, name), root))
    return sorted(f for f in files if f.endswith(CODE_EXTENSIONS) and os.path.isfile(os.path.join(root, f)))


def classify(files, config):
    """Map each code file to its scope; collect excluded and unclassified files."""
    scopes = {name: [] for name in config['scopes']}
    excluded = {}
    unclassified = []
    for path in files:
        reason = None
        for rule in config.get('excluded', []):
            if glob_match(path, rule['glob']):
                reason = rule['reason']
                break
        if reason is None:
            for name, scope in config['scopes'].items():
                for rule in scope.get('exclude', []):
                    if glob_match(path, rule['glob']):
                        reason = rule['reason']
                        break
                if reason:
                    break
        if reason is not None:
            excluded[path] = reason
            continue
        # Scopes are tried in the order of the config; the first that
        # includes a file owns it (lib.php: php before php_entry's *.php).
        owners = [name for name, scope in config['scopes'].items()
                  if any(glob_match(path, glob) for glob in scope['include'])]
        if owners:
            scopes[owners[0]].append(path)
        else:
            unclassified.append(path)
    return scopes, excluded, unclassified


def percent(hit, total):
    return 100.0 if total == 0 else 100.0 * hit / total


def figures(paths, coverage):
    lines = sum(len(coverage[p]['lines']) for p in paths)
    hitlines = sum(1 for p in paths for h in coverage[p]['lines'].values() if h > 0)
    branches = sum(len(coverage[p]['branches']) for p in paths)
    hitbranches = sum(1 for p in paths for t in coverage[p]['branches'].values() if t > 0)
    return {
        'files': len(paths), 'lines': lines, 'hit_lines': hitlines, 'line_pct': round(percent(hitlines, lines), 2),
        'branches': branches, 'hit_branches': hitbranches,
        'branch_pct': round(percent(hitbranches, branches), 2) if branches else None,
    }


def reconcile(coverage, scopes, excluded, judged, branchmap):
    """Account for every branch outcome of the reports.

    Returns (summary, outcomes, failures): counts per judged scope, per scope
    not judged in this run and for files outside every scope, the list of all
    outcomes, and a failure for outcomes of a file that belongs to no scope.
    """
    owner = {path: name for name, paths in scopes.items() for path in paths}
    groups = {'judged': {}, 'not_judged_here': {}, 'outside_scopes': {}}
    outcomes = []
    failures = []
    for path in sorted(coverage):
        branches = coverage[path]['branches']
        if not branches:
            continue
        scope = owner.get(path)
        group = 'outside_scopes' if scope is None else 'judged' if scope in judged else 'not_judged_here'
        label = scope or ('excluded' if path in excluded else 'unclassified')
        entry = groups[group].setdefault(label, {'files': 0, 'outcomes': 0, 'taken': 0})
        entry['files'] += 1
        entry['outcomes'] += len(branches)
        entry['taken'] += sum(1 for t in branches.values() if t > 0)
        decisions = {str(d[0]): d for d in branchmap.get(path, [])}
        for key in sorted(branches, key=lambda k: (k[0], str(k[1]), str(k[2]))):
            item = {'file': path, 'line': key[0], 'decision': key[1], 'outcome': key[2],
                    'taken': branches[key], 'scope': label, 'judged': group == 'judged'}
            decision = decisions.get(str(key[1]))
            if decision is not None and decision[1] == key[0]:
                item['kind'] = decision[2]
                if len(decision) > 4:
                    item['expression'] = decision[4]
            outcomes.append(item)
        if group == 'outside_scopes':
            failures.append(f'{path}: {len(branches)} branch outcomes in the reports, but the file belongs '
                            f'to no scope ({label})')
    total = sum(v['outcomes'] for g in groups.values() for v in g.values())
    taken = sum(v['taken'] for g in groups.values() for v in g.values())
    summary = dict(groups, reports={'outcomes': total, 'taken': taken})
    return summary, outcomes, failures


def changed_lines(root, base):
    """{file: set(line numbers)} added or changed since base (working tree)."""
    try:
        out = subprocess.run(['git', '-C', root, 'diff', '--unified=0', '--no-color', '--no-ext-diff',
                              '--diff-filter=AMR', base, '--'], check=True, capture_output=True).stdout.decode()
    except (OSError, subprocess.CalledProcessError) as error:
        raise InputError(f'git diff against {base} failed: {error}') from error
    result = {}
    current = None
    for line in out.splitlines():
        if line.startswith('+++ '):
            target = line[4:]
            current = None if target == '/dev/null' else target[2:] if target.startswith('b/') else target
            if current is not None:
                result.setdefault(current, set())
        elif line.startswith('@@') and current is not None:
            match = re.match(r'@@ -\S+ \+(\d+)(?:,(\d+))? @@', line)
            start = int(match.group(1))
            count = 1 if match.group(2) is None else int(match.group(2))
            result[current].update(range(start, start + count))
    return result


def check_threshold(failures, label, values, lines_min, branches_min, require_branches):
    if values['line_pct'] < lines_min:
        failures.append(f'{label}: lines {values["line_pct"]}% < {lines_min}% '
                        f'({values["hit_lines"]}/{values["lines"]})')
    if branches_min is not None:
        if values['branch_pct'] is None:
            if require_branches:
                failures.append(f'{label}: branches not measured (no branch records in the reports)')
        elif values['branch_pct'] < branches_min:
            failures.append(f'{label}: branches {values["branch_pct"]}% < {branches_min}% '
                            f'({values["hit_branches"]}/{values["branches"]})')



def check_baseline(failures, name, values, baseline):
    """No regression against the released baseline (#49 AK3).

    A baseline figure is either exact counts ({"hit": h, "of": n}), compared
    exactly (hit/of of the candidate >= h/n, no tolerance), or a percentage
    as the released report printed it, with recorded_decimals decimals. Such
    a figure is known only to half a unit of its last decimal; the candidate
    passes when its unrounded figure is not below the released one at that
    precision, i.e. when it rounds to the same or a higher value. No other
    tolerance. A baseline only moves by a reviewed change of baseline.json."""
    base = baseline['scopes'][name]
    decimals = int(baseline['recorded_decimals'])
    commit = str(baseline.get('commit', '?'))[:12]
    for kind, hitkey, ofkey in (('lines', 'hit_lines', 'lines'), ('branches', 'hit_branches', 'branches')):
        released = base.get(kind)
        if released is None:
            continue
        hit, of = values[hitkey], values[ofkey]
        if not of:
            failures.append(f'scope {name}: {kind} not measured, the released baseline has them ({commit})')
            continue
        if isinstance(released, dict):
            ok = hit * int(released['of']) >= int(released['hit']) * of
            shown = f'{released["hit"]}/{released["of"]}'
        else:
            ok = round(100.0 * hit / of, decimals) >= float(released)
            shown = f'{released}%'
        if not ok:
            failures.append(f'scope {name}: {kind} {100.0 * hit / of:.4f}% ({hit}/{of}) below the released '
                            f'baseline {shown} ({commit}, compared at {decimals} decimals)')


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--config', required=True)
    parser.add_argument('--root', required=True, help='repository checkout the reports belong to')
    parser.add_argument('--lcov', action='append', default=[], help='LCOV report (repeatable)')
    parser.add_argument('--clover', action='append', default=[], help='Clover report (repeatable)')
    parser.add_argument('--strip', default='', help='path prefix to remove from report paths (local runs)')
    parser.add_argument('--scope', action='append', default=[],
                        help='only judge these scopes (repeatable); default: all of the config')
    parser.add_argument('--require-branches', action='append', default=[],
                        help='scope whose branches must be measured (repeatable)')
    parser.add_argument('--diff-base', help='commit to compare against for the diff gate')
    parser.add_argument('--branchmap', action='append', default=[],
                        help='branchmap.json of tests/coverage/branches.php (repeatable): adds kind and '
                             'expression to outcomes.json')
    parser.add_argument('--baseline', help='baseline.json: released figures no judged scope may fall below')
    parser.add_argument('--require-diff', action='store_true',
                        help='a missing --diff-base is an error (release- and merge-relevant runs)')
    parser.add_argument('--out', help='directory for summary.json, summary.md and gaps.txt')
    args = parser.parse_args(argv)

    try:
        with open(args.config, encoding='utf-8') as handle:
            config = json.load(handle)
        if not args.lcov and not args.clover:
            raise InputError('no report given')
        coverage = {}
        for report in args.lcov:
            merge(coverage, parse_lcov(report, args.strip))
        for report in args.clover:
            merge(coverage, parse_clover(report, args.strip))
        files = list_code_files(args.root)
        if not files:
            raise InputError(f'no code files found under {args.root}')
        scopes, excluded, unclassified = classify(files, config)
        judged = args.scope or list(config['scopes'])
        for name in judged + args.require_branches:
            if name not in config['scopes']:
                raise InputError(f'unknown scope {name}')
        if args.require_diff and not args.diff_base:
            raise InputError('no base commit for the diff gate: a release- or merge-relevant run needs one')
        diff = changed_lines(args.root, args.diff_base) if args.diff_base else None
        baseline = None
        if args.baseline:
            with open(args.baseline, encoding='utf-8') as handle:
                baseline = json.load(handle)
            for name in judged:
                if name not in baseline['scopes']:
                    raise InputError(f'scope {name} has no baseline in {args.baseline}')
        branchmap = {}
        for mapfile in args.branchmap:
            with open(mapfile, encoding='utf-8') as handle:
                branchmap.update(json.load(handle))
    except InputError as error:
        print(f'coverage gate: input error: {error}', file=sys.stderr)
        return 2
    except (OSError, ValueError, KeyError) as error:
        print(f'coverage gate: input error: {error}', file=sys.stderr)
        return 2

    failures = []
    for path in unclassified:
        failures.append(f'{path}: code file in no coverage scope and not excluded with a reason '
                        f'(add it to a scope or to "excluded" in {args.config})')

    summary = {'scopes': {}, 'critical': {}, 'diff': None, 'excluded': excluded, 'unclassified': unclassified}
    reconciliation, outcomes, outside = reconcile(coverage, scopes, excluded, judged, branchmap)
    summary['branch_reconciliation'] = reconciliation
    failures += outside
    inscope = set()
    for name in judged:
        scope = config['scopes'][name]
        paths = scopes[name]
        inscope.update(paths)
        missing = [p for p in paths if p not in coverage]
        for path in missing:
            failures.append(f'{path}: in scope {name} but in no report (the denominator would shrink)')
        present = [p for p in paths if p in coverage]
        values = figures(present, coverage)
        values['missing_files'] = missing
        summary['scopes'][name] = values
        check_threshold(failures, f'scope {name}', values, scope['lines'], scope.get('branches'),
                        name in args.require_branches)
        if baseline is not None:
            check_baseline(failures, name, values, baseline)

    for module in config.get('critical', []):
        paths = sorted({p for s in judged for p in scopes[s]
                        if any(glob_match(p, g) for g in module['files'])})
        if not paths:
            if any(module['scope'] == s for s in judged):
                failures.append(f'critical module {module["name"]}: no file matches {module["files"]}')
            continue
        present = [p for p in paths if p in coverage]
        values = figures(present, coverage)
        values['paths'] = paths
        summary['critical'][module['name']] = values
        require = module['scope'] in args.require_branches
        check_threshold(failures, f'critical module {module["name"]}', values, module['lines'],
                        module.get('branches'), require)

    if diff is not None:
        changed = 0
        covered = 0
        uncovered = {}
        for path, numbers in sorted(diff.items()):
            if path not in inscope:
                continue
            if path not in coverage:
                failures.append(f'{path}: changed but in no report')
                continue
            executable = {n: coverage[path]['lines'][n] for n in numbers if n in coverage[path]['lines']}
            changed += len(executable)
            covered += sum(1 for h in executable.values() if h > 0)
            missed = sorted(n for n, h in executable.items() if h == 0)
            if missed:
                uncovered[path] = missed
        pct = round(percent(covered, changed), 2)
        summary['diff'] = {'base': args.diff_base, 'changed_lines': changed, 'covered_lines': covered,
                           'pct': pct, 'uncovered': uncovered}
        if pct < config['diff']['lines']:
            failures.append(f'diff gate: {pct}% of {changed} new or changed executable lines covered '
                            f'< {config["diff"]["lines"]}%')

    if baseline is not None:
        summary['baseline'] = {'commit': baseline.get('commit'), 'recorded_decimals': baseline['recorded_decimals']}
    summary['failures'] = failures
    summary['passed'] = not failures

    md = ['| Scope | Files | Lines | Branches | Threshold (lines/branches) |', '|---|---|---|---|---|']
    for name, values in summary['scopes'].items():
        scope = config['scopes'][name]
        branch = 'not measured' if values['branch_pct'] is None else \
            f'{values["branch_pct"]}% ({values["hit_branches"]}/{values["branches"]})'
        md.append(f'| {name} | {values["files"]} | {values["line_pct"]}% ({values["hit_lines"]}/{values["lines"]}) '
                  f'| {branch} | {scope["lines"]}% / {scope.get("branches", "-")}% |')
    if summary['critical']:
        md += ['', '| Critical module | Lines | Branches | Threshold |', '|---|---|---|---|']
        for module in config.get('critical', []):
            values = summary['critical'].get(module['name'])
            if values is None:
                continue
            branch = 'not measured' if values['branch_pct'] is None else f'{values["branch_pct"]}%'
            md.append(f'| {module["name"]} | {values["line_pct"]}% | {branch} | '
                      f'{module["lines"]}% / {module.get("branches", "-")}% |')
    if summary['diff'] is not None:
        md += ['', f'Diff gate against `{args.diff_base}`: {summary["diff"]["pct"]}% of '
                   f'{summary["diff"]["changed_lines"]} new or changed executable lines covered '
                   f'(minimum {config["diff"]["lines"]}%).']
    rec = summary['branch_reconciliation']
    if rec['reports']['outcomes']:
        parts = [f'{name} {v["taken"]}/{v["outcomes"]}' for name, v in rec['judged'].items()]
        parts += [f'{name} {v["taken"]}/{v["outcomes"]} (scope not judged in this run)'
                  for name, v in rec['not_judged_here'].items()]
        parts += [f'{name} {v["taken"]}/{v["outcomes"]} (outside every scope)'
                  for name, v in rec['outside_scopes'].items()]
        md += ['', f'Branch outcomes in the reports: {rec["reports"]["taken"]}/{rec["reports"]["outcomes"]} = '
                   + ' + '.join(parts) + '. None is dropped by the gate.']
    md += ['', 'Result: ' + ('PASS' if summary['passed'] else 'FAIL')]
    md += [f'- {f}' for f in failures]

    if args.out:
        os.makedirs(args.out, exist_ok=True)
        with open(os.path.join(args.out, 'summary.json'), 'w', encoding='utf-8') as handle:
            json.dump(summary, handle, indent=1, sort_keys=True)
            handle.write('\n')
        with open(os.path.join(args.out, 'outcomes.json'), 'w', encoding='utf-8') as handle:
            # One outcome per line: readable and diffable.
            handle.write('[\n' + ',\n'.join(json.dumps(o, sort_keys=True) for o in outcomes) + '\n]\n')
        with open(os.path.join(args.out, 'summary.md'), 'w', encoding='utf-8') as handle:
            handle.write('\n'.join(md) + '\n')
        with open(os.path.join(args.out, 'merged.lcov'), 'w', encoding='utf-8') as handle:
            # The judged files as one LCOV file (e.g. for genhtml), sorted.
            for path in sorted(p for p in inscope if p in coverage):
                data = coverage[path]
                handle.write(f'TN:\nSF:{path}\n')
                for number in sorted(data['lines']):
                    handle.write(f'DA:{number},{data["lines"][number]}\n')
                for key in sorted(data['branches'], key=lambda k: (k[0], str(k[1]), str(k[2]))):
                    handle.write(f'BRDA:{key[0]},{key[1]},{key[2]},{data["branches"][key]}\n')
                hit = sum(1 for h in data['lines'].values() if h > 0)
                handle.write(f'LF:{len(data["lines"])}\nLH:{hit}\n')
                if data['branches']:
                    bhit = sum(1 for t in data['branches'].values() if t > 0)
                    handle.write(f'BRF:{len(data["branches"])}\nBRH:{bhit}\n')
                handle.write('end_of_record\n')
        with open(os.path.join(args.out, 'gaps.txt'), 'w', encoding='utf-8') as handle:
            for path in sorted(inscope):
                if path not in coverage:
                    handle.write(f'{path}: NOT IN ANY REPORT\n')
                    continue
                lines = sorted(n for n, h in coverage[path]['lines'].items() if h == 0)
                branches = sorted((k for k, t in coverage[path]['branches'].items() if t == 0),
                                  key=lambda k: (k[0], k[1], k[2]))
                if lines or branches:
                    handle.write(f'{path}: lines {compress(lines)}')
                    if branches:
                        handle.write(f'; untaken branches at lines {compress(sorted({k[0] for k in branches}))}')
                    handle.write('\n')

    print('\n'.join(md))
    return 0 if summary['passed'] else 1


def compress(numbers):
    """1,2,3,7 -> '1-3,7'."""
    parts = []
    start = prev = None
    for n in numbers:
        if start is None:
            start = prev = n
        elif n == prev + 1:
            prev = n
        else:
            parts.append(f'{start}' if start == prev else f'{start}-{prev}')
            start = prev = n
    if start is not None:
        parts.append(f'{start}' if start == prev else f'{start}-{prev}')
    return ','.join(parts) or '-'


if __name__ == '__main__':
    sys.exit(main())
