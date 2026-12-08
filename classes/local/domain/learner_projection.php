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
 * Brings a learner's grade and completion in line with their attempts (#42).
 *
 * Computed from the activity and the learner alone — whatever attempts exist
 * right now — never from one attempt's record. That makes it idempotent and
 * order-independent: running it after a finish, after a delete, twice, or
 * later from the reconcile task always lands on the same state, so a
 * projection that failed half-way is repaired by simply running it again.
 *
 * attempt_manager runs it inside the learner lock after its write has
 * committed; it never starts a lock or a transaction of its own.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class learner_projection {
    /**
     * Recompute the learner's gradebook entry and completion state.
     *
     * @param int $elangid The activity
     * @param int $userid The learner
     * @return void
     */
    public static function project(int $elangid, int $userid): void {
        global $CFG, $DB;

        // Gradebook callbacks in lib.php are plain global functions, not
        // guaranteed to be loaded in an external-function or task context.
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        require_once($CFG->libdir . '/completionlib.php');

        $elang = $DB->get_record('elang', ['id' => $elangid], '*', MUST_EXIST);
        elang_update_grades($elang, $userid);

        // COMPLETION_UNKNOWN makes Moodle evaluate the custom rules from
        // scratch, so completion can also be withdrawn after a delete — a hint
        // of COMPLETION_COMPLETE would let a stale "complete" stand.
        $cm = get_coursemodule_from_instance('elang', $elangid, 0, false, MUST_EXIST);
        $completion = new \completion_info(get_course($cm->course));
        if ($completion->is_enabled($cm)) {
            $completion->update_state($cm, COMPLETION_UNKNOWN, $userid);
        }
    }

    /**
     * The projection in the shape attempt_manager takes: called with the
     * finished or deleted attempt, it reprojects that attempt's learner.
     *
     * @return callable
     */
    public static function for_attempt(): callable {
        return static function (\stdClass $attempt): void {
            self::project((int) $attempt->elangid, (int) $attempt->userid);
        };
    }
}
