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
 * CLI counterpart of the retirement section of admin_migrate_v1.php (#37):
 * shows what is left of the version 1 legacy data and what blocks removing
 * it, and records or withdraws the explicit approval. It drops nothing — the
 * next plugin upgrade carries out a recorded approval inside the upgrade
 * pipeline (classes/local/migration/v1_decommissioner.php).
 *
 * Usage:
 *   php cli/decommission_v1.php --check
 *   php cli/decommission_v1.php --approve [--yes]
 *   php cli/decommission_v1.php --revoke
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

use mod_elang\local\migration\v1_decommissioner;
use mod_elang\local\migration\v1_lifecycle;

[$options, $unrecognised] = cli_get_params(
    ['help' => false, 'check' => false, 'approve' => false, 'revoke' => false, 'yes' => false],
    ['h' => 'help']
);

if ($unrecognised) {
    $unrecognised = implode("\n  ", $unrecognised);
    cli_error(get_string('cliunknowoption', 'core_admin', $unrecognised));
}

$modes = (int) $options['check'] + (int) $options['approve'] + (int) $options['revoke'];
if ($options['help'] || $modes !== 1) {
    echo get_string('cli_decommission_help', 'mod_elang') . "\n";
    exit($options['help'] ? 0 : 1);
}

if ($options['revoke']) {
    $revoked = v1_decommissioner::revoke();
    cli_writeln(get_string($revoked ? 'migratev1_decommissionrevoked' : 'cli_decommission_noapproval', 'mod_elang'));
    exit(0);
}

if (!v1_lifecycle::legacy_present()) {
    cli_writeln(get_string('migratev1_notablespresent', 'mod_elang'));
    exit(0);
}

$status = v1_decommissioner::status();
$listsep = get_string('listsep', 'langconfig') . ' ';
cli_writeln(get_string('cli_decommission_left', 'mod_elang', implode($listsep, array_keys(array_filter($status->inventory)))));
cli_writeln(get_string('cli_decommission_orphans', 'mod_elang', $status->orphanrows));
if ($status->approval !== null) {
    cli_writeln(get_string(
        $status->approvalcurrent ? 'migratev1_decommissionscheduled' : 'migratev1_decommissionstale',
        'mod_elang',
        userdate((int) $status->approval->time)
    ));
    if ($status->progress !== []) {
        cli_writeln(get_string('migratev1_decommissionprogress', 'mod_elang', implode($listsep, $status->progress)));
    }
}
if ($status->intent !== null) {
    cli_writeln(get_string('migratev1_decommissionintent', 'mod_elang', $status->intent->step));
}

if (!empty($status->blockers)) {
    cli_writeln(get_string('cli_decommission_blocked', 'mod_elang'));
    foreach ($status->blockers as $blocker) {
        cli_writeln('  - ' . $blocker);
    }
    exit(1);
}

cli_writeln(get_string('migratev1_decommissionready', 'mod_elang'));
if ($options['check']) {
    cli_writeln(get_string('cli_decommission_checkonly', 'mod_elang'));
    exit(0);
}

if (!$options['yes']) {
    $answer = core_text::strtolower(trim(cli_input(get_string('cli_decommission_confirm', 'mod_elang'))));
    if ($answer !== 'yes' && $answer !== core_text::strtolower(get_string('yes'))) {
        cli_writeln(get_string('cli_decommission_aborted', 'mod_elang'));
        exit(1);
    }
}

$admin = get_admin();
if ($admin === false) {
    cli_error(get_string('cli_decommission_noadmin', 'mod_elang'));
}
v1_decommissioner::approve((int) $admin->id);
cli_writeln(get_string('migratev1_decommissionapproved', 'mod_elang'));
exit(0);
