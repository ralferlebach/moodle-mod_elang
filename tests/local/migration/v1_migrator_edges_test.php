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

namespace mod_elang\local\migration;

use mod_elang\fixtures\v1_legacy_schema;
use mod_elang\local\domain\version_manager;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

/**
 * The migration refuses what it must not migrate and reports what it cannot (#36, #37, #49 AK2).
 *
 * A pending activity that already has a version, one without V1 options and
 * any activity once the removal of the legacy data has started are refused
 * without writing. From a migratable activity, an unparsable cue and a
 * learner answer to a gap that does not exist are reported rather than
 * guessed; an answer without content counts as unanswered.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_migrator
 */
final class v1_migrator_edges_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        v1_legacy_schema::create_tables();
    }

    protected function tearDown(): void {
        v1_legacy_schema::drop_tables();
        parent::tearDown();
    }

    /**
     * A V1 activity row with options, classified pending.
     *
     * @param int $id The activity id
     * @return void
     */
    private static function activity(int $id): void {
        v1_legacy_schema::insert_row('elang', (object) ['id' => $id, 'course' => 2, 'name' => "V1 $id", 'intro' => '',
            'introformat' => 1, 'timecreated' => 1784841437, 'timemodified' => 1784875496, 'language' => 'fr',
            'options' => '{"usecasesensitive":true}']);
    }

    /**
     * Expect a refusal and that nothing was written.
     *
     * @param int $id The activity
     * @param string $message Part of the refusal
     * @return void
     */
    private function assert_refused(int $id, string $message): void {
        global $DB;
        $versions = $DB->count_records('elang_version');
        try {
            (new v1_migrator(new version_manager(), new answer_evaluator(new script_handler_manager([]))))
                ->migrate_activity($id);
            $this->fail('migrated: ' . $message);
        } catch (\coding_exception $e) {
            $this->assertStringContainsString($message, $e->getMessage());
        }
        $this->assertSame($versions, $DB->count_records('elang_version'));
    }

    /**
     * The three refusals.
     *
     * @return void
     */
    public function test_refusals(): void {
        global $DB;
        self::activity(50);
        v1_legacy_schema::insert_row('elang_cues', (object) ['id' => 500, 'id_elang' => 50, 'number' => 1, 'begin' => 0,
            'end' => 1000, 'title' => 'Bonjour', 'json' => '[{"type":"text","content":"Bonjour"}]']);
        v1_legacy_schema::classify();
        $this->assertSame(v1_lifecycle::STATE_PENDING, v1_lifecycle::state(50));

        $DB->set_field('elang', 'currentversionid', 12345, ['id' => 50]);
        $this->assert_refused(50, 'already has a published version');
        $DB->set_field('elang', 'currentversionid', null, ['id' => 50]);

        $DB->set_field('elang', 'options', null, ['id' => 50]);
        $this->assert_refused(50, 'no V1 options');
        $DB->set_field('elang', 'options', '{}', ['id' => 50]);

        set_config('v1decommissionprogress', json_encode(['elang_check']), 'mod_elang');
        $this->assertTrue(v1_lifecycle::removal_started());
        $this->assert_refused(50, 'partly removed');
        unset_config('v1decommissionprogress', 'mod_elang');
        $this->assertFalse(v1_lifecycle::removal_started());
    }

    /**
     * Unusable source rows are reported; an answer without content is
     * unanswered.
     *
     * @return void
     */
    public function test_unusable_rows_are_reported_and_empty_answers_are_unanswered(): void {
        global $DB;
        self::activity(60);
        v1_legacy_schema::insert_row('elang_cues', (object) ['id' => 600, 'id_elang' => 60, 'number' => 1, 'begin' => 0,
            'end' => 1000, 'title' => 'Le ... dort', 'json' => '[{"type":"text","content":"Le "},'
            . '{"type":"input","content":"chat","order":0,"help":false},{"type":"text","content":" dort"}]']);
        v1_legacy_schema::insert_row('elang_cues', (object) ['id' => 601, 'id_elang' => 60, 'number' => 2, 'begin' => 1000,
            'end' => 2000, 'title' => 'broken', 'json' => '{not json']);
        // Position 1 answered without content, position 7 does not exist.
        v1_legacy_schema::insert_row('elang_users', (object) ['id' => 600, 'id_elang' => 60, 'id_cue' => 600, 'id_user' => 2,
            'json' => '{"1":{"help":false},"7":{"help":false,"content":"x"}}']);
        v1_legacy_schema::classify();

        $report = (new v1_migrator())->migrate_activity(60);
        $this->assertCount(1, $report->parseerrors);
        $this->assertStringContainsString('601', $report->parseerrors[0]);
        $this->assertCount(1, $report->orphanedresponses);
        $attempt = $DB->get_record('elang_attempt', ['elangid' => 60, 'userid' => 2], '*', MUST_EXIST);
        $this->assertSame(0, (int) $attempt->answeredgaps);
        $response = $DB->get_record('elang_response', ['attemptid' => $attempt->id], '*', MUST_EXIST);
        $this->assertSame('empty', $response->resultstate);
        $this->assertSame(0, (int) $response->hintlevel);
    }

    /**
     * Options and learner state that do not decode as JSON count as empty:
     * the dry run and the migration use the default grading, and the learner
     * has no answers, instead of failing on the malformed blob.
     *
     * @return void
     */
    public function test_options_and_learner_state_that_do_not_decode_count_as_empty(): void {
        global $DB;
        self::activity(61);
        $DB->set_field('elang', 'options', '{not json', ['id' => 61]);
        v1_legacy_schema::insert_row('elang_cues', (object) ['id' => 610, 'id_elang' => 61, 'number' => 1, 'begin' => 0,
            'end' => 1000, 'title' => 'Le ... dort', 'json' => '[{"type":"text","content":"Le "},'
            . '{"type":"input","content":"chat","order":0,"help":false},{"type":"text","content":" dort"}]']);
        v1_legacy_schema::insert_row('elang_users', (object) ['id' => 610, 'id_elang' => 61, 'id_cue' => 610, 'id_user' => 2,
            'json' => 'not json']);
        v1_legacy_schema::classify();
        [$default] = v1_options_mapper::map_grading_algorithm([]);

        $entries = array_values(array_filter(v1_detector::dry_run_report(), fn($e) => (int) $e->elangid === 61));
        $this->assertCount(1, $entries);
        $this->assertSame($default, $entries[0]->gradingalgorithm);

        (new v1_migrator())->migrate_activity(61);
        $versionid = (int) $DB->get_field('elang', 'currentversionid', ['id' => 61]);
        $this->assertNotSame(0, $versionid);
        $this->assertSame($default, $DB->get_field_sql(
            'SELECT g.gradingalgorithm FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid WHERE c.versionid = ?',
            [$versionid]
        ));
        $this->assertSame(0, $DB->count_records_sql(
            'SELECT COUNT(1) FROM {elang_response} r JOIN {elang_attempt} a ON a.id = r.attemptid
              WHERE a.elangid = ? AND r.resultstate <> ?',
            [61, 'empty']
        ));
    }
}
