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
 * Start one of the plugin's command-line scripts through include, for a coverage run (#49).
 *
 * Usage: php cli_launcher.php <.../mod/elang/cli/<script>.php> [options of the script...]
 *
 * Branches are measured by serving an instrumented copy of a file when it is
 * included (branch_include.php, loaded by prepend.php). PHP's CLI opens the
 * script named on its command line before auto_prepend_file runs, so a script
 * started directly is always the uninstrumented original: its lines are
 * measured, its branches are not. This launcher includes the script instead,
 * at top level, with the argv it would have had when started directly, so
 * the script runs unchanged in the global scope and through the include path
 * that serves the instrumented copy. Exit status and output are the script's.
 *
 * Only the Behat step that runs the CLI scripts uses it, and only in a
 * coverage run (tests/behat/behat_mod_elang_cli.php); otherwise the scripts
 * are started directly. It refuses anything but a script in the plugin's
 * cli/ directory and refuses to run outside the CLI.
 *
 * Not part of the plugin: excluded from release archives by .gitattributes.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Runs before Moodle: the script it starts includes config.php itself.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

// First statement: never over HTTP, also in a git checkout below the web root
// (#60). Nothing is read, loaded or written before it.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if ($argc < 2) {
    fwrite(STDERR, "Usage: php cli_launcher.php <.../mod/elang/cli/<script>.php> [options...]\n");
    exit(2);
}

$elangcoveragescript = realpath($argv[1]);
if ($elangcoveragescript === false || !preg_match('#/mod/elang/cli/[a-z0-9_]+\.php$#', $elangcoveragescript)) {
    fwrite(STDERR, "Refusing: not a command-line script of mod_elang: {$argv[1]}\n");
    exit(2);
}

// The script reads its options from $_SERVER['argv'] (cli_get_params()).
$argv = array_slice($argv, 1);
$argc = count($argv);
$_SERVER['argv'] = $argv;
$_SERVER['argc'] = $argc;
$_SERVER['SCRIPT_FILENAME'] = $elangcoveragescript;
$_SERVER['SCRIPT_NAME'] = $elangcoveragescript;
$_SERVER['PHP_SELF'] = $elangcoveragescript;

require($elangcoveragescript);
