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

use mod_elang\fixtures\v1_legacy_schema;

/**
 * A sign-off does not depend on the language of whoever reviewed it (#46).
 *
 * The review digest binds a sign-off to what was reviewed, findings included.
 * The findings used to enter it as translated text, so an activity verified by
 * an administrator working in German could not be approved by one working in
 * English — or reviewed on the page and approved from a CLI in another
 * language — without being refused as stale, although nothing had changed.
 * The findings now enter it as identifier and arguments; the text exists only
 * where someone reads it.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_signoff
 * @covers     \mod_elang\local\migration\v1_verifier
 */
final class v1_signoff_language_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        require_once(__DIR__ . '/../../fixtures/language_stub.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();

        // German must be an installed language, or force_current_language()
        // ignores it and the test would compare English with English.
        \mod_elang\fixtures\language_stub::install('de');
        $this->assertTrue(get_string_manager()->translation_exists('de', false));

        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        (new v1_migrator())->migrate_activity(1);
        // A finding, so that there is text whose language could differ.
        $DB->set_field('elang_gap', 'solution', 'tampered', ['gapkey' => 'v1-gap-11-1']);
    }

    protected function tearDown(): void {
        force_current_language('');
        parent::tearDown();
    }

    /**
     * Verified in one language, approved in another: the sign-off goes through,
     * and the findings are shown in the language of whoever looks.
     *
     * @return void
     */
    public function test_a_review_in_german_is_approved_in_english(): void {
        global $DB;

        force_current_language('de');
        $german = v1_signoff::record_verification(1);
        $this->assertNotEmpty($german->discrepancies);

        force_current_language('en');
        $english = v1_signoff::current_review(1);

        // The text differs: each reader gets their language...
        $this->assertSame(count($german->discrepancies), count($english->discrepancies));
        $this->assertNotSame($german->discrepancies, $english->discrepancies);
        // ...and the digest does not: it is the same review.
        $this->assertSame($german->digest, $english->digest);

        v1_signoff::approve(1, (int) get_admin()->id, $german->digest, count($german->discrepancies));
        $this->assertSame(v1_lifecycle::STATE_APPROVED, $DB->get_field('elang', 'v1state', ['id' => 1]));
        $this->assertSame([], v1_decommission_blockers::stale_signoff_ids(), 'not stale in either language');

        force_current_language('de');
        $this->assertSame([], v1_decommission_blockers::stale_signoff_ids());
    }

    /**
     * The verifier returns its findings in both forms, and they agree.
     *
     * @return void
     */
    public function test_findings_are_kept_as_identifiers_and_rendered_on_demand(): void {
        $result = (new v1_verifier())->verify_activity(1);

        $this->assertNotEmpty($result->findings);
        $this->assertFalse($result->ok);
        foreach ($result->findings as $finding) {
            $this->assertMatchesRegularExpression('~^verify_[a-z]+$~', $finding['identifier']);
        }
        $this->assertSame(v1_verifier::render($result->findings), $result->discrepancies);

        force_current_language('de');
        $this->assertNotSame($result->discrepancies, v1_verifier::render($result->findings));
    }
}
