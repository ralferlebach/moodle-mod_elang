#!/usr/bin/env bash
# Isolated fixtures for check-workflow-security.py (#51 AK3, AK-BL1/DoD-BL1,
# AK-BL2): one workflow per rule that must be refused, and the compliant
# counterpart that must pass. Exit status 1 = refused, 0 = accepted; anything
# else (2 = unreadable input, 126/127 = tool did not run) counts as a failure
# of the fixture, never as a refusal.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
checker="$here/check-workflow-security.py"
fail=0
SHA=11d5960a326750d5838078e36cf38b85af677262
expect() { # expect WANT RULE-PATTERN DESCRIPTION  (workflow on stdin)
  local want=$1 pattern=$2 what=$3 code=0
  mkdir -p "$work/case"; rm -f "$work/case/"*.yml; cat > "$work/case/w.yml"
  python3 "$checker" "$work/case" > "$work/out" 2>&1 || code=$?
  if [[ $code == "$want" ]] && { [[ $want == 0 ]] || grep -qE -- "$pattern" "$work/out"; }; then
    echo "ok   - $what (exit $code)"
  else
    echo "FAIL - $what: want exit $want${pattern:+ with /$pattern/}, got $code"; sed 's/^/       /' "$work/out"; fail=1
  fi
}

expect 0 '' "compliant workflow: pinned, read-only, env-passed data, no persisted token" <<YML
on: {push: {branches: [main]}, pull_request: {branches: [main]}}
permissions:
  contents: read
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@$SHA # v4.4.0
        with:
          persist-credentials: false
      - env:
          TITLE: \${{ github.event.pull_request.title }}
          REF: \${{ github.head_ref }}
        run: printf '%s %s %s\n' "\$TITLE" "\$REF" "\${{ matrix.php }}"
YML
expect 1 'pin: .actions/checkout@v4. is not pinned' "tag reference instead of a commit SHA" <<'YML'
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@v4
        with: {persist-credentials: false}
YML
expect 1 "lacks a '# vX.Y.Z' comment" "SHA pin without the release comment" <<YML
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@$SHA
        with: {persist-credentials: false}
YML
expect 1 'pin: .some/action@main' "branch reference" <<'YML'
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: some/action@main
YML
expect 1 'no top-level permissions block' "missing permissions block" <<'YML'
on: push
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - run: echo hi
YML
expect 1 'top-level write scope' "write scope at workflow level" <<'YML'
on: push
permissions: {contents: write}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - run: echo hi
YML
expect 1 'top-level write scope' "write-all at workflow level" <<'YML'
on: push
permissions: write-all
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - run: echo hi
YML
expect 0 '' "write scope granted to one job only" <<'YML'
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    permissions: {contents: write}
    steps:
      - run: echo hi
YML
for ctx in github.event.pull_request.title github.event.issue.body github.head_ref inputs.ref github.event.inputs.ref \
           steps.v.outputs.release needs.a.outputs.name secrets.TOKEN env.FROM_INPUT "github.event.commits[0].message"; do
  expect 1 'injection:' "untrusted/derived context '$ctx' inside run:" <<YML
on: {push: {}, workflow_dispatch: {inputs: {ref: {type: string}}}}
permissions: {contents: read}
env:
  FROM_INPUT: \${{ inputs.ref }}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - run: echo "\${{ $ctx }}"
YML
done
expect 1 'injection:' "untrusted context inside actions/github-script script:" <<YML
on: pull_request
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/github-script@$SHA # v7.0.1
        with:
          script: console.log("\${{ github.event.pull_request.title }}")
YML
expect 1 'injection:' "untrusted context hidden behind || inside run:" <<'YML'
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - run: echo "${{ matrix.x || github.event.head_commit.message }}"
YML
expect 0 '' "allow-listed contexts inside run: (matrix, needs.result, job.status, github.sha, literal env)" <<'YML'
on: push
permissions: {contents: read}
env:
  TOOL: '^4'
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - run: echo "${{ matrix.php }} ${{ needs.a.result }} ${{ job.status }} ${{ github.sha }} ${{ env.TOOL }} ${{ steps.x.outcome }} ${{ matrix.c && 'yes' || 'no' }}"
YML
expect 1 'trigger: pull_request_target' "pull_request_target" <<'YML'
on: pull_request_target
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - run: echo hi
YML
expect 1 "trigger: workflow_run checks out" "workflow_run checking out the triggering run's code" <<YML
on: {workflow_run: {workflows: [CI], types: [completed]}}
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@$SHA # v4.4.0
        with:
          ref: \${{ github.event.workflow_run.head_sha }}
          persist-credentials: false
YML
expect 1 'credentials: checkout without persist-credentials: false' "checkout leaving the token in .git/config" <<YML
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/checkout@$SHA # v4.4.0
YML
expect 1 'cache: cache used in a job holding' "cache restored into a job holding a write scope" <<YML
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    permissions: {contents: write}
    steps:
      - uses: actions/cache@$SHA # v4.3.0
        with: {path: x, key: y}
YML
expect 1 'cache: cache used in a job holding' "setup-node cache in a job holding id-token: write" <<YML
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    permissions: {contents: read, id-token: write}
    steps:
      - uses: actions/setup-node@$SHA # v4.4.0
        with: {node-version: 22, cache: npm}
YML
expect 0 '' "cache in a read-only job is allowed" <<YML
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: ubuntu-24.04
    steps:
      - uses: actions/cache@$SHA # v4.3.0
        with: {path: x, key: y}
YML
expect 1 'runner: self-hosted' "self-hosted runner" <<'YML'
on: push
permissions: {contents: read}
jobs:
  j:
    runs-on: [self-hosted, linux]
    steps:
      - run: echo hi
YML
expect 2 'unreadable YAML' "unreadable YAML is an error, not a pass" <<'YML'
on: [push
YML
mkdir -p "$work/none"; code=0; python3 "$checker" "$work/none" > /dev/null 2>&1 || code=$?
if [[ $code == 2 ]]; then echo "ok   - no workflow files is an error, not a pass (exit 2)"; else echo "FAIL - empty directory gave exit $code"; fail=1; fi

exit $fail
