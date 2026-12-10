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

namespace mod_elang\local\player;

/**
 * A custom character set that is not valid UTF-8 offers nothing (#47 AK4, #49 AK2).
 *
 * The keyboard shows exactly the characters a teacher entered, without
 * whitespace and duplicates; bytes that are no characters are not split into
 * garbage keys.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\player\special_characters
 */
final class special_characters_inputs_test extends \basic_testcase {
    /**
     * Valid, whitespace-only and invalid custom sets.
     *
     * @return void
     */
    public function test_custom_sets(): void {
        $this->assertSame(['é', 'è', 'ß'], special_characters::resolve('fr', "é è\téß"));
        $this->assertSame(special_characters::for_language('fr'), special_characters::resolve('fr', "  \n"));
        $this->assertSame([], special_characters::resolve('fr', "\xff\xfe"));
    }
}
