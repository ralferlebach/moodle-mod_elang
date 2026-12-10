#!/usr/bin/env python3
"""Workflow security policy check (#51 AK3, AK-BL1, AK-BL2; docs/dev/ci-security-policy.md).

    check-workflow-security.py [--inventory] [workflow-dir | workflow files...]

Rules, each with an isolated negative fixture in test-workflow-security.sh:

  pin          every remote `uses:` is pinned to a full 40-hex commit SHA and
               carries a "# vX.Y.Z" comment naming the release it stands for
               (local ./ workflows and docker://...@sha256: digests excepted).
  permissions  the workflow declares top-level `permissions:` and grants no
               write scope there; writes are granted per job only.
  injection    untrusted or derived data never reaches a shell or script
               source: inside `run:` (and actions/github-script `script:`)
               only allow-listed contexts may appear in ${{ }}: matrix.*,
               needs.<job>.result, job.status, steps.<id>.outcome|conclusion,
               runner.*, a fixed set of github.* identifiers and env.<NAME> for
               literal workflow-level env. github.event.*, github.head_ref,
               inputs.*, steps.*.outputs.*, needs.*.outputs.*, secrets.* and
               everything else must be passed through `env:` and used as "$VAR".
  trigger      no pull_request_target. A workflow_run workflow must not check
               out the triggering run's code (github.event.workflow_run.*).
  credentials  actions/checkout sets persist-credentials: false, so the token
               is not left in .git/config for later steps (npm scripts, tests).
  cache        no actions/cache and no setup-* `cache:` in a job that holds a
               write scope or id-token: a poisoned cache must not reach a
               privileged job.
  runner       GitHub-hosted runners only (no self-hosted).

--inventory prints, per workflow and job, the triggers, effective permissions,
secrets used and every ${{ }} reaching a sink (run/script/with) - the
inventory in docs/dev/workflow-inventory.md is generated from it.

Exit 0 clean, 1 violations, 2 no workflow found / unreadable YAML.
"""
import pathlib
import re
import sys

import yaml

EXPR = re.compile(r"\$\{\{(.*?)\}\}", re.S)
REF = re.compile(r"(?<![\w.'\"])([A-Za-z_][\w-]*(?:\.[\w*-]+|\[[^\]]*\])+)")
SHA_PIN = re.compile(r"^[\w.-]+/[\w.-]+(?:/[\w./-]+)?@[0-9a-f]{40}$")
GITHUB_OK = {
    "github.sha", "github.repository", "github.repository_owner", "github.run_id",
    "github.run_number", "github.run_attempt", "github.workspace", "github.server_url",
    "github.api_url", "github.event_name", "github.job", "github.action_path", "github.workflow",
}
WRITE_SCOPES = {"write"}


def triggers(workflow):
    on = workflow.get("on", workflow.get(True))
    if isinstance(on, str):
        return {on: None}
    if isinstance(on, list):
        return {t: None for t in on}
    return dict(on or {})


def scopes(perms):
    """Normalise a permissions value to {scope: level}; '*' for read-all/write-all."""
    if perms is None:
        return None
    if isinstance(perms, str):
        return {"*": perms.split("-")[0]}
    return {k: str(v) for k, v in perms.items()}


def privileged(perms):
    return bool(perms) and any(v in WRITE_SCOPES for v in perms.values())


def literal_env(workflow):
    return {k for k, v in (workflow.get("env") or {}).items() if "${{" not in str(v)}


def allowed(ref, envs):
    if ref.startswith("matrix.") or ref.startswith("runner."):
        return True
    if ref == "job.status" or ref in GITHUB_OK:
        return True
    if re.fullmatch(r"needs\.[\w-]+\.result", ref):
        return True
    if re.fullmatch(r"steps\.[\w-]+\.(outcome|conclusion)", ref):
        return True
    match = re.fullmatch(r"env\.(\w+)", ref)
    return bool(match and match.group(1) in envs)


def expressions(text):
    for body in EXPR.findall(text or ""):
        stripped = re.sub(r"'[^']*'", "''", body)
        yield body.strip(), [r for r in REF.findall(stripped)]


