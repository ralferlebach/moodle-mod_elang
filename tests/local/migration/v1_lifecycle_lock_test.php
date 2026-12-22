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

use mod_elang\fixtures\barrier_race;
use mod_elang\fixtures\core_upgrade_run;
use mod_elang\fixtures\v1_decommission_fixture;
use mod_elang\fixtures\v1_legacy_schema;

/**
 * Migration, verification, sign-off and the removal of the legacy data share
 * one lifecycle lock (#36, #37). A real second process
 * (tests/fixtures/hold_learner_lock.php) holds it between two barrier files;
 * while it does, every step is refused or postponed without writing, and
 * afterwards each goes through once.
 *
 * The races run two real lifecycle steps in two processes
 * (tests/fixtures/v1_operation.php): the first is held at a barrier while it
 * holds the lock, the second is released towards the same lock meanwhile;
 * the log both write proves that they never overlapped, and the outcome
 * that the second step saw what the first one left.
 *
 * Starts child processes, so this file is left out of the release archive
 * together with its helpers, like attempt_lock_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_lifecycle
 * @covers     \mod_elang\local\migration\v1_migrator
 * @covers     \mod_elang\local\migration\v1_signoff
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\task\migrate_v1_activities_task
 * @covers     \elang_upgrade_retire_v1_legacy_data
 */
