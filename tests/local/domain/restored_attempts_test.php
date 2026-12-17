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
 * Restore decides whether a backed-up attempt can be trusted (#49 AK2: restore decisions).
 *
 * A backup file is user-supplied input. restored_attempts decides which states
 * and results are possible at all, recomputes an attempt's totals and score
 * from its responses and the version's hint penalties, and accepts the stored
 * aggregates only when they agree. These tests give it consistent and
 * tampered attempts.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\restored_attempts
 */
final class restored_attempts_test extends \advanced_testcase {
    /**
     * Only the three attempt states exist.
     *
     * @return void
     */
    public function test_states(): void {
        foreach (['inprogress', 'finished', 'abandoned'] as $state) {
            $this->assertTrue(restored_attempts::is_state($state), $state);
        }
        foreach (['', 'FINISHED', 'graded', 'finished '] as $state) {
            $this->assertFalse(restored_attempts::is_state($state), "'$state'");
        }
    }

    /**
     * A result is possible only as a known state with accepted 0/1, and accepted only for a match.
     *
     * @dataProvider result_provider
     * @param string $state
     * @param string $accepted
     * @param bool $expected
     * @return void
     */
    public function test_results(string $state, string $accepted, bool $expected): void {
        $this->assertSame($expected, restored_attempts::is_result($state, $accepted));
    }

    /**
     * Result rows.
     *
     * @return array
     */
    public static function result_provider(): array {
        return [
            'exact accepted' => ['exact', '1', true],
            'exact not accepted' => ['exact', '0', true],
            'word recognised accepted' => ['wordrecognized', '1', true],
            'incorrect not accepted' => ['incorrect', '0', true],
            'incorrect accepted is forged' => ['incorrect', '1', false],
            'empty accepted is forged' => ['empty', '1', false],
            'empty not accepted' => ['empty', '0', true],
            'unknown state' => ['perfect', '0', false],
            'accepted 2' => ['exact', '2', false],
            'accepted empty' => ['exact', '', false],
            'accepted true' => ['exact', 'true', false],
        ];
    }

    /**
     * Totals and score are recomputed from responses and penalties; consistent attempts match, tampered ones do not.
     *
     * @return void
     */
    public function test_derive_and_match(): void {
        global $DB;
        $this->resetAfterTest();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $course = $this->getDataGenerator()->create_course();
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = (new version_manager())->create_draft($elang->id, 2);
        $cue = $generator->create_cue(['versionid' => $version->id]);
        $gap1 = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'eins']);
        $gap2 = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'zwei']);
        $generator->create_gaphint(['gapid' => $gap1->id, 'level' => 1, 'penalty' => 0.25]);

        $attempt = (object) ['elangid' => $elang->id, 'versionid' => $version->id, 'userid' => 2, 'attemptnumber' => 1,
            'state' => 'finished', 'totalgaps' => 2, 'answeredgaps' => 2, 'exactgaps' => 1, 'correctgaps' => 1,
            'hintedgaps' => 1, 'score' => 0.375, 'timestart' => 1, 'timemodified' => 1];
        $attempt->id = $DB->insert_record('elang_attempt', $attempt);
        // Gap 1: exact after a level-1 hint (penalty 0.25 -> 0.75); gap 2: wrong.
        $DB->insert_record('elang_response', (object) ['attemptid' => $attempt->id, 'gapid' => $gap1->id,
            'responsetext' => 'eins', 'resultstate' => 'exact', 'accepted' => 1, 'tries' => 1, 'hintlevel' => 1,
            'score' => 0.75, 'timecreated' => 1, 'timemodified' => 1]);
        $DB->insert_record('elang_response', (object) ['attemptid' => $attempt->id, 'gapid' => $gap2->id,
            'responsetext' => 'drei', 'resultstate' => 'incorrect', 'accepted' => 0, 'tries' => 1, 'hintlevel' => 0,
            'score' => 0, 'timecreated' => 1, 'timemodified' => 1]);
        $empty = (object) ['elangid' => $elang->id, 'versionid' => $version->id, 'userid' => 3, 'attemptnumber' => 1,
            'state' => 'inprogress', 'totalgaps' => 2, 'answeredgaps' => 0, 'exactgaps' => 0, 'correctgaps' => 0,
            'hintedgaps' => 0, 'score' => 0, 'timestart' => 1, 'timemodified' => 1];
        $empty->id = $DB->insert_record('elang_attempt', $empty);

        $derived = restored_attempts::derive((int) $elang->id);
        $this->assertSame(['answered' => 2, 'exact' => 1, 'correct' => 1, 'hinted' => 1, 'points' => 0.75,
            'responsescores' => true], $derived[$attempt->id]);
        $this->assertArrayNotHasKey($empty->id, $derived, 'an attempt without responses has no entry');

        $this->assertTrue(restored_attempts::matches($attempt, $derived[$attempt->id]));
        $this->assertTrue(restored_attempts::matches($empty, null), 'no responses, no answers, score 0');

        $tampered = [
            'score raised' => ['score' => 0.5],
            'score one step over the tolerance' => ['score' => 0.37502],
            'answered' => ['answeredgaps' => 1],
            'exact' => ['exactgaps' => 2],
            'correct' => ['correctgaps' => 2],
            'hinted' => ['hintedgaps' => 0],
        ];
        foreach ($tampered as $name => $change) {
            $this->assertFalse(
                restored_attempts::matches((object) ($change + (array) $attempt), $derived[$attempt->id]),
                $name
            );
        }
        $this->assertTrue(restored_attempts::matches(
            (object) (['score' => 0.37501] + (array) $attempt),
            $derived[$attempt->id]
        ), 'five-decimal rounding is tolerated');
        $this->assertFalse(restored_attempts::matches((object) (['score' => 0.1] + (array) $empty), null));
        $this->assertTrue(
            restored_attempts::matches((object) (['totalgaps' => 0] + (array) $empty), null),
            'no gaps: score 0'
        );

        // A response whose stored score disagrees with its result is refused, even if the totals agree.
        $DB->set_field('elang_response', 'score', 1.0, ['attemptid' => $attempt->id, 'gapid' => $gap1->id]);
        $rederived = restored_attempts::derive((int) $elang->id);
        $this->assertFalse($rederived[$attempt->id]['responsescores']);
        $this->assertFalse(restored_attempts::matches($attempt, $rederived[$attempt->id]));

        // Two disagreeing responses: once one disagrees, the attempt stays refused
        // whatever the order of the others (the check does not reset itself).
        $DB->set_field('elang_response', 'score', 0.5, ['attemptid' => $attempt->id, 'gapid' => $gap2->id]);
        $rederived = restored_attempts::derive((int) $elang->id);
        $this->assertFalse($rederived[$attempt->id]['responsescores']);
        $DB->set_field('elang_response', 'score', 0.75, ['attemptid' => $attempt->id, 'gapid' => $gap1->id]);
        $rederived = restored_attempts::derive((int) $elang->id);
        $this->assertFalse($rederived[$attempt->id]['responsescores'], 'the second response alone disagrees');
    }
}
