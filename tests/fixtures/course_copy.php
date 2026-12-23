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

namespace mod_elang\fixtures;

/**
 * Back a course up and restore it into a new course, for tests that only
 * need to know that this still works.
 *
 * A plain class with a static method, loaded with require_once() from
 * setUpBeforeClass() (see attempt_test_fixture).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class course_copy {
    /**
     * Back a course up and restore it into a new course, without user data.
     *
     * @param \stdClass $course The course
     * @param int $userid Who runs it
     * @return int The new course id
     * @throws \coding_exception When the restore precheck fails
     */
    public static function backup_and_restore(\stdClass $course, int $userid): int {
        return self::copy($course, $userid, 'import');
    }

    /**
     * Back a course up with its user data (attempts, responses, grades,
     * completion) and restore it into a new course, as a full course backup
     * does.
     *
     * @param \stdClass $course The course
     * @param int $userid Who runs it
     * @return int The new course id
     * @throws \coding_exception When the restore precheck fails
     */
    public static function backup_and_restore_with_users(\stdClass $course, int $userid): int {
        return self::copy($course, $userid, 'general');
    }

    /**
     * The copy.
     *
     * @param \stdClass $course The course
     * @param int $userid Who runs it
     * @param string $kind import (no user data) or general (with user data)
     * @return int The new course id
     */
    private static function copy(\stdClass $course, int $userid, string $kind): int {
        global $CFG;

        $userdata = $kind === 'general';
        require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $CFG->backup_file_logger_level = \backup::LOG_NONE;
        $bc = new \backup_controller(
            \backup::TYPE_1COURSE,
            $course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $userdata ? \backup::MODE_GENERAL : \backup::MODE_IMPORT,
            $userid
        );
        if ($userdata) {
            $bc->get_plan()->get_setting('users')->set_value(true);
        }
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        if ($userdata) {
            // A general backup ends as a .mbz in the file area, its working
            // directory gone: unpack it where the restore expects it.
            $file = $bc->get_results()['backup_destination'];
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($backupid));
            $file->delete();
        }
        $bc->destroy();
        $newcourseid = \restore_dbops::create_new_course('Restored', 'REST' . $course->id, $course->category);
        $rc = new \restore_controller(
            $backupid,
            $newcourseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $userid,
            \backup::TARGET_NEW_COURSE
        );
        if ($userdata) {
            $rc->get_plan()->get_setting('users')->set_value(true);
        }
        if (!$rc->execute_precheck()) {
            throw new \coding_exception('restore precheck failed: ' . json_encode($rc->get_precheck_results()));
        }
        $rc->execute_plan();
        $rc->destroy();

        return $newcourseid;
    }
}
