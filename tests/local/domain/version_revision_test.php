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

/**
 * Publishing, revisions and media of drafts, next to another activity (#49 AK4).
 *
 * Two activities each have a published version. Publishing, saving and
 * setting media in one must touch that activity's rows only; every change
 * of a draft is exactly one revision, a revision the caller does not hold
 * is refused, and removing a cue removes everything it owns.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_manager
 */
final class version_revision_test extends \advanced_testcase {
    /** @var version_manager */
    private $manager;
    /** @var \stdClass Activity X */
    private $x;
    /** @var \stdClass Activity Y */
    private $y;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Refused calls roll their transaction back.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->manager = new version_manager();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $this->x = $generator->create_instance(['course' => $course->id]);
        $this->y = $generator->create_instance(['course' => $course->id]);
        foreach ([$this->x, $this->y] as $elang) {
            $draft = $this->manager->create_draft((int) $elang->id, 2);
            $this->manager->save_draft_cues((int) $draft->id, [self::cue('a')]);
            $this->manager->publish((int) $draft->id, 2);
        }
    }

    /**
     * One cue with one gap that has an answer variant and a hint.
     *
     * @param string $key The cue key
     * @return mixed[]
     */
    private static function cue(string $key): array {
        return [
            'cuekey' => $key, 'sortorder' => 1, 'starttime' => 0, 'endtime' => 2000,
            'transcript' => 'Le chat dort', 'transcriptformat' => FORMAT_PLAIN,
            'gaps' => [[
                'gapkey' => $key . '-g1', 'sortorder' => 1, 'charstart' => 0, 'charlength' => 2,
                'solution' => 'Le', 'gradingalgorithm' => 'exact', 'maxlength' => 0, 'linkurl' => '',
                'answers' => [['sortorder' => 1, 'answer' => 'La', 'isregex' => 0]],
                'hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => 'L…', 'penalty' => 0.1]],
            ]],
        ];
    }

    /**
     * Publishing in X archives X's previous version and repoints X only; the
     * publisher is the given user, or the current one.
     *
     * @return void
     */
    public function test_publishing_touches_only_its_activity(): void {
        global $DB, $USER;
        $ypublished = (int) $DB->get_field('elang', 'currentversionid', ['id' => $this->y->id]);
        $xprevious = (int) $DB->get_field('elang', 'currentversionid', ['id' => $this->x->id]);
        $other = $this->getDataGenerator()->create_user();

        $draft = $this->manager->create_draft((int) $this->x->id, 2);
        $published = $this->manager->publish((int) $draft->id, (int) $other->id);
        $this->assertSame((int) $other->id, (int) $DB->get_field('elang_version', 'usermodified', ['id' => $draft->id]));
        $this->assertSame(version_manager::STATUS_ARCHIVED, $DB->get_field('elang_version', 'status', ['id' => $xprevious]));
        $this->assertSame((int) $draft->id, (int) $DB->get_field('elang', 'currentversionid', ['id' => $this->x->id]));
        $this->assertSame(version_manager::STATUS_PUBLISHED, $DB->get_field('elang_version', 'status', ['id' => $ypublished]));
        $this->assertSame($ypublished, (int) $DB->get_field('elang', 'currentversionid', ['id' => $this->y->id]));
        $this->assertSame(version_manager::STATUS_PUBLISHED, $published->status);

        $next = $this->manager->create_draft((int) $this->x->id, 2);
        $this->assertSame((int) $USER->id, $this->manager->publish((int) $next->id)->usermodified);
    }

    /**
     * A revision the caller does not hold is refused — revision 0 included,
     * since drafts start at 1 — by saving, publishing and setting media.
     *
     * @return void
     */
    public function test_a_revision_the_caller_does_not_hold_is_refused(): void {
        $draft = $this->manager->create_draft((int) $this->x->id, 2);
        $this->assertSame(1, (int) $draft->revision);
        $calls = [
            'save' => fn() => $this->manager->save_draft_content((int) $draft->id, [self::cue('a')], 0),
            'publish' => fn() => $this->manager->publish((int) $draft->id, 2, 0),
            'publish stale' => fn() => $this->manager->publish((int) $draft->id, 2, 2),
            'media' => fn() => $this->manager->set_draft_media((int) $draft->id, ['kind' => ''], 0),
        ];
        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("$name with a revision the caller does not hold");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_draftrevisionmismatch', $e->errorcode, $name);
            }
        }
        $saved = $this->manager->save_draft_content((int) $draft->id, [self::cue('a')], 1);
        $this->assertSame(2, $saved->revision);
    }

    /**
     * Removing a cue removes its gaps with their answers and hints; a key
     * cannot be saved and removed at once.
     *
     * @return void
     */
    public function test_removing_a_cue_removes_what_it_owns(): void {
        global $DB;
        $draft = $this->manager->create_draft((int) $this->x->id, 2);
        $this->manager->save_draft_cues((int) $draft->id, [self::cue('b')]);
        $gapids = $DB->get_fieldset_sql('SELECT g.id FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid
            WHERE c.versionid = ?', [$draft->id]);
        $this->assertCount(2, $gapids);
        try {
            $this->manager->save_draft_cues((int) $draft->id, [self::cue('a')], ['a']);
            $this->fail('a key saved and removed at once');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('A cue key cannot be saved and removed in the same call: a', $e->getMessage());
        }
        $this->manager->save_draft_cues((int) $draft->id, [], ['a', 'b']);
        [$insql, $params] = $DB->get_in_or_equal($gapids);
        $this->assertSame(0, $DB->count_records_select('elang_gap', "id $insql", $params));
        $this->assertSame(0, $DB->count_records_select('elang_gapanswer', "gapid $insql", $params));
        $this->assertSame(0, $DB->count_records_select('elang_gaphint', "gapid $insql", $params));
    }

    /**
     * An attempt pinned to a version of another activity is refused, and the
     * developer log names attempt, activity and version.
     *
     * @return void
     */
    public function test_a_foreign_pinned_version_is_logged(): void {
        global $DB;
        $foreign = (int) $DB->get_field('elang', 'currentversionid', ['id' => $this->y->id]);
        $attempt = (object) ['id' => 77, 'elangid' => $this->x->id, 'versionid' => $foreign];
        $this->assertFalse(version_manager::attempt_version_is_own($attempt));
        $this->assertDebuggingCalled("mod_elang: attempt 77 of activity {$this->x->id} is pinned to version {$foreign}, "
            . 'which is not a version of that activity; refusing to read it', DEBUG_DEVELOPER);
    }

    /**
     * A file medium keeps its poster; a poster alone is no medium and goes;
     * each change is exactly one revision, stored. The activity lock is
     * reported to an observer while it is held.
     *
     * @return void
     */
    public function test_file_media_and_posters(): void {
        global $DB;
        $draft = $this->manager->create_draft((int) $this->x->id, 2);
        $context = \context_module::instance(get_coursemodule_from_instance('elang', $this->x->id)->id);
        $events = [];
        version_manager::$onlock = function (bool $held) use (&$events) {
            $events[] = $held;
        };
        try {
            $set = $this->manager->set_draft_media(
                (int) $draft->id,
                ['kind' => 'file', 'mediadraftitemid' => $this->upload('a.mp4', $this->mp4()),
                'posterdraftitemid' => $this->upload(
                    'p.png',
                    $this->png()
                )]
            );
        } finally {
            version_manager::$onlock = null;
        }
        $this->assertSame([true, false], $events);
        $this->assertSame(2, $set->revision);
        $row = $DB->get_record('elang_version', ['id' => $draft->id]);
        $this->assertSame('file', $row->mediakind);
        $this->assertSame(2, (int) $row->revision);
        $fs = get_file_storage();
        $this->assertCount(1, $fs->get_area_files($context->id, 'mod_elang', 'poster', $draft->id, 'id', false));

        $this->manager->set_draft_media(
            (int) $draft->id,
            ['kind' => 'file', 'mediadraftitemid' => 0, 'posterdraftitemid' => $this->upload('p.png', $this->png())]
        );
        $row = $DB->get_record('elang_version', ['id' => $draft->id]);
        $this->assertNull($row->mediakind);
        $this->assertSame(3, (int) $row->revision);
        $this->assertCount(0, $fs->get_area_files($context->id, 'mod_elang', 'poster', $draft->id, 'id', false));
    }

    /**
     * The media page names the draft it was opened on: that draft receives
     * the medium; a draft id that is no longer the activity's draft is
     * refused.
     *
     * @return void
     */
    public function test_activity_media_goes_to_the_named_draft(): void {
        global $DB;
        $draft = $this->manager->create_draft((int) $this->x->id, 2);
        $publishedid = (int) $this->manager->get_published((int) $this->x->id)->id;
        $set = $this->manager->set_activity_media(
            (int) $this->x->id,
            (int) $draft->id,
            1,
            $publishedid,
            ['kind' => 'url', 'url' => 'https://example.org/a.mp4']
        );
        $this->assertSame((int) $draft->id, (int) $set->id);
        $this->assertSame('url', $DB->get_field('elang_version', 'mediakind', ['id' => $draft->id]));
        try {
            $this->manager->set_activity_media((int) $this->x->id, (int) $draft->id + 1000, 2, $publishedid, ['kind' => '']);
            $this->fail('a draft id that is not the activity\'s draft');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_draftchanged', $e->errorcode);
        }
    }

    /**
     * A file medium without draft item ids takes no files, even when the
     * user has a draft area with item id 1.
     *
     * @return void
     */
    public function test_missing_draft_ids_take_no_files(): void {
        global $DB, $USER;
        $draft = $this->manager->create_draft((int) $this->x->id, 2);
        $usercontextid = \context_user::instance($USER->id)->id;
        foreach (['a.mp4' => $this->mp4(), 'p.png' => $this->png()] as $name => $content) {
            get_file_storage()->create_file_from_string(['contextid' => $usercontextid, 'component' => 'user',
                'filearea' => 'draft', 'itemid' => 1, 'filepath' => '/', 'filename' => $name], $content);
        }
        $this->manager->set_draft_media((int) $draft->id, ['kind' => 'file']);
        $this->assertNull($DB->get_field('elang_version', 'mediakind', ['id' => $draft->id]));
        $context = \context_module::instance(get_coursemodule_from_instance('elang', $this->x->id)->id);
        $this->assertSame([], get_file_storage()->get_area_files($context->id, 'mod_elang', 'poster', $draft->id, 'id', false));
    }

    /**
     * A file in a fresh draft area of the current user.
     *
     * @param string $name File name
     * @param string $content Content
     * @return int The draft item id
     */
    private function upload(string $name, string $content): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string(
            ['contextid' => \context_user::instance($USER->id)->id,
            'component' => 'user', 'filearea' => 'draft', 'itemid' => $draftid, 'filepath' => '/', 'filename' => $name],
            $content
        );
        return $draftid;
    }

    /**
     * A real MP4 file.
     *
     * @return string
     */
    private function mp4(): string {
        return file_get_contents(__DIR__ . '/../../fixtures/media/ratio-16x9.mp4');
    }

    /**
     * A real PNG image.
     *
     * @return string
     */
    private function png(): string {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagepng($image);
        return (string) ob_get_clean();
    }
}
