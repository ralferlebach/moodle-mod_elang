<?php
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

/**
 * Performance budgets of mod_elang, measured on the real code (#52).
 *
 * Drives the plugin's own entry points — the web-service functions through
 * core's external_api, the report and export classes, backup/restore and the
 * V1 migrator — against the PHPUnit test site (never the real site), for a
 * small and a large activity and with concurrent learner processes, and
 * measures per operation: p50/p95/p99/max wall time, errors, database queries
 * (reads/writes) and peak memory. The result is compared with
 * tests/load/budgets.json; any breach — a query count above budget, a query
 * count that grows with the activity where it must stay flat (N+1), memory
 * above budget, a p95 above budget, any error — ends with exit 1.
 *
 * With --explain the hot paths run once more through a recording driver, and
 * the database's plan of every recorded statement on a plugin table is checked
 * for a usable index (PostgreSQL: still a sequential scan with enable_seqscan
 * off; MariaDB/MySQL: full scan without any possible key).
 *
 * Run from the Moodle root, on an initialised PHPUnit site:
 *   php mod/elang/tests/load/bench.php [--sizes=small,large] [--repeat=20]
 *       [--learners=30] [--workers=8] [--budgets=FILE] [--json=FILE] [--explain]
 * (Moodle 5.1+: public/mod/elang/...). Everything it creates lives on the
 * PHPUnit site and is wiped by the next PHPUnit run. Output names operations,
 * counts and timings only — never answers, solutions or tokens.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// First statement: never over HTTP, also in a git checkout below the web root
// (#60). Nothing is read, loaded or written before it.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState -- the guard has to come before config.php.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true);
// The web-service functions run as the web service runs them: authenticated
// by the session user set below, without a browser session key.
define('WS_SERVER', true);

require(__DIR__ . '/../../../../config.php');

$elangbenchargs = array_slice($argv, 1);
require(__DIR__ . '/../fixtures/phpunit_child_bootstrap.php');
require_once($CFG->libdir . '/clilib.php');
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
// One statement recorder per declared database driver; only the active one is used.
foreach (['pgsql', 'mysqli', 'mariadb'] as $elangbenchdriver) {
    require_once(__DIR__ . "/recorder/{$elangbenchdriver}.php");
}

/** Distinguishes what this run creates from earlier runs on the same site. */
define('ELANG_BENCH_RUN', bin2hex(random_bytes(4)));

/** Activity shapes: cues and gaps per cue. */
const ELANG_BENCH_SIZES = [
    'small' => ['cues' => 50, 'gapspercue' => 1],
    'large' => ['cues' => 1000, 'gapspercue' => 2],
];

/**
 * Stop the run as a harness error: the exception handler below ends it with
 * exit 2, which is never a pass.
 *
 * @param string $message What went wrong
 * @return void
 */
function elang_bench_die(string $message): void {
    throw new \RuntimeException($message);
}

/**
 * Parse --key=value options.
 *
 * @param array $args The arguments
 * @return array<string, string> The options
 */
function elang_bench_options(array $args): array {
    $options = ['sizes' => 'small,large', 'repeat' => '20', 'learners' => '30', 'workers' => '8',
        'budgets' => __DIR__ . '/budgets.json', 'json' => '', 'explain' => '0', 'worker' => '', 'nobudgets' => '0',
        'checkonly' => ''];
    foreach ($args as $arg) {
        if (!preg_match('/^--([a-z]+)(?:=(.*))?$/', $arg, $m) || !array_key_exists($m[1], $options)) {
            elang_bench_die("unknown argument {$arg}");
        }
        $options[$m[1]] = $m[2] ?? '1';
    }
    return $options;
}

/**
 * Run one operation and record time, queries, memory and the outcome.
 *
 * @param array $samples Samples by operation, extended in place
 * @param string $op The operation name
 * @param callable $fn The operation; a web-service error array counts as an error
 * @return mixed What the operation returned, or null after an error
 */
function elang_bench_measure(array &$samples, string $op, callable $fn) {
    global $DB;
    // PHP 8.2+; on 8.1 the peak is the process peak so far, which can only
    // over-report and so never hides a breach.
    if (function_exists('memory_reset_peak_usage')) {
        // phpcs:ignore PHPCompatibility.FunctionUse.NewFunctions.memory_reset_peak_usageFound -- guarded above.
        memory_reset_peak_usage();
    }
    $mem = memory_get_usage();
    $reads = $DB->perf_get_reads();
    $writes = $DB->perf_get_writes();
    $start = hrtime(true);
    $error = null;
    try {
        $result = $fn();
        if (is_array($result) && !empty($result['error'])) {
            $exception = $result['exception'] ?? null;
            $error = 'ws:' . (is_object($exception) ? ($exception->errorcode ?? 'error') : 'error');
            $result = null;
        }
    } catch (\Throwable $e) {
        // Class and error code only: a message may quote an answer.
        $error = get_class($e) . (isset($e->errorcode) ? ':' . $e->errorcode : '');
        $result = null;
    }
    $samples[$op][] = [
        'ms' => (hrtime(true) - $start) / 1e6,
        'reads' => $DB->perf_get_reads() - $reads,
        'writes' => $DB->perf_get_writes() - $writes,
        'peak' => max(0, memory_get_peak_usage() - $mem),
        'error' => $error,
    ];
    return $result;
}

/**
 * Call a web-service function the way the web service does (validation,
 * context, capability, return cleaning), minus HTTP and token lookup.
 *
 * @param string $function The function name
 * @param array $args Its arguments
 * @return array external_api's result array
 */
function elang_bench_ws(string $function, array $args): array {
    $result = \core_external\external_api::call_external_function($function, $args);
    return is_array($result) ? $result : ['error' => true];
}

/**
 * The cue list of an activity of the given shape, as save_draft_version takes it.
 *
 * @param int $cues Number of cues
 * @param int $gapspercue Gaps per cue
 * @param string $tag Varies the transcript so a save is a real change
 * @return array The cues
 */
