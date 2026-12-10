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
 * Tests for the approval side of v1_decommissioner (#37): an approval is an
 * explicit, withdrawable record, possible only while nothing blocks it, and
 * it never drops anything; a stale approval or a running migration step
 * postpones the upgrade's run. The execution itself is covered by
 * v1_decommission_upgrade_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_blockers
 * @covers     \mod_elang\local\migration\v1_manifest
 */
final class v1_decommissioner_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Sign-off and retirement run real transactions, locks and DDL; the
        // reset must not depend on rolling back an enclosing transaction.
        $this->preventResetByRollback();
    }

    protected function tearDown(): void {
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * With no legacy structure at all there is nothing to approve, and the
     * upgrade step does nothing.
     *
     * @return void
     */
    public function test_without_legacy_data_there_is_nothing_to_approve(): void {
        v1_decommission_fixture::drop_options();
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame([], v1_decommission_blockers::all());
        try {
            v1_decommissioner::approve(2);
            $this->fail('approval without legacy data');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1nolegacydata', $e->errorcode);
        }
        $this->assertSame('noapproval', v1_decommissioner::run_from_upgrade()->reason);
    }

    /**
     * Unmigrated and unapproved activities and a queued migration block the
     * approval; nothing is recorded.
     *
     * @return void
     */
    public function test_pending_unapproved_and_queued_work_blocks_the_approval(): void {
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();

        $refused = function (string $expected) {
            $blockers = v1_decommission_blockers::all();
            $this->assertStringContainsString($expected, implode(' ', $blockers));
            try {
                v1_decommissioner::approve(2);
                $this->fail('approval despite: ' . $expected);
            } catch (\moodle_exception $e) {
                $this->assertSame('error_v1decommissionblocked', $e->errorcode);
            }
            $this->assertNull(v1_decommissioner::approval());
        };

        $refused('not yet migrated');
        (new v1_migrator())->migrate_activity(1);
        $refused('not yet approved');
        $review = v1_signoff::record_verification(1);
        $refused('not yet approved');
        v1_signoff::approve(1, 2, $review->digest);
        \mod_elang\task\migrate_v1_activities_task::queue();
        $refused('migration task is queued');
    }

    /**
     * An approval does not cover activities that changed after it: the run
     * is postponed and drops nothing until the approval is renewed. (A
     * lifecycle step holding the lock postpones it too; that needs a second
     * process and is in v1_lifecycle_lock_test.)
     *
     * @return void
     */
    public function test_a_stale_approval_postpones_the_run(): void {
        global $DB;

        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();
        v1_decommissioner::approve(2);

        // Another V1 row appears with a state of its own after the approval.
        $course = $this->getDataGenerator()->create_course();
        $other = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $DB->set_field('elang', 'v1state', v1_lifecycle::STATE_NOCONTENT, ['id' => $other->id]);
        $this->assertFalse(v1_decommissioner::status()->approvalcurrent);
        $this->assertSame('stale', v1_decommissioner::run_from_upgrade()->reason);
        $this->assertCount(5, v1_decommission_fixture::left());

        v1_decommissioner::revoke();
        $this->assertNull(v1_decommissioner::approval());
        $this->assertSame('noapproval', v1_decommissioner::run_from_upgrade()->reason);
        v1_decommissioner::approve(2);
        $this->assertTrue(v1_decommissioner::status()->approvalcurrent);
        $this->assertTrue(v1_decommissioner::run_from_upgrade()->executed);
    }
}
