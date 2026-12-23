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

namespace mod_elang\local\domain;

use backup;
use backup_controller;
use restore_controller;
use restore_dbops;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once(__DIR__ . '/../../fixtures/content_fixtures.php');

/**
 * The regression matrix: the same invalid content fixtures against every
 * channel that writes content — the full and the delta save (domain and web
 * service), publishing, and restore. If any channel stopped asking the shared
 * validator, its row here fails.
 *
 * (The version-1 migration builds its content from legacy rows rather than
 * from this payload shape; its own fixtures are in v1_validation_test, and it
 * publishes through the same publish() checked here.)
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_manager
 * @covers     \mod_elang\external\save_draft_version
 * @covers     \mod_elang\external\save_draft_cues
 * @covers     \restore_elang_activity_structure_step
 */
final class content_channel_test extends \advanced_testcase {
    /**
     * Define the backup and restore classes this class covers.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        // The classes named as covered must exist before any test of the class.
        require_once(__DIR__ . '/../../fixtures/backup_classes.php');
        parent::setUpBeforeClass();
    }

    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $elang;

    /** @var version_manager */
    private $manager;

    /**
     * An activity with a draft holding valid content.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')
            ->create_instance(['course' => $this->course->id]);
        $this->manager = new version_manager();
    }

    /**
     * The invalid fixtures shared with content_validator_test.
     *
     * @return array
     */
    public static function invalid_payloads(): array {
        return \mod_elang\fixtures\content_fixtures::invalid_payloads();
    }

