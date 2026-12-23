#!/usr/bin/env bash
# Mutation testing of the critical TypeScript/AMD modules with Stryker (#49 AK4).
#
# Usage: stryker.sh <directory with @stryker-mutator/core and jest-runner installed> [config]
#   config defaults to tests/coverage/stryker.conf.json; the player's decision
#   code has its own, tests/coverage/stryker-player.conf.json.
#   Run from the repository root after npm ci. Stryker itself (with the
#   TypeScript compiler its core loads) is a test-only
#   tool and not one of the editor's dependencies, so it is installed apart
#   (pinned 8.7.1) and never ends up in package-lock.json or a release.
# Fails when the mutation score is below the "break" threshold (90 %), and
# afterwards when a surviving mutant is not a reviewed equivalent of
# tests/coverage/stryker_equivalents.json or the score over non-equivalent
# mutants is below 90 % (tests/coverage/stryker_report.py).
#
# Not part of the plugin: excluded from release archives by .gitattributes.
set -euo pipefail
tools=$(cd "$1" && pwd)
conf=${2:-tests/coverage/stryker.conf.json}
NODE_PATH="$tools/node_modules" "$tools/node_modules/.bin/stryker" run "$conf" \
  --plugins "$tools/node_modules/@stryker-mutator/jest-runner/dist/src/index.js"
case "$(basename "$conf")" in
  stryker.conf.json) module=editor ;;
  stryker-player.conf.json) module=player ;;
  *) echo "stryker.sh: no equivalence module for $conf" >&2; exit 2 ;;
esac
report=$(python3 -I -c 'import json, sys; print(json.load(open(sys.argv[1]))["jsonReporter"]["fileName"])' "$conf")
python3 -I tests/coverage/stryker_report.py "$report" "$module" tests/coverage/stryker_equivalents.json 90 "$conf"
