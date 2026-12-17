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

/**
 * Approvals of manifest format 1 (2026120804) and approvals without an
 * activities entry (#37 AK3): neither matches the activities, and a format-1
 * approval of a removal under way is never carried over to the current
 * format, even with every activity unchanged — what is left of the V1
 * sources cannot prove the migrated versions, their media and settings.
 *
 * Split from v1_decommission_guards_test (same fixture and set-up).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_journal
 * @covers     \mod_elang\local\migration\v1_manifest
 */
final class v1_decommission_format1_test extends \advanced_testcase {
    /** @var \stdClass */
    private $elang;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        parent::setUpBeforeClass();
    }

    /**
     * A real activity of V1 origin with content and a learner, migrated,
     * verified and signed off.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Real transactions, locks and DDL; the reset must not depend on
        // rolling back an enclosing transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        [, , $this->elang] = v1_decommission_fixture::migrated_activity_with_learner($this->getDataGenerator());
    }

    protected function tearDown(): void {
        v1_lifecycle::$onlock = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Record steps as done, as a removal under way has them.
     *
     * @param string[] $steps The steps
     * @return void
     */
    private function progress(array $steps): void {
        set_config(v1_decommissioner::PROGRESS_CONFIG, json_encode($steps), 'mod_elang');
    }

    /**
     * An approval of the current format without an activities entry does not
     * match the activities.
     *
     * @return void
     */
    public function test_an_approval_without_its_activities_entry_differs(): void {
        $approval = v1_decommissioner::approve(2);
        $this->assertSame([], v1_manifest::differences($approval));

        // Removed after the decision: the digest no longer binds the manifest either.
        unset($approval->manifest->activities);
        $this->assertSame(['approval', 'activities'], v1_manifest::differences($approval));
    }

    /**
     * A format-1 approval of a removal under way, activities exactly as
     * format 1 approved them: the run stops as stale, drops nothing and leaves
     * the approval as it was — no new baseline from the current versions.
     *
     * @return void
     */
    public function test_a_format1_approval_under_way_is_never_carried_over(): void {
        global $DB;

        v1_decommissioner::approve(2);
        $DB->get_manager()->drop_table(new \xmldb_table('elang_check'));
        $this->progress(['elang_check']);
        $approval = v1_decommission_fixture::as_format1_approval();
        $left = v1_decommission_fixture::left();

        $result = v1_decommissioner::run_from_upgrade();
        $this->assertFalse($result->executed);
        $this->assertSame('stale', $result->reason);
        $this->assertSame(['activities'], $result->changed);
        $this->assertSame([], $result->dropped);
        $this->assertSame($left, v1_decommission_fixture::left());
        $this->assertEquals($approval, v1_decommissioner::approval(), 'left as it was');
        $this->assertSame(['elang_check'], v1_decommissioner::progress());
    }
}
