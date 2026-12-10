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
 * Helpers for db/upgrade.php.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Carry out an approved removal of the V1 legacy data, if there is one, and
 * report the outcome. Called inside the newest upgrade step, before its
 * savepoint (see v1_decommissioner).
 *
 * @return void
 */
function elang_upgrade_retire_v1_legacy_data(): void {
    $result = \mod_elang\local\migration\v1_decommissioner::run_from_upgrade();
    $listsep = get_string('listsep', 'langconfig') . ' ';
    if ($result->executed) {
        mtrace(get_string('upgrade_v1removed', 'mod_elang', implode($listsep, $result->dropped)));
    } else if (in_array($result->reason, ['blocked', 'stale', 'busy'], true)) {
        mtrace(get_string('upgrade_v1notremoved_' . $result->reason, 'mod_elang', implode($listsep, $result->changed)));
    }
}
