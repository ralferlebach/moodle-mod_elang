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
 * Retiring version 1 data on a site where only part of it is left (#37 AK3/AK4).
 *
 * A site may carry only some legacy structures (an earlier partial clean-up,
 * a V1 release without one of the tables, no options column). The manifest
 * then lists exactly the structures that exist, the approval binds exactly
 * those, the run drops only those and still walks every step, and an
 * approval that names no structure or no activity decision is stale rather
 * than taken as matching. Long blocker lists stay bounded.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_blockers
 * @covers     \mod_elang\local\migration\v1_manifest
 */
final class v1_partial_legacy_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Real DDL and locks: the reset must not rely on a rollback.
        $this->preventResetByRollback();
    }

    protected function tearDown(): void {
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Keep only the cue and progress tables and the options column of the
     * legacy world (the order in which a run drops them leaves exactly such
     * states behind).
     *
     * @param bool $migrated Whether the sample activity is migrated and signed off
     * @return void
     */
    private static function partial_legacy(bool $migrated): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        $dbman = $DB->get_manager();
        foreach (['elang_help', 'elang_check'] as $table) {
            $dbman->drop_table(new \xmldb_table($table));
        }
        $DB->reset_caches();
        if ($migrated) {
            v1_decommission_fixture::approve_sample();
        }
    }

    /**
     * Manifest, approval and run cover exactly the structures present; the
     * run reports every step, drops only the present ones and records when
     * it finished.
     *
     * @return void
     */
    public function test_only_the_present_structures_are_bound_and_dropped(): void {
        self::partial_legacy(true);
        $this->assertSame(0, v1_manifest::orphan_rows(), 'absent tables have no orphans');

        $manifest = v1_manifest::current();
        $this->assertSame(['activities', 'elang_users', 'elang_cues', 'elang.options'], array_keys((array) $manifest));
        $this->assertNull(v1_manifest::structure_digest('elang_help'));

        $approval = v1_decommissioner::approve(2);
        $this->assertEquals($manifest, $approval->manifest);
        $this->assertNull(v1_decommissioner::status()->done);

        $steps = [];
        $result = v1_decommissioner::run_from_upgrade(function (string $step) use (&$steps): void {
            $steps[] = $step;
        });

        $this->assertTrue($result->executed);
        $this->assertSame(['elang_users', 'elang_cues', 'elang.options'], $result->dropped);
        $this->assertSame(v1_decommissioner::STEPS, $steps, 'every step is walked and recorded');
        $this->assertSame([], v1_decommission_fixture::left());
        $status = v1_decommissioner::status();
        $this->assertIsInt($status->done);
        $this->assertNull($status->approval);
    }

    /**
     * An approval whose manifest lacks the activity decision or a structure
     * that exists now does not match: every such structure is reported, also
     * when only one step is checked.
     *
     * @return void
     */
    public function test_an_approval_without_entries_does_not_match(): void {
        self::partial_legacy(false);
        v1_decommission_fixture::drop_options();
        $this->assertSame(['activities', 'elang_users', 'elang_cues'], array_keys((array) v1_manifest::current()));
        $this->assertNull(v1_manifest::structure_digest('elang.options'));
        $empty = (object) ['manifest' => (object) []];

        // Without a decision digest nothing binds the manifest: "approval" too.
        $this->assertSame(['approval', 'activities', 'elang_cues'], v1_manifest::differences($empty, 'elang_cues'));
        $this->assertSame(['approval', 'activities'], v1_manifest::differences($empty, 'elang_help'), 'absent on both sides');
        $this->assertSame(['approval', 'activities', 'elang_users', 'elang_cues'], v1_manifest::differences($empty));
    }

    /**
     * More blocked activities than a message quotes: the first ones are
     * listed and an ellipsis says there are more; the count is complete.
     *
     * @return void
     */
    public function test_long_blocker_lists_are_bounded(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        $course = $this->getDataGenerator()->create_course();
        for ($i = 0; $i < 21; $i++) {
            $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
            $DB->set_field('elang', 'v1state', v1_lifecycle::STATE_PENDING, ['id' => $elang->id]);
        }

        $blockers = v1_decommission_blockers::all();

        $this->assertCount(1, $blockers);
        $this->assertStringContainsString('21', $blockers[0]);
        $this->assertStringContainsString('…', $blockers[0]);
    }
}
