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
 * Server-side line coverage for browser test runs (Behat, Playwright).
 *
 * PHPUnit measures coverage itself. Behat and Playwright drive a web server,
 * so the code they reach runs in server requests that no test runner sees.
 * This file is loaded in front of every request through auto_prepend_file in
 * the CI web server only, records which lines of mod_elang each request ran
 * with pcov, and writes one small JSON file per request. merge.php turns those
 * into one LCOV report afterwards.
 *
 * The plugin's command-line scripts (cli/) are measured the same way: the
 * Behat step that runs them (tests/behat/behat_mod_elang_cli.php) starts each
 * one as a child process with this file prepended and ELANG_COVERAGE_CLI=1 in
 * its environment, and its lines land in the same directory as the requests'.
 *
 * It does nothing unless all of these hold, so loading it anywhere else is
 * harmless:
 *
 *  - the PHP built-in web server is running it, or the CLI with
 *    ELANG_COVERAGE_CLI=1 (never FPM, never any other CLI process: Behat's own
 *    process, the installer and cron are not measured);
 *  - the environment variable ELANG_COVERAGE_DIR names a writable directory;
 *  - the pcov extension is loaded.
 *
 * It never reads or writes request data, and the files it writes hold only
 * file paths and line numbers.
 *
 * Not part of the plugin: excluded from release archives by .gitattributes.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// No MOODLE_INTERNAL check: this runs before Moodle is loaded, and it is not
// reachable as a page — it is only ever named in a php.ini setting.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState

// Branch measurement of the entry points (#49 AK1): when the workflow has
// written instrumented copies (tests/coverage/branches.php) and names their
// include map, the web server serves those copies on include. Without the
// variable this loads nothing.
$elangcoveragemeasured = PHP_SAPI === 'cli-server' || (PHP_SAPI === 'cli' && getenv('ELANG_COVERAGE_CLI') === '1');
if ($elangcoveragemeasured && getenv('ELANG_BRANCH_INCLUDE')) {
    require_once(__DIR__ . '/branch_include.php');
}
unset($elangcoveragemeasured);

(static function (): void {
    $measured = PHP_SAPI === 'cli-server' || (PHP_SAPI === 'cli' && getenv('ELANG_COVERAGE_CLI') === '1');
    if (!$measured || !extension_loaded('pcov')) {
        return;
    }
    $outdir = getenv('ELANG_COVERAGE_DIR');
    if ($outdir === false || $outdir === '' || !is_dir($outdir) || !is_writable($outdir)) {
        return;
    }

    // The plugin directory, as the server sees it. Set by the workflow because
    // Moodle 5.1+ serves from public/ and the path differs by version.
    $plugindir = getenv('ELANG_COVERAGE_PLUGINDIR');
    if ($plugindir === false || !is_dir($plugindir)) {
        return;
    }
    $plugindir = rtrim(realpath($plugindir), '/') . '/';

    \pcov\start();

    register_shutdown_function(static function () use ($outdir, $plugindir): void {
        \pcov\stop();

        // Only the plugin's own production code: not its tests, not vendored
        // or generated files, not Moodle core.
        $files = [];
        foreach (get_included_files() as $file) {
            $real = realpath($file);
            if ($real === false || strpos($real, $plugindir) !== 0) {
                continue;
            }
            $relative = substr($real, strlen($plugindir));
            if (preg_match('#^(tests|vendor|node_modules|js/vendor)/#', $relative)) {
                continue;
            }
            $files[] = $real;
        }
        if (!$files) {
            \pcov\clear();
            return;
        }

        $lines = [];
        foreach (\pcov\collect(\pcov\inclusive, $files) as $file => $hits) {
            $relative = substr($file, strlen($plugindir));
            foreach ($hits as $line => $count) {
                // Pcov reports executable lines that did not run as -1.
                $lines[$relative][$line] = $count > 0 ? 1 : 0;
            }
        }
        \pcov\clear();

        $name = sprintf('%s/%s.json', $outdir, bin2hex(random_bytes(8)));
        file_put_contents($name, json_encode($lines), LOCK_EX);
    });
})();