def check(path, inventory=None):
    raw = path.read_text(encoding="utf-8")
    try:
        workflow = yaml.safe_load(raw) or {}
    except yaml.YAMLError as error:
        yield f"{path}: unreadable YAML: {error}"
        return
    envs = literal_env(workflow)
    on = triggers(workflow)
    top = scopes(workflow.get("permissions"))

    # pin: read the raw lines, because the version comment is not in the YAML data.
    for number, line in enumerate(raw.splitlines(), 1):
        match = re.match(r"^\s*(?:-\s*)?uses:\s*([^\s#]+)\s*(#.*)?$", line)
        if not match:
            continue
        target, comment = match.group(1).strip("'\""), match.group(2) or ""
        if target.startswith("./") or re.fullmatch(r"docker://[^@]+@sha256:[0-9a-f]{64}", target):
            continue
        if not SHA_PIN.match(target):
            yield f"{path}:{number}: pin: '{target}' is not pinned to a full commit SHA"
        elif not re.search(r"#\s*v?\d+(\.\d+)*", comment):
            yield f"{path}:{number}: pin: '{target}' lacks a '# vX.Y.Z' comment naming the release"

    if top is None:
        yield f"{path}: permissions: no top-level permissions block (default token scope applies)"
    elif privileged(top):
        yield f"{path}: permissions: top-level write scope {top} - grant writes per job"

    if "pull_request_target" in on:
        yield f"{path}: trigger: pull_request_target runs untrusted code with a privileged token"

    for name, job in (workflow.get("jobs") or {}).items():
        perms = scopes(job.get("permissions"))
        effective = perms if perms is not None else (top or {})
        runs_on = job.get("runs-on")
        labels = runs_on if isinstance(runs_on, list) else [runs_on]
        if any(isinstance(lbl, str) and "self-hosted" in lbl for lbl in labels):
            yield f"{path}: job '{name}': runner: self-hosted runner"
        holds_write = privileged(effective) or effective.get("id-token") == "write"
        sinks = []
        for index, step in enumerate(job.get("steps") or []):
            label = step.get("name") or step.get("uses") or f"step {index + 1}"
            uses = str(step.get("uses") or "")
            with_ = step.get("with") or {}
            if "run" in step:
                sinks.append((label, "run", str(step["run"])))
            if uses.startswith("actions/github-script@") and "script" in with_:
                sinks.append((label, "script", str(with_["script"])))
            if uses.startswith("actions/checkout@"):
                if str(with_.get("persist-credentials", "true")).lower() != "false":
                    yield f"{path}: job '{name}', step '{label}': credentials: checkout without persist-credentials: false"
                if "workflow_run" in on and "github.event.workflow_run" in str(with_.get("ref", "")) + str(with_.get("repository", "")):
                    yield f"{path}: job '{name}', step '{label}': trigger: workflow_run checks out the triggering run's code"
            if holds_write and (uses.startswith("actions/cache@") or (uses.startswith("actions/setup-") and "cache" in with_)):
                yield f"{path}: job '{name}', step '{label}': cache: cache used in a job holding {effective}"
            if inventory is not None:
                for key, value in with_.items():
                    for body, _ in expressions(str(value)):
                        inventory.append((path.name, name, label, f"with.{key}", body))
                for key, value in (step.get("env") or {}).items():
                    for body, _ in expressions(str(value)):
                        inventory.append((path.name, name, label, f"env.{key}", body))
        for label, kind, text in sinks:
            for body, refs in expressions(text):
                if inventory is not None:
                    inventory.append((path.name, name, label, kind, body))
                bad = [r for r in refs if not allowed(r, envs)]
                if bad:
                    yield (f"{path}: job '{name}', step '{label}': injection: ${{{{ {body} }}}} in {kind}: "
                           f"pass {', '.join(sorted(set(bad)))} through env:")


def main(argv):
    args = [a for a in argv[1:] if a != "--inventory"]
    want_inventory = "--inventory" in argv
    targets = [pathlib.Path(a) for a in args] or [pathlib.Path(".github/workflows")]
    files = []
    for target in targets:
        files += sorted([*target.glob("*.yml"), *target.glob("*.yaml")]) if target.is_dir() else [target]
    if not files:
        print("::error::no workflow files found")
        return 2
    inventory = [] if want_inventory else None
    found = [v for f in files for v in check(f, inventory)]
    if want_inventory:
        for row in inventory:
            print("\t".join(row))
        return 0
    for violation in found:
        print(f"::error::{violation}")
    print(f"{len(files)} workflow file(s), {len(found)} violation(s)")
    if any("unreadable YAML" in v for v in found):
        return 2
    return 1 if found else 0


if __name__ == "__main__":
    sys.exit(main(sys.argv))
