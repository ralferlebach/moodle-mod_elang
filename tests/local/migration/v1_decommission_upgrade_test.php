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
 * The removal of the V1 legacy data through Moodle's real upgrade pipeline
 * (#37): core's upgrade_plugins() runs xmldb_elang_upgrade() from the previous
 * version, exactly as admin/cli/upgrade.php does.
 *
 * Covered: the removal happens inside the newest step before its savepoint;
 * a failure after any DROP leaves the plugin version where it was, and the
 * next run of the same upgrade resumes; an approval recorded after an upgrade
 * is carried out by an upgrade from another installed version, through a
 * different real block; any change to an approved structure, an
 * orphan row added after the approval, or a changed sign-off stops the run
 * before the next DROP (also after a partial removal); V2 data is identical
 * row by row before and after; the schema ends as install.xml declares.
 * The restore afterwards: v1_decommission_restore_test. A crash between a
 * DROP and its progress, and the refusals while a removal is under way:
 * v1_decommission_journal_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_journal
 * @covers     \mod_elang\local\migration\v1_manifest
 * @covers     \xmldb_elang_upgrade
 * @covers     \elang_upgrade_retire_v1_legacy_data
 */
final class v1_decommission_upgrade_test extends \advanced_testcase {
    /** @var int The version before the step that carries out the removal. */
    private const PREVIOUS = 2026122201;

    /** @var int An earlier installed version: its upgrade runs three real blocks, 2026120804, 2026120805 and 2026122300. */
    private const EARLIER = 2026120803;

    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $elang;

    /** @var \stdClass */
    private $student;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        global $CFG;
        // The class names functions of db/upgradelib.php in @covers; db/upgrade.php
        // loads that file only when the upgrade runs, so a test that does not run
        // it needs it defined, whatever ran before (random order under Infection).
        require_once($CFG->dirroot . '/mod/elang/db/upgradelib.php');
        require_once($CFG->dirroot . '/mod/elang/db/upgrade.php');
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
        [$this->course, $this->student, $this->elang] =
            v1_decommission_fixture::migrated_activity_with_learner($this->getDataGenerator());
    }

    protected function tearDown(): void {
        v1_decommissioner::$afterstep = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * The installed version of mod_elang, read from the database.
     *
     * @return int
     */
    private function installed(): int {
        global $DB;

        return (int) $DB->get_field('config_plugins', 'value', ['plugin' => 'mod_elang', 'name' => 'version']);
    }

    /**
     * The version this code declares.
     *
     * @return int
     */
    private function target(): int {
        global $CFG;

        $plugin = new \stdClass();
        require($CFG->dirroot . '/mod/elang/version.php');

        return (int) $plugin->version;
    }

    /**
     * Schema diff of every table install.xml declares.
     *
     * @return array
     */
    private function schema_diff(): array {
        global $CFG, $DB;

        $file = new \xmldb_file($CFG->dirroot . '/mod/elang/db/install.xml');
        $file->loadXMLStructure();
        $tables = array_map(fn($t) => $t->getName(), $file->getStructure()->getTables());
        $diff = $DB->get_manager()->check_database_schema($file->getStructure());

        return array_intersect_key($diff, array_flip($tables));
    }

    /**
     * Without an approval the upgrade keeps everything; an approval recorded
     * afterwards is carried out by the next upgrade, inside its step, and the
     * schema ends exactly as install.xml declares.
     *
     * Two real installed versions, two real paths through upgrade_plugins():
     * a site at 2026120803 runs the blocks 2026120804, 2026120805 and
     * 2026122300 without an approval and keeps its data; after the approval,
     * a site at 2026122201 (the version that ran the removal before this
     * build) runs only the block 2026122300, which carries it out — the
     * removal moved from one release's block to the next one's. The plugin code on disk
     * is one release, so the installed version is set as it would be on such
     * a site; no block is run twice under the same number. Later releases get
     * the same guarantee from the contract in tests/upgrade_test.php: their
     * newest block calls the removal before its savepoint.
     *
     * @return void
     */
    public function test_a_later_approval_is_carried_out_by_the_next_core_upgrade(): void {
        global $DB;

        $before = v1_decommission_fixture::v2_snapshot();
        $output = v1_decommission_fixture::core_upgrade(self::EARLIER);
        $this->assertSame($this->target(), $this->installed());
        $this->assertCount(5, v1_decommission_fixture::left(), 'no approval: nothing removed');
        $this->assertStringNotContainsString('version 1 legacy data removed', $output);

        $sink = $this->redirectEvents();
        $approval = v1_decommissioner::approve(2);
        $this->assertInstanceOf(\mod_elang\event\v1_decommission_approved::class, $sink->get_events()[0]);
        $sink->close();
        $this->assertCount(5, v1_decommission_fixture::left(), 'approving removes nothing');
        $this->assertSame(array_merge(['activities'], v1_decommissioner::STEPS), array_keys((array) $approval->manifest));
        $this->assertSame(v1_manifest::FORMAT, $approval->format);

        // A site that had installed the previous version: only its next block runs.
        $output = v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertStringContainsString('version 1 legacy data removed', $output);
        $this->assertSame($this->target(), $this->installed());
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame($before, v1_decommission_fixture::v2_snapshot(), 'every V2 row unchanged');
        $this->assertNull(v1_decommissioner::approval());
        $this->assertSame([], v1_decommissioner::progress());
        $this->assertNull(v1_decommissioner::intent());
        $this->assertTrue(v1_lifecycle::removal_started());
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state((int) $this->elang->id), 'the audit state stays');
        $this->assertSame(2, (int) $DB->get_field('elang', 'migrationapproveduserid', ['id' => $this->elang->id]));
        $this->assertSame([], $this->schema_diff());

        // Upgrading again: nothing left to do.
        v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame($before, v1_decommission_fixture::v2_snapshot());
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
     * A failure after any DROP: the upgrade fails, the plugin version stays,
     * the steps done are recorded, the approval cannot be withdrawn any more,
     * and running the same upgrade again finishes the removal.
     *
     * @dataProvider steps
     * @param int $failafter Index of the step after which the upgrade fails
     * @return void
     */
    public function test_a_failed_step_keeps_the_version_and_the_same_upgrade_resumes(int $failafter): void {
        $before = v1_decommission_fixture::v2_snapshot();
        v1_decommissioner::approve(2);
        $failstep = v1_decommissioner::STEPS[$failafter];
        v1_decommissioner::$afterstep = function (string $step) use ($failstep): void {
            if ($step === $failstep) {
                throw new \coding_exception("simulated failure after $step");
            }
        };
        try {
            v1_decommission_fixture::core_upgrade(self::PREVIOUS);
            $this->fail('the upgrade did not fail');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString("simulated failure after $failstep", $e->getMessage());
        }
        $this->assertSame(self::PREVIOUS, $this->installed(), 'no savepoint after a failed step');
        $done = array_slice(v1_decommissioner::STEPS, 0, $failafter + 1);
        $this->assertSame($done, v1_decommissioner::progress());
        $this->assertSame(array_values(array_diff(v1_decommissioner::STEPS, $done)), array_values(array_intersect(
            v1_decommissioner::STEPS,
            v1_decommission_fixture::left()
        )));
        $this->assertNotNull(v1_decommissioner::approval());
        $this->assertFalse(v1_decommissioner::revoke(), 'a started removal cannot be withdrawn');
        $this->assertSame($before, v1_decommission_fixture::v2_snapshot());

        v1_decommissioner::$afterstep = null;
        v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertSame($this->target(), $this->installed());
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame($before, v1_decommission_fixture::v2_snapshot());
        $this->assertSame([], $this->schema_diff());
    }

    /**
     * Changes after the approval that the approval does not cover.
     *
     * @return array
     */
    public static function changes(): array {
        return [
            'a help row edited' => ['elang_help', 'update'],
            'a check row added for an activity that no longer exists' => ['elang_check', 'orphan'],
            'a learner row deleted' => ['elang_users', 'delete'],
            'a cue edited' => ['elang_cues', 'update'],
            'options of the activity edited' => ['elang.options', 'update'],
        ];
    }

    /**
     * Apply one change.
     *
     * @param string $structure The structure
     * @param string $kind update, orphan or delete
     * @return void
     */
    private function change(string $structure, string $kind): void {
        global $DB;

        if ($structure === 'elang.options') {
            $DB->set_field('elang', 'options', '{"changed":true}', ['id' => $this->elang->id]);
            return;
        }
        $row = $DB->get_records($structure, ['id_elang' => $this->elang->id], 'id ASC', '*', 0, 1);
        $row = reset($row);
        if ($kind === 'update') {
            $field = $structure === 'elang_cues' ? 'title' : 'info';
            $DB->set_field($structure, $field, 'changed after the approval', ['id' => $row->id]);
        } else if ($kind === 'delete') {
            $DB->delete_records($structure, ['id' => $row->id]);
        } else {
            $row->id = (int) $DB->get_field_sql("SELECT MAX(id) FROM {{$structure}}") + 1000;
            $row->id_elang = 999999;
            // The fixture's own insert: V1 named a column "user".
            v1_legacy_schema::insert_row($structure, $row);
        }
    }

    /**
     * Any change to an approved structure stops the run before the first
     * DROP; nothing is removed, the approval stays and the upgrade itself
     * completes.
     *
     * @dataProvider changes
     * @param string $structure The structure changed
     * @param string $kind How
     * @return void
     */
    public function test_a_change_after_the_approval_stops_the_removal(string $structure, string $kind): void {
        v1_decommissioner::approve(2);
        $this->change($structure, $kind);
        $this->assertFalse(v1_decommissioner::status()->approvalcurrent);

        $output = v1_decommission_fixture::core_upgrade(self::PREVIOUS);
        $this->assertMatchesRegularExpression('/not carried out/', $output);
        $this->assertSame($this->target(), $this->installed());
        $this->assertCount(5, v1_decommission_fixture::left(), 'nothing removed');
        $this->assertNotNull(v1_decommissioner::approval());
        $this->assertSame([], v1_decommissioner::progress());
    }

    /**
     * After a partial removal, a change to any structure that is left stops
     * the resumed run before its next DROP: what was approved and is still
     * there stays protected.
     *
     * @return void
     */
    public function test_a_change_after_a_partial_removal_stops_the_resumed_run(): void {
        global $DB;

        v1_decommissioner::approve(2);
        v1_decommissioner::$afterstep = function (string $step): void {
            if ($step === 'elang_help') {
                throw new \coding_exception('simulated failure');
            }
        };
        try {
            v1_decommission_fixture::core_upgrade(self::PREVIOUS);
            $this->fail('the upgrade did not fail');
        } catch (\coding_exception $e) {
            $this->assertSame(self::PREVIOUS, $this->installed());
        }
        v1_decommissioner::$afterstep = null;
        $cue = $DB->get_records('elang_cues', ['id_elang' => $this->elang->id], 'id ASC', 'id', 0, 1);
        $DB->set_field('elang_cues', 'title', 'changed after a partial removal', ['id' => reset($cue)->id]);

        $result = v1_decommissioner::run_from_upgrade();
        $this->assertSame('stale', $result->reason);
        $this->assertSame(['elang_cues'], $result->changed);
        $this->assertSame([], $result->dropped);
        $this->assertSame(['elang_check', 'elang_help'], v1_decommissioner::progress());
        $this->assertEqualsCanonicalizing(['elang_cues', 'elang_users', 'elang.options'], v1_decommission_fixture::left());
    }

    /**
     * A sign-off that no longer covers its source blocks the removal — the
     * run stops before any DROP — and a new approval of the removal until a
     * re-verification has moved the activity back to review.
     *
     * @return void
     */
    public function test_a_changed_sign_off_blocks_and_stops_the_removal(): void {
        global $DB;

        v1_decommissioner::approve(2);
        $user = $DB->get_records('elang_users', ['id_elang' => $this->elang->id], 'id ASC', 'id', 0, 1);
        $DB->set_field('elang_users', 'json', '{"changed":true}', ['id' => reset($user)->id]);
        $this->assertSame([(int) $this->elang->id], v1_decommission_blockers::stale_signoff_ids());
        $this->assertStringContainsString((string) $this->elang->id, implode(' ', v1_decommission_blockers::all()));
        $this->assertSame('blocked', v1_decommissioner::run_from_upgrade()->reason);
        $this->assertSame(['elang_users'], v1_manifest::differences(v1_decommissioner::approval()));

        v1_decommissioner::revoke();
        try {
            v1_decommissioner::approve(2);
            $this->fail('approved although a sign-off is stale');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1decommissionblocked', $e->errorcode);
        }
        v1_signoff::record_verification((int) $this->elang->id);
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, v1_lifecycle::state((int) $this->elang->id));
        $this->assertCount(5, v1_decommission_fixture::left());
    }
}
