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
 * Runs two real operations in two processes against each other, for the
 * concurrency tests (#37, #43). Both child scripts follow one protocol, all
 * through files in a barrier directory: <name>-ready, then wait for
 * <name>-go; <name>-trying; on taking the lock append "<name> locked" to
 * log and, with --pause, write <name>-inside and wait for <name>-continue;
 * append "<name> released" while still holding the lock; finally write
 * <name>-result as JSON.
 *
 * The first operation takes the lock and is held at the barrier; the second
 * is started meanwhile and has to wait for the same lock; then the first goes
 * on. The log proves that they never overlapped.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class barrier_race {
    /**
     * Run the race.
     *
     * @param \advanced_testcase $test The test, for its assertions
     * @param string $script The child script
     * @param string[] $first The operation that gets the lock first, with its arguments
     * @param string[] $second The operation started while the first holds the lock
     * @return array{0: array, 1: array} The two results
     */
    public static function run(\advanced_testcase $test, string $script, array $first, array $second): array {
        $dir = make_request_directory();
        $a = self::launch($test, $script, $dir, 'first', array_merge($first, ['--pause']));
        $b = self::launch($test, $script, $dir, 'second', $second);
        touch("$dir/first-go");
        self::wait_for($test, "$dir/first-inside");
        touch("$dir/second-go");
        self::wait_for($test, "$dir/second-trying");
        // The second operation is at the lock now; it must not get it.
        usleep(300000);
        $test->assertSame("first locked\n", file_get_contents("$dir/log"));
        touch("$dir/first-continue");
        $results = [];
        foreach (['first' => $a, 'second' => $b] as $name => [$process, $pipes]) {
            $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
            foreach ($pipes as $pipe) {
                fclose($pipe);
            }
            $test->assertSame(0, proc_close($process), $output);
            self::wait_for($test, "$dir/$name-result");
            $results[] = json_decode(file_get_contents("$dir/$name-result"), true);
        }
        $test->assertSame("first locked\nfirst released\nsecond locked\nsecond released\n", file_get_contents("$dir/log"));

        return $results;
    }

    /**
     * Start one operation; it waits for its go file.
     *
     * @param \advanced_testcase $test The test
     * @param string $script The child script
     * @param string $dir The barrier directory
     * @param string $name Its name in the log
     * @param string[] $op The operation and its arguments
     * @return array [process, pipes]
     */
    private static function launch(\advanced_testcase $test, string $script, string $dir, string $name, array $op): array {
        $command = array_merge([PHP_BINARY, $script, $dir, $name], $op);
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $test->assertIsResource($process);
        self::wait_for($test, "$dir/$name-ready");

        return [$process, $pipes];
    }

    /**
     * Wait for a barrier file, at most a minute.
     *
     * @param \advanced_testcase $test The test
     * @param string $file The file
     * @return void
     */
    private static function wait_for(\advanced_testcase $test, string $file): void {
        $deadline = microtime(true) + 60;
        while (!file_exists($file) && microtime(true) < $deadline) {
            usleep(10000);
        }
        $test->assertFileExists($file);
    }
}
