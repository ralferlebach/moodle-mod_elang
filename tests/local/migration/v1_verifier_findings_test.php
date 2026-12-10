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
 * Every kind of difference between a V1 source and its migration is found (#36 AK3, #49 AK2).
 *
 * The review a sign-off binds to is only worth its digest if each change of
 * the migrated version or of the source shows up as its own finding: text,
 * offsets, hints added or removed, invented cues and gaps, a pinned
 * threshold that differs from the V1 options, a learner's attempt that is
 * missing or answers a different number of gaps. Unparsable or orphaned V1
 * rows contribute nothing.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_verifier
 */
final class v1_verifier_findings_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        (new v1_migrator())->migrate_activity(1);
    }

    protected function tearDown(): void {
        v1_legacy_schema::drop_tables();
        parent::tearDown();
    }

    /**
     * The finding identifiers of a verification.
     *
     * @return string[]
     */
    private static function findings(): array {
        $result = (new v1_verifier())->verify_activity(1);
        $ids = array_column($result->findings, 'identifier');
        sort($ids);
        return $ids;
    }

    /**
     * The migrated version's id.
     *
     * @return int
     */
    private static function versionid(): int {
        global $DB;
        return (int) $DB->get_field('elang', 'currentversionid', ['id' => 1]);
    }

    /**
     * Changes to the migrated content are each reported.
     *
     * @return void
     */
    public function test_content_changes_are_each_found(): void {
        global $DB;
        $this->assertSame([], self::findings());
        $version = self::versionid();
        $cue = fn(int $v1id) => $DB->get_record('elang_cue', ['versionid' => $version, 'cuekey' => 'v1-cue-' . $v1id]);

        $DB->set_field('elang_cue', 'transcript', 'Changed', ['id' => $cue(17)->id]);
        $DB->set_field('elang_gap', 'charstart', 0, ['gapkey' => 'v1-gap-11-1']);
        // Cue 10's gap allows a hint, cue 11's does not.
        $DB->delete_records('elang_gaphint', ['gapid' => $DB->get_field('elang_gap', 'id', ['gapkey' => 'v1-gap-10-1'])]);
        $DB->insert_record('elang_gaphint', (object) ['gapid' => $DB->get_field('elang_gap', 'id', ['gapkey' => 'v1-gap-11-1']),
            'level' => 1, 'hinttype' => 'text', 'hinttext' => 'extra', 'penalty' => 0, 'timecreated' => 0]);
        $DB->delete_records('elang_gap', ['gapkey' => 'v1-gap-13-1']);
        $DB->insert_record('elang_gap', (object) ['cueid' => $cue(12)->id, 'gapkey' => 'invented', 'sortorder' => 9,
            'charstart' => 0, 'charlength' => 1, 'solution' => 'x', 'gradingalgorithm' => 'exact']);
        $DB->insert_record('elang_cue', (object) ['versionid' => $version, 'cuekey' => 'v1-cue-999', 'sortorder' => 99,
            'starttime' => 0, 'endtime' => 1, 'transcript' => 'Invented', 'transcriptformat' => 0]);

        $this->assertSame([
            'verify_missinggap', 'verify_missinghint', 'verify_orphancue', 'verify_orphangap', 'verify_rangemismatch',
            'verify_transcriptmismatch', 'verify_unexpectedhint',
        ], self::findings());
    }

    /**
     * A pinned threshold that differs from the one the V1 options imply is
     * reported; an activity without options expects the V1 defaults.
     *
     * @return void
     */
    public function test_a_different_threshold_is_found(): void {
        global $DB;
        $DB->set_field('elang_version', 'jarothreshold', 0.5, ['id' => self::versionid()]);
        $this->assertContains('verify_jarothreshold', self::findings());

        // Without options the V1 defaults apply (strict, 1.0), as they did in V1.
        $DB->set_field('elang', 'options', null, ['id' => 1]);
        $DB->set_field('elang_version', 'jarothreshold', 1.0, ['id' => self::versionid()]);
        $this->assertSame([], self::findings());
    }

    /**
     * Learner data: a missing attempt, a different number of answered gaps
     * and an attempt count that does not match the V1 learners are found;
     * orphaned and unparsable V1 rows add nothing.
     *
     * @return void
     */
    public function test_learner_differences_are_found(): void {
        global $DB;
        // Rows the migration itself could not use count for nothing.
        v1_legacy_schema::insert_row('elang_cues', (object) ['id' => 40, 'id_elang' => 1, 'number' => 40, 'begin' => 50000,
            'end' => 51000, 'title' => 'broken', 'json' => '{not json']);
        v1_legacy_schema::insert_row('elang_users', (object) ['id' => 40, 'id_elang' => 1, 'id_cue' => 999, 'id_user' => 2,
            'json' => '{"1":{"help":false,"content":"x"}}']);
        $this->assertSame([], self::findings());

        $attempt = $DB->get_record('elang_attempt', ['elangid' => 1], '*', MUST_EXIST);
        $DB->delete_records('elang_response', ['attemptid' => $attempt->id]);
        $this->assertSame(['verify_responsecount'], self::findings());

        $DB->delete_records('elang_attempt', ['id' => $attempt->id]);
        $this->assertSame(['verify_attemptcount', 'verify_missingattempt'], self::findings());

        $DB->set_field('elang_users', 'json', 'null', ['id' => 1]);
        $this->assertContains('verify_missingattempt', self::findings());
    }
}
