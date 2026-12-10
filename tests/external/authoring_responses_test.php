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
 * The authoring helpers answer in the declared shape (#47 AK1, #49 AK2).
 *
 * The editor relies on the declared return structures: an import preview
 * with V1 gap markers turned into gaps in the cleaned transcript, generated
 * rule gaps, and the revision a partial save produced. Each answer passes
 * the core return validation unchanged.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\external\preview_import
 * @covers     \mod_elang\external\generate_rule_gaps
 * @covers     \mod_elang\external\save_draft_cues
 */
final class authoring_responses_test extends \advanced_testcase {
    /** @var \stdClass */
    private $draft;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        require_once(__DIR__ . '/../fixtures/authoring_test_fixture.php');
        $fixture = authoring_test_fixture_builder::create($this);
        $this->draft = $fixture->draft;
        $this->setUser($fixture->teacher);
    }

    /**
     * V1 markers become gaps of the cleaned transcript, with the help flag
     * the bracket type carries.
     *
     * @return void
     */
    public function test_preview_with_gap_markers(): void {
        $vtt = "WEBVTT\n\n00:00:01.000 --> 00:00:03.000\nLe [chat] dort {bien}.\n";
        $result = external_api::clean_returnvalue(
            preview_import::execute_returns(),
            preview_import::execute((int) $this->draft->id, $vtt, true)
        );

        $cue = $result['cues'][0];
        $this->assertSame('Le chat dort bien.', $cue['transcript']);
        $this->assertSame([
            ['charstart' => 3, 'charlength' => 4, 'solution' => 'chat', 'hintsallowed' => true],
            ['charstart' => 13, 'charlength' => 4, 'solution' => 'bien', 'hintsallowed' => false],
        ], $cue['gaps']);
    }

    /**
     * Rule gaps come back in transcript order in the declared shape.
     *
     * @return void
     */
    public function test_rule_gaps_shape(): void {
        $result = external_api::clean_returnvalue(
            generate_rule_gaps::execute_returns(),
            generate_rule_gaps::execute((int) $this->draft->id, 'Le chat et le chien', ['type' => 'words',
                'words' => ['chien', 'chat']])
        );

        $this->assertSame([
            ['charstart' => 3, 'charlength' => 4, 'solution' => 'chat'],
            ['charstart' => 14, 'charlength' => 5, 'solution' => 'chien'],
        ], $result['gaps']);
    }

    /**
     * A partial save answers with the version and its new revision.
     *
     * @return void
     */
    public function test_partial_save_answer(): void {
        $result = external_api::clean_returnvalue(
            save_draft_cues::execute_returns(),
            save_draft_cues::execute((int) $this->draft->id, (int) $this->draft->revision, [[
                'cuekey' => 'c9', 'sortorder' => 0, 'starttime' => 0, 'endtime' => 1000, 'transcript' => 'Bonjour',
                'transcriptformat' => FORMAT_PLAIN,
            ]])
        );

        $this->assertSame(['versionid' => (int) $this->draft->id, 'revision' => (int) $this->draft->revision + 1], $result);
    }
}
