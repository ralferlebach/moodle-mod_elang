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
 * How many attempts a learner has and when the solution is theirs (#39).
 *
 * The single authority for both questions: start_attempt() asks can_start()
 * inside the learner lock, and elang_can_export_solution() asks
 * solution_released() for exactly the version it is about to export.
 *
 * Two kinds of use are deliberately different policies:
 *
 * - Practice (formative): unlimited attempts, or a solution released after
 *   any finished attempt. Reading the solution and trying again is the point.
 * - Graded (summative): a limited number of attempts, and with
 *   solutionrelease = 'final' the solution only once the learner cannot start
 *   another one. Since the grade is the best finished attempt, nothing that
 *   happens after the release can change it.
 *
 * The hint that reveals one gap's solution (with its penalty) is a separate,
 * intended didactic function and is not affected.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class attempt_policy {
    /** @var string Solution after any finished attempt on the exported version. */
    public const RELEASE_FINISHED = 'finished';

    /** @var string Solution only once no further attempt can be started. */
    public const RELEASE_FINAL = 'final';

    /** @var int[] The attempt limits the activity settings offer; 0 = unlimited. */
    public const LIMITS = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9, 10];

    /**
     * The release modes.
     *
     * @return string[]
     */
    public static function releases(): array {
        return [self::RELEASE_FINISHED, self::RELEASE_FINAL];
    }

    /**
     * How many attempts a learner has started at an activity, in any state.
     *
     * @param int $elangid The activity
     * @param int $userid The learner
     * @return int
     */
    public static function attempts_used(int $elangid, int $userid): int {
        global $DB;

        return $DB->count_records('elang_attempt', ['elangid' => $elangid, 'userid' => $userid]);
    }

    /**
     * Whether the learner has an attempt in progress.
     *
     * @param int $elangid The activity
     * @param int $userid The learner
     * @return bool
     */
    public static function has_attempt_in_progress(int $elangid, int $userid): bool {
        global $DB;

        return $DB->record_exists('elang_attempt', [
            'elangid' => $elangid,
            'userid' => $userid,
            'state' => attempt_manager::STATE_INPROGRESS,
        ]);
    }

    /**
     * Whether the learner may start a new attempt (resuming one is always allowed).
     *
     * @param \stdClass $elang The activity record, carrying attemptlimit
     * @param int $userid The learner
     * @return bool
     */
    public static function can_start(\stdClass $elang, int $userid): bool {
        $limit = (int) ($elang->attemptlimit ?? 0);

        return $limit === 0 || self::attempts_used((int) $elang->id, $userid) < $limit;
    }

    /**
     * Whether the learner has used every allowed attempt and has none open.
     *
     * @param \stdClass $elang The activity record
     * @param int $userid The learner
     * @return bool False for an activity with unlimited attempts
     */
    public static function attempts_exhausted(\stdClass $elang, int $userid): bool {
        return (int) ($elang->attemptlimit ?? 0) > 0
            && !self::can_start($elang, $userid)
            && !self::has_attempt_in_progress((int) $elang->id, $userid);
    }

    /**
     * Whether 'aftersubmission' releases the solution of one version to a learner.
     *
     * Bound to that exact version: a finished attempt at an earlier version
     * releases nothing of a newer one. With RELEASE_FINAL the learner must in
     * addition have used every allowed attempt and have none in progress, so
     * no attempt can follow the release.
     *
     * @param \stdClass $elang The activity record, carrying solutionrelease and attemptlimit
     * @param int $userid The learner
     * @param int $versionid The version whose solution would be exported
     * @return bool
     */
    public static function solution_released(\stdClass $elang, int $userid, int $versionid): bool {
        global $DB;

        $finished = $DB->record_exists('elang_attempt', [
            'elangid' => (int) $elang->id,
            'userid' => $userid,
            'versionid' => $versionid,
            'state' => attempt_manager::STATE_FINISHED,
        ]);
        if (!$finished) {
            return false;
        }
        if (($elang->solutionrelease ?? self::RELEASE_FINISHED) !== self::RELEASE_FINAL) {
            return true;
        }

        return self::attempts_exhausted($elang, $userid);
    }

    /**
     * Whether the settings let a learner read the solution and then improve
     * the grade with a further attempt (the grade is the best finished
     * attempt). True for a graded activity that hands out the solution
     * 'always', or 'aftersubmission' while further attempts remain possible
     * (unlimited, or more than one with release after any finished attempt).
     * Teachers are warned; the combination stays allowed, because practice
     * activities want exactly this.
     *
     * @param \stdClass $elang The activity record
     * @return bool
     */
    public static function grading_at_risk(\stdClass $elang): bool {
        if ((int) ($elang->grade ?? 0) === 0) {
            return false;
        }
        $solution = (string) ($elang->solutionavailability ?? 'never');
        if ($solution === 'always') {
            return true;
        }
        if ($solution !== 'aftersubmission') {
            return false;
        }
        $limit = (int) ($elang->attemptlimit ?? 0);
        if (($elang->solutionrelease ?? self::RELEASE_FINISHED) === self::RELEASE_FINAL) {
            return $limit === 0;
        }

        return $limit !== 1;
    }
}
