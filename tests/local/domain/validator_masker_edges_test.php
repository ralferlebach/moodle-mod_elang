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
 * Publishing refuses empty gaps; masking accepts gaps from any iterable (#49 AK2).
 *
 * A gap of length zero would be an input nobody can see, so the version is
 * not publishable; the masker hides the same ranges whether the gaps arrive
 * as an array or as a lazily read iterator (a recordset).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_validator
 * @covers     \mod_elang\local\domain\transcript_masker
 */
final class validator_masker_edges_test extends \advanced_testcase {
    /**
     * A gap without characters makes the version unpublishable.
     *
     * @return void
     */
    public function test_a_gap_of_length_zero_is_a_problem(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id]);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat dort', 'starttime' => 0,
            'endtime' => 1000]);
        $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat', 'charstart' => 3, 'charlength' => 0]);

        $problems = (new version_validator())->validate((int) $version->id);

        $this->assertCount(1, $problems);
        [$before, $after] = explode('@@', get_string('validate_nonpositivelength', 'mod_elang', '@@'));
        $this->assertStringStartsWith($before, $problems[0]);
        $this->assertStringEndsWith($after, $problems[0]);
    }

    /**
     * Gaps from an iterator are masked exactly like the same gaps in an array.
     *
     * @return void
     */
    public function test_masking_from_an_iterator(): void {
        $gaps = [(object) ['charstart' => 8, 'charlength' => 4, 'gapkey' => 'g2'],
            (object) ['charstart' => 3, 'charlength' => 4, 'gapkey' => 'g1']];

        $fromarray = transcript_masker::mask('Le chat dort', $gaps);
        $fromiterator = transcript_masker::mask('Le chat dort', new \ArrayIterator($gaps));

        $this->assertSame('Le {{gap:g1}} {{gap:g2}}', $fromarray);
        $this->assertSame($fromarray, $fromiterator);
    }
}
