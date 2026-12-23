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

use mod_elang\fixtures\course_copy;
use mod_elang\fixtures\v1_decommission_fixture;

/**
 * A migrated activity after the removal of the V1 legacy data (#37 DoD3):
 * removed by a real core upgrade, then backed up with its user data and
 * restored. Content, attempts, responses, grade and completion come along
 * unchanged; the copy carries no V1 provenance of its own; the original
 * keeps its audit state.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_elang_activity_structure_step
 * @covers     \restore_elang_activity_structure_step
 * @covers     \mod_elang\local\migration\v1_decommissioner
 */
final class v1_decommission_restore_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $elang;

    /** @var \stdClass */
    private $student;

    public static function setUpBeforeClass(): void {
        // The classes named as covered must exist before any test of the class.
        require_once(__DIR__ . '/../../fixtures/backup_classes.php');
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/v1_decommission_fixture.php');
        require_once(__DIR__ . '/../../fixtures/course_copy.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Real transactions, locks and DDL.
        $this->preventResetByRollback();
        $this->setAdminUser();
        [$this->course, $this->student, $this->elang] =
            v1_decommission_fixture::migrated_activity_with_learner($this->getDataGenerator());
    }

    protected function tearDown(): void {
        v1_decommission_fixture::restore_schema();
        parent::tearDown();
    }

    /**
     * After the removal, a migrated activity with its learner data is backed
     * up and restored: content, attempts, responses and the grade come
     * along; the copy carries no V1 provenance of its own.
     *
     * @return void
     */
    public function test_a_migrated_activity_is_restored_after_the_removal(): void {
        global $DB;

        v1_decommissioner::approve(2);
        v1_decommission_fixture::core_upgrade(2026120803);
        $this->assertSame([], v1_decommission_fixture::left());

        $original = $DB->get_record('elang', ['id' => $this->elang->id], '*', MUST_EXIST);
        $newcourseid = course_copy::backup_and_restore_with_users($this->course, 2);
        $copy = $DB->get_record('elang', ['course' => $newcourseid], '*', MUST_EXIST);

        foreach (
            ['v1state', 'v1digest', 'v1discrepancies', 'v1approveddigest', 'v1versionid',
                'migrationapproveduserid', 'migrationapprovedtime'] as $field
        ) {
            $this->assertNull($copy->{$field}, $field);
        }
        $content = function (int $versionid) use ($DB): array {
            return [
                $DB->get_fieldset_sql('SELECT transcript FROM {elang_cue} WHERE versionid = ? ORDER BY sortorder', [$versionid]),
                $DB->get_fieldset_sql('SELECT g.solution FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid
                    WHERE c.versionid = ? ORDER BY c.sortorder, g.sortorder', [$versionid]),
            ];
        };
        $this->assertNotEmpty($content((int) $original->currentversionid)[0]);
        $this->assertSame($content((int) $original->currentversionid), $content((int) $copy->currentversionid));

        $learner = function (int $elangid) use ($DB): array {
            return [
                array_values(array_map(fn($a) => [$a->attemptnumber, $a->state, format_float((float) $a->score, 5),
                    $a->answeredgaps, $a->correctgaps], $DB->get_records(
                        'elang_attempt',
                        ['elangid' => $elangid, 'userid' => $this->student->id],
                        'attemptnumber ASC'
                    ))),
                $DB->get_fieldset_sql("SELECT CONCAT(r.responsetext, '|', r.resultstate, '|', r.accepted)
                    FROM {elang_response} r JOIN {elang_attempt} a ON a.id = r.attemptid
                    WHERE a.elangid = ? AND a.userid = ? ORDER BY a.attemptnumber, r.id", [$elangid, $this->student->id]),
            ];
        };
        $this->assertNotEmpty($learner((int) $original->id)[0], 'the migration brought the learner along');
        $this->assertSame($learner((int) $original->id), $learner((int) $copy->id));

        $grade = function (int $courseid, int $elangid): ?string {
            $items = \grade_item::fetch_all(['courseid' => $courseid, 'itemmodule' => 'elang', 'iteminstance' => $elangid]);
            $item = $items ? reset($items) : null;
            $grade = $item ? $item->get_grade($this->student->id, false) : null;
            return $grade && $grade->finalgrade !== null ? format_float((float) $grade->finalgrade, 5) : null;
        };
        $this->assertNotNull($grade((int) $this->course->id, (int) $original->id));
        $this->assertSame($grade((int) $this->course->id, (int) $original->id), $grade($newcourseid, (int) $copy->id));

        $completion = function (int $courseid, int $elangid): int {
            $cm = get_coursemodule_from_instance('elang', $elangid, $courseid, false, MUST_EXIST);
            $info = new \completion_info(get_course($courseid));
            return (int) $info->get_data($cm, false, $this->student->id)->completionstate;
        };
        $this->assertSame(COMPLETION_COMPLETE, $completion((int) $this->course->id, (int) $original->id));
        $this->assertSame($completion((int) $this->course->id, (int) $original->id), $completion($newcourseid, (int) $copy->id));
        // The original is untouched by the copy.
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state((int) $original->id));
    }
}
