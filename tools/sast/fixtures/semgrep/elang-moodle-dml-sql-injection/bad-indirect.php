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

/**
 * Fixture: the SQL is built in several steps; the dynamic value enters two
 * assignments before the call ("indirect concatenation").
 *
 * Deliberately insecure or deliberately safe code for the SAST rule tests
 * (#54 DoD2, tools/sast/run.sh fixtures). Never loaded; tools/ is not part
 * of the release.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The unsafe form.
 *
 * @param string $state A caller-supplied state
 * @return int
 */
function fixture_bad_indirect(string $state): int {
    global $DB;
    $where = 'elangid = ?';
    $where .= " AND state = '" . $state . "'";
    $sql = "SELECT COUNT(1) FROM {elang_attempt} WHERE " . $where;
    return $DB->count_records_sql($sql, [1]);
}
