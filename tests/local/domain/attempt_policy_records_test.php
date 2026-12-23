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
 * Attempt rules on activity records as the database delivers them (#49 AK4).
 *
 * The callers pass the elang record read from the database, where every
 * number is a string ("0", "1"). The rules must read "0" as "no limit" or
 * "no grade" exactly as they read 0, and a record without a limit column
 * as unlimited.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_policy
 */
final class attempt_policy_records_test extends \advanced_testcase {
    /**
     * The activity record from the database after setting some columns.
     *
     * @param mixed[] $columns Column => value
     * @return \stdClass
     */
    private function record(array $columns): \stdClass {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')->create_instance(['course' => $course->id]);
        $DB->update_record('elang', (object) (['id' => $elang->id] + $columns));
        return $DB->get_record('elang', ['id' => $elang->id]);
    }

    /**
     * A stored limit of "0" is no limit, whatever was used.
     *
     * @return void
     */
    public function test_a_stored_zero_limit_is_unlimited(): void {
        global $DB;
        $this->resetAfterTest();
        $elang = $this->record(['attemptlimit' => 0]);
        $this->assertSame('0', (string) $elang->attemptlimit);
        $DB->insert_record('elang_attempt', (object) ['elangid' => $elang->id, 'versionid' => 0, 'userid' => 5,
            'attemptnumber' => 1, 'state' => 'finished', 'timestart' => 1, 'timemodified' => 1]);
        $this->assertTrue(attempt_policy::can_start($elang, 5));
    }

    /**
     * Grading-at-risk warnings read stored values like integers.
     *
     * @return void
     */
    public function test_grading_at_risk_on_stored_records(): void {
        $this->resetAfterTest();
        $this->assertFalse(
            attempt_policy::grading_at_risk($this->record(['grade' => 0, 'solutionavailability' => 'always'])),
            'an ungraded activity is never at risk'
        );
        $final = ['grade' => 10, 'solutionavailability' => 'aftersubmission', 'solutionrelease' => attempt_policy::RELEASE_FINAL];
        $this->assertTrue(
            attempt_policy::grading_at_risk($this->record($final + ['attemptlimit' => 0])),
            'released at the final attempt of unlimited attempts'
        );
        $finished = ['solutionrelease' => attempt_policy::RELEASE_FINISHED] + $final;
        $this->assertFalse(
            attempt_policy::grading_at_risk($this->record($finished + ['attemptlimit' => 1])),
            'released after the only attempt'
        );
        $this->assertTrue(attempt_policy::grading_at_risk($this->record($finished + ['attemptlimit' => 2])));

        $nolimit = (object) $final;
        $this->assertTrue(attempt_policy::grading_at_risk($nolimit), 'a record without a limit is unlimited');
    }
}
