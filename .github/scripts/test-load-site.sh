#!/bin/bash
# shellcheck disable=SC2015  # good() and bad() always return 0: "A && good || bad" is a safe if/else here
# Fixtures for load-site.sh (#51, BR-01.01/BR-01.04; #52).
#
# Input validation: the load workflows hand their dispatch inputs to
# load-site.sh through the environment; it must refuse unknown modes and
# scenarios, non-numeric or out-of-range numbers, shell syntax, and the
# external mode, and accept the agreed shapes.
#
# Credential handling, with a dummy token against a local stub of the two
# Moodle endpoints (tests/load/stub_moodle.py) and a second stub playing a
# foreign origin:
#   * the seed output is taken apart; only a 0600 token file holds the token;
#   * the selfcontained target is loopback-only, an external one https-only;
#   * preflight sends the token in POST bodies only, never on curl's command
#     line, never in a URL, and never to another origin — not for a media URL
#     on another host or port, not along a redirect, not for a foreign path;
#   * k6 and JMeter get the token from a file, not from argv or (k6) the
#     environment; JMeter's property file is 0600 and gone afterwards;
#   * sanitize removes every trace of the token from artefacts;
#   * check_jtl.py refuses missing sessions, exceptions, wrong content and
#     tokens in recorded URLs.
# Runs without network, database or Moodle; part of the gate core.
set -uo pipefail

here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
script="$here/load-site.sh"
loaddir="$(cd "$here/../../tests/load" && pwd)"
work=$(mktemp -d)
pids=()
cleanup() {
    for pid in "${pids[@]}"; do kill "$pid" 2>/dev/null; done
    rm -rf "$work"
}
trap cleanup EXIT
failures=0
dummy=0123456789abcdef0123456789abcdef

bad() { echo "FAILED  $*"; failures=$((failures + 1)); }
good() { echo "ok      $*"; }

# run <expect: ok|refused> <label> <subcommand> [VAR=value ...]
run() {
    local expect=$1 label=$2 sub=$3
    shift 3
    local out rc
    # $sub is the subcommand with its arguments ("ingest-seed FILE"): split on purpose.
    # shellcheck disable=SC2086
    out=$(env -i PATH="$work/bin:$PATH" LOAD_STATE="$work/state" GITHUB_OUTPUT="$work/out" "$@" \
        bash "$script" $sub 2>&1)
    rc=$?
    if { [ "$expect" = ok ] && [ $rc -eq 0 ]; } || { [ "$expect" = refused ] && [ $rc -eq 1 ] && [[ $out == *"::error::"* ]]; }; then
        good "$label"
    else
        bad "$label (exit $rc, expected $expect)"
        while IFS= read -r line; do echo "        $line"; done <<< "$out"
    fi
    printf '%s\n' "$out" > "$work/last.out"
}
outvalue() { sed -n "s/^$1=//p" "$work/out" | tail -n 1; }

# ── Input validation ───────────────────────────────────────────────────────
base=(LOAD_TOOL=k6 LOAD_MODE=selfcontained)
: > "$work/out"
run ok      "k6 smoke"                         resolve "${base[@]}" LOAD_SCENARIO=smoke
[ "$(outvalue role)" = gate ] && [ "$(outvalue learners)" = 25 ] && [ "$(outvalue window)" = 90 ] \
    && good "smoke is a gate: 25 learners over 90 s" || bad "smoke shape: $(tr '\n' ' ' < "$work/out")"
: > "$work/out"
run ok      "jmeter classroom"                 resolve LOAD_TOOL=jmeter LOAD_MODE=selfcontained LOAD_SCENARIO=classroom
[ "$(outvalue window)" = 180 ] && [ "$(outvalue threads)" = 10 ] && [ "$(outvalue loops)" = 20 ] \
    && [ "$(outvalue arrivals)" = 66.67 ] \
    && good "classroom: 180 s window, 10 x 20 = 200 sessions, 66.67/min" || bad "classroom shape: $(tr '\n' ' ' < "$work/out")"
