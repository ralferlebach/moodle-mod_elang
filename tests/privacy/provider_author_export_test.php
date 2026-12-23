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

namespace mod_elang\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\writer;

/**
 * Export for a user who authored but never attempted (#47 AK3).
 *
 * The export carries the authored versions and an empty attempt list,
 * not another user's attempts.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\privacy\provider
 */
final class provider_author_export_test extends \core_privacy\tests\provider_testcase {
    /**
     * An author without attempts gets the authored versions, and an empty
     * attempt list.
     *
     * @return void
     */
    public function test_export_for_an_author_without_attempts(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $generator->create_version(['elangid' => $elang->id, 'status' => 'published', 'usermodified' => $teacher->id]);
        $context = \context_module::instance($elang->cmid);

        provider::export_user_data(new approved_contextlist($teacher, 'mod_elang', [$context->id]));

        $data = writer::with_context($context)->get_data([get_string('pluginname', 'mod_elang')]);
        $this->assertSame([], $data->attempts);
        $this->assertCount(1, $data->authoredversions);
    }
}