function elang_bench_cues(int $cues, int $gapspercue, string $tag = ''): array {
    $list = [];
    for ($c = 1; $c <= $cues; $c++) {
        $words = ['alpha', 'bravo', 'charlie', 'delta', 'echo', 'foxtrot'];
        $transcript = 'Sentence ' . $c . ' ' . implode(' ', $words) . ' ' . $tag;
        $gaps = [];
        for ($g = 0; $g < $gapspercue; $g++) {
            $word = $words[$g];
            $gaps[] = [
                'gapkey' => "g{$c}_{$g}",
                'sortorder' => $g + 1,
                'charstart' => strpos($transcript, $word),
                'charlength' => strlen($word),
                'solution' => $word,
                'gradingalgorithm' => 'exact',
                'maxlength' => 0,
                'linkurl' => '',
                'answers' => [],
                'hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => 'NATO', 'penalty' => 0.1]],
            ];
        }
        $list[] = [
            'cuekey' => "c{$c}",
            'sortorder' => $c,
            'starttime' => $c * 2000,
            'endtime' => $c * 2000 + 1800,
            'transcript' => $transcript,
            'transcriptformat' => FORMAT_PLAIN,
            'gaps' => $gaps,
        ];
    }
    return $list;
}

/**
 * Percentile (nearest rank) of a list of numbers.
 *
 * @param array $values The numbers
 * @param float $pct The percentile, 0-100
 * @return float The value
 */
function elang_bench_pct(array $values, float $pct): float {
    if (!$values) {
        return 0.0;
    }
    sort($values);
    $rank = (int) max(0, min(count($values) - 1, (int) ceil($pct / 100 * count($values)) - 1));
    return (float) $values[$rank];
}

/**
 * Summarise the samples of one operation.
 *
 * @param array $samples The samples
 * @return array n, p50/p95/p99/max ms, errors, queries min/max, reads/writes max, peak MB
 */
function elang_bench_stats(array $samples): array {
    $ms = array_column($samples, 'ms');
    $queries = array_map(fn ($s) => $s['reads'] + $s['writes'], $samples);
    $errors = array_values(array_filter(array_column($samples, 'error')));
    return [
        'n' => count($samples),
        'p50' => round(elang_bench_pct($ms, 50), 2),
        'p95' => round(elang_bench_pct($ms, 95), 2),
        'p99' => round(elang_bench_pct($ms, 99), 2),
        'max' => round(max($ms), 2),
        'errors' => count($errors),
        'errorkinds' => array_count_values($errors),
        'qmin' => min($queries),
        'qmax' => max($queries),
        'reads' => max(array_column($samples, 'reads')),
        'writes' => max(array_column($samples, 'writes')),
        'peakmb' => round(max(array_column($samples, 'peak')) / 1048576, 2),
    ];
}

/**
 * Back up an activity with user data, the way an import or a course backup does.
 *
 * The backup stays in the backup temp area for elang_bench_restore().
 *
 * @param int $cmid The course module
 * @param int $userid The user performing it
 * @return string The backup id
 */
function elang_bench_backup(int $cmid, int $userid): string {
    global $CFG;
    $CFG->backup_file_logger_level = backup::LOG_NONE;
    $CFG->backup_error_log_logger_level = backup::LOG_NONE;
    $CFG->backup_output_indented_logger_level = backup::LOG_NONE;
    $bc = new backup_controller(
        backup::TYPE_1ACTIVITY,
        $cmid,
        backup::FORMAT_MOODLE,
        backup::INTERACTIVE_NO,
        backup::MODE_IMPORT,
        $userid
    );
    $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
    $bc->get_plan()->get_setting('users')->set_value(true);
    $backupid = $bc->get_backupid();
    // The controllers log to the output at developer debugging; that is not
    // what this run measures, and it would bury the table.
    ob_start();
    try {
        $bc->execute_plan();
    } finally {
        ob_end_clean();
    }
    $bc->destroy();
    return $backupid;
}

/**
 * Restore a backup made by elang_bench_backup() into a new course, with user data.
 *
 * @param string $backupid The backup id
 * @param int $courseid The course the activity came from (for its category)
 * @param int $userid The user performing it
 * @return int The new course
 */
function elang_bench_restore(string $backupid, int $courseid, int $userid): int {
    global $DB;
    $category = (int) $DB->get_field('course', 'category', ['id' => $courseid]);
    $newcourseid = restore_dbops::create_new_course('Restored', 'RB' . $courseid . '_' . random_string(6), $category);
    $rc = new restore_controller(
        $backupid,
        $newcourseid,
        backup::INTERACTIVE_NO,
        backup::MODE_GENERAL,
        $userid,
        backup::TARGET_NEW_COURSE
    );
    $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
    $rc->get_plan()->get_setting('users')->set_value(true);
    ob_start();
    try {
        if (!$rc->execute_precheck()) {
            throw new \coding_exception('restore precheck failed');
        }
        $rc->execute_plan();
    } finally {
        ob_end_clean();
    }
    $rc->destroy();
    return $newcourseid;
}

/**
 * Give a draft the project's 16:9 test clip as its medium, the way the media
 * form does: through a draft file area.
 *
 * @param \mod_elang\local\domain\version_manager $manager The version manager
 * @param int $draftid The draft version
 * @param int $userid The author
 * @return void
 */
function elang_bench_set_media(\mod_elang\local\domain\version_manager $manager, int $draftid, int $userid): void {
    $itemid = file_get_unused_draft_itemid();
    get_file_storage()->create_file_from_pathname([
        'contextid' => \context_user::instance($userid)->id,
        'component' => 'user',
        'filearea' => 'draft',
        'itemid' => $itemid,
        'filepath' => '/',
        'filename' => 'lesson.mp4',
    ], __DIR__ . '/../fixtures/media/ratio-16x9.mp4');
    $manager->set_draft_media($draftid, ['kind' => 'file', 'mediadraftitemid' => $itemid]);
}

/**
 * A course with a name unique to this run (the site is not reset between runs).
 *
 * @param testing_data_generator $generator The generator
 * @return stdClass The course
 */
