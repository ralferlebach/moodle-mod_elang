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

use mod_elang\local\migration\v1_detector;
use mod_elang\local\migration\v1_migrator;

/**
 * Resumable, block-wise migration of every pending V1 activity — the
 * "Migration" step wrapped around the
 * per-activity unit of work v1_migrator already provides.
 *
 * Resumability is not implemented via a dedicated progress-tracking table:
 * v1_detector::pending_activity_ids() is itself the progress marker
 * (.2's `elang.currentversionid` check — an
 * activity that migrated successfully is never returned again, from this
 * task run or any later one, cron-restarted or not). Nothing here decides
 * what "pending" means; that stays entirely v1_detector's responsibility, so
 * the two can never drift apart on the definition.
 *
 * One execute() call processes at most BLOCK_SIZE activities
 * and, if pending activities
 * remain afterwards, queues another instance of itself to continue — an
 * adhoc task is expected to finish in bounded time per cron run, not to
 * migrate an entire large site in one execution.
 *
 * A single activity's own failure (an exception from
 * v1_migrator::migrate_activity(), for whatever reason) is caught, logged
 * via mtrace(), and does not stop the rest of the block — the task's job is
 * to make as much forward progress as the data allows, the same principle
 * v1_migrator itself already applies to individual cues/gaps/responses
 * within one activity.
 *
 * The task is queued from the migration admin page or the CLI script; the
 * separate verification step (v1_verifier) compares migrated content against the
 * source afterwards, and an administrator must sign it off (v1_signoff) before
 * the legacy data may be decommissioned.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class migrate_v1_activities_task extends \core\task\adhoc_task {
    /** @var int Default activities processed per execute() call, overridable via custom data. */
    public const DEFAULT_BLOCK_SIZE = 20;

    /**
     * Queue one instance of this task, ready to pick up wherever a previous
     * run (if any) left off — safe to call even while an instance is
     * already queued or running, since v1_detector::pending_activity_ids()
     * is re-queried at the start of every execute(), never assumed stale.
     *
     * Queued under the lifecycle lock (#37): the removal of the legacy data
     * checks for queued or running migrations under the same lock, so a
     * migration is either queued before that check (and blocks the removal)
     * or after the removal has run. Once the removal has started there is no
     * complete source left, and nothing is queued.
     *
     * @param int $blocksize Activities to process per execute() call
     * @param int $afterid Continue after this activity id; 0 starts from the beginning
     * @return void No return value.
     * @throws \moodle_exception When the removal of the legacy data has started, or the lock is busy
     */
    public static function queue(int $blocksize = self::DEFAULT_BLOCK_SIZE, int $afterid = 0): void {
        \mod_elang\local\migration\v1_lifecycle::with_lock(function () use ($blocksize, $afterid): void {
            if (\mod_elang\local\migration\v1_lifecycle::removal_started()) {
                throw new \moodle_exception('error_v1removalstarted', 'mod_elang');
            }
            $task = new self();
            $task->set_custom_data((object) ['blocksize' => $blocksize, 'afterid' => $afterid]);
            \core\task\manager::queue_adhoc_task($task);
        });
    }

    /**
     * The task's display name, shown in admin/tasklogs.php and similar.
     *
     * @return string The name.
     */
    public function get_name(): string {
        return get_string('task_migratev1activities', 'mod_elang');
    }

    /**
     * Process up to one block of pending activities, and re-queue if more remain.
     *
     * @return void No return value.
     */
    public function execute(): void {
        $blocksize = (int) ($this->get_custom_data()->blocksize ?? self::DEFAULT_BLOCK_SIZE);
        if ($blocksize < 1) {
            $blocksize = self::DEFAULT_BLOCK_SIZE;
        }

        if (!v1_detector::v1_tables_present()) {
            mtrace(get_string('migratev1_notablespresent', 'mod_elang'));

            return;
        }

        $afterid = (int) ($this->get_custom_data()->afterid ?? 0);
        $block = v1_detector::pending_activity_ids($blocksize, $afterid);
        if (empty($block)) {
            mtrace(get_string('migratev1_nonepending', 'mod_elang'));

            return;
        }

        $totalpending = v1_detector::count_pending_activities();
        mtrace(get_string('task_migratev1_block', 'mod_elang', (object) [
            'block' => count($block),
            'pending' => $totalpending,
        ]));

        $migrator = new v1_migrator();
        $succeeded = 0;
        $failed = 0;

        foreach ($block as $elangid) {
            try {
                $report = $migrator->migrate_activity($elangid);
                $succeeded++;
                mtrace(get_string('task_migratev1_migrated', 'mod_elang', (object) [
                    'id' => $elangid,
                    'cues' => $report->cuecount,
                    'gaps' => $report->gapcount,
                    'attempts' => $report->attemptcount,
                    'responses' => $report->responsecount,
                    'media' => $report->mediafilecount,
                    'posters' => $report->posterfilecount,
                    'parseerrors' => count($report->parseerrors),
                    'invalidlinks' => count($report->invalidlinks),
                    'orphaned' => count($report->orphanedresponses),
                ]));
            } catch (\Throwable $e) {
                $failed++;
                mtrace(get_string('task_migratev1_failed', 'mod_elang', (object) [
                    'id' => $elangid,
                    'message' => $e->getMessage(),
                ]));
            }
        }

        mtrace(get_string('task_migratev1_blockdone', 'mod_elang', (object) [
            'succeeded' => $succeeded,
            'failed' => $failed,
        ]));

        // The next block continues after this one. An activity that failed —
        // for instance because its legacy content does not pass the content
        // rules — stays unmigrated with the reason above in the task log, and
        // is not retried in an endless loop; a new run from the admin page
        // starts from the beginning again.
        $lastid = (int) max($block);
        if (!empty(v1_detector::pending_activity_ids(1, $lastid))) {
            mtrace(get_string('task_migratev1_requeued', 'mod_elang'));
            self::queue($blocksize, $lastid);
        }
    }
}
