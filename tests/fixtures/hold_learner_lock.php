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
 * Second process for the concurrency tests: holds one mod_elang lock between
 * two barrier files.
 *
 * Started by tests/local/domain/attempt_lock_test.php with
 * php hold_learner_lock.php <lockname> <barrierdir>. It connects to the PHPUnit
 * test site (phpunit_prefix, phpunit_dataroot), takes the lock, writes
 * <barrierdir>/acquired, waits until <barrierdir>/release exists, releases the
 * lock and writes <barrierdir>/released. The barrier files are the only
 * synchronisation; the short poll interval merely avoids a busy loop. It never
 * writes to the database and refuses to run outside the CLI.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true);

require(__DIR__ . '/../../../../config.php');

if (PHP_SAPI !== 'cli' || count($argv) !== 3) {
    fwrite(STDERR, "Usage: php hold_learner_lock.php <lockname> <barrierdir>\n");
    exit(2);
}
[, $lockname, $barrierdir] = $argv;
if (!preg_match('/^attempt_learner_\d+_\d+$/', $lockname) || !is_dir($barrierdir)) {
    fwrite(STDERR, "Refusing: unexpected lock name or missing barrier directory\n");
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

$lock = \core\lock\lock_config::get_lock_factory('mod_elang')->get_lock($lockname, 10);
if (!$lock) {
    fwrite(STDERR, "Could not obtain $lockname\n");
    exit(1);
}
file_put_contents($barrierdir . '/acquired', (string) getmypid());

$deadline = time() + 60;
while (!file_exists($barrierdir . '/release') && time() < $deadline) {
    usleep(20000);
}

$lock->release();
file_put_contents($barrierdir . '/released', (string) getmypid());
exit(0);
