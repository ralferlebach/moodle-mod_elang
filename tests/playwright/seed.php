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
 * CLI seeder for the Playwright browser/accessibility tests.
 *
 * Creates a throwaway course, an elang activity with a small published version,
 * and a dedicated editing-teacher login, then prints the `export` lines the
 * Playwright config consumes (ELANG_BASE_URL/USER/PASS/CMID/VERSIONID).
 *
 * Run on a disposable dev/staging site only.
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
require_once($CFG->dirroot . '/user/lib.php');

/**
 * Create a user through whichever API this Moodle offers.
 *
 * Moodle 5.3 moved user_create_user() to \core\user::create_user() and
 * deprecated the function, which then prints a deprecation notice into the
 * seed output. 4.5 to 5.2 have only the function.
 *
 * @param stdClass $user The new user record
 * @return int The new user's id
 */
function elang_seed_create_user(stdClass $user): int {
    if (method_exists(\core\user::class, 'create_user')) {
        return \core\user::create_user($user, true, false);
    }
    return user_create_user($user, true, false);
}

global $CFG, $DB;

$admin = get_admin();
\core\session\manager::set_user($admin);

// Moodle's MathJax filter loads MathJax from a public CDN (cdn.jsdelivr.net);
// on 4.5 it does so on every page. consent.spec.ts asserts every off-site
// request the browser makes, so the test site must not make third-party
// requests of its own: the filter is switched off here and nothing else is
// allowed through. No page in these tests contains mathematics.
require_once($CFG->libdir . '/filterlib.php');
filter_set_global_state('mathjaxloader', TEXTFILTER_DISABLED);

// Backup and restore run in the request, not as background tasks: the journey
// test (#53 DoD1) backs an activity up and restores it through Moodle's pages,
// and a browser test cannot run cron to finish an asynchronous one.
set_config('enableasyncbackup', 0);

