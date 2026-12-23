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
 * savepoint (see v1_decommissioner and docs/dev/v1-legacy-exit.md).
 *
 * A removal that has not begun yet and cannot run now (blocked, changed
 * since the approval, lock busy) is only reported: the site keeps its data
 * and the next upgrade tries again. A removal that has begun — a DROP
 * journalled or done — and cannot go on is an upgrade error instead: the
 * exception keeps the savepoint from being reached, so the plugin version
 * stays and running the upgrade again resumes the same step (#37 AK2/AK4).
 *
 * @return void
 * @throws moodle_exception error_v1removalinterrupted_busy or _stale when a begun removal cannot go on
 */
function elang_upgrade_retire_v1_legacy_data(): void {
    $result = \mod_elang\local\migration\v1_decommissioner::run_from_upgrade();
    $listsep = get_string('listsep', 'langconfig') . ' ';
    if ($result->executed) {
        mtrace(get_string('upgrade_v1removed', 'mod_elang', implode($listsep, $result->dropped)));
        return;
    }
    if (!in_array($result->reason, ['blocked', 'stale', 'busy'], true)) {
        return;
    }
    $changed = implode($listsep, $result->changed);
    if ($result->reason !== 'blocked' && \mod_elang\local\migration\v1_decommission_journal::in_progress()) {
        throw new moodle_exception('error_v1removalinterrupted_' . $result->reason, 'mod_elang', '', $changed);
    }
    mtrace(get_string('upgrade_v1notremoved_' . $result->reason, 'mod_elang', $changed));
}

/**
 * Prepare the V1 lifecycle in the upgrade step 2026120805: send sign-offs
 * without a review digest back to review (#36 AK5). Reports what it changed.
 * An approval recorded in manifest format 1 (up to 2026120804) is never
 * carried over to the current format: format 1 bound neither the migrated
 * versions nor their media and settings, and what is left of the V1 sources
 * after a partial removal cannot prove them (#37 AK3). It stays as it is and
 * no longer matches, so a removal it began stops, and one it did not begin
 * needs a new approval.
 *
 * @return void
 */
function elang_upgrade_review_v1_signoffs(): void {
    $ids = \mod_elang\local\migration\v1_classifier::review_unproven_signoffs();
    if ($ids !== []) {
        mtrace(get_string('upgrade_v1signoffsreview', 'mod_elang', (object) [
            'count' => count($ids),
            'ids' => implode(get_string('listsep', 'langconfig') . ' ', $ids),
        ]));
    }
}