function elang_bench_course(testing_data_generator $generator): stdClass {
    static $n = 0;
    $n++;
    $name = 'elangbench_' . ELANG_BENCH_RUN . '_' . $n;
    return $generator->create_course(['shortname' => $name, 'fullname' => $name]);
}

/**
 * A student enrolled in the course, with a username unique to this run.
 *
 * @param testing_data_generator $generator The generator
 * @param stdClass $course The course
 * @return stdClass The user
 */
function elang_bench_learner(testing_data_generator $generator, stdClass $course): stdClass {
    static $n = 0;
    $n++;
    $user = $generator->create_user(['username' => 'elangbench_' . ELANG_BENCH_RUN . '_' . $n]);
    $generator->enrol_user($user->id, $course->id, 'student');
    return $user;
}

/**
 * The current revision of a draft, as the editor would have shown it.
 *
 * @param int $versionid The draft
 * @return int The revision
 */
function elang_bench_revision(int $versionid): int {
    global $DB;
    return (int) $DB->get_field('elang_version', 'revision', ['id' => $versionid]);
}

/**
 * One learner session through the web service: start, read, answer, hint, finish.
 *
 * @param array $samples Samples, extended in place
 * @param int $cmid The course module
 * @param array $gapids Gap ids to answer, in order
 * @param string $prefix Operation name prefix
 * @param int $wrongevery Answer every n-th gap wrong (0: none), so grading takes both branches
 * @return void
 */
function elang_bench_session(array &$samples, int $cmid, array $gapids, string $prefix = '', int $wrongevery = 3): void {
    $attempt = elang_bench_measure(
        $samples,
        $prefix . 'write.start_attempt',
        fn () => elang_bench_ws('mod_elang_start_attempt', ['cmid' => $cmid])
    );
    $attemptid = (int) ($attempt['data']['attemptid'] ?? $attempt['data']['id'] ?? 0);
    if (!$attemptid) {
        return;
    }
    elang_bench_measure(
        $samples,
        $prefix . 'read.get_attempt_exercise',
        fn () => elang_bench_ws('mod_elang_get_attempt_exercise', ['attemptid' => $attemptid])
    );
    elang_bench_measure(
        $samples,
        $prefix . 'read.get_attempt_cues',
        fn () => elang_bench_ws('mod_elang_get_attempt_cues', ['attemptid' => $attemptid, 'offset' => 0, 'limit' => 50])
    );
    foreach ($gapids as $i => [$gapid, $solution]) {
        // Every third answer wrong first, so grading takes both branches.
        $text = ($wrongevery > 0 && $i % $wrongevery === 0) ? 'wrong' : $solution;
        elang_bench_measure(
            $samples,
            $prefix . 'write.submit_response',
            fn () => elang_bench_ws(
                'mod_elang_submit_response',
                ['attemptid' => $attemptid, 'gapid' => $gapid, 'responsetext' => $text, 'expectedtries' => -1]
            )
        );
    }
    if ($gapids) {
        $last = end($gapids);
        elang_bench_measure(
            $samples,
            $prefix . 'write.request_hint',
            fn () => elang_bench_ws(
                'mod_elang_request_hint',
                ['attemptid' => $attemptid, 'gapid' => $last[0], 'expectedlevel' => -1]
            )
        );
    }
    elang_bench_measure(
        $samples,
        $prefix . 'read.get_attempt_state',
        fn () => elang_bench_ws('mod_elang_get_attempt_state', ['attemptid' => $attemptid])
    );
    elang_bench_measure(
        $samples,
        $prefix . 'write.finish_attempt',
        fn () => elang_bench_ws('mod_elang_finish_attempt', ['attemptid' => $attemptid])
    );
}

/**
 * Gap ids and solutions of a published version, in order.
 *
 * @param int $versionid The version
 * @return array<int, array{0: int, 1: string}>
 */
function elang_bench_gaps(int $versionid): array {
    global $DB;
    $rows = $DB->get_records_sql(
        'SELECT g.id, g.solution FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid
          WHERE c.versionid = ? ORDER BY c.sortorder, g.sortorder',
        [$versionid]
    );
    return array_values(array_map(fn ($r) => [(int) $r->id, (string) $r->solution], $rows));
}

// A harness error ends the run with exit 2 — never mistaken for a pass or a
// budget breach. Class, error code and place only: a message may quote data.
set_exception_handler(function (\Throwable $e): void {
    $where = ' at ' . basename($e->getFile()) . ':' . $e->getLine();
    $what = $e instanceof \RuntimeException ? $e->getMessage()
        : get_class($e) . (isset($e->errorcode) ? ':' . $e->errorcode : '') . $where;
    fwrite(STDERR, "bench.php: harness error: {$what}\n");
    exit(2);
});

// Worker mode: one learner session in its own process, for the concurrency run.
$options = elang_bench_options($elangbenchargs);
if ($options['worker'] !== '') {
    $job = json_decode((string) file_get_contents($options['worker']), true);
    if (!is_array($job)) {
        elang_bench_die('worker job unreadable');
    }
    \core\session\manager::set_user($DB->get_record('user', ['id' => (int) $job['userid']], '*', MUST_EXIST));
    $deadline = time() + 120;
    while (!file_exists($job['go']) && time() < $deadline) {
        usleep(5000);
    }
    $samples = [];
    elang_bench_session($samples, (int) $job['cmid'], $job['gaps'], 'concurrent.');
    file_put_contents($job['out'], json_encode($samples));
    exit(0);
}

// Check mode: judge stored measurements against the budgets, nothing measured.
// Used by tests/load/test-bench-gate.sh to prove that the gate refuses.
if ($options['checkonly'] !== '') {
    $results = json_decode((string) @file_get_contents($options['checkonly']), true);
    $budgets = json_decode((string) @file_get_contents($options['budgets']), true);
    if (!is_array($results) || !is_array($budgets)) {
        elang_bench_die('checkonly: results or budgets unreadable');
    }
    $breaches = elang_bench_check($results, $budgets);
    foreach ($breaches as $breach) {
        echo "BUDGET BREACH {$breach}\n";
    }
    echo $breaches ? count($breaches) . " budget breach(es).\n" : "All budgets met.\n";
    exit($breaches ? 1 : 0);
}

