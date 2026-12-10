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
 * Reviews without a source and dry runs over incomplete V1 rows (#36 AK3/AK5).
 *
 * An activity that is not migrated has no review digest; a migrated one whose
 * V1 cues are gone is reviewed with the single finding that there is no
 * source, never as clean. The dry run leaves out a pending row without
 * options and reports a pending activity without cues as empty.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_signoff
 * @covers     \mod_elang\local\migration\v1_detector
 */
final class v1_signoff_detector_edges_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        v1_legacy_schema::create_tables();
    }

    protected function tearDown(): void {
        v1_legacy_schema::drop_tables();
        parent::tearDown();
    }

    /**
     * No digest before migration; "no source" once the V1 cues are gone.
     *
     * @return void
     */
    public function test_reviews_without_source(): void {
        global $DB;
        v1_legacy_schema::insert_sample_activity();
        $this->assertNull(v1_signoff::current_digest(1));

        (new v1_migrator())->migrate_activity(1);
        $this->assertNotNull(v1_signoff::current_digest(1));
        $DB->delete_records('elang_cues', ['id_elang' => 1]);

        $review = v1_signoff::record_verification(1);
        $this->assertSame([get_string('verify_nosource', 'mod_elang')], $review->discrepancies);
    }

    /**
     * The dry run skips a pending row without options and reports a pending
     * activity without cues with zero cues and gaps.
     *
     * @return void
     */
    public function test_dry_run_over_incomplete_rows(): void {
        global $DB;
        foreach ([70 => '{}', 71 => '{}'] as $id => $options) {
            v1_legacy_schema::insert_row('elang', (object) ['id' => $id, 'course' => 2, 'name' => "V1 $id", 'intro' => '',
                'introformat' => 1, 'timecreated' => 1, 'timemodified' => 1, 'language' => 'fr', 'options' => $options]);
        }
        // Both are known to V1 only through a learner row, without cues.
        foreach ([70, 71] as $id) {
            v1_legacy_schema::insert_row('elang_users', (object) ['id' => $id * 10, 'id_elang' => $id, 'id_cue' => $id,
                'id_user' => 2, 'json' => '{}']);
        }
        v1_legacy_schema::classify();
        $DB->set_field('elang', 'options', null, ['id' => 71]);

        $report = array_column(v1_detector::dry_run_report(), null, 'elangid');

        $this->assertArrayHasKey(70, $report);
        $this->assertSame(0, (int) $report[70]->cuecount);
        $this->assertSame(0, (int) $report[70]->gapcount);
        $this->assertArrayNotHasKey(71, $report, 'a row without options is not guessed at');
    }
}
