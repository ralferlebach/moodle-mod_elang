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

use mod_elang\fixtures\v1_decommission_fixture;
use mod_elang\fixtures\v1_legacy_schema;

/**
 * Migration, verification, sign-off and the removal of the legacy data share
 * one lifecycle lock (#36, #37). A real second process
 * (tests/fixtures/hold_learner_lock.php) holds it between two barrier files;
 * while it does, every step is refused or postponed without writing, and
 * afterwards each goes through once.
 *
 * Starts a child process, so this file is left out of the release archive
 * together with its helper, like attempt_lock_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_lifecycle
 * @covers     \mod_elang\local\migration\v1_migrator
 * @covers     \mod_elang\local\migration\v1_signoff
 * @covers     \mod_elang\local\migration\v1_decommissioner
 */
final class v1_lifecycle_lock_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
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
}
