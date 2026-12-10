#!/usr/bin/env bash
# Put one coverage report into ./coverage-out/ for upload as an artefact,
# with every file path made relative to the repository root.
#
# Usage: keep.sh <name> <report file>
#   name   phpunit | behat | behatbranches | jest | playwright | playwrightbranches |
#          phpbranches — becomes the file name
#   report a Clover XML (.xml) or LCOV (.lcov / .info) file
#
# The paths in a report are wherever the test happened to run: inside the
# Moodle tree for PHPUnit and Behat (moodle/mod/elang or moodle/public/mod/elang),
# inside the checkout for Jest. Coveralls matches files against the repository,
# so every one of those prefixes is cut off here, and a report that still holds
# an absolute workspace path afterwards is a failure, not a quiet mismatch.
#
# A manifest next to the report records the repository, commit, ref, event,
# workflow, run, job and Moodle branch. The collector (collect.py) checks every
# one of them against the run it downloaded the artefact from and refuses a
# report that belongs to another commit, ref or run.
#
# Not part of the plugin: excluded from release archives by .gitattributes.
set -euo pipefail

name="$1"
report="$2"

if [ ! -s "$report" ]; then
  echo "::error::Coverage report $report is missing or empty — the $name run did not measure coverage."
  exit 1
fi

case "$report" in
  *.xml) ext=xml ;;
  *) ext=lcov ;;
esac

mkdir -p coverage-out
out="coverage-out/$name.$ext"
ws="$GITHUB_WORKSPACE"
sed -e "s#$ws/moodle/public/mod/elang/##g" \
    -e "s#$ws/moodle/mod/elang/##g" \
    -e "s#$ws/plugin/##g" \
    "$report" > "$out"

if grep -q "$ws" "$out"; then
  echo "::error::$out still holds absolute paths:"
  grep -m5 "$ws" "$out"
  exit 1
fi

{
  echo "report=$name.$ext"
  echo "sha=$GITHUB_SHA"
  echo "ref=$GITHUB_REF"
  echo "workflow=$GITHUB_WORKFLOW"
  echo "run_id=$GITHUB_RUN_ID"
  echo "run_attempt=$GITHUB_RUN_ATTEMPT"
  echo "job=$GITHUB_JOB"
  echo "repository=$GITHUB_REPOSITORY"
  echo "event=$GITHUB_EVENT_NAME"
  echo "moodle=${MOODLE_BRANCH:-}"
} > "coverage-out/$name.manifest"

if [ "$ext" = xml ]; then
  files=$(grep -c '<file name=' "$out" || true)
else
  files=$(grep -c '^SF:' "$out" || true)
fi
echo "Kept $out ($files files)."
