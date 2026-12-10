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
 * The guards of the V1 removal that the upgrade tests do not reach in one
 * process (#36 AK3, #37 AK2–AK4, #49 AK2): what a recorded removal under way
 * does to the sign-off blockers, empty legacy tables without the options
 * column, a removal under way without its approval, and journal states
 * that crash recovery alone cannot produce. Carrying a format-1 approval
 * over is in v1_decommission_format1_test.
 *
 * Found by the canonical coverage run of 2026120805 (critical module "V1
 * decommissioner and manifest" below its threshold); each test decides an
 * outcome no other test decided.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_journal
 * @covers     \mod_elang\local\migration\v1_decommission_blockers
 * @covers     \mod_elang\local\migration\v1_manifest
 */
final class v1_decommission_guards_test extends \advanced_testcase {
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
     * Once a removal is under way, the sign-off blockers leave the source to
     * the approval's manifest: a sign-off without review digest blocks
     * before, and no longer while steps are recorded as done.
     *
     * @return void
     */
    public function test_sign_off_blockers_give_way_to_the_manifest_once_a_removal_is_under_way(): void {
        global $DB;

        $DB->set_field('elang', 'v1approveddigest', null, ['id' => $this->elang->id]);
        $this->assertSame([(int) $this->elang->id], v1_decommission_blockers::unreviewed_signoff_ids());
        $this->assertSame([(int) $this->elang->id], v1_decommission_blockers::stale_signoff_ids());

        $this->progress(['elang_check']);
        $this->assertSame([], v1_decommission_blockers::unreviewed_signoff_ids());
        $this->assertSame([], v1_decommission_blockers::stale_signoff_ids());
    }

    /**
     * With the options column gone and legacy tables that no longer refer to
     * any activity, nothing marks an activity as of V1 origin: none is
     * unclassified (before, the activity the legacy rows referred to was).
     *
     * @return void
     */
    public function test_empty_legacy_tables_without_options_mark_no_activity(): void {
        global $DB;

        $DB->set_field('elang', 'v1state', null, ['id' => $this->elang->id]);
        $this->assertSame([(int) $this->elang->id], v1_decommission_blockers::unclassified_ids());

        foreach (v1_lifecycle::LEGACY_TABLES as $table) {
            $DB->delete_records($table);
        }
        v1_decommission_fixture::drop_options();
        $this->assertTrue(v1_lifecycle::legacy_present(), 'the empty tables are still there');
        $this->assertSame([], v1_decommission_blockers::unclassified_ids());
    }

    /**
     * Only a missing canonical form counts as a stale sign-off; any other
     * error while computing the review digest is not swallowed.
     *
     * @return void
     */
    public function test_an_error_computing_the_review_digest_is_not_taken_for_a_stale_sign_off(): void {
        global $DB;

        // An approved activity without a migrated version: the verifier
        // refuses it with a coding error, not error_v1digestencoding.
        $DB->update_record('elang', (object) ['id' => $this->elang->id, 'v1versionid' => 0, 'currentversionid' => 0]);

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('has not been migrated');
        v1_decommission_blockers::stale_signoff_ids();
    }

    /**
     * Without an approval there is nothing to withdraw.
     *
     * @return void
     */
    public function test_without_an_approval_there_is_nothing_to_withdraw(): void {
        $this->assertNull(v1_decommissioner::approval());
        $this->assertFalse(v1_decommissioner::revoke());
    }

    /**
     * A removal under way whose approval is gone cannot be checked against
     * anything: the run stops as stale and drops nothing.
     *
     * @return void
     */
    public function test_a_removal_under_way_without_its_approval_drops_nothing(): void {
        $this->progress(['elang_check']);
        $left = v1_decommission_fixture::left();

        $result = v1_decommissioner::run_from_upgrade();
        $this->assertFalse($result->executed);
        $this->assertSame('stale', $result->reason);
        $this->assertSame(['approval'], $result->changed);
        $this->assertSame([], $result->dropped);
        $this->assertSame($left, v1_decommission_fixture::left());
        $this->assertSame(['elang_check'], v1_decommissioner::progress());
    }

    /**
     * An intent for a step the progress already holds: only closing it was
     * lost. It is closed and the run goes on from the progress.
     *
     * @return void
     */
    public function test_an_intent_for_a_step_already_done_is_closed(): void {
        $approval = v1_decommissioner::approve(2);
        $this->progress(['elang_check']);
        set_config(v1_decommissioner::INTENT_CONFIG, json_encode(['step' => 'elang_check',
            'digest' => $approval->digest, 'structure' => $approval->manifest->elang_check]), 'mod_elang');
        $result = (object) ['changed' => [], 'dropped' => []];

        $done = v1_decommission_journal::resolve($approval, v1_decommissioner::intent(), ['elang_check'], $result);
        $this->assertSame(['elang_check'], $done);
        $this->assertNull(v1_decommissioner::intent());
        $this->assertSame(['elang_check'], v1_decommissioner::progress());
        $this->assertSame([], $result->changed);
        $this->assertSame([], $result->dropped);
    }

    /**
     * After the last step there is no next step an intent could name: an
     * unreadable intent left then stops the run.
     *
     * @return void
     */
    public function test_an_intent_after_the_last_step_stops_the_run(): void {
        $approval = v1_decommissioner::approve(2);
        set_config(v1_decommissioner::INTENT_CONFIG, '{"step":', 'mod_elang');
        $result = (object) ['changed' => [], 'dropped' => []];

        $this->assertNull(v1_decommission_journal::resolve(
            $approval,
            v1_decommissioner::intent(),
            v1_decommissioner::STEPS,
            $result
        ));
        $this->assertSame(['intent'], $result->changed);
        $this->assertSame('', v1_decommissioner::intent()->step, 'the intent stays');
    }

    /**
     * An intent naming a structure the approval's manifest has no entry for
     * is not explained by this approval.
     *
     * @return void
     */
    public function test_an_intent_for_a_structure_the_manifest_lacks_stops_the_run(): void {
        $approval = v1_decommissioner::approve(2);
        $structure = $approval->manifest->elang_check;
        unset($approval->manifest->elang_check);
        $intent = (object) ['step' => 'elang_check', 'digest' => $approval->digest, 'structure' => $structure];
        $result = (object) ['changed' => [], 'dropped' => []];

        $this->assertNull(v1_decommission_journal::resolve($approval, $intent, [], $result));
        $this->assertSame(['intent'], $result->changed);
        $this->assertSame([], $result->dropped);
    }
}
