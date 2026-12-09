#!/bin/bash
# Fixtures for the input validation of load-site.sh (#51, BR-01.01/BR-01.04).
#
# The load workflows hand their dispatch inputs to load-site.sh through the
# environment. This proves the script refuses what it must refuse — unknown
# modes and scenarios, non-numeric or out-of-range numbers, shell syntax, a
# base URL that is not plain http(s), a missing secret — and accepts the agreed
# shapes. Runs without network, database or Moodle; part of the gate core.
set -uo pipefail

script="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)/load-site.sh"
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT
failures=0

# run <expect: ok|refused> <label> <subcommand> [VAR=value ...]
run() {
    local expect=$1 label=$2 sub=$3
    shift 3
    local out rc
    out=$(env -i PATH="$PATH" LOAD_STATE="$work/state" GITHUB_OUTPUT="$work/out" "$@" \
        bash "$script" "$sub" 2>&1)
    rc=$?
    if { [ "$expect" = ok ] && [ $rc -eq 0 ]; } || { [ "$expect" = refused ] && [ $rc -eq 1 ] && [[ $out == *"::error::"* ]]; }; then
        echo "ok      $label"
    else
        echo "FAILED  $label (exit $rc, expected $expect)"
        while IFS= read -r line; do echo "        $line"; done <<< "$out"
        failures=$((failures + 1))
    fi
}

base=(LOAD_TOOL=k6 LOAD_MODE=selfcontained)
run ok      "k6 smoke"                         resolve "${base[@]}" LOAD_SCENARIO=smoke
grep -qx 'role=gate' "$work/out" || { echo "FAILED  smoke is not a gate"; failures=$((failures + 1)); }
run ok      "jmeter lecturehall"               resolve LOAD_TOOL=jmeter LOAD_MODE=external LOAD_SCENARIO=lecturehall
run ok      "k6 custom 50 users / 60 s"        resolve "${base[@]}" LOAD_SCENARIO=custom LOAD_CUSTOM_LOAD=50 LOAD_CUSTOM_DURATION=60
run refused "unknown tool"                     resolve LOAD_TOOL=ab LOAD_MODE=selfcontained LOAD_SCENARIO=smoke
run refused "unknown mode"                     resolve LOAD_TOOL=k6 LOAD_MODE=remote LOAD_SCENARIO=smoke
run refused "scenario with command substitution" resolve "${base[@]}" "LOAD_SCENARIO=smoke\$(id)"
run refused "scenario with a newline"          resolve "${base[@]}" $'LOAD_SCENARIO=smoke\nrole=gate'
run refused "custom users not a number"        resolve "${base[@]}" LOAD_SCENARIO=custom 'LOAD_CUSTOM_LOAD=10;id' LOAD_CUSTOM_DURATION=60
run refused "custom users zero"                resolve "${base[@]}" LOAD_SCENARIO=custom LOAD_CUSTOM_LOAD=0 LOAD_CUSTOM_DURATION=60
run refused "custom duration above an hour"    resolve "${base[@]}" LOAD_SCENARIO=custom LOAD_CUSTOM_LOAD=5 LOAD_CUSTOM_DURATION=3601
run refused "p95 with a quote"                 resolve "${base[@]}" LOAD_SCENARIO=smoke "LOAD_P95=800'"
run refused "p95 negative"                     resolve "${base[@]}" LOAD_SCENARIO=smoke LOAD_P95=-1

token=0123456789abcdef0123456789abcdef
run ok      "external target"                  external LOAD_EXT_BASE_URL=https://moodle.example.org/sub LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$token
[ "$(cat "$work/state/base_url")" = https://moodle.example.org/sub ] || { echo "FAILED  base_url not stored"; failures=$((failures + 1)); }
[ "$(stat -c %a "$work/state/token")" = 600 ] || { echo "FAILED  token file readable by others"; failures=$((failures + 1)); }
run refused "external without the secret"      external LOAD_EXT_BASE_URL=https://moodle.example.org LOAD_EXT_VERSIONID=42
run refused "external URL with a quote"        external "LOAD_EXT_BASE_URL=https://x.example'/" LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$token
run refused "external URL with substitution"   external "LOAD_EXT_BASE_URL=https://x.example/\$(id)" LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$token
run refused "external file URL"                external LOAD_EXT_BASE_URL=file:///etc LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$token
run refused "external version not a number"    external LOAD_EXT_BASE_URL=https://x.example LOAD_EXT_VERSIONID=4x LOAD_EXT_TOKEN=$token
run refused "external token with shell syntax" external LOAD_EXT_BASE_URL=https://x.example LOAD_EXT_VERSIONID=42 "LOAD_EXT_TOKEN=\$(id)aaaaaaaaaaaaaaaaaaaaaaaaaa"
run refused "unknown subcommand"               launch

if [ $failures -ne 0 ]; then
    echo "$failures load-site fixture(s) failed."
    exit 1
fi
echo "All load-site fixtures passed."
