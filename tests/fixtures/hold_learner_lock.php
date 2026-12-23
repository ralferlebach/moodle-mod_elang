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

// First statement: never over HTTP, also in a git checkout below the web root
// (#60). Nothing is read, loaded or written before it.
// phpcs:ignore moodle.Files.MoodleInternal.MoodleInternalGlobalState -- the guard has to come before config.php.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

define('CLI_SCRIPT', true);
define('ABORT_AFTER_CONFIG', true);

require(__DIR__ . '/../../../../config.php');

if (count($argv) !== 3) {
    fwrite(STDERR, "Usage: php hold_learner_lock.php <lockname> <barrierdir>\n");
    exit(2);
}
[, $lockname, $barrierdir] = $argv;
// A learner lock, or the V1 lifecycle lock (#36/#37 tests).
if (!preg_match('/^(attempt_learner_\d+_\d+|v1_lifecycle)$/', $lockname) || !is_dir($barrierdir)) {
    fwrite(STDERR, "Refusing: unexpected lock name or missing barrier directory\n");
    exit(2);
}

require(__DIR__ . '/phpunit_child_bootstrap.php');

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
