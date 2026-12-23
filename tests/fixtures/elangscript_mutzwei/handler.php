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

namespace elangscript_mutzwei;

/**
 * Handler class of a pretend elangscript subplugin "mutzwei" (a second one) for discovery tests.
 *
 * script_discovery_test registers the subplugin with core_component for the
 * length of one test; nothing else loads this file.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class handler implements \mod_elang\local\grading\script_handler {
    /**
     * The codes this pretend script claims.
     *
     * @return string[]
     */
    public function get_supported_codes(): array {
        return ['x-mutzwei'];
    }

    /**
     * Exact form: unchanged.
     *
     * @param string $text Raw text
     * @return string
     */
    public function normalise_for_exact(string $text): string {
        return $text;
    }

    /**
     * Reduced form: marked, so a test can see which handler reduced.
     *
     * @param string $text Raw text
     * @return string
     */
    public function normalise_for_word_recognised(string $text): string {
        return 'mutzwei:' . $text;
    }
}
