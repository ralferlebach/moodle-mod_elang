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

namespace mod_elang\local\domain;

use mod_elang\fixtures\authoring_test_fixture_builder;

/**
 * The medium and the publish are bound to the draft and the revision the
 * author saw (#43): a stale media form, a save against a media change, a
 * publish against an autosave, a foreign draft or an old token are refused,
 * and the refused call changes nothing.
 *
 * The same races between two real processes: media_revision_race_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_manager
 */
final class media_revision_test extends \advanced_testcase {
    /** @var version_manager */
    private $manager;

    /** @var object The fixture: elang, teacher, student, draft */
    private $fixture;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Refusals roll back real transactions.
        $this->preventResetByRollback();
        require_once(__DIR__ . '/../../fixtures/authoring_test_fixture.php');
        $this->fixture = authoring_test_fixture_builder::create($this);
        $this->manager = new version_manager();
        $this->setUser($this->fixture->teacher);
    }

    /**
     * A draft with publishable content and a medium, and its revision.
     *
     * @param int $elangid The activity
     * @return \stdClass The draft
     */
    private function publishable_draft(int $elangid): \stdClass {
        $draft = $this->manager->get_or_create_draft($elangid);
        $this->manager->save_draft_content((int) $draft->id, authoring_test_fixture_builder::payload('chat'));
        return $this->manager->set_draft_media((int) $draft->id, ['kind' => 'url', 'url' => 'https://example.org/first.mp4']);
    }

    /**
     * Everything a refused call must leave as it was: the version rows and
     * every media and poster file of the activity.
     *
     * @param int $elangid The activity
     * @return array
     */
    private function snapshot(int $elangid): array {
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
     * @param string $errorcode The expected error
     * @param int $elangid The activity whose state must stay
     * @param callable $call The call
     * @return void
     */
    private function assert_refused(string $errorcode, int $elangid, callable $call): void {
        $before = $this->snapshot($elangid);
        try {
            $call();
            $this->fail("expected $errorcode");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
        $this->assertEquals($before, $this->snapshot($elangid), 'a refused call changed something');
    }

    /** @var array A medium a stale form would send. */
    private const OTHER = ['kind' => 'url', 'url' => 'https://example.org/other.mp4'];

    /**
     * The media form showed a draft that has since been published: the form
     * may not change the published version, nor switch to a new draft.
     *
     * @return void
     */
    public function test_a_stale_form_after_publish_is_refused(): void {
        $elangid = (int) $this->fixture->elang->id;
        $draft = $this->publishable_draft($elangid);
        $this->manager->publish((int) $draft->id, null, (int) $draft->revision);

        $this->assert_refused(
            'error_draftchanged',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, (int) $draft->id, (int) $draft->revision, self::OTHER)
        );
        $this->assertNull($this->manager->get_draft($elangid), 'no new draft was created');
    }

    /**
     * The form showed a draft that was replaced by a new one (published, then
     * edited again): the new draft is not touched.
     *
     * @return void
     */
    public function test_a_stale_form_after_a_new_draft_is_refused(): void {
        $elangid = (int) $this->fixture->elang->id;
        $draft = $this->publishable_draft($elangid);
        $this->manager->publish((int) $draft->id, null, (int) $draft->revision);
        $new = $this->manager->get_or_create_draft($elangid);
        $this->assertNotEquals($draft->id, $new->id);

        $this->assert_refused(
            'error_draftchanged',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, (int) $draft->id, (int) $draft->revision, self::OTHER)
        );
    }

    /**
     * A form shown while there was no draft may create one — but not if
     * another tab created one in the meantime.
     *
     * @return void
     */
    public function test_a_form_without_draft_creates_one_only_if_there_still_is_none(): void {
        $elangid = (int) $this->fixture->elang->id;
        $this->manager->discard_version(
            (int) $this->fixture->draft->id,
            (int) \context_module::instance((int) $this->fixture->elang->cmid)->id
        );
        $this->assertNull($this->manager->get_draft($elangid));

        $saved = $this->manager->set_activity_media($elangid, 0, 0, self::OTHER);
        $this->assertSame('https://example.org/other.mp4', $saved->mediaurl);
        $this->assertSame((int) $saved->id, (int) $this->manager->get_draft($elangid)->id);

        // A second tab that also showed "no draft" is now stale.
        $this->assert_refused(
            'error_draftchanged',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, 0, 0, ['kind' => 'url', 'url' => 'https://example.org/x.mp4'])
        );
    }

    /**
     * An editor holding a revision cannot save cues over a medium changed
     * since; a media form holding a revision cannot change the medium after
     * a cue save. Every change bumps the one revision both use.
     *
     * @return void
     */
    public function test_save_and_media_change_refuse_each_other(): void {
        $elangid = (int) $this->fixture->elang->id;
        $draft = $this->publishable_draft($elangid);
        $seen = (int) $draft->revision;

        $changed = $this->manager->set_activity_media($elangid, (int) $draft->id, $seen, self::OTHER);
        $this->assertSame($seen + 1, (int) $changed->revision);
        $this->assert_refused(
            'error_draftrevisionmismatch',
            $elangid,
            fn() => $this->manager->save_draft_cues((int) $draft->id, authoring_test_fixture_builder::payload('chien'), [], $seen)
        );

        $saved = $this->manager->save_draft_cues((int) $draft->id, authoring_test_fixture_builder::payload('chien'), [], $seen + 1);
        $this->assert_refused(
            'error_draftrevisionmismatch',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, (int) $draft->id, $seen + 1, self::OTHER)
        );
        $this->assertSame($seen + 2, (int) $saved->revision);
    }

    /**
     * A publisher confirms the revision it saw: after an autosave or a media
     * change from elsewhere it is refused and nothing goes live; with the
     * current revision exactly that content and medium are published.
     *
     * @return void
     */
    public function test_publish_against_autosave_and_media_change(): void {
        global $DB;

        $elangid = (int) $this->fixture->elang->id;
        $draft = $this->publishable_draft($elangid);
        $seen = (int) $draft->revision;
        $this->manager->save_draft_cues((int) $draft->id, authoring_test_fixture_builder::payload('chien'), [], $seen);
        $this->assert_refused(
            'error_draftrevisionmismatch',
            $elangid,
            fn() => $this->manager->publish((int) $draft->id, null, $seen)
        );

        $this->manager->set_draft_media((int) $draft->id, self::OTHER, $seen + 1);
        $this->assert_refused(
            'error_draftrevisionmismatch',
            $elangid,
            fn() => $this->manager->publish((int) $draft->id, null, $seen + 1)
        );

        $published = $this->manager->publish((int) $draft->id, null, $seen + 2);
        $this->assertSame('https://example.org/other.mp4', $published->mediaurl);
        $this->assertSame(['chien'], $DB->get_fieldset_sql('SELECT g.solution FROM {elang_gap} g
            JOIN {elang_cue} c ON c.id = g.cueid WHERE c.versionid = ?', [$draft->id]));
        $this->assertSame($published->contenthash, $this->manager->compute_content_hash((int) $draft->id));
    }

    /**
     * A draft id of another activity is refused through the activity-bound
     * path, and the other activity stays as it was.
     *
     * @return void
     */
    public function test_a_foreign_draft_is_refused(): void {
        $elangid = (int) $this->fixture->elang->id;
        $other = $this->getDataGenerator()->create_module('elang', ['course' => $this->fixture->elang->course]);
        $foreign = $this->manager->get_or_create_draft((int) $other->id);

        $this->assert_refused(
            'error_draftchanged',
            (int) $other->id,
            fn() => $this->manager->set_activity_media($elangid, (int) $foreign->id, (int) $foreign->revision, self::OTHER)
        );
    }

    /**
     * A refused file upload (two media files) leaves files and columns as
     * they were: both are written in one transaction, after the checks.
     *
     * @return void
     */
    public function test_a_refused_upload_changes_neither_files_nor_columns(): void {
        $elangid = (int) $this->fixture->elang->id;
        $draft = $this->publishable_draft($elangid);
        $itemid = file_get_unused_draft_itemid();
        $usercontext = \context_user::instance((int) $this->fixture->teacher->id)->id;
        foreach (['a.mp4', 'b.mp4'] as $name) {
            get_file_storage()->create_file_from_string([
                'contextid' => $usercontext, 'component' => 'user', 'filearea' => 'draft',
                'itemid' => $itemid, 'filepath' => '/', 'filename' => $name,
            ], file_get_contents(__DIR__ . '/../../fixtures/media/ratio-16x9.mp4'));
        }
        $before = $this->snapshot($elangid);
        try {
            $this->manager->set_activity_media(
                $elangid,
                (int) $draft->id,
                (int) $draft->revision,
                ['kind' => 'file', 'mediadraftitemid' => $itemid, 'posterdraftitemid' => 0]
            );
            $this->fail('two media files were accepted');
        } catch (\moodle_exception $e) {
            $this->assertNotSame('error_draftrevisionmismatch', $e->errorcode);
        }
        $this->assertEquals($before, $this->snapshot($elangid));
    }
    /**
     * A refused medium from a form shown without a draft opens no draft:
     * creating the draft and storing the medium are one transaction.
     *
     * @return void
     */
    public function test_a_refused_medium_opens_no_empty_draft(): void {
        $elangid = (int) $this->fixture->elang->id;
        $contextid = (int) \context_module::instance((int) $this->fixture->elang->cmid)->id;
        $this->manager->discard_version((int) $this->fixture->draft->id, $contextid);

        $media = ['kind' => 'url', 'url' => 'javascript:alert(1)'];
        $this->assert_refused(
            'error_invalidsourceurl',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, 0, 0, $media)
        );
        $this->assertNull($this->manager->get_draft($elangid));
    }
}
