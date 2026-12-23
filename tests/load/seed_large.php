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
 * CLI seeder for the load tests: build a large published exercise and mint a
 * REST token, then print the exports the load runners consume.
 *
 * Creates a throwaway course, an elang activity, and a published version with
 * many cues and gaps, enables the REST web service for
 * mod_elang_get_version_content and mints a permanent admin token. It prints
 * `export BASE_URL/TOKEN/CMID/VERSIONID/MEDIABYTES/CUES` lines, which
 * `make load-seed` and .github/scripts/load-site.sh capture. The token line is
 * a credential: load-site.sh moves it into a file only its user can read and
 * deletes the rest of the output.
 *
 * This writes data and enables a web-service protocol: run it on a disposable
 * dev/staging site only, never in production.
 *
 * Usage:  php seed_large.php [numcues=200]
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

require(__DIR__ . '/../../../../config.php');
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->libdir . '/externallib.php');
require_once($CFG->dirroot . '/webservice/lib.php');
require_once($CFG->libdir . '/clilib.php');

global $CFG, $DB;

/**
 * Report a failure on stderr and stop: stdout carries only the export lines,
 * and Moodle's own exception handler would print to stdout.
 *
 * @param string $message What went wrong
 * @return void
 */
function elang_load_fail(string $message): void {
    // Core's cli_error() writes to stderr and ends with exit status 1.
    cli_error("seed_large.php: {$message}");
}

/**
 * Build the load-test medium: the project's 16:9 test clip, padded with an MP4
 * "free" box to the requested size. Writes it to the temp directory once.
 *
 * @param int $bytes The target size
 * @return string The path of the medium
 */
function elang_load_medium(int $bytes): string {
    $clip = file_get_contents(__DIR__ . '/../fixtures/media/ratio-16x9.mp4');
    if ($clip === false || substr($clip, 4, 4) !== 'ftyp') {
        elang_load_fail('The test clip tests/fixtures/media/ratio-16x9.mp4 is missing or not an MP4.');
    }
    $padding = max(8, $bytes - strlen($clip));
    // An ISO base media box: 32-bit big-endian size including the header, type "free".
    $path = make_request_directory() . '/elang-load-medium.mp4';
    file_put_contents($path, $clip . pack('N', $padding) . 'free' . str_repeat("\0", $padding - 8));
    return $path;
}

set_exception_handler(function (Throwable $e): void {
    elang_load_fail(get_class($e) . ': ' . $e->getMessage());
});

if (empty($CFG->wwwroot)) {
    elang_load_fail('No wwwroot configured.');
}

$numcues = isset($argv[1]) ? max(1, (int) $argv[1]) : 200;

$admin = get_admin();
\core\session\manager::set_user($admin);

// A throwaway course and an elang activity in it.
$unique = time();
$course = create_course((object) [
    'fullname' => 'Elang load ' . $unique,
    'shortname' => 'elangload' . $unique,
    'category' => 1,
    'summary' => '',
    'summaryformat' => FORMAT_HTML,
    'format' => 'topics',
]);

$moduleinfo = create_module((object) [
    'modulename' => 'elang',
    'course' => $course->id,
    'section' => 0,
    'visible' => 1,
    'name' => 'Load exercise ' . $unique,
    'introeditor' => ['text' => 'Load test exercise', 'format' => FORMAT_HTML, 'itemid' => 0],
    'language' => 'en',
    'jarothreshold' => 90,
    'grade' => 100,
    'completion' => 0,
    'cmidnumber' => '',
    'groupmode' => 0,
    'groupingid' => 0,
    'visibleoncoursepage' => 1,
]);
$cmid = (int) $moduleinfo->coursemodule;
$elangid = (int) $moduleinfo->instance;

// Build a large draft and publish it. Each cue gets a single-word gap, all keys
// unique — the shape save_draft_content validates.
$cues = [];
for ($c = 1; $c <= $numcues; $c++) {
    $cues[] = [
        'cuekey' => 'c' . $c,
        'sortorder' => $c,
        'starttime' => $c * 2000,
        'endtime' => $c * 2000 + 1800,
        'transcript' => 'Le chat numero ' . $c . ' dort ici',
        'transcriptformat' => FORMAT_PLAIN,
        'gaps' => [[
            'gapkey' => 'g' . $c,
            'sortorder' => 1,
            'charstart' => 3,
            'charlength' => 4,
            'solution' => 'chat',
            'gradingalgorithm' => 'exact',
            'maxlength' => 0,
            'linkurl' => '',
            'answers' => [['sortorder' => 1, 'answer' => 'chats', 'isregex' => 0]],
            'hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => 'animal', 'penalty' => 0.1]],
        ]],
    ];
}

