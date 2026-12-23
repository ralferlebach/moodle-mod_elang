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
 * Second process for the concurrency tests of the V1 lifecycle (#36, #37):
 * performs one real lifecycle step on the PHPUnit test site.
 *
 * php v1_operation.php <barrierdir> <name> <op> [<arg>...] [--pause]
 *
 *   signoff <elangid> <userid> <digest>   v1_signoff::approve()
 *   approve <userid>                      v1_decommissioner::approve()
 *   revoke                                v1_decommissioner::revoke()
 *   run                                   v1_decommissioner::run_from_upgrade()
 *   queue                                 migrate_v1_activities_task::queue()
 *
 * Protocol, all through files in <barrierdir>: writes <name>-ready and waits
 * for <name>-go; writes <name>-trying and runs the step; as soon as it holds
 * the lifecycle lock it appends "<name> locked" to <barrierdir>/log and, with
 * --pause, writes <name>-inside and waits for <name>-continue before doing
 * any work; right before it gives the lock up — still holding it — it
 * appends "<name> released"; at the end it writes <name>-result as JSON
 * (ok, error code, value). The barrier files are the only synchronisation.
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

$args = array_slice($argv, 1);
$pause = in_array('--pause', $args, true);
$args = array_values(array_diff($args, ['--pause']));
// Number of arguments, directory and name included.
$ops = ['signoff' => 6, 'approve' => 4, 'revoke' => 3, 'run' => 3, 'queue' => 3];
if (
    count($args) < 3 || !isset($ops[$args[2]]) || count($args) !== $ops[$args[2]]
    || !is_dir($args[0]) || !preg_match('/^[a-z0-9]{1,20}$/', $args[1])
    || (isset($args[3]) && !ctype_digit($args[3])) || (isset($args[4]) && !ctype_digit($args[4]))
    || (isset($args[5]) && !preg_match('/^[0-9a-f]{64}$/', $args[5]))
) {
    fwrite(STDERR, "Usage: php v1_operation.php <barrierdir> <name> <op> [<arg>...] [--pause]\n");
    exit(2);
}
[$barrierdir, $name, $op] = $args;

require(__DIR__ . '/phpunit_child_bootstrap.php');

/**
 * Wait for a barrier file; give up after a minute so a broken test cannot hang.
 *
 * @param string $file The file
 * @return void
 */
function elang_v1_wait_for(string $file): void {
    $deadline = time() + 60;
    while (!file_exists($file) && time() < $deadline) {
        usleep(10000);
    }
}

$log = $barrierdir . '/log';
file_put_contents("$barrierdir/$name-ready", (string) getmypid());
elang_v1_wait_for("$barrierdir/$name-go");
file_put_contents("$barrierdir/$name-trying", '1');

\mod_elang\local\migration\v1_lifecycle::$onlock = function (bool $held) use ($barrierdir, $name, $log, $pause): void {
    if (!$held) {
        file_put_contents($log, "$name released\n", FILE_APPEND | LOCK_EX);
        return;
    }
    file_put_contents($log, "$name locked\n", FILE_APPEND | LOCK_EX);
    if ($pause) {
        file_put_contents("$barrierdir/$name-inside", '1');
        elang_v1_wait_for("$barrierdir/$name-continue");
    }
};

$result = ['ok' => true, 'error' => '', 'value' => null];
try {
    switch ($op) {
        case 'signoff':
            \mod_elang\local\migration\v1_signoff::approve((int) $args[3], (int) $args[4], $args[5]);
            break;
        case 'approve':
            $result['value'] = \mod_elang\local\migration\v1_decommissioner::approve((int) $args[3])->digest;
            break;
        case 'revoke':
            $result['value'] = \mod_elang\local\migration\v1_decommissioner::revoke();
            break;
        case 'run':
            $result['value'] = \mod_elang\local\migration\v1_decommissioner::run_from_upgrade()->reason;
            break;
        case 'queue':
            \mod_elang\task\migrate_v1_activities_task::queue();
            break;
    }
} catch (\moodle_exception $e) {
    $result = ['ok' => false, 'error' => $e->errorcode, 'value' => null];
}
file_put_contents("$barrierdir/$name-result", json_encode($result));
exit(0);
