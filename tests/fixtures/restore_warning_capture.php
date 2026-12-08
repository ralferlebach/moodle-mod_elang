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