$generator = new testing_data_generator();
$admin = get_admin();
\core\session\manager::set_user($admin);
$repeat = max(3, (int) $options['repeat']);
$learners = max(1, (int) $options['learners']);
$workers = max(1, (int) $options['workers']);
$sizes = array_intersect_key(ELANG_BENCH_SIZES, array_flip(explode(',', $options['sizes'])));
if (!$sizes) {
    elang_bench_die('no known size in --sizes');
}

$cpuinfo = (string) @file_get_contents('/proc/cpuinfo');
$meminfo = (string) @file_get_contents('/proc/meminfo');
$env = [
    'php' => PHP_VERSION,
    'moodle' => $CFG->release ?? '',
    'db' => $DB->get_dbvendor() . ' ' . ($DB->get_server_info()['version'] ?? '?'),
    'cpu' => preg_match('/^model name\s*:\s*(.+)$/m', $cpuinfo, $m) ? trim($m[1]) : '?',
    'cores' => preg_match_all('/^processor\s*:/m', $cpuinfo),
    'ramgb' => preg_match('/^MemTotal:\s*(\d+)/m', $meminfo, $m) ? round($m[1] / 1048576, 1) : 0,
    'repeat' => $repeat, 'learners' => $learners, 'workers' => $workers,
];
fwrite(STDERR, "bench: PHP {$env['php']}, Moodle {$env['moodle']}, {$env['db']}, {$env['cores']} cores\n");

$results = ['env' => $env, 'sizes' => [], 'explain' => []];
$fixtures = [];

