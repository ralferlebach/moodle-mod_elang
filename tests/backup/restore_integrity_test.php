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

namespace mod_elang\backup;

use backup;
use backup_controller;
use restore_controller;
use restore_dbops;
use mod_elang\local\domain\attempt_manager;
use mod_elang\local\domain\content_validator;
use mod_elang\local\domain\version_manager;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Restore fails closed: manipulated synthetic backups never leave usable
 * invalid content, foreign pointers or orphaned learner data behind, while a
 * genuine copy keeps everything, renumbered and verifiable.
 *
 * Every fixture is a real backup of a real activity, taken with the backup
 * controller, whose activity XML is then edited before the restore — the same
 * bytes a hand-edited or foreign .mbz would deliver.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_elang_activity_structure_step
 * @covers     \restore_elang_activity_structure_step
 * @covers     \mod_elang\local\domain\version_manager::get_published
 */
final class restore_integrity_test extends \advanced_testcase {
    /** @var array Warnings written to the restore log by the last restore. */
    private $warnings = [];

    /**
     * A course with an archived version 1 and a published version 2 (with a
     * video file), a finished attempt on each, and the student who made them.
     *
     * @param array $elangfields Activity fields, e.g. grade
     * @return \stdClass
     */
    private function seed(array $elangfields = []): \stdClass {
        global $DB, $USER;

        $seed = new \stdClass();
        $seed->course = $this->getDataGenerator()->create_course();
        $seed->student = $this->getDataGenerator()->create_and_enrol($seed->course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $seed->elang = $generator->create_instance(['course' => $seed->course->id, 'language' => 'fr'] + $elangfields);
        $seed->context = \context_module::instance(get_coursemodule_from_instance('elang', $seed->elang->id)->id);

        $versions = new version_manager();
        $draft = $versions->get_or_create_draft($seed->elang->id);
        $cue = $generator->create_cue(['versionid' => $draft->id, 'cuekey' => 'c1', 'transcript' => 'Le chat dort']);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'gapkey' => 'g1', 'solution' => 'chat',
            'charstart' => 3, 'charlength' => 4]);
        $generator->create_gapanswer(['gapid' => $gap->id, 'answer' => 'chats']);
        $generator->create_gaphint(['gapid' => $gap->id, 'level' => 1, 'hinttext' => 'animal', 'penalty' => 0.5]);
        $seed->v1 = $versions->publish($draft->id);

        $attempts = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $a1 = $attempts->start_attempt($seed->elang->id, $seed->student->id, $seed->v1->id);
        $attempts->submit_response($a1->id, $gap->id, 'chat');
        $attempts->finish_attempt($a1->id);

