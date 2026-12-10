#!/bin/bash
# This file is part of Moodle - http://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

#
# Dead-code scan of mod_elang (#48, docs/dev/dead-code-inventory.md).
#
# 1. tools/reference_inventory.py: every PHP class, method, function and
#    constant, template, AMD module, TypeScript module and export, asset,
#    language string, test-support file and tool script, with its references
#    (literal and dynamic) and owner; fails on an unreferenced one.
# 1b. tools/suppression_inventory.py --check: every suppression and analyser
#    exception in the repository has its own reason in
#    docs/dev/dead-code-inventory.md (section 7), and no row is stale.
# 2. knip (pinned): unused files, exports, types and dependencies of the
#    TypeScript/React editor, the AMD sources and the Playwright suite.
# 3. tsc --noEmit for both TypeScript projects (unused locals/parameters are
#    compiler errors there, tsconfig.json).
#
# ESLint for amd/src runs in moodle-plugin-ci (grunt); PHPCS and PHPMD in the
# gate core. No step is allowed to fail quietly: the first failing step ends
# the scan with its exit code.
#
# Usage: bash tools/dead_code_scan.sh [plugin root, default: the checkout]
set -euo pipefail

ROOT=$(cd "${1:-$(dirname "$0")/..}" && pwd)
KNIP_VERSION=6.54.0
cd "$ROOT"

echo "== reference inventory"
python3 -I tools/reference_inventory.py "$ROOT" --fail-on-unreferenced

echo "== suppressions and exceptions (each justified)"
python3 -I tools/suppression_inventory.py "$ROOT" --check

echo "== knip $KNIP_VERSION"
npx --yes "knip@$KNIP_VERSION" --config tools/knip.json --no-progress --reporter compact

echo "== tsc (editor)"
npx --no-install tsc --noEmit -p tsconfig.json

echo "== tsc (playwright)"
(cd tests/playwright && npx --no-install tsc --noEmit -p tsconfig.json)

echo "dead-code scan: clean"
