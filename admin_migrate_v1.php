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
 * Site administration page for the V1 -> V2 migration (Migration_V1_V2.md
 * chapter 2) — the web-based counterpart to cli/migrate_v1.php, covering
 * the same two actions (queue the migration, review + approve afterwards)
 * plus the part the CLI script does not: showing v1_verifier's report and
 * recording an explicit administrator sign-off (step 4,
 * classes/local/migration/v1_signoff.php).
 *
 * Deliberately thin, same principle as the CLI script: every actual
 * decision already lives in v1_detector/v1_migrator/v1_verifier/
 * v1_signoff/migrate_v1_activities_task, each tested on their own. This
 * page only presents their output and asks for confirmation before
 * anything is queued to write.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');
require_once(__DIR__ . '/lib.php');

use mod_elang\local\migration\v1_decommission_blockers;
use mod_elang\local\migration\v1_decommissioner;
use mod_elang\local\migration\v1_detector;
use mod_elang\local\migration\v1_lifecycle;
use mod_elang\local\migration\v1_manifest;
use mod_elang\local\migration\v1_review_view;
use mod_elang\local\migration\v1_signoff;
use mod_elang\task\migrate_v1_activities_task;

admin_externalpage_setup('elangmigratev1');

$pageurl = new moodle_url('/mod/elang/admin_migrate_v1.php');
$action = optional_param('action', '', PARAM_ALPHA);
$elangid = optional_param('elangid', 0, PARAM_INT);
$confirmed = optional_param('confirm', 0, PARAM_BOOL);
$digest = optional_param('digest', '', PARAM_ALPHANUM);
$acceptfindings = optional_param('acceptfindings', 0, PARAM_INT);

// Every action changes site state, so every action is POST-only with a valid
// session key: the buttons below post their parameters in the request body, and
// a GET carrying the same parameters is refused before anything happens.
if (in_array($action, ['migrate', 'verify', 'approve', 'decommission', 'revokedecommission'], true)) {
    elang_require_post();
}

