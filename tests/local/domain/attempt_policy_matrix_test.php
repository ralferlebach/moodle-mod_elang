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

namespace mod_elang\local\domain;

/**
 * The complete decision tables of the attempt policy (#49 AK2, critical module).
 *
 * grading_at_risk() decides whether teachers are warned that a learner could
 * read the solution and then improve the grade; the attempt limit decides
 * whether a learner may start again and whether a final-release solution is
 * handed out. Every row of both tables is listed, so a changed comparison or
 * a missing default shows up as one named row.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_policy
 */
final class attempt_policy_matrix_test extends \advanced_testcase {
    /**
     * grading_at_risk() for every combination that matters.
     *
     * @dataProvider risk_provider
     * @param array $settings
     * @param bool $expected
     * @return void
     */
    public function test_grading_at_risk(array $settings, bool $expected): void {
        $this->assertSame($expected, attempt_policy::grading_at_risk((object) $settings));
    }

    /**
     * Rows of the risk table.
     *
     * @return array
     */
    public static function risk_provider(): array {
        $final = attempt_policy::RELEASE_FINAL;
        $finished = attempt_policy::RELEASE_FINISHED;
        return [
            'ungraded, always' => [['grade' => 0, 'solutionavailability' => 'always'], false],
            'no grade set at all' => [['solutionavailability' => 'always'], false],
            'graded, always' => [['grade' => 10, 'solutionavailability' => 'always'], true],
            'graded, never' => [['grade' => 10, 'solutionavailability' => 'never'], false],
            'graded, no availability set' => [['grade' => 10], false],
            'after submission, final, unlimited' => [['grade' => 10, 'solutionavailability' => 'aftersubmission',
                'solutionrelease' => $final, 'attemptlimit' => 0], true],
            'after submission, final, limited' => [['grade' => 10, 'solutionavailability' => 'aftersubmission',
                'solutionrelease' => $final, 'attemptlimit' => 3], false],
            'after submission, finished, one attempt' => [['grade' => 10, 'solutionavailability' => 'aftersubmission',
                'solutionrelease' => $finished, 'attemptlimit' => 1], false],
            'after submission, finished, two attempts' => [['grade' => 10, 'solutionavailability' => 'aftersubmission',
                'solutionrelease' => $finished, 'attemptlimit' => 2], true],
            'after submission, release defaults to finished, unlimited' => [['grade' => 10,
                'solutionavailability' => 'aftersubmission'], true],
            'after submission, release defaults to finished, one attempt' => [['grade' => 10,
                'solutionavailability' => 'aftersubmission', 'attemptlimit' => 1], false],
        ];
    }

    /**
     * The attempt limit: unlimited never exhausts; a limit exhausts only with no attempt open.
     *
     * @return void
     */
    public function test_attempt_limit_states(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')->create_instance(['course' => $course->id]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $add = function (string $state) use ($DB, $elang, $user): int {
            return (int) $DB->insert_record('elang_attempt', (object) [
                'elangid' => $elang->id, 'versionid' => 0, 'userid' => $user->id,
                'attemptnumber' => attempt_policy::attempts_used($elang->id, $user->id) + 1,
                'state' => $state, 'timestart' => 1, 'timemodified' => 1,
            ]);
        };

        $unlimited = (object) ['id' => $elang->id];
        $this->assertTrue(attempt_policy::can_start($unlimited, $user->id), 'no limit set means unlimited');
        $add(attempt_manager::STATE_FINISHED);
        $add(attempt_manager::STATE_FINISHED);
        $this->assertTrue(attempt_policy::can_start($unlimited, $user->id));
        $this->assertFalse(attempt_policy::attempts_exhausted($unlimited, $user->id));

        $two = (object) ['id' => $elang->id, 'attemptlimit' => 2];
        $three = (object) ['id' => $elang->id, 'attemptlimit' => 3];
        $this->assertFalse(attempt_policy::can_start($two, $user->id), 'two of two used');
        $this->assertTrue(attempt_policy::can_start($three, $user->id), 'two of three used');
        $this->assertTrue(attempt_policy::attempts_exhausted($two, $user->id));
        $this->assertFalse(attempt_policy::attempts_exhausted($three, $user->id));

        $open = $add(attempt_manager::STATE_INPROGRESS);
        $this->assertTrue(attempt_policy::has_attempt_in_progress($elang->id, $user->id));
        $this->assertFalse(attempt_policy::attempts_exhausted($three, $user->id), 'an open attempt is not exhausted');
        $DB->delete_records('elang_attempt', ['id' => $open]);
        $this->assertFalse(attempt_policy::has_attempt_in_progress($elang->id, $user->id));
    }

    /**
     * Solution release: nothing without a finished attempt at that version; the release mode defaults to "finished".
     *
     * @return void
     */
    public function test_solution_release_defaults_and_version_binding(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')->create_instance(['course' => $course->id]);
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $DB->insert_record('elang_attempt', (object) [
            'elangid' => $elang->id, 'versionid' => 5, 'userid' => $user->id, 'attemptnumber' => 1,
            'state' => attempt_manager::STATE_FINISHED, 'timestart' => 1, 'timemodified' => 1,
        ]);
        $settings = (object) ['id' => $elang->id, 'attemptlimit' => 3];
        $this->assertTrue(attempt_policy::solution_released($settings, $user->id, 5), 'default release: after a finished attempt');
        $this->assertFalse(attempt_policy::solution_released($settings, $user->id, 6), 'bound to the version');
        $settings->solutionrelease = attempt_policy::RELEASE_FINAL;
        $this->assertFalse(attempt_policy::solution_released($settings, $user->id, 5), 'final release: attempts remain');
        $settings->attemptlimit = 1;
        $this->assertTrue(attempt_policy::solution_released($settings, $user->id, 5), 'final release: all attempts used');
        $this->assertSame([attempt_policy::RELEASE_FINISHED, attempt_policy::RELEASE_FINAL], attempt_policy::releases());
    }
}