: > "$work/out"
run ok      "jmeter smoke"                     resolve LOAD_TOOL=jmeter LOAD_MODE=selfcontained LOAD_SCENARIO=smoke
[ "$(outvalue threads)" = 5 ] && [ "$(outvalue loops)" = 5 ] && [ "$(outvalue arrivals)" = 16.67 ] \
    && good "jmeter smoke: exactly 25 sessions (5 x 5) over 90 s, same window as k6" || bad "jmeter smoke shape: $(tr '\n' ' ' < "$work/out")"
: > "$work/out"
run ok      "jmeter custom 13 learners / 60 s" resolve LOAD_TOOL=jmeter LOAD_MODE=selfcontained LOAD_SCENARIO=custom LOAD_CUSTOM_LEARNERS=13 LOAD_CUSTOM_WINDOW=60
[ "$(outvalue threads)" = 1 ] && [ "$(outvalue loops)" = 13 ] \
    && good "custom learners are honoured exactly (1 x 13)" || bad "custom shape: $(tr '\n' ' ' < "$work/out")"
run ok      "k6 custom 50 learners / 60 s"     resolve "${base[@]}" LOAD_SCENARIO=custom LOAD_CUSTOM_LEARNERS=50 LOAD_CUSTOM_WINDOW=60
run refused "external mode is locked (#51)"    resolve LOAD_TOOL=k6 LOAD_MODE=external LOAD_SCENARIO=smoke
run refused "unknown tool"                     resolve LOAD_TOOL=ab LOAD_MODE=selfcontained LOAD_SCENARIO=smoke
run refused "unknown mode"                     resolve LOAD_TOOL=k6 LOAD_MODE=remote LOAD_SCENARIO=smoke
run refused "scenario with command substitution" resolve "${base[@]}" "LOAD_SCENARIO=smoke\$(id)"
run refused "scenario with a newline"          resolve "${base[@]}" $'LOAD_SCENARIO=smoke\nrole=gate'
run refused "custom learners not a number"     resolve "${base[@]}" LOAD_SCENARIO=custom 'LOAD_CUSTOM_LEARNERS=10;id' LOAD_CUSTOM_WINDOW=60
run refused "custom learners zero"             resolve "${base[@]}" LOAD_SCENARIO=custom LOAD_CUSTOM_LEARNERS=0 LOAD_CUSTOM_WINDOW=60
run refused "custom window above an hour"      resolve "${base[@]}" LOAD_SCENARIO=custom LOAD_CUSTOM_LEARNERS=5 LOAD_CUSTOM_WINDOW=3601
run refused "custom window below 10 s"         resolve "${base[@]}" LOAD_SCENARIO=custom LOAD_CUSTOM_LEARNERS=5 LOAD_CUSTOM_WINDOW=9
run refused "p95 with a quote"                 resolve "${base[@]}" LOAD_SCENARIO=smoke "LOAD_P95=800'"
run refused "p95 negative"                     resolve "${base[@]}" LOAD_SCENARIO=smoke LOAD_P95=-1

