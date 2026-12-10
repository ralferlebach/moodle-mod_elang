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

namespace mod_elang\local\export;

/**
 * Cues without text leave no empty paragraph in the exports (#49 AK2).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\export\transcript_exporter
 */
final class transcript_blank_cues_test extends \advanced_testcase {
    /**
     * A blank cue between two others is skipped, masked or not.
     *
     * @return void
     */
    public function test_blank_cues_are_skipped(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id]);
        foreach (['Bonjour', "  \n ", 'Merci'] as $i => $text) {
            $generator->create_cue(['versionid' => $version->id, 'sortorder' => $i, 'transcript' => $text]);
        }

        $exporter = new transcript_exporter();
        $this->assertSame(['Bonjour', 'Merci'], $exporter->paragraphs((int) $version->id));
        $this->assertSame(['Bonjour', 'Merci'], $exporter->paragraphs((int) $version->id, false));
    }
}
