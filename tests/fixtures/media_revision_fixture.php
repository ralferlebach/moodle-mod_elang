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
 * Shared helpers of the media revision tests (#43): media_revision_test (a
 * draft is shown) and media_revision_nodraft_test (no draft is shown).
 *
 * A plain class with static methods, not a trait, for the reason given on
 * authoring_test_fixture_builder: a trait is resolved when the test class is
 * compiled, before the test can require this file.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

namespace mod_elang\fixtures;

use mod_elang\local\domain\version_manager;

/**
 * Builds publishable drafts and uploads, and checks that a refused call
 * changed nothing.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class media_revision_fixture {
    /**
     * A draft with publishable content and a medium, and its revision.
     *
     * @param version_manager $manager The version manager
     * @param int $elangid The activity
     * @return \stdClass The draft
     */
    public static function publishable_draft(version_manager $manager, int $elangid): \stdClass {
        $draft = $manager->get_or_create_draft($elangid);
        $manager->save_draft_content((int) $draft->id, authoring_test_fixture_builder::payload('chat'));
        return $manager->set_draft_media((int) $draft->id, ['kind' => 'url', 'url' => 'https://example.org/first.mp4']);
    }

    /**
     * Everything a refused call must leave as it was: the version rows and
     * every media and poster file of the activity.
     *
     * @param int $elangid The activity
     * @return array
     */
    public static function snapshot(int $elangid): array {
        global $DB;

        $cm = get_coursemodule_from_instance('elang', $elangid, 0, false, MUST_EXIST);
        $files = [];
        foreach (['media', 'poster'] as $area) {
            foreach (get_file_storage()->get_area_files(\context_module::instance($cm->id)->id, 'mod_elang', $area) as $file) {
                $files[] = [$area, $file->get_itemid(), $file->get_filename(), $file->get_contenthash()];
            }
        }

        return [
            $DB->get_records('elang_version', ['elangid' => $elangid], 'id'),
            $DB->get_field('elang', 'currentversionid', ['id' => $elangid]),
            $DB->get_fieldset_sql('SELECT c.transcript FROM {elang_cue} c JOIN {elang_version} v ON v.id = c.versionid
                WHERE v.elangid = ? ORDER BY c.id', [$elangid]),
            $files,
        ];
    }

    /**
     * Assert that a call is refused with the given error and changes nothing.
     *
     * @param \advanced_testcase $test The test, for its assertions
     * @param string $errorcode The expected error
     * @param int $elangid The activity whose state must stay
     * @param callable $call The call
     * @return void
     */
    public static function assert_refused(\advanced_testcase $test, string $errorcode, int $elangid, callable $call): void {
        $before = self::snapshot($elangid);
        try {
            $call();
            $test->fail("expected $errorcode");
        } catch (\moodle_exception $e) {
            $test->assertSame($errorcode, $e->errorcode);
        }
        $test->assertEquals($before, self::snapshot($elangid), 'a refused call changed something');
    }

    /**
     * A media file a user uploaded into a draft area of their own, as the
     * media form's file picker leaves it.
     *
     * @param int $userid The uploading user
     * @return int The draft item id
     */
    public static function upload(int $userid): int {
        $itemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance($userid)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $itemid, 'filepath' => '/', 'filename' => 'a.mp4',
        ], file_get_contents(__DIR__ . '/media/ratio-16x9.mp4'));

        return $itemid;
    }

    /**
     * The file names in a user's draft area.
     *
     * @param int $userid The user
     * @param int $itemid The draft item id
     * @return string[]
     */
    public static function draft_area(int $userid, int $itemid): array {
        $files = get_file_storage()->get_area_files(
            \context_user::instance($userid)->id,
            'user',
            'draft',
            $itemid,
            'filename',
            false
        );

        return array_values(array_map(fn(\stored_file $file) => $file->get_filename(), $files));
    }
}
