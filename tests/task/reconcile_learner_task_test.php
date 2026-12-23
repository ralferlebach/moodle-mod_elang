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

/**
 * The durable grade and completion retry (#42), as far as personal data goes (#47 AK3).
 *
 * The queue carries the activity and the learner id and nothing else, and a
 * run for a learner who has been deleted since writes nothing: core has
 * already removed that person's grades, and projecting now would create one
 * again. The concurrency side of the task is attempt_interleaving_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\task\reconcile_learner_task
 */
final class reconcile_learner_task_test extends \advanced_testcase {
    /**
     * The task carries ids only, and does nothing for a deleted learner.
     *
     * @return void
     */
    public function test_the_task_leaves_deleted_learners_alone(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'grade' => 100]);

        reconcile_learner_task::queue((int) $elang->id, (int) $student->id);
        $tasks = \core\task\manager::get_adhoc_tasks(reconcile_learner_task::class);
        $this->assertCount(1, $tasks);
        $this->assertEqualsCanonicalizing(['elangid', 'userid'], array_keys((array) reset($tasks)->get_custom_data()));

        delete_user($student);
        $this->runAdhocTasks(reconcile_learner_task::class);

        $this->assertFalse($DB->record_exists('grade_grades', ['userid' => $student->id]));
        $this->assertEmpty(\core\task\manager::get_adhoc_tasks(reconcile_learner_task::class));
    }

    /**
     * A run for an activity deleted since does nothing either.
     *
     * @return void
     */
    public function test_the_task_leaves_deleted_activities_alone(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'grade' => 100]);

        reconcile_learner_task::queue((int) $elang->id, (int) $student->id);
        // Moodle 5.2 moved module deletion to the course format actions and
        // deprecated course_delete_module(); 4.5 to 5.1 only have the function.
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm((int) $course->id)->delete((int) $elang->cmid);
        } else {
            course_delete_module((int) $elang->cmid);
        }
        $this->runAdhocTasks(reconcile_learner_task::class);

        $this->assertFalse($DB->record_exists('grade_grades', ['userid' => $student->id]));
    }
}
