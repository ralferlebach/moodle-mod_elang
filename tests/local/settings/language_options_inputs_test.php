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

namespace mod_elang\local\settings;

/**
 * Allowed languages the site does not know are not offered (#49 AK2).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\settings\language_options
 */
final class language_options_inputs_test extends \advanced_testcase {
    /**
     * An unknown code in the allowed list is left out, known ones stay.
     *
     * @return void
     */
    public function test_unknown_allowed_codes_are_left_out(): void {
        $options = language_options::form_options('', 'fr, xx-unknown ,de');

        $this->assertArrayHasKey('fr', $options);
        $this->assertArrayHasKey('de', $options);
        $this->assertArrayNotHasKey('xx-unknown', $options);
    }
}
