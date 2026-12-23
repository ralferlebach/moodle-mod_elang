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

namespace elangscript_good;

/**
 * A mocked elangscript subplugin whose handler is valid (script_handler_manager discovery test).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class handler implements \mod_elang\local\grading\script_handler {
    /**
     * The codes this script covers.
     *
     * @return string[]
     */
    public function get_supported_codes(): array {
        return ['XX', 'yy'];
    }

    /**
     * Exact normalisation.
     *
     * @param string $text The text
     * @return string
     */
    public function normalise_for_exact(string $text): string {
        return trim($text);
    }

    /**
     * Word-recognised reduction, marked so delegation is visible.
     *
     * @param string $text The text
     * @return string
     */
    public function normalise_for_word_recognised(string $text): string {
        return 'good:' . trim($text);
    }
}
