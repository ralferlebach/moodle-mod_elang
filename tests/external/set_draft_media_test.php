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

namespace mod_elang\external;

use core_external\external_api;
use mod_elang\fixtures\authoring_test_fixture_builder;

/**
 * Tests for the set_draft_media external function.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\external\set_draft_media
 */
final class set_draft_media_test extends \advanced_testcase {
    /** @var \stdClass */
    private $teacher;

    /** @var \stdClass */
    private $student;

    /** @var \stdClass */
    private $draft;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();

        require_once(__DIR__ . '/../fixtures/authoring_test_fixture.php');
        $fixture = authoring_test_fixture_builder::create($this);
        $this->teacher = $fixture->teacher;
        $this->student = $fixture->student;
        $this->draft = $fixture->draft;
    }

    /**
     * A manager can set url media and gets the descriptor back.
     *
     * @return void
     */
    public function test_manager_sets_url_media(): void {
        $this->setUser($this->teacher);

        $result = set_draft_media::execute(
            (int) $this->draft->id,
            (int) $this->draft->revision,
            'url',
            'https://example.org/video.mp4',
            '',
            '',
            'video/mp4',
            120
        );
        $result = external_api::clean_returnvalue(set_draft_media::execute_returns(), $result);

        $this->assertSame('url', $result['mediakind']);
        $this->assertSame((int) $this->draft->revision + 1, $result['revision'], 'a new medium is a new revision');
        $this->assertSame('https://example.org/video.mp4', $result['mediaurl']);
        $this->assertSame('video/mp4', $result['mediamime']);
        $this->assertSame(120, $result['mediaduration']);
    }

    /**
     * A file uploaded to a draft area is saved onto the version, and
     * get_version_content then hands back its name and URL for the editor.
     *
     * @covers \mod_elang\external\get_version_content
     * @return void
     */
    public function test_file_media_is_saved_and_exposed_by_get_version_content(): void {
        $this->setUser($this->teacher);

        $draftitemid = file_get_unused_draft_itemid();
        get_file_storage()->create_file_from_string([
            'contextid' => \context_user::instance((int) $this->teacher->id)->id,
            'component' => 'user',
            'filearea' => 'draft',
            'itemid' => $draftitemid,
            'filepath' => '/',
            'filename' => 'clip.mp4',
        ], file_get_contents(__DIR__ . '/../fixtures/media/ratio-16x9.mp4'));

        $saved = set_draft_media::execute(
            (int) $this->draft->id,
            (int) $this->draft->revision,
            'file',
            '',
            '',
            '',
            'video/mp4',
            0,
            ['mediadraftitemid' => $draftitemid, 'posterdraftitemid' => 0]
        );
        $saved = external_api::clean_returnvalue(set_draft_media::execute_returns(), $saved);
        $this->assertSame('file', $saved['mediakind']);

        $content = get_version_content::execute((int) $this->draft->id);
        $content = external_api::clean_returnvalue(get_version_content::execute_returns(), $content);

        $this->assertSame('file', $content['mediakind']);
        $this->assertSame('clip.mp4', $content['mediafilename']);
        $this->assertNotSame('', $content['mediafileurl']);
    }

    /**
     * A user without mod/elang:manage cannot change the medium.
     *
     * @return void
     */
    public function test_setting_media_requires_the_manage_capability(): void {
        $this->setUser($this->student);

        $this->expectException(\required_capability_exception::class);
        set_draft_media::execute((int) $this->draft->id, (int) $this->draft->revision, 'url', 'https://example.org/video.mp4');
    }
    /**
     * A medium sent against an older revision is refused and changes
     * nothing (#43); a negative token cannot skip the check.
     *
     * @return void
     */
    public function test_an_older_revision_is_refused(): void {
        global $DB;

        $this->setUser($this->teacher);
        $seen = (int) $this->draft->revision;
        set_draft_media::execute((int) $this->draft->id, $seen, 'url', 'https://example.org/first.mp4');
        $before = $DB->get_record('elang_version', ['id' => $this->draft->id]);

        foreach ([$seen, -1] as $token) {
            try {
                set_draft_media::execute((int) $this->draft->id, $token, 'url', 'https://example.org/second.mp4');
                $this->fail("token $token was accepted");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_draftrevisionmismatch', $e->errorcode);
            }
        }
        $this->assertEquals($before, $DB->get_record('elang_version', ['id' => $this->draft->id]));
    }
}
