#!/bin/bash
# Shared bootstrap of the two load-test workflows (load-k6.yml, load-jmeter.yml).
#
#   load-site.sh resolve       validate the dispatch inputs, derive the run shape
#   load-site.sh install-seed  build a fresh Moodle, install the plugin, seed it
#   load-site.sh ingest-seed   take the seed's output apart (used by install-seed)
#   load-site.sh external      take the target of an existing site (external mode;
#                              hardened, but the workflows do not offer it, #51)
#   load-site.sh serve         start PHP's built-in server and wait for it
#   load-site.sh preflight     prove the seeded target answers: content and medium
#   load-site.sh run-k6        run the k6 plan against the stored target
#   load-site.sh run-jmeter    run the JMeter plan and check its samples
#   load-site.sh sanitize DIR  remove every trace of the token from DIR
#
# Every input arrives through the environment, never through text the workflow
# pastes into a script: a dispatch input is untrusted metadata (#51, BR-01.01).
# Each value is checked against an allowlist before anything uses it.
#
# The credential (#51): the web-service token lives in one file in $LOAD_STATE,
# readable by this user only. It is never on a command line (curl reads it with
# @file, k6 with open(), JMeter from a 0600 property file), never in a URL (every
# request that carries it is a POST), only ever sent to the origin of the stored
# base URL (a media URL from the response must have exactly that origin, and no
# redirect is followed), and every artefact passes `sanitize` before upload.
# The selfcontained target is bound to the loopback interface over http; an
# external target must be https.
set -euo pipefail

state=${LOAD_STATE:?LOAD_STATE must name a directory}
mkdir -p "$state"
chmod 700 "$state"
here=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)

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
    case "$mode" in
        selfcontained) ;;
        external)
            # Hardened (https only, origin-bound token), but not offered until the
            # owner releases it: it would hand a long-lived token of a real site
            # to a workflow run (#51, mandate: no external mode before then).
            fail "Der Modus 'external' ist gesperrt, bis der Owner ihn freigibt (#51). Nur 'selfcontained' ist zulaessig."
            ;;
        *) fail "Unbekannter Modus '${mode:0:40}'." ;;
    esac
    local p95 p95target
    number p95 p95 "${LOAD_P95:-800}" 1 600000
    number p95target p95target "${LOAD_P95TARGET:-300}" 1 600000

    # One table for both tools (docs/dev/load-testing.md): how many learners
    # arrive, over how many seconds, on a 50-cue exercise. The window is the
    # profile duration; k6 and JMeter both take it from here.
    local learners window role
    case "$scenario" in
        smoke)       learners=25   window=90  role=gate ;;
        classroom)   learners=200  window=180 role=diagnostic ;;
        lecturehall) learners=2000 window=180 role=diagnostic ;;
        custom)
            number learners learners "${LOAD_CUSTOM_LEARNERS:-}" 1 10000
            number window window "${LOAD_CUSTOM_WINDOW:-}" 10 3600
            role=diagnostic
            ;;
        *) fail "Unbekanntes Szenario '${scenario:0:40}'." ;;
    esac

    if [ "$scenario" != smoke ]; then
        echo "::warning::Szenario '$scenario' im Modus 'selfcontained': Die Zahlen beschreiben" \
            "den GitHub-Runner (php -S), nicht eine produktive Installation - siehe docs/dev/load-testing.md."
    fi

    output mode "$mode"
    output scenario "$scenario"
    output learners "$learners"
    output window "$window"
    output cues 50
    output role "$role"
    output p95 "$p95"
    output p95target "$p95target"

    if [ "$tool" = jmeter ]; then
        # JMeter paces arrivals with a throughput timer; the threads only
        # provide parallelism, and more than ten fire an opening burst before
        # the timer can act. threads x loops must be exactly the learners, so
        # the thread count is the largest divisor of the learners up to ten:
        # the plan then runs exactly one session per learner, and the sample
        # counts can be checked exactly afterwards.
        local threads=1 loops candidate
        for candidate in 10 9 8 7 6 5 4 3 2 1; do
            if ((learners % candidate == 0)); then threads=$candidate; break; fi
        done
        loops=$((learners / threads))
        output threads "$threads"
        output loops "$loops"
        output rampup 10
        # Sessions per minute over the arrival window, two decimals.
        output arrivals "$(awk -v l="$learners" -v w="$window" 'BEGIN { printf "%.2f", l * 60 / w }')"
        # A DurationAssertion marks a slow sample as failed: right for a gate,
        # wrong for a cliff test. Diagnostic runs move the limit out of reach.
        if [ "$role" = gate ]; then output latencyassertion "$p95"; else output latencyassertion 3600000; fi
    fi
}

