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
 * Second process for the concurrency tests that performs a real learner
 * operation (#42): start (which re-pins an untouched attempt), submit, hint,
 * finish or delete, through attempt_manager on the PHPUnit test site.
 *
 * php learner_operation.php <barrierdir> <name> <op> <id> [<userid|gapid> [<text>]] [--pause]
 *
 * Protocol, all through files in <barrierdir>: writes <name>-ready and waits
 * for <name>-go; writes <name>-trying and runs the operation; as soon as it holds the learner lock it
 * appends "<name> locked" to <barrierdir>/log and, with --pause, writes
 * <name>-inside and waits for <name>-continue before doing any work; right
 * before it gives the lock up — still holding it — it appends
 * "<name> released"; at the end it writes <name>-result as JSON
 * (ok, error code, attempt id, version id). The barrier files are the only
 * synchronisation; the poll interval merely avoids a busy loop.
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
$ops = ['start' => 5, 'submit' => 6, 'hint' => 5, 'finish' => 4, 'delete' => 4];
if (
    count($args) < 4 || !isset($ops[$args[2]]) || count($args) !== $ops[$args[2]]
    || !is_dir($args[0]) || !preg_match('/^[a-z0-9]{1,20}$/', $args[1]) || !ctype_digit($args[3])
    || (isset($args[4]) && !ctype_digit($args[4]))
) {
    fwrite(STDERR, "Usage: php learner_operation.php <barrierdir> <name> <op> <id> [<userid|gapid> [<text>]] [--pause]\n");
    exit(2);
}
[$barrierdir, $name, $op] = $args;
$id = (int) $args[3];
$second = (int) ($args[4] ?? 0);
$text = (string) ($args[5] ?? '');

require(__DIR__ . '/phpunit_child_bootstrap.php');

/**
 * Wait for a barrier file; give up after a minute so a broken test cannot hang.
 *
 * @param string $file The file
 * @return void
 */
function elang_wait_for(string $file): void {
    $deadline = time() + 60;
    while (!file_exists($file) && time() < $deadline) {
        usleep(10000);
    }
}

$log = $barrierdir . '/log';
file_put_contents("$barrierdir/$name-ready", (string) getmypid());
elang_wait_for("$barrierdir/$name-go");
file_put_contents("$barrierdir/$name-trying", '1');

$onlock = function (string $resource, bool $held) use ($barrierdir, $name, $log, $pause): void {
    if (!$held) {
        // Logged while the lock is still held: whoever logs "locked" next
        // cannot have had it before this line was written.
        file_put_contents($log, "$name released\n", FILE_APPEND | LOCK_EX);
        return;
    }
    file_put_contents($log, "$name locked\n", FILE_APPEND | LOCK_EX);
    if ($pause) {
        file_put_contents("$barrierdir/$name-inside", '1');
        elang_wait_for("$barrierdir/$name-continue");
    }
};
$manager = new \mod_elang\local\domain\attempt_manager(
    new \mod_elang\local\grading\answer_evaluator(new \mod_elang\local\grading\script_handler_manager()),
    30,
    $onlock
);
$projection = \mod_elang\local\domain\learner_projection::for_attempt();

$result = ['ok' => true, 'error' => '', 'attemptid' => 0, 'versionid' => 0];
try {
    switch ($op) {
        case 'start':
            $published = (new \mod_elang\local\domain\version_manager())->get_published($id);
            $attempt = $manager->start_attempt($id, $second, (int) $published->id);
            break;
        case 'submit':
            $manager->submit_response($id, $second, $text);
            $attempt = $DB->get_record('elang_attempt', ['id' => $id]);
            break;
        case 'hint':
            $manager->request_hint($id, $second);
            $attempt = $DB->get_record('elang_attempt', ['id' => $id]);
            break;
        case 'finish':
            $attempt = $manager->finish_attempt($id, $projection);
            break;
        case 'delete':
            $attempt = $manager->delete_attempt($id, $projection);
            break;
    }
    $result['attemptid'] = (int) ($attempt->id ?? 0);
    $result['versionid'] = (int) ($attempt->versionid ?? 0);
} catch (\moodle_exception $e) {
    $result = ['ok' => false, 'error' => $e->errorcode, 'attemptid' => 0, 'versionid' => 0];
}
file_put_contents("$barrierdir/$name-result", json_encode($result));
exit(0);
