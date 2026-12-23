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
 * - a format-1 approval (2026120804) of a removal under way is never carried
 *   over, unchanged or with the migrated version edited behind the plugin's
 *   back (cue time, hint, transcript, media; content hash brought up to
 *   date): the upgrade fails on every attempt, nothing more is dropped, no
 *   savepoint; the way back is the backup from before the removal began;
 * - a structure already dropped that is back (partial restore, re-created
 *   by hand) stops the run before the next DROP and before the removal is
 *   recorded as done; it is never dropped automatically.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_manifest
 * @covers     \xmldb_elang_upgrade
 * @covers     \elang_upgrade_retire_v1_legacy_data
 * @covers     \elang_upgrade_review_v1_signoffs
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
     * Change the migrated version behind the plugin's back, the stored
     * content hash updated to match (so a consistency check sees nothing).
     *
     * @param string $edit cue time, hint, transcript or media
     * @return void
     */
    private function edit_migrated_version(string $edit): void {
        global $DB;

        $cue = $this->migrated_cue();
        $versionid = (int) $cue->versionid;
        if ($edit === 'cue time') {
            // Not compared by the V1 verifier.
            $DB->set_field('elang_cue', 'endtime', (int) $cue->endtime + 1000, ['id' => $cue->id]);
        } else if ($edit === 'hint') {
            // Hint values are not compared by the V1 verifier either.
            $gapid = (int) $DB->get_field_sql(
                'SELECT MIN(g.id) FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid WHERE c.versionid = ?',
                [$versionid]
            );
            $DB->insert_record('elang_gaphint', (object) ['gapid' => $gapid, 'level' => 9, 'hinttype' => 'text',
                'hinttext' => 'added later', 'penalty' => 50, 'timecreated' => time()]);
        } else if ($edit === 'transcript') {
            $DB->set_field('elang_cue', 'transcript', $cue->transcript . ' (edited)', ['id' => $cue->id]);
        } else {
            $DB->set_field('elang_version', 'mediaurl', 'https://example.org/other.mp4', ['id' => $versionid]);
        }
        $DB->set_field(
            'elang_version',
            'contenthash',
            (new \mod_elang\local\domain\version_manager())->compute_content_hash($versionid),
            ['id' => $versionid]
        );
    }

    /**
     * A format-1 approval under way: unchanged, or the migrated version
     * edited behind the plugin's back with its content hash brought up to
     * date.
     *
     * @return array
     */
    public static function format1_states(): array {
        return [
            'unchanged' => [null],
            'cue time edited, hash updated' => ['cue time'],
            'hint added, hash updated' => ['hint'],
            'transcript edited, hash updated' => ['transcript'],
            'media edited, hash updated' => ['media'],
        ];
    }

    /**
     * A format-1 approval of a removal under way is never carried over —
     * whatever the migrated version looks like now, since format 1 bound
     * neither the version nor its media and settings, and the V1 sources
     * left after a partial removal cannot prove them. The upgrade fails on
     * every attempt, drops nothing more, keeps the approval and the journal
     * as they were and reaches no savepoint: the database backup from before
     * the upgrade that began the removal is the way back (see
     * test_the_backup_from_before_the_removal_is_the_way_back).
     *
     * @dataProvider format1_states
     * @param string|null $edit What was edited, if anything
     * @return void
     */
    public function test_a_format1_removal_under_way_stops_on_every_attempt(?string $edit): void {
        $this->stop_after('elang_check');
        $approval = v1_decommission_fixture::as_format1_approval();
        if ($edit !== null) {
            $this->edit_migrated_version($edit);
            $format1 = v1_decommission_fixture::format1_activities_digest();
            $this->assertSame($approval->manifest->activities, $format1, 'format 1 cannot see the edit');
        }
        $left = v1_decommission_fixture::left();

        foreach ([self::FORMAT1, 2026121700, 2026121701, 2026121702, 2026121703, 2026122100, 2026122200, 2026122201] as $from) {
            $e = core_upgrade_run::failing($this, $from);
            $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode, "from $from");
            $this->assertStringContainsString('activities', $e->getMessage(), "from $from");
            $this->assertSame($left, v1_decommission_fixture::left(), "nothing more dropped, from $from");
            $this->assertSame(['elang_check'], v1_decommissioner::progress(), "from $from");
            $this->assertEquals($approval, v1_decommissioner::approval(), "approval left as it was, from $from");
            $this->assertLessThan(core_upgrade_run::target(), core_upgrade_run::installed(), "no savepoint, from $from");
        }
    }

    /**
     * A format-1 removal under way that 2026121700 had already carried over
     * (activities rewritten, format 2, the format-1 decision digest kept):
     * the stored manifest is no longer what the recorded digest decided, so
     * every upgrade stops with "approval" — nothing more dropped, the
     * approval left exactly as it is (its digest is not recomputed), no
     * savepoint. The activities themselves match, so only the binding tells.
     *
     * @return void
     */
    public function test_an_approval_rewritten_by_2026121700_stops_every_upgrade(): void {
        $this->stop_after('elang_check');
        $approval = v1_decommission_fixture::as_rewritten_by_2026121700();
        $this->assertSame(v1_manifest::FORMAT, $approval->format);
        $this->assertSame(v1_manifest::activities_digest(), $approval->manifest->activities, 'activities match');
        $this->assertFalse(v1_manifest::approval_bound($approval));
        $this->assertSame(['approval'], v1_manifest::differences($approval));
        $left = v1_decommission_fixture::left();

        foreach ([2026121700, 2026121701, 2026121702, 2026121703, 2026122100, 2026122200, 2026122201] as $from) {
            $e = core_upgrade_run::failing($this, $from);
            $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode, "from $from");
            $this->assertStringContainsString('approval', $e->getMessage(), "from $from");
            $this->assertSame($left, v1_decommission_fixture::left(), "nothing more dropped, from $from");
            $this->assertSame(['elang_check'], v1_decommissioner::progress(), "from $from");
            $this->assertEquals($approval, v1_decommissioner::approval(), "digest not rewritten, from $from");
            $this->assertLessThan(core_upgrade_run::target(), core_upgrade_run::installed(), "no savepoint, from $from");
        }
    }

    /**
     * Positive control: a genuine current approval of a removal interrupted
     * after the first step is bound by its digest and the next upgrade
     * resumes and finishes it.
     *
     * @return void
     */
    public function test_a_genuine_approval_under_way_still_resumes(): void {
        $this->stop_after('elang_check');
        $approval = v1_decommissioner::approval();
        $this->assertTrue(v1_manifest::approval_bound($approval));
        $this->assertSame([], v1_manifest::differences($approval));

        $output = v1_decommission_fixture::core_upgrade(2026121701);
        $this->assertStringContainsString('version 1 legacy data removed', $output);
        $this->assertSame([], v1_decommission_fixture::left());
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());
    }

    /**
     * The same after elang_cues is gone too: only elang.options is left, and
     * it stays.
     *
     * @return void
     */
    public function test_a_format1_removal_without_the_v1_cues_stops_too(): void {
        $this->stop_after('elang_cues');
        v1_decommission_fixture::as_format1_approval();
        $this->assertSame(['elang.options'], v1_decommission_fixture::left());

        $e = core_upgrade_run::failing($this, self::FORMAT1);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertSame(['elang.options'], v1_decommission_fixture::left());
    }

    /**
     * The way back: the database as the backup from before the upgrade that
     * began the removal has it — every legacy structure there, the removal
     * not begun, the format-1 approval stored. The upgrade then completes
     * without dropping anything and reports the approval as no longer
     * matching; after a new approval (current format, binding the migrated
     * versions) the next upgrade carries the removal out.
     *
     * @return void
     */
    public function test_the_backup_from_before_the_removal_is_the_way_back(): void {
        v1_decommission_fixture::as_format1_approval();
        $all = v1_decommission_fixture::left();
        $this->assertCount(5, $all);

        $output = v1_decommission_fixture::core_upgrade(self::FORMAT1);
        $this->assertStringContainsString(get_string('upgrade_v1notremoved_stale', 'mod_elang', 'activities'), $output);
        $this->assertSame($all, v1_decommission_fixture::left(), 'nothing dropped');
        $this->assertSame([], v1_decommissioner::progress());
        $this->assertSame(core_upgrade_run::target(), core_upgrade_run::installed());

        v1_decommissioner::approve(2);
        $this->assertSame(v1_manifest::FORMAT, v1_decommissioner::approval()->format);
        $output = v1_decommission_fixture::core_upgrade(2026121701);
        $this->assertStringContainsString('version 1 legacy data removed', $output);
        $this->assertSame([], v1_decommission_fixture::left());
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
     * A structure that is back with content that has no canonical form (invalid
     * UTF-8 in a binary column) still counts as back: the digest error is the
     * answer "back", the run stops before the next DROP and the structure stays.
     *
     * @return void
     */
    public function test_a_structure_back_without_canonical_form_counts_as_back(): void {
        global $DB;

        $this->stop_after('elang_help');
        $this->recreate('elang_check');
        $dbman = $DB->get_manager();
        $dbman->add_field(new \xmldb_table('elang_check'), new \xmldb_field('raw', XMLDB_TYPE_BINARY));
        $DB->insert_record('elang_check', (object) ['id_elang' => 0, 'raw' => "\xB1\x31"]);
        try {
            v1_manifest::structure_digest('elang_check');
            $this->fail('a structure digest over data without canonical form');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1digestencoding', $e->errorcode);
        }
        $this->assertContains('elang_check', v1_manifest::structures_back(), 'counts as back, no exception');
        $left = v1_decommission_fixture::left();

        $e = core_upgrade_run::failing($this, self::FORMAT1);
        $this->assertSame('error_v1removalinterrupted_stale', $e->errorcode);
        $this->assertStringContainsString('elang_check', $e->getMessage());
        $this->assertSame($left, v1_decommission_fixture::left(), 'not dropped, nothing else dropped');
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
