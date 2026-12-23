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

namespace mod_elang\local\migration;

/**
 * The review block signs off exactly the review shown (#36 AK3, #47 AK4).
 *
 * The form posts with the session key and the digest of the review on
 * screen; with findings it requires the explicit exception, carrying the
 * number of findings shown, so a later review with more findings is not
 * accepted by an old tick. Findings come from V1 content and are escaped.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_review_view
 */
final class v1_review_view_test extends \advanced_testcase {
    /**
     * A clean review is announced as such; findings are counted and listed
     * escaped.
     *
     * @return void
     */
    public function test_findings(): void {
        $this->resetAfterTest();

        $clean = v1_review_view::findings([]);
        $this->assertStringContainsString(get_string('migratev1_verifiedclean', 'mod_elang'), $clean);
        $this->assertStringNotContainsString('<ul', $clean);

        $html = v1_review_view::findings(['Cue 3: gap <script>x</script> missing', 'Cue 4: text differs']);
        $this->assertStringContainsString(get_string('migratev1_verifieddiscrepancies', 'mod_elang', 2), $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertSame(2, substr_count($html, '<li'));
    }

    /**
     * Without findings: a POST with session key, action, activity and digest,
     * and no exception box.
     *
     * @return void
     */
    public function test_approve_form_without_findings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $digest = str_repeat('c', 64);

        $html = v1_review_view::approve_form(new \moodle_url('/mod/elang/admin_migrate_v1.php'), 8, $digest, 0);

        $this->assertMatchesRegularExpression('/<form[^>]*method="post"/', $html);
        $this->assertStringContainsString('value="' . sesskey() . '"', $html);
        $this->assertStringContainsString('name="action" value="approve"', $html);
        $this->assertStringContainsString('name="elangid" value="8"', $html);
        $this->assertStringContainsString('name="digest" value="' . $digest . '"', $html);
        $this->assertStringNotContainsString('acceptfindings', $html);
    }

    /**
     * With findings the exception box carries the number shown and is
     * labelled with it.
     *
     * @return void
     */
    public function test_approve_form_with_findings(): void {
        $this->resetAfterTest();
        $this->setAdminUser();

        $html = v1_review_view::approve_form(new \moodle_url('/mod/elang/admin_migrate_v1.php'), 8, 'd', 3);

        $this->assertMatchesRegularExpression('/type="checkbox"[^>]*name="acceptfindings"[^>]*value="3"/', $html);
        $this->assertStringContainsString('id="elang-acceptfindings-8"', $html);
        $this->assertStringContainsString('for="elang-acceptfindings-8"', $html);
        $this->assertStringContainsString(get_string('migratev1_acceptfindings', 'mod_elang', 3), $html);
    }
}
