#!/usr/bin/env python3
"""Self-check of the release gate spec (#51 AK1).

    release-gate-spec-check.py [SPEC] [REPO-ROOT]

Every line of .github/release-gate-required.tsv must name a job that the
workflow file on this commit really produces for a push run - with its matrix
expanded and, for a reusable workflow, the "<caller> / <callee>" display name
GitHub gives it. A spec that names a job no workflow produces would make every
release fail (fail closed, but useless); one that names a job a pull request
could rename silently stops covering it. Both are caught here, before a
release, on every push.

It also requires that each referenced workflow runs on `push` to main, since
the gate only accepts push runs, and on `pull_request` into main, since the
same names are the required status checks of the main ruleset: a check that
only a push produces never appears on a pull request's merge candidate and
would block every merge (AK-BL2-2). And that the spec is COMPLETE for every
workflow it names: each job that workflow produces is either listed as
required or explicitly excluded with a "!<job name>" line. A matrix cell or
job added later without a decision is therefore a failure here, not a job the
release silently does not wait for.

Expressions understood in names and `with:`: ${{ matrix.a.b }},
${{ inputs.x }}, and `<expr> || '<literal>'`. Anything else is an error, not a
guess. Exit 0 ok, 1 mismatch, 2 unusable input.
"""
import itertools
import pathlib
import re
import sys

import yaml

EXPR = re.compile(r"\$\{\{\s*(.*?)\s*\}\}")


class Unknown:
    """An input whose expression this checker cannot evaluate (e.g. a comparison)."""

    def __init__(self, expr):
        self.expr = expr


def lookup(context, dotted):
    value = context
    for part in dotted.split("."):
        if not isinstance(value, dict) or part not in value:
            return None
        value = value[part]
    return value


def evaluate(expr, context):
    for alternative in [a.strip() for a in expr.split("||")]:
        if re.fullmatch(r"'[^']*'", alternative):
            value = alternative[1:-1]
        elif re.fullmatch(r"(matrix|inputs)(\.[A-Za-z0-9_-]+)+", alternative):
            value = lookup(context, alternative)
            if isinstance(value, Unknown):
                raise ValueError(f"name depends on unsupported expression '{value.expr}'")
        else:
            raise ValueError(f"unsupported expression '{expr}'")
        if value not in (None, "", False):
            return str(value).lower() if isinstance(value, bool) else str(value)
    return ""


def render(template, context):
    return EXPR.sub(lambda m: evaluate(m.group(1), context), str(template))


def matrix_rows(job):
    matrix = (job.get("strategy") or {}).get("matrix")
    if matrix is None:
        return [{}]
    if isinstance(matrix, str):
        raise ValueError("matrix given as an expression")
    axes = {k: v for k, v in matrix.items() if k not in ("include", "exclude")}
    rows = [dict(zip(axes, combo)) for combo in itertools.product(*axes.values())] if axes else []
    for exclude in matrix.get("exclude") or []:
        rows = [r for r in rows if any(r.get(k) != v for k, v in exclude.items())]
    for include in matrix.get("include") or []:
        rows.append(dict(include))
    return rows or [{}]


def runs_on_push_to_main(workflow):
    on = workflow.get("on", workflow.get(True))
    if isinstance(on, str):
        return on == "push"
    if isinstance(on, list):
        return "push" in on
    if not isinstance(on, dict) or "push" not in on:
        return False
    push = on["push"] or {}
    if "branches" in push:
        return "main" in push["branches"]
    if "branches-ignore" in push:
        return "main" not in push["branches-ignore"]
    return "tags" not in push


def runs_on_pull_request_to_main(workflow):
    on = workflow.get("on", workflow.get(True))
    if isinstance(on, str):
        return on == "pull_request"
    if isinstance(on, list):
        return "pull_request" in on
    if not isinstance(on, dict) or "pull_request" not in on:
        return False
    pull = on["pull_request"] or {}
    if "branches" in pull:
        return "main" in pull["branches"]
    if "branches-ignore" in pull:
        return "main" not in pull["branches-ignore"]
    return True


def job_names(root, path, inputs=None):
    workflow = yaml.safe_load((root / path).read_text(encoding="utf-8")) or {}
    names = set()
    for key, job in (workflow.get("jobs") or {}).items():
        for row in matrix_rows(job):
            context = {"matrix": row, "inputs": inputs or {}}
            display = render(job.get("name", key), context)
            uses = job.get("uses")
            if isinstance(uses, str) and uses.startswith("./"):
                callee_inputs = {}
                for name, value in (job.get("with") or {}).items():
                    try:
                        callee_inputs[name] = render(value, context)
                    except ValueError:
                        callee_inputs[name] = Unknown(str(value))
                for inner in job_names(root, uses[2:], callee_inputs)[0]:
                    names.add(f"{display} / {inner}")
            else:
                names.add(display)
    return names, workflow


def main(argv):
    root = pathlib.Path(argv[2] if len(argv) > 2 else ".")
    spec_path = pathlib.Path(argv[1] if len(argv) > 1 else root / ".github/release-gate-required.tsv")
    spec = []
    excluded = []
    for line in spec_path.read_text(encoding="utf-8").splitlines():
        if line.strip() and not line.lstrip().startswith("#"):
            cols = line.split("\t")
            if len(cols) != 2:
                print(f"malformed spec line: {line!r}")
                return 2
            if cols[1].startswith("!"):
                excluded.append((cols[0], cols[1][1:]))
            else:
                spec.append(tuple(cols))
    if not spec:
        print("empty spec")
        return 2
    rc = 0
    cache = {}
    for path, job in spec:
        if path not in cache:
            if not (root / path).is_file():
                print(f"FAIL {path}: workflow file does not exist")
                rc = 1
                cache[path] = (set(), {})
                continue
            try:
                cache[path] = job_names(root, path)
            except (ValueError, OSError, yaml.YAMLError) as error:
                print(f"FAIL {path}: cannot expand job names: {error}")
                return 2
            if not runs_on_push_to_main(cache[path][1]):
                print(f"FAIL {path}: does not run on push to main, but the gate only accepts push runs")
                rc = 1
            if not runs_on_pull_request_to_main(cache[path][1]):
                print(f"FAIL {path}: does not run on pull requests into main, but its jobs are required "
                      "status checks of the main ruleset")
                rc = 1
        if job in cache[path][0]:
            print(f"ok   {path}: {job}")
        else:
            print(f"FAIL {path}: no job named '{job}' (defined: {sorted(cache[path][0])})")
            rc = 1
    for path, job in excluded:
        if path not in cache or job not in cache[path][0]:
            print(f"FAIL {path}: excluded job '{job}' does not exist (stale exclusion)")
            rc = 1
        else:
            print(f"ok   {path}: {job} (explicitly not required)")
    for path, (names, _) in cache.items():
        decided = {j for p, j in spec if p == path} | {j for p, j in excluded if p == path}
        for name in sorted(names - decided):
            print(f"FAIL {path}: job '{name}' is neither required nor excluded - decide and list it")
            rc = 1
    print(f"{len(spec)} required job(s), {len(excluded)} excluded, checked for existence and completeness")
    return rc


if __name__ == "__main__":
    sys.exit(main(sys.argv))
