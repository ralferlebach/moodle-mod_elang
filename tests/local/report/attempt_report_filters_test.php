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

namespace mod_elang\local\report;

/**
 * Date and attempt-number filters, unanswered gaps and deleted learners in
 * the report (#47 AK1/AK2, #49 AK2).
 *
 * The date range and the attempt number narrow list, count, figures and
 * export alike; the detail of an attempt lists unanswered gaps with empty
 * answers instead of leaving them out; an exported attempt of a deleted user
 * names the id, not a stranger; and access to an attempt is checked in the
 * activity's own module context even when a course context is passed.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\report\attempt_report
 */
final class attempt_report_filters_test extends \advanced_testcase {
    /**
     * Insert an attempt row.
     *
     * @param int $elangid The activity
     * @param int $versionid The version
     * @param int $userid The learner
     * @param int $number The attempt number
     * @param int $timestart When it started
     * @return int The id
     */
    private static function attempt(int $elangid, int $versionid, int $userid, int $number, int $timestart): int {
        global $DB;
        return (int) $DB->insert_record('elang_attempt', (object) [
            'elangid' => $elangid, 'versionid' => $versionid, 'userid' => $userid, 'attemptnumber' => $number,
            'state' => 'finished', 'totalgaps' => 2, 'answeredgaps' => 1, 'correctgaps' => 1, 'exactgaps' => 1,
            'hintedgaps' => 0, 'score' => 0.5, 'timestart' => $timestart, 'timefinish' => $timestart + 60,
            'timemodified' => $timestart + 60,
        ]);
    }

    /**
     * From, to and attempt number narrow every view of the report the same way.
     *
     * @return void
     */
    public function test_date_and_number_filters(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $early = self::attempt((int) $elang->id, (int) $version->id, (int) $student->id, 1, 1000);
        $late = self::attempt((int) $elang->id, (int) $version->id, (int) $student->id, 2, 5000);
        $report = new attempt_report();
        $scope = report_scope::all();

        $ids = fn(array $filters) => array_column(
            $report->list_for_activity((int) $elang->id, $scope, 0, 0, $filters),
            'attemptid'
        );
        $this->assertSame([$late], $ids(['from' => 2000]));
        $this->assertSame([$early], $ids(['to' => 2000]));
        $this->assertSame([$early], $ids(['attemptnumber' => 1]));
        $this->assertSame([], $ids(['from' => 2000, 'attemptnumber' => 1]));
        $this->assertSame(1, $report->count_for_activity((int) $elang->id, $scope, ['to' => 2000]));
        $this->assertSame(1, $report->aggregate_for_activity((int) $elang->id, $scope, ['attemptnumber' => 2])['total']);
        $rows = iterator_to_array($report->export_rows((int) $elang->id, $scope, ['from' => 2000]), false);
        $this->assertCount(1, $rows);
        $this->assertSame(2, $rows[0]['attemptnumber']);
    }

    /**
     * Unanswered gaps appear in the detail with empty answers; an attempt of
     * a deleted learner is exported under the id; access to an attempt passed
     * with the course context is decided in the module context.
     *
     * @return void
     */
    public function test_unanswered_gaps_deleted_learners_and_context(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat dort']);
        $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);
        $attemptid = self::attempt((int) $elang->id, (int) $version->id, (int) $student->id, 1, 1000);
        $report = new attempt_report();

        $gap = $report->detail($attemptid)['gaps'][0];
        $this->assertSame(['', '', 0, 0, 0, 0.0], [$gap['responsetext'], $gap['resultstate'], $gap['accepted'],
            $gap['tries'], $gap['hintlevel'], $gap['score']]);

        $this->setAdminUser();
        $cm = get_coursemodule_from_instance('elang', $elang->id, $course->id, false, MUST_EXIST);
        $attempt = $report->require_attempt_access($attemptid, (int) $elang->id, $cm, \context_course::instance($course->id));
        $this->assertSame($attemptid, (int) $attempt->id);

        $DB->delete_records('user', ['id' => $student->id]);
        $rows = iterator_to_array($report->export_rows((int) $elang->id, report_scope::all(), []), false);
        $this->assertSame((string) $student->id, $rows[0]['user']);
    }
}
