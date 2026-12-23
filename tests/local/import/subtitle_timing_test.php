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

namespace mod_elang\local\import;

/**
 * Timestamps the importer accepts and refuses (#49 AK2).
 *
 * Minutes and seconds without milliseconds are whole seconds; a timestamp
 * with too many fields or digits is not guessed at: its block is skipped
 * with a warning naming the line, and the other cues are imported.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\import\subtitle_parser
 */
final class subtitle_timing_test extends \advanced_testcase {
    /**
     * Whole-second timestamps parse; malformed ones are reported.
     *
     * @return void
     */
    public function test_timestamps(): void {
        $this->resetAfterTest();
        $vtt = "WEBVTT\n\n01:02 --> 01:04\nBonjour\n\n00:00:01:00.000 --> 00:00:02.000\nWrong\n\n"
            . "00:00:05.5 --> 00:00:06.25\nMerci\n";

        $result = (new subtitle_parser())->parse($vtt);

        $this->assertCount(2, $result->cues);
        $this->assertSame([62000, 64000], [$result->cues[0]->starttime, $result->cues[0]->endtime]);
        $this->assertSame([5500, 6250], [$result->cues[1]->starttime, $result->cues[1]->endtime]);
        $this->assertSame([get_string('import_badtiming', 'mod_elang', '00:00:01:00.000 --> 00:00:02.000')], $result->warnings);
    }
}