$manager = new \mod_elang\local\domain\version_manager();
$draft = $manager->get_or_create_draft($elangid, (int) $admin->id);
$manager->save_draft_content((int) $draft->id, $cues);

// A medium, because the load plan measures serving it as well. Without one the
// media half of every learner session silently does nothing, and the plan would
// report a clean run while testing half of what it claims to.
//
// The medium has to pass the same checks as any upload (#44): the bytes must be
// a real MP4, not a file with an .mp4 name. elang_load_medium() takes the
// project's own generated 16:9 test clip and pads it with an MP4 "free" box to
// two megabytes — large enough that a Range request is a real Range request,
// small enough that a few thousand do not turn the measurement into a bandwidth
// test. The padding is part of the container, so the file stays a valid MP4.
$mediapath = elang_load_medium(2 * 1024 * 1024);
// The set_draft_media call takes a draft file area, the way the form hands it
// a path — so the file goes into one first.
$draftitemid = file_get_unused_draft_itemid();
get_file_storage()->create_file_from_pathname([
    'contextid' => \context_user::instance((int) $admin->id)->id,
    'component' => 'user',
    'filearea' => 'draft',
    'itemid' => $draftitemid,
    'filepath' => '/',
    'filename' => 'lesson.mp4',
], $mediapath);

$manager->set_draft_media((int) $draft->id, [
    'kind' => 'file',
    'mediadraftitemid' => $draftitemid,
]);

$manager->publish((int) $draft->id, (int) $admin->id);
$version = $manager->get_published($elangid);
if ($version === null) {
    elang_load_fail('Publishing the seeded version failed.');
}
$media = get_file_storage()->get_area_files(
    context_module::instance($cmid)->id,
    'mod_elang',
    'media',
    (int) $version->id,
    'id',
    false
);
$medium = reset($media);
if ($medium === false || (int) $medium->get_filesize() !== filesize($mediapath)) {
    elang_load_fail('The published version carries no medium of the seeded size.');
}

// Enable the REST web service and mint a permanent admin token limited to the
// read endpoint under test.
set_config('enablewebservices', 1);
$protocols = array_filter(explode(',', (string) get_config('core', 'webserviceprotocols')));
if (!in_array('rest', $protocols, true)) {
    $protocols[] = 'rest';
    set_config('webserviceprotocols', implode(',', $protocols));
}

$servicename = 'Elang load test';
$service = $DB->get_record('external_services', ['name' => $servicename]);
if (!$service) {
    $service = (object) [
        'name' => $servicename,
        'enabled' => 1,
        'restrictedusers' => 0,
        // The load plan reads the medium through webservice/pluginfile.php,
        // which refuses a token whose service may not download files.
        'downloadfiles' => 1,
        'uploadfiles' => 0,
        'timecreated' => time(),
        'timemodified' => time(),
        'shortname' => 'elang_load_test',
    ];
    $service->id = $DB->insert_record('external_services', $service);
} else if (empty($service->downloadfiles)) {
    $DB->set_field('external_services', 'downloadfiles', 1, ['id' => $service->id]);
    $service->downloadfiles = 1;
}
$functionlink = [
    'externalserviceid' => $service->id,
    'functionname' => 'mod_elang_get_version_content',
];
if (!$DB->record_exists('external_services_functions', $functionlink)) {
    $DB->insert_record('external_services_functions', $functionlink);
}

$token = external_generate_token(
    EXTERNAL_TOKEN_PERMANENT,
    $service,
    (int) $admin->id,
    \context_system::instance()
);

// Print the exports the Makefile / load runners consume.
echo "export BASE_URL='" . $CFG->wwwroot . "'\n";
echo "export TOKEN='" . $token . "'\n";
echo "export CMID='" . $cmid . "'\n";
echo "export VERSIONID='" . $version->id . "'\n";
echo "export MEDIABYTES='" . $medium->get_filesize() . "'\n";
echo "export CUES='" . $numcues . "'\n";
echo "# Seeded {$numcues} cues into course {$course->id} (cmid {$cmid}).\n";