if ($action === 'migrate') {
    if (!$confirmed) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('migratev1_confirmmigrate', 'mod_elang'),
            new single_button(new moodle_url($pageurl, ['action' => 'migrate', 'confirm' => 1]), get_string('continue'), 'post'),
            new single_button($pageurl, get_string('cancel'), 'get')
        );
        echo $OUTPUT->footer();
        exit;
    }

    migrate_v1_activities_task::queue();
    redirect($pageurl, get_string('migratev1_queued', 'mod_elang'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'verify' && $elangid > 0) {
    // Refuses native V2 and unmigrated activities (error_v1notmigrated).
    v1_signoff::record_verification($elangid);
    redirect($pageurl, get_string('migratev1_verified', 'mod_elang', $elangid), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'approve' && $elangid > 0) {
    // Accepts exactly the reviewed digest; refuses a stale or never verified
    // state, unaccepted findings and native V2 activities (#36).
    v1_signoff::approve($elangid, (int) $USER->id, $digest, $acceptfindings);
    redirect($pageurl, get_string('migratev1_approved', 'mod_elang', $elangid), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'decommission') {
    // Records the decision only. The legacy data is removed by the next
    // plugin upgrade, inside the upgrade pipeline (#37); nothing here drops
    // anything.
    if (v1_decommission_blockers::all() !== []) {
        redirect($pageurl, get_string('migratev1_decommissionblocked', 'mod_elang'), null, \core\output\notification::NOTIFY_ERROR);
    }

    if (!$confirmed) {
        echo $OUTPUT->header();
        echo $OUTPUT->confirm(
            get_string('migratev1_confirmdecommission', 'mod_elang', v1_manifest::orphan_rows()),
            new single_button(
                new moodle_url($pageurl, ['action' => 'decommission', 'confirm' => 1]),
                get_string('continue'),
                'post',
                single_button::BUTTON_DANGER
            ),
            new single_button($pageurl, get_string('cancel'), 'get')
        );
        echo $OUTPUT->footer();
        exit;
    }

    v1_decommissioner::approve((int) $USER->id);
    redirect($pageurl, get_string('migratev1_decommissionapproved', 'mod_elang'), null, \core\output\notification::NOTIFY_SUCCESS);
}

if ($action === 'revokedecommission') {
    v1_decommissioner::revoke();
    redirect($pageurl, get_string('migratev1_decommissionrevoked', 'mod_elang'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('migratev1_heading', 'mod_elang'));

if (!v1_lifecycle::legacy_present()) {
    // Any of the four tables or elang.options keeps the page open, so a
    // partly retired site still shows what is left and what was decided.
    $done = get_config('mod_elang', v1_decommissioner::DONE_CONFIG);
    echo $OUTPUT->notification(
        $done ? get_string('migratev1_decommissioned', 'mod_elang', userdate((int) $done))
            : get_string('migratev1_notablespresent', 'mod_elang'),
        \core\output\notification::NOTIFY_INFO
    );
    echo $OUTPUT->footer();
    exit;
}

// Section 1: activities not migrated yet.
echo $OUTPUT->heading(get_string('migratev1_pendingheading', 'mod_elang'), 3);

$pending = v1_detector::dry_run_report();
if (empty($pending)) {
    echo html_writer::tag('p', get_string('migratev1_nonepending', 'mod_elang'));
} else {
    $table = new html_table();
    $table->head = [
        get_string('migratev1_colactivity', 'mod_elang'),
        get_string('migratev1_colcues', 'mod_elang'),
        get_string('migratev1_colgaps', 'mod_elang'),
        get_string('migratev1_collearners', 'mod_elang'),
        get_string('migratev1_colalgorithm', 'mod_elang'),
        get_string('migratev1_colissues', 'mod_elang'),
    ];
    foreach ($pending as $entry) {
        $issuecount = count($entry->parseerrors);
        $table->data[] = [
            get_string('migratev1_activitylabel', 'mod_elang', (object) ['name' => s($entry->name), 'id' => $entry->elangid]),
            $entry->cuecount,
            $entry->gapcount,
            $entry->learnercount,
            s($entry->gradingalgorithm),
            $issuecount > 0
                ? get_string('migratev1_parseerrorcount', 'mod_elang', $issuecount)
                : get_string('migratev1_noissues', 'mod_elang'),
        ];
    }
    echo html_writer::table($table);
    echo $OUTPUT->single_button(
        new moodle_url($pageurl, ['action' => 'migrate']),
        get_string('migratev1_migratebutton', 'mod_elang')
    );
}

// Section 2: migrated, awaiting review and sign-off.
echo $OUTPUT->heading(get_string('migratev1_approvalheading', 'mod_elang'), 3);

$needapproval = v1_signoff::pending_approval_ids();
if (empty($needapproval)) {
    echo html_writer::tag('p', get_string('migratev1_nonependingapproval', 'mod_elang'));
} else {
    foreach ($needapproval as $id) {
        echo $OUTPUT->heading(get_string('migratev1_activityheading', 'mod_elang', $id), 4);
        $status = v1_signoff::get_status($id);

        if ($status->state === v1_lifecycle::STATE_VERIFIED) {
            // What approval would compare against, computed read-only.
            try {
                $current = v1_signoff::current_review($id);
            } catch (\Throwable $e) {
                echo $OUTPUT->notification(
                    get_string('migratev1_verifyfailed', 'mod_elang', s($e->getMessage())),
                    \core\output\notification::NOTIFY_ERROR
                );
                continue;
            }
            if ($current->digest !== $status->digest) {
                echo $OUTPUT->notification(
                    get_string('migratev1_reviewstale', 'mod_elang'),
                    \core\output\notification::NOTIFY_WARNING
                );
            } else {
                echo v1_review_view::findings($current->discrepancies);
                echo v1_review_view::approve_form($pageurl, $id, $current->digest, count($current->discrepancies));
                continue;
            }
        }

        echo html_writer::tag('p', get_string('migratev1_notverified', 'mod_elang'));
        echo $OUTPUT->single_button(
            new moodle_url($pageurl, ['action' => 'verify', 'elangid' => $id]),
            get_string('migratev1_verifybutton', 'mod_elang'),
            'post'
        );
    }
}

// Section 3: retiring the legacy data. The page records the decision; the
// next plugin upgrade carries it out (v1_decommissioner, #37).
echo $OUTPUT->heading(get_string('migratev1_decommissionheading', 'mod_elang'), 3);

$retirement = v1_decommissioner::status();
$left = array_keys(array_filter($retirement->inventory));
// Lists are joined with the language's own separator, not a literal comma.
$listsep = get_string('listsep', 'langconfig') . ' ';
echo html_writer::tag('p', get_string('migratev1_legacyleft', 'mod_elang', implode($listsep, $left)));
if ($retirement->approval !== null) {
    echo $OUTPUT->notification(
        get_string(
            $retirement->approvalcurrent ? 'migratev1_decommissionscheduled' : 'migratev1_decommissionstale',
            'mod_elang',
            userdate((int) $retirement->approval->time)
        ),
        $retirement->approvalcurrent ? \core\output\notification::NOTIFY_INFO : \core\output\notification::NOTIFY_WARNING
    );
    if ($retirement->intent !== null) {
        // An upgrade stopped between announcing a DROP and recording it.
        echo $OUTPUT->notification(
            get_string('migratev1_decommissionintent', 'mod_elang', s($retirement->intent->step)),
            \core\output\notification::NOTIFY_WARNING
        );
    }
    if ($retirement->progress !== [] || $retirement->intent !== null) {
        // Part of it is or may be gone: there is no source left to withdraw it for.
        if ($retirement->progress !== []) {
            echo $OUTPUT->notification(
                get_string('migratev1_decommissionprogress', 'mod_elang', implode($listsep, $retirement->progress)),
                \core\output\notification::NOTIFY_WARNING
            );
        }
    } else {
        echo $OUTPUT->single_button(
            new moodle_url($pageurl, ['action' => 'revokedecommission']),
            get_string('migratev1_decommissionrevokebutton', 'mod_elang'),
            'post'
        );
    }
} else if (!empty($retirement->blockers)) {
    echo html_writer::tag('p', get_string('migratev1_decommissionblockedintro', 'mod_elang'));
    echo html_writer::alist(array_map('s', $retirement->blockers));
} else {
    echo html_writer::tag('p', get_string('migratev1_decommissionready', 'mod_elang'));
    echo $OUTPUT->single_button(
        new moodle_url($pageurl, ['action' => 'decommission']),
        get_string('migratev1_decommissionbutton', 'mod_elang'),
        'post'
    );
}

echo $OUTPUT->footer();
