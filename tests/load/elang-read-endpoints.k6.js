// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

//
// k6 read-endpoint load test for mod_elang.
//
// One iteration is one learner session: open the exercise (the REST web service
// `mod_elang_get_version_content`), start the medium (a Range request through
// mod_elang_pluginfile) and, for half of the learners, replay it later. The run
// fails when the content or the medium is wrong, when requests fail, when k6
// could not start every session the profile asks for and — in the gate role —
// when the p95 latency passes the limit.
//
// Run against a disposable dev/staging site only. The CI workflow starts it
// through .github/scripts/load-site.sh run-k6; by hand:
//   k6 run elang-read-endpoints.k6.js -e BASE_URL=<wwwroot> -e TOKEN_FILE=<file> \
//       -e VERSIONID=<id> [-e EXPECTED_CUES=50 -e MEDIABYTES=<bytes> -e REQUIRE_MEDIUM=1]
//
// The token (#51): read from TOKEN_FILE, so it is on no command line; sent only
// in POST bodies, so it is in no URL, log line or summary; sent only to the
// origin of BASE_URL (a media URL from the response must have exactly that
// origin) and never along a redirect (maxRedirects 0).
//
// @package    mod_elang
// @copyright  2026 Ralf Erlebach
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
//

import http from 'k6/http';
import {sleep, check, fail} from 'k6';
import {Counter, Rate, Trend} from 'k6/metrics';

const BASE_URL = String(__ENV.BASE_URL || '').replace(/\/$/, '');
const TOKEN = __ENV.TOKEN_FILE ? open(__ENV.TOKEN_FILE).trim() : String(__ENV.TOKEN || '');
const VERSIONID = Number(__ENV.VERSIONID || 0);

/** Cues the seeded version has; 0 = do not check the count. */
const EXPECTED_CUES = Number(__ENV.EXPECTED_CUES || 0);
/** Size of the seeded medium in bytes; 0 = only check the shape of Content-Range. */
const MEDIABYTES = Number(__ENV.MEDIABYTES || 0);
/** 1 when the version must have a medium as a file (the selfcontained seed has one). */
const REQUIRE_MEDIUM = String(__ENV.REQUIRE_MEDIUM || '0') === '1';
/** The Range every media request asks for, and the bytes it must return. */
const RANGE_BYTES = 65536;

// A dedicated error rate and latency trend for the content read, so thresholds
// judge this endpoint specifically rather than every request k6 makes.
//
// Transport failures and Moodle exceptions are counted apart. They look the
// same in an aggregate error rate and mean opposite things: a connection the
// server dropped under load says something about capacity, while an HTTP 200
// carrying an "exception" field says the plugin answered wrongly no matter how
// many people were asking. Only the second is a defect.
const contentErrors = new Rate('elang_content_errors');
const httpErrors = new Rate('elang_http_errors');
const exceptionResponses = new Rate('elang_exception_responses');
// A read that arrived and parsed but is not the seeded version: wrong id, not
// published, wrong number of cues, a cue without its gap, a missing medium.
const contentMismatch = new Rate('elang_content_mismatch');
const contentLatency = new Trend('elang_content_latency', true);

// The share of reads that met the target. A **metric**, deliberately not a
// threshold: k6 has no notion of a threshold that only reports — any crossed
// threshold sets exit code 99. Expressing "should feel like this" as a
// threshold turned every acceptable run into a failed one.
const contentWithinTarget = new Rate('elang_content_within_target');

// The medium is served by mod_elang_pluginfile, which is this plugin's code:
// capability, then whether this person may have this version. Measured
// separately because it answers a different question from the content read.
const mediaLatency = new Trend('elang_media_latency', true);
const mediaErrors = new Rate('elang_media_errors');
const mediaRequests = new Counter('elang_media_requests');
const sessionsStarted = new Counter('elang_sessions');

/**
 * How long a cohort takes to arrive, in seconds — the profile duration. Set by
 * load-site.sh resolve for both tools: smoke 90 s, classroom and lecturehall
 * 180 s (a class opens the exercise over the first minutes of a lesson).
 */