final class v1_lifecycle_lock_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        require_once(__DIR__ . '/../../fixtures/core_upgrade_run.php');
        require_once(__DIR__ . '/../../fixtures/barrier_race.php');
        global $CFG;
        // The class names functions of db/upgradelib.php in @covers; db/upgrade.php
        // loads that file only when the upgrade runs, so a test that does not run
        // it needs it defined, whatever ran before (random order under Infection).
        require_once($CFG->dirroot . '/mod/elang/db/upgradelib.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Real transactions, locks and DDL; the reset must not depend on
        // rolling back an enclosing transaction.
        $this->preventResetByRollback();
        set_config('v1locktimeout', 1, 'mod_elang');
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
    }

    protected function tearDown(): void {
        v1_decommissioner::$afterdrop = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Run a check while a second process holds the lifecycle lock.
     *
     * @param callable $while The check
     * @return void
     */
    private function while_another_process_holds_the_lock(callable $while): void {
        $barrier = make_request_directory();
        $process = proc_open(
            [PHP_BINARY, __DIR__ . '/../../fixtures/hold_learner_lock.php', 'v1_lifecycle', $barrier],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($process);
        try {
            $deadline = microtime(true) + 60;
            while (!file_exists($barrier . '/acquired') && microtime(true) < $deadline) {
                usleep(20000);
            }
            $this->assertFileExists($barrier . '/acquired');
            $while();
        } finally {
            touch($barrier . '/release');
            $deadline = microtime(true) + 60;
            while (!file_exists($barrier . '/released') && microtime(true) < $deadline) {
                usleep(20000);
            }
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            $this->assertSame(0, proc_close($process));
        }
    }

    /**
     * Assert that a call is refused as busy and changes no activity.
     *
     * @param callable $call The call
     * @return void
     */
    private function assert_busy(callable $call): void {
        global $DB;

        $fields = 'id, v1state, v1digest, v1approveddigest, migrationapproveduserid, currentversionid';
        $before = $DB->get_records('elang', null, 'id', $fields);
        try {
            $call();
            $this->fail('expected error_v1lifecyclebusy');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1lifecyclebusy', $e->errorcode);
        }
        $this->assertEquals($before, $DB->get_records('elang', null, 'id', $fields));
    }

    /**
     * A migration cannot run while another lifecycle step holds the lock.
     *
     * @return void
     */
    public function test_a_parallel_lifecycle_step_blocks_the_migration(): void {
        $this->while_another_process_holds_the_lock(function () {
            $this->assert_busy(fn() => (new v1_migrator())->migrate_activity(1));
            $this->assertSame(v1_lifecycle::STATE_PENDING, v1_lifecycle::state(1));
        });
        (new v1_migrator())->migrate_activity(1);
        $this->assertSame(v1_lifecycle::STATE_MIGRATED, v1_lifecycle::state(1));
    }

    /**
     * Verification and sign-off are refused while the lock is held; then the
     * sign-off goes through exactly once.
     *
     * @return void
     */
    public function test_a_parallel_lifecycle_step_blocks_verification_and_sign_off(): void {
        (new v1_migrator())->migrate_activity(1);
        $review = v1_signoff::record_verification(1);
        $this->while_another_process_holds_the_lock(function () use ($review) {
            $this->assert_busy(fn() => v1_signoff::approve(1, 2, $review->digest));
            $this->assert_busy(fn() => v1_signoff::record_verification(1));
        });
        v1_signoff::approve(1, 2, $review->digest);
        $this->assertTrue(v1_signoff::is_approved(1));
        try {
            v1_signoff::approve(1, 3, $review->digest);
            $this->fail('a second sign-off went through');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1alreadyapproved', $e->errorcode);
        }
        $this->assertSame(2, v1_signoff::get_status(1)->approveduserid);
    }

    /**
     * A lifecycle step holding the lock postpones the upgrade's removal run
     * instead of failing the upgrade; nothing is dropped, and the next run
     * carries the approval out.
     *
     * @return void
     */
    public function test_a_running_lifecycle_step_postpones_the_removal(): void {
        v1_decommission_fixture::approve_sample();
        v1_decommissioner::approve(2);
        $this->while_another_process_holds_the_lock(function () {
            $this->assertSame('busy', v1_decommissioner::run_from_upgrade()->reason);
            $this->assertCount(5, v1_decommission_fixture::left());
            $this->assertNotNull(v1_decommissioner::approval());
        });
        $this->assertTrue(v1_decommissioner::run_from_upgrade()->executed);
        $this->assertSame([], v1_decommission_fixture::left());
    }

    /**
     * Busy postpones the removal only before its first DROP. Once a removal
     * is under way (here: a crash right after the first DROP, before its
     * progress), a lifecycle step holding the lock fails the real core
     * upgrade instead of letting it reach its savepoint: the plugin version
     * stays, nothing more is dropped, and the same upgrade run again
     * finishes (#37 AK2/AK4).
     *
     * @return void
     */
    public function test_a_running_lifecycle_step_fails_the_upgrade_of_a_removal_under_way(): void {
        v1_decommission_fixture::approve_sample();
        v1_decommissioner::approve(2);
        v1_decommissioner::$afterdrop = function (string $step): void {
            throw new \coding_exception("simulated crash after the DROP of $step");
        };
        try {
            v1_decommissioner::run_from_upgrade();
            $this->fail('the run did not crash');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('elang_check', $e->getMessage());
        } finally {
            v1_decommissioner::$afterdrop = null;
        }
        $this->assertSame('elang_check', v1_decommissioner::intent()->step);
        $left = v1_decommission_fixture::left();

        $this->while_another_process_holds_the_lock(function () use ($left) {
            $e = core_upgrade_run::failing($this, 2026122200);
            $this->assertSame('error_v1removalinterrupted_busy', $e->errorcode);
            $this->assertSame(2026122200, core_upgrade_run::installed());
            $this->assertSame($left, v1_decommission_fixture::left());
        });
        v1_decommission_fixture::core_upgrade(2026122200);
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
        $this->assertSame([], v1_decommission_fixture::left());
    }

    /**
     * Run two lifecycle steps against each other (tests/fixtures/barrier_race.php).
     *
     * @param string[] $first The step that gets the lock first
     * @param string[] $second The step started while the first one holds it
     * @return array [first result, second result]
     */
    private function race(array $first, array $second): array {
        global $DB;

        // Long enough for the second step to wait instead of giving up.
        set_config('v1locktimeout', 20, 'mod_elang');
        $results = barrier_race::run($this, __DIR__ . '/../../fixtures/v1_operation.php', $first, $second);
        // This process's own copy of the schema metadata predates the
        // children's DDL.
        $DB->reset_caches();

        return $results;
    }

    /**
     * Two reviewers sign off the same review at the same moment: exactly
     * one sign-off is recorded, the other finds the activity approved, and
     * the approver is not overwritten.
     *
     * @return void
     */
    public function test_two_parallel_sign_offs_record_exactly_one(): void {
        global $DB;

        $first = $this->getDataGenerator()->create_user();
        $second = $this->getDataGenerator()->create_user();
        (new v1_migrator())->migrate_activity(1);
        $review = v1_signoff::record_verification(1);
        [$a, $b] = $this->race(
            ['signoff', '1', (string) $first->id, $review->digest],
            ['signoff', '1', (string) $second->id, $review->digest]
        );
        $this->assertTrue($a['ok']);
        $this->assertSame(['ok' => false, 'error' => 'error_v1alreadyapproved', 'value' => null], $b);
        $row = $DB->get_record('elang', ['id' => 1]);
        $this->assertSame(v1_lifecycle::STATE_APPROVED, $row->v1state);
        $this->assertSame((int) $first->id, (int) $row->migrationapproveduserid);
        $this->assertSame($review->digest, $row->v1approveddigest);
    }

    /**
     * A withdrawal started while the removal runs waits for it and then
     * finds nothing to withdraw; a removal started while a withdrawal runs
     * finds no approval and drops nothing.
     *
     * @return void
     */
    public function test_withdrawal_and_removal_never_overlap(): void {
        v1_decommission_fixture::approve_sample();
        v1_decommissioner::approve(2);
        [$revoke, $run] = $this->race(['revoke'], ['run']);
        $this->assertSame(['ok' => true, 'error' => '', 'value' => true], $revoke);
        $this->assertSame(['ok' => true, 'error' => '', 'value' => 'noapproval'], $run);
        $this->assertCount(5, v1_decommission_fixture::left());

        v1_decommissioner::approve(2);
        [$run, $revoke] = $this->race(['run'], ['revoke']);
        $this->assertSame(['ok' => true, 'error' => '', 'value' => 'done'], $run);
        $this->assertSame(['ok' => true, 'error' => '', 'value' => false], $revoke);
        $this->assertSame([], v1_decommission_fixture::left());
    }

    /**
     * A migration queued while the removal waits blocks it; a migration
     * queued while the removal runs is refused.
     *
     * @return void
     */
    public function test_queueing_and_removal_never_overlap(): void {
        global $DB;

        $task = \mod_elang\task\migrate_v1_activities_task::class;
        v1_decommission_fixture::approve_sample();
        v1_decommissioner::approve(2);
        [$queue, $run] = $this->race(['queue'], ['run']);
        $this->assertTrue($queue['ok']);
        $this->assertSame(['ok' => true, 'error' => '', 'value' => 'blocked'], $run);
        $this->assertCount(5, v1_decommission_fixture::left());
        $this->assertCount(1, \core\task\manager::get_adhoc_tasks($task));

        // The queued migration has run and found nothing left to do.
        $DB->delete_records('task_adhoc', ['classname' => '\\' . $task]);
        [$run, $queue] = $this->race(['run'], ['queue']);
        $this->assertSame(['ok' => true, 'error' => '', 'value' => 'done'], $run);
        $this->assertSame(['ok' => false, 'error' => 'error_v1removalstarted', 'value' => null], $queue);
        $this->assertSame([], \core\task\manager::get_adhoc_tasks($task));
        $this->assertSame([], v1_decommission_fixture::left());
    }
}
