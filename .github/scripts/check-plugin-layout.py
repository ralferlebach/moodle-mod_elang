#!/usr/bin/env python3
"""Fail when a plugin directory holds more than the one plugin it claims (#50).

A workflow that copies the checkout into moodle/mod/elang must test exactly
that tree. A second plugin inside it - most often a whole repository copied
into an existing plugin directory - means the tested tree is not the one the
run claims, and Moodle would also try to install the nested copy.

Until 2026120805 Playwright counted every version.php below the plugin
directory and demanded exactly one. That also counted the legitimate test
fixture tests/fixtures/elangscript/noclass/version.php (a mocked subplugin
for the script_handler_manager discovery test) and failed both stable cells
before the first browser started (run 48481969916). This check knows the
three kinds of version.php a correct tree contains:

  * <dir>/version.php                        the plugin itself; it must
                                             declare the expected component
                                             (default mod_elang);
  * <dir>/<subdir>/<name>/version.php        a subplugin in a directory that
                                             db/subplugins.json declares, with
                                             component <type>_<name>;
  * <dir>/tests/fixtures/**/version.php      test fixtures, as long as none
                                             of them is a copy of the plugin
                                             itself (component mod_elang).

Every other version.php is a nested plugin and fails the check, wherever it
sits - also a copy of the plugin parked in tests/fixtures/.

Usage: check-plugin-layout.py DIR [--component mod_elang]
Exit 0 when the layout is clean, 1 with one line per finding otherwise, 2 when
DIR or db/subplugins.json cannot be read (a tool error is never a pass).
Negative and positive fixtures: .github/scripts/test-plugin-layout.sh.
"""
import argparse
import json
import os
import pathlib
import re
import sys

COMPONENT = re.compile(r"""^\s*\$plugin->component\s*=\s*['"]([a-z0-9_]+)['"]\s*;""", re.M)
FIXTURES = ("tests", "fixtures")


def component_of(path):
    """The component a version.php declares, or None."""
    try:
        text = path.read_text(encoding="utf-8", errors="replace")
    except OSError:
        return None
    match = COMPONENT.search(text)
    return match.group(1) if match else None


def subplugin_dirs(root):
    """{relative dir: subplugin type} from db/subplugins.json (empty when absent)."""
    path = root / "db" / "subplugins.json"
    if not path.exists():
        return {}
    data = json.loads(path.read_text(encoding="utf-8"))
    result = {}
    # Moodle 4.5 reads "plugintypes" (path from dirroot), older cores
    # "subplugintypes" (path inside the plugin). Both name the same place.
    for subtype, where in (data.get("subplugintypes") or {}).items():
        result[str(where).strip("/")] = subtype
    for subtype, where in (data.get("plugintypes") or {}).items():
        parts = str(where).strip("/").split("/")
        if len(parts) >= 3:
            result["/".join(parts[2:])] = subtype
    return result


def version_files(root):
    """Every version.php below root, without following symbolic links."""
    for current, dirs, files in os.walk(root, followlinks=False):
        dirs.sort()
        if "version.php" in files:
            yield pathlib.Path(current, "version.php")


def check(root, expected):
    findings = []
    own = root / "version.php"
    if not own.is_file():
        findings.append("version.php: the plugin directory has no version.php of its own")
    else:
        got = component_of(own)
        if got != expected:
            findings.append(f"version.php: declares component {got!r}, expected {expected!r}")
    subdirs = subplugin_dirs(root)
    allowed = 0
    for path in version_files(root):
        rel = path.relative_to(root)
        parts = rel.parts
        if rel == pathlib.Path("version.php"):
            continue
        component = component_of(path)
        if parts[:2] == FIXTURES:
            if component == expected:
                findings.append(f"{rel}: a copy of {expected} inside the test fixtures (nested plugin)")
            else:
                allowed += 1
            continue
        if len(parts) >= 3:
            parent = "/".join(parts[:-2])
            name = parts[-2]
            subtype = subdirs.get(parent)
            if subtype is not None and component == f"{subtype}_{name}":
                allowed += 1
                continue
        findings.append(f"{rel}: nested plugin (component {component!r}) inside the plugin directory")
    return allowed, findings


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("dir")
    parser.add_argument("--component", default="mod_elang")
    args = parser.parse_args()
    root = pathlib.Path(args.dir)
    if not root.is_dir():
        print(f"check-plugin-layout: cannot check: {root} is not a directory", file=sys.stderr)
        return 2
    try:
        allowed, findings = check(root, args.component)
    except (OSError, ValueError) as error:
        print(f"check-plugin-layout: cannot check: {error}", file=sys.stderr)
        return 2
    for finding in findings:
        print(f"FAIL {finding}")
    if findings:
        print(f"Plugin layout of {root}: {len(findings)} finding(s).")
        return 1
    print(f"Plugin layout of {root} is clean: one {args.component}, {allowed} fixture/subplugin version.php accepted.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
