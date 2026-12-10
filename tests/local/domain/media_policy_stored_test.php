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
 * Media policy at publish and restore time, and its numeric edges (#49 AK4).
 *
 * A stored version is checked again when it is published or restored:
 * whatever its columns and files say must be what the authoring channels
 * would have accepted — stored MIME type and duration included, and the
 * media file itself, not only the poster, against size and content type.
 * Durations are whole seconds; fractions are cut off before the range
 * check.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\media_policy
 */
final class media_policy_stored_test extends \advanced_testcase {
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
     * Durations: fractions are cut off, numeric strings become integers, zero means unknown.
     *
     * @return void
     */
    public function test_durations_are_whole_seconds(): void {
        $url = ['kind' => 'url', 'url' => 'https://example.org/a.mp4'];
        $this->assertSame(12, media_policy::normalise($url + ['duration' => '12'])['duration']);
        $this->assertNull(media_policy::normalise($url + ['duration' => '0.5'])['duration']);
        $this->assertNull(media_policy::normalise($url + ['duration' => '-0.5'])['duration']);
        $max = media_policy::MAX_DURATION;
        $this->assertSame($max, media_policy::normalise($url + ['duration' => $max + 0.5])['duration']);
        try {
            media_policy::normalise($url + ['duration' => $max + 1]);
            $this->fail('a duration above the maximum was accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_invalidmediaduration', $e->errorcode);
        }
    }

    /**
     * Draft item id 0 means "no upload", even when some draft area uses item id 0.
     *
     * @return void
     */
    public function test_draft_id_zero_reads_nothing(): void {
        global $USER;
        $other = $this->getDataGenerator()->create_user();
        $this->stored('draft', 'a.mp4', $this->mp4(), 0, null, (int) \context_user::instance($USER->id)->id, 'user');
        $this->stored('draft', 'b.mp4', $this->mp4(), 0, null, (int) \context_user::instance($other->id)->id, 'user');
        $this->assertNull(media_policy::check_draft_files(0, 0, 0));
    }

    /**
     * Provider: stored media columns the authoring channels would refuse.
     *
     * @return mixed[][]
     */
    public static function refused_columns(): array {
        $url = ['mediakind' => 'url', 'mediaurl' => 'https://example.org/a.mp4'];
        return [
            'active MIME type' => [$url + ['mediamime' => 'text/html'], 'error_invalidmediamime'],
            'negative duration' => [$url + ['mediaduration' => -5], 'error_invalidmediaduration'],
            'too long' => [$url + ['mediaduration' => media_policy::MAX_DURATION + 1], 'error_invalidmediaduration'],
        ];
    }

    /**
     * Stored MIME type and duration of a link medium are checked again.
     *
     * @dataProvider refused_columns
     * @param mixed[] $columns Media columns of the version
     * @param string $code The expected error
     * @return void
     */
    public function test_stored_columns_are_checked_again(array $columns, string $code): void {
        $this->assert_refused($this->version($columns), $code);
    }

    /**
     * The stored media file itself is held to the course size limit and must be media.
     *
     * @return void
     */
    public function test_stored_media_file_size_and_content(): void {
        global $DB;
        $version = $this->version(['mediakind' => 'file']);
        $mp4 = $this->mp4();
        $file = $this->stored('media', 'a.mp4', $mp4, (int) $version->id, 'video/mp4');
        media_policy::assert_version_media($version, (int) $this->context->id);

        $DB->set_field('course', 'maxbytes', strlen($mp4) - 1, ['id' => $this->course->id]);
        $this->assert_refused($version, 'error_mediafiletoolarge');
        $DB->set_field('course', 'maxbytes', 0, ['id' => $this->course->id]);

        $file->delete();
        $this->stored('media', 'a.mp4', '<html><script>alert(1)</script></html>', (int) $version->id, 'video/mp4');
        $this->assert_refused($version, 'error_invalidmediafile');
    }

    /**
     * The poster is held to the course size limit on its own: a medium
     * inside the limit does not carry a poster above it.
     *
     * @return void
     */
    public function test_stored_poster_size(): void {
        global $DB;
        $version = $this->version(['mediakind' => 'file']);
        $mp4 = $this->mp4();
        $this->stored('media', 'a.mp4', $mp4, (int) $version->id, 'video/mp4');
        $image = imagecreatetruecolor(300, 300);
        mt_srand(49);
        for ($x = 0; $x < 300; $x++) {
            for ($y = 0; $y < 300; $y++) {
                imagesetpixel($image, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();
        $this->assertGreaterThan(strlen($mp4), strlen($png), 'test precondition: the poster is the larger file');
        $this->stored('poster', 'p.png', $png, (int) $version->id, 'image/png');

        $DB->set_field('course', 'maxbytes', strlen($mp4), ['id' => $this->course->id]);
        $this->assert_refused($version, 'error_mediafiletoolarge');
        $DB->set_field('course', 'maxbytes', strlen($png), ['id' => $this->course->id]);
        media_policy::assert_version_media($version, (int) $this->context->id);
    }

    /**
     * Assert that the stored medium is refused with a code.
     *
     * @param \stdClass $version The version row
     * @param string $code The expected error code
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
     * @param mixed[] $media Column => value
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
     * @param string $area File area
     * @param string $name File name
     * @param string $content Content
     * @param int $itemid Item id
     * @param string|null $mimetype Recorded type, null to let Moodle decide
     * @param int|null $contextid Default the activity
     * @param string $component Component
     * @return \stored_file
     */
    private function stored(
        string $area,
        string $name,
        string $content,
        int $itemid,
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
     * A real MP4 file.
     *
     * @return string
     */
    private function mp4(): string {
        return file_get_contents(__DIR__ . '/../../fixtures/media/ratio-16x9.mp4');
    }
}
