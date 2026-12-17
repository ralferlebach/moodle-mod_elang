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
 * The two remaining special cases of a removal under way (#37 AK3/AK4), through
 * Moodle's real upgrade pipeline:
 *
 * - a format-1 approval (2026120804) whose format-1 digest is unchanged while
 *   the migrated version is not — edited behind the plugin's back, with or
 *   without its stored content hash — or can no longer be checked because
 *   elang_cues is gone, is not carried over: the upgrade fails, nothing more
 *   is dropped, and only a proven state (or the backup) lets it go on;
 * - a structure already dropped that is back (partial restore, re-created
 *   by hand) stops the run before the next DROP and before the removal is
 *   recorded as done; it is never dropped automatically.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_manifest
 * @covers     \mod_elang\local\migration\v1_verifier
 * @covers     \xmldb_elang_upgrade
 * @covers     \elang_upgrade_retire_v1_legacy_data
 * @covers     \elang_upgrade_adopt_v1_approval
 */
final class v1_decommission_residual_test extends \advanced_testcase {
    /** @var int The version that recorded format-1 approvals and began their removal. */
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
     * verified and signed off; its removal approved.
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
        v1_decommissioner::approve(2);
    }

    protected function tearDown(): void {
        v1_decommissioner::$afterstep = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Let the upgrade stop right after the given step has been recorded.
     *
     * @param string $failstep The step
     * @return void
     */
    private function stop_after(string $failstep): void {
        v1_decommissioner::$afterstep = function (string $step) use ($failstep): void {
            if ($step === $failstep) {
                throw new \coding_exception("simulated failure after $step");
            }
        };
        $e = core_upgrade_run::failing($this, self::FORMAT1);
        v1_decommissioner::$afterstep = null;
        $this->assertStringContainsString("simulated failure after $failstep", $e->getMessage());
    }

    /**
     * Turn the recorded approval into one 2026120804 recorded: manifest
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
     * One cue of the migrated version.
     *
     * @return \stdClass
     */
    private function migrated_cue(): \stdClass {
        global $DB;

        $versionid = (int) $DB->get_field('elang', 'v1versionid', ['id' => $this->elang->id]);
        $cues = $DB->get_records('elang_cue', ['versionid' => $versionid], 'id ASC', '*', 0, 1);

        return reset($cues);
    }

    /**
     * Change the migrated version behind the plugin's back.
     *
     * @param string $edit transcript, transcript+hash or media
     * @return callable Puts it back as migrated
     */
    private function edit_migrated_version(string $edit): callable {
        global $DB;

        $cue = $this->migrated_cue();
        $version = $DB->get_record('elang_version', ['id' => $cue->versionid]);
        if ($edit === 'media') {
            // Media are hashed but not compared with V1: only the hash can see this.
            $DB->set_field('elang_version', 'mediaurl', 'https://example.org/other.mp4', ['id' => $version->id]);
        } else {
            $DB->set_field('elang_cue', 'transcript', $cue->transcript . ' (edited)', ['id' => $cue->id]);
        }
        if ($edit === 'transcript+hash') {
            $DB->set_field(
                'elang_version',
                'contenthash',
                (new \mod_elang\local\domain\version_manager())->compute_content_hash((int) $version->id),
                ['id' => $version->id]
            );
        }

        return function () use ($DB, $cue, $version): void {
            $DB->set_field('elang_cue', 'transcript', $cue->transcript, ['id' => $cue->id]);
            $DB->update_record('elang_version', $version);
        };
    }

    /**
     * The ways a migrated version can be edited behind the plugin's back.
     *
     * @return array
     */
    public static function edits(): array {
        return [
            'content changed, stored content hash left' => ['transcript'],
            'content and stored content hash changed' => ['transcript+hash'],
            'media changed, stored content hash left' => ['media'],
        ];
    }

    /**
     * A format-1 approval under way, the format-1 digest unchanged, the
     * migrated version edited: not carried over, the upgrade fails, nothing
     * more is dropped, the approval stays format 1. Back in the proven state,
     * the next upgrade carries it over and finishes.
     *
     * @dataProvider edits
     * @param string $edit What was edited
     * @return void
     */
    public function test_a_format1_removal_with_an_edited_version_is_not_carried_over(string $edit): void {
        $this->stop_after('elang_check');
        $this->as_format1_approval();
        $before = v1_manifest::activities_digest_format1();
        $restore = $this->edit_migrated_version($edit);
        $this->assertSame($before, v1_manifest::activities_digest_format1(), 'format 1 cannot see the edit');
        $this->assertFalse(v1_manifest::format1_migrations_proven());
        $left = v1_decommission_fixture::left();

        $e = core_upgrade_run::failing($this, self::FORMAT1);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertStringContainsString('activities', $e->getMessage());
        $this->assertSame($left, v1_decommission_fixture::left(), 'nothing more dropped');
        $this->assertSame(['elang_check'], v1_decommissioner::progress());
        $this->assertFalse(property_exists(v1_decommissioner::approval(), 'format'), 'not carried over');
        $this->assertLessThan(core_upgrade_run::target(), core_upgrade_run::installed(), 'no final savepoint');

        // Recovery: the version back as migrated (here by hand, on a site by
        // the backup); the next upgrade, from where the site stands, proves
        // it and goes on.
        $restore();
        $this->assertTrue(v1_manifest::format1_migrations_proven());
        $output = v1_decommission_fixture::core_upgrade(core_upgrade_run::installed());
        $this->assertStringContainsString(get_string('upgrade_v1approvaladopted', 'mod_elang'), $output);
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
    }

    /**
     * A format-1 approval under way whose activity has no V1 cue left while
     * the table is still there: nothing to verify against, not carried over,
     * and the run stops as stale (not with the verifier's error).
     *
     * @return void
     */
    public function test_a_format1_removal_whose_activity_lost_its_cues_is_not_carried_over(): void {
        global $DB;

        $this->stop_after('elang_check');
        $this->as_format1_approval();
        $DB->delete_records('elang_cues', ['id_elang' => $this->elang->id]);
        $left = v1_decommission_fixture::left();

        $e = core_upgrade_run::failing($this, self::FORMAT1);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertSame($left, v1_decommission_fixture::left());
        $this->assertFalse(property_exists(v1_decommissioner::approval(), 'format'));
    }

    /**
     * A format-1 approval under way after elang_cues was dropped: nothing is
     * left to prove the migrated versions against, even unchanged. Not
     * carried over, the upgrade fails on every attempt, elang.options stays.
     *
     * @return void
     */
    public function test_a_format1_removal_without_the_v1_cues_is_not_carried_over(): void {
        $this->stop_after('elang_cues');
        $this->as_format1_approval();
        $this->assertSame(['elang.options'], v1_decommission_fixture::left());

        foreach ([self::FORMAT1, 2026120805] as $from) {
            $e = core_upgrade_run::failing($this, $from);
            $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode, "from $from");
            $this->assertSame(['elang.options'], v1_decommission_fixture::left(), "from $from");
            $this->assertFalse(property_exists(v1_decommissioner::approval(), 'format'), "from $from");
        }
    }

    /**
     * Create a legacy table again, as a partial restore would.
     *
     * @param string $name The table
     * @return void
     */
    private function recreate(string $name): void {
        global $DB;

        $table = new \xmldb_table($name);
        $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE);
        $table->add_field('id_elang', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
        $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
        $DB->get_manager()->create_table($table);
    }

    /**
     * A structure dropped earlier in the run is back: the run stops before
     * the next DROP, fails the upgrade and leaves the structure alone.
     *
     * @return void
     */
    public function test_a_dropped_structure_that_is_back_stops_the_run(): void {
        $this->stop_after('elang_help');
        $this->recreate('elang_check');
        $left = v1_decommission_fixture::left();
        $this->assertContains('elang_check', $left);

        $e = core_upgrade_run::failing($this, self::FORMAT1);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertStringContainsString('elang_check', $e->getMessage());
        $this->assertSame($left, v1_decommission_fixture::left(), 'not dropped, nothing else dropped');
        $this->assertSame(['elang_check', 'elang_help'], v1_decommissioner::progress());
        $this->assertLessThan(core_upgrade_run::target(), core_upgrade_run::installed(), 'no final savepoint');
    }

    /**
     * Every step recorded, the run not yet finished, a structure back: the
     * removal is not recorded as done and the upgrade does not reach its
     * savepoint until the structure is gone again (by the administrator,
     * never by the run).
     *
     * @return void
     */
    public function test_the_removal_is_not_done_while_a_structure_is_back(): void {
        global $DB;

        $this->stop_after('elang.options');
        $this->assertSame(v1_decommissioner::STEPS, v1_decommissioner::progress());
        $this->recreate('elang_help');
        $this->recreate('elang_users');
        $this->assertSame(['elang_help', 'elang_users'], v1_manifest::structures_back(), 'a list, in step order');
        $DB->get_manager()->drop_table(new \xmldb_table('elang_users'));

        $e = core_upgrade_run::failing($this, self::FORMAT1);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertStringContainsString('elang_help', $e->getMessage());
        $this->assertSame(['elang_help'], v1_decommission_fixture::left(), 'left alone');
        $this->assertFalse(v1_decommission_journal::completed());
        $this->assertFalse(get_config('mod_elang', v1_decommissioner::DONE_CONFIG));
        $this->assertLessThan(core_upgrade_run::target(), core_upgrade_run::installed(), 'no final savepoint');

        $DB->get_manager()->drop_table(new \xmldb_table('elang_help'));
        $this->assertSame([], v1_manifest::structures_back());
        $output = v1_decommission_fixture::core_upgrade(core_upgrade_run::installed());
        $this->assertStringContainsString('version 1 legacy data removed', $output);
        $this->assertTrue(v1_decommission_journal::completed());
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
    }

    /**
     * A structure that comes back while the run is under way — here created
     * behind the database layer's cached table list, as another process would
     * — is seen by the final check: the run reads the schema afresh before it
     * records itself as done.
     *
     * @return void
     */
    public function test_a_structure_back_during_the_run_is_seen_before_it_is_done(): void {
        global $DB;

        v1_decommissioner::$afterstep = function (string $step) use ($DB): void {
            if ($step !== 'elang.options') {
                return;
            }
            // Warm the cached table list, then create the table without telling it.
            $this->assertSame([], v1_manifest::structures_back());
            $DB->execute('CREATE TABLE {elang_help} (id BIGINT NOT NULL)');
        };
        $e = core_upgrade_run::failing($this, self::FORMAT1);
        v1_decommissioner::$afterstep = null;
        $DB->reset_caches();
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertStringContainsString('elang_help', $e->getMessage());
        $this->assertFalse(v1_decommission_journal::completed());
        $this->assertSame(['elang_help'], v1_decommission_fixture::left());
    }
}
