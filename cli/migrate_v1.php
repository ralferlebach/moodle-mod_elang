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
 * CLI entry point for the V1 -> V2 migration, the command-line counterpart of
 * admin_migrate_v1.php. Every line it prints goes through the Language API, in
 * the language of the CLI session (#46).
 * Deliberately thin: every actual decision (what counts as pending, how a
 * site's own gradingalgorithm maps, how a block is processed) lives in
 * v1_detector/v1_migrator/migrate_v1_activities_task, already tested on
 * their own. This script only presents their output and asks for
 * confirmation before anything is queued to write.
 *
 * Usage:
 *   php cli/migrate_v1.php --dry-run
 *   php cli/migrate_v1.php --execute [--blocksize=20] [--yes]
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

require(__DIR__ . '/../../../config.php');
require_once($CFG->libdir . '/clilib.php');

use mod_elang\local\migration\v1_detector;
use mod_elang\task\migrate_v1_activities_task;

[$options, $unrecognised] = cli_get_params(
    [
        'help' => false,
        'dry-run' => false,
        'execute' => false,
        'blocksize' => migrate_v1_activities_task::DEFAULT_BLOCK_SIZE,
        'yes' => false,
    ],
    ['h' => 'help']
);

if ($unrecognised) {
    $unrecognised = implode("\n  ", $unrecognised);
    cli_error(get_string('cliunknowoption', 'core_admin', $unrecognised));
}

if ($options['help'] || (!$options['dry-run'] && !$options['execute'])) {
    echo get_string('cli_migrate_help', 'mod_elang', migrate_v1_activities_task::DEFAULT_BLOCK_SIZE) . "\n";

    exit($options['help'] ? 0 : 1);
}

if (!v1_detector::v1_tables_present()) {
    cli_writeln(get_string('migratev1_notablespresent', 'mod_elang'));
    exit(0);
}

$report = v1_detector::dry_run_report();

if (empty($report)) {
    cli_writeln(get_string('migratev1_nonepending', 'mod_elang'));
    exit(0);
}

cli_writeln(get_string('cli_migrate_pending', 'mod_elang', count($report)));
cli_writeln('');

foreach ($report as $entry) {
    cli_writeln('  ' . get_string('cli_migrate_entry', 'mod_elang', (object) [
        'id' => $entry->elangid,
        'name' => $entry->name,
        'cues' => $entry->cuecount,
        'gaps' => $entry->gapcount,
        'learners' => $entry->learnercount,
        'algorithm' => $entry->gradingalgorithm,
    ]));
    foreach ($entry->parseerrors as $message) {
        cli_writeln('    ' . $message);
    }
}

if ($options['dry-run']) {
    cli_writeln('');
    cli_writeln(get_string('cli_migrate_dryrun', 'mod_elang'));
    exit(0);
}

$blocksize = (int) $options['blocksize'];
if ($blocksize < 1) {
    cli_error(get_string('cli_migrate_badblocksize', 'mod_elang'));
}

if (!$options['yes']) {
    cli_writeln('');
    $answer = core_text::strtolower(trim(cli_input(get_string('cli_migrate_confirm', 'mod_elang', $blocksize))));
    if ($answer !== 'yes' && $answer !== core_text::strtolower(get_string('yes'))) {
        cli_writeln(get_string('cli_migrate_aborted', 'mod_elang'));
        exit(1);
    }
}

migrate_v1_activities_task::queue($blocksize);

cli_writeln('');
cli_writeln(get_string('cli_migrate_queued', 'mod_elang'));
exit(0);