# Read "export KEY='value'" lines without evaluating them.
seedvalue() {
    sed -n "s/^export $1='\([^']*\)'\$/\1/p" "$2" | head -n 1
}

# store_target <scope> <base url> <version id> <token file>
#   scope loopback: http://127.0.0.1:<port> and nothing else (the selfcontained site)
#   scope https:    https://<host>[:port][/path] (an external site)
store_target() {
    local scope=$1 baseurl=$2 versionid=$3 tokenfile=$4 token
    case "$scope" in
        loopback)
            [[ $baseurl =~ ^http://127\.0\.0\.1:[0-9]{2,5}$ ]] \
                || fail "Die selbstenthaltene Site muss http://127.0.0.1:<Port> sein, der Token verlaesst den Runner nicht."
            ;;
        https)
            [[ $baseurl =~ ^https://[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?(:[0-9]{1,5})?(/[A-Za-z0-9._~-]+)*/?$ ]] \
                || fail "Eine externe Basis-URL muss https:// mit Hostname sein (kein http, keine Zugangsdaten, keine Query)."
            ;;
        *) fail "Unbekannter Zielbereich '$scope'." ;;
    esac
    [[ $versionid =~ ^[1-9][0-9]{0,17}$ ]] || fail "Die Versions-ID muss eine positive ganze Zahl sein."
    token=$(cat "$tokenfile")
    [[ $token =~ ^[A-Za-z0-9]{32}$ ]] || fail "Das Token hat nicht die Form eines Moodle-Webservice-Tokens."
    if [ "${GITHUB_ACTIONS:-}" = true ]; then echo "::add-mask::$token"; fi
    (umask 077 && printf '%s' "$token" > "$state/token")
    printf '%s' "${baseurl%/}" > "$state/base_url"
    printf '%s' "$scope" > "$state/scope"
    printf '%s' "$versionid" > "$state/versionid"
}

# ingest_seed <seed output file>: the seed prints export lines, the token among
# them. They are written under umask 077; the token moves to its own 0600 file,
# the rest to plain files, and the seed output is deleted — no file with the
# token in it survives besides $state/token.
ingest_seed() {
    local seed=$1 wwwroot=${MOODLE_WWWROOT:?} baseurl versionid cmid mediabytes cues
    baseurl=$(seedvalue BASE_URL "$seed")
    versionid=$(seedvalue VERSIONID "$seed")
    cmid=$(seedvalue CMID "$seed")
    mediabytes=$(seedvalue MEDIABYTES "$seed")
    cues=$(seedvalue CUES "$seed")
    (umask 077 && seedvalue TOKEN "$seed" > "$state/token.new")
    rm -f "$seed"
    [ "$baseurl" = "$wwwroot" ] || fail "Der Seed meldet eine andere Basis-URL als die installierte Site."
    [[ $cmid =~ ^[1-9][0-9]*$ ]] || fail "Der Seed hat keine Kursmodul-ID geliefert."
    [[ $mediabytes =~ ^[1-9][0-9]*$ ]] || fail "Der Seed hat kein Medium veroeffentlicht."
    [[ $cues =~ ^[1-9][0-9]*$ ]] || fail "Der Seed hat keine Untertitelzahl geliefert."
    store_target loopback "$baseurl" "$versionid" "$state/token.new"
    rm -f "$state/token.new"
    printf '%s' "$cmid" > "$state/cmid"
    printf '%s' "$mediabytes" > "$state/mediabytes"
    printf '%s' "$cues" > "$state/cues"
    echo "Seed: Version $versionid, Kursmodul $cmid, $cues Untertitel, Medium $mediabytes Bytes."
}

install_seed() {
    local branch=${MOODLE_BRANCH:?} wwwroot=${MOODLE_WWWROOT:?} cues
    number cues cues "${LOAD_CUES:-50}" 1 4000
    [ -d plugin ] || fail "Der Plugin-Checkout fehlt im Verzeichnis 'plugin'."
    # The database and the Moodle source default to what the workflows
    # provide (service container, upstream repository); both can be pointed
    # elsewhere to run this bootstrap locally.
    local dbport=${MOODLE_DBPORT:-5432} dbname=${MOODLE_DBNAME:-moodle}
    local dataroot=${MOODLE_DATAROOT:-/tmp/moodledata}
    git clone --quiet --depth 1 --branch "$branch" "${MOODLE_REPO:-https://github.com/moodle/moodle.git}" moodle
    local moddir=moodle/mod
    [ -d moodle/public ] && moddir=moodle/public/mod
    rm -rf "$moddir/elang"
    mkdir -p "$moddir" "$dataroot"
    cp -a plugin "$moddir/elang"
    rm -rf "$moddir/elang/.git"
    (
        cd moodle
        php admin/cli/install.php \
            --non-interactive --agree-license \
            --dbtype=pgsql --dbhost=127.0.0.1 --dbport="$dbport" --dbname="$dbname" \
            --dbuser=moodle --dbpass=moodle \
            --wwwroot="$wwwroot" --dataroot="$dataroot" \
            --fullname="CI" --shortname="CI" \
            --adminpass="Admin!23" --adminemail=ci@example.invalid > "$state/install.log" 2>&1 \
            || { tail -40 "$state/install.log"; fail "Die Moodle-Installation ist fehlgeschlagen."; }
        tail -1 "$state/install.log"
        # Only the export lines go to the file, created readable by this user
        # only; the seed reports every problem on stderr.
        (umask 077 && php "${moddir#moodle/}/elang/tests/load/seed_large.php" "$cues" > "$state/seed.env") \
            || fail "Das Seeding ist fehlgeschlagen (Meldung siehe oben)."
    )
    ingest_seed "$state/seed.env"
}

external() {
    [ -n "${LOAD_EXT_BASE_URL:-}" ] || fail "Im Modus 'external' muss base_url angegeben werden."
    [ -n "${LOAD_EXT_VERSIONID:-}" ] || fail "Im Modus 'external' muss versionid angegeben werden."
    [ -n "${LOAD_EXT_TOKEN:-}" ] || fail "Im Modus 'external' muss das Repository-Secret ELANG_LOAD_TOKEN gesetzt sein."
    (umask 077 && printf '%s' "$LOAD_EXT_TOKEN" > "$state/token.new")
    store_target https "$LOAD_EXT_BASE_URL" "$LOAD_EXT_VERSIONID" "$state/token.new"
    rm -f "$state/token.new"
    echo "Ziel: $(cat "$state/base_url"), Version $(cat "$state/versionid")."
}

serve() {
    # Multiple workers so parallel requests do not serialise. Bound to
    # 127.0.0.1: the built-in server listens on one address, and "localhost"
    # may resolve to ::1.
    local port=${MOODLE_PORT:-8000} code=000 docroot=moodle
    [ -d moodle/public ] && docroot=moodle/public
    PHP_CLI_SERVER_WORKERS=8 nohup php -S "127.0.0.1:$port" -t "$docroot" > /tmp/moodle-server.log 2>&1 &
    for _ in $(seq 1 40); do
        code=$(curl -s --noproxy '*' -o /dev/null -w '%{http_code}' --max-time 20 "http://127.0.0.1:$port/login/index.php" || true)
        [ "$code" = 200 ] && return 0
        sleep 3
    done
    tail -50 /tmp/moodle-server.log || true
    fail "Der Moodle-Testserver ist nicht erreichbar geworden (letzter HTTP-Status: $code)."
}

# The curl options every request to the target uses: no redirect is followed
# (a redirect would carry the POST body, token included, elsewhere), only the
# protocol of the stored scope, and the loopback site never through a proxy.
curlopts() {
    local -n _opts=$1
    _opts=(-s --max-redirs 0 --max-time 60)
    if [ "$(cat "$state/scope")" = loopback ]; then
        _opts+=(--proto '=http' --noproxy '*')
    else
        _opts+=(--proto '=https')
    fi
}

# media_path <media url> <base url>: sets media_rest to the path below
# pluginfile.php when the URL has exactly the origin and prefix of the base
# URL; refuses everything else. Not called in a command substitution, so a
# refusal stops the script with its message.
media_path() {
    local url=$1 base=$2
    case "$url" in
        "$base/pluginfile.php/"*) media_rest=${url#"$base/pluginfile.php/"} ;;
        *) fail "Die Medien-URL hat nicht den Ursprung der Basis-URL; das Token wird nicht dorthin gesendet." ;;
    esac
    [[ $media_rest =~ ^[0-9]+/mod_elang/media/[0-9]+/[A-Za-z0-9._%-]+$ ]] \
        || fail "Die Medien-URL hat nicht die Form eines mod_elang-Mediums."
}

