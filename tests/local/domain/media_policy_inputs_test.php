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
 * Incomplete media descriptions and disguised files are refused (#43, #47 AK4, #49 AK2).
 *
 * A URL or provider medium whose fields are missing altogether (not just
 * empty) is refused with the same error as an invalid value; a stored
 * "video" whose bytes are not media blocks publishing and restore; only the
 * media and poster areas have extension-derived exceptions, any other area is
 * judged by the plain media types.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\media_policy
 */
final class media_policy_inputs_test extends \advanced_testcase {
    /**
     * Assert that normalising a description fails with an error code.
     *
     * @param mixed[] $media The description
     * @param string $errorcode The expected code
     * @return void
     */
    private function assert_refused(array $media, string $errorcode): void {
        try {
            media_policy::normalise($media);
            $this->fail('accepted: ' . json_encode($media));
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode, json_encode($media));
        }
    }

    /**
     * Missing fields are refused like invalid ones.
     *
     * @return void
     */
    public function test_missing_fields_are_refused(): void {
        $this->assert_refused(['kind' => 'url'], 'error_invalidsourceurl');
        $this->assert_refused(['kind' => 'provider'], 'error_unknownmediaprovider');
        $this->assert_refused(['kind' => 'provider', 'provider' => 'youtube'], 'error_invalidproviderref');
        $this->assert_refused(
            ['kind' => 'provider', 'provider' => 'youtube', 'providerref' => 'not a video id!'],
            'error_invalidproviderref'
        );
    }

    /**
     * A stored version's duration is checked too: a valid one passes, an
     * absurd one blocks the version.
     *
     * @return void
     */
    public function test_a_stored_versions_duration_is_checked(): void {
        $this->resetAfterTest();
        $context = \context_system::instance();
        $version = (object) ['id' => 501, 'mediakind' => 'url', 'mediaurl' => 'https://media.example.org/a.mp4',
            'mediamime' => 'video/mp4', 'mediaduration' => 90];

        media_policy::assert_version_media($version, $context->id);

        $version->mediaduration = -5;
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_invalidmediaduration', 'mod_elang'));
        media_policy::assert_version_media($version, $context->id);
    }

    /**
     * HTML stored as the "video" of a file medium blocks the version.
     *
     * @return void
     */
    public function test_a_disguised_media_file_blocks_the_version(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $context = \context_module::instance($elang->cmid);
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_elang', 'filearea' => 'media', 'itemid' => 77,
            'filepath' => '/', 'filename' => 'clip.mp4',
        ], '<!DOCTYPE html><html><body><script>alert(1)</script></body></html>');

        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_invalidmediafile', 'mod_elang'));
        media_policy::assert_version_media((object) ['id' => 77, 'mediakind' => 'file'], $context->id);
    }

    /**
     * Outside the media and poster areas no extension-derived type is
     * accepted: a real video is judged by the media types, an image is not
     * media.
     *
     * @return void
     */
    public function test_other_areas_use_the_plain_media_types(): void {
        $this->resetAfterTest();
        $context = \context_system::instance();
        $fs = get_file_storage();
        $base = ['contextid' => $context->id, 'component' => 'mod_elang', 'filearea' => 'other', 'itemid' => 0,
            'filepath' => '/'];
        $video = $fs->create_file_from_pathname(
            $base + ['filename' => 'clip.mp4'],
            __DIR__ . '/../../fixtures/media/ratio-16x9.mp4'
        );
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $image = $fs->create_file_from_string($base + ['filename' => 'pic.png'], $png);

        $this->assertTrue(media_policy::is_servable('other', $video));
        $this->assertFalse(media_policy::is_servable('other', $image));
        $this->assertTrue(media_policy::is_servable('poster', $image));
    }
}