foreach ($sizes as $size => $shape) {
    fwrite(STDERR, "bench: {$size} ({$shape['cues']} cues x {$shape['gapspercue']} gaps)\n");
    $samples = [];
    $course = elang_bench_course($generator);
    $elang = $generator->create_module('elang', ['course' => $course->id]);
    $cmid = (int) $elang->cmid;
    $manager = new \mod_elang\local\domain\version_manager();
    $draft = $manager->get_or_create_draft((int) $elang->id, (int) $admin->id);

    // Authoring: full save, incremental save of one cue, read, publish.
    for ($i = 0; $i < 3; $i++) {
        $cues = elang_bench_cues($shape['cues'], $shape['gapspercue'], "r{$i}");
        // The token the editor would hold, read outside the measurement: the
        // web services refuse a negative token (#43).
        $revision = elang_bench_revision((int) $draft->id);
        elang_bench_measure($samples, 'authoring.save_draft_version', fn () => elang_bench_ws(
            'mod_elang_save_draft_version',
            ['versionid' => (int) $draft->id, 'expectedrevision' => $revision, 'cues' => $cues]
        ));
    }
    for ($i = 0; $i < $repeat; $i++) {
        $one = elang_bench_cues(1, $shape['gapspercue'], "edit{$i}");
        $revision = elang_bench_revision((int) $draft->id);
        elang_bench_measure($samples, 'authoring.save_draft_cues', fn () => elang_bench_ws(
            'mod_elang_save_draft_cues',
            ['versionid' => (int) $draft->id, 'expectedrevision' => $revision, 'cues' => $one, 'removedcuekeys' => []]
        ));
    }
    elang_bench_measure($samples, 'authoring.set_draft_media', fn () => elang_bench_set_media(
        $manager,
        (int) $draft->id,
        (int) $admin->id
    ));
    for ($i = 0; $i < $repeat; $i++) {
        elang_bench_measure(
            $samples,
            'authoring.get_version_content',
            fn () => elang_bench_ws('mod_elang_get_version_content', ['versionid' => (int) $draft->id])
        );
    }
    elang_bench_measure(
        $samples,
        'authoring.publish_version',
        fn () => elang_bench_ws(
            'mod_elang_publish_version',
            ['versionid' => (int) $draft->id, 'expectedrevision' => elang_bench_revision((int) $draft->id)]
        )
    );
    $version = $manager->get_published((int) $elang->id);
    if (!$version) {
        $kinds = elang_bench_stats($samples['authoring.publish_version'])['errorkinds'];
        elang_bench_die("{$size}: publishing failed: " . json_encode($kinds));
    }
    $gaps = elang_bench_gaps((int) $version->id);
    // A second draft and publish: the copy of a published version.
    $second = elang_bench_measure(
        $samples,
        'authoring.new_draft_from_published',
        fn () => $manager->get_or_create_draft((int) $elang->id, (int) $admin->id)
    );
    elang_bench_measure(
        $samples,
        'authoring.publish_version',
        fn () => elang_bench_ws(
            'mod_elang_publish_version',
            ['versionid' => (int) $second->id, 'expectedrevision' => elang_bench_revision((int) $second->id)]
        )
    );
    $version = $manager->get_published((int) $elang->id);
    $gaps = elang_bench_gaps((int) $version->id);

    // Learners, sequentially: each answers a sample of 20 gaps spread over the
    // exercise; the report then has $learners finished attempts.
    $step = max(1, intdiv(count($gaps), 20));
    $sample = array_values(array_filter($gaps, fn ($k) => $k % $step === 0, ARRAY_FILTER_USE_KEY));
    $sample = array_slice($sample, 0, 20);
    $users = [];
    for ($l = 0; $l < $learners + $workers; $l++) {
        $users[] = elang_bench_learner($generator, $course);
    }
    for ($l = 0; $l < $learners; $l++) {
        \core\session\manager::set_user($users[$l]);
        elang_bench_session($samples, $cmid, $sample);
    }

    // N+1 probe: one learner answers every gap; the first and the last answer
    // must cost the same number of queries.
    $full = elang_bench_learner($generator, $course);
    \core\session\manager::set_user($full);
    $probe = [];
    // All answers right, so the first and the last answer do the same work.
    elang_bench_session($probe, $cmid, $gaps, 'probe.', 0);
    $submits = $probe['probe.write.submit_response'] ?? [];
    $results['sizes'][$size]['nplus1_submit'] = [
        'first' => $submits ? $submits[0]['reads'] + $submits[0]['writes'] : null,
        'last' => $submits ? end($submits)['reads'] + end($submits)['writes'] : null,
        'answers' => count($submits),
    ];
    foreach (['probe.write.finish_attempt', 'probe.read.get_attempt_state'] as $op) {
        $samples[str_replace('probe.', 'full.', $op)] = $probe[$op] ?? [];
    }

    // Report and exports, as the teacher.
    \core\session\manager::set_user($admin);
    $report = new \mod_elang\local\report\attempt_report();
    $scope = \mod_elang\local\report\report_scope::all();
    // The filters the report page offers (state, period), as report.php passes
    // them on: the filtered page, its count for the pager, and the person
    // filter's dropdown, which is built from the same scoped query.
    $filters = ['state' => 'finished', 'from' => time() - DAYSECS];
    for ($i = 0; $i < $repeat; $i++) {
        elang_bench_measure($samples, 'report.list_page', fn () => $report->list_for_activity((int) $elang->id, $scope, 0, 50));
        elang_bench_measure($samples, 'report.aggregate', fn () => $report->aggregate_for_activity((int) $elang->id, $scope));
        elang_bench_measure(
            $samples,
            'report.list_filtered',
            fn () => $report->list_for_activity((int) $elang->id, $scope, 0, 50, $filters)
        );
        elang_bench_measure(
            $samples,
            'report.count_filtered',
            fn () => $report->count_for_activity((int) $elang->id, $scope, $filters)
        );
        elang_bench_measure($samples, 'report.filter_users', fn () => $report->filter_users((int) $elang->id, $scope));
    }
    for ($i = 0; $i < 3; $i++) {
        elang_bench_measure($samples, 'export.report_csv', function () use ($report, $elang, $scope) {
            $path = \core\dataformat::write_data(
                'bench',
                'csv',
                $report->export_columns(),
                $report->export_rows((int) $elang->id, $scope)
            );
            $bytes = filesize($path);
            @unlink($path);
            return $bytes;
        });
        // The two formats that build the whole document in memory before it
        // is written, with the formatter report.php uses.
        foreach (['excel' => 'export.report_xlsx', 'pdf' => 'export.report_pdf'] as $format => $op) {
            elang_bench_measure($samples, $op, function () use ($report, $elang, $scope, $format) {
                $path = \core\dataformat::write_data(
                    'bench',
                    $format,
                    $report->export_columns(),
                    $report->export_rows((int) $elang->id, $scope),
                    \mod_elang\local\report\attempt_report::export_formatter()
                );
                $bytes = filesize($path);
                @unlink($path);
                return $bytes;
            });
        }
        $exporter = new \mod_elang\local\export\transcript_exporter();
        elang_bench_measure($samples, 'export.transcript_docx', fn () => strlen((new \mod_elang\local\export\docx_writer())
            ->build('Bench', $exporter->paragraphs((int) $version->id, true))));
        elang_bench_measure($samples, 'export.transcript_odt', fn () => strlen((new \mod_elang\local\export\odt_writer())
            ->build('Bench', $exporter->paragraphs((int) $version->id, true))));
        elang_bench_measure($samples, 'export.transcript_txt', fn () => strlen($exporter->plain_text((int) $version->id, true)));
    }

    // Backup with user data, then restore of that backup into a new course:
    // two operations, measured and budgeted separately.
    $backupid = elang_bench_measure($samples, 'backup.activity', fn () => elang_bench_backup($cmid, (int) $admin->id));
    if (is_string($backupid)) {
        elang_bench_measure(
            $samples,
            'restore.activity',
            fn () => elang_bench_restore($backupid, (int) $course->id, (int) $admin->id)
        );
    }

    // Concurrency: $workers learners in parallel processes, released together.
    $dir = make_request_directory();
    $procs = [];
    foreach (array_slice($users, $learners, $workers) as $w => $user) {
        $job = ['userid' => (int) $user->id, 'cmid' => $cmid, 'gaps' => $sample, 'go' => "$dir/go", 'out' => "$dir/out$w.json"];
        file_put_contents("$dir/job$w.json", json_encode($job));
        $procs[] = proc_open([PHP_BINARY, __FILE__, "--worker=$dir/job$w.json"], [1 => ['file', '/dev/null', 'w'],
            2 => ['file', "$dir/err$w.log", 'w']], $pipes);
    }
    usleep(1500000);
    $wall = hrtime(true);
    touch("$dir/go");
    $exitcodes = [];
    foreach ($procs as $proc) {
        $exitcodes[] = proc_close($proc);
    }
    $results['sizes'][$size]['concurrency'] = [
        'workers' => $workers,
        'wallms' => round((hrtime(true) - $wall) / 1e6, 1),
        'failedprocesses' => count(array_filter($exitcodes)),
    ];
    for ($w = 0; $w < $workers; $w++) {
        foreach ((array) json_decode((string) @file_get_contents("$dir/out$w.json"), true) as $op => $list) {
            $samples[$op] = array_merge($samples[$op] ?? [], $list);
        }
    }

    $results['sizes'][$size]['shape'] = $shape + ['gaps' => count($gaps)];
    foreach ($samples as $op => $list) {
        if ($list) {
            $results['sizes'][$size]['ops'][$op] = elang_bench_stats($list);
        }
    }
    $fixtures[$size] = ['elang' => $elang, 'cmid' => $cmid, 'version' => $version, 'gaps' => $gaps, 'course' => $course];
}

