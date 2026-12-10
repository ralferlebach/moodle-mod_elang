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

namespace mod_elang\local\authoring;

/**
 * Incomplete gap rules (#49 AK2).
 *
 * A rule without a type is a programming error and says so; a word rule
 * without usable words blanks nothing; an every-nth rule without an
 * interval blanks every word.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\authoring\gap_rule_generator
 */
final class gap_rule_inputs_test extends \basic_testcase {
    /**
     * The three incomplete rules.
     *
     * @return void
     */
    public function test_incomplete_rules(): void {
        $generator = new gap_rule_generator();

        $this->assertSame([], $generator->generate('Le chat dort', ['type' => 'words']));
        $this->assertSame([], $generator->generate('Le chat dort', ['type' => 'words', 'words' => ['', '  ']]));
        $this->assertSame(['Le', 'chat', 'dort'], array_column(
            $generator->generate('Le chat dort', ['type' => 'everynth']),
            'solution'
        ));

        $this->expectException(\coding_exception::class);
        $this->expectExceptionMessage('(none)');
        $generator->generate('Le chat dort', []);
    }
}
