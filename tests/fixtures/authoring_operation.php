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
 * Second process for the authoring concurrency tests (#43): one real draft
 * operation on the PHPUnit test site, through version_manager.
 *
 * php authoring_operation.php <barrierdir> <name> <op> <arg>... [--pause]
 *
 *   media <elangid> <draftid> <revision> <publishedid> <n>
 *                                              set_activity_media() with https://example.org/<n>.mp4
 *   publish <versionid> <revision>             publish()
 *   save <versionid> <revision> <solution>     save_draft_cues() of the one test cue
 *
 * Protocol: tests/fixtures/barrier_race.php. The result JSON carries ok,
 * the error code and the draft revision after the operation.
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
$ops = ['media' => 8, 'publish' => 5, 'save' => 6];
$numeric = array_slice($args, 3, ($args[2] ?? '') === 'save' ? 2 : 5);
if (
    count($args) < 3 || !isset($ops[$args[2]]) || count($args) !== $ops[$args[2]]
    || !is_dir($args[0]) || !preg_match('/^[a-z0-9]{1,20}$/', $args[1])
    || array_filter($numeric, fn($value) => !ctype_digit($value))
    || (($args[2] === 'save') && !preg_match('/^[a-z]{1,20}$/', $args[5]))
) {
    fwrite(STDERR, "Usage: php authoring_operation.php <barrierdir> <name> <op> <arg>... [--pause]\n");
    exit(2);
}
[$barrierdir, $name, $op] = $args;

require(__DIR__ . '/phpunit_child_bootstrap.php');
require_once(__DIR__ . '/authoring_test_fixture.php');

/**
 * Wait for a barrier file; give up after a minute so a broken test cannot hang.
 *
 * @param string $file The file
 * @return void
 */
function elang_authoring_wait_for(string $file): void {
    $deadline = time() + 60;
    while (!file_exists($file) && time() < $deadline) {
        usleep(10000);
    }
}

$log = $barrierdir . '/log';
file_put_contents("$barrierdir/$name-ready", (string) getmypid());
elang_authoring_wait_for("$barrierdir/$name-go");
file_put_contents("$barrierdir/$name-trying", '1');

\mod_elang\local\domain\version_manager::$onlock = function (bool $held) use ($barrierdir, $name, $log, $pause): void {
    if (!$held) {
        file_put_contents($log, "$name released\n", FILE_APPEND | LOCK_EX);
        return;
    }
    file_put_contents($log, "$name locked\n", FILE_APPEND | LOCK_EX);
    if ($pause) {
        file_put_contents("$barrierdir/$name-inside", '1');
        elang_authoring_wait_for("$barrierdir/$name-continue");
    }
};

\core\session\manager::set_user(get_admin());
$manager = new \mod_elang\local\domain\version_manager();
$result = ['ok' => true, 'error' => '', 'revision' => 0];
try {
    switch ($op) {
        case 'media':
            $version = $manager->set_activity_media((int) $args[3], (int) $args[4], (int) $args[5], (int) $args[6], [
                'kind' => 'url',
                'url' => 'https://example.org/' . (int) $args[7] . '.mp4',
            ]);
            break;
        case 'publish':
            $version = $manager->publish((int) $args[3], null, (int) $args[4]);
            break;
        case 'save':
            $version = $manager->save_draft_cues(
                (int) $args[3],
                \mod_elang\fixtures\authoring_test_fixture_builder::payload($args[5]),
                [],
                (int) $args[4]
            );
            break;
    }
    $result['revision'] = (int) $version->revision;
} catch (\moodle_exception $e) {
    $result = ['ok' => false, 'error' => $e->errorcode, 'revision' => 0];
}
file_put_contents("$barrierdir/$name-result", json_encode($result));
exit(0);
