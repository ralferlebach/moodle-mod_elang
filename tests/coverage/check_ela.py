#!/usr/bin/env python3
"""Check the ELA -> issue -> regression test -> CI job table (#49 DoD3).

Usage: check_ela.py <repository root> [--render]

Reads tests/coverage/ela_regressions.json and fails (exit 1) when

  * an ELA id of ELA-01..ELA-24 is missing or listed twice, or two findings
    name the same issue;
  * a test entry names a file or folder that does not exist, or path::name
    names a test method, scenario or spec title the file does not contain;
  * a CI entry workflow.yml:job names a workflow file or job that does not
    exist;
  * the table between the ela-table markers in docs/dev/coverage.md is not
    exactly the table this script renders from the JSON.

With --render it prints that table instead (to paste into the document).
Exit status: 0 consistent, 1 inconsistent, 2 usage or input error.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import json
import os
import re
import sys

START = '<!-- ela-table:start -->'
END = '<!-- ela-table:end -->'
SOURCES = {'title': 'Issue-Titel', 'fetched': 'Issue-Titel (Abruf 16.12.2026)', 'audit': 'Audit 11.12.2026',
           'confirmed': 'Issue-Titel (Re-Audit 17.12.2026)', 'repo': 'Repository',
           'derived': 'abgeleitet, zu bestätigen'}


def render(data):
    """The Markdown table of docs/dev/coverage.md section 9."""
    rows = ['| ELA | Issue | Zuordnung | Gegenstand | Regressionstests | CI-Jobs (Workflow: Job) |',
            '|---|---|---|---|---|---|']
    for item in data['findings']:
        tests = '<br>'.join(f'`{t}`' for t in item['tests'])
        ci = '<br>'.join(f'`{c}`' for c in item['ci'])
        rows.append(f'| {item["id"]} | #{item["issue"]} | {SOURCES[item["source"]]} | {item["subject"]} '
                    f'| {tests} | {ci} |')
    return '\n'.join(rows)


def jobs_of(path):
    """Job ids of a workflow file: keys indented by two spaces below 'jobs:'."""
    jobs = set()
    inside = False
    with open(path, encoding='utf-8') as handle:
        for line in handle:
            if re.match(r'^jobs:\s*$', line):
                inside = True
                continue
            if inside and re.match(r'^\S', line):
                inside = False
            match = re.match(r'^  ([A-Za-z0-9_-]+):\s*$', line)
            if inside and match:
                jobs.add(match.group(1))
    return jobs


def check(root, data):
    problems = []
    ids = [item['id'] for item in data['findings']]
    wanted = [f'ELA-{n:02d}' for n in range(1, 25)]
    for ela in wanted:
        if ids.count(ela) != 1:
            problems.append(f'{ela}: listed {ids.count(ela)} times, expected once')
    for ela in sorted(set(ids) - set(wanted)):
        problems.append(f'{ela}: not an ELA id of the audit')
    issues = [item['issue'] for item in data['findings']]
    for issue in sorted({i for i in issues if issues.count(i) > 1}):
        problems.append(f'#{issue}: named by more than one finding')
    for item in data['findings']:
        if item.get('source') not in SOURCES:
            problems.append(f'{item["id"]}: unknown mapping source {item.get("source")!r}')
        if not item.get('tests') or not item.get('ci'):
            problems.append(f'{item["id"]}: needs at least one test and one CI job')
        for test in item.get('tests', []):
            path, _, name = test.partition('::')
            full = os.path.join(root, path)
            if not os.path.exists(full):
                problems.append(f'{item["id"]}: test {path} does not exist')
            elif name:
                with open(full, encoding='utf-8') as handle:
                    if name not in handle.read():
                        problems.append(f'{item["id"]}: {path} has no test named {name}')
        for job in item.get('ci', []):
            workflow, _, jobid = job.partition(':')
            full = os.path.join(root, '.github', 'workflows', workflow)
            if not os.path.isfile(full):
                problems.append(f'{item["id"]}: workflow {workflow} does not exist')
            elif jobid not in jobs_of(full):
                problems.append(f'{item["id"]}: workflow {workflow} has no job {jobid}')
    doc = os.path.join(root, 'docs', 'dev', 'coverage.md')
    with open(doc, encoding='utf-8') as handle:
        text = handle.read()
    if START not in text or END not in text:
        problems.append('docs/dev/coverage.md: ela-table markers missing')
    else:
        table = text.split(START, 1)[1].split(END, 1)[0].strip()
        if table != render(data):
            problems.append('docs/dev/coverage.md: the ELA table differs from tests/coverage/ela_regressions.json '
                            '(regenerate it with check_ela.py --render)')
    return problems


def main(argv):
    if len(argv) not in (2, 3) or (len(argv) == 3 and argv[2] != '--render'):
        print(__doc__.strip().splitlines()[2], file=sys.stderr)
        return 2
    root = argv[1]
    try:
        with open(os.path.join(root, 'tests', 'coverage', 'ela_regressions.json'), encoding='utf-8') as handle:
            data = json.load(handle)
        if len(argv) == 3:
            print(render(data))
            return 0
        problems = check(root, data)
    except (OSError, ValueError, KeyError) as error:
        print(f'check_ela: {error}', file=sys.stderr)
        return 2
    for problem in problems:
        print(f'ELA table: {problem}')
    if not problems:
        print(f'ELA table: {len(data["findings"])} findings, every test and CI job exists, document in step')
    return 1 if problems else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