const ARRIVAL_WINDOW = Number(__ENV.ARRIVAL_WINDOW || 180);

/** Seconds between two gaps, from practice. */
const GAP_THINK_TIME = Number(__ENV.GAP_THINK_TIME || 3);

/** How many gaps a learner works through before replaying the medium. */
const GAPS_BEFORE_REPLAY = Number(__ENV.GAPS_BEFORE_REPLAY || 10);

/** Share of learners who open the medium a second time (1:1.5 in practice). */
const MEDIA_REPLAY_PROBABILITY = Number(__ENV.MEDIA_REPLAY || 0.5);

/** How many learners the scenario represents: exactly one session each. */
const LEARNERS = Number(__ENV.LEARNERS || 25);

// What a red run means depends on what the run was for, so the thresholds do.
//
//   gate        a modest, repeatable load. Everything is a threshold, latency
//               included: this is the shape a release claims to handle.
//   diagnostic  a deliberately oversized run, used to find where the cliff is.
//               Getting slow is the answer, not a failure.
//
// Correctness gates in both roles: a dropped connection, a Moodle exception, a
// wrong answer about the content or the medium, a session k6 never started.
const ROLE = (__ENV.ROLE || 'gate').toLowerCase();
const P95 = Number(__ENV.P95 || 800);

const THRESHOLDS = {
    'elang_http_errors': ['rate<0.01'],
    'elang_exception_responses': ['rate==0'],
    'elang_content_mismatch': ['rate==0'],
    'http_req_failed': ['rate<0.01'],
    // Every learner of the profile had a session, and none was dropped because
    // k6 ran out of virtual users: a run that did not produce the load it
    // describes measures the generator, and its latency looks falsely good.
    'elang_sessions': ['count>=' + LEARNERS],
    'dropped_iterations': ['count==0'],
};
if (REQUIRE_MEDIUM) {
    THRESHOLDS.elang_media_errors = ['rate<0.01'];
    THRESHOLDS.elang_media_requests = ['count>=' + LEARNERS];
}
if (ROLE !== 'diagnostic') {
    // p95 < 800 ms: above this a learner typing an answer waits long enough to
    // wonder whether the key registered. The 300 ms the exercise should feel
    // like stays a reported trend (elang_content_within_target).
    THRESHOLDS.elang_content_latency = ['p(95)<' + P95];
    THRESHOLDS.elang_content_errors = ['rate<0.01'];
    if (REQUIRE_MEDIUM) {
        THRESHOLDS.elang_media_latency = ['p(95)<' + P95];
    }
}

export const options = {
    scenarios: {
        read_content: {
            // Arrival rate, not concurrency: the scenario says how many
            // learners open the exercise and over how long.
            //
            // preAllocatedVUs covers the learners who overlap: a session lasts
            // as long as its replay pause, so roughly rate x session length run
            // at once. maxVUs gives headroom; a dropped iteration still fails
            // the run (dropped_iterations).
            executor: 'constant-arrival-rate',
            rate: LEARNERS,
            timeUnit: ARRIVAL_WINDOW + 's',
            duration: ARRIVAL_WINDOW + 's',
            preAllocatedVUs: Math.max(10, Math.ceil(LEARNERS / 4)),
            maxVUs: Math.max(50, LEARNERS),
            // A replay waits up to 3 + GAPS_BEFORE_REPLAY x GAP_THINK_TIME
            // seconds; the last sessions must be allowed to finish it.
            gracefulStop: (10 + GAPS_BEFORE_REPLAY * GAP_THINK_TIME * 2) + 's',
        },
    },
    // A redirect would carry the POST body — the token — to wherever it points.
    maxRedirects: 0,
    summaryTrendStats: ['avg', 'min', 'med', 'max', 'p(90)', 'p(95)', 'p(99)', 'count'],
    thresholds: THRESHOLDS,
};

