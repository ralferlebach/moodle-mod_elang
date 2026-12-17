#!/usr/bin/env python3
"""The base commit of the diff gate, verifiable or refused (#49 AK3).

Usage: diff_base.py --event EVENT --ref-name BRANCH [--pr-base SHA] [--before SHA] [--root CHECKOUT]

Prints the base commit on stdout, or nothing where none is required:

  pull_request   the base commit of the pull request; it must be a full SHA
                 that exists in the checkout (fetch-depth 0)
  push           the commit the branch pointed to before the push
                 (github.event.before); a full SHA, not all zeros, present
                 in the checkout

For pushes to main or development and for every pull request the base is
required: when it is missing, all zeros (a new branch), malformed or not in
the checkout (history rewritten), the script fails, so the diff gate cannot
pass for want of something to compare with. Only a push to any other branch
may go without one; it prints nothing and says so on stderr.

Exit status: 0 base printed (or not required); 1 required base missing.

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import argparse
import re
import subprocess
import sys

REQUIRED = ('main', 'development')


def resolvable(root, sha):
    """Whether sha is a full commit SHA present in the checkout."""
    if not re.fullmatch(r'[0-9a-f]{40}', sha or '') or set(sha) == {'0'}:
        return False
    done = subprocess.run(['git', '-C', root, 'cat-file', '-e', f'{sha}^{{commit}}'],
                          capture_output=True, check=False)
    return done.returncode == 0


def main(argv=None):
    parser = argparse.ArgumentParser(description=__doc__.split('\n')[0])
    parser.add_argument('--event', required=True)
    parser.add_argument('--ref-name', required=True)
    parser.add_argument('--pr-base', default='')
    parser.add_argument('--before', default='')
    parser.add_argument('--root', default='.')
    args = parser.parse_args(argv)
    if args.event == 'pull_request':
        candidate, required, what = args.pr_base, True, 'the base commit of the pull request'
    elif args.event == 'push':
        candidate, required, what = args.before, args.ref_name in REQUIRED, f'the commit before the push to {args.ref_name}'
    else:
        print(f'diff base: unexpected event {args.event!r}', file=sys.stderr)
        return 1
    if resolvable(args.root, candidate):
        print(candidate)
        return 0
    if required:
        print(f'diff base: {what} ({candidate or "none"}) is missing or not in the checkout; '
              'the diff gate cannot judge, so it does not pass', file=sys.stderr)
        return 1
    print(f'diff base: none for a push to {args.ref_name} ({candidate or "none"}); '
          'scopes and critical modules still apply', file=sys.stderr)
    return 0


if __name__ == '__main__':
    sys.exit(main())
