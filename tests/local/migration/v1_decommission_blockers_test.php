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
 * The fail-closed blockers of the V1 removal (#49 AK2: migration decisions; #36/#37).
 *
 * Legacy rows whose activity has no recorded origin, and approved activities
 * whose source changed after the sign-off, must each block the removal and be
 * named. Without legacy tables neither check finds anything.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommission_blockers
 */
final class v1_decommission_blockers_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
    }

    protected function tearDown(): void {
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Without legacy tables there is nothing unclassified and nothing stale.
     *
     * @return void
     */
    public function test_nothing_without_legacy_tables(): void {
        $this->assertSame([], v1_decommission_blockers::unclassified_ids());
        $this->assertSame([], v1_decommission_blockers::stale_signoff_ids());
    }

    /**
     * Legacy rows of an activity whose origin was never recorded block the removal, by id.
     *
     * @return void
     */
    public function test_unclassified_legacy_rows_block(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        $DB->set_field('elang', 'v1state', null, ['id' => 1]);

        $this->assertSame([1], v1_decommission_blockers::unclassified_ids());
        $expected = get_string('decommission_blocker_unclassified', 'mod_elang', (object) ['count' => 1, 'examples' => '1']);
        $this->assertContains($expected, v1_decommission_blockers::all());
    }

    /**
     * Legacy tables whose rows name no existing activity leave nothing unclassified.
     *
     * @return void
     */
    public function test_orphan_legacy_rows_are_not_unclassified_activities(): void {
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_content(999, 2);
        $this->assertSame([], v1_decommission_blockers::unclassified_ids());
    }

    /**
     * A change to the V1 source after the sign-off makes the approval stale, and that blocks.
     *
     * @return void
     */
    public function test_a_changed_source_after_signoff_blocks(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();
        $this->assertSame([], v1_decommission_blockers::stale_signoff_ids(), 'fresh sign-off');

        $DB->execute("UPDATE {elang_cues} SET title = 'changed after the sign-off' WHERE id_elang = 1");
        $this->assertSame([1], v1_decommission_blockers::stale_signoff_ids());
        $expected = get_string('decommission_blocker_stalesignoff', 'mod_elang', (object) ['count' => 1, 'examples' => '1']);
        $this->assertContains($expected, v1_decommission_blockers::all());
    }
}
