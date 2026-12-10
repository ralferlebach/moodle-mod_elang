#!/bin/bash
# Self-test of a load plan against local stubs, with a dummy token (#51, #52).
#
#   bash tests/load/selftest-plans.sh k6|jmeter
#
# Runs the real plan through load-site.sh against tests/load/stub_moodle.py:
#   same      the honest target         -> the plan passes, every session has
#                                          its content read and its medium;
#   foreign   media URL on another host -> the plan fails, and the foreign
#                                          origin receives no request at all;
#   redirect  content read redirected   -> the plan fails, nothing follows it;
#   cues      one cue fewer than seeded -> the plan fails (wrong content).
# Throughout, the token must never appear in a URL the stubs saw, and
# sanitize must leave no trace of it in the results. The load workflows run
# this before every real run; it needs the tool and python3, nothing else.
set -uo pipefail

tool=${1:?Aufruf: selftest-plans.sh k6|jmeter}
case "$tool" in k6|jmeter) ;; *) echo "Unbekanntes Werkzeug '$tool'."; exit 2 ;; esac
command -v "$tool" > /dev/null || { echo "$tool ist nicht installiert - Selbsttest nicht ausfuehrbar (FAIL, kein Skip)."; exit 1; }

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
site="$here/../../.github/scripts/load-site.sh"
work=$(mktemp -d)
pids=()
cleanup() {
    for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null; done
    rm -rf "$work"
}
trap cleanup EXIT
dummy=0123456789abcdef0123456789abcdef
failures=0

stub() { # stub <name> <mode> <foreign> <cues> -> stubport
    rm -f "$work/$1.port"
    python3 -I "$here/stub_moodle.py" --port-file "$work/$1.port" --log "$work/requests.log" \
        --token "$dummy" --mode "$2" --foreign "$3" --cues "$4" --name "$1" &
    pids+=($!)
    for _ in $(seq 1 50); do [ -s "$work/$1.port" ] && break; sleep 0.1; done
    stubport=$(cat "$work/$1.port")
}

# plan <expect pass|fail> <label> <case id> <stub mode> <stub cues>
plan() {
    local expect=$1 label=$2 id=$3 mode=$4 cues=$5 rc
    stub "foreign-$id" same http://127.0.0.1:9 50
    local foreign=$stubport
    stub "target-$id" "$mode" "http://127.0.0.1:$foreign" "$cues"
    local state="$work/state-$id" out="$work/out-$id"
    mkdir -p "$state" "$out"
    (umask 077 && printf "export BASE_URL='http://127.0.0.1:%s'\nexport TOKEN='%s'\nexport CMID='7'\nexport VERSIONID='3'\nexport MEDIABYTES='2097152'\nexport CUES='50'\n" \
        "$stubport" "$dummy" > "$state/seed.env")
    LOAD_STATE="$state" MOODLE_WWWROOT="http://127.0.0.1:$stubport" bash "$site" ingest-seed "$state/seed.env" > /dev/null
    if [ "$tool" = k6 ]; then
        LOAD_STATE="$state" LOAD_OUT="$out" LOAD_PLAN="$here/elang-read-endpoints.k6.js" LOAD_REQUIRE_MEDIUM=1 \
            LEARNERS=6 WINDOW=10 ROLE=gate P95=5000 P95_TARGET=300 MEDIA_REPLAY=0 \
            bash "$site" run-k6 > "$out/console.log" 2>&1
    else
        LOAD_STATE="$state" LOAD_OUT="$out" LOAD_PLAN="$here/elang-read-endpoints.jmx" LOAD_REQUIRE_MEDIUM=1 \
            THREADS=2 RAMPUP=1 LOOPS=3 ARRIVALS=60 LATENCY_ASSERTION=5000 \
            bash "$site" run-jmeter > "$out/console.log" 2>&1
    fi
    rc=$?
    local foreignhits
    foreignhits=$(grep -c "\"server\": \"foreign-$id\"" "$work/requests.log")
    if { [ "$expect" = pass ] && [ $rc -eq 0 ]; } || { [ "$expect" = fail ] && [ $rc -ne 0 ]; }; then
        if [ "$foreignhits" -eq 0 ]; then
            echo "ok      $tool $label (exit $rc, foreign origin: 0 requests)"
            # Why it failed, so a red case is visibly red for the right reason.
            [ "$expect" = fail ] && grep -E "^FAIL|thresholds on metrics|falscher Inhalt|Fehler [1-9]" "$out/console.log" \
                | head -3 | sed 's/^/          /'
        else
            echo "FAILED  $tool $label: the foreign origin received $foreignhits request(s)"
            failures=$((failures + 1))
        fi
    else
        echo "FAILED  $tool $label (exit $rc, expected $expect)"
        sed 's/^/        /' "$out/console.log" | tail -25
        failures=$((failures + 1))
    fi
    LOAD_STATE="$state" bash "$site" sanitize "$out" > /dev/null || { echo "FAILED  $tool $label: sanitize"; failures=$((failures + 1)); }
    if grep -rq "$dummy" "$out"; then
        echo "FAILED  $tool $label: the token is still in the results after sanitize"
        failures=$((failures + 1))
    fi
}

plan pass "honest target: content and medium per session" honest same 50
plan fail "media URL on a foreign origin" foreign foreign 50
plan fail "content read redirected to a foreign origin" redirect redirect 50
plan fail "one cue fewer than seeded" cues same 49

# The stubs saw the token only in POST bodies, never in a URL.
if python3 -I - "$work/requests.log" <<'PY'
import json, sys
entries = [json.loads(line) for line in open(sys.argv[1])]
bad = [e for e in entries if e["token_in_url"] or (e["token_in_body"] and e["method"] != "POST")]
media = [e for e in entries if e["path"].startswith("/webservice/pluginfile.php/")]
print(f"{len(entries)} requests, {len(media)} media requests, {len(bad)} with the token outside a POST body")
sys.exit(1 if bad or not media else 0)
PY
then
    echo "ok      $tool: token only in POST bodies"
else
    echo "FAILED  $tool: token outside a POST body"
    failures=$((failures + 1))
fi

if [ $failures -ne 0 ]; then
    echo "$failures $tool plan self-test(s) failed."
    exit 1
fi
echo "All $tool plan self-tests passed."
