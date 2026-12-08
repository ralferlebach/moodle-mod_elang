#!/bin/bash
# Shared bootstrap of the two load-test workflows (load-k6.yml, load-jmeter.yml).
#
#   load-site.sh resolve       validate the dispatch inputs, derive the run shape
#   load-site.sh install-seed  build a fresh Moodle, install the plugin, seed it
#   load-site.sh external      take the target of an existing site (external mode)
#   load-site.sh serve         start PHP's built-in server and wait for it
#   load-site.sh preflight     prove the seeded target answers: content and medium
#
# Every input arrives through the environment, never through text the workflow
# pastes into a script: a dispatch input is untrusted metadata (#51, BR-01.01).
# Each value is checked against an allowlist before anything uses it.
#
# The target is handed from step to step through files in $LOAD_STATE rather
# than through step outputs: base_url and versionid as plain files, the token in
# a file only this user can read. Nothing here prints the token.
set -euo pipefail

state=${LOAD_STATE:?LOAD_STATE must name a directory}
mkdir -p "$state"
chmod 700 "$state"

fail() {
    echo "::error::$*"
    exit 1
}

# number <variable> <name> <value> <min> <max>: an unsigned decimal of at most
# six digits within [min, max], stored in <variable>. Not called in a command
# substitution, so a refusal stops the script with its message.
number() {
    local var=$1 name=$2 value=$3 min=$4 max=$5
    [[ $value =~ ^[0-9]{1,6}$ ]] || fail "$name muss eine ganze Zahl sein."
    ((10#$value >= min && 10#$value <= max)) || fail "$name muss zwischen $min und $max liegen (erhalten: $value)."
    printf -v "$var" '%d' "$((10#$value))"
}

output() {
    echo "$1=$2" >> "${GITHUB_OUTPUT:-/dev/null}"
}

resolve() {
    local tool=${LOAD_TOOL:?} mode=${LOAD_MODE:?} scenario=${LOAD_SCENARIO:?}
    case "$tool" in k6|jmeter) ;; *) fail "Unbekanntes Werkzeug '$tool'." ;; esac
    case "$mode" in selfcontained|external) ;; *) fail "Unbekannter Modus '${mode:0:40}'." ;; esac
    local p95 p95target
    number p95 p95 "${LOAD_P95:-800}" 1 600000
    number p95target p95target "${LOAD_P95TARGET:-300}" 1 600000

    # Two agreed shapes, both on a 50-cue exercise (docs/dev/load-testing.md).
    local learners duration role
    case "$scenario" in
        smoke)       learners=25   duration=90  role=gate ;;
        classroom)   learners=200  duration=120 role=diagnostic ;;
        lecturehall) learners=2000 duration=180 role=diagnostic ;;
        custom)
            if [ "$tool" = k6 ]; then
                number learners vus "${LOAD_CUSTOM_LOAD:-}" 1 10000
                number duration duration "${LOAD_CUSTOM_DURATION:-}" 1 3600
            else
                number learners threads "${LOAD_CUSTOM_LOAD:-}" 1 10000
                duration=0
            fi
            role=diagnostic
            ;;
        *) fail "Unbekanntes Szenario '${scenario:0:40}'." ;;
    esac

    # The self-contained site is PHP's built-in server on a shared four-core
    # runner. It answers a smoke run honestly and cannot answer the agreed
    # scenarios at all.
    if [ "$mode" = selfcontained ] && [ "$scenario" != smoke ]; then
        echo "::warning::Szenario '$scenario' im Modus 'selfcontained': Die Zahlen beschreiben" \
            "den GitHub-Runner, nicht das Plugin. Fuer classroom und lecturehall den Modus" \
            "'external' gegen eine echte Moodle-Installation verwenden - siehe docs/dev/load-testing.md."
    fi

    output mode "$mode"
    output scenario "$scenario"
    output learners "$learners"
    output cues 50
    output duration "$duration"
    output role "$role"
    output p95 "$p95"
    output p95target "$p95target"

    if [ "$tool" = jmeter ]; then
        # JMeter drives requests per thread instead of a plateau. Ten threads
        # are plenty: the throughput timer paces the arrivals, and a bigger
        # thread count fires an opening burst before the timer can act.
        local threads=10 window=180 loops
        if [ "$scenario" = custom ]; then
            number loops loops "${LOAD_CUSTOM_DURATION:-}" 1 100000
        else
            # Rounded up: integer division would lose learners silently.
            loops=$(((learners + threads - 1) / threads))
        fi
        echo "Sitzungen tatsaechlich: $((threads * loops)) (angefordert: $learners)"
        output threads "$threads"
        output loops "$loops"
        output rampup 30
        output arrivals $((learners * 60 / window))
        # A DurationAssertion marks a slow sample as failed: right for a gate,
        # wrong for a cliff test. Diagnostic runs move the limit out of reach.
        if [ "$role" = gate ]; then output latencyassertion "$p95"; else output latencyassertion 3600000; fi
    fi
}