// V1 migration of a small and a large legacy activity.
require_once(__DIR__ . '/../fixtures/v1_legacy_schema.php');
require_once(__DIR__ . '/../fixtures/v1_data_simulator.php');
\mod_elang\fixtures\v1_legacy_schema::create_tables();
try {
    foreach ($sizes as $size => $shape) {
        $course = elang_bench_course($generator);
        $simulator = new \mod_elang\fixtures\v1_data_simulator([
            'seed' => 52, 'activitycount' => 1, 'courseid' => (int) $course->id, 'injectedgecases' => false,
            'mincuesperactivity' => $shape['cues'], 'maxcuesperactivity' => $shape['cues'], 'learnersperactivity' => 10,
        ]);
        // The simulator hands out ids from a fixed start, meant for a freshly
        // reset site; this site may already hold rows there from earlier runs.
        $nextid = new \ReflectionProperty($simulator, 'nextid');
        $nextid->setAccessible(true);
        $nextid->setValue($simulator, (int) $DB->get_field_sql('SELECT MAX(id) FROM {elang}') + 1000);
        $summary = $simulator->generate();
        $samples = [];
        elang_bench_measure(
            $samples,
            'migration.migrate_activity',
            fn () => (new \mod_elang\local\migration\v1_migrator())->migrate_activity((int) $summary->elangids[0])
        );
        $results['sizes'][$size]['ops']['migration.migrate_activity'] = elang_bench_stats($samples['migration.migrate_activity']);
    }
} finally {
    \mod_elang\fixtures\v1_legacy_schema::drop_tables();
}

// Query plans of the statements the hot paths really send.
if ($options['explain'] === '1' && isset($fixtures['large'])) {
    $results['explain'] = elang_bench_explain($fixtures['large'], $generator, $admin);
}

/**
 * Run the hot paths once through a recording driver and check the plan of
 * every statement on a plugin table.
 *
 * @param array $fx The large activity
 * @param testing_data_generator $generator Generator
 * @param stdClass $admin The admin
 * @return array Findings and plans
 */
function elang_bench_explain(array $fx, testing_data_generator $generator, stdClass $admin): array {
    global $DB, $CFG;
    $family = $DB->get_dbfamily();
    $classes = ['postgres' => 'elang_bench_pgsql_recorder', 'mysql' => 'elang_bench_mysqli_recorder'];
    if ($DB instanceof mariadb_native_moodle_database) {
        $classes['mysql'] = 'elang_bench_mariadb_recorder';
    }
    if (!isset($classes[$family])) {
        return ['error' => "no recorder for $family"];
    }
    $rows = elang_bench_analyze();
    $recorder = new $classes[$family]();
    $recorder->connect($CFG->dbhost, $CFG->dbuser, $CFG->dbpass, $CFG->dbname, $CFG->prefix, $CFG->dboptions);
    $original = $DB;
    $DB = $recorder;
    $recorder->recording = true;
    try {
        elang_bench_hot_paths($fx, $generator, $admin);
    } finally {
        $recorder->recording = false;
        $DB = $original;
    }
    $plans = [];
    $findings = [];
    foreach (elang_bench_statements($recorder->recorded, $recorder->get_prefix()) as $statement) {
        $plan = elang_bench_plan($recorder, $family, $statement, $recorder->get_prefix());
        $plans[] = $plan;
        foreach ($plan['noindex'] as $table) {
            $findings[] = "{$table}: no usable index for " . substr($plan['sql'], 0, 160);
        }
    }
    $recorder->dispose();
    return ['rows' => $rows, 'statements' => count($plans), 'findings' => $findings, 'plans' => $plans];
}

/**
 * Refresh the planner statistics of the plugin tables and count their rows.
 *
 * @return array<string, int> Rows of the hot tables
 */
function elang_bench_analyze(): array {
    global $DB;
    $prefix = $DB->get_prefix();
    $command = $DB->get_dbfamily() === 'postgres' ? 'ANALYZE' : 'ANALYZE TABLE';
    foreach ($DB->get_tables(false) as $table) {
        if (strpos($table, 'elang') === 0) {
            $DB->execute("{$command} {$prefix}{$table}");
        }
    }
    $rows = [];
    foreach (['elang_cue', 'elang_gap', 'elang_attempt', 'elang_response', 'elang_version'] as $table) {
        $rows[$table] = $DB->count_records($table);
    }
    return $rows;
}

/**
 * The hot paths, once each: a learner session, the authoring read, the report
 * and the transcript export.
 *
 * @param array $fx The large activity
 * @param testing_data_generator $generator Generator
 * @param stdClass $admin The admin
 * @return void
 */
function elang_bench_hot_paths(array $fx, testing_data_generator $generator, stdClass $admin): void {
    $samples = [];
    \core\session\manager::set_user(elang_bench_learner($generator, $fx['course']));
    elang_bench_session($samples, (int) $fx['cmid'], array_slice($fx['gaps'], 0, 3));
    \core\session\manager::set_user($admin);
    elang_bench_ws('mod_elang_get_version_content', ['versionid' => (int) $fx['version']->id]);
    $report = new \mod_elang\local\report\attempt_report();
    $scope = \mod_elang\local\report\report_scope::all();
    $report->list_for_activity((int) $fx['elang']->id, $scope, 0, 50);
    $report->aggregate_for_activity((int) $fx['elang']->id, $scope);
    $filters = ['state' => 'finished', 'from' => time() - DAYSECS];
    $report->list_for_activity((int) $fx['elang']->id, $scope, 0, 50, $filters);
    $report->count_for_activity((int) $fx['elang']->id, $scope, $filters);
    $report->filter_users((int) $fx['elang']->id, $scope);
    iterator_to_array($report->export_rows((int) $fx['elang']->id, $scope));
    (new \mod_elang\local\export\transcript_exporter())->paragraphs((int) $fx['version']->id, true);
}

/**
 * The distinct SELECT/UPDATE/DELETE statements on plugin tables, with how often each ran.
 *
 * @param array $recorded What the recorder kept
 * @param string $prefix The table prefix
 * @return array The statements
 */
