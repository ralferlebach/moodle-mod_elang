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
 * Merge the per-request files written by prepend.php into one LCOV report.
 *
 * Usage: php merge.php <directory of JSON files> <output.lcov> [<moodle root> <plugin dir>]
 *
 * A line counts as covered when any request ran it. Paths in the report are
 * relative to the plugin root, which is the repository root, so Coveralls can
 * match them against the repository without any rewriting.
 *
 * With <moodle root> and <plugin dir> (the CI coverage cells always pass
 * them), the lines are counted the way PHPUnit counts them (#49 AK1). pcov
 * alone knows only the lines the engine compiled: it reports the opening
 * line of a file and never the closing "]);" of a statement spread over
 * several lines. PHPUnit's report, which the collector merges with this one
 * and which is the denominator for files no browser run loads, takes its
 * executable lines from php-code-coverage's static analysis and credits every
 * line of a basic block when one of them ran. Merged as raw pcov data, the
 * two would disagree on a few lines per page, and those lines would stay
 * uncovered however thoroughly the page is tested. So, for every file, this
 * applies the same three steps as php-code-coverage itself
 * (CodeCoverage::applyExecutableLinesFilter() and applyIgnoredLinesFilter()),
 * with the php-code-coverage of the Moodle tree under test:
 *
 *  - keep only the lines static analysis finds executable;
 *  - a line counts as run when any line of its basic block ran;
 *  - drop the lines a @codeCoverageIgnore annotation excludes.
 *
 * Exits non-zero when the directory holds no coverage at all, or when any
 * request file is unreadable: a browser run that produced nothing means the
 * measurement was not active, and a partial or empty report must not be
 * passed off as a result. It also exits non-zero when static analysis was
 * asked for and php-code-coverage cannot be loaded, or a file cannot be
 * analysed: a report counted the other way would not match PHPUnit's.
 *
 * The report lists only files some request loaded. The full denominator —
 * every production file, loaded or not — comes from the PHPUnit report, whose
 * scope tests/coverage.php sets to the whole production tree; Coveralls merges
 * the two per file.
 *
 * Not part of the plugin: excluded from release archives by .gitattributes.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Runs on its own, without Moodle: there is no config.php to include.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
define('CLI_SCRIPT', true);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if ($argc !== 3 && $argc !== 5) {
    fwrite(STDERR, "Usage: php merge.php <coverage-dir> <output.lcov> [<moodle root> <plugin dir>]\n");
    exit(2);
}
[, $dir, $out] = $argv;

$merged = [];
$requests = 0;
foreach (glob(rtrim($dir, '/') . '/*.json') ?: [] as $file) {
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data)) {
        // A request file that cannot be read means lost measurements, and a
        // report built without them would understate coverage while looking
        // complete. Stop instead of skipping it.
        fwrite(STDERR, "Unreadable coverage file: $file\n");
        exit(1);
    }
    $requests++;
    foreach ($data as $path => $lines) {
        foreach ($lines as $line => $hit) {
            $merged[$path][(int) $line] = max($merged[$path][(int) $line] ?? 0, (int) $hit);
        }
    }
}

if ($merged === []) {
    fwrite(STDERR, "No server-side coverage recorded in $dir ($requests request files).\n");
    exit(1);
}

if ($argc === 5) {
    $autoload = rtrim($argv[3], '/') . '/vendor/autoload.php';
    $plugindir = realpath($argv[4]);
    $analyserclass = 'SebastianBergmann\CodeCoverage\StaticAnalysis\ParsingFileAnalyser';
    if (!is_readable($autoload) || $plugindir === false) {
        fwrite(STDERR, "Static analysis asked for, but $autoload or the plugin directory {$argv[4]} is missing.\n");
        exit(1);
    }
    require($autoload);
    if (!class_exists($analyserclass)) {
        fwrite(STDERR, "php-code-coverage is not installed in {$argv[3]}: cannot count lines as PHPUnit does.\n");
        exit(1);
    }
    // The same settings PHPUnit uses by default: annotations may exclude
    // code, deprecated code is not excluded.
    $analyser = new $analyserclass(true, false);
    foreach ($merged as $path => $lines) {
        try {
            $executable = $analyser->executableLinesIn($plugindir . '/' . $path);
            $ignored = $analyser->ignoredLinesFor($plugindir . '/' . $path);
        } catch (\Throwable $e) {
            fwrite(STDERR, "Cannot analyse $path: " . $e->getMessage() . "\n");
            exit(1);
        }
        $ran = [];
        foreach ($lines as $line => $hit) {
            if ($hit > 0 && isset($executable[$line])) {
                $ran[$executable[$line]] = true;
            }
        }
        $counted = [];
        foreach ($lines as $line => $hit) {
            if (isset($executable[$line])) {
                // Every line of a block that ran, as PHPUnit credits it.
                foreach (array_keys($executable, $executable[$line], true) as $member) {
                    $counted[$member] = isset($ran[$executable[$line]]) ? 1 : 0;
                }
            }
        }
        foreach ($ignored as $line) {
            unset($counted[$line]);
        }
        $merged[$path] = $counted;
        if ($counted === []) {
            unset($merged[$path]);
        }
    }
}

ksort($merged);
$lcov = '';
$total = 0;
$hit = 0;
foreach ($merged as $path => $lines) {
    ksort($lines);
    $lcov .= "TN:\nSF:$path\n";
    foreach ($lines as $line => $count) {
        $lcov .= "DA:$line,$count\n";
    }
    $lf = count($lines);
    $lh = count(array_filter($lines));
    $lcov .= "LF:$lf\nLH:$lh\nend_of_record\n";
    $total += $lf;
    $hit += $lh;
}
file_put_contents($out, $lcov);

printf(
    "%d requests, %d files, %d of %d lines run (%.1f%%)%s\n",
    $requests,
    count($merged),
    $hit,
    $total,
    $total ? 100 * $hit / $total : 100,
    $argc === 5 ? ', lines counted as PHPUnit counts them' : ''
);
