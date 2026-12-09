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
 * The media policy on every channel: URL rules, provider allowlist, file types
 * from the bytes, file counts and sizes, draft ownership, stored combinations
 * and delivery.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\media_policy
 * @covers     \mod_elang\local\domain\version_manager::set_draft_media
 * @covers     ::mod_elang_pluginfile
 */
final class media_policy_test extends \advanced_testcase {
    /** @var string A one-pixel PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /** @var \stdClass */
    private $course;

    /** @var \stdClass */
    private $elang;

    /** @var \context_module */
    private $context;

    /** @var version_manager */
    private $manager;

    /**
     * An activity with a draft, and an admin session for the draft areas.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The refused operations roll their own transactions back; with the
        // default rollback-based reset that would poison every later write.
        $this->preventResetByRollback();
        $this->setAdminUser();
        $this->course = $this->getDataGenerator()->create_course();
        $this->elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')
            ->create_instance(['course' => $this->course->id]);
        $this->context = \context_module::instance(get_coursemodule_from_instance('elang', $this->elang->id)->id);
        $this->manager = new version_manager();
    }

    /**
     * Put files into a fresh draft area of a user.
     *
     * @param array $files filename => content
     * @param int|null $userid The owner, default the current user
     * @return int The draft item id
     */
    private function draft(array $files, ?int $userid = null): int {
        global $USER;
        $draftid = file_get_unused_draft_itemid();
        foreach ($files as $name => $content) {
            get_file_storage()->create_file_from_string([
                'contextid' => \context_user::instance($userid ?? (int) $USER->id)->id,
                'component' => 'user',
                'filearea' => 'draft',
                'itemid' => $draftid,
                'filepath' => '/',
                'filename' => $name,
            ], $content);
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
     * Only absolute http(s) URLs with a host and nothing a browser reads
     * differently pass.
     *
     * @return void
     */
    public function test_url_rules(): void {
        foreach (
            [
            'https://example.org/clip.mp4', 'http://example.org:8080/a/b.webm?x=1#t=3', 'https://[2001:db8::1]/a.mp4',
            'https://bücher.example/clip.mp4',
            ] as $ok
        ) {
            $this->assertTrue(media_policy::is_http_url($ok), $ok);
        }
        foreach (
            [
            'javascript:alert(1)', 'data:video/mp4;base64,AAAA', 'ftp://example.org/a.mp4', '//example.org/a.mp4',
            'https:///nohost', 'https://user:pass@example.org/a.mp4', "https://example.org/a b.mp4",
            "https://example.org/\n.mp4", 'https://example.org\\@evil.example/', 'not-an-address', '',
            'https://' . str_repeat('a', media_policy::MAX_URL_LENGTH) . '.org/', "https://ex\xC3\x28mple.org/",
            'https://-bad-.example/', 'file:///etc/passwd',
            ] as $bad
        ) {
            $this->assertFalse(media_policy::is_http_url($bad), $bad);
        }
    }

    /**
     * Normalisation: the allowlist, normalised references, kind combinations,
     * MIME hints and durations.
     *
     * @return void
     */
    public function test_normalise(): void {
        $provider = media_policy::normalise([
            'kind' => 'provider', 'provider' => 'youtube', 'providerref' => 'https://youtu.be/dQw4w9WgXcQ', 'url' => 'x',
        ]);
        $this->assertSame('dQw4w9WgXcQ', $provider['providerref']);
        $this->assertNull($provider['url']);

        $refused = [
            'unknown kind' => [['kind' => 'iframe'], 'error_invalidmediakind'],
            'unknown provider' => [
                ['kind' => 'provider', 'provider' => 'evil', 'providerref' => 'x'],
                'error_unknownmediaprovider',
            ],
            'provider confusion' => [['kind' => 'provider', 'provider' => 'youtube',
                'providerref' => 'https://vimeo.com/76979871'], 'error_invalidproviderref'],
            'bad url' => [['kind' => 'url', 'url' => 'javascript:alert(1)'], 'error_invalidsourceurl'],
            'html mime' => [['kind' => 'url', 'url' => 'https://example.org/a', 'mime' => 'text/html'], 'error_invalidmediamime'],
            'negative duration' => [['kind' => 'url', 'url' => 'https://example.org/a', 'duration' => -1],
                'error_invalidmediaduration'],
            'too long' => [['kind' => '', 'duration' => media_policy::MAX_DURATION + 1], 'error_invalidmediaduration'],
        ];
        foreach ($refused as $name => [$media, $code]) {
            try {
                media_policy::normalise($media);
                $this->fail("$name was accepted");
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode, $name);
            }
        }
    }

    /**
     * Legitimate audio/video and poster uploads keep working, and the stored
     * MIME type comes from the bytes rather than the request.
     *
     * @return void
     */
    public function test_legitimate_file_and_poster_are_stored(): void {
        $draft = $this->manager->get_or_create_draft($this->elang->id);
        $version = $this->manager->set_draft_media($draft->id, [
            'kind' => 'file',
            'mime' => 'audio/x-spoofed',
            'mediadraftitemid' => $this->draft(['clip.mp4' => $this->mp4()]),
            'posterdraftitemid' => $this->draft(['poster.png' => base64_decode(self::PNG)]),
        ]);
        $this->assertSame('file', $version->mediakind);
        $this->assertSame('video/mp4', $version->mediamime);
        $fs = get_file_storage();
        $this->assertCount(1, $fs->get_area_files($this->context->id, 'mod_elang', 'media', $draft->id, 'id', false));
        $this->assertCount(1, $fs->get_area_files($this->context->id, 'mod_elang', 'poster', $draft->id, 'id', false));
        media_policy::assert_version_media($version, (int) $this->context->id);
    }

    /**
     * Spoofed types, active content, several files and oversized files are
     * refused before anything reaches the version, which keeps its medium.
     *
     * @return void
     */
    public function test_bad_uploads_are_refused_without_side_effects(): void {
        global $CFG, $DB;
        $draft = $this->manager->get_or_create_draft($this->elang->id);
        $this->manager->set_draft_media($draft->id, ['kind' => 'url', 'url' => 'https://example.org/keep.mp4']);

        $CFG->maxbytes = 2048;
        $cases = [
            'html renamed to mp4' => [['clip.mp4' => '<html><script>alert(1)</script></html>'], 0, 'error_invalidmediafile'],
            'svg poster' => [['clip.mp4' => 'MP4'], -1, 'error_invalidposterfile'],
            'two media files' => [['a.mp4' => 'MP4', 'b.mp4' => 'MP4'], 0, 'error_toomanymediafiles'],
            'oversized' => [['big.mp4' => 'MP4'], 0, 'error_mediafiletoolarge'],
        ];
        foreach ($cases as $name => [$files, $poster, $code]) {
            $files = array_map(fn($c) => $c === 'MP4' ? $this->mp4() : $c, $files);
            if ($name !== 'oversized') {
                $CFG->maxbytes = 0;
            }
            $posterid = $poster === -1
                ? $this->draft(['poster.svg' => '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'])
                : 0;
            if ($name === 'svg poster') {
                $files = ['clip.mp4' => $this->mp4()];
            }
            try {
                $this->manager->set_draft_media($draft->id, [
                    'kind' => 'file',
                    'mediadraftitemid' => $this->draft($files),
                    'posterdraftitemid' => $posterid,
                ]);
                $this->fail("$name was accepted");
            } catch (\moodle_exception $e) {
                $this->assertSame($code, $e->errorcode, $name);
            }
            $CFG->maxbytes = 2048;
            $kept = $DB->get_record('elang_version', ['id' => $draft->id]);
            $this->assertSame('url', $kept->mediakind, $name);
            $this->assertSame('https://example.org/keep.mp4', $kept->mediaurl, $name);
        }
    }

    /**
     * A draft item id belonging to someone else is read from the current
     * user's own draft area, where it is empty: nothing of theirs is copied.
     *
     * @return void
     */
    public function test_a_foreign_draft_area_copies_nothing(): void {
        global $DB;
        $other = $this->getDataGenerator()->create_user();
        $foreign = $this->draft(['secret.mp4' => $this->mp4()], (int) $other->id);

        // An existing medium, so "copies nothing" cannot be mistaken for
        // "cleared it" (#44): a foreign id is refused and the draft keeps it.
        $draft = $this->manager->get_or_create_draft($this->elang->id);
        $own = $this->draft(['own.mp4' => $this->mp4()]);
        $this->manager->set_draft_media($draft->id, ['kind' => 'file', 'mediadraftitemid' => $own]);
        try {
            $this->manager->set_draft_media($draft->id, ['kind' => 'file', 'mediadraftitemid' => $foreign]);
            $this->fail('Another user\'s draft area was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_foreigndraftarea', $e->errorcode);
        }
        $files = get_file_storage()->get_area_files($this->context->id, 'mod_elang', 'media', $draft->id, 'id', false);
        $this->assertSame(['own.mp4'], array_values(array_map(fn($f) => $f->get_filename(), $files)));
        $this->assertSame('file', $DB->get_field('elang_version', 'mediakind', ['id' => $draft->id]));

        // An own area the author emptied clears the medium, as the form intends.
        $own = file_get_unused_draft_itemid();
        $version = $this->manager->set_draft_media($draft->id, ['kind' => 'file', 'mediadraftitemid' => $own]);
        $this->assertNull($version->mediakind);
    }

    /**
     * A file whose recorded type is allowed but whose bytes are active content
     * is not delivered (#44): the delivery check reads the bytes, not only the
     * type Moodle recorded.
     *
     * @return void
     */
    public function test_pluginfile_refuses_active_content_behind_an_allowed_type(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/mod/elang/lib.php');

        $draft = $this->manager->get_or_create_draft($this->elang->id);
        $fs = get_file_storage();
        $cm = get_coursemodule_from_instance('elang', $this->elang->id);
        $cases = [
            ['media', 'clip.mp4', '<!DOCTYPE html><html><script>alert(1)</script></html>', 'video/mp4'],
            ['poster', 'poster.png', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'image/png'],
        ];
        foreach ($cases as [$area, $name, $content, $mimetype]) {
            $file = $fs->create_file_from_string(['contextid' => $this->context->id, 'component' => 'mod_elang',
                'filearea' => $area, 'itemid' => $draft->id, 'filepath' => '/', 'filename' => $name,
                'mimetype' => $mimetype], $content);
            // The recorded type is the allowed one: only the bytes give it away.
            $this->assertSame($mimetype, $DB->get_field('files', 'mimetype', ['id' => $file->get_id()]));
            $this->assertFalse(media_policy::is_servable($area, $file), $name);
            $this->assertFalse(mod_elang_pluginfile($this->course, $cm, $this->context, $area, [$draft->id, $name], false));
        }
    }

    /**
     * Publishing and restoring apply the same size limit as an upload into
     * the course (#44): a file over the course limit blocks publishing.
     *
     * @return void
     */
    public function test_publishing_applies_the_course_size_limit(): void {
        global $DB;
        require_once(__DIR__ . '/../../fixtures/content_fixtures.php');
        $draft = $this->manager->get_or_create_draft($this->elang->id);
        $this->manager->save_draft_content($draft->id, \mod_elang\fixtures\content_fixtures::payload());
        $clip = $this->draft(['clip.mp4' => $this->mp4()]);
        $this->manager->set_draft_media($draft->id, ['kind' => 'file', 'mediadraftitemid' => $clip]);
        $size = strlen($this->mp4());

        $DB->set_field('course', 'maxbytes', $size - 1, ['id' => $this->course->id]);
        try {
            $this->manager->publish($draft->id);
            $this->fail('A medium over the course size limit was published');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_mediafiletoolarge', $e->errorcode);
        }
        $this->assertSame(version_manager::STATUS_DRAFT, $DB->get_field('elang_version', 'status', ['id' => $draft->id]));

        $DB->set_field('course', 'maxbytes', $size, ['id' => $this->course->id]);
        $this->assertSame(version_manager::STATUS_PUBLISHED, $this->manager->publish($draft->id)->status);
    }

    /**
     * Stored combinations the policy forbids are refused at publish time, so a
     * version changed behind the authoring channels cannot reach learners.
     *
     * @return void
     */
    public function test_illegal_stored_combinations_block_publishing(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $draft = $this->manager->get_or_create_draft($this->elang->id);
        $cue = $generator->create_cue(['versionid' => $draft->id, 'transcript' => 'Le chat dort']);
        $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat', 'charstart' => 3, 'charlength' => 4]);

        $states = [
            'url with provider' => ['mediakind' => 'url', 'mediaurl' => 'https://example.org/a.mp4', 'mediaprovider' => 'youtube'],
            'url not http' => ['mediakind' => 'url', 'mediaurl' => 'javascript:alert(1)'],
            'provider not normalised' => ['mediakind' => 'provider', 'mediaprovider' => 'youtube',
                'mediaproviderref' => 'https://youtu.be/dQw4w9WgXcQ'],
            'file without file' => ['mediakind' => 'file'],
            'unknown kind' => ['mediakind' => 'iframe'],
        ];
        foreach ($states as $name => $columns) {
            $reset = ['mediakind' => null, 'mediaurl' => null, 'mediaprovider' => null, 'mediaproviderref' => null];
            $DB->update_record('elang_version', (object) (['id' => $draft->id] + $columns + $reset));
            try {
                $this->manager->publish($draft->id);
                $this->fail("$name was published");
            } catch (\moodle_exception $e) {
                $this->assertNotSame('', $e->errorcode, $name);
            }
            $this->assertSame(version_manager::STATUS_DRAFT, $DB->get_field('elang_version', 'status', ['id' => $draft->id]));
        }

        // A file area holding a medium next to a URL medium is a mixed state too.
        $DB->update_record('elang_version', (object) ['id' => $draft->id, 'mediakind' => 'url',
            'mediaurl' => 'https://example.org/a.mp4', 'mediaprovider' => null, 'mediaproviderref' => null]);
        get_file_storage()->create_file_from_string(['contextid' => $this->context->id, 'component' => 'mod_elang',
            'filearea' => 'media', 'itemid' => $draft->id, 'filepath' => '/', 'filename' => 'stale.mp4'], $this->mp4());
        try {
            $this->manager->publish($draft->id);
            $this->fail('A URL medium with a leftover file was published');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_mediacombination', $e->errorcode);
        }

        // The documented media-less mode publishes.
        get_file_storage()->delete_area_files($this->context->id, 'mod_elang', 'media', $draft->id);
        $DB->update_record('elang_version', (object) ['id' => $draft->id, 'mediakind' => null, 'mediaurl' => null]);
        $this->assertSame(version_manager::STATUS_PUBLISHED, $this->manager->publish($draft->id)->status);
    }

    /**
     * Delivery refuses active content in either area, even for a manager, and
     * the refusal happens before anything is sent.
     *
     * @return void
     */
    public function test_pluginfile_refuses_active_content(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/elang/lib.php');

        $draft = $this->manager->get_or_create_draft($this->elang->id);
        $fs = get_file_storage();
        foreach ([['media', 'page.html', '<html></html>'], ['poster', 'image.svg', '<svg/>']] as [$area, $name, $content]) {
            $file = $fs->create_file_from_string(['contextid' => $this->context->id, 'component' => 'mod_elang',
                'filearea' => $area, 'itemid' => $draft->id, 'filepath' => '/', 'filename' => $name], $content);
            $this->assertFalse(media_policy::is_servable($area, $file), $name);
            $cm = get_coursemodule_from_instance('elang', $this->elang->id);
            $this->assertFalse(mod_elang_pluginfile($this->course, $cm, $this->context, $area, [$draft->id, $name], false));
        }

        $mp4 = $fs->create_file_from_string(['contextid' => $this->context->id, 'component' => 'mod_elang',
            'filearea' => 'media', 'itemid' => $draft->id, 'filepath' => '/', 'filename' => 'clip.mp4'], $this->mp4());
        $this->assertTrue(media_policy::is_servable('media', $mp4));
        $this->assertFalse(media_policy::is_servable('poster', $mp4));
    }

    /**
     * The plugin never fetches a media URL on the server: there is no HTTP
     * client call anywhere in its PHP code outside the test tree.
     *
     * @return void
     */
    public function test_no_server_side_fetch_of_external_media(): void {
        global $CFG;
        $root = $CFG->dirroot . '/mod/elang';
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        $offenders = [];
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (!str_ends_with($path, '.php') || preg_match('~/(tests|vendor|node_modules)/~', $path)) {
                continue;
            }
            $source = file_get_contents($path);
            $fetch = '~\b(curl_init|download_file_content|file_get_contents\(\s*[\'"]https?:|new\s+\\\\?curl\b|fsockopen)~';
            if (preg_match($fetch, $source)) {
                $offenders[] = substr($path, strlen($root));
            }
        }
        $this->assertSame([], $offenders);
    }
}
