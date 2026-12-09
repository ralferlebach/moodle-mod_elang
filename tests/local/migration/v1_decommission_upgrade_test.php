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

use mod_elang\fixtures\course_copy;
use mod_elang\fixtures\v1_decommission_fixture;
use mod_elang\fixtures\v1_legacy_schema;

/**
 * Tests for the execution side of v1_decommissioner (#37): only the plugin
 * upgrade removes the four legacy tables and elang.options, it leaves the V2
 * data and the audit state alone, converges on db/install.xml, resumes after
 * a failure at any step, and reaches an approval given after a site's last
 * upgrade. Backup and restore keep working afterwards.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \xmldb_elang_upgrade
 */
final class v1_decommission_upgrade_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        require_once(__DIR__ . '/../../fixtures/course_copy.php');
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
     * Approving drops nothing — no page or script runs DDL. The next plugin
     * upgrade removes the four tables and elang.options, leaves the V2 data
     * alone and converges on the schema db/install.xml declares.
     *
     * @return void
     */
    public function test_the_approval_is_carried_out_by_the_upgrade_only(): void {
        global $CFG, $DB;

        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();
        $counts = v1_decommission_fixture::v2_counts();

        $sink = $this->redirectEvents();
        $approval = v1_decommissioner::approve(2);
        $this->assertInstanceOf(\mod_elang\event\v1_decommission_approved::class, $sink->get_events()[0]);
        $this->assertSame(
            ['elang_cues', 'elang_users', 'elang_help', 'elang_check', 'elang.options'],
            v1_decommission_fixture::left(),
            'approving removes nothing'
        );
        $this->assertTrue(v1_decommissioner::status()->approvalcurrent);
        $this->assertSame(0, $approval->orphanrows);

        require_once($CFG->dirroot . '/mod/elang/db/upgrade.php');
        $this->expectOutputRegex('/version 1 legacy data removed/');
        $this->assertTrue(xmldb_elang_upgrade((int) get_config('mod_elang', 'version')));

        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame($counts, v1_decommission_fixture::v2_counts());
        $this->assertNull(v1_decommissioner::approval());
        $this->assertNotEmpty(get_config('mod_elang', v1_decommissioner::DONE_CONFIG));
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state(1), 'the audit state stays');
        $this->assertSame(2, (int) $DB->get_field('elang', 'migrationapproveduserid', ['id' => 1]));

        // Schema diff against db/install.xml: nothing missing, nothing extra.
        $file = new \xmldb_file($CFG->dirroot . '/mod/elang/db/install.xml');
        $file->loadXMLStructure();
        $diff = $DB->get_manager()->check_database_schema($file->getStructure());
        $this->assertSame([], array_intersect_key($diff, array_flip(['elang', 'elang_version', 'elang_cue', 'elang_gap',
            'elang_gapanswer', 'elang_gaphint', 'elang_attempt', 'elang_response'])), json_encode($diff));

        // Upgrading again does nothing.
        $this->assertSame('noapproval', v1_decommissioner::run_from_upgrade()->reason);
    }

    /**
     * A run interrupted after any step loses nothing outside the approved
     * source and completes at the next upgrade.
     *
     * @return array
     */
    public static function steps(): array {
        return array_combine(v1_decommissioner::STEPS, array_map(fn($s) => [$s], v1_decommissioner::STEPS));
    }

    /**
     * Failure injection after each DDL step, then a resumed run.
     *
     * @dataProvider steps
     * @param string $failafter The step after which the run is interrupted
     * @return void
     */
    public function test_an_interrupted_run_resumes_without_data_loss(string $failafter): void {
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();
        $counts = v1_decommission_fixture::v2_counts();
        v1_decommissioner::approve(2);

        try {
            v1_decommissioner::run_from_upgrade(function (string $step) use ($failafter) {
                if ($step === $failafter) {
                    throw new \coding_exception("injected failure after $step");
                }
            });
            $this->fail('the injected failure was swallowed');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString("after $failafter", $e->getMessage());
        }
        $position = array_search($failafter, v1_decommissioner::STEPS, true);
        $this->assertSame(array_slice(v1_decommissioner::STEPS, $position + 1), array_values(array_intersect(
            v1_decommissioner::STEPS,
            v1_decommission_fixture::left()
        )), 'exactly the steps up to the failure are done');
        $this->assertNotNull(v1_decommissioner::approval(), 'the approval stays until the run completes');
        $this->assertSame($counts, v1_decommission_fixture::v2_counts());

        $result = v1_decommissioner::run_from_upgrade();
        $this->assertTrue($result->executed);
        $this->assertSame(array_slice(v1_decommissioner::STEPS, $position + 1), $result->dropped);
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame($counts, v1_decommission_fixture::v2_counts());
    }

    /**
     * An upgrade without an approval keeps the data; an approval given later
     * is carried out by the next upgrade. Afterwards backup and restore of a
     * migrated activity still work.
     *
     * @return void
     */
    public function test_a_later_approval_is_reached_by_the_next_upgrade(): void {
        global $USER;

        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();

        $this->assertSame('noapproval', v1_decommissioner::run_from_upgrade()->reason);
        $this->assertCount(5, v1_decommission_fixture::left(), 'no approval, no removal');

        v1_decommissioner::approve(2);
        $this->assertTrue(v1_decommissioner::run_from_upgrade()->executed);
        $this->assertSame([], v1_decommission_fixture::left());

        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $newcourseid = course_copy::backup_and_restore($course, (int) $USER->id);
        $this->assertCount(1, get_coursemodules_in_course('elang', $newcourseid));
    }
}
