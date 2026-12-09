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
 * Shared start of the second processes the concurrency tests launch: connect
 * to the PHPUnit test site — never the real one — and refuse to run anywhere
 * but the CLI.
 *
 * Included by hold_learner_lock.php and learner_operation.php after they have
 * defined CLI_SCRIPT and ABORT_AFTER_CONFIG and required config.php.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if (PHP_SAPI !== 'cli' || !defined('CLI_SCRIPT')) {
    exit(2);
}

// Point at the PHPUnit site, never at the real one.
if (empty($CFG->phpunit_prefix) || empty($CFG->phpunit_dataroot)) {
    fwrite(STDERR, "No PHPUnit site configured\n");
    exit(2);
}
// The same overrides lib/phpunit/bootstrap.php applies.
$testsite = ['prefix' => $CFG->phpunit_prefix, 'dataroot' => $CFG->phpunit_dataroot];
foreach (['dbtype', 'dblibrary', 'dbhost', 'dbname', 'dbuser', 'dbpass', 'dboptions'] as $setting) {
    $override = 'phpunit_' . $setting;
    if (isset($CFG->$override)) {
        $testsite[$setting] = $CFG->$override;
    }
}
foreach ($testsite as $setting => $value) {
    $CFG->$setting = $value;
}
// Like lib/phpunit/bootstrap.php, keep only what config.php may set for the
// test site. Everything derived from the real site — above all its temp and
// cache directories with their class map — is dropped, so setup derives it
// from the test site's dataroot instead of reading the real site's caches.
$allowed = ['wwwroot', 'dataroot', 'dirroot', 'admin', 'directorypermissions', 'filepermissions',
    'dbtype', 'dblibrary', 'dbhost', 'dbname', 'dbuser', 'dbpass', 'prefix', 'dboptions',
    'proxyhost', 'proxyport', 'proxytype', 'proxyuser', 'proxypassword', 'proxybypass',
    'altcacheconfigpath', 'pathtogs', 'pathtophp', 'pathtodu', 'aspellpath', 'pathtodot',
    'pathtounoconv', 'alternative_file_system_class', 'pathtopython', 'routerconfigured'];
$productioncfg = (array) $CFG;
$CFG = new stdClass();
foreach ($productioncfg as $key => $value) {
    if (in_array($key, $allowed, true) || strpos($key, 'phpunit_') === 0 || strpos($key, 'behat_') === 0) {
        $CFG->{$key} = $value;
    }
}
$CFG->wwwroot = 'https://www.example.com/moodle';
// The debug settings the PHPUnit bootstrap forces for the test process.
$CFG->debug = E_ALL;
$CFG->debugdeveloper = true;
$CFG->debugdisplay = 1;
unset($productioncfg, $key, $value);
// Moodle 5.x already loads classes before ABORT_AFTER_CONFIG stops setup, so
// the class map of the real site may be in memory: start the component
// registry afresh, from the test site's cache directory.
if (class_exists(\core\component::class, false)) {
    \core\component::reset();
} else if (class_exists(\core_component::class, false)) {
    \core_component::reset();
}
define('ABORT_AFTER_CONFIG_CANCEL', true);
require($CFG->dirroot . '/lib/setup.php');

// Setup re-applies the values from config.php once it has connected. The lock
// factories derive their namespace from these settings, so put the test
// site's values back before asking for one.
foreach ($testsite as $setting => $value) {
    $CFG->$setting = $value;
}
if ($DB->get_prefix() !== $CFG->phpunit_prefix) {
    fwrite(STDERR, "Not connected to the PHPUnit site\n");
    exit(1);
}

// An uninitialised site would hand out the installation lock factory, which
// locks nothing; a test built on that would prove nothing.
if (during_initial_install() || !$DB->get_manager()->table_exists('config')) {
    fwrite(STDERR, "The PHPUnit site is not initialised\n");
    exit(1);
}
