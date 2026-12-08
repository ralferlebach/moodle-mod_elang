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
 * Concurrency of the attempt lifecycle: one learner lock, re-checks after the
 * lock, projections inside it, and honest retries.
 *
 * The exclusion test runs a real second process (tests/fixtures/
 * hold_learner_lock.php) that holds the learner lock between barrier files, so
 * what is asserted is the behaviour of the site's actual lock factory across
 * database connections, not a mock. The interleaving tests replay each
 * dangerous order deterministically: because every operation takes the same
 * lock, any concurrent execution is equivalent to one of these sequential
 * orders, and each order is asserted on attempt version, response gap,
 * counters, gradebook and completion.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_manager
 */
final class attempt_lock_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $student;

    /** @var \stdClass */
    private $elang;

    /** @var version_manager */
    private $versions;

    /** @var \mod_elang_generator */
    private $generator;

    /**
     * A course with one learner and a published one-gap exercise.
     *
     * @return void
     */
    protected function setUp(): void {
        global $CFG;
        parent::setUp();
        $this->resetAfterTest();
        require_once($CFG->dirroot . '/mod/elang/lib.php');

        $this->course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $this->elang = $this->generator->create_instance([
            'course' => $this->course->id,
            'language' => 'fr',
            'grade' => 100,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionfinishattempt' => 1,
        ]);
        $this->versions = new version_manager();
        $this->publish_version('Le chat dort', 'chat', 3);
    }

    /**
     * Publish a new one-gap version.
     *
     * @param string $transcript The cue text
     * @param string $solution The gap solution
     * @param int $charstart Where the gap starts
     * @return \stdClass The published version, with ->gap
     */
    private function publish_version(string $transcript, string $solution, int $charstart): \stdClass {
        $draft = $this->versions->create_draft($this->elang->id, $this->student->id);
        $cue = $this->generator->create_cue(['versionid' => $draft->id, 'transcript' => $transcript]);
        $gap = $this->generator->create_gap([
            'cueid' => $cue->id,
            'solution' => $solution,
            'charstart' => $charstart,
            'charlength' => \core_text::strlen($solution),
            'gradingalgorithm' => answer_evaluator::ALGORITHM_EXACT,
        ]);
        $version = $this->versions->publish($draft->id, $this->student->id);
        $version->gap = $gap;
        return $version;
    }

    /**
     * An attempt manager with a short lock timeout.
     *
     * @return attempt_manager
     */
    private function manager(): attempt_manager {
        return new attempt_manager(new answer_evaluator(new script_handler_manager([])), 1);
    }

    /**
     * The gradebook projection the web service and the report use.
     *
     * @return callable
     */
    private function projection(): callable {
        return function (\stdClass $attempt): void {
            global $DB;
            $elang = $DB->get_record('elang', ['id' => $attempt->elangid], '*', MUST_EXIST);
            elang_update_grades($elang, (int) $attempt->userid);
        };
    }

    /**
     * The learner's grade in the gradebook, or null.
     *
     * @return float|null
     */
    private function gradebook_grade(): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $grades = grade_get_grades($this->course->id, 'mod', 'elang', $this->elang->id, $this->student->id);
        $grade = $grades->items[0]->grades[$this->student->id]->grade ?? null;
        return $grade === null ? null : (float) $grade;
    }

    /**
     * While a second process holds the learner lock, every lifecycle operation
     * of that learner — start, submit, hint, finish, delete — is refused
     * without writing anything; once the lock is released, they succeed.
     *
     * @return void
     */
    public function test_every_lifecycle_operation_waits_for_the_one_learner_lock(): void {
        global $DB;

        $manager = $this->manager();
        $published = $this->versions->get_published($this->elang->id);
        $attempt = $manager->start_attempt($this->elang->id, $this->student->id, (int) $published->id);

        $gapid = $this->gapid();
        $barrier = make_request_directory();
        $lockname = attempt_manager::learner_lock_name((int) $this->elang->id, (int) $this->student->id);
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../../fixtures/hold_learner_lock.php', $lockname, $barrier],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);
        try {
            $this->wait_for($barrier . '/acquired');

            $before = [
                $DB->count_records('elang_attempt'),
                $DB->count_records('elang_response'),
                $DB->get_field('elang_attempt', 'state', ['id' => $attempt->id]),
            ];
            $operations = [
                'start' => fn() => $manager->start_attempt($this->elang->id, $this->student->id, (int) $published->id),
                'submit' => fn() => $manager->submit_response((int) $attempt->id, $gapid, 'chat'),
                'hint' => fn() => $manager->request_hint((int) $attempt->id, $this->gapid()),
                'finish' => fn() => $manager->finish_attempt((int) $attempt->id),
                'delete' => fn() => $manager->delete_attempt((int) $attempt->id),
            ];
            foreach ($operations as $name => $operation) {
                try {
                    $operation();
                    $this->fail("$name ran while another process held the learner lock");
                } catch (\moodle_exception $e) {
                    $this->assertSame('error_couldnotobtainlock', $e->errorcode, $name);
                }
            }
            $this->assertSame($before, [
                $DB->count_records('elang_attempt'),
                $DB->count_records('elang_response'),
                $DB->get_field('elang_attempt', 'state', ['id' => $attempt->id]),
            ]);
        } finally {
            touch($barrier . '/release');
            $this->wait_for($barrier . '/released');
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            $this->assertSame(0, proc_close($process));
        }

        $result = $manager->submit_response((int) $attempt->id, $this->gapid(), 'chat');
        $this->assertTrue($result->accepted);
    }

    /**
     * Wait for a barrier file written by the second process.
     *
     * @param string $path The file
     * @return void
     */
    private function wait_for(string $path): void {
        $deadline = microtime(true) + 30;
        while (!file_exists($path)) {
            if (microtime(true) > $deadline) {
                $this->fail('The second process never reached ' . basename($path));
            }
            usleep(20000);
        }
    }

    /**
     * The gap of the published version.
     *
     * @return int
     */
    private function gapid(): int {
        global $DB;
        $version = $this->versions->get_published($this->elang->id);
        return (int) $DB->get_field_sql(
            'SELECT g.id FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid WHERE c.versionid = ?',
            [$version->id]
        );
    }

    /**
     * Re-pin first, then a response for the old version's gap: the response is
     * refused, so an attempt never holds a gap of another version.
     *
     * @return void
     */
    public function test_repin_then_submit_to_the_old_gap_is_refused(): void {
        global $DB;

        $manager = $this->manager();
        $old = $this->versions->get_published($this->elang->id);
        $oldgap = $this->gapid();
        $attempt = $manager->start_attempt($this->elang->id, $this->student->id, (int) $old->id);

        $new = $this->publish_version('Le chien dort', 'chien', 3);
        $repinned = $manager->start_attempt($this->elang->id, $this->student->id, (int) $new->id);
        $this->assertSame((int) $attempt->id, (int) $repinned->id);
        $this->assertSame((int) $new->id, (int) $DB->get_field('elang_attempt', 'versionid', ['id' => $attempt->id]));

        foreach (
            ['submit' => fn() => $manager->submit_response((int) $attempt->id, $oldgap, 'chat'),
                'hint' => fn() => $manager->request_hint((int) $attempt->id, $oldgap)] as $name => $operation
        ) {
            try {
                $operation();
                $this->fail("$name accepted a gap of the version the attempt was moved away from");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_gapnotinattemptversion', $e->errorcode, $name);
            }
        }
        $this->assertSame(0, $DB->count_records('elang_response', ['attemptid' => $attempt->id]));
    }

    /**
     * A response first, then a start against a newer version: the touched
     * attempt stays on its version, and its response stays on that version's gap.
     *
     * @return void
     */
    public function test_submit_then_start_keeps_the_touched_attempt_pinned(): void {
        global $DB;

        $manager = $this->manager();
        $old = $this->versions->get_published($this->elang->id);
        $oldgap = $this->gapid();
        $attempt = $manager->start_attempt($this->elang->id, $this->student->id, (int) $old->id);
        $manager->submit_response((int) $attempt->id, $oldgap, 'chat');

        $new = $this->publish_version('Le chien dort', 'chien', 3);
        $manager->start_attempt($this->elang->id, $this->student->id, (int) $new->id);

        $row = $DB->get_record('elang_attempt', ['id' => $attempt->id]);
        $this->assertSame((int) $old->id, (int) $row->versionid);
        $this->assertSame(1, (int) $row->totalgaps);
        $this->assertSame(1, (int) $row->correctgaps);
        $this->assertSame($oldgap, (int) $DB->get_field('elang_response', 'gapid', ['attemptid' => $attempt->id]));
    }

    /**
     * Finish then delete, and delete then finish: the gradebook ends up with
     * what the committed data says, whichever order won.
     *
     * @return void
     */
    public function test_finish_and_delete_project_the_committed_grade_in_either_order(): void {
        global $DB;

        $manager = $this->manager();
        $published = $this->versions->get_published($this->elang->id);

        $attempt = $manager->start_attempt($this->elang->id, $this->student->id, (int) $published->id);
        $manager->submit_response((int) $attempt->id, $this->gapid(), 'chat');
        $manager->finish_attempt((int) $attempt->id, $this->projection());
        $this->assertEqualsWithDelta(100.0, $this->gradebook_grade(), 0.001);

        $manager->delete_attempt((int) $attempt->id, $this->projection());
        $this->assertNull($this->gradebook_grade());

        $second = $manager->start_attempt($this->elang->id, $this->student->id, (int) $published->id);
        $manager->delete_attempt((int) $second->id, $this->projection());
        try {
            $manager->finish_attempt((int) $second->id, $this->projection());
            $this->fail('A deleted attempt cannot be finished');
        } catch (\dml_missing_record_exception $e) {
            $this->assertFalse($DB->record_exists('elang_attempt', ['id' => $second->id]));
        }
        $this->assertNull($this->gradebook_grade());
    }

    /**
     * A projection that fails after the finish committed is completed by the
     * retry: finishing again is idempotent and runs the projection again.
     *
     * @return void
     */
    public function test_a_failed_projection_is_completed_by_retrying_the_finish(): void {
        $manager = $this->manager();
        $published = $this->versions->get_published($this->elang->id);
        $attempt = $manager->start_attempt($this->elang->id, $this->student->id, (int) $published->id);
        $manager->submit_response((int) $attempt->id, $this->gapid(), 'chat');

        try {
            $manager->finish_attempt((int) $attempt->id, function (): void {
                throw new \RuntimeException('gradebook unavailable');
            });
            $this->fail('The projection failure must reach the caller');
        } catch (\RuntimeException $e) {
            $this->assertSame('gradebook unavailable', $e->getMessage());
        }
        $this->assertNull($this->gradebook_grade());

        $finished = $manager->finish_attempt((int) $attempt->id, $this->projection());
        $this->assertSame(attempt_manager::STATE_FINISHED, $finished->state);
        $this->assertEqualsWithDelta(100.0, $this->gradebook_grade(), 0.001);
    }

    /**
     * A retry of the same answer replays the stored outcome without counting a
     * try; a different answer sent with the same stale counter is refused
     * instead of being told the old outcome.
     *
     * @return void
     */
    public function test_retry_with_identical_and_different_payload(): void {
        global $DB;

        $manager = $this->manager();
        $published = $this->versions->get_published($this->elang->id);
        $attempt = $manager->start_attempt($this->elang->id, $this->student->id, (int) $published->id);
        $gapid = $this->gapid();

        $first = $manager->submit_response((int) $attempt->id, $gapid, 'chien', 0);
        $this->assertFalse($first->accepted);

        $replay = $manager->submit_response((int) $attempt->id, $gapid, 'chien', 0);
        $this->assertFalse($replay->accepted);
        $this->assertSame(1, (int) $DB->get_field('elang_response', 'tries', ['attemptid' => $attempt->id]));

        try {
            $manager->submit_response((int) $attempt->id, $gapid, 'chat', 0);
            $this->fail('A different answer with a stale counter must not be treated as a retry');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_staleattemptstate', $e->errorcode);
        }
        $this->assertSame('chien', $DB->get_field('elang_response', 'responsetext', ['attemptid' => $attempt->id]));
        $this->assertSame(0, (int) $DB->get_field('elang_attempt', 'correctgaps', ['id' => $attempt->id]));
    }

    /**
     * Completion follows the projection: finishing through the projection the
     * web service uses marks the activity complete for the learner.
     *
     * @return void
     */
    public function test_finish_projection_updates_completion(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');

        $cm = get_coursemodule_from_instance('elang', $this->elang->id, 0, false, MUST_EXIST);
        $manager = $this->manager();
        $published = $this->versions->get_published($this->elang->id);
        $attempt = $manager->start_attempt($this->elang->id, $this->student->id, (int) $published->id);

        $manager->finish_attempt((int) $attempt->id, \mod_elang\external\finish_attempt::projection());

        $completion = new \completion_info(get_course($this->course->id));
        $this->assertEquals(COMPLETION_TRACKING_AUTOMATIC, $completion->is_enabled($cm));
        $this->assertEquals(
            COMPLETION_COMPLETE,
            $completion->get_data($cm, false, (int) $this->student->id)->completionstate
        );
        $this->assertNotNull($this->gradebook_grade());
    }
}
