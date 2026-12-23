#!/usr/bin/env python3
"""Decide which test runs of one commit the Coverage workflow collects (#55 AK2, AK8; Nachtrag Coveralls).

The workflow asks the GitHub API for the push runs of one commit on one
branch and hands them to this script as JSON lines (one workflow run object
per line, as `gh api --paginate --jq '.workflow_runs[]'` prints them). The
script decides — without any network access — whether the commit is ready to
be collected, which run of which workflow supplies its reports, and with
which run attempt.

Rules:
  * the SHA is a full 40-character lower-case hex commit id; the branch is a
    branch, never a tag (a manual start on a tag ref is refused);
  * only branches whose test workflows are defined below are collected;
  * a run counts only if its name AND workflow file, event (push), head
    SHA, head branch, repository and head repository all match — the API
    filter is not trusted on its own, and a run of another commit, branch or
    fork never stands in for a missing one (no silent fallback);
  * every required workflow must have finished successfully; the newest run
    (highest run number, then attempt) of a workflow is the one that counts;
  * of several automatic triggers for the same commit only the one whose run
    finished last proceeds (the others step aside, labelled "not published");
  * an automatic trigger for a commit that is no longer the head of its
    branch steps aside: an older result is never published as current.

Exit status:
  0  decision made; ready=true or ready=false with a "not published" reason
     (automatic trigger only)
  1  refused: invalid input, or a manual start whose commit is not ready —
     a manual start that publishes nothing must not look green

Writes key=value lines to --output (GITHUB_OUTPUT) and Markdown to --summary.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import argparse
import json
import re
import sys

# Workflows (display name, file) that test a push to each branch and deliver
# coverage reports. The file path is checked as well as the name: a renamed
# or look-alike workflow does not count.
REQUIRED = {
    'main': [
        ('Moodle Plugin Release CI', '.github/workflows/moodle-release.yml'),
        ('Playwright', '.github/workflows/playwright.yml'),
        ('Coverage measurement', '.github/workflows/coverage-measure.yml'),
    ],
    'development': [
        ('Moodle Plugin CI', '.github/workflows/moodle-ci.yml'),
        ('Playwright', '.github/workflows/playwright.yml'),
        ('Coverage measurement', '.github/workflows/coverage-measure.yml'),
    ],
}


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--event', required=True, help='github.event_name of the Coverage run')
    parser.add_argument('--ref-type', default='branch', help='github.ref_type (manual start only)')
    parser.add_argument('--sha', required=True)
    parser.add_argument('--branch', required=True)
    parser.add_argument('--repository', required=True)
    parser.add_argument('--runs', required=True, help='file with one workflow run JSON object per line')
    parser.add_argument('--branch-head', default='', help='current head SHA of the branch')
    parser.add_argument('--trigger-run', default='', help='id of the run that triggered (workflow_run)')
    parser.add_argument('--output', required=True)
    parser.add_argument('--selected', required=True, help='JSON file: the chosen run of each workflow')
    parser.add_argument('--summary', required=True)
    args = parser.parse_args(argv)

    manual = args.event == 'workflow_dispatch'
    summary = []
    outputs = {'ready': 'false', 'sha': '', 'branch': '', 'runs': '', 'attempts': ''}

    def finish(status, message, kind):
        if kind == 'error':
            print(f'::error::{message}')
            summary.append(f'**Refused:** {message}')
        elif kind == 'skip':
            print(f'::notice::NOT PUBLISHED: {message}')
            summary.append(f'**Not published:** {message}')
        with open(args.output, 'a', encoding='utf-8') as handle:
            for key, value in outputs.items():
                handle.write(f'{key}={value}\n')
        with open(args.summary, 'a', encoding='utf-8') as handle:
            handle.write('\n'.join(summary) + '\n')
        return status

    if manual and args.ref_type != 'branch':
        return finish(1, f'A manual start must select a branch, not a {args.ref_type or "non-branch"} ref.', 'error')
    if not re.fullmatch(r'[0-9a-f]{40}', args.sha):
        return finish(1, f'Not a full 40-character commit SHA: {args.sha!r}', 'error')
    if args.event not in ('workflow_dispatch', 'workflow_run'):
        return finish(1, f'Unexpected event {args.event!r}', 'error')
    if args.branch not in REQUIRED:
        message = (f'Branch {args.branch!r} has no coverage publication (only {", ".join(sorted(REQUIRED))}).')
        return finish(1 if manual else 0, message, 'error' if manual else 'skip')

    summary.append(f'### Coverage for `{args.sha}` ({args.branch})')
    summary.append('')
    summary.append('| Workflow | Run | Attempt | Status |')
    summary.append('|---|---|---|---|')

    candidates = {}
    ignored = 0
    try:
        with open(args.runs, encoding='utf-8') as handle:
            for line in handle:
                line = line.strip()
                if not line:
                    continue
                run = json.loads(line)
                identity = (run.get('name'), run.get('path'))
                matches = (
                    run.get('head_sha') == args.sha
                    and run.get('head_branch') == args.branch
                    and run.get('event') == 'push'
                    and (run.get('repository') or {}).get('full_name') == args.repository
                    and (run.get('head_repository') or {}).get('full_name') == args.repository
                )
                if not matches or identity not in REQUIRED[args.branch]:
                    ignored += 1
                    continue
                key = (int(run['run_number']), int(run.get('run_attempt', 1)))
                if identity not in candidates or key > candidates[identity][0]:
                    candidates[identity] = (key, run)
    except (OSError, ValueError, KeyError, TypeError) as error:
        return finish(1, f'Cannot read the workflow runs: {error}', 'error')

    ready = True
    problems = []
    finished = []
    for identity in REQUIRED[args.branch]:
        name = identity[0]
        if identity not in candidates:
            summary.append(f'| {name} | – | – | no push run for this commit and branch |')
            problems.append(f'{name}: no push run of {identity[1]} for {args.sha} on {args.branch}')
            ready = False
            continue
        run = candidates[identity][1]
        status, conclusion = run.get('status'), run.get('conclusion') or ''
        summary.append(f'| {name} | {run["id"]} | {run.get("run_attempt", 1)} | {status} {conclusion} |')
        if status != 'completed':
            problems.append(f'{name}: run {run["id"]} is {status}')
            ready = False
        elif conclusion != 'success':
            problems.append(f'{name}: run {run["id"]} finished as {conclusion!r}')
            ready = False
        finished.append(run)
    if ignored:
        summary.append('')
        summary.append(f'{ignored} run(s) of other workflows, commits, branches, events or repositories ignored.')

    if not ready:
        return finish(1 if manual else 0,
                      f'Required successful test runs missing for {args.branch} at {args.sha}: ' + '; '.join(problems),
                      'error' if manual else 'skip')

    if args.event == 'workflow_run':
        if args.trigger_run:
            last = max(finished, key=lambda r: (r.get('updated_at') or '', int(r['id'])))
            if str(last['id']) != args.trigger_run:
                return finish(0, f'run {last["id"]} finished last and collects this commit; '
                                 f'this trigger ({args.trigger_run}) steps aside.', 'skip')
        if args.branch_head and args.branch_head != args.sha:
            return finish(0, f'{args.sha} is no longer the head of {args.branch} ({args.branch_head}); '
                             'an older result is not published as current.', 'skip')
    elif args.branch_head and args.branch_head != args.sha:
        summary.append('')
        summary.append(f'Manual start for a historical commit: {args.branch} is now at `{args.branch_head}`. '
                       f'The build is attributed to `{args.sha}`.')

    outputs.update({
        'ready': 'true', 'sha': args.sha, 'branch': args.branch,
        'runs': ' '.join(f'{r["id"]}' for r in finished),
        'attempts': ' '.join(f'{r["id"]}={r.get("run_attempt", 1)}' for r in finished),
    })
    # The collector (collect.py) checks every artefact against this choice.
    with open(args.selected, 'w', encoding='utf-8') as handle:
        json.dump({str(r['id']): {'workflow': r['name'], 'path': r['path'], 'attempt': int(r.get('run_attempt', 1))}
                   for r in finished}, handle, sort_keys=True)
    summary.append('')
    summary.append('All required runs finished successfully: collecting.')
    return finish(0, '', 'ok')


if __name__ == '__main__':
    sys.exit(main())
