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
use mod_elang\local\domain\version_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

/**
 * Restore of backups with missing or malformed fields fails closed per record (#36, #37, #47 AK4).
 *
 * A backup edited by hand or produced elsewhere may lack fields altogether,
 * not only carry wrong values. Every content record without a required field
 * rejects its whole version (nothing half-restored is published, later
 * records of that version are skipped), a learner record without one is left
 * out and counted, and fields that are only informative (revision, link,
 * hint time, author, grade) are repaired to safe values while the content
 * stays. Each fixture is a real backup whose activity XML is edited before
 * the restore.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \restore_elang_activity_structure_step
 */
final class restore_malformed_test extends \advanced_testcase {
    /** The version in the backup. */
    private const V = '/activity/elang/versions/version[1]';

    /** Its first gap. */
    private const GAP = self::V . '/cues/cue[1]/gaps/gap[1]';

    /** The learner's attempt. */
    private const ATTEMPT = '/activity/elang/attempts/attempt[1]';

    /** @var string[] Warnings of the last restore */
    private $warnings = [];

    /**
     * A course whose activity has one published version — two cues, the
     * first with two gaps, each gap with two answers and two hints — and a
     * finished attempt answering both gaps.
     *
     * @return \stdClass
     */
    private function seed(): \stdClass {
        $seed = new \stdClass();
        $seed->course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($seed->course, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $seed->course->id, 'language' => 'fr', 'grade' => 10]);

        $versions = new version_manager();
        $draft = $versions->get_or_create_draft($elang->id);
        $cue = $generator->create_cue(['versionid' => $draft->id, 'cuekey' => 'c1', 'sortorder' => 0,
            'transcript' => 'Le chat dort', 'starttime' => 0, 'endtime' => 1000]);
        $gaps = [];
        foreach ([['g1', 'chat', 3, 4], ['g2', 'dort', 8, 4]] as $i => [$key, $solution, $start, $length]) {
            $gap = $generator->create_gap(['cueid' => $cue->id, 'gapkey' => $key, 'sortorder' => $i, 'solution' => $solution,
                'charstart' => $start, 'charlength' => $length, 'linkurl' => 'https://dictionary.example.org/' . $solution]);
            $generator->create_gapanswer(['gapid' => $gap->id, 'answer' => $solution . 's', 'sortorder' => 0]);
            $generator->create_gapanswer(['gapid' => $gap->id, 'answer' => strtoupper($solution), 'sortorder' => 1]);
            $generator->create_gaphint(['gapid' => $gap->id, 'level' => 1, 'hinttext' => 'first', 'penalty' => 0.25]);
            $generator->create_gaphint(['gapid' => $gap->id, 'level' => 2, 'hinttext' => 'second', 'penalty' => 0.5]);
            $gaps[] = $gap;
        }
        $generator->create_cue(['versionid' => $draft->id, 'cuekey' => 'c2', 'sortorder' => 1,
            'transcript' => 'Il pleut', 'starttime' => 1000, 'endtime' => 2000]);
        $published = $versions->publish($draft->id);

        $attempts = attempt_manager::create();
        $attempt = $attempts->start_attempt($elang->id, $student->id, $published->id);
        $attempts->submit_response($attempt->id, $gaps[0]->id, 'chat');
        $attempts->submit_response($attempt->id, $gaps[1]->id, 'dors');
        $attempts->finish_attempt($attempt->id);

