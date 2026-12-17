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
 * The DDL journal of the removal of the V1 legacy data, through Moodle's real
 * upgrade pipeline (#37 AK2/AK4, DoD2/DoD3): core's upgrade_plugins() runs
 * xmldb_elang_upgrade() from the previous version, as admin/cli/upgrade.php
 * does.
 *
 * Covered: a crash right after a DROP and before its progress is recorded,
 * for every step including the first, is resumed by the same upgrade with
 * nothing else lost; an open intent together with any other difference, or an
 * intent that does not name the next step of this approval, drops nothing and
 * fails the upgrade; an intent whose structure is still there repeats the
 * DROP; a removal under way refuses a new approval, a withdrawal, a sign-off,
 * a verification and the queueing of a migration; a change after a partial
 * removal fails the upgrade instead of ending in its savepoint; an approval
 * under way from the 2026120804 format is carried over only while it still
 * matches. The crash after the progress commit, the races and the restore
 * afterwards are covered by v1_decommission_upgrade_test,
 * v1_lifecycle_lock_test and v1_decommission_restore_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_journal
 * @covers     \mod_elang\local\migration\v1_manifest
 * @covers     \mod_elang\local\migration\v1_signoff
 * @covers     \mod_elang\task\migrate_v1_activities_task
 * @covers     \xmldb_elang_upgrade
 * @covers     \elang_upgrade_retire_v1_legacy_data
 * @covers     \elang_upgrade_review_v1_signoffs
 */
final class v1_decommission_journal_test extends \advanced_testcase {
    /** @var int The version before the step that carries out the removal. */
    private const PREVIOUS = 2026120805;

    /** @var int The version that recorded format-1 approvals; its upgrade also runs the block 2026120805. */
    private const FORMAT1 = 2026120804;

    /** @var \stdClass */
    private $elang;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        require_once(__DIR__ . '/../../fixtures/core_upgrade_run.php');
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
        v1_decommissioner::$afterdrop = null;
        v1_decommissioner::$afterstep = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Let the upgrade crash right after the DROP of one step, before its
     * progress is recorded.
     *
     * @param string $failstep The step
     * @return void
     */
    private function crash_after_drop(string $failstep): void {
        v1_decommissioner::$afterdrop = function (string $step) use ($failstep): void {
            if ($step === $failstep) {
                throw new \coding_exception("simulated crash after the DROP of $step");
            }
        };
        $e = core_upgrade_run::failing($this, self::PREVIOUS);
        v1_decommissioner::$afterdrop = null;
        $this->assertStringContainsString("simulated crash after the DROP of $failstep", $e->getMessage());
        $this->assertSame(self::PREVIOUS, core_upgrade_run::installed(), 'no savepoint');
    }

    /**
     * The steps.
     *
     * @return array
     */
    public static function steps(): array {
        $cases = [];
        foreach (v1_decommissioner::STEPS as $index => $step) {
            $cases[$step] = [$index];
        }

        return $cases;
    }

    /**
     * A crash between a DROP and its progress, at every step including the
     * first: the intent names the step, the version stays, the removal under
     * way cannot be withdrawn or approved again and freezes the lifecycle;
     * the same upgrade run again recognises the step as done and finishes,
     * and no V2 row has changed.
     *
     * @dataProvider steps
     * @param int $index Index of the step after whose DROP the upgrade crashes
     * @return void
     */
    public function test_a_crash_between_a_drop_and_its_progress_is_resumed(int $index): void {
        $before = v1_decommission_fixture::v2_snapshot();
        v1_decommissioner::approve(2);
        $step = v1_decommissioner::STEPS[$index];
        $this->crash_after_drop($step);

        $done = array_slice(v1_decommissioner::STEPS, 0, $index);
        $this->assertSame($done, v1_decommissioner::progress(), 'the progress lacks the crashed step');
        $this->assertSame($step, v1_decommissioner::intent()->step);
        $this->assertSame(
            array_values(array_diff(v1_decommissioner::STEPS, $done, [$step])),
            array_values(array_intersect(v1_decommissioner::STEPS, v1_decommission_fixture::left()))
        );
        $this->assertTrue(v1_decommission_journal::in_progress());
        $this->assert_lifecycle_frozen();
        $this->assertSame($before, v1_decommission_fixture::v2_snapshot());

        $output = v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertStringContainsString('version 1 legacy data removed', $output);
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertNull(v1_decommissioner::intent());
        $this->assertSame([], v1_decommissioner::progress());
        $this->assertTrue(v1_decommission_journal::completed());
        $this->assertSame($before, v1_decommission_fixture::v2_snapshot(), 'nothing outside the approved source lost');
        $this->assertSame([], core_upgrade_run::schema_diff());
    }

    /**
     * While a removal is under way nothing may change what the rest of it is
     * checked against: no new approval (which would reset it), no
     * withdrawal, no verification or sign-off, no queued migration.
     *
     * @return void
     */
    private function assert_lifecycle_frozen(): void {
        $progress = v1_decommissioner::progress();
        $intent = v1_decommissioner::intent();
        $approval = v1_decommissioner::approval();
        $this->assertFalse(v1_decommissioner::revoke(), 'a started removal cannot be withdrawn');
        $elangid = (int) $this->elang->id;
        $digest = (string) v1_signoff::get_status($elangid)->digest;
        $refusals = [
            'error_v1removalinprogress' => [
                fn() => v1_decommissioner::approve(3),
                fn() => v1_signoff::record_verification($elangid),
                fn() => v1_signoff::approve($elangid, 3, $digest),
            ],
            'error_v1removalstarted' => [fn() => \mod_elang\task\migrate_v1_activities_task::queue()],
        ];
        foreach ($refusals as $errorcode => $calls) {
            foreach ($calls as $call) {
                try {
                    $call();
                    $this->fail("expected $errorcode");
                } catch (\moodle_exception $e) {
                    $this->assertSame($errorcode, $e->errorcode);
                }
            }
        }
        $this->assertSame($progress, v1_decommissioner::progress(), 'no reset of the progress');
        $this->assertEquals($intent, v1_decommissioner::intent());
        $this->assertEquals($approval, v1_decommissioner::approval());
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state((int) $this->elang->id));
    }

    /**
     * An open intent together with any other difference is not explained by
     * the crash: the upgrade fails, nothing more is dropped, the version, the
     * progress and the intent stay. Once the approved state is back, the same
     * upgrade finishes.
     *
     * @return void
     */
    public function test_an_open_intent_with_another_change_drops_nothing(): void {
        global $DB;

        v1_decommissioner::approve(2);
        $this->crash_after_drop('elang_help');
        $left = v1_decommission_fixture::left();
        $cue = $DB->get_records('elang_cues', ['id_elang' => $this->elang->id], 'id ASC', 'id, title', 0, 1);
        $cue = reset($cue);
        $DB->set_field('elang_cues', 'title', 'changed while the removal was under way', ['id' => $cue->id]);

        $e = core_upgrade_run::failing($this, self::PREVIOUS);
        $this->assertInstanceOf(\moodle_exception::class, $e);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertStringContainsString('elang_cues', $e->getMessage());
        $this->assertSame(self::PREVIOUS, core_upgrade_run::installed());
        $this->assertSame($left, v1_decommission_fixture::left(), 'nothing dropped');
        $this->assertSame(['elang_check'], v1_decommissioner::progress());
        $this->assertSame('elang_help', v1_decommissioner::intent()->step);

        $DB->set_field('elang_cues', 'title', $cue->title, ['id' => $cue->id]);
        v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
        $this->assertSame([], v1_decommission_fixture::left());
    }

    /**
     * Intents that do not explain the missing structure.
     *
     * @return array
     */
    public static function foreign_intents(): array {
        return [
            'not the next step' => [['step' => 'elang_users']],
            'another approval' => [['digest' => str_repeat('0', 64)]],
            'another structure digest' => [['structure' => str_repeat('1', 64)]],
            'not readable' => ['{"step":'],
        ];
    }

    /**
     * An intent that is not exactly the next step of this approval is
     * ambiguous: the upgrade fails and nothing is dropped, although the
     * missing structure would otherwise be the only difference.
     *
     * @dataProvider foreign_intents
     * @param array|string $tamper Fields to overwrite, or the raw setting
     * @return void
     */
    public function test_an_intent_that_does_not_explain_the_gap_drops_nothing($tamper): void {
        $approval = v1_decommissioner::approve(2);
        $this->crash_after_drop('elang_check');
        $intent = (array) v1_decommissioner::intent();
        $this->assertSame(['step' => 'elang_check', 'digest' => $approval->digest,
            'structure' => $approval->manifest->elang_check], $intent);
        set_config(
            v1_decommissioner::INTENT_CONFIG,
            is_array($tamper) ? json_encode($tamper + $intent) : $tamper,
            'mod_elang'
        );
        $left = v1_decommission_fixture::left();

        $e = core_upgrade_run::failing($this, self::PREVIOUS);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertSame(self::PREVIOUS, core_upgrade_run::installed());
        $this->assertSame($left, v1_decommission_fixture::left(), 'nothing dropped');
        $this->assertSame([], v1_decommissioner::progress());
    }

    /**
     * An intent whose structure is still there: the DROP did not happen, and
     * the run repeats it after the usual check.
     *
     * @return void
     */
    public function test_an_intent_whose_structure_is_still_there_repeats_the_drop(): void {
        $approval = v1_decommissioner::approve(2);
        set_config(v1_decommissioner::INTENT_CONFIG, json_encode(['step' => 'elang_check',
            'digest' => $approval->digest, 'structure' => $approval->manifest->elang_check]), 'mod_elang');
        $this->assertTrue(v1_decommission_journal::in_progress());
        $this->assertFalse(v1_decommissioner::revoke());

        $output = v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertStringContainsString('version 1 legacy data removed', $output);
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertNull(v1_decommissioner::intent());
    }

    /**
     * After a partial removal, a change to what is left fails the upgrade
     * instead of ending in its savepoint: the version stays, so the next run
     * of the same upgrade tries again. Before the first DROP the same change
     * is only reported (v1_decommission_upgrade_test).
     *
     * @return void
     */
    public function test_a_change_after_a_partial_removal_fails_the_upgrade(): void {
        global $DB;

        v1_decommissioner::approve(2);
        v1_decommissioner::$afterstep = function (string $step): void {
            if ($step === 'elang_help') {
                throw new \coding_exception('simulated failure');
            }
        };
        core_upgrade_run::failing($this, self::PREVIOUS);
        v1_decommissioner::$afterstep = null;
        $DB->set_field('elang', 'options', '{"changed":true}', ['id' => $this->elang->id]);

        $e = core_upgrade_run::failing($this, self::PREVIOUS);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertStringContainsString('elang.options', $e->getMessage());
        $this->assertSame(self::PREVIOUS, core_upgrade_run::installed());
        $this->assertSame(['elang_check', 'elang_help'], v1_decommissioner::progress());
        $this->assertCount(3, v1_decommission_fixture::left());
    }

    /**
     * Turn the recorded approval into one recorded by 2026120804: manifest
     * format 1, activities as format 1 hashed them.
     *
     * @return void
     */
    private function as_format1_approval(): void {
        $approval = v1_decommissioner::approval();
        unset($approval->format);
        $approval->manifest->activities = v1_manifest::activities_digest_format1();
        set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode($approval), 'mod_elang');
    }

    /**
     * A removal that 2026120804 began with a format-1 approval, on a site
     * whose sign-off carries no review digest (as 2026120802 took it over):
     * the upgrade to this version carries the approval over, keeps the
     * decision the approval covered, and finishes the removal.
     *
     * @return void
     */
    public function test_a_format1_removal_under_way_is_carried_over_and_finished(): void {
        global $DB;

        v1_decommissioner::approve(2);
        $this->crash_after_drop('elang_check');
        $DB->set_field('elang', 'v1approveddigest', null, ['id' => $this->elang->id]);
        $this->as_format1_approval();

        $output = v1_decommission_fixture::core_upgrade(self::FORMAT1);
        $this->assertStringContainsString(get_string('upgrade_v1approvaladopted', 'mod_elang'), $output);
        $this->assertStringContainsString('version 1 legacy data removed', $output);
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state((int) $this->elang->id));
    }

    /**
     * A format-1 approval under way whose activities changed since is not
     * carried over: the upgrade fails and nothing more is dropped.
     *
     * @return void
     */
    public function test_a_changed_format1_removal_under_way_is_not_carried_over(): void {
        global $DB;

        v1_decommissioner::approve(2);
        $this->crash_after_drop('elang_check');
        $this->as_format1_approval();
        $DB->set_field('elang', 'v1state', v1_lifecycle::STATE_VERIFIED, ['id' => $this->elang->id]);
        $left = v1_decommission_fixture::left();

        $e = core_upgrade_run::failing($this, self::FORMAT1);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertSame($left, v1_decommission_fixture::left());
        $this->assertFalse(property_exists(v1_decommissioner::approval(), 'format'), 'not carried over');
    }
}
