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

use mod_elang\fixtures\core_upgrade_run;
use mod_elang\fixtures\v1_decommission_fixture;

/**
 * Sign-offs that cannot be proved, and data that has no canonical form
 * (#36 AK3/AK5): fail closed.
 *
 * Covered, partly through Moodle's real upgrade pipeline (upgrade_plugins()
 * from 2026120804 or 2026120803): an 'approved' row without review digest, as
 * 2026120802/2026120803 left it, goes back to review with its source only
 * partly there and keeps who signed off; it stays only where the removal is
 * proved complete; it blocks the removal even without elang_cues; a sign-off
 * is checked against its source even when elang_cues is gone; options-only
 * provenance without a state blocks; ambiguous old provenance is not taken
 * over; a legacy value json_encode() cannot encode refuses verification,
 * sign-off and approval of the removal and stops a run before any DROP.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_classifier
 * @covers     \mod_elang\local\migration\v1_decommission_blockers
 * @covers     \mod_elang\local\migration\v1_lifecycle
 * @covers     \mod_elang\local\migration\v1_manifest
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \xmldb_elang_upgrade
 * @covers     \elang_upgrade_review_v1_signoffs
 */
final class v1_unproven_signoff_test extends \advanced_testcase {
    /** @var int The version before this release's step. */
    private const PREVIOUS = 2026120804;

    /** @var int Two real blocks: 2026120804 (classification) and 2026120805. */
    private const EARLIER = 2026120803;

    /** @var int */
    private $elangid;

    public static function setUpBeforeClass(): void {
        global $CFG;
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        require_once(__DIR__ . '/../../fixtures/core_upgrade_run.php');
        // The class names the upgrade functions in @covers. Tests that do not
        // run the upgrade themselves need them defined too, whatever ran
        // before (Infection runs the tests in random order); db/upgrade.php
        // loads db/upgradelib.php only when the upgrade runs.
        require_once($CFG->dirroot . '/mod/elang/db/upgrade.php');
        require_once($CFG->dirroot . '/mod/elang/db/upgradelib.php');
        parent::setUpBeforeClass();
    }

