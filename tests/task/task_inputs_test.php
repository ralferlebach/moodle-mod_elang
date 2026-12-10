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

namespace mod_elang\task;

use mod_elang\fixtures\v1_legacy_schema;

/**
 * Ad hoc tasks with incomplete custom data or nothing left to do (#37, #47 AK3, #49 AK2).
 *
 * A migration task cannot be queued once the legacy data is being removed;
 * one without a usable block size uses the default and ends quietly when
 * nothing is pending. A reconcile task without activity or learner does
 * nothing and writes no grade.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\task\migrate_v1_activities_task
 * @covers     \mod_elang\task\reconcile_learner_task
 */
final class task_inputs_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    /**
     * No migration is queued once the removal has started.
     *
     * @return void
     */
    public function test_no_migration_is_queued_during_removal(): void {
        $this->resetAfterTest();
        set_config('v1decommissionprogress', json_encode(['elang_check']), 'mod_elang');
        try {
            migrate_v1_activities_task::queue();
            $this->fail('queued during removal');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1removalstarted', $e->errorcode);
        }
        $this->assertSame([], \core\task\manager::get_adhoc_tasks(migrate_v1_activities_task::class));
    }

    /**
     * Without or with an unusable block size the default is used, and with
     * nothing pending the run ends saying so.
     *
     * @return void
     */
    public function test_a_run_without_block_size_and_nothing_pending(): void {
        $this->resetAfterTest();
        v1_legacy_schema::create_tables();
        try {
            foreach ([(object) [], (object) ['blocksize' => 0]] as $data) {
                $task = new migrate_v1_activities_task();
                $task->set_custom_data($data);
                $this->expectOutputRegex('/' . preg_quote(get_string('migratev1_nonepending', 'mod_elang'), '/') . '/');
                $task->execute();
            }
            $this->assertSame([], \core\task\manager::get_adhoc_tasks(migrate_v1_activities_task::class), 'nothing re-queued');
        } finally {
            v1_legacy_schema::drop_tables();
        }
    }

    /**
     * A reconcile task without activity or learner writes nothing.
     *
     * @return void
     */
    public function test_reconcile_without_activity_or_learner_does_nothing(): void {
        global $DB;
        $this->resetAfterTest();
        $grades = $DB->count_records('grade_grades');
        foreach ([(object) [], (object) ['elangid' => 5], (object) ['userid' => 2]] as $data) {
            $task = new reconcile_learner_task();
            $task->set_custom_data($data);
            $task->execute();
        }
        $this->assertSame($grades, $DB->count_records('grade_grades'));
    }
}