        $draft = $versions->get_or_create_draft($seed->elang->id);
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance((int) $USER->id)->id, 'component' => 'user', 'filearea' => 'draft',
            'itemid' => $draftid, 'filepath' => '/', 'filename' => 'clip.mp4',
        ], file_get_contents(__DIR__ . '/../fixtures/media/ratio-16x9.mp4'));
        $versions->set_draft_media($draft->id, ['kind' => 'file', 'mediadraftitemid' => $draftid]);
        $seed->v2 = $versions->publish($draft->id);
        $seed->gap2 = (int) $DB->get_field_sql(
            'SELECT g.id FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid WHERE c.versionid = ?',
            [$seed->v2->id]
        );
        $seed->gap1 = (int) $gap->id;
        $a2 = $attempts->start_attempt($seed->elang->id, $seed->student->id, $seed->v2->id);
        $attempts->submit_response($a2->id, $seed->gap2, 'chats');
        $attempts->finish_attempt($a2->id);
        $seed->a1 = $a1;
        $seed->a2 = $a2;

        return $seed;
    }

    /**
     * Back up a course into the temp directory and return the backup id.
     *
     * @param int $courseid The course
     * @return string
     */
    private function backup(int $courseid): string {
        global $CFG, $USER;
        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $courseid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            (int) $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        return $backupid;
    }

    /**
     * Edit the elang activity XML of a backup.
     *
     * @param string $backupid The backup
     * @param callable $edit Receives a DOMXPath on the activity document
     * @return void
     */
    private function edit(string $backupid, callable $edit): void {
        global $CFG;
        $files = glob($CFG->backuptempdir . '/' . $backupid . '/activities/elang_*/elang.xml');
        $this->assertCount(1, $files);
        $dom = new \DOMDocument();
        $dom->load($files[0]);
        $edit(new \DOMXPath($dom));
        $dom->save($files[0]);
    }

    /**
     * Set the text of every node an XPath expression selects.
     *
     * @param \DOMXPath $xpath The document
     * @param string $query The expression
     * @param string $value The new text
     * @return void
     */
    private static function set(\DOMXPath $xpath, string $query, string $value): void {
        $nodes = $xpath->query($query);
        if ($nodes->length === 0) {
            throw new \coding_exception('Nothing matches ' . $query);
        }
        foreach ($nodes as $node) {
            $node->nodeValue = $value;
        }
    }

    /**
     * Restore a backup into a new course as the given user, collecting the
     * warnings the restore writes to its log.
     *
     * @param string $backupid The backup
     * @param int $userid The restoring user
     * @return \stdClass The restored elang record
     */
    private function restore(string $backupid, int $userid): \stdClass {
        global $DB;
        $courseid = restore_dbops::create_new_course('Restored', 'R' . random_string(6), 1);
        $rc = new restore_controller(
            $backupid,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            $userid,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(true);
        require_once(__DIR__ . '/../fixtures/restore_warning_capture.php');
        \mod_elang\fixtures\restore_warning_capture::$messages = [];
        $capture = new \mod_elang\fixtures\restore_warning_capture(backup::LOG_WARNING);
        $logger = $rc->get_logger();
        while ($logger->get_next() !== null) {
            $logger = $logger->get_next();
        }
        $logger->set_next($capture);
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        $this->warnings = \mod_elang\fixtures\restore_warning_capture::$messages;

        $cms = get_coursemodules_in_course('elang', $courseid);
        $this->assertCount(1, $cms);
        return $DB->get_record('elang', ['id' => reset($cms)->instance], '*', MUST_EXIST);
    }

    /**
     * The referential integrity every restored activity must have, as SQL.
     *
     * @param int $elangid The activity
     * @return void
     */
    private function assert_integrity(int $elangid): void {
        global $DB;
        // The pointer names nothing, or a published version of this activity.
        $pointer = (int) $DB->get_field('elang', 'currentversionid', ['id' => $elangid]);
        if ($pointer) {
            $this->assertTrue($DB->record_exists(
                'elang_version',
                ['id' => $pointer, 'elangid' => $elangid, 'status' => version_manager::STATUS_PUBLISHED]
            ));
        }
        $this->assertLessThanOrEqual(1, $DB->count_records(
            'elang_version',
            ['elangid' => $elangid, 'status' => version_manager::STATUS_PUBLISHED]
        ));
        // Attempts pin versions of this activity that learners could have used.
        $this->assertSame(0, (int) $DB->count_records_sql(
            "SELECT COUNT(1) FROM {elang_attempt} a
          LEFT JOIN {elang_version} v ON v.id = a.versionid AND v.elangid = a.elangid AND v.status <> 'draft'
              WHERE a.elangid = ? AND v.id IS NULL",
            [$elangid]
        ));
        // Every attempt belongs to an existing user.
        $this->assertSame(0, (int) $DB->count_records_sql(
            'SELECT COUNT(1) FROM {elang_attempt} a LEFT JOIN {user} u ON u.id = a.userid WHERE a.elangid = ? AND u.id IS NULL',
            [$elangid]
        ));
        // Every response answers a gap of its attempt's own version.
        $this->assertSame(0, (int) $DB->count_records_sql(
            'SELECT COUNT(1) FROM {elang_response} r
               JOIN {elang_attempt} a ON a.id = r.attemptid
          LEFT JOIN {elang_gap} g ON g.id = r.gapid
          LEFT JOIN {elang_cue} c ON c.id = g.cueid AND c.versionid = a.versionid
              WHERE a.elangid = ? AND c.id IS NULL',
            [$elangid]
        ));
    }

    /**
     * The content a restored version holds, for comparison with its source.
     *
     * @param int $versionid The version
     * @return array
     */
    private static function content(int $versionid): array {
        return (new version_manager())->load_version_content($versionid);
    }

    /**
     * Manipulated content in the current version: each case is refused, the
     * version and its attempts are removed, nothing invalid stays usable, the
     * activity is left unpublished, and the log says why in the user's language.
     *
     * @return array name => [edit callable, reason string id]
     */
    public static function invalid_content_cases(): array {
        $v2 = '/activity/elang/versions/version[2]/cues/cue[1]/gaps/gap[1]';
        return [
            'invalid regex' => [function (\DOMXPath $x) use ($v2) {
                self::set($x, "$v2/answers/answer[1]/isregex", '1');
                self::set($x, "$v2/answers/answer[1]/answer", '(ch');
            }, 'restore_reason_content'],
            'catastrophic regex' => [function (\DOMXPath $x) use ($v2) {
                self::set($x, "$v2/answers/answer[1]/isregex", '1');
                self::set($x, "$v2/answers/answer[1]/answer", '^(a+)+$');
            }, 'restore_reason_content'],
            'unknown algorithm' => [fn(\DOMXPath $x) => self::set($x, "$v2/gradingalgorithm", 'levenshtein'),
                'restore_reason_content'],
            'unknown hint type' => [fn(\DOMXPath $x) => self::set($x, "$v2/hints/hint[1]/hinttype", 'script'),
                'restore_reason_content'],
            'negative penalty' => [fn(\DOMXPath $x) => self::set($x, "$v2/hints/hint[1]/penalty", '-1'),
                'restore_reason_content'],
            'penalty too large' => [fn(\DOMXPath $x) => self::set($x, "$v2/hints/hint[1]/penalty", '2'),
                'restore_reason_content'],
            'non-finite penalty' => [fn(\DOMXPath $x) => self::set($x, "$v2/hints/hint[1]/penalty", 'NAN'),
                'restore_reason_structure'],
            'offset outside any transcript' => [fn(\DOMXPath $x) => self::set($x, "$v2/charstart", '20000'),
                'restore_reason_content'],
            // Refused while the backup is read (the running total crosses the
            // version budget at this cue), not after the version is loaded.
            'text beyond the version budget' => [fn(\DOMXPath $x) => self::set(
                $x,
                '/activity/elang/versions/version[2]/cues/cue[1]/transcript',
                str_repeat('a', content_validator::MAX_CONTENT_CHARS + 1)
            ), 'restore_reason_content'],
            'regex answers beyond the version budget' => [function (\DOMXPath $x) use ($v2) {
                $answers = $x->query("$v2/answers")->item(0);
                $template = $x->query("$v2/answers/answer[1]")->item(0);
                for ($i = 0; $i <= content_validator::MAX_REGEX_ANSWERS; $i++) {
                    $copy = $template->cloneNode(true);
                    $copy->setAttribute('id', (string) (500000 + $i));
                    $copy->getElementsByTagName('isregex')->item(0)->nodeValue = '1';
                    $copy->getElementsByTagName('answer')->item(0)->nodeValue = 'ch' . $i;
                    $answers->appendChild($copy);
                }
            }, 'restore_reason_content'],
            // The same running total, crossed at a gap and at a hint.
            'gap text beyond the version budget' => [fn(\DOMXPath $x) => self::set(
                $x,
                "$v2/solution",
                str_repeat('a', content_validator::MAX_CONTENT_CHARS + 1)
            ), 'restore_reason_content'],
            'hint text beyond the version budget' => [fn(\DOMXPath $x) => self::set(
                $x,
                "$v2/hints/hint[1]/hinttext",
                str_repeat('a', content_validator::MAX_CONTENT_CHARS + 1)
            ), 'restore_reason_content'],
            'more cues than a version may have' => [function (\DOMXPath $x) {
                $cues = $x->query('/activity/elang/versions/version[2]/cues')->item(0);
                $template = $x->query('/activity/elang/versions/version[2]/cues/cue[1]')->item(0)->cloneNode(true);
                foreach ($x->query('.//gaps', $template) as $gaps) {
                    $gaps->parentNode->removeChild($gaps);
                }
                for ($i = 0; $i < content_validator::MAX_CUES; $i++) {
                    $copy = $template->cloneNode(true);
                    $copy->setAttribute('id', (string) (600000 + $i));
                    $copy->getElementsByTagName('cuekey')->item(0)->nodeValue = 'k' . $i;
                    $cues->appendChild($copy);
                }
            }, 'restore_reason_content'],
            'gap outside its transcript' => [fn(\DOMXPath $x) => self::set($x, "$v2/charstart", '40'),
                'restore_reason_notpublishable'],
            'malformed time' => [fn(\DOMXPath $x) => self::set(
                $x,
                '/activity/elang/versions/version[2]/cues/cue[1]/starttime',
                '1e3'
            ), 'restore_reason_structure'],
            'duplicate cue key' => [function (\DOMXPath $x) {
                $cue = $x->query('/activity/elang/versions/version[2]/cues/cue[1]')->item(0);
                $copy = $cue->cloneNode(true);
                $copy->setAttribute('id', '987654');
                foreach ($x->query('.//gap', $copy) as $i => $gap) {
                    $gap->setAttribute('id', (string) (987660 + $i));
                }
                $cue->parentNode->appendChild($copy);
            }, 'restore_reason_duplicatekey'],
            'duplicate gap key' => [function (\DOMXPath $x) use ($v2) {
                $gap = $x->query($v2)->item(0);
                $copy = $gap->cloneNode(true);
                $copy->setAttribute('id', '987655');
                $gap->parentNode->appendChild($copy);
            }, 'restore_reason_duplicatekey'],
            'file medium relabelled as a URL medium' => [
                fn(\DOMXPath $x) => self::set($x, '/activity/elang/versions/version[2]/mediakind', 'url'),
                'restore_reason_media',
            ],
        ];
    }

    /**
     * Invalid content never survives as usable data.
     *
     * @dataProvider invalid_content_cases
     * @param callable $edit The manipulation
     * @param string $reason The reason the log must give
     * @return void
     */
    public function test_invalid_content_is_refused(callable $edit, string $reason): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();

        $backupid = $this->backup($seed->course->id);
        $this->edit($backupid, $edit);
        $restored = $this->restore($backupid, (int) $USER->id);

        $this->assertEmpty($restored->currentversionid);
        $this->assertNull((new version_manager())->get_published($restored->id));
        $this->assertFalse($DB->record_exists('elang_version', ['elangid' => $restored->id, 'versionnumber' => 2]));
        // Version 1 was valid and is kept as history, with its attempt.
        $v1 = $DB->get_record('elang_version', ['elangid' => $restored->id, 'versionnumber' => 1], '*', MUST_EXIST);
        $this->assertSame(version_manager::STATUS_ARCHIVED, $v1->status);
        $this->assertSame(1, $DB->count_records('elang_attempt', ['elangid' => $restored->id]));
        $this->assert_integrity((int) $restored->id);

        $expected = get_string('restore_versionrejected', 'mod_elang', (object) [
            'version' => 2,
            'reason' => get_string($reason, 'mod_elang'),
        ]);
        $this->assertContains($expected, $this->warnings);
    }

    /**
     * A regex answer restored by someone without mod/elang:useregex in the
     * target is refused with its own message — never turned into a literal.
     * Restored by someone who holds the capability, it keeps its meaning:
     * the same answers are accepted before and after.
     *
     * @return void
     */
    public function test_regex_answers_need_the_capability_and_keep_their_meaning(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $DB->set_field_select('elang_gapanswer', 'isregex', 1, 'gapid IN (?, ?)', [$seed->gap1, $seed->gap2]);
        $DB->set_field_select('elang_gapanswer', 'answer', '^ch(at|ien)s?$', 'gapid IN (?, ?)', [$seed->gap1, $seed->gap2]);

        $manager = $this->getDataGenerator()->create_user();
        $managerrole = $DB->get_field('role', 'id', ['shortname' => 'manager']);
        role_assign($managerrole, $manager->id, \context_system::instance()->id);
        assign_capability('mod/elang:useregex', CAP_PROHIBIT, $managerrole, \context_system::instance()->id, true);

        $restored = $this->restore($this->backup($seed->course->id), (int) $manager->id);
        $this->assertEmpty($restored->currentversionid);
        $this->assertSame(0, $DB->count_records('elang_version', ['elangid' => $restored->id]));
        $this->assertSame(0, $DB->count_records_sql(
            'SELECT COUNT(1) FROM {elang_gapanswer} a JOIN {elang_gap} g ON g.id = a.gapid JOIN {elang_cue} c ON c.id = g.cueid
               JOIN {elang_version} v ON v.id = c.versionid WHERE v.elangid = ?',
            [$restored->id]
        ));
        $this->assertContains(get_string('restore_versionrejected', 'mod_elang', (object) [
            'version' => 2, 'reason' => get_string('restore_reason_regex', 'mod_elang')]), $this->warnings);

        $restored = $this->restore($this->backup($seed->course->id), (int) $USER->id);
        $current = (new version_manager())->get_published($restored->id);
        $this->assertNotNull($current);
        $this->assertSame(self::content((int) $seed->v2->id), self::content((int) $current->id));

        $evaluator = new answer_evaluator(new script_handler_manager([]));
        foreach (['chiens' => true, 'chat' => true, 'cheval' => false] as $response => $accepted) {
            foreach ([(int) $seed->v2->id, (int) $current->id] as $versionid) {
                $gap = $DB->get_record_sql('SELECT g.* FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid
                    WHERE c.versionid = ?', [$versionid]);
                $answers = array_values($DB->get_records('elang_gapanswer', ['gapid' => $gap->id]));
                $result = $evaluator->evaluate($gap->solution, $gap->gradingalgorithm, $answers, 'fr', $response, 0.8);
                $this->assertSame($accepted, $result->accepted, "$response on $versionid");
            }
        }
    }

    /**
     * Pointer manipulations: an unknown id, an id that collides with another
     * activity's version on this site, a draft and an archived version. The
     * activity always ends up unpublished, never pointing at a foreign or
     * unusable version, and no learner surface shows foreign content.
     *
     * @return void
     */
    public function test_pointer_manipulations_fail_closed(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $foreign = $this->seed();

        $cases = [
            'unknown id' => fn(\DOMXPath $x) => self::set($x, '/activity/elang/currentversionid', '99999999'),
            'foreign id on this site' => fn(\DOMXPath $x) => self::set(
                $x,
                '/activity/elang/currentversionid',
                (string) $foreign->v2->id
            ),
            'draft' => function (\DOMXPath $x) {
                self::set($x, '/activity/elang/versions/version[2]/status', 'draft');
            },
            'archived' => function (\DOMXPath $x) use ($seed) {
                self::set($x, '/activity/elang/currentversionid', (string) $seed->v1->id);
            },
        ];
        foreach ($cases as $name => $edit) {
            $backupid = $this->backup($seed->course->id);
            $this->edit($backupid, $edit);
            $restored = $this->restore($backupid, (int) $USER->id);

            $this->assertEmpty($restored->currentversionid, $name);
            $this->assertNotEquals((int) $foreign->v2->id, (int) $restored->currentversionid, $name);
            $this->assertNull((new version_manager())->get_published($restored->id), $name);
            $this->assert_integrity((int) $restored->id);
            $this->assertContains(
                get_string('restore_unpublished', 'mod_elang', format_string($restored->name)),
                $this->warnings,
                $name
            );
        }
    }

    /**
     * Learner records that cannot be tied to this restore are left out:
     * unmapped versions and users, responses to a gap of another version, and
     * attempts whose counters do not fit.
     *
     * @return void
     */
    public function test_unmappable_learner_records_are_left_out(): void {
        global $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $a = '/activity/elang/attempts/attempt';
        $cases = [
            'unknown version' => [fn(\DOMXPath $x) => self::set($x, "{$a}[1]/versionid", '99999999'),
                'restore_reason_unmappedversion'],
            'unknown user' => [fn(\DOMXPath $x) => self::set($x, "{$a}[1]/userid", '99999999'),
                'restore_reason_unmappeduser'],
            'response to a gap of the other version' => [
                fn(\DOMXPath $x) => self::set($x, "{$a}[2]/responses/response[1]/gapid", (string) $seed->gap1),
                'restore_reason_foreigngap',
            ],
            'response to an unknown gap' => [
                fn(\DOMXPath $x) => self::set($x, "{$a}[2]/responses/response[1]/gapid", '99999999'),
                'restore_reason_foreigngap',
            ],
            'counters that do not fit' => [fn(\DOMXPath $x) => self::set($x, "{$a}[2]/totalgaps", '5'),
                'restore_reason_inconsistentattempt'],
        ];
        foreach ($cases as $name => [$edit, $reason]) {
            $backupid = $this->backup($seed->course->id);
            $this->edit($backupid, $edit);
            $restored = $this->restore($backupid, (int) $USER->id);
            $this->assertNotEmpty($restored->currentversionid, $name);
            $this->assert_integrity((int) $restored->id);
            $this->assertContains(get_string('restore_learnerdataskipped', 'mod_elang', (object) [
                'count' => 1, 'reason' => get_string($reason, 'mod_elang')]), $this->warnings, $name);
        }
    }

    /**
     * A genuine copy keeps everything: renumbered ids, the video file, both
     * versions, historical attempts on the right versions, the same content and
     * the same content hash as the source.
     *
     * @return void
     */
    public function test_a_genuine_copy_is_complete_and_reproducible(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();

        $restored = $this->restore($this->backup($seed->course->id), (int) $USER->id);
        $this->assertSame([], $this->warnings);
        $this->assert_integrity((int) $restored->id);

        $current = (new version_manager())->get_published($restored->id);
        $this->assertNotEquals((int) $seed->v2->id, (int) $current->id);
        $this->assertSame(2, (int) $current->versionnumber);
        $this->assertSame($seed->v2->contenthash, $current->contenthash);
        $this->assertSame(self::content((int) $seed->v2->id), self::content((int) $current->id));

        $v1 = $DB->get_record('elang_version', ['elangid' => $restored->id, 'versionnumber' => 1], '*', MUST_EXIST);
        $this->assertSame(version_manager::STATUS_ARCHIVED, $v1->status);
        $this->assertSame($seed->v1->contenthash, $v1->contenthash);

        $context = \context_module::instance(get_coursemodule_from_instance('elang', $restored->id)->id);
        $files = get_file_storage()->get_area_files($context->id, 'mod_elang', 'media', $current->id, 'id', false);
        $this->assertCount(1, $files);
        $this->assertSame('clip.mp4', reset($files)->get_filename());

        foreach ([[1, $v1], [2, $current]] as [$number, $version]) {
            $attempt = $DB->get_record(
                'elang_attempt',
                ['elangid' => $restored->id, 'attemptnumber' => $number],
                '*',
                MUST_EXIST
            );
            $this->assertSame((int) $version->id, (int) $attempt->versionid);
            $this->assertSame((int) $seed->student->id, (int) $attempt->userid);
            $this->assertSame(1, $DB->count_records('elang_response', ['attemptid' => $attempt->id]));
        }
    }

    /**
     * A version pointer left inconsistent behind the restore's back (the case a
     * broken older restore could produce) yields nothing on any learner
     * surface: no published version, no attempt start, no file, no transcript.
     *
     * @return void
     */
    /**
     * A medium larger than the destination accepts is not restored as part of
     * a usable version (#44): the same size limit as an upload applies.
     *
     * @return void
     */
    public function test_a_medium_over_the_size_limit_is_refused(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $backupid = $this->backup($seed->course->id);

        set_config('maxbytes', filesize(__DIR__ . '/../fixtures/media/ratio-16x9.mp4') - 1);
        $restored = $this->restore($backupid, (int) $USER->id);

        $this->assertEmpty($restored->currentversionid);
        $this->assertFalse($DB->record_exists('elang_version', ['elangid' => $restored->id, 'versionnumber' => 2]));
        $this->assertContains(get_string('restore_versionrejected', 'mod_elang', (object) [
            'version' => 2, 'reason' => get_string('restore_reason_media', 'mod_elang')]), $this->warnings);
        $this->assert_integrity((int) $restored->id);
    }

    /**
     * The stored totals of a restored attempt must follow from the answers
     * restored with it (#34 AK4). Nothing is graded again: each answer keeps
     * its recorded result, and an attempt whose totals or scores do not add up
     * — because an answer was dropped on the way or a value was altered — is
     * left out with a localised diagnostic instead of being kept or silently
     * recounted.
     *
     * @return void
     */
    public function test_attempt_totals_must_follow_from_the_restored_answers(): void {
        global $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $a = '/activity/elang/attempts/attempt[2]';
        $r = "{$a}/responses/response[1]";
        $structure = 'restore_reason_structure';
        $inconsistent = 'restore_reason_inconsistentattempt';
        $cases = [
            'an answer dropped, the old totals kept' => [function (\DOMXPath $x) use ($r) {
                $node = $x->query($r)->item(0);
                $node->parentNode->removeChild($node);
            }, [$inconsistent]],
            'answered counter changed' => [fn(\DOMXPath $x) => self::set($x, "{$a}/answeredgaps", '0'), [$inconsistent]],
            'exact counter changed' => [fn(\DOMXPath $x) => self::set($x, "{$a}/exactgaps", '0'), [$inconsistent]],
            'hinted counter changed' => [fn(\DOMXPath $x) => self::set($x, "{$a}/hintedgaps", '1'), [$inconsistent]],
            'attempt score changed' => [fn(\DOMXPath $x) => self::set($x, "{$a}/score", '0.5'), [$inconsistent]],
            'answer score changed' => [fn(\DOMXPath $x) => self::set($x, "{$r}/score", '0.25'), [$inconsistent]],
            'negative tries' => [fn(\DOMXPath $x) => self::set($x, "{$r}/tries", '-1'), [$structure, $inconsistent]],
            'negative hint level' => [fn(\DOMXPath $x) => self::set($x, "{$r}/hintlevel", '-1'), [$structure, $inconsistent]],
            'hint level beyond any gap' => [fn(\DOMXPath $x) => self::set($x, "{$r}/hintlevel", '11'),
                [$structure, $inconsistent]],
            'accepted neither 0 nor 1' => [fn(\DOMXPath $x) => self::set($x, "{$r}/accepted", '2'), [$structure, $inconsistent]],
            'unknown result state' => [fn(\DOMXPath $x) => self::set($x, "{$r}/resultstate", 'perfect'),
                [$structure, $inconsistent]],
            'accepted without a match' => [fn(\DOMXPath $x) => self::set($x, "{$r}/resultstate", 'incorrect'),
                [$structure, $inconsistent]],
        ];
        foreach ($cases as $name => [$edit, $reasons]) {
            $backupid = $this->backup($seed->course->id);
            $this->edit($backupid, $edit);
            $restored = $this->restore($backupid, (int) $USER->id);
            $this->assert_integrity((int) $restored->id);
            $this->assertSame(1, $DB->count_records('elang_attempt', ['elangid' => $restored->id]), $name);
            $kept = $DB->get_record('elang_attempt', ['elangid' => $restored->id], '*', MUST_EXIST);
            $this->assertEquals(1, $kept->attemptnumber, $name . ': only the untouched attempt stays');
            foreach ($reasons as $reason) {
                $this->assertContains(get_string('restore_learnerdataskipped', 'mod_elang', (object) [
                    'count' => 1, 'reason' => get_string($reason, 'mod_elang')]), $this->warnings, "$name: $reason");
            }
        }

        // A consistent change is kept as recorded: the answer was helped by
        // the level-1 hint (penalty 0.5), and every total says so.
        $backupid = $this->backup($seed->course->id);
        $this->edit($backupid, function (\DOMXPath $x) use ($a, $r) {
            self::set($x, "{$r}/hintlevel", '1');
            self::set($x, "{$r}/score", '0.5');
            self::set($x, "{$a}/hintedgaps", '1');
            self::set($x, "{$a}/score", '0.5');
        });
        $restored = $this->restore($backupid, (int) $USER->id);
        $this->assertSame(2, $DB->count_records('elang_attempt', ['elangid' => $restored->id]));
        $kept = $DB->get_record('elang_attempt', ['elangid' => $restored->id, 'attemptnumber' => 2], '*', MUST_EXIST);
        $this->assertEquals(0.5, (float) $kept->score);
        $this->assertEquals(1, (int) $kept->hintedgaps);
        $this->assertSame([], $this->warnings);
    }

    /**
     * An attempt row pinned to another activity's version — damage no plugin
     * path writes — exposes none of that version through the learner services
     * or the report, and every write through the services is refused.
     *
     * @return void
     */
    public function test_an_attempt_on_a_foreign_version_yields_no_foreign_data(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $foreign = $this->seed();

        $attemptid = (int) $DB->insert_record('elang_attempt', (object) [
            'elangid' => $seed->elang->id, 'userid' => $seed->student->id, 'versionid' => $foreign->v2->id,
            'attemptnumber' => 3, 'state' => attempt_manager::STATE_INPROGRESS, 'score' => 0,
            'totalgaps' => 1, 'answeredgaps' => 0, 'correctgaps' => 0, 'exactgaps' => 0, 'hintedgaps' => 0,
            'timestart' => time(), 'timefinish' => 0, 'timemodified' => time(),
        ]);
        $before = [
            $DB->count_records('elang_response'),
            $DB->get_record('elang_attempt', ['id' => $attemptid]),
        ];

        $this->setUser($seed->student);
        $calls = [
            'get_attempt_exercise' => fn() => \mod_elang\external\get_attempt_exercise::execute($attemptid),
            'get_attempt_cues' => fn() => \mod_elang\external\get_attempt_cues::execute($attemptid, 0, 50),
            'get_attempt_state' => fn() => \mod_elang\external\get_attempt_state::execute($attemptid),
            'submit_response' => fn() => \mod_elang\external\submit_response::execute($attemptid, $foreign->gap2, 'chat'),
            'request_hint' => fn() => \mod_elang\external\request_hint::execute($attemptid, $foreign->gap2),
            'finish_attempt' => fn() => \mod_elang\external\finish_attempt::execute($attemptid),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("$name served an attempt pinned to a foreign version");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_noaccesstoattempt', $e->errorcode, $name);
            }
            $this->assertDebuggingCalled(null, null, $name);
        }

        $this->setAdminUser();
        $cm = get_coursemodule_from_instance('elang', $seed->elang->id);
        $report = new \mod_elang\local\report\attempt_report();
        try {
            $report->require_attempt_access($attemptid, (int) $seed->elang->id, $cm, $seed->context);
            $this->fail('The report opened an attempt pinned to a foreign version');
        } catch (\moodle_exception $e) {
            $this->assertSame('invalidrecord', $e->errorcode);
        }
        $this->assertSame([], $report->detail($attemptid)['gaps']);

        $this->assertEquals($before, [
            $DB->count_records('elang_response'),
            $DB->get_record('elang_attempt', ['id' => $attemptid]),
        ]);

        // The activity's own attempts are untouched by the check.
        $this->setUser($seed->student);
        $own = \mod_elang\external\get_attempt_exercise::execute((int) $seed->a2->id);
        $this->assertSame((int) $seed->v2->id, $own['versionid']);
    }

    public function test_an_inconsistent_pointer_yields_no_foreign_data(): void {
        global $DB, $CFG;
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $foreign = $this->seed();
        $DB->set_field('elang', 'currentversionid', $foreign->v2->id, ['id' => $seed->elang->id]);

        $this->assertDebuggingNotCalled();
        $this->assertNull((new version_manager())->get_published($seed->elang->id));
        $this->assertDebuggingCalled();

        $this->setUser($seed->student);
        $cm = get_coursemodule_from_instance('elang', $seed->elang->id);
        try {
            \mod_elang\external\start_attempt::execute($cm->id);
            $this->fail('An attempt started on a foreign version');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_nopublishedversion', $e->errorcode);
        }
        $this->resetDebugging();

        $this->assertFalse(version_manager::user_can_access_version_file(
            (int) $foreign->v2->id,
            (int) $seed->elang->id,
            $seed->context,
            (int) $seed->student->id
        ));
        $this->assertFalse(mod_elang_pluginfile(
            $seed->course,
            $cm,
            $seed->context,
            'media',
            [$foreign->v2->id, 'clip.mp4'],
            false
        ));
    }
}
