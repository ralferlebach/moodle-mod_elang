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
 * A restore logger that keeps the warnings, for the restore tests.
 *
 * The messages are kept in a static list: the restore controller serialises
 * itself, and its logger chain with it, between stages, so the instance that
 * logs is not the one the test created.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restore_warning_capture extends \base_logger {
    /** @var string[] The warnings, in the order they were logged. */
    public static $messages = [];

    /**
     * Restore a backup into a new course with user data, keeping the warnings
     * the restore logs. Shared by the restore tests.
     *
     * @param string $backupid The backup
     * @param int $userid The restoring user
     * @return array{0: int, 1: string[]} The new course id and the warnings
     */
    public static function restore_into_new_course(string $backupid, int $userid): array {
        global $CFG;
        require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
        $courseid = \restore_dbops::create_new_course('Restored', 'R' . random_string(6), 1);
        $rc = new \restore_controller(
            $backupid,
            $courseid,
            \backup::INTERACTIVE_NO,
            \backup::MODE_GENERAL,
            $userid,
            \backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(true);
        self::$messages = [];
        $logger = $rc->get_logger();
        while ($logger->get_next() !== null) {
            $logger = $logger->get_next();
        }
        $logger->set_next(new self(\backup::LOG_WARNING));
        if (!$rc->execute_precheck()) {
            $rc->destroy();
            throw new \coding_exception('restore precheck failed');
        }
        $rc->execute_plan();
        $rc->destroy();

        return [$courseid, self::$messages];
    }

    /**
     * Keep one message if it is a warning.
     *
     * @param string $message The message
     * @param int $level Its level
     * @param array|null $options Unused
     * @return bool
     */
    protected function action($message, $level, $options = null) {
        if ($level === \backup::LOG_WARNING) {
            self::$messages[] = $message;
        }
        return true;
    }
}
