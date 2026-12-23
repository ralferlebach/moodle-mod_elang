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

use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

/**
 * Real interleavings of two learner operations in two processes (#42).
 *
 * Each case starts two child processes (tests/fixtures/learner_operation.php)
 * that run genuine attempt_manager operations against the PHPUnit site. The
 * first is held *inside* the learner lock (via the lock observer) until the
 * second has started its own operation; only then is the first released. The
 * barrier files are the only synchronisation. After each interleaving the
 * test asserts the log order (the second process got the lock only after the
 * first had finished), the attempt's version, its responses' gaps, its
 * counters, the gradebook grade and the completion state.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_manager
 * @covers     \mod_elang\local\domain\learner_projection
 * @covers     \mod_elang\task\reconcile_learner_task
 * @covers     \mod_elang\local\domain\attempt_policy
 */
final class attempt_interleaving_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $student;

    /** @var \stdClass */
    private $elang;

    /** @var version_manager */
    private $versions;

    /** @var \stdClass Version 1, with ->gap */
    private $v1;

    /** @var int[] Version id => the gap that version's publish() added */
    private $gapof = [];

    /**
     * A course with completion, one learner and a published one-gap exercise
     * whose gap has a hint. The child processes read committed data, so the
     * test does not run inside a rolled-back transaction.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        require_once($CFG->libdir . '/completionlib.php');

        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')->create_instance([
            'course' => $this->course->id,
            'language' => 'fr',
            'grade' => 100,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionfinishattempt' => 1,
        ]);
        $this->versions = new version_manager();
        $this->v1 = $this->publish('Le chat dort', 'chat', 3);
    }

    /**
     * The child processes write through connections of their own, and the
     * PHPUnit reset only restores the tables this process changed: their
     * responses, grades, completion states, tasks and log rows would survive
     * into the next test, where the reset sequences hand out the same ids
     * again. Every table is therefore marked as changed, so the reset
     * compares and restores them all.
     *
     * @return void
     */
    protected function tearDown(): void {
        global $DB;
        foreach ($DB->get_tables(false) as $table) {
            \phpunit_util::set_table_modified_by_sql('UPDATE ' . $DB->get_prefix() . $table . ' SET');
        }
        parent::tearDown();
    }

    /**
     * Publish a new one-gap version with one hint.
     *
     * @param string $transcript The cue text
     * @param string $solution The gap solution
     * @param int $charstart Where the gap starts
     * @return \stdClass The published version, with ->gap
     */
    private function publish(string $transcript, string $solution, int $charstart): \stdClass {
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $draft = $this->versions->create_draft($this->elang->id, $this->student->id);
        $cue = $generator->create_cue(['versionid' => $draft->id, 'transcript' => $transcript]);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => $solution, 'charstart' => $charstart,
            'charlength' => \core_text::strlen($solution), 'gradingalgorithm' => answer_evaluator::ALGORITHM_EXACT]);
        $generator->create_gaphint(['gapid' => $gap->id, 'level' => 1, 'hinttext' => 'animal', 'penalty' => 0]);
        $version = $this->versions->publish($draft->id, $this->student->id);
        $version->gap = $gap;
        $this->gapof[(int) $version->id] = (int) $gap->id;
        return $version;
    }

    /**
     * An attempt manager for the test process itself.
     *
     * @return attempt_manager
     */
    private function manager(): attempt_manager {
        return new attempt_manager(new answer_evaluator(new script_handler_manager([])), 5);
    }

    /**
     * Run two operations in two processes: $first is held inside the learner
     * lock until $second has started, then released.
     *
     * @param array $first Arguments for learner_operation.php after the name
     * @param array $second Arguments for learner_operation.php after the name
     * @param callable|null $whilefirstinside Run in this process while p1 holds the lock mid-operation
     * @return array{0: array, 1: array, 2: string[]} The two results and the lock log
     */
    private function interleave(array $first, array $second, ?callable $whilefirstinside = null): array {
        $dir = make_request_directory();
        $script = __DIR__ . '/../../fixtures/learner_operation.php';
        $procs = [];
        $pipes = [];
        $completed = false;
        try {
            // One after the other: two processes starting at once on a freshly
            // reset test site can race to write the cache configuration.
            foreach (['p1' => array_merge($first, ['--pause']), 'p2' => $second] as $name => $args) {
                $cmd = array_merge([PHP_BINARY, $script, $dir, $name], array_map('strval', $args));
                $procs[$name] = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$name]);
                $this->assertIsResource($procs[$name]);
                $this->wait_for("$dir/$name-ready");
            }
            touch("$dir/p1-go");
            $this->wait_for("$dir/p1-inside");
            // The first process p1 now holds the learner lock, in the middle of its operation.
            if ($whilefirstinside !== null) {
                $whilefirstinside();
            }
            touch("$dir/p2-go");
            $this->wait_for("$dir/p2-trying");
            // The second process p2 has started its operation and can only proceed once p1 is done.
            touch("$dir/p1-continue");
            $this->wait_for("$dir/p1-result");
            $this->wait_for("$dir/p2-result");
            $completed = true;
        } finally {
            $this->collect($procs, $pipes, $completed);
        }
        $log = file("$dir/log", FILE_IGNORE_NEW_LINES);
        $order = ['p1 locked', 'p1 released', 'p2 locked', 'p2 released'];
        $this->assertSame($order, $log, 'p2 got the learner lock only after p1 had finished');
        return [
            json_decode(file_get_contents("$dir/p1-result"), true),
            json_decode(file_get_contents("$dir/p2-result"), true),
            $log,
        ];
    }

    /**
     * Wait for the child processes and check that they exited cleanly. After
     * a failed barrier they are stopped first, so none is left behind to
     * write into the next test.
     *
     * @param array $procs name => process
     * @param array $pipes name => pipes
     * @param bool $completed Whether every barrier was passed
     * @return void
     */
    private function collect(array $procs, array $pipes, bool $completed): void {
        $exits = [];
        foreach ($procs as $name => $proc) {
            if (!$completed) {
                proc_terminate($proc, 9);
            }
            $output = stream_get_contents($pipes[$name][1]) . stream_get_contents($pipes[$name][2]);
            foreach ($pipes[$name] as $pipe) {
                fclose($pipe);
            }
            $exits[$name] = [proc_close($proc), $output];
        }
        foreach ($exits as $name => [$code, $output]) {
            if (!$completed) {
                $this->fail("A barrier was not reached; $name exited with $code: $output");
            }
            $this->assertSame(0, $code, "$name: $output");
        }
    }

    /**
     * Wait for a barrier file.
     *
     * @param string $file The file
     * @return void
     */
    private function wait_for(string $file): void {
        $deadline = microtime(true) + 60;
        while (!file_exists($file) && microtime(true) < $deadline) {
            usleep(10000);
        }
        $this->assertFileExists($file);
    }

    /**
     * The learner's grade in the gradebook, or null.
     *
     * @return float|null
     */
    private function grade(): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        \grade_regrade_final_grades($this->course->id);
        $grades = grade_get_grades($this->course->id, 'mod', 'elang', $this->elang->id, $this->student->id);
        $grade = $grades->items[0]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * The learner's completion state, read fresh.
     *
     * @return int
     */
    private function completion(): int {
        $cm = get_coursemodule_from_instance('elang', $this->elang->id);
        $completion = new \completion_info(get_course($this->course->id));
        return (int) $completion->get_data($cm, false, $this->student->id)->completionstate;
    }

    /**
     * The learner's attempts, oldest first.
     *
     * @return array
     */
    private function attempts(): array {
        global $DB;
        $where = ['elangid' => $this->elang->id, 'userid' => $this->student->id];
        return array_values($DB->get_records('elang_attempt', $where, 'attemptnumber ASC'));
    }

    /**
     * The writes that compete with a re-pin of an untouched attempt.
     *
     * @return array
     */
    public static function write_operations(): array {
        return ['submit' => ['submit'], 'hint' => ['hint'], 'finish' => ['finish'], 'delete' => ['delete']];
    }

    /**
     * The arguments of a write operation after the attempt id.
     *
     * @param string $op submit, hint, finish or delete
     * @param int $gapid The gap a response or hint goes to
     * @param string $text The response text
     * @return array
     */
    private static function write_arguments(string $op, int $gapid, string $text): array {
        if ($op === 'submit') {
            return [$gapid, $text];
        }
        return $op === 'hint' ? [$gapid] : [];
    }

    /**
     * Re-pin first, then a response, a hint, a finish or a delete on the
     * attempt that was untouched when the re-pin ran.
     *
     * @dataProvider write_operations
     * @param string $op The competing write
     * @return void
     */
    public function test_repin_then_write(string $op): void {
        $elangid = (int) $this->elang->id;
        $userid = (int) $this->student->id;
        $attempt = $this->manager()->start_attempt($elangid, $userid, (int) $this->v1->id);
        $newer = $this->publish('Le chien dort', 'chien', 3);
        $oldgap = $this->gapof[(int) $attempt->versionid];

        $write = array_merge([$op, $attempt->id], self::write_arguments($op, $oldgap, 'chat'));
        [$r1, $r2] = $this->interleave(['start', $elangid, $userid], $write);
        $this->assertTrue($r1['ok'], "$op: re-pin");
        $this->assertSame((int) $newer->id, $r1['versionid'], "$op: re-pinned to the newer version");
        $this->assert_write_after_repin($op, $r2, (int) $newer->id);
    }

    /**
     * Check the outcome of a write that ran after a re-pin.
     *
     * @param string $op The write
     * @param array $result The write's result
     * @param int $newerid The version the attempt was re-pinned to
     * @return void
     */
    private function assert_write_after_repin(string $op, array $result, int $newerid): void {
        global $DB;
        $after = $this->attempts();
        if ($op === 'submit' || $op === 'hint') {
            $this->assertFalse($result['ok'], "$op after re-pin");
            $this->assertSame('error_gapnotinattemptversion', $result['error'], $op);
            $this->assertSame(0, $DB->count_records('elang_response'), "$op: no response across versions");
            $this->assertSame($newerid, (int) $after[0]->versionid);
            return;
        }
        $this->assertTrue($result['ok']);
        if ($op === 'finish') {
            $this->assertSame(attempt_manager::STATE_FINISHED, $after[0]->state);
            $this->assertSame($newerid, (int) $after[0]->versionid);
            $this->assertSame(0.0, $this->grade());
            $this->assertSame(COMPLETION_COMPLETE, $this->completion());
            return;
        }
        $this->assertSame([], $after);
        $this->assertNull($this->grade());
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion());
    }

    /**
     * A response, a hint, a finish or a delete first, then the start that
     * would re-pin the attempt to a newer version.
     *
     * @dataProvider write_operations
     * @param string $op The competing write
     * @return void
     */
    public function test_write_then_repin(string $op): void {
        $elangid = (int) $this->elang->id;
        $userid = (int) $this->student->id;
        $attempt = $this->manager()->start_attempt($elangid, $userid, (int) $this->v1->id);
        $this->publish('Le loup dort', 'loup', 3);
        $pinnedgap = $this->gapof[(int) $attempt->versionid];

        $write = array_merge([$op, $attempt->id], self::write_arguments($op, $pinnedgap, 'chat'));
        [$r1, $r2] = $this->interleave($write, ['start', $elangid, $userid]);
        $this->assertTrue($r1['ok'], "$op first");
        $this->assertTrue($r2['ok'], "start after $op");
        $this->assert_start_after_write($op, $attempt, $pinnedgap, (int) $r2['versionid']);
    }

    /**
     * Check the attempts after a write that ran before a start.
     *
     * @param string $op The write
     * @param \stdClass $attempt The attempt the write went to
     * @param int $pinnedgap The gap of the attempt's version
     * @param int $startversionid The version the start returned
     * @return void
     */
    private function assert_start_after_write(string $op, \stdClass $attempt, int $pinnedgap, int $startversionid): void {
        global $DB;
        $after = $this->attempts();
        if ($op === 'submit' || $op === 'hint') {
            // Touched: the attempt keeps its version, the response its gap.
            $this->assertCount(1, $after, $op);
            $this->assertSame((int) $attempt->versionid, (int) $after[0]->versionid, "$op: no re-pin of a touched attempt");
            $response = $DB->get_record('elang_response', ['attemptid' => $after[0]->id], '*', MUST_EXIST);
            $this->assertSame($pinnedgap, (int) $response->gapid);
            $this->assertSame($op === 'submit' ? 1 : 0, (int) $after[0]->answeredgaps);
            $this->assertSame($op === 'hint' ? 1 : 0, (int) $after[0]->hintedgaps);
            return;
        }
        if ($op === 'finish') {
            $this->assertCount(2, $after);
            $this->assertSame(attempt_manager::STATE_FINISHED, $after[0]->state);
            $this->assertSame(attempt_manager::STATE_INPROGRESS, $after[1]->state);
            $this->assertSame($startversionid, (int) $after[1]->versionid, 'the new attempt is on the newest version');
            $this->assertSame(0.0, $this->grade());
            $this->assertSame(COMPLETION_COMPLETE, $this->completion());
            return;
        }
        $this->assertCount(1, $after);
        $this->assertSame(attempt_manager::STATE_INPROGRESS, $after[0]->state);
        $this->assertNotEquals((int) $attempt->id, (int) $after[0]->id);
        $this->assertNull($this->grade());
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion());
    }

    /**
     * Start against finish, and finish against delete, in both orders, with
     * grade and completion after each.
     *
     * @return void
     */
    public function test_start_finish_and_delete_interleavings(): void {
        global $DB;
        $elangid = (int) $this->elang->id;
        $userid = (int) $this->student->id;
        $gap = (int) $this->v1->gap->id;
        $answered = function () use ($elangid, $userid, $gap, $DB): \stdClass {
            $DB->delete_records('elang_response');
            $DB->delete_records('elang_attempt');
            $this->manager()->reconcile_learner($elangid, $userid, learner_projection::for_attempt());
            $attempt = $this->manager()->start_attempt($elangid, $userid, (int) $this->v1->id);
            $this->manager()->submit_response((int) $attempt->id, $gap, 'chat');
            return $attempt;
        };

        // Finish, then start: a second attempt; the first counts.
        $a = $answered();
        [$r1, $r2] = $this->interleave(['finish', $a->id], ['start', $elangid, $userid]);
        $this->assertTrue($r1['ok'] && $r2['ok']);
        $after = $this->attempts();
        $this->assertCount(2, $after);
        $states = [attempt_manager::STATE_FINISHED, attempt_manager::STATE_INPROGRESS];
        $this->assertSame($states, [$after[0]->state, $after[1]->state]);
        $this->assertSame(100.0, $this->grade());
        $this->assertSame(COMPLETION_COMPLETE, $this->completion());

        // Start (returns the attempt in progress), then finish it.
        $a = $answered();
        [$r1, $r2] = $this->interleave(['start', $elangid, $userid], ['finish', $a->id]);
        $this->assertTrue($r1['ok'] && $r2['ok']);
        $this->assertSame((int) $a->id, $r1['attemptid']);
        $after = $this->attempts();
        $this->assertCount(1, $after);
        $this->assertSame(attempt_manager::STATE_FINISHED, $after[0]->state);
        $this->assertSame(1, (int) $after[0]->correctgaps);
        $this->assertSame(100.0, $this->grade());
        $this->assertSame(COMPLETION_COMPLETE, $this->completion());

        // Finish, then delete: nothing left, so no grade and not complete.
        $a = $answered();
        [$r1, $r2] = $this->interleave(['finish', $a->id], ['delete', $a->id]);
        $this->assertTrue($r1['ok'] && $r2['ok']);
        $this->assertSame([], $this->attempts());
        $this->assertNull($this->grade());
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion());

        // Delete, then finish: the finish finds no attempt and changes nothing.
        $a = $answered();
        [$r1, $r2] = $this->interleave(['delete', $a->id], ['finish', $a->id]);
        $this->assertTrue($r1['ok']);
        $this->assertFalse($r2['ok']);
        $this->assertSame('invalidrecord', $r2['error']);
        $this->assertSame([], $this->attempts());
        $this->assertSame(0, $DB->count_records('elang_response'));
        $this->assertNull($this->grade());
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion());
    }

    /**
     * A projection that fails after a delete leaves a durable retry behind:
     * the reconcile task brings grade and completion in line later (#42 AK2).
     *
     * @return void
     */
    public function test_a_failed_projection_after_delete_is_retried_by_the_task(): void {
        $elangid = (int) $this->elang->id;
        $userid = (int) $this->student->id;
        $manager = $this->manager();
        $attempt = $manager->start_attempt($elangid, $userid, (int) $this->v1->id);
        $manager->submit_response((int) $attempt->id, (int) $this->v1->gap->id, 'chat');
        $manager->finish_attempt((int) $attempt->id, learner_projection::for_attempt());
        $this->assertSame(100.0, $this->grade());
        $this->assertSame(COMPLETION_COMPLETE, $this->completion());

        try {
            $manager->delete_attempt((int) $attempt->id, function (): void {
                throw new \moodle_exception('error_couldnotobtainlock', 'mod_elang');
            });
            $this->fail('The failing projection was swallowed');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_couldnotobtainlock', $e->errorcode);
        }
        // The delete committed; the projection did not run.
        $this->assertSame([], $this->attempts());
        $this->assertSame(100.0, $this->grade());
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks(\mod_elang\task\reconcile_learner_task::class));

        $this->runAdhocTasks(\mod_elang\task\reconcile_learner_task::class);
        $this->assertNull($this->grade());
        $this->assertSame(COMPLETION_INCOMPLETE, $this->completion());

        // Running it again changes nothing: the projection is idempotent.
        \mod_elang\task\reconcile_learner_task::queue($elangid, $userid);
        $this->runAdhocTasks(\mod_elang\task\reconcile_learner_task::class);
        $this->assertNull($this->grade());
    }

    /**
     * The attempt limit and the solution release under real concurrency
     * (#39 DoD2): two processes start at the last allowed attempt, and a
     * start races the finish of the last one. The open attempt is resumed,
     * never a further one created; the solution is released neither before
     * the last finish is committed nor for another version.
     *
     * @return void
     */
    public function test_attempt_limit_and_solution_release_under_concurrency(): void {
        global $DB;
        $elangid = (int) $this->elang->id;
        $userid = (int) $this->student->id;
        $DB->update_record('elang', (object) [
            'id' => $elangid,
            'attemptlimit' => 2,
            'solutionavailability' => 'aftersubmission',
            'solutionrelease' => 'final',
        ]);
        $context = get_fast_modinfo($this->course->id)->get_cm((int) $this->elang->cmid)->context;
        $released = function (?int $versionid = null) use ($elangid, $context, $userid, $DB): bool {
            $record = $DB->get_record('elang', ['id' => $elangid], '*', MUST_EXIST);
            return elang_can_export_solution($record, $context, $userid, $versionid);
        };
        $first = $this->manager()->start_attempt($elangid, $userid, (int) $this->v1->id);
        $this->manager()->finish_attempt((int) $first->id, learner_projection::for_attempt());

        // Two starts at the last slot: one attempt is created, the other
        // process resumes that same open attempt.
        [$r1, $r2] = $this->interleave(['start', $elangid, $userid], ['start', $elangid, $userid]);
        $this->assertTrue($r1['ok'] && $r2['ok']);
        $this->assertSame($r1['attemptid'], $r2['attemptid'], 'the second start resumed the open attempt');
        $this->assertCount(2, $this->attempts());
        $this->assertFalse($released(), 'the last attempt is still open');

        // Finish of the last attempt against a further start: the finish
        // commits first, the start is refused, no third attempt exists. While
        // the finish is in progress the solution is not yet released.
        $last = (int) $r1['attemptid'];
        [$f, $s] = $this->interleave(['finish', $last], ['start', $elangid, $userid], function () use ($released): void {
            $this->assertFalse($released(), 'no release before the finish is committed');
        });
        $this->assertTrue($f['ok']);
        $this->assertFalse($s['ok']);
        $this->assertSame('error_attemptlimitreached', $s['error']);
        $this->assertCount(2, $this->attempts());
        $this->assertTrue($released());
        $this->assertSame(0.0, $this->grade(), 'no gap was answered, so the best finished attempt is 0');

        // Start against finish in the other order: the start resumes the open
        // attempt, which the finish then closes — still two attempts.
        $DB->delete_records('elang_attempt');
        $a = $this->manager()->start_attempt($elangid, $userid, (int) $this->v1->id);
        $this->manager()->finish_attempt((int) $a->id, learner_projection::for_attempt());
        $b = $this->manager()->start_attempt($elangid, $userid, (int) $this->v1->id);
        [$s, $f] = $this->interleave(['start', $elangid, $userid], ['finish', $b->id]);
        $this->assertTrue($s['ok'] && $f['ok']);
        $this->assertSame((int) $b->id, $s['attemptid']);
        $this->assertCount(2, $this->attempts());
        $this->assertTrue($released());

        // A newer version: the release belongs to the version the attempts
        // were made at, not to the one now published.
        $v2 = $this->publish('Le chien dort', 'chien', 3);
        $this->assertFalse($released(), 'the new version is not released by attempts at the old one');
        $this->assertFalse($released((int) $this->v1->id), 'learners never get an unpublished version');
        $this->assertSame((int) $v2->id, (int) $DB->get_field('elang', 'currentversionid', ['id' => $elangid]));
    }
}
