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

namespace mod_elang\load;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/restart_fixture.php');

/**
 * Deterministic failure injection and restart (#52 AK3, DoD2).
 *
 * Each test breaks one layer at a defined point inside a real plugin
 * operation, checks that nothing half-done stays behind and that the lock is
 * free again, then repeats the operation and checks that it completes — and
 * that a further repetition changes nothing (idempotent restart):
 *
 *   DB        a trigger makes the database refuse one row inside the plugin's
 *             transaction (an answer; one cue of a draft save);
 *   File API  Moodle's file system, swapped through the documented
 *             alternative_file_system_class hook, fails while an upload is
 *             read and while an old medium is removed;
 *   Task, locks, gradebook: restart_task_test.
 *
 * Throughout, the learner's answer and the solution must not appear in what
 * the failure leaves behind: the web-service error and PHP's error log.
 *
 * Not repeated here, referenced instead: the core-upgrade restart and DDL
 * failure injection of the V1 removal (#37: tests/local/migration/
 * v1_decommission_upgrade_test.php, v1_lifecycle_lock_test.php), the media
 * and publish races (#43), the projection retries after finish and delete and
 * the multi-process learner-lock interleavings (#42: tests/local/domain/
 * attempt_lock_test.php, attempt_interleaving_test.php).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_manager
 * @covers     \mod_elang\local\domain\version_manager
 */
final class restart_test extends \advanced_testcase {
    use restart_fixture;

