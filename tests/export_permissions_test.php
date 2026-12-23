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

namespace mod_elang;

/**
 * A prohibited mod/elang:exporttranscript beats every activity setting (#49 DoD2, #47).
 *
 * Found by tests/coverage/security_mutants.py: removing the
 * exporttranscript check from elang_can_export_worksheet() went unnoticed,
 * because no test took the capability away from a learner while the activity
 * allowed downloads. A teacher who prohibits the capability for one learner or
 * one activity must win over "allow transcript download" and over solution
 * availability "always".
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::elang_can_export_worksheet
 * @covers     ::elang_can_export_solution
 * @covers     ::elang_can_export_transcript
 */
final class export_permissions_test extends \advanced_testcase {
    /**
     * Without mod/elang:exporttranscript a learner exports nothing, whatever the activity allows.
     *
     * @return void
     */
    public function test_prohibited_exporttranscript_beats_activity_settings(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'allowtranscriptdownload' => 1,
            'solutionavailability' => 'always']);
        $versions = new \mod_elang\local\domain\version_manager();
        $draft = $versions->create_draft($elang->id, 2);
        $cue = $generator->create_cue(['versionid' => $draft->id]);
        $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);
        $versions->publish($draft->id, 2);
        $elang = $DB->get_record('elang', ['id' => $elang->id]);
        $context = \context_module::instance(get_coursemodule_from_instance('elang', $elang->id)->id);

        $this->assertTrue(elang_can_export_worksheet($elang, $context, $student->id), 'control: allowed by default');
        $this->assertTrue(elang_can_export_solution($elang, $context, $student->id), 'control: solution always available');

        $role = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/elang:exporttranscript', CAP_PROHIBIT, $role, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();

        $this->assertFalse(elang_can_export_worksheet($elang, $context, $student->id));
        $this->assertFalse(elang_can_export_solution($elang, $context, $student->id));
        $this->assertFalse(elang_can_export_transcript($elang, $context, $student->id));
    }
}
