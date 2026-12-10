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

namespace mod_elang\form;

use mod_elang\local\domain\media_policy;

/**
 * The media form binds a save to a draft and its revision and refuses
 * unplayable source URLs (#43 AK1, #47 AK4, #49 AK2).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\form\media_form
 */
final class media_form_test extends \advanced_testcase {
    /**
     * Build the form as media.php does.
     *
     * @return media_form
     */
    private static function form(): media_form {
        return new media_form(null, [
            'mediaoptions' => media_policy::media_file_options(1024 * 1024),
            'posteroptions' => media_policy::poster_file_options(1024 * 1024),
            'providers' => 'YouTube, Vimeo',
        ]);
    }

    /**
     * The form carries the draft id and revision a save is checked against,
     * the two file managers with the policy's accepted types, and the source
     * URL field.
     *
     * @return void
     */
    public function test_the_form_carries_the_draft_and_revision(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = self::form();
        $form->set_data(['id' => 3, 'versionid' => 11, 'revision' => 4]);
        $html = $form->render();

        $this->assertMatchesRegularExpression('/name="versionid"[^>]*value="11"|value="11"[^>]*name="versionid"/', $html);
        $this->assertMatchesRegularExpression('/name="revision"[^>]*value="4"|value="4"[^>]*name="revision"/', $html);
        $this->assertStringContainsString('name="mediafiles"', $html);
        $this->assertStringContainsString('name="posterfiles"', $html);
        $this->assertStringContainsString('name="mediaurl"', $html);
        $this->assertStringContainsString('YouTube, Vimeo', $html);
    }

    /**
     * Empty, provider and plain http(s) media URLs pass; anything the browser
     * could not load directly as media (another scheme, no host, script) is
     * refused on the field.
     *
     * @return void
     */
    public function test_source_url_validation(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = self::form();
        $base = ['id' => 3, 'versionid' => 11, 'revision' => 4];

        foreach (
            ['', '   ', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'https://vimeo.com/76979871',
                'https://media.example.org/clip.mp4', 'http://media.example.org/talk.mp3'] as $url
        ) {
            $this->assertSame([], $form->validation($base + ['mediaurl' => $url], []), $url);
        }
        $this->assertSame([], $form->validation($base, []), 'no URL field at all');
        foreach (
            ['javascript:alert(1)', 'ftp://media.example.org/clip.mp4', 'https://', 'clip.mp4',
                'https://user:secret@media.example.org/clip.mp4'] as $url
        ) {
            $errors = $form->validation($base + ['mediaurl' => $url], []);
            $this->assertSame(get_string('error_invalidsourceurl', 'mod_elang'), $errors['mediaurl'] ?? null, $url);
        }
    }
}