export function setup() {
    if (!BASE_URL || !TOKEN || !VERSIONID) {
        fail('BASE_URL, TOKEN_FILE and VERSIONID must be provided (see load-site.sh run-k6).');
    }
    if (!/^https?:\/\/[A-Za-z0-9.-]+(:[0-9]+)?(\/[A-Za-z0-9._~-]+)*$/.test(BASE_URL)) {
        fail('BASE_URL is not a plain http(s) origin with an optional path.');
    }
    return {url: BASE_URL + '/webservice/rest/server.php'};
}

export default function(data) {
    // One iteration is one learner opening the exercise, not one request in an
    // endless loop: a class of 200 opens the exercise once each, spread over
    // the first minutes of a lesson, and then spends the time answering gaps.
    sessionsStarted.add(1);
    const res = http.post(data.url, {
        wstoken: TOKEN,
        wsfunction: 'mod_elang_get_version_content',
        moodlewsrestformat: 'json',
        versionid: String(VERSIONID),
    }, {tags: {name: 'get_version_content'}});
    contentLatency.add(res.timings.duration);
    contentWithinTarget.add(res.timings.duration < Number(__ENV.P95_TARGET || 300));

    // A Moodle web-service error still returns HTTP 200 with an "exception"
    // field, so a valid content read is 200 *and* the seeded content.
    const transportok = res.status === 200;
    let exception = false;
    let body = null;
    if (transportok) {
        try {
            body = JSON.parse(res.body);
            exception = !!(body && body.exception);
        } catch (e) {
            body = null;
        }
    }
    const mismatch = transportok && !exception && !contentMatches(body);
    const ok = transportok && body !== null && !exception && !mismatch;
    httpErrors.add(!transportok);
    exceptionResponses.add(exception);
    contentMismatch.add(mismatch);
    contentErrors.add(!ok);
    check(res, {'content read is the seeded version': () => ok});

    if (!ok) {
        return;
    }

    // The medium, if the exercise has one as a file. Requested with a Range
    // header for the first 64 KB rather than downloaded whole: what belongs to
    // this plugin is the authorisation in mod_elang_pluginfile, and that runs
    // before a single byte is sent.
    const mediaurl = body.mediafileurl || '';
    if (mediaurl !== '') {
        requestMedium(mediaurl);

        // Half of the learners come back to the medium once during the
        // exercise: they rewind, or replay a sentence they did not catch.
        if (Math.random() < MEDIA_REPLAY_PROBABILITY) {
            sleep(3 + Math.random() * (GAPS_BEFORE_REPLAY * GAP_THINK_TIME));
            requestMedium(mediaurl);
        }
    }
}

/**
 * Whether a parsed content response is the seeded version.
 *
 * @param {Object|null} body The parsed response
 * @returns {boolean} True when it is the published version with its cues, gaps and medium
 */
function contentMatches(body) {
    if (!body || body.versionid !== VERSIONID || body.status !== 'published' || !Array.isArray(body.cues)) {
        return false;
    }
    if (EXPECTED_CUES > 0 && body.cues.length !== EXPECTED_CUES) {
        return false;
    }
    if (!body.cues.every((cue) => Array.isArray(cue.gaps) && cue.gaps.length > 0)) {
        return false;
    }
    if (REQUIRE_MEDIUM && (body.mediakind !== 'file' || !body.mediafileurl)) {
        return false;
    }
    return true;
}

/**
 * Ask for the first bytes of the medium, the way a player starts buffering.
 *
 * @param {string} url The media file URL from the content response.
 * @returns {void}
 */