$unique = time();
$course = create_course((object) [
    'fullname' => 'Elang PW ' . $unique,
    'shortname' => 'elangpw' . $unique,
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
    'name' => 'Studio fixture ' . $unique,
    'introeditor' => ['text' => 'Playwright fixture', 'format' => FORMAT_HTML, 'itemid' => 0],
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

// A small published version so the view/player and report have content.
$cues = [[
    'cuekey' => 'c1',
    'sortorder' => 1,
    'starttime' => 0,
    'endtime' => 2000,
    'transcript' => 'Le chat dort ici',
    'transcriptformat' => FORMAT_PLAIN,
    'gaps' => [[
        'gapkey' => 'g1',
        'sortorder' => 1,
        'charstart' => 3,
        'charlength' => 4,
        'solution' => 'chat',
        'gradingalgorithm' => 'exact',
        'maxlength' => 0,
        'linkurl' => '',
        'answers' => [],
        'hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => 'animal', 'penalty' => 0.1]],
    ]],
]];

$manager = new \mod_elang\local\domain\version_manager();
$draft = $manager->get_or_create_draft($elangid, (int) $admin->id);
$manager->save_draft_content((int) $draft->id, $cues);

// A medium, before publishing. Subtitles are timed against one, so edit.php
// refuses to open without it and the editor tests would land on the "add a
// medium first" notice instead of the studio. A URL medium needs no file to be
// uploaded, and the browser tests never play it — they check that the editor
// mounts and is operable.
$manager->set_draft_media((int) $draft->id, [
    'kind' => 'url',
    'url' => 'https://example.org/elang-playwright-fixture.mp4',
    'mime' => 'video/mp4',
]);

$manager->publish((int) $draft->id, (int) $admin->id);
$version = $manager->get_published($elangid);
if ($version === null) {
    cli_error('Publishing the seeded version failed.');
}
// Opening edit.php never creates a draft any more (#40): a teacher creates
// one with an explicit POST. The editor tests start where that click leads.
$manager->get_or_create_draft($elangid, (int) $admin->id);

// One activity per subtitle position, plus an audio one. The player renders
// these three cases quite differently — a bounded transcript below the medium,
// or a caption moved over the picture with no transcript underneath — and none
// of that is reachable from a single fixture.
//
// Every one of them needs its own medium and its own published version: the
// player refuses to start an attempt without one, and a version is pinned per
// activity.
$variants = [
    'below' => ['position' => 'below', 'mime' => 'video/mp4', 'url' => 'https://example.org/pw.mp4'],
    'overlaybottom' => ['position' => 'overlaybottom', 'mime' => 'video/mp4', 'url' => 'https://example.org/pw.mp4'],
    'overlaytop' => ['position' => 'overlaytop', 'mime' => 'video/mp4', 'url' => 'https://example.org/pw.mp4'],
    // Stored as an overlay, but audio has no picture to draw one on, so the
    // player must fall back to the display below the medium.
    'audio' => ['position' => 'overlaytop', 'mime' => 'audio/mpeg', 'url' => 'https://example.org/pw.mp3'],

    // An overlay nothing writes into, for the one assertion that depends on a
    // gap still being unanswered.
    //
    // An attempt outlives the test that started it, and the suite runs twice
    // over one seeding — once per browser. So the second pass met a gap the
    // first pass had typed "test" into, autofocus correctly did not happen
    // because there was nothing left to answer, and the test failed for a
    // reason that had nothing to do with what it checks. Sharing a fixture
    // between a test that reads and a test that writes is the bug; a second
    // activity is the fix.
    'overlayfocus' => ['position' => 'overlaytop', 'mime' => 'video/mp4', 'url' => 'https://example.org/pw.mp4'],
];

// Four real clips, in four shapes, served from this site. The variants above
// point at URLs that do not resolve, which is fine for everything that only
// needs a player to render — but a video element that never loads reports no
// dimensions, so the canvas can never take the shape of its picture, and the
// one thing these fixtures exist to show could not happen.
foreach (['16x9', '4x3', '9x16', '21x9'] as $ratio) {
    $variants['ratio' . $ratio] = [
        'position' => 'overlaybottom',
        'mime' => 'video/mp4',
        'url' => $CFG->wwwroot . '/mod/elang/tests/fixtures/media/ratio-' . $ratio . '.mp4',
    ];
}

$variantcmids = [];
foreach ($variants as $key => $variant) {
    $info = create_module((object) [
        'modulename' => 'elang',
        'course' => $course->id,
        'section' => 0,
        'visible' => 1,
        'name' => 'Player ' . $key . ' ' . $unique,
        'introeditor' => ['text' => 'Playwright fixture', 'format' => FORMAT_HTML, 'itemid' => 0],
        'language' => 'en',
        'jarothreshold' => 90,
        'grade' => 100,
        'completion' => 0,
        'cmidnumber' => '',
        'groupmode' => 0,
        'groupingid' => 0,
        'visibleoncoursepage' => 1,
        'subtitleposition' => $variant['position'],
        'cuepausemode' => 'auto',
    ]);

    $variantdraft = $manager->get_or_create_draft((int) $info->instance, (int) $admin->id);
    $manager->save_draft_content((int) $variantdraft->id, $cues);
    $manager->set_draft_media((int) $variantdraft->id, [
        'kind' => 'url',
        'url' => $variant['url'],
        'mime' => $variant['mime'],
    ]);
    $manager->publish((int) $variantdraft->id, (int) $admin->id);

    $variantcmids[$key] = (int) $info->coursemodule;
}

// A provider medium behind the consent prompt (#44): the browser test answers
// every request to the provider's hosts itself, so nothing leaves the machine,
// and checks that none is made before the learner agrees.
set_config('providerconsent', '1', 'mod_elang');
$providerinfo = create_module((object) [
    'modulename' => 'elang',
    'course' => $course->id,
    'section' => 0,
    'visible' => 1,
    'name' => 'Player provider ' . $unique,
    'introeditor' => ['text' => 'Playwright fixture', 'format' => FORMAT_HTML, 'itemid' => 0],
    'language' => 'en',
    'jarothreshold' => 90,
    'grade' => 100,
    'completion' => 0,
    'cmidnumber' => '',
    'groupmode' => 0,
    'groupingid' => 0,
    'visibleoncoursepage' => 1,
    'subtitleposition' => 'below',
    'cuepausemode' => 'auto',
]);
$providerdraft = $manager->get_or_create_draft((int) $providerinfo->instance, (int) $admin->id);
$manager->save_draft_content((int) $providerdraft->id, $cues);
$manager->set_draft_media((int) $providerdraft->id, [
    'kind' => 'provider',
    'provider' => 'youtube',
    'providerref' => 'dQw4w9WgXcQ',
]);
$manager->publish((int) $providerdraft->id, (int) $admin->id);

// A long transcript, for the cue list. Forty cues is what the workspace was
// built for: before it, every one of them rendered its whole form at once.
$longinfo = create_module((object) [
    'modulename' => 'elang',
    'course' => $course->id,
    'section' => 0,
    'visible' => 1,
    'name' => 'Long transcript ' . $unique,
    'introeditor' => ['text' => 'Playwright fixture', 'format' => FORMAT_HTML, 'itemid' => 0],
    'language' => 'en',
    'jarothreshold' => 90,
    'grade' => 100,
    'completion' => 0,
    'cmidnumber' => '',
    'groupmode' => 0,
    'groupingid' => 0,
    'visibleoncoursepage' => 1,
]);

// Four hundred cues, not forty: a transcript of a full lesson recording. The
// player builds every cue's markup up front so that synchronisation and Enter
// navigation can reach all of them, which is exactly the case that has to stay
// usable.
$longcues = [];
for ($i = 1; $i <= 400; $i++) {
    $longcues[] = [
        'cuekey' => 'lc' . $i,
        'sortorder' => $i,
        'starttime' => ($i - 1) * 2000,
        'endtime' => $i * 2000,
        'transcript' => 'Sentence number ' . $i . ' of the long transcript',
        'transcriptformat' => FORMAT_PLAIN,
        'gaps' => [[
            'gapkey' => 'lg' . $i,
            'sortorder' => 1,
            'charstart' => 0,
            'charlength' => 8,
            'solution' => 'Sentence',
            'gradingalgorithm' => 'exact',
            'maxlength' => 0,
            'linkurl' => '',
            'answers' => [],
            'hints' => [],
        ]],
    ];
}

$longdraft = $manager->get_or_create_draft((int) $longinfo->instance, (int) $admin->id);
$manager->save_draft_content((int) $longdraft->id, $longcues);
$manager->set_draft_media((int) $longdraft->id, [
    'kind' => 'url',
    'url' => 'https://example.org/pw-long.mp4',
    'mime' => 'video/mp4',
]);
// Published, or view.php shows its "nothing to play yet" notice and the player
// never runs — which is the one thing this fixture exists to exercise.
$manager->publish((int) $longdraft->id, (int) $admin->id);
$manager->get_or_create_draft((int) $longinfo->instance, (int) $admin->id);

// A dedicated editing teacher with a known password to drive the editor.
$username = 'elang_pw_' . $unique;
$password = 'Elang-pw-' . $unique . '!';
$user = $DB->get_record('user', ['username' => $username]);
if (!$user) {
    $newuser = (object) [
        'username' => $username,
        'auth' => 'manual',
        'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id,
        'email' => $username . '@example.invalid',
        'firstname' => 'Elang',
        'lastname' => 'Author',
        'password' => $password,
    ];
    $userid = elang_seed_create_user($newuser);
    $user = $DB->get_record('user', ['id' => $userid], '*', MUST_EXIST);
}

$editingteacher = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
$context = \context_course::instance($course->id);
role_assign($editingteacher->id, $user->id, $context->id);
enrol_try_internal_enrol($course->id, $user->id, $editingteacher->id);

// A learner as well. Only the student archetype holds mod/elang:attempt, so the
// teacher above cannot start an attempt and the player refuses to load for
// them — correctly. Anything about what a learner sees has to be driven by a
// learner.
$studentname = 'elang_pw_student_' . $unique;
$studentpassword = 'Elang-st-' . $unique . '!';
$student = $DB->get_record('user', ['username' => $studentname]);
if (!$student) {
    $newstudent = (object) [
        'username' => $studentname,
        'auth' => 'manual',
        'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id,
        'email' => $studentname . '@example.invalid',
        'firstname' => 'Elang',
        'lastname' => 'Learner',
        'password' => $studentpassword,
    ];
    $student = $DB->get_record(
        'user',
        ['id' => elang_seed_create_user($newstudent)],
        '*',
        MUST_EXIST
    );
}

$studentrole = $DB->get_record('role', ['shortname' => 'student'], '*', MUST_EXIST);
role_assign($studentrole->id, $student->id, $context->id);
enrol_try_internal_enrol($course->id, $student->id, $studentrole->id);

// Languages for the i18n, right-to-left and CJK tests (#46, #53). Only the
// langconfig is written (tests/fixtures/language_stub.php): the plugin's own
// strings for these languages come from mod/elang/lang/, Moodle core stays in
// English, and nothing is downloaded. A pack that is already installed is used
// as it is.
require_once($CFG->dirroot . '/mod/elang/tests/fixtures/language_stub.php');
foreach (array_keys(\mod_elang\fixtures\language_stub::LANGUAGES) as $lang) {
    \mod_elang\fixtures\language_stub::install($lang);
}

/**
 * Create a published activity from cues, with a medium served by this site.
 *
 * @param stdClass $course The course
 * @param string $name The activity name
 * @param array $cues The cues
 * @param bool $publish Whether to publish (otherwise a draft with only the medium)
 * @return stdClass The module info
 */
function elang_seed_activity(stdClass $course, string $name, array $cues, bool $publish): stdClass {
    global $CFG;

    $info = create_module((object) [
        'modulename' => 'elang',
        'course' => $course->id,
        'section' => 0,
        'visible' => 1,
        'name' => $name,
        'introeditor' => ['text' => 'Playwright fixture', 'format' => FORMAT_HTML, 'itemid' => 0],
        'language' => 'en',
        'jarothreshold' => 90,
        'grade' => 100,
        'completion' => 0,
        'cmidnumber' => '',
        'groupmode' => 0,
        'groupingid' => 0,
        'visibleoncoursepage' => 1,
        'subtitleposition' => 'below',
        'cuepausemode' => 'auto',
    ]);
    $manager = new \mod_elang\local\domain\version_manager();
    $admin = get_admin();
    $draft = $manager->get_or_create_draft((int) $info->instance, (int) $admin->id);
    if ($cues !== []) {
        $manager->save_draft_content((int) $draft->id, $cues);
    }
    // A local clip: the medium loads from this site and nothing leaves it.
    $manager->set_draft_media((int) $draft->id, [
        'kind' => 'url',
        'url' => $CFG->wwwroot . '/mod/elang/tests/fixtures/media/ratio-16x9.mp4',
        'mime' => 'video/mp4',
    ]);
    if ($publish) {
        $manager->publish((int) $draft->id, (int) $admin->id);
    }

    return $info;
}

/**
 * One cue with one exact gap, offsets counted in code points like the domain.
 *
 * @param int $n The cue number
 * @param string $transcript The cue text
 * @param string $solution The gap's solution, which must occur in the text
 * @param string $hint The hint text
 * @return array The cue
 */
function elang_seed_cue(int $n, string $transcript, string $solution, string $hint): array {
    $start = core_text::strpos($transcript, $solution);
    return [
        'cuekey' => 'u' . $n,
        'sortorder' => $n,
        'starttime' => ($n - 1) * 2000,
        'endtime' => $n * 2000,
        'transcript' => $transcript,
        'transcriptformat' => FORMAT_PLAIN,
        'gaps' => [[
            'gapkey' => 'ug' . $n,
            'sortorder' => 1,
            'charstart' => $start,
            'charlength' => core_text::strlen($solution),
            'solution' => $solution,
            'gradingalgorithm' => 'exact',
            'maxlength' => 0,
            'linkurl' => '',
            'answers' => [],
            'hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => $hint, 'penalty' => 0.1]],
        ]],
    ];
}

// File delivery (#49 AK2): an activity whose medium is an uploaded file,
// served by mod_elang_pluginfile() (lib.php), published, plus a later draft
// with another uploaded file that is not published. The browser test fetches
// both URLs as the learner (published: delivered; draft: refused), as a user
// outside the course (refused) and as the author (both delivered).
$fileinfo = elang_seed_activity($course, 'File delivery ' . $unique, [
    elang_seed_cue(1, 'Ein Satz mit Lücke', 'Lücke', 'Loch'),
], false);
$filecontext = \context_module::instance($fileinfo->coursemodule);
$fileversions = [];
foreach (['published' => 'ratio-16x9.mp4', 'draft' => 'ratio-4x3.mp4'] as $state => $clip) {
    $draftversion = $manager->get_or_create_draft((int) $fileinfo->instance, (int) $admin->id);
    $draftitemid = file_get_unused_draft_itemid();
    get_file_storage()->create_file_from_pathname((object) [
        'contextid' => \context_user::instance((int) $admin->id)->id,
        'component' => 'user',
        'filearea' => 'draft',
        'itemid' => $draftitemid,
        'filepath' => '/',
        'filename' => $clip,
        'mimetype' => 'video/mp4',
    ], $CFG->dirroot . '/mod/elang/tests/fixtures/media/' . $clip);
    $manager->set_draft_media((int) $draftversion->id, ['kind' => 'file', 'mediadraftitemid' => $draftitemid]);
    if ($state === 'published') {
        $manager->publish((int) $draftversion->id, (int) $admin->id);
    }
    $fileversions[$state] = [
        'url' => \moodle_url::make_pluginfile_url(
            $filecontext->id,
            'mod_elang',
            'media',
            (int) $draftversion->id,
            '/',
            $clip
        )->out(false),
        'sha256' => hash_file('sha256', $CFG->dirroot . '/mod/elang/tests/fixtures/media/' . $clip),
    ];
}

// Someone with an account on the site but not in the course.
$strangername = 'elang_pw_stranger_' . $unique;
$strangerpassword = 'Elang-sx-' . $unique . '!';
if (!$DB->record_exists('user', ['username' => $strangername])) {
    elang_seed_create_user((object) [
        'username' => $strangername,
        'auth' => 'manual',
        'confirmed' => 1,
        'mnethostid' => $CFG->mnet_localhost_id,
        'email' => $strangername . '@example.invalid',
        'firstname' => 'Elang',
        'lastname' => 'Stranger',
        'password' => $strangerpassword,
    ]);
}

// Content in several scripts (#53 AK2/DoD2): a precomposed accent, Japanese,
// Arabic (right-to-left inside a left-to-right page and the other way round),
// an emoji outside the Basic Multilingual Plane before the gap — which is
// where code-unit and code-point offsets part ways — and Upper Sorbian.
//
// The end-to-end journey (#53 DoD1) starts from a draft that has a medium and
// nothing else: everything the learner later answers is authored in the test.
//
// One of each per browser project. Both tests write — answers, an attempt, a
// published version — and the suite runs once per browser over one seeding;
// a shared activity would hand the second browser the first one's results.
$perproject = [];
foreach (['chromium', 'firefox'] as $project) {
    $perproject['UNICODE_' . strtoupper($project)] = elang_seed_activity($course, 'Unicode ' . $project . ' ' . $unique, [
        elang_seed_cue(1, 'Le café est très bon', 'café', 'boisson'),
        elang_seed_cue(2, '東京は日本の首都です', '首都', 'しゅと'),
        elang_seed_cue(3, 'مرحبا بالعالم', 'بالعالم', 'العالم'),
        elang_seed_cue(4, 'Hallo 👋 Welt', 'Welt', 'Erde'),
        elang_seed_cue(5, 'Dobry dźeń, kak so maš?', 'dźeń', 'dzień'),
    ], true);
    $perproject['E2E_' . strtoupper($project)] = elang_seed_activity($course, 'Journey ' . $project . ' ' . $unique, [], false);
}

echo "export ELANG_BASE_URL='" . $CFG->wwwroot . "'\n";
echo "export ELANG_USER='" . $username . "'\n";
echo "export ELANG_PASS='" . $password . "'\n";
echo "export ELANG_CMID='" . $cmid . "'\n";
echo "export ELANG_VERSIONID='" . $version->id . "'\n";
echo "export ELANG_CMID_BELOW='" . $variantcmids['below'] . "'\n";
echo "export ELANG_CMID_OVERLAYBOTTOM='" . $variantcmids['overlaybottom'] . "'\n";
echo "export ELANG_CMID_OVERLAYTOP='" . $variantcmids['overlaytop'] . "'\n";
echo "export ELANG_CMID_AUDIO='" . $variantcmids['audio'] . "'\n";
echo "export ELANG_CMID_OVERLAYFOCUS='" . $variantcmids['overlayfocus'] . "'\n";
foreach (['16x9', '4x3', '9x16', '21x9'] as $ratio) {
    echo "export ELANG_CMID_RATIO_" . strtoupper(str_replace('x', 'X', $ratio))
        . "='" . $variantcmids['ratio' . $ratio] . "'\n";
}
echo "export ELANG_CMID_LONG='" . $longinfo->coursemodule . "'\n";
echo "export ELANG_CMID_PROVIDER='" . $providerinfo->coursemodule . "'\n";
echo "export ELANG_STUDENT='" . $studentname . "'\n";
echo "export ELANG_STUDENT_PASS='" . $studentpassword . "'\n";
echo "export ELANG_COURSEID='" . $course->id . "'\n";
echo "export ELANG_STRANGER='" . $strangername . "'\n";
echo "export ELANG_STRANGER_PASS='" . $strangerpassword . "'\n";
foreach ($fileversions as $state => $file) {
    echo "export ELANG_FILE_" . strtoupper($state) . "_URL='" . $file['url'] . "'\n";
    echo "export ELANG_FILE_" . strtoupper($state) . "_SHA256='" . $file['sha256'] . "'\n";
}
foreach ($perproject as $key => $info) {
    echo "export ELANG_CMID_" . $key . "='" . $info->coursemodule . "'\n";
}
