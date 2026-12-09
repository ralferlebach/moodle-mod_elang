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
use mod_elang\task\migrate_v1_activities_task;

/**
 * Version-1 migration publishes through the same validation as every other
 * channel: legacy content that breaks the rules leaves the activity
 * unmigrated, with its pointer untouched and a diagnosis, and the task moves
 * on instead of retrying it forever.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_migrator
 * @covers     \mod_elang\task\migrate_v1_activities_task
 * @covers     \mod_elang\local\migration\v1_detector::pending_activity_ids
 */
final class v1_validation_test extends \advanced_testcase {
    /**
     * Load the legacy schema helpers.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    /**
     * Legacy tables with the real sample activity (id 1).
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // A refused migration rolls its transaction back; with the default
        // rollback-based reset that would poison the assertions after it.
        $this->preventResetByRollback();
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
    }

    /**
     * Drop the legacy tables again.
     *
     * @return void
     */
    protected function tearDown(): void {
        v1_legacy_schema::drop_tables();
        parent::tearDown();
    }

    /**
     * Change columns of a legacy cue. Its columns "begin" and "end" are
     * reserved words, so they are quoted the way v1_legacy_schema quotes them.
     *
     * @param int $id The elang_cues id
     * @param array $changes Column => value
     * @return void
     */
    private static function update_cue(int $id, array $changes): void {
        global $DB;
        $quote = $DB->get_dbfamily() === 'mysql' ? chr(96) : '"';
        $sets = implode(', ', array_map(static fn($column) => "$quote$column$quote = ?", array_keys($changes)));
        $DB->execute("UPDATE {elang_cues} SET $sets WHERE id = ?", array_merge(array_values($changes), [$id]));
    }

    /**
     * Legacy rows that break the rules, with the error the migration reports.
     *
     * @return array name => [column changes for cue 10, expected error code]
     */
    public static function malformed_cues(): array {
        return [
            'negative start time' => [['begin' => -5], 'error_invalidcuetime'],
            'start time beyond a day' => [['begin' => 90000000, 'end' => 90000500], 'error_invalidcuetime'],
            'empty gap' => [['json' => '[{"type":"text","content":"Welcome "},{"type":"input","content":"","help":true}]'],
                'error_versionnotpublishable'],
            'gap text too long' => [['json' => json_encode([['type' => 'input', 'content' => str_repeat('x', 1001)]])],
                'error_contentlimit'],
            'end before start' => [['begin' => 5000, 'end' => 1000], 'error_versionnotpublishable'],
        ];
    }

    /**
     * A malformed legacy cue fails the whole activity: nothing is half
     * migrated, the pointer stays empty, and the error names the problem.
     *
     * @dataProvider malformed_cues
     * @param array $changes Columns of cue 10 to overwrite
     * @param string $errorcode The expected error
     * @return void
     */
    public function test_malformed_legacy_content_is_refused_without_side_effects(array $changes, string $errorcode): void {
        global $DB;
        self::update_cue(10, $changes);

        try {
            (new v1_migrator())->migrate_activity(1);
            $this->fail('Malformed legacy content was migrated');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }

        $this->assertEmpty($DB->get_field('elang', 'currentversionid', ['id' => 1]));
        $this->assertSame(0, $DB->count_records('elang_version', ['elangid' => 1]));
        $this->assertSame(0, $DB->count_records('elang_attempt', ['elangid' => 1]));
        $this->assertContains(1, v1_detector::pending_activity_ids());
    }

    /**
     * The task logs the refusal, moves past the refused activity in the next
     * block instead of retrying it, and still migrates the valid one behind it.
     *
     * @return void
     */
    public function test_the_task_walks_past_a_refused_activity(): void {
        global $DB;
        self::update_cue(10, ['begin' => -5]);
        $options = $DB->get_field('elang', 'options', ['id' => 1]);
        v1_legacy_schema::insert_row('elang', (object) [
            'id' => 2, 'course' => 2, 'name' => 'Valid', 'intro' => '', 'introformat' => 1,
            'timecreated' => 1, 'timemodified' => 1, 'language' => 'en-GB', 'options' => $options,
        ]);
        v1_legacy_schema::insert_row('elang_cues', (object) [
            'id' => 900, 'id_elang' => 2, 'number' => 1, 'begin' => 0, 'end' => 1000, 'title' => 'x',
            'json' => '[{"type":"text","content":"Le "},{"type":"input","content":"chat","help":true}]',
        ]);
        // As the upgrade step does for every V1 row on a real site.
        v1_legacy_schema::classify();

        $task = new migrate_v1_activities_task();
        $task->set_custom_data((object) ['blocksize' => 1]);
        ob_start();
        $task->execute();
        $output = ob_get_clean();
        $this->assertStringContainsString('elang 1: FAILED', $output);
        $this->assertStringContainsString(get_string('error_invalidcuetime', 'mod_elang'), $output);

        $queued = \core\task\manager::get_adhoc_tasks(migrate_v1_activities_task::class);
        $this->assertCount(1, $queued);
        $next = reset($queued);
        $this->assertSame(1, (int) $next->get_custom_data()->afterid);

        ob_start();
        $next->execute();
        ob_end_clean();
        $this->assertNotEmpty($DB->get_field('elang', 'currentversionid', ['id' => 2]));
        $this->assertEmpty($DB->get_field('elang', 'currentversionid', ['id' => 1]));
        // Nothing after activity 2: no further block, no endless retry of 1.
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(migrate_v1_activities_task::class));
    }
}
