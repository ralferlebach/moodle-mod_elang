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
 * Runtime half of the PHP branch measurement (tests/coverage/branches.php).
 *
 * Only ever loaded by code that branches.php has instrumented — a copy of the
 * plugin inside a CI or local test site, never a release or the checkout.
 * Every probe returns the value it was given unchanged, so the instrumented
 * code decides exactly as the original. Counts are kept in memory and written
 * once per process, at shutdown, as one JSON file into the directory named by
 * ELANG_BRANCH_DIR; without that variable nothing is recorded or written.
 *
 * Not part of the plugin: excluded from release archives by .gitattributes.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Loaded before Moodle by instrumented files: no config.php, no MOODLE_INTERNAL.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

if (!class_exists('mod_elang_branch_probe', false)) {
    /**
     * Branch outcome counters.
     *
     * @package    mod_elang
     * @copyright  2026 Ralf Erlebach
     * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
     */
    final class mod_elang_branch_probe {
        /** @var array<string,int> "file|id|outcome" => count */
        private static $hits = [];
        /** @var string|null directory to write to; null: not recording */
        private static $dir = null;
        /** @var bool whether the environment was read */
        private static $started = false;

        /**
         * A two-way decision (if, elseif, while, for, ternary): outcome 0 true, 1 false.
         *
         * @param string $file file key from the instrumentation map
         * @param int $id decision id
         * @param mixed $value the condition, unchanged
         * @return mixed $value
         */
        public static function d(string $file, int $id, $value) {
            self::count($file, $id, $value ? 0 : 1);
            return $value;
        }

        /**
         * The left operand of && or and: outcome 0 the right operand runs, 1 it is skipped.
         *
         * @param string $file file key
         * @param int $id decision id
         * @param mixed $value the left operand, unchanged
         * @return mixed $value
         */
        public static function a(string $file, int $id, $value) {
            self::count($file, $id, $value ? 0 : 1);
            return $value;
        }

        /**
         * The left operand of || or or: outcome 0 the right operand runs, 1 it is skipped.
         *
         * @param string $file file key
         * @param int $id decision id
         * @param mixed $value the left operand, unchanged
         * @return mixed $value
         */
        public static function o(string $file, int $id, $value) {
            self::count($file, $id, $value ? 1 : 0);
            return $value;
        }

        /**
         * A branch that is taken when this runs (case, catch, match arm, right side of ??).
         *
         * @param string $file file key
         * @param int $id decision id
         * @param int $outcome outcome index
         * @param mixed $value passed through unchanged (match arm body, ?? right side)
         * @return mixed $value
         */
        public static function t(string $file, int $id, int $outcome, $value = null) {
            self::count($file, $id, $outcome);
            return $value;
        }

        /**
         * Record one outcome.
         *
         * @param string $file file key
         * @param int $id decision id
         * @param int $outcome outcome index
         * @return void
         */
        private static function count(string $file, int $id, int $outcome): void {
            if (!self::$started) {
                self::$started = true;
                $dir = getenv('ELANG_BRANCH_DIR');
                if (is_string($dir) && $dir !== '' && is_dir($dir) && is_writable($dir)) {
                    self::$dir = $dir;
                    register_shutdown_function([self::class, 'flush']);
                }
            }
            if (self::$dir === null) {
                return;
            }
            $key = $file . '|' . $id . '|' . $outcome;
            self::$hits[$key] = (self::$hits[$key] ?? 0) + 1;
        }

        /**
         * Write this process's counts.
         *
         * @return void
         */
        public static function flush(): void {
            if (self::$hits === [] || self::$dir === null) {
                return;
            }
            $name = self::$dir . '/' . getmypid() . '-' . bin2hex(random_bytes(6)) . '.json';
            file_put_contents($name, json_encode(self::$hits), LOCK_EX);
            self::$hits = [];
        }
    }
}
