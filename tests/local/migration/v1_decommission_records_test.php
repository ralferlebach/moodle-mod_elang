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
 * What the V1 removal records and compares, value by value (#49 AK4; #36/#37).
 *
 * The approval binds the removal to digests of every legacy structure and of
 * the decision about every V1 activity. Their encoding must stay exactly as
 * it is, or an approval recorded by one release would no longer match in the
 * next; a change in any one step, or in two places at once, must be named;
 * orphan rows are counted in every legacy table. The approval, the progress
 * and the blockers are read from mod_elang's own settings only and must be
 * complete.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_manifest
 * @covers     \mod_elang\local\migration\v1_decommissioner
 * @covers     \mod_elang\local\migration\v1_decommission_blockers
 */
final class v1_decommission_records_test extends \advanced_testcase {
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
        v1_decommissioner::$afterstep = null;
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * Activities with the given V1 columns.
     *
     * @param int $count How many
     * @param mixed[] $columns Column => value
     * @return int[] Their ids, ascending
     */
    private function activities(int $count, array $columns): array {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $ids = [];
        for ($n = 0; $n < $count; $n++) {
            $id = (int) $this->getDataGenerator()->get_plugin_generator('mod_elang')
                ->create_instance(['course' => $course->id])->id;
            if ($columns !== []) {
                $DB->update_record('elang', (object) (['id' => $id] + $columns));
            }
            $ids[] = $id;
        }
        return $ids;
    }

    /**
     * Assert that a blocker names the first twenty of the given ids (the
     * database returns them in no fixed order) and says that there are more.
     *
     * @param string $stringid The blocker string
     * @param int[] $ids All ids it is about
     * @param string[] $blockers The reported blockers
     * @return void
     */
    private function assert_examples(string $stringid, array $ids, array $blockers): void {
        $template = get_string($stringid, 'mod_elang', (object) ['count' => count($ids), 'examples' => '#EXAMPLES#']);
        $pattern = '~^' . str_replace('\\#EXAMPLES\\#', '(.*)', preg_quote($template, '~')) . '$~u';
        $found = preg_grep($pattern, $blockers);
        $this->assertCount(1, $found, $stringid);
        preg_match($pattern, reset($found), $match);
        $sep = get_string('listsep', 'langconfig') . ' ';
        $named = explode($sep, $match[1]);
        $this->assertSame('…', array_pop($named), 'there are more than twenty');
        $this->assertCount(20, $named);
        $this->assertSame([], array_diff(array_map('intval', $named), $ids));
        $this->assertCount(20, array_unique($named));
    }

    /**
     * Each blocker names its first twenty ids, says there are more, and both blockers are reported.
     *
     * @return void
     */
    public function test_blockers_name_the_first_twenty(): void {
        v1_legacy_schema::create_tables();
        $unclassified = $this->activities(21, []);
        foreach ($unclassified as $id) {
            v1_legacy_schema::insert_row('elang_users', (object) ['id_elang' => $id, 'id_cue' => $id, 'id_user' => 2,
                'json' => '{}']);
        }
        $stale = $this->activities(21, ['v1state' => v1_lifecycle::STATE_APPROVED, 'v1approveddigest' => str_repeat('0', 64)]);

        $this->assertSame($stale, v1_decommission_blockers::stale_signoff_ids(), 'ordered by id');
        $blockers = v1_decommission_blockers::all();
        $this->assert_examples('decommission_blocker_unclassified', $unclassified, $blockers);
        $this->assert_examples('decommission_blocker_stalesignoff', $stale, $blockers);
    }

    /**
     * An approved activities digest that is not a string is a difference, not an error.
     *
     * @return void
     */
    public function test_a_non_string_activities_digest_differs(): void {
        $approval = (object) ['digest' => 'd', 'manifest' => (object) ['activities' => 123]];
        $this->assertSame(['approval', 'activities'], v1_manifest::differences($approval, 'elang_check'));
    }

    /**
     * The activities digest (format 2) is the SHA-256 of the JSON list of id,
     * state, migrated version id, signed-off digest and that version's
     * number, revision, stored and recomputed content hash — integers as
     * integers, missing values as 0 and "" (also for a version id that names
     * no version). Format 1 is the first four only.
     *
     * @return void
     */
    public function test_activities_digest_encoding(): void {
        global $DB;
        [$first] = $this->activities(1, ['v1state' => v1_lifecycle::STATE_MIGRATED, 'v1versionid' => null,
            'v1approveddigest' => null]);
        [$second] = $this->activities(1, ['v1state' => v1_lifecycle::STATE_APPROVED, 'v1versionid' => 424242,
            'v1approveddigest' => 'abc']);
        [$third] = $this->activities(1, ['v1state' => v1_lifecycle::STATE_VERIFIED]);
        $version = $DB->get_record('elang_version', ['id' => $this->getDataGenerator()->get_plugin_generator('mod_elang')
            ->create_version(['elangid' => $third, 'status' => 'published', 'revision' => 3])->id]);
        $DB->set_field('elang', 'v1versionid', $version->id, ['id' => $third]);
        $recomputed = (new \mod_elang\local\domain\version_manager())->compute_content_hash((int) $version->id);

        $expected = hash('sha256', json_encode([
            [$first, v1_lifecycle::STATE_MIGRATED, 0, '', 0, 0, '', ''],
            [$second, v1_lifecycle::STATE_APPROVED, 424242, 'abc', 0, 0, '', ''],
            [$third, v1_lifecycle::STATE_VERIFIED, (int) $version->id, '', (int) $version->versionnumber,
                (int) $version->revision, (string) $version->contenthash, $recomputed],
        ]));
        $this->assertSame($expected, v1_manifest::activities_digest());
        $format1 = hash('sha256', json_encode([
            [$first, v1_lifecycle::STATE_MIGRATED, 0, ''],
            [$second, v1_lifecycle::STATE_APPROVED, 424242, 'abc'],
            [$third, v1_lifecycle::STATE_VERIFIED, (int) $version->id, ''],
        ]));
        // The fixture stores format 1 exactly as 2026120804 did.
        $this->assertSame($format1, v1_decommission_fixture::format1_activities_digest());
    }

    /**
     * A structure digest is the SHA-256 over one line per row: the JSON list
     * of its values in column order, each line ended by a newline.
     *
     * @return void
     */
    public function test_structure_digest_encoding(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_row('elang_help', (object) ['id_elang' => 5, 'cue' => 2, 'guess' => 1, 'info' => 'x']);
        v1_legacy_schema::insert_row('elang_help', (object) ['id_elang' => 6, 'cue' => 3, 'guess' => 0, 'info' => 'y']);
        $lines = '';
        foreach ($DB->get_records('elang_help', null, 'id ASC') as $row) {
            $lines .= json_encode([$row->id, $row->id_elang, $row->cue, $row->guess, $row->info]) . "\n";
        }
        $this->assertSame(hash('sha256', $lines), v1_manifest::structure_digest('elang_help'));
    }

    /**
     * Orphan rows are counted in every legacy table.
     *
     * @return void
     */
    public function test_orphan_rows_of_every_table_count(): void {
        v1_legacy_schema::create_tables();
        $this->assertSame(0, v1_manifest::orphan_rows());
        v1_legacy_schema::insert_row('elang_users', (object) ['id_elang' => 998, 'id_cue' => 1, 'id_user' => 2, 'json' => '{}']);
        v1_legacy_schema::insert_row('elang_users', (object) ['id_elang' => 998, 'id_cue' => 2, 'id_user' => 2, 'json' => '{}']);
        v1_legacy_schema::insert_row('elang_check', (object) ['id_elang' => 999, 'cue' => 1, 'guess' => 0, 'info' => '',
            'user' => '2']);
        $this->assertSame(3, v1_manifest::orphan_rows());
    }

    /**
     * Approving records who, when, what (in the current manifest format) and
     * its digest, and is reported current — but never over a removal under
     * way, whose progress it would otherwise restart; a change of one step is
     * found when asking for that step, and two changes are both named.
     *
     * @return void
     */
    public function test_approval_records_and_differences(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();
        set_config(v1_decommissioner::PROGRESS_CONFIG, json_encode(['elang_check']), 'mod_elang');
        try {
            v1_decommissioner::approve(7);
            $this->fail('a new approval over a removal under way');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_v1removalinprogress', $e->errorcode);
        }
        $this->assertSame(['elang_check'], v1_decommissioner::progress(), 'the progress is not reset');
        $this->assertNull(v1_decommissioner::approval());
        unset_config(v1_decommissioner::PROGRESS_CONFIG, 'mod_elang');

        $approval = v1_decommissioner::approve(7);
        $stored = v1_decommissioner::approval();
        $this->assertSame(7, $stored->userid);
        $this->assertSame($approval->time, $stored->time);
        $this->assertSame(v1_manifest::FORMAT, $stored->format);
        $this->assertSame(hash('sha256', json_encode($stored->manifest)), $stored->digest);
        $status = v1_decommissioner::status();
        $this->assertTrue($status->approvalcurrent);
        $this->assertArrayHasKey('elang_help', $status->inventory);
        $this->assertNull($status->done);

        v1_legacy_schema::insert_row('elang_help', (object) ['id' => 900, 'id_elang' => 1, 'cue' => 9, 'guess' => 0,
            'info' => 'new']);
        $this->assertSame(['elang_help'], v1_manifest::differences($stored, 'elang_help'));
        $DB->set_field('elang', 'v1versionid', 4242, ['id' => 1]);
        $this->assertSame(['activities', 'elang_help'], v1_manifest::differences($stored));

        set_config(v1_decommissioner::DONE_CONFIG, 1765000000, 'mod_elang');
        $this->assertSame(1765000000, v1_decommissioner::status()->done);
        $this->assertTrue(v1_decommissioner::revoke(), 'an approval without progress can be withdrawn');
        $this->assertNull(v1_decommissioner::approval());
    }

    /**
     * Only a complete approval counts: a digest and a manifest object.
     *
     * @return void
     */
    public function test_incomplete_approvals_do_not_count(): void {
        $manifest = (object) ['activities' => 'x'];
        foreach ([['manifest' => $manifest], ['digest' => 'd', 'manifest' => 'x'], ['digest' => 'd']] as $approval) {
            set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode($approval), 'mod_elang');
            $this->assertNull(v1_decommissioner::approval(), json_encode($approval));
        }
        set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode(['digest' => 'd', 'manifest' => $manifest]), 'mod_elang');
        $this->assertNotNull(v1_decommissioner::approval());
    }

    /**
     * Progress names known steps only, in step order, as a list — and only
     * mod_elang's own setting counts.
     *
     * @return void
     */
    public function test_progress_is_read_strictly(): void {
        set_config(v1_decommissioner::PROGRESS_CONFIG, json_encode(['elang_users', 'bogus', 'elang_check']), 'other_plugin');
        $this->assertSame([], v1_decommissioner::progress(), 'another plugin\'s setting of the same name');
        set_config(v1_decommissioner::PROGRESS_CONFIG, json_encode(['elang_users', 'bogus', 'elang_check']), 'mod_elang');
        $this->assertSame(['elang_check', 'elang_users'], v1_decommissioner::progress());
    }

    /**
     * A callback passed to the run takes precedence over the static hook.
     *
     * @return void
     */
    public function test_the_passed_step_callback_is_used(): void {
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();
        v1_decommissioner::approve(2);
        $passed = [];
        $static = [];
        v1_decommissioner::$afterstep = function (string $step) use (&$static) {
            $static[] = $step;
        };
        $result = v1_decommissioner::run_from_upgrade(function (string $step) use (&$passed) {
            $passed[] = $step;
        });
        $this->assertSame('done', $result->reason);
        $this->assertSame(v1_decommissioner::STEPS, $passed);
        $this->assertSame([], $static);
    }

    /**
     * A structure dropped by another process after this one cached the
     * schema is seen as gone: the run decides on what is there now (the
     * sign-off no longer matches its source, so it is blocked) instead of
     * failing on a table that no longer exists.
     *
     * @return void
     */
    public function test_the_run_reads_the_schema_afresh(): void {
        global $DB;
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        v1_decommission_fixture::approve_sample();
        v1_decommissioner::approve(2);
        $this->assertTrue($DB->get_manager()->table_exists('elang_help'), 'cached as present');
        $DB->execute('DROP TABLE {elang_help}');

        $result = v1_decommissioner::run_from_upgrade();
        $this->assertSame('blocked', $result->reason);
        $this->assertSame([], $result->dropped);
        $this->assertTrue($DB->get_manager()->table_exists('elang_users'));
    }
}