    /** @var array<int, array{0: string, 1: string}> Trigger DDL to undo after the test, with its table. */
    private $triggers = [];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // On PostgreSQL every test runs inside an outer transaction; a
        // rollback inside it would not undo anything, and undoing is exactly
        // what these tests check.
        $this->preventResetByRollback();
        require_once(__DIR__ . '/fixtures/failing_file_system.php');
        $this->set_up_activity();
    }

    protected function tearDown(): void {
        global $CFG, $DB;
        foreach ($this->triggers as [$drop, $table]) {
            $DB->change_database_structure($drop, [$table]);
        }
        $this->triggers = [];
        failing_file_system::reset();
        unset($CFG->alternative_file_system_class);
        get_file_storage(true);
        $this->tear_down_activity();
        unset($_POST['sesskey']);
        parent::tearDown();
    }

    /**
     * Make the database refuse a row of $table whose $column holds the poison text.
     *
     * @param string $table The plugin table, without prefix
     * @param string $column The text column
     * @return void
     */
    private function poison(string $table, string $column): void {
        global $DB;
        $full = $DB->get_prefix() . $table;
        $name = $DB->get_prefix() . 'elang_inject_' . $table;
        // DDL through change_database_structure(): a trigger body holds
        // semicolons, which execute() refuses as a second statement.
        if ($DB->get_dbfamily() === 'postgres') {
            $DB->change_database_structure("CREATE FUNCTION {$name}() RETURNS trigger AS \$body\$ BEGIN
                IF NEW.{$column} = '" . self::$poison . "' THEN RAISE EXCEPTION 'injected failure'; END IF;
                RETURN NEW; END; \$body\$ LANGUAGE plpgsql", [$table]);
            $DB->change_database_structure(
                "CREATE TRIGGER {$name} BEFORE INSERT OR UPDATE ON {$full} FOR EACH ROW EXECUTE PROCEDURE {$name}()",
                [$table]
            );
            $this->triggers[] = ["DROP TRIGGER IF EXISTS {$name} ON {$full}", $table];
            $this->triggers[] = ["DROP FUNCTION IF EXISTS {$name}()", $table];
        } else if ($DB->get_dbfamily() === 'mysql') {
            foreach (['INSERT', 'UPDATE'] as $event) {
                $DB->change_database_structure("CREATE TRIGGER {$name}_{$event} BEFORE {$event} ON {$full} FOR EACH ROW BEGIN
                    IF NEW.{$column} = '" . self::$poison . "' THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'injected failure'; END IF; END", [$table]);
                $this->triggers[] = ["DROP TRIGGER IF EXISTS {$name}_{$event}", $table];
            }
        } else {
            $this->markTestSkipped('Trigger injection is written for the declared databases only.');
        }
    }

    /**
     * Use the failing file system for every file the File API hands out from now on.
     *
     * @return void
     */
    private function use_failing_file_system(): void {
        global $CFG;
        failing_file_system::reset();
        $CFG->alternative_file_system_class = '\\' . failing_file_system::class;
        get_file_storage(true);
    }



    /**
     * A database failure inside an answer — the response row is refused
     * inside the plugin's transaction — leaves no row, no counted try and a
     * free lock; the web service reports a generic error without the answer;
     * the same answer again is graded once, and again is a replay.
     *
     * @return void
     */
    public function test_a_database_failure_inside_an_answer_leaves_nothing_and_the_retry_counts_once(): void {
        global $DB;
        $this->poison('elang_response', 'responsetext');
        $this->setUser($this->student);
        // The web service's own entry checks, as for a browser call.
        $_POST['sesskey'] = sesskey();
        $cm = get_coursemodule_from_instance('elang', $this->elang->id);
        $start = \core_external\external_api::call_external_function('mod_elang_start_attempt', ['cmid' => $cm->id]);
        $this->assertFalse($start['error']);
        $attemptid = (int) $start['data']['attemptid'];
        $before = $DB->get_record('elang_attempt', ['id' => $attemptid]);

        set_debugging(DEBUG_NORMAL);
        $failed = \core_external\external_api::call_external_function('mod_elang_submit_response', [
            'attemptid' => $attemptid, 'gapid' => $this->published->gap->id, 'responsetext' => self::$poison,
        ]);
        $this->assertTrue($failed['error']);
        $this->assertSame(0, $DB->count_records('elang_response', ['attemptid' => $attemptid]));
        $this->assertEquals($before, $DB->get_record('elang_attempt', ['id' => $attemptid]));
        $this->assert_no_secret(json_encode($failed));

        // The lock is free at once: the retry does not wait for a timeout.
        $started = microtime(true);
        $retry = \core_external\external_api::call_external_function('mod_elang_submit_response', [
            'attemptid' => $attemptid, 'gapid' => $this->published->gap->id, 'responsetext' => self::$solution,
            'expectedtries' => 0,
        ]);
        $this->assertLessThan(2.0, microtime(true) - $started);
        $this->assertFalse($retry['error'], json_encode($retry['exception'] ?? null));
        $this->assertSame(1, (int) $DB->get_field('elang_response', 'tries', ['attemptid' => $attemptid]));

        // The client did not see the answer and sends it again: a replay.
        $again = \core_external\external_api::call_external_function('mod_elang_submit_response', [
            'attemptid' => $attemptid, 'gapid' => $this->published->gap->id, 'responsetext' => self::$solution,
            'expectedtries' => 0,
        ]);
        $this->assertFalse($again['error']);
        $this->assertSame(1, (int) $DB->get_field('elang_response', 'tries', ['attemptid' => $attemptid]));
        $this->assertSame(1, $DB->count_records('elang_response', ['attemptid' => $attemptid]));
    }

    /**
     * A database failure halfway through a draft save — the old content
     * deleted, the first cues inserted, the third refused — restores the
     * previous draft exactly and keeps its revision; the save repeated
     * without the failure lands once.
     *
     * @return void
     */
    public function test_a_database_failure_halfway_through_a_draft_save_keeps_the_previous_draft(): void {
        $this->setAdminUser();
        $draft = $this->versions->get_or_create_draft($this->elang->id);
        $previous = $this->versions->load_version_content((int) $draft->id);
        $revision = (int) $draft->revision;
        $this->poison('elang_cue', 'transcript');

        $cues = [];
        foreach (['Eins zwei', 'Drei vier', self::$poison, 'Sieben acht'] as $i => $text) {
            $cues[] = ['cuekey' => "k{$i}", 'sortorder' => $i + 1, 'starttime' => $i * 2000, 'endtime' => $i * 2000 + 1500,
                'transcript' => $text, 'transcriptformat' => FORMAT_PLAIN, 'gaps' => []];
        }
        try {
            $this->versions->save_draft_content((int) $draft->id, $cues, $revision);
            $this->fail('The injected database failure was swallowed');
        } catch (\dml_exception $e) {
            $this->assertInstanceOf(\dml_write_exception::class, $e);
        }
        $this->assertEquals($previous, $this->versions->load_version_content((int) $draft->id));
        $this->assertSame($revision, (int) $this->versions->get_draft($this->elang->id)->revision);

        $cues[2]['transcript'] = 'Fuenf sechs';
        $saved = $this->versions->save_draft_content((int) $draft->id, $cues, $revision);
        $this->assertSame($revision + 1, (int) $saved->revision);
        $this->assertCount(4, $this->versions->load_version_content((int) $draft->id));
        // The same save from the same stale form is refused, not applied twice.
        $this->expectException(\moodle_exception::class);
        $this->versions->save_draft_content((int) $draft->id, $cues, $revision);
    }

    /**
     * The file system fails while the uploaded medium is read: nothing reaches
     * the version's areas and the draft is unchanged; the same upload then
     * succeeds, and setting it once more leaves exactly one medium.
     *
     * @return void
     */
    public function test_a_file_system_failure_while_reading_an_upload_stores_nothing(): void {
        global $DB;
        $this->setAdminUser();
        $draft = $this->versions->get_or_create_draft($this->elang->id);
        $context = \context_module::instance(get_coursemodule_from_instance('elang', $this->elang->id)->id);
        $this->use_failing_file_system();
        $itemid = $this->upload('ratio-16x9.mp4');

        failing_file_system::$faildraftreads = 1;
        try {
            $this->versions->set_draft_media((int) $draft->id, ['kind' => 'file', 'mediadraftitemid' => $itemid]);
            $this->fail('The injected file system failure was swallowed');
        } catch (\file_exception $e) {
            $this->assertSame(1, failing_file_system::$fired);
        }
        $this->assertSame([], get_file_storage()->get_area_files($context->id, 'mod_elang', 'media', $draft->id, 'id', false));
        $stored = $DB->get_record('elang_version', ['id' => $draft->id]);
        $this->assertNull($stored->mediakind);
        $this->assertSame((int) $draft->revision, (int) $stored->revision);

        $this->versions->set_draft_media((int) $draft->id, ['kind' => 'file', 'mediadraftitemid' => $itemid]);
        $this->versions->set_draft_media((int) $draft->id, ['kind' => 'file', 'mediadraftitemid' => $itemid]);
        $files = get_file_storage()->get_area_files($context->id, 'mod_elang', 'media', $draft->id, 'id', false);
        $this->assertCount(1, $files);
        $this->assertSame('file', $DB->get_field('elang_version', 'mediakind', ['id' => $draft->id]));
        $this->assertSame(sha1_file(__DIR__ . '/../fixtures/media/ratio-16x9.mp4'), sha1(reset($files)->get_content()));
    }

    /**
     * The file system fails while the old medium is removed on a switch to a
     * URL: the transaction rolls the removal back, so the draft still has its
     * file medium with readable bytes; the switch repeated completes, and
     * repeated once more stays a URL medium without files.
     *
     * @return void
     */
    public function test_a_file_system_failure_while_removing_a_medium_keeps_the_old_medium(): void {
        global $DB;
        $this->setAdminUser();
        $draft = $this->versions->get_or_create_draft($this->elang->id);
        $context = \context_module::instance(get_coursemodule_from_instance('elang', $this->elang->id)->id);
        $itemid = $this->upload('ratio-4x3.mp4');
        $this->versions->set_draft_media((int) $draft->id, ['kind' => 'file', 'mediadraftitemid' => $itemid]);
        $withfile = $DB->get_record('elang_version', ['id' => $draft->id]);
        $this->use_failing_file_system();
        $url = ['kind' => 'url', 'url' => 'https://media.example.org/lesson.mp4'];

        failing_file_system::$failremovals = 1;
        try {
            $this->versions->set_draft_media((int) $draft->id, $url);
            $this->fail('The injected file system failure was swallowed');
        } catch (\file_exception $e) {
            $this->assertSame(1, failing_file_system::$fired);
        }
        $this->assertEquals($withfile, $DB->get_record('elang_version', ['id' => $draft->id]));
        $files = get_file_storage()->get_area_files($context->id, 'mod_elang', 'media', $draft->id, 'id', false);
        $this->assertCount(1, $files);
        $this->assertSame(sha1_file(__DIR__ . '/../fixtures/media/ratio-4x3.mp4'), sha1(reset($files)->get_content()));

        $this->versions->set_draft_media((int) $draft->id, $url);
        $this->versions->set_draft_media((int) $draft->id, $url);
        $this->assertSame('url', $DB->get_field('elang_version', 'mediakind', ['id' => $draft->id]));
        $this->assertSame([], get_file_storage()->get_area_files($context->id, 'mod_elang', 'media', $draft->id, 'id', false));
    }



    /**
     * Put a test clip into a fresh draft file area of the current user.
     *
     * @param string $name A file under tests/fixtures/media
     * @return int The draft item id
     */
    private function upload(string $name): int {
        global $USER;
        $itemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_pathname([
            'contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $itemid,
            'filepath' => '/',
            'filename' => $name,
        ], __DIR__ . '/../fixtures/media/' . $name);
        return $itemid;
    }
}