preflight() {
    local baseurl versionid code opts=() body media
    baseurl=$(cat "$state/base_url")
    versionid=$(cat "$state/versionid")
    curlopts opts
    code=$(curl "${opts[@]}" -o /dev/null -w '%{http_code}' "$baseurl/login/index.php" || true)
    [ "$code" = 200 ] || fail "Ziel ist nicht erreichbar (HTTP $code): $baseurl"

    # The read the load plan repeats, once, as the plans send it: a POST with
    # the token in the body. A Moodle web-service error is HTTP 200 with an
    # "exception" field, so the body decides.
    body=$(curl "${opts[@]}" -f "$baseurl/webservice/rest/server.php" \
        --data-urlencode "wstoken@$state/token" \
        --data-urlencode wsfunction=mod_elang_get_version_content \
        --data-urlencode moodlewsrestformat=json \
        --data-urlencode "versionid=$versionid") || fail "Der Inhaltsabruf ist gescheitert."
    PREFLIGHT_BODY=$body python3 -I - "$versionid" "${LOAD_REQUIRE_MEDIUM:-0}" "$(cat "$state/cues" 2>/dev/null || echo 0)" \
        > "$state/preflight" <<'PY' || fail "Der Inhaltsabruf liefert nicht den erwarteten Inhalt (siehe oben)."
import json, os, sys
versionid, needmedium, cues = int(sys.argv[1]), sys.argv[2] == '1', int(sys.argv[3])
try:
    body = json.loads(os.environ['PREFLIGHT_BODY'])
except ValueError:
    sys.exit(print('Antwort ist kein JSON.', file=sys.stderr) or 1)
if not isinstance(body, dict) or 'exception' in body:
    sys.exit(print('Moodle-Exception: ' + str(body.get('errorcode') if isinstance(body, dict) else '?'), file=sys.stderr) or 1)
got = body.get('cues')
if not isinstance(got, list) or not got:
    sys.exit(print('Keine Untertitel in der Antwort.', file=sys.stderr) or 1)
if body.get('versionid') != versionid or body.get('status') != 'published':
    sys.exit(print('Falsche Version oder nicht veroeffentlicht.', file=sys.stderr) or 1)
if cues and len(got) != cues:
    sys.exit(print(f'{len(got)} Untertitel statt der geseedeten {cues}.', file=sys.stderr) or 1)
url = body.get('mediafileurl') or ''
if needmedium and not url:
    sys.exit(print('Die Version hat kein Medium als Datei.', file=sys.stderr) or 1)
print(len(got))
print(url)
PY
    echo "Inhalt: $(sed -n 1p "$state/preflight") Untertitel."
    media=$(sed -n 2p "$state/preflight")
    [ -n "$media" ] || { echo "Medium: keines als Datei."; return 0; }

    # The same Range request the plans send: token endpoint, token in the body,
    # and only to the origin of the base URL.
    local media_rest headers="$state/media.headers" range expected size
    media_path "$media" "$baseurl"
    code=$(curl "${opts[@]}" -o "$state/media.part" -D "$headers" -w '%{http_code}' \
        -H 'Range: bytes=0-65535' --data-urlencode "token@$state/token" \
        "$baseurl/webservice/pluginfile.php/$media_rest" || true)
    [ "$code" = 206 ] || fail "Der Medienabruf mit Range liefert HTTP $code statt 206."
    range=$(tr -d '\r' < "$headers" | sed -n 's/^[Cc]ontent-[Rr]ange: *//p' | head -n 1)
    size=$(stat -c %s "$state/media.part")
    rm -f "$state/media.part"
    [ "$size" = 65536 ] || fail "Der Medienabruf lieferte $size Bytes statt 65536."
    if [ -f "$state/mediabytes" ]; then
        expected="bytes 0-65535/$(cat "$state/mediabytes")"
        [ "$range" = "$expected" ] || fail "Content-Range '$range' statt '$expected'."
    else
        [[ $range =~ ^bytes\ 0-65535/[0-9]+$ ]] || fail "Ungueltiger Content-Range '$range'."
    fi
    echo "Medium: HTTP 206, $range, $size Bytes."
}