function elang_bench_statements(array $recorded, string $prefix): array {
    $statements = [];
    foreach ($recorded as $statement) {
        $sql = $statement['sql'];
        $relevant = preg_match('/\b' . preg_quote($prefix, '/') . 'elang_\w+/', $sql)
            && preg_match('/^\s*(SELECT|UPDATE|DELETE)\b/i', $sql)
            && !preg_match('/\b(pg_catalog|information_schema)\b/i', $sql);
        if (!$relevant) {
            continue;
        }
        $key = sha1(preg_replace('/\s+/', ' ', $sql));
        $statements[$key] = $statements[$key] ?? $statement + ['count' => 0];
        $statements[$key]['count']++;
    }
    return array_values($statements);
}

/**
 * Every array inside a decoded plan, the plan itself included.
 *
 * @param mixed $node A decoded JSON plan or part of it
 * @return array[] The nodes
 */
function elang_bench_nodes($node): array {
    if (!is_array($node)) {
        return [];
    }
    $nodes = [$node];
    foreach ($node as $child) {
        $nodes = array_merge($nodes, elang_bench_nodes($child));
    }
    return $nodes;
}

/**
 * Ask the database for the plan of one statement.
 *
 * PostgreSQL: the natural plan, then the plan with sequential scans disabled —
 * a plugin table that is still scanned sequentially has no usable index.
 * MariaDB/MySQL: a full scan (access type ALL) without any possible key.
 *
 * @param moodle_database $db The recording connection (not recording now)
 * @param string $family postgres or mysql
 * @param array $statement sql, params, count
 * @param string $prefix Table prefix
 * @return array sql, count, access per table, tables without an index path
 */
function elang_bench_plan(moodle_database $db, string $family, array $statement, string $prefix): array {
    $result = ['sql' => substr(preg_replace('/\s+/', ' ', $statement['sql']), 0, 300), 'count' => $statement['count'],
        'access' => [], 'noindex' => []];
    try {
        $found = $family === 'postgres'
            ? elang_bench_plan_postgres($db, $statement, $prefix)
            : elang_bench_plan_mysql($db, $statement, $prefix);
    } catch (\Throwable $e) {
        return $result + ['error' => get_class($e)];
    }
    $result['access'] = array_map(fn ($a) => implode(', ', array_unique($a)), $found['access']);
    $result['noindex'] = array_values(array_unique($found['noindex']));
    return $result;
}

/**
 * PostgreSQL plans of one statement, natural and with sequential scans off.
 *
 * @param moodle_database $db The connection
 * @param array $statement sql and params
 * @param string $prefix Table prefix
 * @return array access and noindex
 */
function elang_bench_plan_postgres(moodle_database $db, array $statement, string $prefix): array {
    $explain = 'EXPLAIN (FORMAT JSON) ' . $statement['sql'];
    $natural = json_decode((string) current((array) $db->get_record_sql($explain, $statement['params'])), true);
    $db->execute('SET enable_seqscan = off');
    try {
        $forced = json_decode((string) current((array) $db->get_record_sql($explain, $statement['params'])), true);
    } finally {
        $db->execute('SET enable_seqscan = on');
    }
    $access = [];
    foreach (elang_bench_nodes($natural) as $node) {
        if (strpos($node['Relation Name'] ?? '', $prefix . 'elang') === 0) {
            $access[substr($node['Relation Name'], strlen($prefix))][] = $node['Node Type']
                . (isset($node['Index Name']) ? ' (' . $node['Index Name'] . ')' : '');
        }
    }
    $noindex = [];
    foreach (elang_bench_nodes($forced) as $node) {
        if (strpos($node['Relation Name'] ?? '', $prefix . 'elang') === 0 && $node['Node Type'] === 'Seq Scan') {
            $noindex[] = substr($node['Relation Name'], strlen($prefix));
        }
    }
    return ['access' => $access, 'noindex' => $noindex];
}

/**
 * MariaDB/MySQL plan of one statement.
 *
 * @param moodle_database $db The connection
 * @param array $statement sql and params
 * @param string $prefix Table prefix
 * @return array access and noindex
 */
function elang_bench_plan_mysql(moodle_database $db, array $statement, string $prefix): array {
    $access = [];
    $noindex = [];
    $rs = $db->get_recordset_sql('EXPLAIN FORMAT=JSON ' . $statement['sql'], $statement['params']);
    foreach ($rs as $row) {
        foreach (elang_bench_nodes(json_decode((string) current((array) $row), true)) as $node) {
            if (strpos($node['table_name'] ?? '', $prefix . 'elang') !== 0) {
                continue;
            }
            $name = substr($node['table_name'], strlen($prefix));
            $type = $node['access_type'] ?? '?';
            $access[$name][] = $type . (isset($node['key']) ? ' (' . $node['key'] . ')' : '');
            if ($type === 'ALL' && empty($node['possible_keys'])) {
                $noindex[] = $name;
            }
        }
    }
    $rs->close();
    return ['access' => $access, 'noindex' => $noindex];
}

// Budgets.
$breaches = [];
if ($options['nobudgets'] !== '1') {
    $budgets = json_decode((string) @file_get_contents($options['budgets']), true);
    if (!is_array($budgets)) {
        elang_bench_die("budgets unreadable: {$options['budgets']}");
    }
    $breaches = elang_bench_check($results, $budgets);
}

/**
 * Compare the results with the budgets.
 *
 * @param array $results The measurements
 * @param array $budgets tests/load/budgets.json
 * @return string[] The breaches
 */
function elang_bench_check(array $results, array $budgets): array {
    $breaches = [];
    foreach ($results['sizes'] as $size => $data) {
        foreach ($budgets['ops'] as $op => $budget) {
            $breaches = array_merge($breaches, elang_bench_check_op($size, $op, $data['ops'][$op] ?? null, $budget));
        }
        $breaches = array_merge($breaches, elang_bench_check_probes($size, $data));
    }
    return array_merge($breaches, elang_bench_check_flat($results, $budgets), elang_bench_check_plans($results));
}

/**
 * One operation of one size against its budget.
 *
 * @param string $size small or large
 * @param string $op The operation
 * @param array|null $stats Its statistics, null when it was not measured
 * @param array $budget Its budget
 * @return string[] The breaches
 */
