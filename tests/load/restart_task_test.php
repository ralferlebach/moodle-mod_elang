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

use mod_elang\local\domain\attempt_manager;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixtures/restart_fixture.php');

/**
 * Restart of the gradebook/completion reconcile task after a lock failure
 * (#52 AK3, DoD2: task, locks, gradebook).
 *
 * The reconcile task meets the learner lock held by a second process; the
 * real cron runner fails it with a fail delay; after the delay it runs, and a
 * further run changes nothing. The cron output and the queued task carry ids
 * only. Companion of restart_test (database, File API); the projection
 * retries after finish and delete and the lock interleavings are #42's
 * (tests/local/domain/attempt_lock_test.php, attempt_interleaving_test.php).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\task\reconcile_learner_task
 * @covers     \mod_elang\local\domain\attempt_manager
 */
final class restart_task_test extends \advanced_testcase {
    use restart_fixture;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Cron rolls back any open transaction when a task fails; on
        // PostgreSQL that would be the test's own outer transaction, taking
        // the queued task and the whole fixture with it. A real cron run has
        // no outer transaction, so neither has this test.
        $this->preventResetByRollback();
        $this->set_up_activity();
    }

    protected function tearDown(): void {
        $this->tear_down_activity();
        parent::tearDown();
    }

    /**
     * The reconcile task meets the learner lock held by a second process: the
     * real cron runner fails it with a fail delay, the gradebook is untouched
     * and the task stays queued; after the delay it runs, the grade is right,
     * and running it again changes nothing. The cron output and the queued task
     * carry ids only — no answer, no solution.
     *
     * @return void
     */
    public function test_a_reconcile_task_blocked_by_the_learner_lock_is_retried_and_idempotent(): void {
        global $DB;
        $elangid = (int) $this->elang->id;
        $userid = (int) $this->student->id;
        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])), 1);
        $attempt = $manager->start_attempt($elangid, $userid, (int) $this->published->id);
        $manager->submit_response((int) $attempt->id, (int) $this->published->gap->id, self::$secretanswer);
        $manager->submit_response((int) $attempt->id, (int) $this->published->gap->id, self::$solution);
        try {
            $manager->finish_attempt((int) $attempt->id, function (): void {
                throw new \moodle_exception('error_couldnotobtainlock', 'mod_elang');
            });
            $this->fail('The failing projection was swallowed');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_couldnotobtainlock', $e->errorcode);
        }
        $this->assertNull($this->grade());
        $queued = $DB->get_records('task_adhoc', ['classname' => '\\' . \mod_elang\task\reconcile_learner_task::class]);
        $this->assertCount(1, $queued);
        $this->assertSame(['elangid' => $elangid, 'userid' => $userid], (array) json_decode(reset($queued)->customdata));

        $barrier = make_request_directory();
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../fixtures/hold_learner_lock.php', attempt_manager::learner_lock_name($elangid, $userid),
                $barrier],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);
        $output = '';
        try {
            $this->wait_for($barrier . '/acquired');
            $output .= $this->run_next_reconcile_task();
        } finally {
            touch($barrier . '/release');
            $this->wait_for($barrier . '/released');
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            $this->assertSame(0, proc_close($process));
        }
        $this->assertStringContainsString('Adhoc task failed', $output);
        $failed = $DB->get_record('task_adhoc', ['classname' => '\\' . \mod_elang\task\reconcile_learner_task::class]);
        $this->assertNotFalse($failed, 'The failed task must stay queued for its retry');
        $this->assertGreaterThan(0, (int) $failed->faildelay);
        $this->assertNull($this->grade());

        // The fail delay has passed.
        $DB->set_field('task_adhoc', 'nextruntime', time() - 1, ['id' => $failed->id]);
        $output .= $this->run_next_reconcile_task();
        $this->assertStringContainsString('Adhoc task complete', $output);
        $classname = '\\' . \mod_elang\task\reconcile_learner_task::class;
        $this->assertSame(0, $DB->count_records('task_adhoc', ['classname' => $classname]));
        $this->assertEqualsWithDelta(100.0, $this->grade(), 0.001);

        \mod_elang\task\reconcile_learner_task::queue($elangid, $userid);
        $output .= $this->run_next_reconcile_task();
        $this->assertEqualsWithDelta(100.0, $this->grade(), 0.001);
        $this->assertSame(1, $DB->count_records('elang_attempt', ['elangid' => $elangid, 'userid' => $userid]));
        $this->assert_no_secret($output);
    }

    /**
     * Run the next due reconcile task through cron's own runner.
     *
     * @return string What cron printed
     */
    private function run_next_reconcile_task(): string {
        ob_start();
        try {
            $task = \core\task\manager::get_next_adhoc_task(time());
            $this->assertInstanceOf(\mod_elang\task\reconcile_learner_task::class, $task);
            \core\cron::run_inner_adhoc_task($task);
        } finally {
            $output = (string) ob_get_clean();
        }
        return $output;
    }

    /**
     * The learner's grade in the gradebook.
     *
     * @return float|null
     */
    private function grade(): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $grades = grade_get_grades($this->course->id, 'mod', 'elang', $this->elang->id, $this->student->id);
        $grade = $grades->items[0]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * Wait for a barrier file of the second process, at most a minute.
     *
     * @param string $file The file
     * @return void
     */
    private function wait_for(string $file): void {
        $deadline = time() + 60;
        while (!file_exists($file) && time() < $deadline) {
            usleep(20000);
        }
        $this->assertFileExists($file);
    }
}