        return $seed;
    }

    /**
     * Back up the course, edit its activity XML and restore it into a new course.
     *
     * @param \stdClass $seed The seeded course
     * @param callable $edit Receives a DOMXPath on the activity document
     * @return \stdClass The restored activity
     */
    private function roundtrip(\stdClass $seed, callable $edit): \stdClass {
        global $CFG, $DB, $USER;
        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $seed->course->id,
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

        $files = glob($CFG->backuptempdir . '/' . $backupid . '/activities/elang_*/elang.xml');
        $this->assertCount(1, $files);
        $dom = new \DOMDocument();
        $dom->load($files[0]);
        $edit(new \DOMXPath($dom));
        $dom->save($files[0]);

        $courseid = restore_dbops::create_new_course('Restored', 'R' . random_string(6), 1);
        $rc = new restore_controller(
            $backupid,
            $courseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            (int) $USER->id,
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
     * Remove every node an XPath expression selects.
     *
     * @param \DOMXPath $xpath The document
     * @param string $query The expression
     * @return void
     */
    private static function remove(\DOMXPath $xpath, string $query): void {
        $nodes = $xpath->query($query);
        if ($nodes->length === 0) {
            throw new \coding_exception('Nothing matches ' . $query);
        }
        foreach ($nodes as $node) {
            $node->parentNode->removeChild($node);
        }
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
     * Content records without a required field.
     *
     * @return array name => [XPath of the node to remove or [XPath, value] to set, version label, reason]
     */
    public static function rejected_cases(): array {
        return [
            'unknown status' => [[self::V . '/status', 'secret'], '1', 'restore_reason_structure'],
            'no version number' => [self::V . '/versionnumber', '?', 'restore_reason_structure'],
            'cue without sort order' => [self::V . '/cues/cue[1]/sortorder', '1', 'restore_reason_structure'],
            'cue without key' => [self::V . '/cues/cue[1]/cuekey', '1', 'restore_reason_structure'],
            'gap without sort order' => [self::GAP . '/sortorder', '1', 'restore_reason_structure'],
            'gap without start' => [self::GAP . '/charstart', '1', 'restore_reason_structure'],
            'gap without length' => [self::GAP . '/charlength', '1', 'restore_reason_structure'],
            'gap without key' => [self::GAP . '/gapkey', '1', 'restore_reason_structure'],
            'gap without algorithm' => [self::GAP . '/gradingalgorithm', '1', 'restore_reason_structure'],
            'answer without sort order' => [self::GAP . '/answers/answer[1]/sortorder', '1', 'restore_reason_structure'],
            'answer without regex flag' => [self::GAP . '/answers/answer[1]/isregex', '1', 'restore_reason_structure'],
            'hint without level' => [self::GAP . '/hints/hint[1]/level', '1', 'restore_reason_structure'],
            'hint without penalty' => [self::GAP . '/hints/hint[1]/penalty', '1', 'restore_reason_structure'],
            'hint without type' => [self::GAP . '/hints/hint[1]/hinttype', '1', 'restore_reason_structure'],
            'two hints on one level' => [[self::GAP . '/hints/hint[2]/level', '1'], '1', 'restore_reason_duplicatekey'],
            'cue without transcript' => [self::V . '/cues/cue[1]/transcript', '1', 'restore_reason_structure'],
            'gap without solution' => [self::GAP . '/solution', '1', 'restore_reason_structure'],
            'answer without text' => [self::GAP . '/answers/answer[1]/answer', '1', 'restore_reason_structure'],
        ];
    }

    /**
     * A content record without a required field rejects its version: nothing
     * of it is published or kept, and the log says why.
     *
     * @dataProvider rejected_cases
     * @param string|string[] $change XPath to remove, or [XPath, value] to set
     * @param string $label The version as the warning names it
     * @param string $reason The reason string id
     * @return void
     */
    public function test_a_record_without_required_field_rejects_its_version($change, string $label, string $reason): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();

        $restored = $this->roundtrip($seed, function (\DOMXPath $x) use ($change): void {
            is_array($change) ? self::set($x, $change[0], $change[1]) : self::remove($x, $change);
        });

        $this->assertEmpty($restored->currentversionid);
        $this->assertSame(0, $DB->count_records('elang_version', ['elangid' => $restored->id]));
        $this->assertSame(0, $DB->count_records('elang_attempt', ['elangid' => $restored->id]));
        $this->assertContains(get_string('restore_versionrejected', 'mod_elang', (object) [
            'version' => $label,
            'reason' => get_string($reason, 'mod_elang'),
        ]), $this->warnings);
    }

    /**
     * Informative fields that are missing or malformed are repaired: the
     * version is restored and published with its whole content.
     *
     * @return void
     */
    public function test_informative_fields_are_repaired(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();

        $restored = $this->roundtrip($seed, function (\DOMXPath $x): void {
            self::set($x, self::V . '/revision', 'x');
            self::set($x, self::V . '/mediaduration', '1.5');
            self::set($x, self::V . '/usermodified', '0');
            self::remove($x, self::GAP . '/linkurl');
            self::remove($x, self::GAP . '/hints/hint[1]/timecreated');
            // The hinttext column is nullable: a hint without text is content, not a defect.
            self::remove($x, self::GAP . '/hints/hint[1]/hinttext');
            self::remove($x, '/activity/elang/grade');
        });

        $version = (new version_manager())->get_published((int) $restored->id);
        $this->assertNotNull($version);
        $this->assertSame(0, (int) $version->revision);
        $this->assertNull($version->mediaduration);
        $this->assertSame(0, (int) $version->usermodified);
        $this->assertSame(0, (int) $restored->grade);
        $content = (new version_manager())->load_version_content((int) $version->id);
        $this->assertCount(2, $content);
        $this->assertSame('', $content[0]['gaps'][0]['linkurl']);
        $this->assertCount(2, $content[0]['gaps'][0]['hints']);
        $this->assertEmpty($content[0]['gaps'][0]['hints'][0]['hinttext']);
        $this->assertSame(1, $DB->count_records('elang_attempt', ['elangid' => $restored->id]));

        $without = $this->roundtrip($seed, fn(\DOMXPath $x) => self::remove($x, self::V . '/revision'));
        $this->assertSame(0, (int) (new version_manager())->get_published((int) $without->id)->revision);
    }

    /**
     * A backup with two drafts keeps the later one and discards the other
     * with a warning: the editor works on exactly one draft.
     *
     * @return void
     */
    public function test_an_extra_draft_is_discarded(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();

        $restored = $this->roundtrip($seed, function (\DOMXPath $x): void {
            $version = $x->query(self::V)->item(0);
            foreach ([2, 3] as $n) {
                $copy = $version->cloneNode(true);
                foreach ($x->query('descendant-or-self::*[@id]', $copy) as $i => $node) {
                    $node->setAttribute('id', (string) (700000 + 1000 * $n + $i));
                }
                $copy->getElementsByTagName('status')->item(0)->nodeValue = version_manager::STATUS_DRAFT;
                $copy->getElementsByTagName('versionnumber')->item(0)->nodeValue = (string) $n;
                $version->parentNode->appendChild($copy);
            }
        });

        $this->assertNotEmpty($restored->currentversionid, 'the published version stays');
        $drafts = $DB->get_records('elang_version', ['elangid' => $restored->id, 'status' => version_manager::STATUS_DRAFT]);
        $this->assertCount(1, $drafts);
        $this->assertSame(3, (int) reset($drafts)->versionnumber, 'the later draft is kept');
        $this->assertContains(get_string('restore_versionrejected', 'mod_elang', (object) [
            'version' => 2,
            'reason' => get_string('restore_reason_extradraft', 'mod_elang'),
        ]), $this->warnings);
    }

    /**
     * Learner records without a required field are left out and counted; the
     * content stays published.
     *
     * @return void
     */
    public function test_learner_records_without_required_fields_are_left_out(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed();
        $skipped = fn(int $count) => get_string('restore_learnerdataskipped', 'mod_elang', (object) [
            'count' => $count, 'reason' => get_string('restore_reason_structure', 'mod_elang'),
        ]);

        foreach (['totalgaps' => '-1', 'score' => null, 'attemptnumber' => null, 'state' => 'secret'] as $field => $value) {
            $restored = $this->roundtrip($seed, function (\DOMXPath $x) use ($field, $value): void {
                $value === null ? self::remove($x, self::ATTEMPT . "/$field") : self::set($x, self::ATTEMPT . "/$field", $value);
            });
            $this->assertNotEmpty($restored->currentversionid, $field);
            $this->assertSame(0, $DB->count_records('elang_attempt', ['elangid' => $restored->id]), $field);
            $this->assertContains($skipped(1), $this->warnings, $field);
        }

        foreach (['tries', 'hintlevel', 'score', 'resultstate', 'responsetext', 'accepted'] as $field) {
            $restored = $this->roundtrip($seed, fn(\DOMXPath $x) => self::remove(
                $x,
                self::ATTEMPT . "/responses/response/$field"
            ));
            // Both responses are left out; an attempt whose totals then no
            // longer follow from its answers is not kept either.
            $this->assertSame(0, (int) $DB->count_records_sql(
                'SELECT COUNT(1) FROM {elang_response} r JOIN {elang_attempt} a ON a.id = r.attemptid WHERE a.elangid = ?',
                [$restored->id]
            ), $field);
            $this->assertNotEmpty($restored->currentversionid, $field);
            $this->assertContains($skipped(2), $this->warnings, $field);
        }
    }
}
