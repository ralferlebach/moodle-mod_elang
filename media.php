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
 * Media upload page for mod_elang.
 *
 * The first stop of the authoring workflow: subtitles are timed against a
 * medium, so the editor refuses to open before one exists. A manager either
 * uploads a video/audio file (and an optional poster) through Moodle's file
 * picker, or gives a source URL — which the provider registry resolves to a
 * YouTube or Vimeo embed, or keeps as a direct media URL. What is currently
 * set is shown next to the form, because replacing the medium of an activity
 * that already has cues is a decision that should not be made blind.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/formslib.php');

$id = required_param('id', PARAM_INT);

[$course, $cm] = get_course_and_cm_from_cmid($id, 'elang');
$elang = $DB->get_record('elang', ['id' => $cm->instance], '*', MUST_EXIST);

require_login($course, true, $cm);
$context = context_module::instance($cm->id);
require_capability('mod/elang:manage', $context);

$versionmanager = new \mod_elang\local\domain\version_manager();
// Opening the page never writes: without a draft, the form shows the published
// version's medium (or none), and the draft is created only when the form is
// submitted — a POST that moodleform checks for a valid session key.
$draft = $versionmanager->get_draft((int) $elang->id);
$published = $versionmanager->get_published((int) $elang->id);
$shown = $draft ?? $published;

$mediaurl = new moodle_url('/mod/elang/media.php', ['id' => $cm->id]);

$maxbytes = \mod_elang\local\domain\media_policy::max_bytes((int) $course->id);
$mediaoptions = \mod_elang\local\domain\media_policy::media_file_options($maxbytes);
$posteroptions = \mod_elang\local\domain\media_policy::poster_file_options($maxbytes);

// Preparing a file-manager area is the one technical write a GET makes: it
// copies the shown version's files into the current user's own temporary
// draft area, which Moodle's file picker needs and cleans up by itself. No
// activity data changes.
$sourceitemid = $shown !== null ? (int) $shown->id : null;
$mediadraftid = file_get_submitted_draft_itemid('mediafiles');
file_prepare_draft_area($mediadraftid, $context->id, 'mod_elang', 'media', $sourceitemid, $mediaoptions);
$posterdraftid = file_get_submitted_draft_itemid('posterfiles');
file_prepare_draft_area($posterdraftid, $context->id, 'mod_elang', 'poster', $sourceitemid, $posteroptions);

$providers = implode(get_string('listsep', 'langconfig') . ' ', array_map(
    fn(string $key): string => get_string('provider_' . $key, 'mod_elang'),
    \mod_elang\local\media\provider_registry::providers()
));

$form = new \mod_elang\form\media_form(null, [
    'mediaoptions' => $mediaoptions,
    'posteroptions' => $posteroptions,
    'providers' => $providers,
]);
// The token of the state this page shows (#43): draft, its revision and the
// published version, each 0 for none. On a submission the form's own values
// are used (submitted_token()), never these.
$form->set_data([
    'id' => $cm->id,
    'versionid' => $draft !== null ? (int) $draft->id : 0,
    'revision' => $draft !== null ? (int) $draft->revision : 0,
    'publishedid' => $published !== null ? (int) $published->id : 0,
    'mediafiles' => $mediadraftid,
    'posterfiles' => $posterdraftid,
    // Guarded with ??: a freshly inserted record does not carry its nullable
    // media columns on the object, so reading them directly would warn.
    'mediaurl' => $shown === null || ($shown->mediakind ?? '') === 'file' ? '' : (string) ($shown->mediaurl ?? ''),
]);

if ($form->is_cancelled()) {
    redirect($mediaurl);
} else if ($data = $form->get_data()) {
    // A token that is missing, negative or not a number was never issued by
    // this page: refused like a stale form, before anything is looked at.
    $token = \mod_elang\form\media_form::submitted_token();
    if ($token === null) {
        redirect($mediaurl, get_string('error_mediaformstale', 'mod_elang'), null, \core\output\notification::NOTIFY_ERROR);
    }
    [$draftid, $revision, $publishedid] = $token;

    $source = trim((string) ($data->mediaurl ?? ''));

    if ($source !== '') {
        // An explicit source wins over an upload: a teacher who fills this in
        // has said which medium they mean, and silently keeping a leftover file
        // would leave the version in a state neither of them chose.
        $detected = \mod_elang\local\media\provider_registry::detect($source);
        $medium = $detected !== null
            ? [
                'kind' => 'provider',
                'provider' => $detected['provider'],
                'providerref' => $detected['reference'],
                'posterdraftitemid' => (int) $data->posterfiles,
            ]
            : [
                'kind' => 'url',
                'url' => $source,
                'posterdraftitemid' => (int) $data->posterfiles,
            ];
    } else {
        $medium = [
            'kind' => 'file',
            'mediadraftitemid' => (int) $data->mediafiles,
            'posterdraftitemid' => (int) $data->posterfiles,
        ];
    }

    // Bound to the draft, revision and published version this form showed
    // (#43): published, discarded or replaced in the meantime, a different
    // version published, or changed in another tab or the editor, the save is
    // refused and the page shows what is stored now. Nothing is overwritten
    // unseen, and the form's uploads are not taken over.
    try {
        $versionmanager->set_activity_media((int) $elang->id, $draftid, $revision, $publishedid, $medium);
    } catch (\moodle_exception $e) {
        if (!in_array($e->errorcode, ['error_draftchanged', 'error_draftrevisionmismatch'], true)) {
            throw $e;
        }
        redirect($mediaurl, get_string('error_mediaformstale', 'mod_elang'), null, \core\output\notification::NOTIFY_ERROR);
    }

    // Back to this page, not on to the editor: the medium is now visible next
    // to the form, so the author can confirm what was stored before moving on.
    redirect($mediaurl, get_string('editor_mediasaved', 'mod_elang'));
}

$PAGE->set_url('/mod/elang/media.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($elang->name));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);
$PAGE->set_activity_record($elang);
$PAGE->set_secondary_active_tab('mod_elang_media');

echo $OUTPUT->header();

$hascues = $shown !== null && $DB->record_exists('elang_cue', ['versionid' => $shown->id]);

echo $OUTPUT->render_from_template('mod_elang/media_page', (new \mod_elang\output\media_page(
    $shown ?? (object) ['id' => 0, 'mediakind' => null],
    $context,
    $form->render(),
    $hascues
))->export_for_template($OUTPUT));

echo $OUTPUT->footer();