# Read "export KEY='value'" lines without evaluating them.
seedvalue() {
    sed -n "s/^export $1='\([^']*\)'\$/\1/p" "$state/seed.env" | head -n 1
}

store_target() {
    local baseurl=$1 versionid=$2 token=$3
    [[ $baseurl =~ ^https?://[A-Za-z0-9.-]+(:[0-9]{1,5})?(/[A-Za-z0-9._~/-]*)?$ ]] \
        || fail "Die Basis-URL ist keine gueltige http(s)-Adresse."
    [[ $versionid =~ ^[1-9][0-9]{0,17}$ ]] || fail "Die Versions-ID muss eine positive ganze Zahl sein."
    [[ $token =~ ^[A-Za-z0-9]{32}$ ]] || fail "Das Token hat nicht die Form eines Moodle-Webservice-Tokens."
    echo "::add-mask::$token"
    printf '%s' "${baseurl%/}" > "$state/base_url"
    printf '%s' "$versionid" > "$state/versionid"
    (umask 077 && printf '%s' "$token" > "$state/token")
}

install_seed() {
    local branch=${MOODLE_BRANCH:?} wwwroot=${MOODLE_WWWROOT:?} cues
    number cues cues "${LOAD_CUES:-50}" 1 4000
    [ -d plugin ] || fail "Der Plugin-Checkout fehlt im Verzeichnis 'plugin'."
    # The database and the Moodle source default to what the workflows
    # provide (service container, upstream repository); both can be pointed
    # elsewhere to run this bootstrap locally.
    local dbport=${MOODLE_DBPORT:-5432} dbname=${MOODLE_DBNAME:-moodle}
    git clone --quiet --depth 1 --branch "$branch" "${MOODLE_REPO:-https://github.com/moodle/moodle.git}" moodle
    rm -rf moodle/mod/elang
    mkdir -p moodle/mod /tmp/moodledata
    cp -a plugin moodle/mod/elang
    rm -rf moodle/mod/elang/.git
    (
        cd moodle
        php admin/cli/install.php \
            --non-interactive --agree-license \
            --dbtype=pgsql --dbhost=127.0.0.1 --dbport="$dbport" --dbname="$dbname" \
            --dbuser=moodle --dbpass=moodle \
            --wwwroot="$wwwroot" --dataroot=/tmp/moodledata \
            --fullname="CI" --shortname="CI" \
            --adminpass="Admin!23" --adminemail=ci@example.invalid > "$state/install.log" 2>&1 \
            || { tail -40 "$state/install.log"; fail "Die Moodle-Installation ist fehlgeschlagen."; }
        tail -1 "$state/install.log"
        # Only the export lines go to the file; the seed reports every problem
        # on stderr, which stays visible in the log.
        php mod/elang/tests/load/seed_large.php "$cues" > "$state/seed.env" \
            || fail "Das Seeding ist fehlgeschlagen (Meldung siehe oben)."
    )
    local baseurl versionid cmid mediabytes
    baseurl=$(seedvalue BASE_URL)
    versionid=$(seedvalue VERSIONID)
    cmid=$(seedvalue CMID)
    mediabytes=$(seedvalue MEDIABYTES)
    [ "$baseurl" = "$wwwroot" ] || fail "Der Seed meldet eine andere Basis-URL als die installierte Site."
    [[ $cmid =~ ^[1-9][0-9]*$ ]] || fail "Der Seed hat keine Kursmodul-ID geliefert."
    [[ $mediabytes =~ ^[1-9][0-9]*$ ]] || fail "Der Seed hat kein Medium veroeffentlicht."
    store_target "$baseurl" "$versionid" "$(seedvalue TOKEN)"
    printf '%s' "$cmid" > "$state/cmid"
    printf '%s' "$mediabytes" > "$state/mediabytes"
    echo "Seed: Version $versionid, Kursmodul $cmid, Medium $mediabytes Bytes."
}

external() {
    [ -n "${LOAD_EXT_BASE_URL:-}" ] || fail "Im Modus 'external' muss base_url angegeben werden."
    [ -n "${LOAD_EXT_VERSIONID:-}" ] || fail "Im Modus 'external' muss versionid angegeben werden."
    [ -n "${LOAD_EXT_TOKEN:-}" ] || fail "Im Modus 'external' muss das Repository-Secret ELANG_LOAD_TOKEN gesetzt sein."
    store_target "$LOAD_EXT_BASE_URL" "$LOAD_EXT_VERSIONID" "$LOAD_EXT_TOKEN"
    echo "Ziel: $(cat "$state/base_url"), Version $(cat "$state/versionid")."
}

serve() {
    # Multiple workers so parallel requests do not serialise. Bound to
    # 127.0.0.1: the built-in server listens on one address, and "localhost"
    # may resolve to ::1.
    local port=${MOODLE_PORT:-8000} code=000
    PHP_CLI_SERVER_WORKERS=8 nohup php -S "127.0.0.1:$port" -t moodle > /tmp/moodle-server.log 2>&1 &
    for _ in $(seq 1 40); do
        code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "http://127.0.0.1:$port/login/index.php" || true)
        [ "$code" = 200 ] && return 0
        sleep 3
    done
    tail -50 /tmp/moodle-server.log || true
    fail "Der Moodle-Testserver ist nicht erreichbar geworden (letzter HTTP-Status: $code)."
}

preflight() {
    local baseurl versionid token code body mediaurl
    baseurl=$(cat "$state/base_url")
    versionid=$(cat "$state/versionid")
    token=$(cat "$state/token")
    code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$baseurl/login/index.php" || true)
    [ "$code" = 200 ] || fail "Ziel ist nicht erreichbar (HTTP $code): $baseurl"

    # The read the load plan repeats, once: a Moodle web-service error is HTTP
    # 200 with an "exception" field, so the body decides.
    body=$(curl -s --max-time 60 -G "$baseurl/webservice/rest/server.php" \
        --data-urlencode "wstoken=$token" \
        --data-urlencode wsfunction=mod_elang_get_version_content \
        --data-urlencode moodlewsrestformat=json \
        --data-urlencode "versionid=$versionid") || fail "Der Inhaltsabruf ist gescheitert."
    PREFLIGHT_BODY=$body python3 - "$versionid" "${LOAD_REQUIRE_MEDIUM:-0}" > "$state/preflight" <<'PY' \
        || fail "Der Inhaltsabruf liefert nicht den erwarteten Inhalt (siehe oben)."
import json, os, sys
versionid, needmedium = int(sys.argv[1]), sys.argv[2] == '1'
try:
    body = json.loads(os.environ['PREFLIGHT_BODY'])
except ValueError:
    sys.exit(print('Antwort ist kein JSON.', file=sys.stderr) or 1)
if 'exception' in body:
    sys.exit(print('Moodle-Exception: ' + str(body.get('errorcode')), file=sys.stderr) or 1)
cues = body.get('cues')
if not isinstance(cues, list) or not cues:
    sys.exit(print('Keine Untertitel in der Antwort.', file=sys.stderr) or 1)
url = body.get('mediafileurl') or ''
if needmedium and not url:
    sys.exit(print('Die Version hat kein Medium als Datei.', file=sys.stderr) or 1)
print(len(cues))
print(url)
PY
    echo "Inhalt: $(sed -n 1p "$state/preflight") Untertitel."
    mediaurl=$(sed -n 2p "$state/preflight")
    [ -n "$mediaurl" ] || { echo "Medium: keines als Datei."; return 0; }

    # The same Range request the plan sends, through the token endpoint.
    local headers="$state/media.headers" range expected
    mediaurl=${mediaurl/\/pluginfile.php\//\/webservice\/pluginfile.php\/}
    code=$(curl -s -o /dev/null -D "$headers" -w '%{http_code}' --max-time 60 \
        -H 'Range: bytes=0-65535' -G "$mediaurl" --data-urlencode "token=$token" || true)
    [ "$code" = 206 ] || fail "Der Medienabruf mit Range liefert HTTP $code statt 206."
    range=$(tr -d '\r' < "$headers" | sed -n 's/^[Cc]ontent-[Rr]ange: *//p' | head -n 1)
    if [ -f "$state/mediabytes" ]; then
        expected="bytes 0-65535/$(cat "$state/mediabytes")"
        [ "$range" = "$expected" ] || fail "Content-Range '$range' statt '$expected'."
    else
        [[ $range =~ ^bytes\ 0-[0-9]+/[0-9]+$ ]] || fail "Ungueltiger Content-Range '$range'."
    fi
    echo "Medium: HTTP 206, $range."
}

case "${1:-}" in
    resolve) resolve ;;
    install-seed) install_seed ;;
    external) external ;;
    serve) serve ;;
    preflight) preflight ;;
    *) fail "Aufruf: load-site.sh resolve|install-seed|external|serve|preflight" ;;
esac
