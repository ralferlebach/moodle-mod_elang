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

namespace mod_elang\local\migration;

use html_writer;
use moodle_url;

/**
 * The review block of admin_migrate_v1.php: the findings of a verified
 * activity and the form that signs off exactly that review (#36).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_review_view {
    /**
     * The findings, or a notice that there are none.
     *
     * @param string[] $discrepancies The verifier's findings
     * @return string HTML
     */
    public static function findings(array $discrepancies): string {
        global $OUTPUT;

        if ($discrepancies === []) {
            return $OUTPUT->notification(
                get_string('migratev1_verifiedclean', 'mod_elang'),
                \core\output\notification::NOTIFY_SUCCESS
            );
        }

        return $OUTPUT->notification(
            get_string('migratev1_verifieddiscrepancies', 'mod_elang', count($discrepancies)),
            \core\output\notification::NOTIFY_WARNING
        ) . html_writer::alist(array_map('s', $discrepancies));
    }

    /**
     * The sign-off form: a POST with the session key, the reviewed digest and,
     * when there are findings, the explicit exception to accept them.
     *
     * @param moodle_url $pageurl The admin page
     * @param int $elangid The activity
     * @param string $digest The digest of the review shown
     * @param int $findings How many findings the review shows
     * @return string HTML
     */
    public static function approve_form(moodle_url $pageurl, int $elangid, string $digest, int $findings): string {
        $fields = html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'action', 'value' => 'approve'])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'elangid', 'value' => $elangid])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'digest', 'value' => $digest]);
        if ($findings > 0) {
            $id = 'elang-acceptfindings-' . $elangid;
            // The box carries the number shown, so the sign-off accepts these
            // findings and not whatever a later review might find.
            $checkbox = html_writer::empty_tag('input', [
                'type' => 'checkbox',
                'name' => 'acceptfindings',
                'value' => $findings,
                'id' => $id,
                'class' => 'form-check-input',
            ]);
            $label = html_writer::label(
                get_string('migratev1_acceptfindings', 'mod_elang', $findings),
                $id,
                true,
                ['class' => 'form-check-label']
            );
            $fields .= html_writer::div($checkbox . ' ' . $label, 'form-check mb-2');
        }
        $fields .= html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-primary',
            'value' => get_string('migratev1_approvebutton', 'mod_elang')]);

        return html_writer::tag('form', $fields, ['method' => 'post', 'action' => $pageurl->out(false)]);
    }
}
