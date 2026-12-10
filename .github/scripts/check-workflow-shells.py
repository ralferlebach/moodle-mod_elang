#!/usr/bin/env python3
"""Fail when a workflow step pipes a command into tee without pipefail.

GitHub runs a `run:` step with `bash -e {0}` unless the step, its job or the
workflow says `shell: bash`; only then is it `bash --noprofile --norc -eo
pipefail {0}`. Without pipefail, `check 2>&1 | tee log` reports the exit status
of tee: a failing check turns into a green step. Eight steps did this before
2026120804, among them the release-gate and load-input fixtures, the V1
upgrade and migration and the release ZIP checksum (#50/#54: no tool error may
count as PASS).

Only pipelines ending in tee are checked: there the left-hand command is the
one whose result matters. Data pipelines (`| wc -l`, `| head`, `| grep` in an
`if`) have their own, deliberate exit semantics. A step is accepted when its
effective shell is bash (step, job or workflow defaults; GitHub then runs
`bash -eo pipefail`) or when its script sets pipefail itself.

Usage: check-workflow-shells.py [workflow-dir]   (default .github/workflows)
"""
import pathlib
import re
import sys

import yaml

TEE = re.compile(r"(?<![|])\|\s*tee\b[^|]*$", re.M)


def effective_shell(workflow, job, step):
    for scope in (step, (job.get("defaults") or {}).get("run", {}), (workflow.get("defaults") or {}).get("run", {})):
        if scope and scope.get("shell"):
            return scope["shell"]
    return None


def violations(path):
    workflow = yaml.safe_load(path.read_text()) or {}
    for jobname, job in (workflow.get("jobs") or {}).items():
        for index, step in enumerate(job.get("steps") or []):
            script = step.get("run")
            if not isinstance(script, str):
                continue
            # Drop quoted strings and comments so a literal "|" is not a pipe.
            code = re.sub(r"'[^']*'|\"[^\"]*\"|#.*", "", script)
            if not TEE.search(code):
                continue
            shell = effective_shell(workflow, job, step)
            if shell == "bash" or "pipefail" in script:
                continue
            name = step.get("name") or f"step {index + 1}"
            yield f"{path}: job '{jobname}', step '{name}': pipe into tee without pipefail (shell: {shell or 'default bash -e'})"


def main():
    root = pathlib.Path(sys.argv[1] if len(sys.argv) > 1 else ".github/workflows")
    files = sorted([*root.glob("*.yml"), *root.glob("*.yaml")])
    if not files:
        print(f"::error::no workflow files under {root}")
        return 2
    found = [v for f in files for v in violations(f)]
    for v in found:
        print(f"::error::{v}")
    print(f"{len(files)} workflow file(s), {len(found)} step(s) piping into tee without pipefail")
    return 1 if found else 0


if __name__ == "__main__":
    sys.exit(main())
