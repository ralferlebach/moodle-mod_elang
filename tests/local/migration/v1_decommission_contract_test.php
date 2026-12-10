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
 * The contracts of the V1 removal's journal, manifest and blockers that the
 * Infection run of 2026120805 found unchecked (#37 AK2–AK4, #49 AK4): how the
 * journal is read and finished, when the removal counts as completed, what a
 * stale intent reports, how many unreviewed sign-offs a blocker names, that
 * carrying a format-1 approval over neither waits for the lifecycle lock
 * when there is nothing to carry over nor rewrites an approval another
 * process changed, that an approval without format never matches, and that
 * a legacy table the digest cannot read stops the run with the read error.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_journal
 * @covers     \mod_elang\local\migration\v1_decommission_blockers
 * @covers     \mod_elang\local\migration\v1_manifest
 */
final class v1_decommission_contract_test extends \advanced_testcase {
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
        global $CFG;

        v1_lifecycle::$onlock = null;
        unset($CFG->lock_factory);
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
     * Store an approval as it is.
     *
     * @param \stdClass $approval The approval
     * @return void
     */
    private function store(\stdClass $approval): void {
        set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode($approval), 'mod_elang');
    }

    /**
     * The progress is read as a list of known steps in step order, whatever
     * the stored value holds.
     *
     * @return void
     */
    public function test_the_progress_is_read_in_step_order_without_unknown_steps(): void {
        $this->progress(['elang_help', 'not a step', 'elang_check']);
        $this->assertSame(['elang_check', 'elang_help'], v1_decommission_journal::progress());

        $this->progress(['elang_help']);
        $this->assertSame(['elang_help'], v1_decommission_journal::progress());
    }

    /**
     * Settings of the same name in another plugin are not the journal.
     *
     * @return void
     */
    public function test_the_journal_reads_only_its_own_plugin_settings(): void {
        set_config(v1_decommissioner::INTENT_CONFIG, '{"step":"elang_check"}', 'local_elangjournaltest');
        set_config(v1_decommissioner::PROGRESS_CONFIG, '["elang_check"]', 'local_elangjournaltest');

        $this->assertNull(v1_decommission_journal::intent());
        $this->assertSame([], v1_decommission_journal::progress());
        $this->assertFalse(v1_decommission_journal::in_progress());
    }

    /**
     * Finishing records the end and clears approval, progress and intent in
     * one committed transaction.
     *
     * @return void
     */
    public function test_finishing_commits_the_end_and_clears_the_whole_journal(): void {
        global $DB;

        v1_decommissioner::approve(2);
        $this->progress(v1_decommissioner::STEPS);
        set_config(v1_decommissioner::INTENT_CONFIG, '{"step":"elang.options"}', 'mod_elang');

        v1_decommission_journal::finish();
        $this->assertFalse($DB->is_transaction_started(), 'committed');
        $this->assertNotEmpty(v1_decommission_journal::config(v1_decommissioner::DONE_CONFIG));
        $this->assertNull(v1_decommissioner::approval());
        $this->assertSame([], v1_decommission_journal::progress());
        $this->assertNull(v1_decommission_journal::intent());
    }

    /**
     * The removal counts as completed only with its end recorded and no
     * legacy structure left.
     *
     * @return void
     */
    public function test_completed_needs_the_recorded_end_and_no_legacy_structure(): void {
        $this->assertFalse(v1_decommission_journal::completed(), 'neither');

        set_config(v1_decommissioner::DONE_CONFIG, time(), 'mod_elang');
        $this->assertFalse(v1_decommission_journal::completed(), 'legacy structures left');

        \mod_elang\fixtures\v1_legacy_schema::drop_tables();
        v1_decommission_fixture::drop_options();
        unset_config(v1_decommissioner::DONE_CONFIG, 'mod_elang');
        $this->assertFalse(v1_decommission_journal::completed(), 'end not recorded');

        set_config(v1_decommissioner::DONE_CONFIG, time(), 'mod_elang');
        $this->assertTrue(v1_decommission_journal::completed());
    }

    /**
     * An intent whose structure is gone, together with another change, is
     * reported with both: the step first, then what else differs.
     *
     * @return void
     */
    public function test_a_gone_structure_with_another_change_reports_both(): void {
        global $DB;

        $approval = v1_decommissioner::approve(2);
        $intent = (object) ['step' => 'elang_check', 'digest' => $approval->digest,
            'structure' => $approval->manifest->elang_check];
        $DB->get_manager()->drop_table(new \xmldb_table('elang_check'));
        $cue = $DB->get_records('elang_cues', ['id_elang' => $this->elang->id], 'id ASC', 'id', 0, 1);
        $DB->set_field('elang_cues', 'title', 'changed', ['id' => reset($cue)->id]);
        $result = (object) ['changed' => [], 'dropped' => []];

        $this->assertNull(v1_decommission_journal::resolve($approval, $intent, [], $result));
        $this->assertSame(['elang_check', 'elang_cues'], $result->changed);
        $this->assertSame([], $result->dropped);
    }

    /**
     * The unreviewed sign-off blocker names its total and the first twenty
     * activities in id order, then an ellipsis.
     *
     * @return void
     */
    public function test_the_unreviewed_sign_off_blocker_names_the_first_twenty(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $ids = [];
        for ($i = 0; $i < 21; $i++) {
            $id = (int) $this->getDataGenerator()->create_module('elang', ['course' => $course->id])->id;
            $DB->update_record('elang', (object) ['id' => $id, 'v1state' => v1_lifecycle::STATE_APPROVED,
                'v1approveddigest' => null]);
            $ids[] = $id;
        }
        sort($ids);
        $listsep = get_string('listsep', 'langconfig') . ' ';
        $expected = get_string('decommission_blocker_unreviewedsignoff', 'mod_elang', (object) [
            'count' => 21,
            'examples' => implode($listsep, array_slice($ids, 0, 20)) . $listsep . '…',
        ]);

        $this->assertSame($ids, v1_decommission_blockers::unreviewed_signoff_ids());
        $this->assertContains($expected, v1_decommission_blockers::all());
    }

    /**
     * Hold the lifecycle lock as another process would, with a lock factory
     * that does not hand the same lock to this process twice. Database rows,
     * not files: flock() is not reliable under every PHP stream wrapper (a
     * mutation tool's include interceptor replaces the file wrapper).
     *
     * @return \core\lock\lock
     */
    private function hold_lifecycle_lock(): \core\lock\lock {
        global $CFG;

        $CFG->lock_factory = '\core\lock\db_record_lock_factory';
        $lock = \core\lock\lock_config::get_lock_factory('mod_elang')->get_lock('v1_lifecycle', 0);
        $this->assertInstanceOf(\core\lock\lock::class, $lock);

        return $lock;
    }

    /**
     * With nothing to carry over, carrying a format-1 approval over answers
     * at once and does not wait for the lifecycle lock another process holds
     * (the upgrade would otherwise fail as busy): no approval while steps are
     * recorded, an approval of the current format under way, a format-1
     * approval of a removal not begun.
     *
     * @return void
     */
    public function test_nothing_to_carry_over_does_not_wait_for_the_lock(): void {
        $this->progress(['elang_check']);
        $lock = $this->hold_lifecycle_lock();
        try {
            $this->assertNull(v1_decommissioner::approval());
            $this->assertFalse(v1_decommissioner::adopt_format1_approval(), 'no approval');
        } finally {
            $lock->release();
        }

        unset_config(v1_decommissioner::PROGRESS_CONFIG, 'mod_elang');
        $approval = v1_decommissioner::approve(2);
        $this->progress(['elang_check']);
        $lock = $this->hold_lifecycle_lock();
        try {
            $this->assertFalse(v1_decommissioner::adopt_format1_approval(), 'current format');
            unset_config(v1_decommissioner::PROGRESS_CONFIG, 'mod_elang');
            unset($approval->format);
            $approval->manifest->activities = v1_manifest::activities_digest_format1();
            $this->store($approval);
            $this->assertFalse(v1_decommissioner::adopt_format1_approval(), 'not begun');
        } finally {
            $lock->release();
        }
        $this->assertFalse(property_exists(v1_decommissioner::approval(), 'format'), 'left as it was');
    }

    /**
     * An approval another process set to the current format while this one
     * waited for the lock is not rewritten, even if its activities entry is
     * still the format-1 digest.
     *
     * @return void
     */
    public function test_an_approval_set_to_the_current_format_meanwhile_is_not_rewritten(): void {
        v1_decommissioner::approve(2);
        $this->progress(['elang_check']);
        $approval = v1_decommissioner::approval();
        unset($approval->format);
        $approval->manifest->activities = v1_manifest::activities_digest_format1();
        $this->store($approval);
        $changed = clone $approval;
        $changed->format = v1_manifest::FORMAT;
        $done = false;
        v1_lifecycle::$onlock = function (bool $held) use ($changed, &$done): void {
            if ($held && !$done) {
                $done = true;
                $this->store($changed);
            }
        };

        $this->assertFalse(v1_decommissioner::adopt_format1_approval());
        $this->assertTrue($done);
        $this->assertEquals($changed, v1_decommissioner::approval());
    }

    /**
     * An approval without a format is one of format 1: its activities never
     * match the current ones, even with a digest of the current form.
     *
     * @return void
     */
    public function test_an_approval_without_format_never_matches_the_activities(): void {
        $approval = v1_decommissioner::approve(2);
        $this->assertSame([], v1_manifest::differences($approval));

        unset($approval->format);
        $this->assertSame(v1_manifest::activities_digest(), $approval->manifest->activities);
        $this->assertSame(['activities'], v1_manifest::differences($approval));
    }

    /**
     * A legacy table the digest cannot read (here one without an id column)
     * stops with the database error. It is not taken for a changed
     * structure, which only data without canonical form is.
     *
     * @return void
     */
    public function test_a_legacy_table_the_digest_cannot_read_stops_with_the_error(): void {
        global $DB;

        $approval = v1_decommissioner::approve(2);
        $dbman = $DB->get_manager();
        $dbman->drop_table(new \xmldb_table('elang_check'));
        $table = new \xmldb_table('elang_check');
        $table->add_field('code', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL);
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['code']);
        $dbman->create_table($table);

        $this->expectException(\dml_read_exception::class);
        v1_manifest::differences($approval, 'elang_check');
    }
}
