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
 * Exact boundaries of the media policy (#49 AK2/AK4, critical module).
 *
 * Written from the mutants Infection left alive in media_policy: each case
 * pins one limit, anchor or combination rule exactly at its edge, so a policy
 * that is off by one, unanchored or case-sensitive where it should not be is
 * caught. The policy is a security boundary (no active content, no
 * credentials in links, no file the course would refuse).
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\media_policy
 */
final class media_policy_boundaries_test extends \advanced_testcase {
    /** @var \stdClass */
    private $course;
    /** @var \context_module */
    private $context;
    /** @var \stdClass */
    private $elang;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')
            ->create_instance(['course' => $this->course->id]);
        $this->context = \context_module::instance(get_coursemodule_from_instance('elang', $this->elang->id)->id);
    }

    /**
     * URLs exactly at the edges of the rules.
     *
     * @dataProvider url_provider
     * @param string $url
     * @param bool $expected
     * @return void
     */
    public function test_url_edges(string $url, bool $expected): void {
        $this->assertSame($expected, media_policy::is_http_url($url));
    }

    /**
     * URL cases.
     *
     * @return array
     */
    public static function url_provider(): array {
        $prefix = 'https://example.org/';
        $room = media_policy::MAX_URL_LENGTH - strlen($prefix);
        return [
            'exactly the maximum length' => [$prefix . str_repeat('a', $room), true],
            'one character too long' => [$prefix . str_repeat('a', $room + 1), false],
            'upper-case scheme' => ['HTTPS://example.org/a.mp4', true],
            'user name without password' => ['https://user@example.org/a.mp4', false],
            'password without user name' => ['https://:secret@example.org/a.mp4', false],
            'host with an underscore after valid characters' => ['https://exa_mple.org/a.mp4', false],
            'host ending in a dot' => ['https://example.org./a.mp4', false],
            'upper-case IPv6 literal' => ['https://[2001:DB8::1]/a.mp4', true],
            'non-ASCII letter host' => ['https://café.example/a.mp4', true],
            'single-character host' => ['https://a/clip.mp4', true],
        ];
    }

    /**
     * Normalisation keeps exactly what each kind allows, trimmed, with the duration rules at their edges.
     *
     * @return void
     */
    public function test_normalise_edges(): void {
        $url = media_policy::normalise(['kind' => 'url', 'url' => '  https://example.org/a.mp4  ', 'mime' => ' video/mp4 ']);
        $this->assertSame('https://example.org/a.mp4', $url['url'], 'the URL is stored trimmed');
        $this->assertSame('video/mp4', $url['mime'], 'the MIME hint is stored trimmed');
        $this->assertNull($url['duration'], 'no duration given is no duration, not one second');

        $link = ['kind' => 'url', 'url' => 'https://example.org/a'];
        $this->assertNull(media_policy::normalise($link)['mime']);
        $this->assertSame(5, media_policy::normalise($link + ['duration' => 5])['duration']);
        $this->assertNull(media_policy::normalise($link + ['duration' => 0])['duration']);
        $this->assertSame(
            media_policy::MAX_DURATION,
            media_policy::normalise(['kind' => 'url', 'url' => 'https://example.org/a',
            'duration' => media_policy::MAX_DURATION])['duration'],
            'the maximum itself is allowed'
        );
        $this->assertNull(media_policy::normalise(['kind' => '', 'duration' => 30])['duration'], 'no medium, no duration');

        foreach (['xaudio/mp4', 'audio/mp4 x', 'audio/mp4;codecs=x', 'video/' . str_repeat('a', 62)] as $mime) {
            try {
                media_policy::normalise(['kind' => 'url', 'url' => 'https://example.org/a', 'mime' => $mime]);
                $this->fail("MIME hint '$mime' was accepted");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_invalidmediamime', $e->errorcode);
            }
        }
        try {
            media_policy::normalise(['kind' => 'provider', 'provider' => 'youtube', 'providerref' => '<b>not an id</b>']);
            $this->fail('an invalid reference was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_invalidproviderref', $e->errorcode);
            $this->assertSame(s('<b>not an id</b>'), $e->a, 'the refused reference is reported, escaped');
        }
    }

    /**
     * The file-manager options allow exactly one file, no subfolders and only the intended types.
     *
     * @return void
     */
    public function test_file_manager_options(): void {
        $this->assertSame(
            ['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => 0, 'accepted_types' => ['video', 'audio']],
            media_policy::media_file_options()
        );
        $this->assertSame(['subdirs' => 0, 'maxfiles' => 1, 'maxbytes' => 0,
            'accepted_types' => ['.jpg', '.jpeg', '.png', '.gif', '.webp']], media_policy::poster_file_options());
        $this->assertSame(1234, media_policy::media_file_options(1234)['maxbytes']);
    }

    /**
     * The course limit applies; without a site limit the course limit still decides.
     *
     * @return void
     */
    public function test_max_bytes_follows_course_and_site(): void {
        global $CFG, $DB;
        $DB->set_field('course', 'maxbytes', 2048, ['id' => $this->course->id]);
        $this->assertSame(2048, media_policy::max_bytes((int) $this->course->id));
        unset($CFG->maxbytes);
        $this->assertSame(2048, media_policy::max_bytes((int) $this->course->id));
        $DB->set_field('course', 'maxbytes', 0, ['id' => $this->course->id]);
        $this->assertGreaterThan(1, media_policy::max_bytes((int) $this->course->id), 'no limit set is not a limit of one byte');
    }

    /**
     * Draft checks: a file exactly at the limit passes, one byte over is refused, 0 means no limit.
     *
     * @return void
     */
    public function test_draft_size_limit_edges(): void {
        $mp4 = $this->mp4();
        $size = strlen($mp4);
        $this->assertSame('video/mp4', media_policy::check_draft_files($this->draft(['a.mp4' => $mp4]), 0, $size));
        $this->assertSame('video/mp4', media_policy::check_draft_files($this->draft(['a.mp4' => $mp4]), 0, 0));
        try {
            media_policy::check_draft_files($this->draft(['a.mp4' => $mp4]), 0, $size - 1);
            $this->fail('a file one byte over the limit was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_mediafiletoolarge', $e->errorcode);
        }
    }

    /**
     * The content type of an empty file is unknown, and content_type() is usable from outside.
     *
     * @return void
     */
    public function test_content_type_of_an_empty_and_a_real_file(): void {
        $this->assertSame('', media_policy::content_type($this->stored('media', 'empty.mp4', '')));
        $this->assertSame('video/mp4', media_policy::content_type($this->stored('media', 'a.mp4', $this->mp4(), 2)));
    }

    /**
     * Serving: Moodle's extension-derived names for allowed types, and upper-case recorded types, are served.
     *
     * @return void
     */
    public function test_servable_accepts_recorded_aliases_of_allowed_types(): void {
        $jpeg = $this->jpeg();
        $this->assertTrue(media_policy::is_servable('poster', $this->stored('poster', 'p.jpg', $jpeg, 1, 'image/pjpeg')));
        $this->assertTrue(media_policy::is_servable('poster', $this->stored('poster', 'q.jpg', $jpeg, 2, 'IMAGE/JPEG')));
        $this->assertFalse(
            media_policy::is_servable('media', $this->stored('media', 'p.jpg', $jpeg, 3, 'image/jpeg')),
            'a picture is not a medium'
        );
        $this->assertTrue(media_policy::is_servable('media', $this->stored('media', 'a.mp4', $this->mp4(), 4, 'video/mpeg')));
    }

    /**
     * Stored combinations: a URL medium is fine on its own, a URL next to a provider medium is not.
     *
     * @return void
     */
    public function test_stored_url_and_provider_combinations(): void {
        $version = $this->version(['mediakind' => 'url', 'mediaurl' => 'https://example.org/a.mp4']);
        media_policy::assert_version_media($version, (int) $this->context->id);

        $version = $this->version(['mediakind' => 'provider', 'mediaprovider' => 'youtube',
            'mediaproviderref' => 'dQw4w9WgXcQ', 'mediaurl' => 'https://example.org/a.mp4']);
        $this->assert_refused($version, 'error_mediacombination');
    }

    /**
     * Stored file media: the stored MIME column is not re-checked (an Ogg file is application/ogg), the poster is.
     *
     * @return void
     */
    public function test_stored_file_media_and_poster_rules(): void {
        global $DB;
        $version = $this->version(['mediakind' => 'file', 'mediamime' => 'application/ogg']);
        $this->stored('media', 'a.mp4', $this->mp4(), (int) $version->id, 'video/mp4', $this->context->id, 'mod_elang');
        media_policy::assert_version_media($version, (int) $this->context->id);

        $html = $this->stored(
            'poster',
            'p.jpg',
            '<html><script>alert(1)</script></html>',
            (int) $version->id,
            'image/jpeg',
            $this->context->id,
            'mod_elang'
        );
        $this->assert_refused($version, 'error_invalidposterfile');
        $html->delete();

        $jpeg = $this->jpeg();
        $this->stored('poster', 'p.jpg', $jpeg, (int) $version->id, 'image/jpeg', $this->context->id, 'mod_elang');
        media_policy::assert_version_media($version, (int) $this->context->id);
        $DB->set_field('course', 'maxbytes', strlen($jpeg) - 1, ['id' => $this->course->id]);
        $this->assert_refused($version, 'error_mediafiletoolarge');
    }

    /**
     * Assert that the stored medium is refused with a code.
     *
     * @param \stdClass $version
     * @param string $code
     * @return void
     */
    private function assert_refused(\stdClass $version, string $code): void {
        try {
            media_policy::assert_version_media($version, (int) $this->context->id);
            $this->fail("expected $code");
        } catch (\moodle_exception $e) {
            $this->assertSame($code, $e->errorcode);
        }
    }

    /**
     * A draft version row with media columns.
     *
     * @param array $media
     * @return \stdClass
     */
    private function version(array $media): \stdClass {
        global $DB;
        $draft = (new version_manager())->create_draft((int) $this->elang->id, 2);
        foreach ($media as $column => $value) {
            $draft->$column = $value;
        }
        $DB->update_record('elang_version', $draft);
        return $DB->get_record('elang_version', ['id' => $draft->id]);
    }

    /**
     * A stored file.
     *
     * @param string $area
     * @param string $name
     * @param string $content
     * @param int $itemid
     * @param string|null $mimetype recorded type, null to let Moodle decide
     * @param int|null $contextid default the activity
     * @param string $component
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

    /**
     * Files in a fresh draft area of the current user.
     *
     * @param array $files name => content
     * @return int draft item id
     */
    private function draft(array $files): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        foreach ($files as $name => $content) {
            $this->stored('draft', $name, $content, $draftid, null, (int) \context_user::instance($USER->id)->id, 'user');
        }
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
     * A real JPEG image.
     *
     * @return string
     */
    private function jpeg(): string {
        $image = imagecreatetruecolor(4, 4);
        ob_start();
        imagejpeg($image);
        return (string) ob_get_clean();
    }
}
