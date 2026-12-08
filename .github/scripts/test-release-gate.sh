#!/usr/bin/env bash
# Fixtures for the release gate: one that must pass, and one per way of
# failing. Runs in the gate core on every push, so a change that weakens the
# gate fails CI before it can let a release through.
set -uo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
dir="$(mktemp -d)"
trap 'rm -rf "$dir"' EXIT
t=$'\t'
ci="Moodle Plugin Release CI"; pw="Playwright"; mig="Migration 1.3.5 → 2.0"; self="Release artefact"

fixture() { printf '%s\n' "$@" > "$dir/$1.tsv.tmp"; tail -n +2 "$dir/$1.tsv.tmp" > "$dir/$1.tsv"; }
fixture pass "10${t}$ci${t}completed${t}success" "11${t}$pw${t}completed${t}success" \
  "12${t}$mig${t}completed${t}success" "13${t}$self${t}in_progress${t}pending" \
  "14${t}Load test (k6)${t}completed${t}failure"
fixture rerun-green "10${t}$ci${t}completed${t}failure" "15${t}$ci${t}completed${t}success" \
  "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture missing "10${t}$ci${t}completed${t}success" "11${t}$pw${t}completed${t}success"
fixture failed "10${t}$ci${t}completed${t}failure" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture pending "10${t}$ci${t}in_progress${t}pending" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture skipped "10${t}$ci${t}completed${t}skipped" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture neutral "10${t}$ci${t}completed${t}neutral" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture stale "15${t}$ci${t}completed${t}failure" "10${t}$ci${t}completed${t}success" \
  "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture self-only "13${t}$self${t}completed${t}success"
fixture empty

rc=0
for name in pass rerun-green; do
  if "$here/release-gate.sh" "$dir/$name.tsv" > /dev/null; then echo "ok   $name passes"; else echo "FAIL $name should pass"; rc=1; fi
done
for name in missing failed pending skipped neutral stale self-only empty; do
  if "$here/release-gate.sh" "$dir/$name.tsv" > /dev/null; then echo "FAIL $name should be refused"; rc=1; else echo "ok   $name is refused"; fi
done
exit $rc