# ── External target (hardened, not offered by the workflows) ──────────────
run ok      "external https target"            external LOAD_EXT_BASE_URL=https://moodle.example.org/sub LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$dummy
[ "$(cat "$work/state/base_url")" = https://moodle.example.org/sub ] && good "external base_url stored" || bad "base_url not stored"
[ "$(stat -c %a "$work/state/token")" = 600 ] && good "token file is 0600" || bad "token file readable by others"
run refused "external over plain http"         external LOAD_EXT_BASE_URL=http://moodle.example.org LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$dummy
run refused "external URL with credentials"    external "LOAD_EXT_BASE_URL=https://user:pw@moodle.example.org" LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$dummy
run refused "external URL with a query"        external "LOAD_EXT_BASE_URL=https://moodle.example.org/?x=1" LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$dummy
run refused "external without the secret"     external LOAD_EXT_BASE_URL=https://moodle.example.org LOAD_EXT_VERSIONID=42
run refused "external URL with a quote"        external "LOAD_EXT_BASE_URL=https://x.example'/" LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$dummy
run refused "external URL with substitution"   external "LOAD_EXT_BASE_URL=https://x.example/\$(id)" LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$dummy
run refused "external file URL"                external LOAD_EXT_BASE_URL=file:///etc LOAD_EXT_VERSIONID=42 LOAD_EXT_TOKEN=$dummy
run refused "external version not a number"    external LOAD_EXT_BASE_URL=https://x.example LOAD_EXT_VERSIONID=4x LOAD_EXT_TOKEN=$dummy
run refused "external token with shell syntax" external LOAD_EXT_BASE_URL=https://x.example LOAD_EXT_VERSIONID=42 "LOAD_EXT_TOKEN=\$(id)aaaaaaaaaaaaaaaaaaaaaaaaaa"
run refused "unknown subcommand"               launch

# ── Seed output: the token ends up in one 0600 file and nowhere else ──────
seed() { # seed <base url>
    rm -rf "$work/state"; mkdir -p "$work/state"
    (umask 077 && printf "export BASE_URL='%s'\nexport TOKEN='%s'\nexport CMID='7'\nexport VERSIONID='3'\nexport MEDIABYTES='2097152'\nexport CUES='50'\n# Seeded\n" \
        "$1" "$dummy" > "$work/state/seed.env")
}
seed http://127.0.0.1:8000
run ok      "seed output ingested"             "ingest-seed $work/state/seed.env" MOODLE_WWWROOT=http://127.0.0.1:8000
[ ! -e "$work/state/seed.env" ] && good "seed.env removed after ingest" || bad "seed.env still present"
holders=$(grep -rl "$dummy" "$work/state" | sed "s|$work/state/||" | tr '\n' ' ')
[ "$holders" = "token " ] && good "only state/token holds the token" || bad "token found in: $holders"
[ "$(stat -c %a "$work/state/token")" = 600 ] && good "token file is 0600 after ingest" || bad "token file mode $(stat -c %a "$work/state/token")"
seed http://10.0.0.5:8000
run refused "selfcontained target off loopback" "ingest-seed $work/state/seed.env" MOODLE_WWWROOT=http://10.0.0.5:8000
seed http://127.0.0.1:8000
run refused "seed reports another base URL"    "ingest-seed $work/state/seed.env" MOODLE_WWWROOT=http://127.0.0.1:8001
[ ! -e "$work/state/seed.env" ] && good "seed.env removed also when refused" || bad "seed.env left behind on refusal"

# ── Preflight against stubs: POST only, no token in argv/URL, same origin ─
realcurl=$(command -v curl)
mkdir -p "$work/bin"
cat > "$work/bin/curl" <<SH
#!/bin/bash
printf '%s\n' "\$*" >> "$work/curl.argv"
exec "$realcurl" "\$@"
SH
chmod 700 "$work/bin/curl"

stub() { # stub <name> <mode> [foreign base] -> sets stubport
    local name=$1 mode=$2 foreign=${3:-http://127.0.0.1:9}
    rm -f "$work/$name.port"
    python3 -I "$loaddir/stub_moodle.py" --port-file "$work/$name.port" --log "$work/requests.log" \
        --token "$dummy" --mode "$mode" --foreign "$foreign" --name "$name" &
    pids+=($!)
    for _ in $(seq 1 50); do [ -s "$work/$name.port" ] && break; sleep 0.1; done
    stubport=$(cat "$work/$name.port")
}
stub foreign same
foreignport=$stubport
declare -A port
for mode in same foreign port redirect badpath; do
    stub "t$mode" "$mode" "http://127.0.0.1:$foreignport"
    port[$mode]=$stubport
done
: > "$work/requests.log"; : > "$work/curl.argv"

preflight() { # preflight <expect> <label> <port>
    seed "http://127.0.0.1:$3"
    env -i PATH="$work/bin:$PATH" LOAD_STATE="$work/state" MOODLE_WWWROOT="http://127.0.0.1:$3" \
        bash "$script" ingest-seed "$work/state/seed.env" > /dev/null 2>&1 || { bad "$2: ingest failed"; return; }
    run "$1" "$2" preflight LOAD_REQUIRE_MEDIUM=1
}
preflight ok      "preflight: content and medium from the target itself" "${port[same]}"
preflight refused "preflight: media URL on a foreign origin is refused" "${port[foreign]}"
preflight refused "preflight: media URL on another port is refused" "${port[port]}"
preflight refused "preflight: redirect of the content read is not followed" "${port[redirect]}"
preflight refused "preflight: media URL outside mod_elang media is refused" "${port[badpath]}"

python3 -I - "$work/requests.log" "${port[same]}" <<'PY' && good "stub log: every token-bearing request was a POST to the target, the foreign origin got none" \
    || bad "stub log shows a token outside a POST body or a request to the foreign origin"
import json, sys
log, same = sys.argv[1], sys.argv[2]
entries = [json.loads(line) for line in open(log)]
ok = entries and all(not e["token_in_url"] for e in entries)
ok = ok and all(e["method"] == "POST" for e in entries if e["token_in_body"])
ok = ok and not any(e["server"] == "foreign" for e in entries)
ok = ok and any(e["server"] == "tsame" and e["path"].startswith("/webservice/pluginfile.php/") and e["token_in_body"] for e in entries)
sys.exit(0 if ok else 1)
PY
grep -q "$dummy" "$work/curl.argv" && bad "the token appeared on curl's command line" \
    || good "the token never appeared on curl's command line ($(wc -l < "$work/curl.argv") curl calls)"

# ── k6 and JMeter get the token from a file ───────────────────────────────
seed "http://127.0.0.1:${port[same]}"
env -i PATH="$PATH" LOAD_STATE="$work/state" MOODLE_WWWROOT="http://127.0.0.1:${port[same]}" \
    bash "$script" ingest-seed "$work/state/seed.env" > /dev/null 2>&1
cat > "$work/bin/k6" <<SH
#!/bin/bash
{ printf 'ARGV %s\n' "\$*"; env | sed 's/^/ENV /'; } > "$work/k6.call"
SH
cat > "$work/bin/jmeter" <<SH
#!/bin/bash
printf 'ARGV %s\n' "\$*" > "$work/jmeter.call"
while [ \$# -gt 0 ]; do
    case "\$1" in
        -q) printf 'PROPS %s %s\n' "\$(stat -c %a "\$2")" "\$(cat "\$2")" >> "$work/jmeter.call"; shift ;;
        -l) jtl=\$2; shift ;;
    esac
    shift
done
{
    echo 'timeStamp,elapsed,label,responseCode,responseMessage,threadName,dataType,success,failureMessage,bytes,sentBytes,grpThreads,allThreads,URL,Latency,IdleTime,Connect'
    for i in \$(seq 1 25); do
        echo "1,30,get_version_content,200,OK,t,text,true,,10,10,1,1,http://127.0.0.1:1/webservice/rest/server.php,30,0,1"
        echo "1,20,media_range,206,Partial,t,bin,true,,65536,10,1,1,http://127.0.0.1:1/webservice/pluginfile.php/5/mod_elang/media/1/lesson.mp4,20,0,1"
    done
} > "\$jtl"
SH
chmod 700 "$work/bin/k6" "$work/bin/jmeter"
mkdir -p "$work/results"
run ok "run-k6 starts k6" run-k6 LOAD_PLAN=plan.js LOAD_OUT="$work/results" LEARNERS=25 WINDOW=90 ROLE=gate P95=800 P95_TARGET=300 \
    TOKEN=$dummy
grep -q "$dummy" "$work/k6.call" && bad "k6 received the token in argv or environment" \
    || good "k6: token neither in argv nor in the environment (an inherited TOKEN is removed)"
grep -q "^ENV TOKEN_FILE=$work/state/token$" "$work/k6.call" && good "k6 reads the token from the 0600 file" || bad "k6 got no TOKEN_FILE"
run ok "run-jmeter starts JMeter and judges its samples" run-jmeter LOAD_PLAN=plan.jmx LOAD_OUT="$work/results" \
    THREADS=5 RAMPUP=10 LOOPS=5 ARRIVALS=16.67 LATENCY_ASSERTION=800 LOAD_REQUIRE_MEDIUM=1
grep "^ARGV" "$work/jmeter.call" | grep -q "$dummy" && bad "JMeter received the token in argv" \
    || good "JMeter: token not in argv"
grep -q "^PROPS 600 token=$dummy$" "$work/jmeter.call" && good "JMeter: token in a 0600 property file (-q)" || bad "JMeter property file wrong: $(grep PROPS "$work/jmeter.call")"
[ ! -e "$work/state/jmeter-secret.properties" ] && good "JMeter property file removed after the run" || bad "JMeter property file left behind"

# ── sanitize: no trace of the token in artefacts ──────────────────────────
mkdir -p "$work/artefacts/report/content"
other=fedcba9876543210fedcba9876543210
printf 'URL,http://127.0.0.1/webservice/rest/server.php?wstoken=%s&x=1\n' "$dummy" > "$work/artefacts/results.jtl"
printf '<td>%s</td><td>token=%s</td>\n' "$dummy" "$other" > "$work/artefacts/report/content/index.html"
printf 'jmeter log mentions %s\n' "$dummy" > "$work/artefacts/jmeter.log"
printf 'nothing secret\n' > "$work/artefacts/context.txt"
run ok "sanitize cleans the artefacts" "sanitize $work/artefacts"
if grep -rq -e "$dummy" -e "$other" "$work/artefacts"; then bad "a token survived sanitize"; else good "no token (exact or token=-shaped) left in any artefact"; fi
grep -q "nothing secret" "$work/artefacts/context.txt" && good "files without a token are unchanged" || bad "sanitize damaged a clean file"
run refused "sanitize without a directory" "sanitize $work/missing"

# ── check_jtl.py: the samples decide ──────────────────────────────────────
jtl() { # jtl <file> <content rows> <media rows> [failure message] [url suffix]
    {
        echo 'timeStamp,elapsed,label,responseCode,responseMessage,threadName,dataType,success,failureMessage,bytes,sentBytes,grpThreads,allThreads,URL,Latency,IdleTime,Connect'
        local i
        for i in $(seq 1 "$2"); do
            if [ "$i" = 1 ] && [ -n "${4:-}" ]; then
                echo "1,30,get_version_content,200,OK,t,text,false,$4,10,10,1,1,http://h/webservice/rest/server.php${5:-},30,0,1"
            else
                echo "1,30,get_version_content,200,OK,t,text,true,,10,10,1,1,http://h/webservice/rest/server.php${5:-},30,0,1"
            fi
        done
        for i in $(seq 1 "$3"); do
            echo "1,20,media_range,206,P,t,bin,true,,65536,10,1,1,http://h/webservice/pluginfile.php/5/mod_elang/media/1/a.mp4,20,0,1"
        done
    } > "$1"
}
judge() { # judge <expect 0|1> <label> <file> <sessions>
    python3 -I "$loaddir/check_jtl.py" "$3" --sessions "$4" --require-medium 1 > "$work/judge.out" 2>&1
    local rc=$?
    [ "$rc" -eq "$1" ] && good "check_jtl: $2 (exit $rc)" || { bad "check_jtl: $2 (exit $rc, expected $1)"; sed 's/^/        /' "$work/judge.out"; }
}
jtl "$work/a.jtl" 200 200;                  judge 0 "200 sessions with content and medium" "$work/a.jtl" 200
jtl "$work/b.jtl" 200 150;                  judge 1 "media requests missing" "$work/b.jtl" 200
jtl "$work/c.jtl" 190 190;                  judge 1 "sessions missing" "$work/c.jtl" 200
jtl "$work/d.jtl" 200 200 "ELANG_EXCEPTION: x"; judge 1 "one Moodle exception" "$work/d.jtl" 200
jtl "$work/e.jtl" 200 200 "ELANG_CONTENT: 49 cues"; judge 1 "one wrong content" "$work/e.jtl" 200
jtl "$work/f.jtl" 200 200 "" "?wstoken=x"; judge 1 "a token parameter in a recorded URL" "$work/f.jtl" 200
: > "$work/g.jtl";                          judge 1 "an empty result file" "$work/g.jtl" 200

if [ $failures -ne 0 ]; then
    echo "$failures load-site fixture(s) failed."
    exit 1
fi
echo "All load-site fixtures passed."
