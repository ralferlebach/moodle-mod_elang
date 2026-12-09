#!/usr/bin/env bash
# The release gate (#51): every required workflow must have a completed,
# successful run on the commit being released.
#
# Input: a file of workflow runs for that commit, one per line, tab-separated:
#   <run id> <workflow name> <status> <conclusion>
# (as produced by `gh api repos/<repo>/actions/runs?head_sha=<sha>`).
#
# The required workflows are listed by name, so this workflow ("Release
# artefact") is excluded by construction and optional ones (load tests,
# coverage upload) are no release criterion. Of several runs of one workflow
# (re-runs), the newest decides — an older green run does not cover a newer red
# one. Anything but completed/success fails: in progress, queued, skipped,
# neutral, cancelled, failure, or no run at all.
set -euo pipefail
runs="$1"
required=("Moodle Plugin Release CI" "Playwright" "Migration 1.3.5 → 2.0")
if [ -n "${RELEASE_GATE_REQUIRED:-}" ]; then
  IFS='|' read -r -a required <<< "$RELEASE_GATE_REQUIRED"
fi

rc=0
for workflow in "${required[@]}"; do
  latest=$(awk -F'\t' -v wf="$workflow" '$2 == wf' "$runs" | sort -t$'\t' -k1,1n | tail -1)
  if [ -z "$latest" ]; then
    printf '  %-32s %s\n' "$workflow" "no run for this commit"
    rc=1
    continue
  fi
  IFS=$'\t' read -r id _ status conclusion <<< "$latest"
  printf '  %-32s %-12s %-10s run %s\n' "$workflow" "$status" "$conclusion" "$id"
  if [ "$status" != "completed" ] || [ "$conclusion" != "success" ]; then
    rc=1
  fi
done
exit $rc
