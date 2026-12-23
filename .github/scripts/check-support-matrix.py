#!/usr/bin/env python3
"""Fail when what mod_elang declares and what CI proves drift apart (#50, #31).

The support contract lives in .github/support-matrix.json: the Moodle releases
the plugin supports, the official PHP and database bounds of each (from the
Moodle release notes) and the database families the plugin declares. This
check compares it with

  * version.php            requires, supported, maturity;
  * README.md              the "Requirements" section names every release,
                           the PHP range and every database family;
  * the PHPUnit matrices   every declared release with its lowest AND highest
                           PHP and with every declared database family; no
                           cell outside the official PHP bounds or below the
                           official database minimum; no undeclared release;
  * the Behat matrices     every declared release;
  * Playwright and the     the lowest and the highest declared release;
    release-ZIP install/
    backup/restore job
  * the V1 migration       only declared releases selectable, the lowest
                           declared one by default;
  * the gates              ci-complete waits for every blocking job.

A declared combination that no job executes is a claim, not a result: the
check refuses it, and it refuses a matrix cell that was dropped silently just
the same. Negative fixtures: .github/scripts/test-support-matrix.sh.

Usage: check-support-matrix.py [--root DIR] [--contract FILE]
Exit 0 when everything agrees, 1 with one line per finding otherwise, 2 when an
input cannot be read (a tool error is never a pass).
"""
import argparse
import json
import pathlib
import re
import sys

try:
    import yaml
except ImportError:  # pragma: no cover - reported, never silently passed.
    print("check-support-matrix: PyYAML is not installed", file=sys.stderr)
    sys.exit(2)

IMAGE_FAMILY = {"postgres": "pgsql", "mariadb": "mariadb", "mysql": "mysql"}


class InputError(Exception):
    """An input file is missing or unreadable."""


def version_tuple(text):
    parts = re.findall(r"\d+", str(text))
    if not parts:
        raise ValueError(f"no version number in {text!r}")
    nums = [int(p) for p in parts[:3]]
    return tuple(nums + [0] * (3 - len(nums)))


def image_version(image):
    """'postgres:17' -> ('pgsql', (17, 0, 0)); None when not a literal image."""
    if not isinstance(image, str) or ":" not in image or "${{" in image:
        return None, None
    name, tag = image.rsplit(":", 1)
    family = IMAGE_FAMILY.get(name.split("/")[-1])
    try:
        return family, version_tuple(tag)
    except ValueError:
        return family, None


def load_yaml(path):
    try:
        return yaml.safe_load(path.read_text()) or {}
    except (OSError, yaml.YAMLError) as error:
        raise InputError(f"{path}: {error}") from error


def matrix_cells(workflow, job, path):
    jobs = workflow.get("jobs") or {}
    if job not in jobs:
        raise InputError(f"{path}: job '{job}' not found")
    strategy = jobs[job].get("strategy") or {}
    matrix = strategy.get("matrix") or {}
    cells = matrix.get("include")
    if not isinstance(cells, list) or not cells:
        raise InputError(f"{path}: job '{job}' has no matrix include list")
    return jobs[job], cells


def parse_version_php(path):
    try:
        text = path.read_text()
    except OSError as error:
        raise InputError(f"{path}: {error}") from error
    requires = re.search(r"^\$plugin->requires\s*=\s*(\d+)\s*;", text, re.M)
    supported = re.search(r"^\$plugin->supported\s*=\s*\[\s*(\d+)\s*,\s*(\d+)\s*\]\s*;", text, re.M)
    maturity = re.search(r"^\$plugin->maturity\s*=\s*(MATURITY_[A-Z]+)\s*;", text, re.M)
    return (
        int(requires.group(1)) if requires else None,
        [int(supported.group(1)), int(supported.group(2))] if supported else None,
        maturity.group(1) if maturity else None,
    )


def readme_requirements(path):
    try:
        text = path.read_text()
    except OSError as error:
        raise InputError(f"{path}: {error}") from error
    match = re.search(r"^Requirements\n-+\n(.*?)(?=^\S[^\n]*\n-{3,}\n)", text, re.M | re.S)
    return match.group(1) if match else None


