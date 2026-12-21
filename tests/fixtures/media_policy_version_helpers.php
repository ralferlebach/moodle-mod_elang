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

namespace mod_elang\fixtures;

/**
 * Helpers of the media policy tests that check stored versions and files
 * (media_policy_stored_test, media_policy_boundaries_test). The using class
 * provides $elang and $context.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait media_policy_version_helpers {
    /**
     * Assert that the stored medium is refused with a code.
     *
     * @param \stdClass $version The version row
     * @param string $code The expected error code
     * @return void
     */
    private function assert_refused(\stdClass $version, string $code): void {
        try {
            \mod_elang\local\domain\media_policy::assert_version_media($version, (int) $this->context->id);
            $this->fail("expected $code");
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
        }
    }

    /**
     * A draft version row with media columns.
     *
     * @param mixed[] $media Column => value
     * @return \stdClass
     */
    private function version(array $media): \stdClass {
        global $DB;
        $draft = (new \mod_elang\local\domain\version_manager())->create_draft((int) $this->elang->id, 2);
        foreach ($media as $column => $value) {
            $draft->$column = $value;
        }
        $DB->update_record('elang_version', $draft);
        return $DB->get_record('elang_version', ['id' => $draft->id]);
    }

    /**
     * A stored file.
     *
     * @param string $area File area
     * @param string $name File name
     * @param string $content Content
     * @param int $itemid Item id, default 1
     * @param string|null $mimetype Recorded type, null to let Moodle decide
     * @param int|null $contextid Default the activity
     * @param string $component Component
     * @return \stored_file
     */
    private function stored(
        string $area,
        string $name,
        string $content,
        int $itemid = 1,
        ?string $mimetype = null,
        ?int $contextid = null,
        string $component = 'mod_elang'
    ): \stored_file {
        $record = ['contextid' => $contextid ?? $this->context->id, 'component' => $component, 'filearea' => $area,
            'itemid' => $itemid, 'filepath' => '/', 'filename' => $name];
        if ($mimetype !== null) {
            $record['mimetype'] = $mimetype;
        }
        return get_file_storage()->create_file_from_string($record, $content);
    }
}
