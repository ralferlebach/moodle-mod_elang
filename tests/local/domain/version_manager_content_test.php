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

use mod_elang\fixtures\content_fixtures;

/**
 * What a version stores, copies and hashes, at its edges (#43, #49 AK2).
 *
 * Optional gap fields survive a save; sparse versions (no cues, cues without
 * gaps) are copied, hashed and edited without losing or inventing anything;
 * a delta save that would push the stored version over the cue budget is
 * refused and leaves the draft unchanged; a file medium saved without an
 * upload clears the medium; and every change runs while the activity lock is
 * held, which is released afterwards.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_manager
 */
final class version_manager_content_test extends \advanced_testcase {
    /** @var \mod_elang_generator */
    private $generator;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/content_fixtures.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // A refused save must really be rolled back, not just inside the
        // test's own transaction.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
    }

    protected function tearDown(): void {
        version_manager::$onlock = null;
        parent::tearDown();
    }

    /**
     * A new activity with a draft.
     *
     * @return array [activity, draft]
     */
    private function draft(): array {
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        return [$elang, (new version_manager())->get_or_create_draft((int) $elang->id)];
    }

    /**
     * A maximum length and a link are stored and read back; without them the
     * stored gap has none.
     *
     * @return void
     */
    public function test_optional_gap_fields_round_trip(): void {
        global $DB;
        [, $draft] = $this->draft();
        $manager = new version_manager();

        $manager->save_draft_content((int) $draft->id, content_fixtures::payload([
            'maxlength' => 12, 'linkurl' => 'https://dictionary.example.org/chat',
        ]));
        $gap = $DB->get_record('elang_gap', ['gapkey' => 'g1'], '*', MUST_EXIST);
        $this->assertSame(12, (int) $gap->maxlength);
        $this->assertSame('https://dictionary.example.org/chat', $gap->linkurl);
        $loaded = $manager->load_version_content((int) $draft->id)[0]['gaps'][0];
        $this->assertSame(12, $loaded['maxlength']);

        $manager->save_draft_content((int) $draft->id, content_fixtures::payload());
        $gap = $DB->get_record('elang_gap', ['gapkey' => 'g1'], '*', MUST_EXIST);
        $this->assertNull($gap->maxlength);
        $this->assertNull($gap->linkurl);
    }

    /**
     * Sparse versions: the hash of a version without cues differs from one
     * with a gapless cue; a draft branched from a published version without
     * cues or without gaps copies exactly that; a hint stored without text
     * reads back as an empty text.
     *
     * @return void
     */
    public function test_sparse_versions_are_hashed_and_copied_faithfully(): void {
        global $DB;
        $course = $this->getDataGenerator()->create_course();
        $manager = new version_manager();

        $empty = $this->generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $published = $this->generator->create_version(['elangid' => $empty->id, 'status' => 'published']);
        $DB->set_field('elang', 'currentversionid', $published->id, ['id' => $empty->id]);
        $emptyhash = $manager->compute_content_hash((int) $published->id);
        $draft = $manager->get_or_create_draft((int) $empty->id);
        $this->assertNotSame((int) $published->id, (int) $draft->id);
        $this->assertSame([], $manager->load_version_content((int) $draft->id));
        $this->assertSame($emptyhash, $manager->compute_content_hash((int) $draft->id));

        $gapless = $this->generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $source = $this->generator->create_version(['elangid' => $gapless->id, 'status' => 'published']);
        $DB->set_field('elang', 'currentversionid', $source->id, ['id' => $gapless->id]);
        $this->generator->create_cue(['versionid' => $source->id, 'cuekey' => 'c1', 'transcript' => 'Bonjour']);
        $gaplesshash = $manager->compute_content_hash((int) $source->id);
        $this->assertNotSame($emptyhash, $gaplesshash);
        $copy = $manager->get_or_create_draft((int) $gapless->id);
        $content = $manager->load_version_content((int) $copy->id);
        $this->assertCount(1, $content);
        $this->assertSame('Bonjour', $content[0]['transcript']);
        $this->assertSame([], $content[0]['gaps']);

        $cue = $this->generator->create_cue(['versionid' => $copy->id, 'cuekey' => 'c2', 'transcript' => 'Le chat']);
        $gap = $this->generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);
        $DB->insert_record('elang_gaphint', (object) ['gapid' => $gap->id, 'level' => 1, 'hinttype' => 'text',
            'hinttext' => null, 'penalty' => 0]);
        $hints = $manager->load_version_content((int) $copy->id)[1]['gaps'][0]['hints'];
        $this->assertSame('', $hints[0]['hinttext']);
    }

    /**
     * Removing a cue without gaps through a delta save removes just that cue.
     *
     * @return void
     */
    public function test_removing_a_gapless_cue(): void {
        global $DB;
        [, $draft] = $this->draft();
        $this->generator->create_cue(['versionid' => $draft->id, 'cuekey' => 'bare', 'transcript' => 'Merci']);
        $this->generator->create_cue(['versionid' => $draft->id, 'cuekey' => 'kept', 'transcript' => 'Salut']);

        (new version_manager())->save_draft_cues((int) $draft->id, [], ['bare']);

        $this->assertSame(['kept'], array_values($DB->get_fieldset_select(
            'elang_cue',
            'cuekey',
            'versionid = ?',
            [$draft->id]
        )));
    }

    /**
     * A delta save that would leave more cues than a version may hold is
     * refused, and the draft is unchanged.
     *
     * @return void
     */
    public function test_a_delta_save_over_the_cue_budget_is_refused(): void {
        global $DB;
        [, $draft] = $this->draft();
        $rows = [];
        for ($i = 0; $i < content_validator::MAX_CUES; $i++) {
            $rows[] = (object) ['versionid' => $draft->id, 'cuekey' => 'k' . $i, 'sortorder' => $i, 'starttime' => $i,
                'endtime' => $i + 1, 'transcript' => '', 'transcriptformat' => FORMAT_PLAIN];
        }
        $DB->insert_records('elang_cue', $rows);
        $revision = (int) $DB->get_field('elang_version', 'revision', ['id' => $draft->id]);

        try {
            (new version_manager())->save_draft_cues((int) $draft->id, content_fixtures::payload([], ['cuekey' => 'extra']));
            $this->fail('a cue beyond the budget was stored');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_contentlimit', $e->errorcode);
        }
        $this->assertSame(content_validator::MAX_CUES, $DB->count_records('elang_cue', ['versionid' => $draft->id]));
        $this->assertFalse($DB->record_exists('elang_cue', ['versionid' => $draft->id, 'cuekey' => 'extra']));
        $this->assertSame($revision, (int) $DB->get_field('elang_version', 'revision', ['id' => $draft->id]));
    }

    /**
     * A file medium saved without any upload area is no medium: the draft's
     * stored file and poster are removed and the kind is cleared.
     *
     * @return void
     */
    public function test_a_file_medium_without_upload_clears_the_medium(): void {
        [$elang, $draft] = $this->draft();
        $context = \context_module::instance((int) $elang->cmid);
        $fs = get_file_storage();
        $fs->create_file_from_pathname(
            ['contextid' => $context->id, 'component' => 'mod_elang', 'filearea' => 'media',
            'itemid' => $draft->id, 'filepath' => '/', 'filename' => 'clip.mp4'],
            __DIR__ . '/../../fixtures/media/ratio-4x3.mp4'
        );

        $version = (new version_manager())->set_draft_media((int) $draft->id, ['kind' => 'file']);

        $this->assertNull($version->mediakind);
        $this->assertNull($version->mediamime);
        $this->assertSame([], $fs->get_area_files($context->id, 'mod_elang', 'media', $draft->id, 'id', false));
    }

    /**
     * The change runs between taking and releasing the activity lock: when
     * the lock is taken the draft is untouched, when it is released the new
     * revision is committed.
     *
     * @return void
     */
    public function test_changes_run_under_the_activity_lock(): void {
        global $DB;
        [, $draft] = $this->draft();
        $before = (int) $DB->get_field('elang_version', 'revision', ['id' => $draft->id]);
        $events = [];
        version_manager::$onlock = function (bool $held) use (&$events, $DB, $draft): void {
            $events[] = [$held, (int) $DB->get_field('elang_version', 'revision', ['id' => $draft->id])];
        };

        (new version_manager())->save_draft_content((int) $draft->id, content_fixtures::payload());

        $this->assertSame([[true, $before], [false, $before + 1]], $events);
    }
}