def check(root, contract):
    findings = []
    releases = contract["releases"]
    plugin = contract["plugin"]
    families = contract["declared"]["db_families"]
    experimental = set(contract["declared"].get("experimental_branches", []))
    checks = contract["checks"]
    lo, hi = plugin["supported"]
    declared = sorted((k for k, r in releases.items() if lo <= r["short"] <= hi), key=lambda k: releases[k]["short"])
    lowest, highest = declared[0], declared[-1]
    wf_dir = root / ".github" / "workflows"
    workflows = {}

    def workflow(name):
        if name not in workflows:
            workflows[name] = load_yaml(wf_dir / name)
        return workflows[name]

    # The declared range must be exactly the releases the contract knows.
    if releases[lowest]["short"] != lo or releases[highest]["short"] != hi:
        findings.append(f"contract: supported {plugin['supported']} names a release without official requirements")

    # version.php
    requires, supported, maturity = parse_version_php(root / "version.php")
    if requires != plugin["requires"]:
        findings.append(f"version.php: requires = {requires}, contract says {plugin['requires']}")
    if supported != plugin["supported"]:
        findings.append(f"version.php: supported = {supported}, contract says {plugin['supported']}")
    if maturity != plugin["maturity"]:
        findings.append(f"version.php: maturity = {maturity}, contract says {plugin['maturity']}")

    # README
    section = readme_requirements(root / checks["readme"])
    if section is None:
        findings.append("README.md: no 'Requirements' section")
    else:
        php_lo = min((releases[k]["php"][0] for k in declared), key=version_tuple)
        php_hi = max((releases[k]["php"][1] for k in declared), key=version_tuple)
        wanted = [f"Moodle {releases[k]['label']}" for k in (lowest, highest)]
        wanted += [releases[k]["label"] for k in declared]
        wanted += [f"PHP {php_lo}", php_hi, f"supported = [{lo}, {hi}]"]
        wanted += [{"pgsql": "PostgreSQL", "mariadb": "MariaDB", "mysql": "MySQL"}[f] for f in families]
        for word in wanted:
            if word not in section:
                findings.append(f"README.md: the Requirements section does not mention '{word}'")

    def cell_db(cell, spec):
        """(engine, image) of a cell: db.engine/db.image or the spec's fixed engine and image key."""
        db = cell.get("db") if isinstance(cell.get("db"), dict) else {}
        engine = db.get("engine", spec.get("engine"))
        image = db.get("image") if "image" in db else cell.get(spec.get("image_key", "dbimage"))
        return engine, image

    def check_cell(where, cell, branch, spec, need_php=True):
        release = releases[branch]
        php = cell.get("php")
        if need_php:
            if php is None:
                findings.append(f"{where}: cell {branch} has no PHP version")
            elif not version_tuple(release["php"][0]) <= version_tuple(php) <= version_tuple(release["php"][1]):
                findings.append(f"{where}: {branch} with PHP {php} is outside the official {release['php'][0]}–{release['php'][1]}")
        engine, image = cell_db(cell, spec)
        family, version = image_version(image)
        if engine not in release["db"]:
            findings.append(f"{where}: {branch} uses database engine {engine!r}, which is not declared")
            return
        if family is None or version is None:
            findings.append(f"{where}: {branch}/{engine} has no literal database image (got {image!r})")
            return
        if family != engine:
            findings.append(f"{where}: {branch} claims {engine} but runs image {image}")
        elif version < version_tuple(release["db"][engine]):
            findings.append(f"{where}: {branch} runs {image}, below the official minimum {engine} {release['db'][engine]}")

    def services_use_cell_image(where, jobdef, spec):
        """Every database service must take its image from the cell, or the cell's image is fiction."""
        ref = spec.get("image_ref")
        if ref is None:
            return
        for name, service in (jobdef.get("services") or {}).items():
            image = str((service or {}).get("image", ""))
            if ref not in image:
                findings.append(f"{where}: service '{name}' does not take its image from {ref} (image: {image})")

    def branches_of(where, cells, spec):
        result = {}
        for cell in cells:
            branch = cell.get(spec["branch_key"])
            if branch in experimental:
                findings.append(f"{where}: experimental branch {branch} sits in a blocking matrix")
                continue
            if branch not in declared:
                findings.append(f"{where}: {branch} is in the matrix but not declared in version.php")
                continue
            result.setdefault(branch, []).append(cell)
        return result

    informational = set(contract["declared"].get("informational_steps", []))

    def blocking(where, jobdef):
        """A blocking matrix job must fail when one cell fails - also a 5.3 cell.

        A job-level continue-on-error (true, or an expression such as
        `matrix.moodle == 'MOODLE_503_STABLE'`) turns a red cell into a green
        job for `needs:`, and a step-level one does the same for the test run
        itself. Only the steps the contract names as informational may carry it.
        """
        flag = jobdef.get("continue-on-error")
        if flag not in (None, False, "false"):
            findings.append(f"{where}: continue-on-error ({flag!r}) makes a failing cell non-blocking")
        for step in jobdef.get("steps") or []:
            flag = step.get("continue-on-error")
            if flag not in (None, False, "false") and step.get("name") not in informational:
                findings.append(f"{where}: step '{step.get('name')}' has continue-on-error ({flag!r}); a failure there would not block")

    # PHPUnit: every release, its PHP bounds, every database family.
    for spec in checks["phpunit"]:
        where = f"{spec['workflow']}/{spec['job']}"
        jobdef, cells = matrix_cells(workflow(spec["workflow"]), spec["job"], spec["workflow"])
        blocking(where, jobdef)
        services_use_cell_image(where, jobdef, spec)
        bybranch = branches_of(where, cells, spec)
        for branch in declared:
            got = bybranch.get(branch, [])
            if not got:
                findings.append(f"{where}: declared release {branch} is not tested")
                continue
            for cell in got:
                check_cell(where, cell, branch, spec)
            phps = {str(c.get("php")) for c in got}
            for bound in releases[branch]["php"]:
                if bound not in phps:
                    findings.append(f"{where}: {branch} is not executed with PHP {bound} (official bound)")
            engines = {cell_db(c, spec)[0] for c in got}
            for family in families:
                if family not in engines:
                    findings.append(f"{where}: {branch} is not executed on {family}")

    # Behat: every release.
    for spec in checks["behat"]:
        where = f"{spec['workflow']}/{spec['job']} (Behat)"
        jobdef, cells = matrix_cells(workflow(spec["workflow"]), spec["job"], spec["workflow"])
        blocking(where, jobdef)
        services_use_cell_image(where, jobdef, spec)
        bybranch = branches_of(where, cells, spec)
        for branch in declared:
            if branch not in bybranch:
                findings.append(f"{where}: declared release {branch} has no browser (Behat) run")
            for cell in bybranch.get(branch, []):
                check_cell(where, cell, branch, spec)

    # Playwright and the release ZIP: both ends of the range.
    for group in ("browser_endpoints", "zip_install_restore_endpoints"):
        for spec in checks[group]:
            where = f"{spec['workflow']}/{spec['job']}"
            jobdef, cells = matrix_cells(workflow(spec["workflow"]), spec["job"], spec["workflow"])
            blocking(where, jobdef)
            services_use_cell_image(where, jobdef, spec)
            bybranch = branches_of(where, cells, spec)
            for branch in (lowest, highest):
                if branch not in bybranch:
                    findings.append(f"{where}: the {'lowest' if branch == lowest else 'highest'} declared release {branch} is not covered")
            for branch, got in bybranch.items():
                for cell in got:
                    check_cell(where, cell, branch, spec, need_php=False)

    # The 1.3.5 -> 2.x migration: only declared releases, the lowest by default.
    spec = checks["v1_migration"]
    where = f"{spec['workflow']}/{spec['job']}"
    trigger = workflow(spec["workflow"]).get("on", workflow(spec["workflow"]).get(True)) or {}
    dispatch = ((trigger.get("workflow_dispatch") or {}).get("inputs") or {}).get(spec["input"]) or {}
    options = dispatch.get("options") or []
    if not options:
        findings.append(f"{where}: no selectable Moodle releases")
    for option in options:
        if option not in declared:
            findings.append(f"{where}: selectable release {option} is not declared")
    if dispatch.get("default") != lowest:
        findings.append(f"{where}: default release is {dispatch.get('default')}, not the lowest declared {lowest}")

    # Gates: the aggregate job waits for every blocking job.
    for spec in checks["gates"]:
        where = f"{spec['workflow']}/{spec['job']}"
        jobs = workflow(spec["workflow"]).get("jobs") or {}
        gate = jobs.get(spec["job"]) or {}
        needs = gate.get("needs") or []
        needs = [needs] if isinstance(needs, str) else needs
        script = "\n".join(str(s.get("run", "")) for s in gate.get("steps") or [])
        for need in spec["needs"]:
            if need not in jobs:
                findings.append(f"{where}: blocking job '{need}' does not exist")
            elif need not in needs:
                findings.append(f"{where}: does not wait for blocking job '{need}'")
            elif f"needs.{need}.result" not in script:
                # Waiting is not judging: if: always() runs the gate after a
                # red job, so the script must read that job's result.
                findings.append(f"{where}: waits for '{need}' but never reads needs.{need}.result")

    return declared, findings


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("--root", default=".")
    parser.add_argument("--contract", default=None)
    args = parser.parse_args()
    root = pathlib.Path(args.root)
    contract_path = pathlib.Path(args.contract) if args.contract else root / ".github" / "support-matrix.json"
    try:
        contract = json.loads(contract_path.read_text())
        declared, findings = check(root, contract)
    except (OSError, ValueError, KeyError, InputError) as error:
        print(f"check-support-matrix: cannot check: {error}", file=sys.stderr)
        return 2
    for finding in findings:
        print(f"FAIL {finding}")
    if findings:
        print(f"Support contract: {len(findings)} finding(s).")
        return 1
    print("Support contract consistent: " + ", ".join(declared) + " — version.php, README, PHPUnit/Behat/"
          "Playwright/ZIP matrices, V1 migration and gates agree.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
