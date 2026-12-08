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

namespace mod_elang\task;

use mod_elang\local\domain\attempt_manager;
use mod_elang\local\domain\learner_projection;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

/**
 * Durable retry of a learner's grade and completion projection (#42).
 *
 * Queued by attempt_manager when the projection after a finish or delete
 * fails (the attempt change itself has committed). Runs the same idempotent
 * learner_projection under the same learner lock; if it fails again, Moodle's
 * adhoc task retry with back-off runs it later. The custom data names only
 * the activity and the learner, so a deleted attempt does not stand in the
 * way of the retry.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class reconcile_learner_task extends \core\task\adhoc_task {
    /**
     * Queue a reconciliation, once per activity and learner.
     *
     * @param int $elangid The activity
     * @param int $userid The learner
     * @return void
     */
    public static function queue(int $elangid, int $userid): void {
        $task = new self();
        $task->set_custom_data(['elangid' => $elangid, 'userid' => $userid]);
        \core\task\manager::queue_adhoc_task($task, true);
    }

    /**
     * Reproject the learner's grade and completion.
     *
     * @return void
     */
    public function execute() {
        global $DB;

        $data = $this->get_custom_data();
        $elangid = (int) ($data->elangid ?? 0);
        $userid = (int) ($data->userid ?? 0);
        // The activity may have been deleted since; then there is nothing left
        // to project and the task is done.
        if (!$elangid || !$userid || !$DB->record_exists('elang', ['id' => $elangid])) {
            return;
        }
        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager()));
        $manager->reconcile_learner($elangid, $userid, learner_projection::for_attempt());
    }
}
