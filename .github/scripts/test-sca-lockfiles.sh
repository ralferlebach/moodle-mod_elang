#!/usr/bin/env bash
# Fixtures for the scope of the dependency audit (#51 AK3): sca-lockfiles.py
# must accept a repository whose lockfiles are all listed, covered by
# Dependabot and read by the scanner, and must refuse every way of leaving one
# out. A stand-in for osv-scanner prints what the real one prints, so the
# fixtures need no network; the job runs the real scanner beside them.
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
failures=0

cat > "$work/osv" <<'PY'
#!/usr/bin/env python3
"""Reports like osv-scanner; OSV_SKIP, OSV_SHORT and OSV_EXIT make it wrong."""
import os, sys
sys.path.insert(0, os.environ['SCA_SCRIPTS'])
from importlib import import_module
sca = import_module('sca-lockfiles')
args = sys.argv[1:]
for i, a in enumerate(args):
    if a == '--lockfile':
        parser, path = args[i + 1].split(':', 1)
        if os.environ.get('OSV_SKIP') and path.endswith(os.environ['OSV_SKIP']):
            continue
        n = sca.pinned('/', path, parser) - (1 if os.environ.get('OSV_SHORT') and path.endswith(os.environ['OSV_SHORT']) else 0)
        print(f'Scanned {path} file and found {n} package{"" if n == 1 else "s"}')
sys.exit(int(os.environ.get('OSV_EXIT', '0')))
PY
chmod +x "$work/osv"
export SCA_SCRIPTS="$here" PYTHONDONTWRITEBYTECODE=1

# A small repository with one lockfile per ecosystem.
repo="$work/repo"
reset() {
    rm -rf "$repo"
    mkdir -p "$repo/.github" "$repo/tools"
    printf '{"packages":{"":{},"node_modules/a":{"version":"1.0.0"},"node_modules/b":{"version":"2.0.0"}}}' > "$repo/package-lock.json"
    printf '{}' > "$repo/package.json"
    printf '{"packages":[{"name":"x/y"}],"packages-dev":[]}' > "$repo/tools/composer.lock"
    printf '{}' > "$repo/tools/composer.json"
    printf 'one==1.0 \\\n    --hash=sha256:aa\ntwo==2.0 \\\n    --hash=sha256:bb\n' > "$repo/tools/requirements-x.txt"
    printf '%s\t%s\t%s\t%s\n' package-lock.json package-lock.json npm editor \
        tools/composer.lock composer.lock composer php tools/requirements-x.txt requirements.txt pip python > "$repo/.github/sca-lockfiles.tsv"
    printf 'version: 2\nupdates:\n' > "$repo/.github/dependabot.yml"
    printf '  - {package-ecosystem: %s, directory: %s}\n' github-actions / npm / composer /tools pip /tools >> "$repo/.github/dependabot.yml"
    git -C "$repo" init -q
}

# expect LABEL WANTED-EXIT PATTERN [VAR=VALUE...]
expect() {
    local label=$1 want=$2 pattern=$3 out rc
    shift 3
    git -C "$repo" add -A
    out=$(env "$@" python3 "$here/sca-lockfiles.py" scan --root "$repo" --osv "${OSV:-$work/osv}" --config none 2>&1)
    rc=$?
    if [ "$rc" -eq "$want" ] && grep -qF -- "$pattern" <<< "$out"; then
        echo "ok   - $label (exit $rc)"
    else
        echo "FAIL - $label: want exit $want with '$pattern', got $rc"
        printf '%s\n' "$out" | tail -15
        failures=$((failures + 1))
    fi
}

reset; expect "every lockfile listed, covered and read" 0 "3 files, 5 packages"
reset; sed -i '/requirements-x/d' "$repo/.github/sca-lockfiles.tsv"
expect "the Python requirements file left out of the list" 1 "tools/requirements-x.txt: pins dependencies but is not in"
reset; mkdir "$repo/sub"; cp "$repo/package-lock.json" "$repo/sub/"
expect "a new npm lockfile nobody listed" 1 "sub/package-lock.json: pins dependencies but is not in"
reset; mkdir "$repo/sub"; printf '{}' > "$repo/sub/composer.json"
expect "a manifest without a lockfile" 1 "sub/composer.json: a manifest without a listed lockfile"
reset; rm "$repo/tools/requirements-x.txt"
expect "a listed file that is gone" 2 "tools/requirements-x.txt is not a readable requirements.txt"
reset; sed -i '/pip/d' "$repo/.github/dependabot.yml"
expect "a listed file Dependabot does not cover" 1 "no pip entry for /tools"
reset; printf '  - {package-ecosystem: npm, directory: /gone}\n' >> "$repo/.github/dependabot.yml"
expect "a Dependabot entry for nothing" 1 "npm entry for /gone matches no file"
reset; expect "the scanner skips the requirements file and still exits 0" 1 "tools/requirements-x.txt: osv-scanner did not report scanning it" OSV_SKIP=requirements-x.txt
reset; expect "the scanner reads one package too few" 1 "tools/requirements-x.txt: osv-scanner read 1 packages, the file pins 2" OSV_SHORT=requirements-x.txt
reset; : > "$repo/tools/requirements-x.txt"
expect "an empty requirements file" 1 "tools/requirements-x.txt: osv-scanner read 0 packages"
reset; echo 'three>=3' >> "$repo/tools/requirements-x.txt"
expect "a requirement that is not pinned" 2 'is not pinned to one version'
reset; expect "a finding of the scanner" 1 "osv-scanner reported findings" OSV_EXIT=1
reset; expect "a scanner that crashes" 2 "osv-scanner did not run properly (exit 127)" OSV_EXIT=127
reset; OSV="$work/none" expect "a scanner that is not there" 2 "SCA did not run properly"
reset; : > "$repo/.github/sca-lockfiles.tsv"
expect "an empty list" 2 "lists nothing"
reset; echo 'nonsense' > "$repo/.github/dependabot.yml"
expect "an unreadable Dependabot file" 2 "dependabot.yml is not readable"

if [ "$failures" -ne 0 ]; then echo "$failures SCA scope fixture(s) failed"; exit 1; fi
echo "All SCA scope fixtures passed."
