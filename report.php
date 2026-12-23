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
 * Teacher attempt report for mod_elang.
 *
 * Lists every learner attempt at the activity and, for one attempt, its full
 * gap-by-gap detail. It is read only — grade overrides live in the Moodle
 * gradebook.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
// The filter form extends moodleform, which is not autoloaded.
require_once($CFG->libdir . '/formslib.php');
require_once(__DIR__ . '/lib.php');

$id = required_param('id', PARAM_INT);
$attemptid = optional_param('attemptid', 0, PARAM_INT);
$page = optional_param('page', 0, PARAM_INT);

// Cap the attempt list per page so the report never loads an activity's whole
// attempt history into memory at once. A plain variable rather than a
// constant: pcov, which measures the browser runs, never reports a top-level
// const or a define() of a literal as run, while PHPUnit's report counts both
// as executable lines (docs/dev/coverage.md).
// The number of attempts shown per page in the report overview.
$perpage = 50;

[$course, $cm] = get_course_and_cm_from_cmid($id, 'elang');
$elang = $DB->get_record('elang', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, false, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/elang:viewreports', $context);

$action = optional_param('action', '', PARAM_ALPHA);
$dataformat = optional_param('dataformat', '', PARAM_ALPHA);

// Filters and sorting travel in the URL, so a filtered view can be bookmarked
// and the paging bar and column headings only have to carry the same
// parameters. Every value is validated again in
// report_filters::clean() and against the sort whitelist before it
// reaches a query — nothing here is trusted.
//
// These names differ from the filter form's own field names on purpose. A
// date_selector submits filterfrom as an array of day/month/year, and reading
// that back as a scalar is a coding error; the form posts its own names, this
// page reads only these canonical scalars, and the two never meet.
$rawfilters = [
    'userid' => optional_param('fuser', 0, PARAM_INT),
    'state' => optional_param('fstate', '', PARAM_ALPHA),
    'from' => optional_param('ffrom', 0, PARAM_INT),
    'to' => optional_param('fto', 0, PARAM_INT),
    'attemptnumber' => optional_param('fattempt', 0, PARAM_INT),
];
$filters = \mod_elang\local\report\report_filters::clean($rawfilters);
$sort = optional_param('tsort', '', PARAM_ALPHA);
$direction = optional_param('tdir', 'DESC', PARAM_ALPHA);

// Canonical URL parameter name for each filter.
$filterparams = [
    'userid' => 'fuser',
    'state' => 'fstate',
    'from' => 'ffrom',
    'to' => 'fto',
    'attemptnumber' => 'fattempt',
];

$urlparams = ['id' => $cm->id];
foreach ($filters as $key => $value) {
    $urlparams[$filterparams[$key]] = $value;
}
if ($sort !== '') {
    $urlparams['tsort'] = $sort;
    $urlparams['tdir'] = $direction;
}
$candelete = has_capability('mod/elang:deleteattempts', $context);
$canexport = has_capability('mod/elang:exportreports', $context);

$PAGE->set_url('/mod/elang/report.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($elang->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->set_activity_record($elang);
$PAGE->set_secondary_active_tab('mod_elang_reports');

$groupmode = groups_get_activity_groupmode($cm, $course);

// Whose attempts this request may show, decided once and on the server. Every
// report surface below — list, count, aggregate, person filter and export —
// reads this one value. A teacher in separate-groups mode who belongs to no
// group they may see gets a scope that shows nobody, never "everyone": core
// signals that case with group id 0, which is also what "All participants"
// looks like, and reading the two alike is how the report used to leak.
$scope = \mod_elang\local\report\report_scope::for_activity($cm, $context);

// Streaming a data export must happen before any page output is sent. The
// export reads the same scope and filters as the overview, so a teacher
// restricted to separate groups only ever exports the attempts they may
// already see — and one with no group gets no file at all, not an empty file
// that looks like an activity without attempts. They are sent back to the
// overview, which says why there is nothing to show.
if ($dataformat !== '' && $attemptid === 0) {
    require_capability('mod/elang:exportreports', $context);
    if ($scope->is_none()) {
        redirect(new moodle_url('/mod/elang/report.php', ['id' => $cm->id]));
    }
    $report = new \mod_elang\local\report\attempt_report();
    \core\dataformat::download_data(
        clean_filename(format_string($elang->name) . '-attempts'),
        $dataformat,
        $report->export_columns(),
        $report->export_rows((int) $elang->id, $scope, $filters, $sort, $direction),
        \mod_elang\local\report\attempt_report::export_formatter()
    );
    exit;
}

// Deleting an attempt is destructive, so it runs only through a confirmed POST
// carrying a valid session key, and the attempt is re-checked against this
// activity before anything is removed.
if ($action === 'delete') {
    require_capability('mod/elang:deleteattempts', $context);
    $deleteid = required_param('attemptid', PARAM_INT);
    // Object-level authorisation: the attempt must belong to this activity and,
    // in separate-groups mode, to a learner this teacher shares a group with.
    $todelete = (new \mod_elang\local\report\attempt_report())
        ->require_attempt_access($deleteid, (int) $elang->id, $cm, $context);

    if (optional_param('confirm', 0, PARAM_BOOL)) {
        // Only a POST with a valid session key deletes; a GET carrying the
        // same parameters (a prefetch, a scanner, a reload) is refused.
        elang_require_post();
        $manager = \mod_elang\local\domain\attempt_manager::create();
        // Grade and completion are recomputed inside the learner lock, after
        // the delete committed, so they cannot race a finish of the same
        // learner; a failure there queues a durable retry (#42).
        $manager->delete_attempt($deleteid, \mod_elang\local\domain\learner_projection::for_attempt());
        redirect(
            new moodle_url('/mod/elang/report.php', ['id' => $cm->id]),
            get_string('report_deleted', 'mod_elang'),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }

    $PAGE->set_url('/mod/elang/report.php', ['id' => $cm->id, 'action' => 'delete', 'attemptid' => $deleteid]);
    echo $OUTPUT->header();
    // The continue button posts its parameters and the session key in the
    // request body; no link with a session key is ever rendered.
    echo $OUTPUT->confirm(
        get_string('report_deleteconfirm', 'mod_elang'),
        new single_button(
            new moodle_url('/mod/elang/report.php', [
                'id' => $cm->id,
                'action' => 'delete',
                'attemptid' => $deleteid,
                'confirm' => 1,
            ]),
            get_string('delete'),
            'post',
            single_button::BUTTON_DANGER
        ),
        new single_button(new moodle_url('/mod/elang/report.php', ['id' => $cm->id]), get_string('cancel'), 'get')
    );
    echo $OUTPUT->footer();
    exit;
}

$report = new \mod_elang\local\report\attempt_report();

// Built before any output: submitting the filters redirects to their
// canonical URL, and a redirect after the header has been sent is too late.
$filterform = null;
if (!$attemptid && !$scope->is_none()) {
    // The person filter offers exactly the people this caller may already see:
    // filter_users() reuses the report's own group-scoped query. Its own
    // "everyone with an attempt here" query ignored the group scope, which in
    // separate-groups mode showed a teacher the names of learners whose
    // attempts the report itself was hiding.
    $useroptions = [0 => get_string('report_filterany', 'mod_elang')]
        + $report->filter_users((int) $elang->id, $scope);

    $filterform = new \mod_elang\form\report_filter_form(
        new moodle_url('/mod/elang/report.php'),
        ['users' => $useroptions],
        'get'
    );
    // Submitting the form lands on the canonical URL for the chosen filters,
    // so what the teacher then sees is a link they can bookmark or pass on —
    // and every later request reads scalars only.
    if ($formdata = $filterform->get_data()) {
        $chosen = \mod_elang\local\report\report_filters::clean([
            'userid' => (int) ($formdata->filteruserid ?? 0),
            'state' => (string) ($formdata->filterstate ?? ''),
            'from' => (int) ($formdata->filterfrom ?? 0),
            'to' => (int) ($formdata->filterto ?? 0),
            'attemptnumber' => (int) ($formdata->filterattemptnumber ?? 0),
        ]);
        $target = ['id' => $cm->id];
        foreach ($chosen as $key => $value) {
            $target[$filterparams[$key]] = $value;
        }
        redirect(new moodle_url('/mod/elang/report.php', $target));
    }
}

echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('report_heading', 'mod_elang'));

if ($attemptid) {
    $report->require_attempt_access($attemptid, (int) $elang->id, $cm, $context);
    $detail = $report->detail($attemptid);

    $owner = $DB->get_record('user', ['id' => $detail['attempt']['userid']]);

    echo $OUTPUT->render_from_template('mod_elang/attempt_detail', (new \mod_elang\output\attempt_detail(
        $detail['attempt'],
        $detail['gaps'],
        $owner ? fullname($owner) : (string) $detail['attempt']['userid'],
        (int) $cm->id
    ))->export_for_template($OUTPUT));
} else {
    if ($groupmode != NOGROUPS) {
        echo groups_print_activity_menu($cm, $PAGE->url, true);
    }

    // The filter form exists exactly when the scope shows somebody (it is
    // built above for the overview, which this is, unless the scope is none).
    if ($scope->is_none() || $filterform === null) {
        // Nothing about any learner — no table, no totals, no names in a
        // filter — only why the page is empty.
        echo $OUTPUT->notification(get_string('report_noscope', 'mod_elang'), \core\output\notification::NOTIFY_INFO);
        echo $OUTPUT->footer();
        exit;
    }

    $filterform->set_data([
        'id' => $cm->id,
        'filteruserid' => $filters['userid'] ?? 0,
        'filterstate' => $filters['state'] ?? '',
        'filterfrom' => $filters['from'] ?? 0,
        'filterto' => $filters['to'] ?? 0,
        'filterattemptnumber' => $filters['attemptnumber'] ?? 0,
    ]);
    $filterform->display();

    $baseurl = new moodle_url('/mod/elang/report.php', $urlparams);

    $overview = new \mod_elang\output\report_overview(
        $baseurl,
        $report->list_for_activity(
            (int) $elang->id,
            $scope,
            $page,
            $perpage,
            $filters,
            $sort,
            $direction
        ),
        $report->aggregate_for_activity((int) $elang->id, $scope, $filters),
        $sort,
        $direction,
        $candelete,
        $canexport,
        !empty($filters)
    );

    echo $OUTPUT->render_from_template('mod_elang/report_overview', $overview->export_for_template($OUTPUT));

    echo $OUTPUT->paging_bar(
        $report->count_for_activity((int) $elang->id, $scope, $filters),
        $page,
        $perpage,
        $baseurl
    );
}

echo $OUTPUT->footer();
