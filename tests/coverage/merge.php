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
 * Usage: php merge.php <directory of JSON files> <output.lcov>
 *
 * A line counts as covered when any request ran it. Paths in the report are
 * relative to the plugin root, which is the repository root, so Coveralls can
 * match them against the repository without any rewriting.
 *
 * Exits non-zero when the directory holds no coverage at all, or when any
 * request file is unreadable: a browser run that produced nothing means the
 * measurement was not active, and a partial or empty report must not be
 * passed off as a result.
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

// A git checkout puts this file under the web root. Reached over HTTP it must
// do nothing at all.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php merge.php <coverage-dir> <output.lcov>\n");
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

printf("%d requests, %d files, %d of %d lines run (%.1f%%)\n", $requests, count($merged), $hit, $total, 100 * $hit / $total);
