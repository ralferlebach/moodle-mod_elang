#!/usr/bin/env python3
"""Which test runs the quality gate judges, and whether they are finished (#49 AK3, #51 AK1, AK-BL2-2).

The quality gate runs inside the Coverage measurement workflow, on the same
event and commit as the test workflows whose reports it merges: a push to
main or development, or a pull request into one of them (the exact merge
candidate). It asks the GitHub API for the runs of the commit and hands them
to this script as JSON lines (one workflow run object per line). Without any
network access the script decides:

  wait   a required run has not finished yet (the job polls again)
  fail   a required run is missing for good or finished other than success
  ready  every required run finished successfully; the chosen run of each
         workflow is written to --selected for collect.py

A run counts only if its workflow file AND display name, event, head SHA,
head branch, repository and head repository all match; the newest run
(highest run number, then attempt) of a workflow is the one that counts. The
gate's own run (Coverage measurement) is not looked up: it is added by id.

Exit status: 0 decision written (wait or ready); 1 fail or invalid input.
Writes key=value lines (state, runs, reason) to --output.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import argparse
import json
import re
import sys

OWN = ('Coverage measurement', '.github/workflows/coverage-measure.yml')

# The test workflows whose reports the gate merges, by base branch.
REQUIRED = {
    'main': [
        ('Moodle Plugin Release CI', '.github/workflows/moodle-release.yml'),
        ('Playwright', '.github/workflows/playwright.yml'),
    ],
    'development': [
        ('Moodle Plugin CI', '.github/workflows/moodle-ci.yml'),
        ('Playwright', '.github/workflows/playwright.yml'),
    ],
}


def decide(args, runs):
    """(state, reason, chosen runs)."""
    if args.event not in ('push', 'pull_request'):
        return 'fail', f'unexpected event {args.event!r}', []
    if args.base not in REQUIRED:
        return 'fail', f'no quality gate is defined for {args.base!r}', []
    for name, value in (('head SHA', args.head_sha), ('own run', args.own_run)):
        if not value or not re.fullmatch(r'[0-9a-f]{40}' if name == 'head SHA' else r'[0-9]+', value):
            return 'fail', f'invalid {name}: {value!r}', []
    candidates = {}
    for run in runs:
        identity = (run.get('name'), (run.get('path') or '').split('@')[0])
        if identity not in REQUIRED[args.base]:
            continue
        if not (run.get('event') == args.event and run.get('head_sha') == args.head_sha
                and run.get('head_branch') == args.head_branch
                and (run.get('repository') or {}).get('full_name') == args.repository
                and (run.get('head_repository') or {}).get('full_name') == args.head_repository):
            continue
        key = (int(run['run_number']), int(run.get('run_attempt', 1)))
        if identity not in candidates or key > candidates[identity][0]:
            candidates[identity] = (key, run)
    chosen = []
    waiting = []
    for identity in REQUIRED[args.base]:
        if identity not in candidates:
            waiting.append(f'{identity[0]}: no run yet')
            continue
        run = candidates[identity][1]
        if run.get('status') != 'completed':
            waiting.append(f'{identity[0]}: run {run["id"]} {run.get("status")}')
            continue
        if run.get('conclusion') != 'success':
            return 'fail', f'{identity[0]}: run {run["id"]} finished as {run.get("conclusion")!r}', []
        chosen.append(run)
    if waiting:
        return 'wait', '; '.join(waiting), []
    return 'ready', 'all required runs finished successfully', chosen


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--event', required=True)
    parser.add_argument('--base', required=True, help='pushed branch, or base branch of the pull request')
    parser.add_argument('--head-sha', required=True, help='head SHA as the runs API reports it')
    parser.add_argument('--head-branch', required=True)
    parser.add_argument('--repository', required=True)
    parser.add_argument('--head-repository', required=True)
    parser.add_argument('--own-run', required=True)
    parser.add_argument('--own-attempt', default='1')
    parser.add_argument('--runs', required=True)
    parser.add_argument('--output', required=True)
    parser.add_argument('--selected', required=True)
    args = parser.parse_args(argv)
    try:
        with open(args.runs, encoding='utf-8') as handle:
            runs = [json.loads(line) for line in handle if line.strip()]
        state, reason, chosen = decide(args, runs)
    except (OSError, ValueError, KeyError, TypeError) as error:
        state, reason, chosen = 'fail', f'cannot read the workflow runs: {error}', []
    selected = {str(r['id']): {'workflow': r['name'], 'path': r['path'].split('@')[0],
                               'attempt': int(r.get('run_attempt', 1))} for r in chosen}
    if state == 'ready':
        selected[args.own_run] = {'workflow': OWN[0], 'path': OWN[1], 'attempt': int(args.own_attempt)}
        with open(args.selected, 'w', encoding='utf-8') as handle:
            json.dump(selected, handle, sort_keys=True)
    with open(args.output, 'a', encoding='utf-8') as handle:
        handle.write(f'state={state}\nruns={" ".join(sorted(selected))}\nreason={reason}\n')
    print(f'{state}: {reason}')
    return 1 if state == 'fail' else 0


if __name__ == '__main__':
    sys.exit(main())
