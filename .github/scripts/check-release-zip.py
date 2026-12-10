#!/usr/bin/env python3
"""Check the contents of an installation ZIP of mod_elang (#54 AK7/DoD4, #41).

The release ZIP is `git archive --prefix=elang/ HEAD` (release-artefact.yml),
so .gitattributes export-ignore decides what ships. This check does not trust
that file: it holds its own two lists and compares the archive with them.

Must not ship (development and analysis only):
  * the SAST toolchain and everything around it: tools/ (tools/sast with its
    composer.json/.lock, vendor/, PHPStan/Psalm configuration, Moodle stubs,
    Semgrep rules and rule fixtures), and any phpstan*.neon, psalm*.xml,
    .semgrep*, composer.json/.lock, infection*/stryker* file wherever it sits;
  * CI and repository tooling: .github/, docs/, tests/coverage/ (collector,
    gate configuration, mutation tooling), tests/playwright/, tests/load/,
    tests/migration/, tests/fixtures/media/, the multi-process test children
    and the tests that start them, .phpmd-baseline.xml, .gitleaks*,
    CONTRIBUTING.md, GOVERNANCE.md;
  * installed dependencies and build leftovers: node_modules/, vendor/ (except
    the committed React runtime bundle in js/vendor/), .git/, source maps of
    the bundle;
  * language packs other than English (AMOS is their authority).

Must ship: every tracked runtime file - the plugin's PHP entry points and
classes, db/, backup/, cli/, amd/, templates/, pix/, lang/en/, the committed
React bundle (js/vendor/), script/, styles.css, thirdpartylibs.xml, LICENSE,
README.md, SECURITY.md, version.php. The list of tracked files comes from
`git ls-files` in the repository the archive was built from, so a new runtime
file is required automatically.

Allowed besides: the PHPUnit/Behat/Jest tests and their fixtures (Moodle
expects them in a plugin), the TypeScript sources and the files that build the
shipped bundle (js/src, package.json, package-lock.json, tsconfig.json,
build.mjs - the corresponding source of a minified bundle), phpcs.xml,
CHANGELOG.md.

Usage: check-release-zip.py ZIP --repo DIR
Exit 0 when the archive is clean and complete, 1 with one line per finding,
2 when the ZIP or the repository cannot be read (a tool error is never a pass).
Fixtures: .github/scripts/test-release-zip.sh (gate core).
"""
import argparse
import re
import subprocess
import sys
import zipfile

PREFIX = "elang/"

FORBIDDEN = [
    (r"^tools/", "development tooling (tools/, incl. the SAST toolchain)"),
    (r"(^|/)phpstan[^/]*\.neon$|(^|/)psalm[^/]*\.xml$|(^|/)\.semgrep", "SAST configuration"),
    (r"(^|/)composer\.(json|lock)$", "Composer manifest of a development toolchain"),
    (r"(^|/)(infection|stryker)[^/]*\.(json5?|[cm]?js)$", "mutation-testing configuration"),
    (r"^\.github/", "CI configuration (.github/)"),
    (r"^docs/", "developer documentation (docs/)"),
    (r"^tests/(coverage|playwright|load|migration)/", "CI/coverage/load tooling under tests/"),
    (r"^tests/fixtures/media/", "test media"),
    (r"^tests/fixtures/(hold_learner_lock|learner_operation|v1_operation|authoring_operation|barrier_race"
     r"|phpunit_child_bootstrap)\.php$", "a child process of the concurrency tests"),
    (r"^tests/local/domain/(attempt_(lock|interleaving)_test|media_revision_race_test)\.php$"
     r"|^tests/local/migration/v1_lifecycle_lock_test\.php$", "a multi-process test"),
    (r"^js/vendor/react/.*\.map$", "a source map of the shipped bundle"),
    (r"(^|/)node_modules/", "installed Node dependencies"),
    (r"(^|/)vendor/", "installed dependencies"),
    (r"(^|/)\.git/", "a Git directory"),
    (r"^lang/(?!en/)[^/]+/", "a language pack other than English"),
    (r"^(\.phpmd-baseline\.xml|\.gitleaks[^/]*|CONTRIBUTING\.md|GOVERNANCE\.md|makefile|\.moodle-plugin-ci\.yml)$",
     "repository governance or CI configuration"),
]
# The committed runtime bundle is the one vendor/ directory that ships.
ALLOWED_VENDOR = re.compile(r"^js/vendor/(?!.*\.map$)")

RUNTIME = re.compile(
    r"^([^/]+\.php"
    r"|(classes|db|backup|cli|amd|templates|pix|script)/.+"
    r"|lang/en/.+"
    r"|js/vendor/.+"
    r"|styles\.css|thirdpartylibs\.xml|LICENSE|README\.md|SECURITY\.md)$"
)


def tracked_files(repo):
    try:
        out = subprocess.run(["git", "-C", repo, "ls-files", "-z"], check=True, capture_output=True).stdout
    except (OSError, subprocess.CalledProcessError) as error:
        raise RuntimeError(f"git ls-files in {repo} failed: {error}") from error
    files = [f for f in out.decode("utf-8").split("\0") if f]
    if not files:
        raise RuntimeError(f"{repo} tracks no files")
    return files


def check(zip_path, repo):
    with zipfile.ZipFile(zip_path) as archive:
        names = archive.namelist()
    findings = []
    entries = set()
    for name in names:
        if not name.startswith(PREFIX):
            findings.append(f"{name}: outside the elang/ root directory")
            continue
        rel = name[len(PREFIX):]
        if rel and not rel.endswith("/"):
            entries.add(rel)
    for rel in sorted(entries):
        for pattern, why in FORBIDDEN:
            if re.search(pattern, rel) and not (why == "installed dependencies" and ALLOWED_VENDOR.match(rel)):
                findings.append(f"elang/{rel}: must not ship - {why}")
                break
    runtime = [f for f in tracked_files(repo) if RUNTIME.match(f) and not any(
        re.search(p, f) and not (w == "installed dependencies" and ALLOWED_VENDOR.match(f)) for p, w in FORBIDDEN)]
    for rel in runtime:
        if rel not in entries:
            findings.append(f"elang/{rel}: runtime file missing from the archive")
    return len(entries), len(runtime), findings


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("zip")
    parser.add_argument("--repo", required=True)
    args = parser.parse_args()
    try:
        count, runtime, findings = check(args.zip, args.repo)
    except (OSError, zipfile.BadZipFile, RuntimeError) as error:
        print(f"check-release-zip: cannot check: {error}", file=sys.stderr)
        return 2
    for finding in findings:
        print(f"FAIL {finding}")
    if findings:
        print(f"Release ZIP {args.zip}: {len(findings)} finding(s).")
        return 1
    print(f"Release ZIP {args.zip} is clean: {count} files, all {runtime} tracked runtime files present, "
          "no development, analysis or CI tooling.")
    return 0


if __name__ == "__main__":
    sys.exit(main())
