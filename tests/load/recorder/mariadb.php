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
 * Statement recorder for MariaDB.
 *
 * Part of the query-plan phase of tests/load/bench.php (#52): the site's own
 * database driver, plus a record of the SQL and parameters of every statement
 * it sends, exactly as sent. Loaded only by bench.php, on the PHPUnit site.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/recording.php');
require_once($CFG->libdir . '/dml/mariadb_native_moodle_database.php');

/**
 * Recording MariaDB driver.
 */
class elang_bench_mariadb_recorder extends mariadb_native_moodle_database {
    use elang_bench_recording;
}
