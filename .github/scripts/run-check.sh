#!/usr/bin/env bash
# Run one quality check and record what really happened.
#
#   run-check.sh NAME LOG [--fail-on REGEX]... -- COMMAND [ARGS...]
#   run-check.sh NAME LOG --na "REASON"
#
# The verdict is taken from the command's own exit status (PIPESTATUS, not the
# status of tee), and additionally from its output: a wrapper that prints a
# fatal error and still exits 0 - moodle-plugin-ci phpdoc printing Moodle's
# "!!! Coding error ... !!!" was one - is a FAIL when its output matches a
# --fail-on pattern. N/A needs a reason; an empty one is a FAIL.
# Prints one matrix line "CHECK<TAB>name<TAB>exit<TAB>seconds<TAB>verdict<TAB>note"
# and exits 0 for PASS and N/A, 1 for FAIL.
set -uo pipefail

name=${1:?name}; log=${2:?log}; shift 2
patterns=()
na=""
while [[ $# -gt 0 ]]; do
  case $1 in
    --fail-on) patterns+=("${2:?pattern}"); shift 2 ;;
    --na) na=${2-}; shift 2; [[ -n "$na" ]] || { printf 'CHECK\t%s\t-\t0\tFAIL\tN/A without a reason\n' "$name"; exit 1; }
          printf 'CHECK\t%s\t-\t0\tN/A\t%s\n' "$name" "$na" | tee -a "$log"; exit 0 ;;
    --) shift; break ;;
    *) echo "run-check.sh: unexpected argument $1" >&2; exit 2 ;;
  esac
done
[[ $# -gt 0 ]] || { printf 'CHECK\t%s\t-\t0\tFAIL\tno command given\n' "$name"; exit 1; }

start=$(date +%s)
echo "== $name: $*" >> "$log"
out=$(mktemp)
"$@" > "$out" 2>&1
status=$?
cat "$out" >> "$log"
seconds=$(( $(date +%s) - start ))
verdict=PASS; note=""
if [[ $status -ne 0 ]]; then
  verdict=FAIL; note="exit status $status"
else
  for p in "${patterns[@]+"${patterns[@]}"}"; do
    if grep -qE -- "$p" "$out"; then verdict=FAIL; note="output matches /$p/ although the exit status is 0"; break; fi
  done
fi
rm -f "$out"
echo "exit $status" >> "$log"
printf 'CHECK\t%s\t%s\t%s\t%s\t%s\n' "$name" "$status" "$seconds" "$verdict" "$note" | tee -a "$log"
[[ $verdict == PASS ]]
