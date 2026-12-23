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

use mod_elang\fixtures\attempt_activity;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

/**
 * The attempt manager's protocol with clients and other processes (#49 AK4).
 *
 * Expected tries and hint levels let a client resend a request safely: the
 * current state proceeds, the previous one is replayed, anything else is
 * stale. Every write runs under the learner lock, reported to an observer;
 * a held lock refuses. Grade projections run after finishing or deleting,
 * and a failing one leaves a reconcile task behind.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_manager
 */
final class attempt_protocol_test extends \advanced_testcase {
    /** @var attempt_activity */
    private $x;
    /** @var \stdClass */
    private $user;
    /** @var array[] Lock events seen by the observer */
    private $events = [];

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/attempt_activity.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $this->x = new attempt_activity($this->getDataGenerator(), (int) $course->id, ['attemptlimit' => 1]);
    }

    /**
     * A manager whose lock events are recorded.
     *
     * @param int $timeout Lock timeout in seconds
     * @return attempt_manager
     */
    private function manager(int $timeout = 5): attempt_manager {
        $this->events = [];
        return new attempt_manager(
            new answer_evaluator(new script_handler_manager([])),
            $timeout,
            function (string $resource, bool $held) {
                $this->events[] = [$resource, $held];
            }
        );
    }

    /**
     * Start the learner's attempt.
     *
     * @param attempt_manager $manager The manager
     * @return int
     */
    private function start(attempt_manager $manager): int {
        return (int) $manager->start_attempt((int) $this->x->elang->id, (int) $this->user->id, (int) $this->x->version->id)->id;
    }

    /**
     * The name of the learner lock.
     *
     * @return string
     */
    private function lockname(): string {
        return attempt_manager::learner_lock_name((int) $this->x->elang->id, (int) $this->user->id);
    }

    /**
     * Expected tries: the current count proceeds, the previous one with the
     * same text replays, the previous one with another text is stale.
     *
     * @return void
     */
    public function test_expected_tries(): void {
        global $DB;
        $manager = $this->manager();
        $attempt = $this->start($manager);
        $gap = $this->x->gap(1);
        $this->assertFalse($manager->submit_response($attempt, $gap, 'chien', 0)->accepted);
        $this->assertTrue($manager->submit_response($attempt, $gap, 'chat', 1)->accepted);
        $this->assertTrue($manager->submit_response($attempt, $gap, 'chat', 1)->accepted, 'a resent answer is replayed');
        $this->assertSame(2, (int) $DB->get_field('elang_response', 'tries', ['attemptid' => $attempt, 'gapid' => $gap]));
        try {
            $manager->submit_response($attempt, $gap, 'chien', 1);
            $this->fail('another text for the previous try is stale');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_staleattemptstate', $e->errorcode);
        }
    }

    /**
     * Expected hint levels: the current level proceeds, the previous one
     * replays that gap's hint, a level ahead is stale.
     *
     * @return void
     */
    public function test_expected_hint_levels(): void {
        $manager = $this->manager();
        $attempt = $this->start($manager);
        $manager->request_hint($attempt, $this->x->gap(2), 0);
        $first = $manager->request_hint($attempt, $this->x->gap(1), 0);
        $this->assertSame((int) $this->x->hints['1:1']->id, (int) $first->id);
        $replayed = $manager->request_hint($attempt, $this->x->gap(1), 0);
        $this->assertSame((int) $this->x->hints['1:1']->id, (int) $replayed->id, 'the gap\'s own level-1 hint is replayed');
        $second = $manager->request_hint($attempt, $this->x->gap(1), 1);
        $this->assertSame((int) $this->x->hints['1:2']->id, (int) $second->id);
        try {
            $manager->request_hint($attempt, $this->x->gap(3), 1);
            $this->fail('a level ahead of the server is stale');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_staleattemptstate', $e->errorcode);
        }
    }

    /**
     * Every write holds the learner lock, reported to the observer as taken
     * and released; the lock name is the learner's.
     *
     * @return void
     */
    public function test_writes_hold_the_learner_lock(): void {
        $this->assertSame('attempt_learner_12_34', attempt_manager::learner_lock_name(12, 34));
        $this->assertInstanceOf(attempt_manager::class, attempt_manager::create());
        $manager = $this->manager();
        $this->start($manager);
        $this->assertSame([[$this->lockname(), true], [$this->lockname(), false]], $this->events);
    }

    /**
     * A lock held elsewhere refuses the write instead of racing it.
     *
     * @return void
     */
    public function test_a_held_lock_refuses(): void {
        global $CFG, $DB;
        // File locks conflict between two handles of one process, so the test
        // can play the other process; database locks are re-entrant.
        $CFG->lock_factory = '\\core\\lock\\file_lock_factory';
        $held = \core\lock\lock_config::get_lock_factory('mod_elang')->get_lock($this->lockname(), 1);
        $this->assertNotFalse($held, 'test precondition: the lock is free');
        try {
            $this->start($this->manager(1));
            $this->fail('a held learner lock must refuse');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_couldnotobtainlock', $e->errorcode);
        } finally {
            $held->release();
        }
        $this->assertFalse($DB->record_exists('elang_attempt', ['userid' => $this->user->id]));
    }

    /**
     * Reconciling a learner runs the projection inside the learner lock.
     *
     * @return void
     */
    public function test_reconcile_runs_the_projection_under_the_lock(): void {
        $manager = $this->manager();
        $seen = [];
        $manager->reconcile_learner((int) $this->x->elang->id, (int) $this->user->id, function ($owner) use (&$seen) {
            $seen[] = [$owner->elangid, $owner->userid, count($this->events)];
        });
        $this->assertSame([[(int) $this->x->elang->id, (int) $this->user->id, 1]], $seen);
        $this->assertSame([[$this->lockname(), true], [$this->lockname(), false]], $this->events);
    }

    /**
     * Finishing and deleting run the projection; a failing projection is
     * reported and leaves a reconcile task for the learner.
     *
     * @return void
     */
    public function test_projections_after_finish_and_delete(): void {
        $manager = $this->manager();
        $attempt = $this->start($manager);
        $states = [];
        $record = function (\stdClass $row) use (&$states) {
            $states[] = $row->state;
        };
        $manager->finish_attempt($attempt, $record);
        $manager->delete_attempt($attempt, $record);
        $this->assertSame([attempt_manager::STATE_FINISHED, attempt_manager::STATE_FINISHED], $states);

        $second = $this->start($manager);
        try {
            $manager->finish_attempt($second, function () {
                throw new \RuntimeException('gradebook down');
            });
            $this->fail('a failing projection is reported');
        } catch (\RuntimeException $e) {
            $this->assertSame('gradebook down', $e->getMessage());
        }
        $tasks = \core\task\manager::get_adhoc_tasks('\\mod_elang\\task\\reconcile_learner_task');
        $this->assertCount(1, $tasks);
        $data = reset($tasks)->get_custom_data();
        $this->assertEquals((int) $this->x->elang->id, $data->elangid);
        $this->assertEquals((int) $this->user->id, $data->userid);
    }

    /**
     * The attempt limit is enforced when starting.
     *
     * @return void
     */
    public function test_the_limit_refuses_another_attempt(): void {
        $manager = $this->manager();
        $manager->finish_attempt($this->start($manager));
        try {
            $this->start($manager);
            $this->fail('the second attempt above a limit of one was started');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_attemptlimitreached', $e->errorcode);
        }
    }
}
