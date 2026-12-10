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

namespace mod_elang\output;

/**
 * The media page shows what is currently set before it is replaced (#49 AK2).
 *
 * The current medium is described from the draft only: an uploaded file is
 * linked through the plugin file URL of exactly this draft (never a URL of
 * another version), a URL is shown as entered, a provider by its name and
 * reference; a file medium whose file is gone shows "no medium" rather than a
 * broken link, and the cue warning appears only when there are cues to lose.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\output\media_page
 */
final class media_page_test extends \advanced_testcase {
    /**
     * A module context to describe the page in.
     *
     * @return \context_module
     */
    private function context(): \context_module {
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        return \context_module::instance($elang->cmid);
    }

    /**
     * Export the page.
     *
     * @param \stdClass $draft The draft record
     * @param \context_module $context The context
     * @param bool $hascues Whether the draft has cues
     * @return array
     */
    private static function export(\stdClass $draft, \context_module $context, bool $hascues): array {
        global $PAGE;
        return (new media_page($draft, $context, '<form id="mediaform"></form>', $hascues))
            ->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * A draft without a medium: "no medium", the form, no cue warning.
     *
     * @return void
     */
    public function test_a_draft_without_medium(): void {
        $this->resetAfterTest();
        $data = self::export((object) ['id' => 5, 'mediakind' => ''], $this->context(), false);

        $this->assertFalse($data['hasmedium']);
        $this->assertSame([], $data['medium']);
        $this->assertSame('<form id="mediaform"></form>', $data['formhtml']);
        $this->assertFalse($data['showcuenote']);
        $this->assertSame(get_string('media_none', 'mod_elang'), $data['nomedium']);
    }

    /**
     * A draft record without any medium column (a draft created before the
     * medium was ever set) has no medium; a URL medium without an address
     * shows an empty one rather than inventing one.
     *
     * @return void
     */
    public function test_drafts_without_medium_columns(): void {
        $this->resetAfterTest();
        $context = $this->context();

        $this->assertFalse(self::export((object) ['id' => 4], $context, false)['hasmedium']);
        $url = self::export((object) ['id' => 4, 'mediakind' => 'url'], $context, false)['medium'];
        $this->assertSame('', $url['url']);
        $this->assertSame('', $url['meta']);
    }

    /**
     * An uploaded video with a poster: both linked through this draft's own
     * plugin file URLs, with type, size and duration as meta data; the cue
     * warning shows because there are cues.
     *
     * @return void
     */
    public function test_an_uploaded_file_with_poster(): void {
        $this->resetAfterTest();
        $context = $this->context();
        $fs = get_file_storage();
        $base = ['contextid' => $context->id, 'component' => 'mod_elang', 'itemid' => 42, 'filepath' => '/'];
        $fs->create_file_from_string($base + ['filearea' => 'media', 'filename' => 'clip.mp4'], str_repeat('v', 2048));
        $fs->create_file_from_string($base + ['filearea' => 'poster', 'filename' => 'still.png'], 'png');
        // Another version's file must not be shown for this draft.
        $fs->create_file_from_string(['itemid' => 41, 'filearea' => 'media', 'filename' => 'old.mp4'] + $base, 'old');

        $data = self::export(
            (object) ['id' => 42, 'mediakind' => 'file', 'mediamime' => 'video/mp4', 'mediaduration' => 75],
            $context,
            true
        );

        $medium = $data['medium'];
        $this->assertTrue($data['hasmedium']);
        $this->assertTrue($medium['isfile']);
        $this->assertFalse($medium['isurl']);
        $this->assertFalse($medium['isaudio']);
        $this->assertSame('clip.mp4', $medium['filename']);
        $this->assertStringContainsString("/{$context->id}/mod_elang/media/42/clip.mp4", $medium['url']);
        $this->assertStringContainsString("/{$context->id}/mod_elang/poster/42/still.png", $medium['posterurl']);
        $this->assertSame('video/mp4 · ' . display_size(2048) . ' · ' . format_time(75), $medium['meta']);
        $this->assertTrue($data['showcuenote']);
    }

    /**
     * Without a recorded type the stored file's type is shown, and audio is
     * recognised as such.
     *
     * @return void
     */
    public function test_an_audio_file_without_recorded_type(): void {
        $this->resetAfterTest();
        $context = $this->context();
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_elang', 'filearea' => 'media', 'itemid' => 7,
            'filepath' => '/', 'filename' => 'talk.mp3',
        ], 'ID3');

        $medium = self::export((object) ['id' => 7, 'mediakind' => 'file'], $context, false)['medium'];

        $this->assertTrue($medium['isaudio']);
        $this->assertStringStartsWith('audio/', $medium['meta']);
        $this->assertSame('', $medium['posterurl']);
    }

    /**
     * A file medium whose file has gone is not described: the page says there
     * is no medium rather than linking to nothing.
     *
     * @return void
     */
    public function test_a_file_medium_without_its_file_shows_no_medium(): void {
        $this->resetAfterTest();
        $data = self::export((object) ['id' => 9, 'mediakind' => 'file', 'mediamime' => 'video/mp4'], $this->context(), false);

        $this->assertFalse($data['hasmedium']);
    }

    /**
     * A URL medium is shown as entered; a provider medium by its provider's
     * name and reference.
     *
     * @return void
     */
    public function test_url_and_provider_media(): void {
        $this->resetAfterTest();
        $context = $this->context();

        $url = self::export((object) ['id' => 3, 'mediakind' => 'url', 'mediaurl' => 'https://media.example.org/a.webm',
            'mediamime' => 'video/webm'], $context, false)['medium'];
        $this->assertTrue($url['isurl']);
        $this->assertSame('https://media.example.org/a.webm', $url['url']);
        $this->assertSame('https://media.example.org/a.webm', $url['filename']);
        $this->assertSame('video/webm', $url['meta']);

        $provider = self::export((object) ['id' => 3, 'mediakind' => 'provider', 'mediaprovider' => 'youtube',
            'mediaproviderref' => 'dQw4w9WgXcQ', 'mediaduration' => 0], $context, false)['medium'];
        $this->assertTrue($provider['isprovider']);
        $this->assertSame(get_string('provider_youtube', 'mod_elang'), $provider['filename']);
        $this->assertSame('', $provider['url']);
        $this->assertSame('dQw4w9WgXcQ', $provider['meta'], 'no type and no duration: only the reference');
    }
}
