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

namespace mod_elang\fixtures\coverage;

/**
 * Code no test includes, for tests/coverage_instrumentation_test.php (#49 AK1).
 *
 * The instrumentation must still list its outcomes, each with 0, so that a
 * file nothing loads lowers the figure instead of leaving the denominator.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class unloaded {
    /**
     * One if and one &&: four outcomes, none taken.
     *
     * @param int $value
     * @return bool
     */
    public static function check(int $value): bool {
        if ($value > 0 && $value < 5) {
            return true;
        }
        return false;
    }
}
