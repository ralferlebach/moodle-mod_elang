#!/usr/bin/env python3
"""Release gate (#51 AK1): may this exact commit be published?

    release-gate.py SPEC RUNS JOBS SHA

SPEC  required identities, one per line: <workflow path><TAB><exact job name>
      (.github/release-gate-required.tsv). Comments (#) and blank lines ignored;
      a job name starting with "!" marks a job of that workflow that is
      deliberately NOT required (e.g. the experimental Moodle main cell) - it
      exists for the completeness check in release-gate-spec-check.py and is
      ignored here.
RUNS  workflow runs for the commit, tab-separated, one per line:
      <run id> <workflow path> <workflow name> <event> <head sha> <status> <conclusion> <run attempt>
JOBS  jobs of those runs, tab-separated, one per line:
      <run id> <run attempt> <job name> <status> <conclusion>
SHA   the full 40-hex commit the release builds.

A workflow is identified by its file path, not its display name: any branch or
pull request can add a workflow called "Playwright", only the file decides
which definition ran. Only `push` runs count, because a pull_request run tests
a merge commit, not this commit. Of several push runs of one workflow on the
commit, the newest decides; of several attempts of one run (re-runs), only the
jobs of the run's current attempt count. Every required job must exist exactly
once in that attempt and be completed/success. Missing, queued, in progress,
skipped, neutral, cancelled, failed, timed out, action_required, stale and
ambiguous all refuse.

Exit 0: publish. Exit 1: refused (reasons on stdout). Exit 2: unusable input
(empty or malformed spec, malformed SHA or rows) - never a pass.
"""
import re
import sys

SHA_RE = re.compile(r"^[0-9a-f]{40}$")


def die(msg):
    print(f"release-gate: {msg}")
    sys.exit(2)


def read_rows(path, width, what):
    rows = []
    with open(path, encoding="utf-8") as handle:
        for number, line in enumerate(handle, 1):
            line = line.rstrip("\n")
            if not line.strip():
                continue
            cols = line.split("\t")
            if len(cols) != width:
                die(f"{what} line {number}: {len(cols)} columns, expected {width}")
            rows.append(cols)
    return rows


def read_spec(path):
    """Required (workflow path, job name) pairs, in file order."""
    spec = []
    with open(path, encoding="utf-8") as handle:
        for number, line in enumerate(handle, 1):
            line = line.rstrip("\n")
            if not line.strip() or line.lstrip().startswith("#"):
                continue
            cols = line.split("\t")
            if len(cols) != 2 or not cols[0].startswith(".github/workflows/") or not cols[1].strip():
                die(f"spec line {number}: expected '<.github/workflows/...><TAB><job name>'")
            if cols[1].startswith("!"):
                continue
            spec.append((cols[0], cols[1]))
    if not spec:
        die("spec lists no required job - an empty gate would pass anything")
    if len(set(spec)) != len(spec):
        die("spec lists a job twice")
    return spec


def workflow_path(value):
    # The API reports reusable or dynamic workflows as "path@ref" in some cases.
    return value.split("@", 1)[0]


def main(argv):
    if len(argv) != 5:
        die("usage: release-gate.py SPEC RUNS JOBS SHA")
    spec = read_spec(argv[1])
    runs = read_rows(argv[2], 8, "runs")
    jobs = read_rows(argv[3], 5, "jobs")
    sha = argv[4]
    if not SHA_RE.match(sha):
        die(f"'{sha}' is not a full commit SHA")

    refused = []
    for run in runs:
        if run[4] != sha:
            # The query asked for exactly this commit; a row for another one
            # means the input is not what it claims to be.
            refused.append(f"run {run[0]} belongs to {run[4]}, not {sha}")
        if not run[0].isdigit() or not run[7].isdigit():
            die(f"run row with non-numeric id/attempt: {run[0]} {run[7]}")

    required_paths = []
    for path, _ in spec:
        if path not in required_paths:
            required_paths.append(path)

    for path in required_paths:
        candidates = [r for r in runs if workflow_path(r[1]) == path and r[4] == sha]
        pushes = [r for r in candidates if r[3] == "push"]
        if not pushes:
            others = sorted({r[3] for r in candidates})
            note = f" (only {', '.join(others)} runs - they test a merge commit, not this one)" if others else ""
            refused.append(f"{path}: no push run for this commit{note}")
            continue
        run = max(pushes, key=lambda r: int(r[0]))
        run_id, _, name, _, _, status, conclusion, attempt = run
        print(f"  {path} ({name}): run {run_id} attempt {attempt}: {status}/{conclusion}")
        if status != "completed" or conclusion != "success":
            refused.append(f"{path}: newest push run {run_id} is {status}/{conclusion}")
        current = [j for j in jobs if j[0] == run_id and j[1] == attempt]
        for wanted_path, wanted in spec:
            if wanted_path != path:
                continue
            hits = [j for j in current if j[2] == wanted]
            if not hits:
                refused.append(f"{path}: job '{wanted}' missing in run {run_id} attempt {attempt}")
            elif len(hits) > 1:
                refused.append(f"{path}: job '{wanted}' appears {len(hits)} times in run {run_id} - ambiguous")
            else:
                job = hits[0]
                print(f"    {wanted}: {job[3]}/{job[4]}")
                if job[3] != "completed" or job[4] != "success":
                    refused.append(f"{path}: job '{wanted}' is {job[3]}/{job[4]}")

    if refused:
        print("REFUSED:")
        for reason in refused:
            print(f"  - {reason}")
        return 1
    print(f"OK: all {len(spec)} required jobs completed successfully on {sha}")
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