    /**
     * Run a channel and assert it refuses with the validator's error, leaving
     * the draft's content as it was.
     *
     * @param callable $channel The write
     * @param int $draftid The draft
     * @param string $errorcode The validator's error
     * @param string $name The channel, for messages
     * @return void
     */
    private function assert_refused(callable $channel, int $draftid, string $errorcode, string $name): void {
        $before = $this->manager->load_version_content($draftid);
        try {
            $channel();
            $this->fail("$name stored invalid content");
        } catch (\invalid_parameter_exception $e) {
            // The web-service parameter layer refused the type before the
            // domain saw it: still refused, and the draft check below holds.
            $this->assertStringContainsString('web service', $name);
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode, $name);
        }
        $this->assertSame($before, $this->manager->load_version_content($draftid), "$name changed the draft");
    }

    /**
     * Full save, delta save and both web services refuse every fixture.
     *
     * @dataProvider invalid_payloads
     * @param array $cues The invalid content
     * @param string $errorcode The validator's error
     * @return void
     */
    public function test_saving_channels_refuse(array $cues, string $errorcode): void {
        $draft = $this->manager->get_or_create_draft($this->elang->id);
        // The web services get the real revision: a negative token would be
        // refused as a parameter before the content is looked at at all.
        $revision = (int) $this->manager->save_draft_content(
            $draft->id,
            \mod_elang\fixtures\content_fixtures::payload()
        )->revision;

        $this->assert_refused(
            fn() => $this->manager->save_draft_content($draft->id, $cues),
            $draft->id,
            $errorcode,
            'save_draft_content'
        );
        $this->assert_refused(
            fn() => $this->manager->save_draft_cues($draft->id, $cues),
            $draft->id,
            $errorcode,
            'save_draft_cues'
        );
        $this->assert_refused(
            fn() => \mod_elang\external\save_draft_version::execute($draft->id, $revision, $cues),
            $draft->id,
            $errorcode,
            'web service save_draft_version'
        );
        $this->assert_refused(
            fn() => \mod_elang\external\save_draft_cues::execute($draft->id, $revision, $cues, []),
            $draft->id,
            $errorcode,
            'web service save_draft_cues'
        );
    }

    /**
     * Write a payload straight into the tables, past every channel, the way a
     * direct database edit or an old bug would.
     *
     * @param int $versionid The version
     * @param array $cues The content
     * @return bool False when the database itself refuses the values
     */
    private static function write_raw(int $versionid, array $cues): bool {
        global $DB;
        try {
            foreach ($cues as $cue) {
                $cueid = $DB->insert_record('elang_cue', (object) (array_diff_key($cue, ['gaps' => 1])
                    + ['versionid' => $versionid]));
                foreach ($cue['gaps'] as $gap) {
                    $row = array_diff_key($gap, ['answers' => 1, 'hints' => 1]) + ['cueid' => $cueid];
                    $gapid = $DB->insert_record('elang_gap', (object) $row);
                    foreach ($gap['answers'] as $answer) {
                        $DB->insert_record('elang_gapanswer', (object) ($answer + ['gapid' => $gapid]));
                    }
                    foreach ($gap['hints'] as $hint) {
                        $DB->insert_record('elang_gaphint', (object) ($hint + ['gapid' => $gapid, 'timecreated' => 0]));
                    }
                }
            }
            return true;
        } catch (\dml_exception $e) {
            return false;
        }
    }

    /**
     * Content that reached the tables past the channels can still not be
     * published, and does not survive a backup and restore.
     *
     * @dataProvider invalid_payloads
     * @param array $cues The invalid content
     * @param string $errorcode The validator's error
     * @return void
     */
    public function test_publish_and_restore_refuse_content_written_past_the_channels(array $cues, string $errorcode): void {
        global $CFG, $DB, $USER;

        $draft = $this->manager->get_or_create_draft($this->elang->id);
        if (!self::write_raw((int) $draft->id, $cues)) {
            // The database itself refused the values (invalid UTF-8, an
            // infinite number): they cannot reach publish or a backup.
            $this->addToAssertionCount(1);
            return;
        }

        try {
            $this->manager->publish($draft->id);
            $this->fail('Invalid content was published');
        } catch (\moodle_exception $e) {
            $this->assertContains($e->errorcode, [$errorcode, 'error_versionnotpublishable']);
        }
        $this->assertSame(version_manager::STATUS_DRAFT, $DB->get_field('elang_version', 'status', ['id' => $draft->id]));
        $this->assertEmpty($DB->get_field('elang', 'currentversionid', ['id' => $this->elang->id]));

        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $this->course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            (int) $USER->id
        );
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();
        $newcourseid = restore_dbops::create_new_course('Copy', 'C' . random_string(6), 1);
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            (int) $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $cms = get_coursemodules_in_course('elang', $newcourseid);
        $restored = (int) reset($cms)->instance;
        $this->assertSame(0, $DB->count_records('elang_version', ['elangid' => $restored]), 'the invalid draft was restored');
    }

    /**
     * A delta save is checked against what the version already holds: the
     * payload alone is small, the version as a whole would cross the
     * character budget, and the draft stays exactly as it was (#45).
     *
     * @return void
     */
    public function test_a_delta_save_cannot_push_the_version_over_its_budget(): void {
        global $DB;
        $manager = $this->manager;
        $draftid = (int) $manager->get_or_create_draft($this->elang->id)->id;
        $cue = fn(int $n, int $length) => [
            'cuekey' => "c$n", 'sortorder' => $n, 'starttime' => $n * 1000, 'endtime' => $n * 1000 + 900,
            'transcript' => str_repeat('a', $length), 'transcriptformat' => FORMAT_PLAIN, 'gaps' => [],
        ];
        $full = intdiv(content_validator::MAX_CONTENT_CHARS, content_validator::MAX_TRANSCRIPT_LENGTH) - 1;
        $cues = [];
        for ($n = 0; $n < $full; $n++) {
            $cues[] = $cue($n, content_validator::MAX_TRANSCRIPT_LENGTH);
        }
        $manager->save_draft_content($draftid, $cues);
        $revision = (int) $DB->get_field('elang_version', 'revision', ['id' => $draftid]);

        // Room for a small cue: accepted.
        $manager->save_draft_cues($draftid, [$cue($full, 100)], [], $revision);
        $revision++;

        // A full-length cue would cross the budget: refused, nothing changed.
        try {
            $manager->save_draft_cues($draftid, [$cue($full + 1, content_validator::MAX_TRANSCRIPT_LENGTH)], [], $revision);
            $this->fail('A delta that pushes the version over its character budget was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_contentlimit', $e->errorcode);
            $this->assertStringContainsString(get_string('limitname_contentchars', 'mod_elang'), $e->getMessage());
        }
        $this->assertSame($revision, (int) $DB->get_field('elang_version', 'revision', ['id' => $draftid]));
        $this->assertSame($full + 1, $DB->count_records('elang_cue', ['versionid' => $draftid]));
    }
}
