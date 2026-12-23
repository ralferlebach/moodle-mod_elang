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

use mod_elang\fixtures\v1_legacy_schema;

/**
 * How the 2026120802 upgrade classifies existing rows (#36 AK5): earlier
 * sign-offs are taken over only with belastbare provenance, ambiguous ones
 * stay subject to review, nothing is approved wholesale, and a repeated run
 * changes nothing.
 *
 * Each case starts from the state a site had before 2.1.0: V1 data, a
 * migration that may or may not have run, a sign-off that may or may not
 * exist, and no v1state.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_lifecycle
 * @covers     \mod_elang\local\migration\v1_classifier
 */
final class v1_lifecycle_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
    }

    protected function tearDown(): void {
        v1_legacy_schema::drop_tables();
        parent::tearDown();
    }

    /**
     * Turn the sample into a pre-2.1 row: migrated, optionally signed off by
     * the given user, and without a state.
     *
     * @param int|null $approverid Earlier sign-off, null for none
     * @return void
     */
    private function before_2_1(?int $approverid): void {
        global $DB;

        (new v1_migrator())->migrate_activity(1);
        $DB->update_record('elang', (object) [
            'id' => 1,
            'v1state' => null,
            'migrationapproveduserid' => $approverid,
            'migrationapprovedtime' => $approverid === null ? null : 1700000000,
        ]);
    }

    /**
     * The state of the sample after classification.
     *
     * @return \stdClass
     */
    private function classified(): \stdClass {
        global $DB;

        v1_classifier::classify();
        return $DB->get_record('elang', ['id' => 1], 'v1state, v1digest, v1approveddigest, migrationapproveduserid');
    }

    /**
     * Rows without V1's options blob are native V2 and stay without state;
     * a V1 row with legacy content and no migration is pending.
     *
     * @return void
     */
    public function test_native_and_pending_rows(): void {
        global $DB;

        $course = $this->getDataGenerator()->create_course();
        $native = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $DB->set_field('elang', 'v1state', null, ['id' => 1]);

        $this->assertSame(v1_lifecycle::STATE_PENDING, $this->classified()->v1state);
        $this->assertNull(v1_lifecycle::state((int) $native->id));
    }

    /**
     * A V1 row without legacy rows in any of the four tables has nothing to
     * migrate and blocks nothing.
     *
     * @return void
     */
    public function test_a_v1_row_without_content_is_nocontent(): void {
        global $DB;

        foreach (v1_lifecycle::LEGACY_TABLES as $table) {
            $DB->delete_records($table, ['id_elang' => 1]);
        }
        $DB->set_field('elang', 'v1state', null, ['id' => 1]);

        $this->assertSame(v1_lifecycle::STATE_NOCONTENT, $this->classified()->v1state);
        $this->assertSame([], v1_detector::pending_activity_ids());
        $this->assertSame([], v1_signoff::pending_approval_ids());
    }

    /**
     * Ambiguous partial data (#36 AK5): without cues, but with learner, help
     * or check rows left, the activity is not "without content" — it waits
     * for a decision, and so does an activity without options that only
     * legacy rows refer to.
     *
     * @return void
     */
    public function test_partial_legacy_data_is_never_nocontent(): void {
        global $DB;

        foreach (['elang_users', 'elang_help', 'elang_check'] as $left) {
            foreach (v1_lifecycle::LEGACY_TABLES as $table) {
                $DB->delete_records($table, ['id_elang' => 1]);
            }
            $this->insert_one_row($left);
            $DB->set_field('elang', 'v1state', null, ['id' => 1]);
            $this->assertSame(v1_lifecycle::STATE_PENDING, $this->classified()->v1state, "only a $left row left");
        }

        $DB->set_field('elang', 'options', null, ['id' => 1]);
        $DB->set_field('elang', 'v1state', null, ['id' => 1]);
        $this->assertSame(v1_lifecycle::STATE_PENDING, $this->classified()->v1state, 'no options, rows only');
    }

    /**
     * Insert one legacy row of activity 1.
     *
     * @param string $table elang_users, elang_help or elang_check
     * @return void
     */
    private function insert_one_row(string $table): void {
        $fields = ['id' => 9000, 'id_elang' => 1];
        if ($table === 'elang_users') {
            $fields += ['id_cue' => 10, 'id_user' => 2, 'json' => '{}'];
        } else {
            $fields += ['cue' => 1, 'guess' => 0, 'info' => 'x'];
        }
        if ($table === 'elang_check') {
            $fields['user'] = 'x';
        }
        v1_legacy_schema::insert_row($table, (object) $fields);
    }

    /**
     * Migrated without a sign-off: migrated, waiting for review.
     *
     * @return void
     */
    public function test_a_migration_without_sign_off_waits_for_review(): void {
        $this->before_2_1(null);

        $this->assertSame(v1_lifecycle::STATE_MIGRATED, $this->classified()->v1state);
        $this->assertSame([1], v1_signoff::pending_approval_ids());
    }

    /**
     * An earlier sign-off with the source still present, a clean
     * verification and an existing approver is taken over, bound to the
     * digest of that verification.
     *
     * @return void
     */
    public function test_a_provable_sign_off_is_taken_over(): void {
        $approver = $this->getDataGenerator()->create_user();
        $this->before_2_1((int) $approver->id);

        $row = $this->classified();
        $this->assertSame(v1_lifecycle::STATE_APPROVED, $row->v1state);
        $this->assertNotEmpty($row->v1digest);
        $this->assertSame($row->v1digest, $row->v1approveddigest);
        $this->assertSame((int) $approver->id, (int) $row->migrationapproveduserid);
    }

    /**
     * An earlier sign-off by a user who no longer exists, or of a migration
     * the verification now finds differences in, is not taken over: the row
     * is verified and needs a new, explicit sign-off.
     *
     * @return void
     */
    public function test_an_ambiguous_sign_off_stays_subject_to_review(): void {
        global $DB;

        $deleted = $this->getDataGenerator()->create_user();
        delete_user($deleted);
        $this->before_2_1((int) $deleted->id);
        $row = $this->classified();
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, $row->v1state);
        $this->assertNull($row->v1approveddigest);
        $this->assertSame([1], v1_signoff::pending_approval_ids());

        $approver = $this->getDataGenerator()->create_user();
        $DB->update_record('elang', (object) ['id' => 1, 'v1state' => null, 'migrationapproveduserid' => $approver->id]);
        $DB->set_field('elang_gap', 'solution', 'tampered', ['gapkey' => 'v1-gap-11-1']);
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, $this->classified()->v1state);

        $DB->update_record('elang', (object) ['id' => 1, 'v1state' => null, 'migrationapproveduserid' => 0]);
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, $this->classified()->v1state, 'an approver anonymised to 0');
    }

    /**
     * An old sign-off without any legacy row left proves nothing, with or
     * without a recorded removal: a row still to classify always has some
     * legacy structure left (here the options column), so the removal is not
     * proved complete, and the activity waits for review (#36 AK5: fail
     * closed, no sign-off taken over without a review digest).
     *
     * @return void
     */
    public function test_a_sign_off_without_legacy_rows_is_not_taken_over(): void {
        global $DB;

        $this->before_2_1(2);
        v1_legacy_schema::drop_tables();
        $row = $this->classified();
        $this->assertSame(v1_lifecycle::STATE_MIGRATED, $row->v1state, 'tables gone without the recorded removal');

        $DB->set_field('elang', 'v1state', null, ['id' => 1]);
        set_config(v1_decommissioner::DONE_CONFIG, time(), 'mod_elang');
        $this->assertFalse(v1_decommission_journal::completed(), 'the options column is still there');
        $row = $this->classified();
        $this->assertSame(v1_lifecycle::STATE_MIGRATED, $row->v1state);
        $this->assertNull($row->v1approveddigest);
    }

    /**
     * A second run changes nothing, whatever happened in between.
     *
     * @return void
     */
    public function test_classifying_again_changes_nothing(): void {
        global $DB;

        $this->before_2_1(null);
        $first = $this->classified();
        $DB->set_field('elang', 'migrationapproveduserid', 2, ['id' => 1]);
        $DB->set_field('elang', 'migrationapproveduserid', null, ['id' => 1]);
        $this->assertEquals($first, $this->classified());
    }
}