    /**
     * A real activity of V1 origin with content and a learner, migrated,
     * verified and signed off with its review digest.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Real DDL; the reset must not depend on rolling back a transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        [, , $elang] = v1_decommission_fixture::migrated_activity_with_learner($this->getDataGenerator());
        $this->elangid = (int) $elang->id;
    }

    protected function tearDown(): void {
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Make the sign-off one without review digest, as the classification of
     * 2026120802/2026120803 could leave it.
     *
     * @return void
     */
    private function old_signoff(): void {
        global $DB;

        $DB->set_field('elang', 'v1approveddigest', null, ['id' => $this->elangid]);
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state($this->elangid));
    }

    /**
     * An old sign-off without digest whose source is only partly there (no
     * cue table any more): the real upgrade sends it back to review, keeps who
     * signed off and when, lists it, and the removal stays blocked; nothing
     * is removed.
     *
     * @return void
     */
    public function test_an_old_sign_off_without_digest_goes_back_to_review(): void {
        global $DB;

        $this->old_signoff();
        $DB->get_manager()->drop_table(new \xmldb_table('elang_cues'));
        $before = $DB->get_record('elang', ['id' => $this->elangid], 'migrationapproveduserid, migrationapprovedtime');

        $output = v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $notice = get_string('upgrade_v1signoffsreview', 'mod_elang', (object) ['count' => 1, 'ids' => (string) $this->elangid]);
        $this->assertStringContainsString($notice, $output);
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
        $this->assertSame(v1_lifecycle::STATE_MIGRATED, v1_lifecycle::state($this->elangid));
        $after = $DB->get_record('elang', ['id' => $this->elangid], 'migrationapproveduserid, migrationapprovedtime');
        $this->assertEquals($before, $after, 'who signed off and when stays');
        $this->assertSame([$this->elangid], v1_signoff::pending_approval_ids());
        try {
            v1_decommissioner::approve(2);
            $this->fail('the removal was approved over an unproven sign-off');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1decommissionblocked', $e->errorcode);
        }
        $this->assertCount(4, v1_decommission_fixture::left(), 'nothing removed');

        // A second run changes nothing.
        $output = v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertStringNotContainsString('need a new review', $output);
    }

    /**
     * Where this site's removal is proved complete — recorded, and no legacy
     * structure left — an old sign-off is historical and stays; where the end
     * is recorded but a legacy structure is still there, it is not proved and
     * goes back to review.
     *
     * @return void
     */
    public function test_an_old_sign_off_stays_only_where_the_removal_is_proved_complete(): void {
        v1_decommissioner::approve(2);
        $this->assertTrue(v1_decommissioner::run_from_upgrade()->executed);
        $this->old_signoff();
        $this->assertTrue(v1_decommission_journal::completed());
        v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state($this->elangid), 'historical');

        // The options column back (an incomplete restore, for example): not proved.
        v1_decommission_fixture::restore_schema();
        $this->assertFalse(v1_decommission_journal::completed());
        v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertSame(v1_lifecycle::STATE_MIGRATED, v1_lifecycle::state($this->elangid));
    }

    /**
     * A sign-off without digest blocks as unreviewed, and a sign-off with
     * digest is compared with its source although elang_cues is gone: no
     * missing table makes the check skip anything.
     *
     * @return void
     */
    public function test_sign_offs_are_checked_without_the_cue_table(): void {
        global $DB;

        $DB->get_manager()->drop_table(new \xmldb_table('elang_cues'));
        $this->assertSame([$this->elangid], v1_decommission_blockers::stale_signoff_ids(), 'the source changed');

        $this->old_signoff();
        $this->assertSame([$this->elangid], v1_decommission_blockers::unreviewed_signoff_ids());
        $this->assertSame([$this->elangid], v1_decommission_blockers::stale_signoff_ids());
        $blockers = v1_decommission_blockers::all();
        $this->assertCount(1, $blockers, 'reported once, as unreviewed');
        $this->assertStringContainsString((string) $this->elangid, $blockers[0]);
        $template = get_string('decommission_blocker_unreviewedsignoff', 'mod_elang', (object) ['count' => 1, 'examples' => '']);
        $this->assertStringStartsWith(explode(':', $template)[0], $blockers[0]);
    }

    /**
     * An activity that carries only the V1 options blob and no state is of
     * unknown provenance: it blocks the removal until classified; classified
     * (no content), its options are part of what the removal is bound to.
     *
     * @return void
     */
    public function test_options_only_provenance_blocks_until_classified(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $other = (int) $this->getDataGenerator()->create_module('elang', ['course' => $course->id])->id;
        $DB->set_field('elang', 'options', '{"language":"de"}', ['id' => $other]);
        $this->assertSame([$other], v1_decommission_blockers::unclassified_ids());
        try {
            v1_decommissioner::approve(2);
            $this->fail('the removal was approved over an unclassified activity');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1decommissionblocked', $e->errorcode);
        }

        v1_classifier::classify();
        $this->assertSame(v1_lifecycle::STATE_NOCONTENT, v1_lifecycle::state($other));
        $this->assertSame([], v1_decommission_blockers::all());
        v1_decommissioner::approve(2);
        $DB->set_field('elang', 'options', '{"language":"fr"}', ['id' => $other]);
        $this->assertSame(['elang.options'], v1_manifest::differences(v1_decommissioner::approval()));
    }

    /**
     * Ambiguous old provenance — no options, only learner rows left, an old
     * approver — through two real blocks from 2026120803: the classification
     * finds no source to verify against and does not take the sign-off over;
     * nothing is removed.
     *
     * @return void
     */
    public function test_ambiguous_old_provenance_is_not_taken_over(): void {
        global $DB;

        $DB->delete_records('elang_cues', ['id_elang' => $this->elangid]);
        $DB->delete_records('elang_help', ['id_elang' => $this->elangid]);
        $DB->delete_records('elang_check', ['id_elang' => $this->elangid]);
        $DB->update_record('elang', (object) ['id' => $this->elangid, 'options' => null, 'v1state' => null,
            'v1digest' => null, 'v1approveddigest' => null, 'migrationapproveduserid' => 2]);
        $this->assertSame([$this->elangid], v1_decommission_blockers::unclassified_ids());

        v1_decommission_fixture::core_upgrade(self::EARLIER);
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, v1_lifecycle::state($this->elangid), 'found without source, not approved');
        $this->assertNull($DB->get_field('elang', 'v1approveddigest', ['id' => $this->elangid]));
        $this->assertNotSame([], v1_decommission_blockers::all());
        $this->assertCount(5, v1_decommission_fixture::left());
    }

    /**
     * A legacy row with a value json_encode() cannot encode (here invalid
     * UTF-8 in a binary column, the only way both databases store such
     * bytes): no digest hashes an empty string in its place. Verification
     * and the approval of the removal are refused with a clear error, the
     * existing sign-off counts as stale, and a recorded approval stops before
     * any DROP.
     *
     * @return void
     */
    public function test_data_without_canonical_form_fails_closed(): void {
        global $DB;

        try {
            v1_manifest::encode_line(['ok', "\xB1\x31"], 'elang_help #1');
            $this->fail('invalid UTF-8 was encoded');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1digestencoding', $e->errorcode);
            $this->assertStringContainsString('elang_help #1', $e->getMessage());
        }

        v1_decommissioner::approve(2);
        $dbman = $DB->get_manager();
        $dbman->add_field(new \xmldb_table('elang_help'), new \xmldb_field('raw', XMLDB_TYPE_BINARY));
        // The fixture's rows carry explicit ids, so the sequence is behind
        // them; insert_record() itself encodes the binary value per database.
        $dbman->reset_sequence(new \xmldb_table('elang_help'));
        $rowid = $DB->insert_record('elang_help', (object) ['id_elang' => $this->elangid, 'cue' => 1, 'guess' => 0,
            'info' => 'x', 'raw' => "\xB1\x31"]);

        // The error names the structure and the row, so the site can find it.
        try {
            v1_manifest::structure_digest('elang_help');
            $this->fail('a structure digest over data without canonical form');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1digestencoding', $e->errorcode);
            $this->assertSame("elang_help #$rowid", $e->a);
        }

        foreach (
            [
                fn() => v1_manifest::structure_digest('elang_help'),
                fn() => v1_lifecycle::digest($this->elangid, []),
                fn() => v1_signoff::record_verification($this->elangid),
            ] as $call
        ) {
            try {
                $call();
                $this->fail('a digest over data without canonical form');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_v1digestencoding', $e->errorcode);
            }
        }
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state($this->elangid), 'unchanged');
        $this->assertSame([$this->elangid], v1_decommission_blockers::stale_signoff_ids());
        $this->assertContains('elang_help', v1_manifest::differences(v1_decommissioner::approval()));

        $result = v1_decommissioner::run_from_upgrade();
        $this->assertSame('blocked', $result->reason);
        $this->assertSame([], $result->dropped);
        $this->assertCount(5, v1_decommission_fixture::left());

        v1_decommissioner::revoke();
        try {
            v1_decommissioner::approve(2);
            $this->fail('approved over data without canonical form');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1decommissionblocked', $e->errorcode);
        }
    }
}
