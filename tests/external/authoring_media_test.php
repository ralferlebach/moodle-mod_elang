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
 * The medium as the authoring web services write and read it (#43 AK1/AK2, #47 AK1).
 *
 * A provider medium is checked before anything is stored (unknown provider,
 * unusable reference) and stored with the normalised reference; the write
 * and the read endpoint then report the same media fields. A file medium
 * brings its poster; a file medium sent without any draft areas is no
 * medium.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\external\set_draft_media
 * @covers     \mod_elang\external\get_version_content
 * @covers     \mod_elang\external\authoring_helper
 */
final class authoring_media_test extends \advanced_testcase {
    /** @var \stdClass */
    private $teacher;

    /** @var \stdClass */
    private $draft;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        require_once(__DIR__ . '/../fixtures/authoring_test_fixture.php');
        $fixture = authoring_test_fixture_builder::create($this);
        $this->teacher = $fixture->teacher;
        $this->draft = $fixture->draft;
        $this->setUser($this->teacher);
    }

    /**
     * Set a medium through the web service.
     *
     * @param string $kind The kind
     * @param string $provider The provider
     * @param string $providerref The reference
     * @param int[]|null $files The draft areas, null to leave them out
     * @return array The cleaned response
     */
    private function set(string $kind, string $provider = '', string $providerref = '', ?array $files = null): array {
        $args = [(int) $this->draft->id, (int) $this->draft->revision, $kind, '', $provider, $providerref, '', 0];
        if ($files !== null) {
            $args[] = $files;
        }
        $result = set_draft_media::execute(...$args);
        $this->draft->revision = (int) $result['revision'];
        return external_api::clean_returnvalue(set_draft_media::execute_returns(), $result);
    }

    /**
     * A provider link is stored as the provider's video id, and the read
     * endpoint reports exactly the media fields the write endpoint returned.
     *
     * @return void
     */
    public function test_a_provider_medium_is_normalised_and_read_back_identically(): void {
        $saved = $this->set('provider', 'youtube', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');

        $this->assertSame('provider', $saved['mediakind']);
        $this->assertSame('youtube', $saved['mediaprovider']);
        $this->assertSame('dQw4w9WgXcQ', $saved['mediaproviderref']);

        $read = external_api::clean_returnvalue(
            get_version_content::execute_returns(),
            get_version_content::execute((int) $this->draft->id)
        );
        foreach (['mediakind', 'mediaurl', 'mediaprovider', 'mediaproviderref', 'mediamime', 'mediaduration'] as $field) {
            $this->assertSame($saved[$field], $read[$field], $field);
        }
        $this->assertSame('', $read['mediafilename']);
        $this->assertSame(['youtube', 'vimeo'], array_column($read['mediaproviders'], 'key'));
    }

    /**
     * An unknown provider or an unusable reference is refused and nothing is
     * stored.
     *
     * @return void
     */
    public function test_unusable_provider_media_are_refused(): void {
        global $DB;
        $before = $DB->get_record('elang_version', ['id' => $this->draft->id]);

        foreach (
            [['dailymotion', 'x7tgad0', 'error_unknownmediaprovider'],
                ['youtube', 'not a video', 'error_invalidproviderref']] as [$provider, $ref, $error]
        ) {
            try {
                $this->set('provider', $provider, $ref);
                $this->fail("$provider $ref was accepted");
            } catch (\moodle_exception $e) {
                $this->assertSame($error, $e->errorcode);
            }
        }
        $this->assertEquals($before, $DB->get_record('elang_version', ['id' => $this->draft->id]));
    }

    /**
     * A file medium with a poster: both are reported with name and URL; sent
     * again without draft areas, the file medium is cleared.
     *
     * @return void
     */
    public function test_file_medium_with_poster_and_without_areas(): void {
        $usercontext = \context_user::instance((int) $this->teacher->id);
        $fs = get_file_storage();
        $draft = ['contextid' => $usercontext->id, 'component' => 'user', 'filearea' => 'draft', 'filepath' => '/'];
        $mediaid = file_get_unused_draft_itemid();
        $fs->create_file_from_pathname(
            $draft + ['itemid' => $mediaid, 'filename' => 'clip.mp4'],
            __DIR__ . '/../fixtures/media/ratio-9x16.mp4'
        );
        $posterid = file_get_unused_draft_itemid();
        $fs->create_file_from_string($draft + ['itemid' => $posterid, 'filename' => 'still.png'], base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='
        ));

        $saved = $this->set('file', '', '', ['mediadraftitemid' => $mediaid, 'posterdraftitemid' => $posterid]);
        $this->assertSame('file', $saved['mediakind']);
        $this->assertSame('video/mp4', $saved['mediamime']);

        $read = get_version_content::execute((int) $this->draft->id);
        $this->assertSame('still.png', $read['posterfilename']);
        $this->assertStringContainsString('/mod_elang/poster/' . $this->draft->id . '/still.png', $read['posterfileurl']);
        $this->assertStringContainsString('/mod_elang/media/' . $this->draft->id . '/clip.mp4', $read['mediafileurl']);

        $cleared = $this->set('file');
        $this->assertSame('', $cleared['mediakind']);
        $read = get_version_content::execute((int) $this->draft->id);
        $this->assertSame('', $read['mediafilename']);
        $this->assertSame('', $read['posterfileurl']);
    }
}
