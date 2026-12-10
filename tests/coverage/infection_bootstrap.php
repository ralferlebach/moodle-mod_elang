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
 * Class autoloading for Infection's own process (tests/coverage/mutation.sh).
 *
 * Infection reflects the classes it mutates. Moodle's classes are not in a
 * Composer autoloader, so this loads Moodle only as far as its class loader
 * (ABORT_AFTER_CONFIG: no database, no session). The tests themselves run in
 * separate PHPUnit processes with Moodle's normal PHPUnit bootstrap.
 *
 * Not part of the plugin: excluded from release archives by .gitattributes.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.RequireLogin.Missing
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// A git checkout puts this file under the web root. Reached over HTTP it must
// do nothing at all.
if (PHP_SAPI !== 'cli' || getenv('ELANG_MOODLE_ROOT') === false) {
    http_response_code(404);
    exit;
}
define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true);
require(getenv('ELANG_MOODLE_ROOT') . '/config.php');