function requestMedium(url) {
    // The content response hands back a pluginfile.php URL, which authenticates
    // by session. This plan authenticates by token, so it asks
    // webservice/pluginfile.php for the same file area — the same
    // mod_elang_pluginfile callback. The token goes only to BASE_URL's origin:
    // a URL from the response that points anywhere else is an error, not a
    // request.
    const prefix = BASE_URL + '/pluginfile.php/';
    const rest = url.startsWith(prefix) ? url.substring(prefix.length) : '';
    mediaRequests.add(1);
    if (!/^[0-9]+\/mod_elang\/media\/[0-9]+\/[A-Za-z0-9._%-]+$/.test(rest)) {
        mediaErrors.add(true);
        check(null, {'medium URL has the origin of BASE_URL': () => false});
        return;
    }

    const res = http.post(BASE_URL + '/webservice/pluginfile.php/' + rest, {token: TOKEN}, {
        headers: {Range: 'bytes=0-' + (RANGE_BYTES - 1)},
        responseType: 'binary',
        tags: {name: 'media_file'},
    });

    // 206 with exactly the requested bytes of the seeded file, as audio or
    // video. The web service answers a refused token or service with HTTP 200
    // and a JSON error body; counting that as served once hid that the seeded
    // service could not download files at all.
    const type = String(res.headers['Content-Type'] || '').toLowerCase();
    const range = String(res.headers['Content-Range'] || '');
    const expectedrange = MEDIABYTES > 0
        ? range === 'bytes 0-' + (RANGE_BYTES - 1) + '/' + MEDIABYTES
        : /^bytes 0-65535\/[0-9]+$/.test(range);
    const bytes = res.body ? res.body.byteLength : 0;
    const ok = res.status === 206 && expectedrange && bytes === RANGE_BYTES
        && (type.startsWith('video/') || type.startsWith('audio/'));
    mediaLatency.add(res.timings.duration);
    mediaErrors.add(!ok);
    check(res, {'medium served as 206 with the requested bytes': () => ok});
}

/**
 * One line of a trend for the summary.
 *
 * @param {Object} metric The metric from the end-of-test data
 * @returns {string} p50/p95/p99/max in ms
 */
function trendLine(metric) {
    const v = metric.values;
    return 'p50 ' + v.med.toFixed(1) + ' ms, p95 ' + v['p(95)'].toFixed(1) + ' ms, p99 '
        + v['p(99)'].toFixed(1) + ' ms, max ' + v.max.toFixed(1) + ' ms';
}

/**
 * Print the verdict alongside k6's own summary.
 *
 * @param {Object} data The end-of-test summary k6 assembles
 * @returns {Object} What to write where
 */
export function handleSummary(data) {
    const m = data.metrics;
    const target = Number(__ENV.P95_TARGET || 300);
    const rate = (name) => (m[name] ? (m[name].values.rate * 100).toFixed(2) + ' %' : 'n/a');
    const count = (name) => (m[name] ? m[name].values.count : 0);
    const lines = ['', '=== mod_elang Lastergebnis ==='];
    lines.push('Rolle:          ' + ROLE + ', ' + LEARNERS + ' Lernende ueber ' + ARRIVAL_WINDOW + ' s');
    lines.push('Sitzungen:      ' + count('elang_sessions') + ' von ' + LEARNERS
        + ', verworfen: ' + count('dropped_iterations'));
    if (!m.elang_content_latency) {
        lines.push('Keine Messwerte — der Lauf hat den Endpunkt nicht erreicht.');
    } else {
        const p95 = m.elang_content_latency.values['p(95)'];
        lines.push('Inhalt:         ' + trendLine(m.elang_content_latency));
        lines.push('  Grenze ' + P95 + ' ms ' + (p95 < P95 ? '(eingehalten)' : '(UEBERSCHRITTEN)')
            + ', Ziel ' + target + ' ms ' + (p95 < target ? '(erreicht)' : '(nicht erreicht)'));
        lines.push('  HTTP-Fehler ' + rate('elang_http_errors') + ', Exceptions ' + rate('elang_exception_responses')
            + ', falscher Inhalt ' + rate('elang_content_mismatch'));
        lines.push('Medium:         ' + (m.elang_media_latency ? trendLine(m.elang_media_latency) : 'keine Abrufe'));
        lines.push('  Abrufe ' + count('elang_media_requests') + ', Fehler ' + rate('elang_media_errors'));
    }
    lines.push('');
    return {stdout: lines.join('\n')};
}