run_k6() {
    local plan=${LOAD_PLAN:-plugin/tests/load/elang-read-endpoints.k6.js}
    local out=${LOAD_OUT:-.}
    # k6 reads the token from its file (TOKEN_FILE, open() in the init
    # context): it is in neither the command line nor the environment.
    env -u TOKEN \
        BASE_URL="$(cat "$state/base_url")" \
        TOKEN_FILE="$state/token" \
        VERSIONID="$(cat "$state/versionid")" \
        EXPECTED_CUES="$(cat "$state/cues" 2>/dev/null || echo 0)" \
        MEDIABYTES="$(cat "$state/mediabytes" 2>/dev/null || echo 0)" \
        REQUIRE_MEDIUM="${LOAD_REQUIRE_MEDIUM:-0}" \
        LEARNERS="${LEARNERS:?}" ARRIVAL_WINDOW="${WINDOW:?}" ROLE="${ROLE:?}" \
        P95="${P95:?}" P95_TARGET="${P95_TARGET:?}" \
        k6 run --quiet --summary-export="$out/k6-summary.json" "$plan"
}

run_jmeter() {
    local plan=${LOAD_PLAN:-plugin/tests/load/elang-read-endpoints.jmx}
    local out=${LOAD_OUT:-.} props="$state/jmeter-secret.properties" baseurl scheme host port path
    baseurl=$(cat "$state/base_url")
    [[ $baseurl =~ ^(https?)://([A-Za-z0-9.-]+)(:([0-9]+))?(/.*)?$ ]] || fail "Basis-URL nicht zerlegbar."
    scheme=${BASH_REMATCH[1]} host=${BASH_REMATCH[2]} port=${BASH_REMATCH[4]} path=${BASH_REMATCH[5]}
    [ -n "$port" ] || port=$([ "$scheme" = https ] && echo 443 || echo 80)
    # The token goes to JMeter as a property file readable by this user only
    # (-q); the plan reads it with __P(token) and sends it as a POST field. The
    # file is removed when JMeter ends, also on failure.
    (umask 077 && printf 'token=%s\n' "$(cat "$state/token")" > "$props")
    trap 'rm -f "$props"' RETURN
    jmeter -n -t "$plan" -q "$props" \
        -Jprotocol="$scheme" -Jhost="$host" -Jport="$port" -Jbasepath="$path" \
        -Jversionid="$(cat "$state/versionid")" \
        -Jcues="$(cat "$state/cues" 2>/dev/null || echo 0)" \
        -Jmediabytes="$(cat "$state/mediabytes" 2>/dev/null || echo 0)" \
        -Jthreads="${THREADS:?}" -Jrampup="${RAMPUP:?}" -Jloops="${LOOPS:?}" \
        -Jarrivals_per_minute="${ARRIVALS:?}" -Jlatency_assertion="${LATENCY_ASSERTION:?}" \
        -j "$out/jmeter.log" -l "$out/jmeter-results.jtl" -e -o "$out/jmeter-report"
    python3 -I "$here/../../tests/load/check_jtl.py" "$out/jmeter-results.jtl" \
        --sessions "$((THREADS * LOOPS))" --require-medium "${LOAD_REQUIRE_MEDIUM:-0}"
}

# sanitize <dir>: replace every occurrence of the token, and anything shaped
# like a token next to a token parameter, with a marker; then prove none is
# left. Run on every artefact directory before it is uploaded.
sanitize() {
    local dir=${1:?Verzeichnis fehlt}
    [ -d "$dir" ] || fail "Kein Verzeichnis: $dir"
    python3 -I - "$state/token" "$dir" <<'PY' || fail "Die Artefakte enthalten nach der Bereinigung noch ein Token."
import os, pathlib, re, sys
tokenfile, root = sys.argv[1], pathlib.Path(sys.argv[2])
token = pathlib.Path(tokenfile).read_bytes().strip() if os.path.exists(tokenfile) else b''
generic = re.compile(rb'((?:ws)?token=)[A-Za-z0-9]{32}')
redacted = 0
for path in sorted(p for p in root.rglob('*') if p.is_file()):
    data = path.read_bytes()
    clean = data.replace(token, b'[REDACTED]') if token else data
    clean = generic.sub(rb'\1[REDACTED]', clean)
    if clean != data:
        redacted += 1
        path.write_bytes(clean)
left = [str(p) for p in root.rglob('*') if p.is_file()
        and ((token and token in p.read_bytes()) or generic.search(p.read_bytes()))]
print(f'Bereinigt: {redacted} Datei(en) geaendert, {len(left)} mit Token verblieben.')
sys.exit(1 if left else 0)
PY
}

case "${1:-}" in
    resolve) resolve ;;
    install-seed) install_seed ;;
    ingest-seed) ingest_seed "${2:?Seed-Datei fehlt}" ;;
    external) external ;;
    serve) serve ;;
    preflight) preflight ;;
    run-k6) run_k6 ;;
    run-jmeter) run_jmeter ;;
    sanitize) sanitize "${2:-}" ;;
    *) fail "Aufruf: load-site.sh resolve|install-seed|ingest-seed|external|serve|preflight|run-k6|run-jmeter|sanitize" ;;
esac