function elang_bench_check_op(string $size, string $op, ?array $stats, array $budget): array {
    if ($stats === null) {
        return ["$size $op: not measured"];
    }
    $breaches = [];
    if ($stats['errors'] > 0) {
        $breaches[] = "$size $op: {$stats['errors']} error(s) " . json_encode($stats['errorkinds']);
    }
    foreach (['queries' => 'qmax', 'p95_ms' => 'p95', 'peak_mb' => 'peakmb'] as $key => $field) {
        $limit = $budget[$key][$size] ?? null;
        if ($limit !== null && $stats[$field] > $limit) {
            $breaches[] = "$size $op: $key {$stats[$field]} > budget $limit";
        }
    }
    return $breaches;
}

/**
 * The N+1 probe and the concurrent processes of one size.
 *
 * @param string $size small or large
 * @param array $data The measurements of that size
 * @return string[] The breaches
 */
function elang_bench_check_probes(string $size, array $data): array {
    $breaches = [];
    $probe = $data['nplus1_submit'] ?? ['first' => 0, 'last' => 0, 'answers' => 0];
    if ($probe['last'] > $probe['first']) {
        $breaches[] = "$size submit_response: answer {$probe['answers']} cost {$probe['last']} queries, "
            . "the first {$probe['first']} (N+1)";
    }
    $failed = $data['concurrency']['failedprocesses'] ?? 0;
    if ($failed > 0) {
        $breaches[] = "$size concurrency: {$failed} worker process(es) failed";
    }
    return $breaches;
}

/**
 * Operations whose statement count must not grow from the small to the large activity.
 *
 * @param array $results The measurements
 * @param array $budgets The budgets
 * @return string[] The breaches
 */
function elang_bench_check_flat(array $results, array $budgets): array {
    $breaches = [];
    $small = $results['sizes']['small']['ops'] ?? [];
    $large = $results['sizes']['large']['ops'] ?? [];
    foreach ($budgets['flat_queries'] as $op) {
        if (!isset($small[$op], $large[$op])) {
            continue;
        }
        if ($large[$op]['qmax'] > $small[$op]['qmax'] + (int) ($budgets['flat_slack'] ?? 0)) {
            $breaches[] = "$op: {$large[$op]['qmax']} queries on the large activity against {$small[$op]['qmax']} "
                . 'on the small one (grows with size)';
        }
    }
    return $breaches;
}

/**
 * Statements on plugin tables without a usable index, and a failed plan phase.
 *
 * @param array $results The measurements
 * @return string[] The breaches
 */
function elang_bench_check_plans(array $results): array {
    $breaches = array_map(fn ($finding) => "query plan: $finding", $results['explain']['findings'] ?? []);
    if (isset($results['explain']['error'])) {
        $breaches[] = 'query plan: ' . $results['explain']['error'];
    }
    return $breaches;
}

// Report.
printf(
    "mod_elang performance budgets — PHP %s, Moodle %s, %s, %s, %d cores, %.1f GB RAM\n",
    $env['php'],
    $env['moodle'],
    $env['db'],
    $env['cpu'],
    $env['cores'],
    $env['ramgb']
);
foreach ($results['sizes'] as $size => $data) {
    $shape = $data['shape'] ?? [];
    printf(
        "\n[%s] %d cues, %d gaps; %d sequential learners, %d concurrent; repeat %d\n",
        $size,
        $shape['cues'] ?? 0,
        $shape['gaps'] ?? 0,
        $learners,
        $workers,
        $repeat
    );
    printf(
        "%-36s %5s %8s %8s %8s %8s %4s %9s %6s %6s %8s\n",
        'operation',
        'n',
        'p50 ms',
        'p95 ms',
        'p99 ms',
        'max ms',
        'err',
        'queries',
        'reads',
        'writes',
        'peak MB'
    );
    ksort($data['ops']);
    foreach ($data['ops'] as $op => $s) {
        printf(
            "%-36s %5d %8.1f %8.1f %8.1f %8.1f %4d %9s %6d %6d %8.2f\n",
            $op,
            $s['n'],
            $s['p50'],
            $s['p95'],
            $s['p99'],
            $s['max'],
            $s['errors'],
            $s['qmin'] === $s['qmax'] ? $s['qmax'] : "{$s['qmin']}-{$s['qmax']}",
            $s['reads'],
            $s['writes'],
            $s['peakmb']
        );
    }
    if (isset($data['nplus1_submit'])) {
        printf(
            "N+1 probe: answer 1 cost %s queries, answer %d cost %s\n",
            $data['nplus1_submit']['first'],
            $data['nplus1_submit']['answers'],
            $data['nplus1_submit']['last']
        );
    }
    if (isset($data['concurrency'])) {
        printf(
            "concurrency: %d processes released together, wall %.0f ms, failed processes %d\n",
            $data['concurrency']['workers'],
            $data['concurrency']['wallms'],
            $data['concurrency']['failedprocesses']
        );
    }
}
if ($results['explain']) {
    $ex = $results['explain'];
    printf(
        "\nquery plans (%s, %s): %d distinct statements on plugin tables; rows %s\n",
        $env['db'],
        'after ANALYZE',
        $ex['statements'] ?? 0,
        json_encode($ex['rows'] ?? [])
    );
    foreach ($ex['plans'] ?? [] as $plan) {
        printf("  %3dx %s\n       %s\n", $plan['count'] ?? 0, json_encode($plan['access']), substr($plan['sql'], 0, 150));
    }
    printf("tables without a usable index: %d\n", count($ex['findings'] ?? []));
}
if ($options['json'] !== '') {
    file_put_contents($options['json'], json_encode($results, JSON_PRETTY_PRINT));
}
foreach ($breaches as $breach) {
    echo "BUDGET BREACH {$breach}\n";
}
echo $options['nobudgets'] === '1' ? "Budgets not checked (--nobudgets).\n"
    : ($breaches ? count($breaches) . " budget breach(es).\n" : "All budgets met.\n");
exit($breaches ? 1 : 0);
