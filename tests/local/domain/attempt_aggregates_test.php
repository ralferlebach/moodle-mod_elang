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

use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

/**
 * The attempt score as the attempt manager recomputes it (#49 AK4).
 *
 * Two mutants of attempt_manager::recalculate_attempt_aggregates() were
 * listed as equivalent and are not: rounding the score to six decimals
 * before the five-decimal column rounds it again moves 1/22 from 0.04545 to
 * 0.04546; and a hint level whose hint record is missing (accepted by
 * restore, which derives the totals with a penalty of 0) must cost nothing
 * when the attempt is continued, or the recomputed score would disagree with
 * the one restore just verified (restored_attempts::matches()).
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_manager
 */
final class attempt_aggregates_test extends \advanced_testcase {
    /** @var \stdClass The activity */
    private $elang;
    /** @var \stdClass The published version */
    private $version;
    /** @var \stdClass[] Gaps by number, from 1 */
    private $gaps = [];
    /** @var \stdClass The learner */
    private $user;

    /**
     * An activity whose published version has the given number of gaps.
     *
     * @param int $gaps
     * @return void
     */
    private function activity(int $gaps): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $this->elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $this->version = $generator->create_version(['elangid' => $this->elang->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $this->version->id]);
        for ($n = 1; $n <= $gaps; $n++) {
            $this->gaps[$n] = $generator->create_gap(['cueid' => $cue->id, 'solution' => "mot$n"]);
        }
    }

    /**
     * The learner's attempt and the manager.
     *
     * @return array [attempt_manager, attempt id]
     */
    private function start(): array {
        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $attempt = $manager->start_attempt((int) $this->elang->id, (int) $this->user->id, (int) $this->version->id);
        return [$manager, (int) $attempt->id];
    }

    /**
     * The stored score is the points over the gaps rounded once to five decimals.
     *
     * 1/22 = 0.0454545…: rounded once it is 0.04545; rounded to six decimals
     * first (0.045455) the column's own rounding makes it 0.04546.
     *
     * @return void
     */
    public function test_score_is_rounded_once_to_five_decimals(): void {
        global $DB;
        $this->activity(22);
        [$manager, $attempt] = $this->start();
        $this->assertTrue($manager->submit_response($attempt, (int) $this->gaps[1]->id, 'mot1', 0)->accepted);

        $stored = $DB->get_record('elang_attempt', ['id' => $attempt]);
        $this->assertSame(22, (int) $stored->totalgaps);
        $this->assertSame(1, (int) $stored->correctgaps);
        $this->assertEqualsWithDelta(0.04545, (float) $stored->score, 0.000001);
        $this->assertTrue(restored_attempts::matches($stored, restored_attempts::derive((int) $this->elang->id)[$attempt]));
    }

    /**
     * A hint level without its hint record costs nothing, as restore assumed when it accepted the attempt.
     *
     * Restore accepts hint levels up to the maximum per gap and checks the
     * attempt's totals with the penalties that exist; a missing one counts 0.
     * Continuing such an attempt recomputes the score from all its answers,
     * so the earlier answer must keep its full point.
     *
     * @return void
     */
    public function test_hint_level_without_hint_costs_nothing_as_restore_assumed(): void {
        global $DB;
        $this->activity(2);
        [$manager, $attempt] = $this->start();
        $this->assertTrue($manager->submit_response($attempt, (int) $this->gaps[1]->id, 'mot1', 0)->accepted);
        // What restore lets through: level 2 on a gap that has no hint at all.
        $DB->set_field('elang_response', 'hintlevel', 2, ['attemptid' => $attempt, 'gapid' => $this->gaps[1]->id]);
        $DB->set_field('elang_attempt', 'hintedgaps', 1, ['id' => $attempt]);
        $restored = $DB->get_record('elang_attempt', ['id' => $attempt]);
        $this->assertTrue(
            restored_attempts::matches($restored, restored_attempts::derive((int) $this->elang->id)[$attempt]),
            'restore accepts the attempt with full points for the hinted answer'
        );

        // The learner continues: the answer to gap 2 recomputes everything.
        $this->assertTrue($manager->submit_response($attempt, (int) $this->gaps[2]->id, 'mot2', 0)->accepted);

        $stored = $DB->get_record('elang_attempt', ['id' => $attempt]);
        $this->assertEqualsWithDelta(1.0, (float) $stored->score, 0.000001);
        $this->assertEqualsWithDelta(
            1.0,
            (float) $DB->get_field('elang_response', 'score', ['attemptid' => $attempt, 'gapid' => $this->gaps[1]->id]),
            0.000001
        );
        $this->assertTrue(restored_attempts::matches($stored, restored_attempts::derive((int) $this->elang->id)[$attempt]));
    }
}
