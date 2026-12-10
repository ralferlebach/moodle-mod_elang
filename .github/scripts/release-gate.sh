#!/usr/bin/env bash
# The release gate (#51 AK1): every required job of every required workflow
# must have completed successfully in a push run on exactly the commit being
# released.
#
#   release-gate.sh RUNS JOBS SHA [SPEC]
#
# SPEC defaults to .github/release-gate-required.tsv: the exact identities
# (workflow file path + job display name) that must be green. The required
# list lives there, not in this script, so adding a job (e.g. a SAST job, #54)
# is a one-line data change that the fixtures and the spec check cover.
# The decision is made by release-gate.py; see its docstring for the input
# format and the rules (path not name, push only, newest run, current attempt,
# every required job exactly once and completed/success).
set -euo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
spec="${4:-$here/../release-gate-required.tsv}"
exec python3 "$here/release-gate.py" "$spec" "$1" "$2" "$3"
