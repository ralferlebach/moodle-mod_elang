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

use mod_elang\fixtures\attempt_activity;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

/**
 * Attempts, responses, hints and scores stay with their learner, attempt and gap (#49 AK4).
 *
 * Two learners work in the same activity while one of them also has an
 * attempt in a second activity. Every lookup of the attempt manager must
 * find exactly its own row: a response of another attempt, a hint or an
 * answer variant of another gap, or an attempt of another activity must
 * never be read, changed or deleted. Scores aggregate the hint penalties of
 * every gap of the attempt.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_manager
 * @covers     \mod_elang\local\domain\attempt_policy
 */
final class attempt_isolation_test extends \advanced_testcase {
    /** @var attempt_manager */
    private $manager;
    /** @var attempt_activity Activity X */
    private $x;
    /** @var attempt_activity Activity Y */
    private $y;
    /** @var \stdClass Learner one */
    private $one;
    /** @var \stdClass Learner two */
    private $two;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/attempt_activity.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $generator = $this->getDataGenerator();
        $course = $generator->create_course();
        $this->one = $generator->create_and_enrol($course, 'student');
        $this->two = $generator->create_and_enrol($course, 'student');
        $this->x = new attempt_activity($generator, (int) $course->id);
        $this->y = new attempt_activity($generator, (int) $course->id);
    }

    /**
     * Start an attempt of a learner in an activity.
     *
     * @param attempt_activity $activity The activity
     * @param \stdClass $user The learner
     * @return int The attempt id
     */
    private function start(attempt_activity $activity, \stdClass $user): int {
        return (int) $this->manager->start_attempt((int) $activity->elang->id, (int) $user->id, (int) $activity->version->id)->id;
    }

    /**
     * A response row.
     *
     * @param int $attemptid The attempt
     * @param int $gapid The gap
     * @return \stdClass|false
     */
    private static function response(int $attemptid, int $gapid) {
        global $DB;
        return $DB->get_record('elang_response', ['attemptid' => $attemptid, 'gapid' => $gapid]);
    }

    /**
     * Starting looks only at the learner's attempts in this activity; a new
     * attempt starts with integer counters at zero and the next number.
     *
     * @return void
     */
    public function test_start_finds_only_the_learners_attempt_in_this_activity(): void {
        global $DB;
        $elsewhere = $this->start($this->y, $this->one);
        $this->assertFalse(attempt_policy::has_attempt_in_progress((int) $this->x->elang->id, (int) $this->one->id));
        $this->assertSame(0, attempt_policy::attempts_used((int) $this->x->elang->id, (int) $this->one->id));

        $attempt = $this->manager->start_attempt((int) $this->x->elang->id, (int) $this->one->id, (int) $this->x->version->id);
        $this->assertNotEquals($elsewhere, $attempt->id);
        $this->assertSame(1, $attempt->attemptnumber);
        foreach (['answeredgaps', 'exactgaps', 'correctgaps', 'hintedgaps'] as $counter) {
            $this->assertSame(0, $attempt->$counter, $counter);
            $this->assertSame('0', (string) $DB->get_field('elang_attempt', $counter, ['id' => $attempt->id]), $counter);
        }
        $this->assertNotEquals($attempt->id, $this->start($this->x, $this->two));

        $this->manager->finish_attempt((int) $attempt->id);
        $second = $this->manager->start_attempt((int) $this->x->elang->id, (int) $this->one->id, (int) $this->x->version->id);
        $this->assertSame(2, $second->attemptnumber);
    }

    /**
     * An untouched attempt follows a newer published version of its own
     * activity — persisted — even while other attempts have responses, never
     * a version of another activity; resuming on the same version changes
     * nothing.
     *
     * @return void
     */
    public function test_untouched_attempts_follow_only_their_own_activity(): void {
        global $DB;
        $other = $this->start($this->x, $this->two);
        $this->manager->submit_response($other, $this->x->gap(1), 'chat');
        $mine = $this->start($this->x, $this->one);

        $DB->update_record('elang_attempt', (object) ['id' => $mine, 'totalgaps' => 99, 'timemodified' => 1000]);
        $this->start($this->x, $this->one);
        $row = $DB->get_record('elang_attempt', ['id' => $mine]);
        $this->assertSame(99, (int) $row->totalgaps, 'resuming on the same version changes nothing');
        $this->assertSame(1000, (int) $row->timemodified);

        $newer = $this->x->another_version($this->getDataGenerator());
        $this->manager->start_attempt((int) $this->x->elang->id, (int) $this->one->id, (int) $newer->id);
        $row = $DB->get_record('elang_attempt', ['id' => $mine]);
        $this->assertSame((int) $newer->id, (int) $row->versionid, 'the re-pin is stored');
        $this->assertSame(1, (int) $row->totalgaps);

        $foreign = $this->y->another_version($this->getDataGenerator());
        $resumed = $this->manager->start_attempt((int) $this->x->elang->id, (int) $this->one->id, (int) $foreign->id);
        $this->assertSame((int) $newer->id, (int) $resumed->versionid);
        $this->assertSame((int) $newer->id, (int) $DB->get_field('elang_attempt', 'versionid', ['id' => $mine]));
    }

    /**
     * Responses, hints, scores and deletion of one learner's attempt leave
     * the other learner's attempt as it was.
     *
     * @return void
     */
    public function test_responses_and_hints_stay_in_their_attempt(): void {
        global $DB;
        $other = $this->start($this->x, $this->two);
        $this->manager->submit_response($other, $this->x->gap(1), 'chat');
        $this->manager->request_hint($other, $this->x->gap(2));
        $otherscore = (string) $DB->get_field('elang_response', 'score', ['attemptid' => $other, 'gapid' => $this->x->gap(1)]);
        $mine = $this->start($this->x, $this->one);

        $this->manager->submit_response($mine, $this->x->gap(1), 'chien');
        $this->assertSame(1, (int) self::response($mine, $this->x->gap(1))->tries);
        $hint = $this->manager->request_hint($mine, $this->x->gap(2));
        $this->assertSame(
            (int) $this->x->hints['2:1']->id,
            (int) $hint->id,
            'my first hint, not the next one of the other attempt'
        );
        $attempt = $DB->get_record('elang_attempt', ['id' => $mine]);
        $this->assertSame(1, (int) $attempt->answeredgaps);
        $this->assertSame(1, (int) $attempt->hintedgaps);
        $this->assertSame(0, (int) $attempt->correctgaps);
        $this->assertSame($otherscore, (string) $DB->get_field(
            'elang_response',
            'score',
            ['attemptid' => $other, 'gapid' => $this->x->gap(1)]
        ), 'another attempt\'s score is not rewritten');

        $this->manager->finish_attempt($mine);
        $this->manager->delete_attempt($mine);
        $this->assertFalse($DB->record_exists('elang_attempt', ['id' => $mine]));
        $this->assertTrue($DB->record_exists('elang_attempt', ['id' => $other]));
        $this->assertSame(2, $DB->count_records('elang_response', ['attemptid' => $other]));
    }

    /**
     * An answer variant counts for its own gap only, and only the gap's own
     * hints are handed out.
     *
     * @return void
     */
    public function test_variants_and_hints_belong_to_their_gap(): void {
        global $DB;
        $mine = $this->start($this->x, $this->one);
        $this->assertTrue($this->manager->submit_response($mine, $this->x->gap(2), 'loup')->accepted);
        $this->assertFalse($this->manager->submit_response($mine, $this->x->gap(1), 'loup')->accepted);
        $this->assertSame('1', (string) self::response($mine, $this->x->gap(2))->accepted, 'stored as the flag 1');

        $this->manager->request_hint($mine, $this->x->gap(2));
        try {
            $this->manager->request_hint($mine, $this->x->gap(2));
            $this->fail('gap 2 has one hint; the second level of gap 1 must not be handed out');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_nomorehints', $e->errorcode);
        }

        $this->manager->request_hint($mine, $this->x->gap(1));
        $hinted = self::response($mine, $this->x->gap(1));
        $this->assertSame(1, (int) $hinted->hintlevel);
        $this->assertSame(
            1,
            (int) $DB->get_field('elang_attempt', 'correctgaps', ['id' => $mine]),
            'only the variant on gap 2 is correct'
        );
    }

    /**
     * A hint alone is no answer: not correct, no try; the first answer after
     * it is the first try.
     *
     * @return void
     */
    public function test_a_hint_alone_is_no_answer(): void {
        global $DB;
        $mine = $this->start($this->x, $this->one);
        $this->manager->request_hint($mine, $this->x->gap(1));
        $response = self::response($mine, $this->x->gap(1));
        $this->assertSame(0, (int) $response->accepted);
        $this->assertSame(0, (int) $response->tries);
        $this->assertSame(0, (int) $DB->get_field('elang_attempt', 'correctgaps', ['id' => $mine]));
        $this->manager->submit_response($mine, $this->x->gap(1), 'chat');
        $this->assertSame(1, (int) self::response($mine, $this->x->gap(1))->tries);
    }

    /**
     * The attempt score is the mean over all gaps of the attempt, each
     * accepted gap less the penalty of its own revealed hint level, stored
     * with five decimals.
     *
     * @return void
     */
    public function test_score_sums_every_gap_with_its_own_penalty(): void {
        global $DB;
        $plain = $this->start($this->x, $this->two);
        $this->manager->submit_response($plain, $this->x->gap(3), 'oiseau');
        $this->assertSame(0.33333, (float) $DB->get_field('elang_attempt', 'score', ['id' => $plain]));

        $mine = $this->start($this->x, $this->one);
        $this->manager->request_hint($mine, $this->x->gap(1));
        $this->manager->submit_response($mine, $this->x->gap(1), 'chat');
        $this->manager->request_hint($mine, $this->x->gap(2));
        $this->manager->submit_response($mine, $this->x->gap(2), 'chien');
        $this->assertSame(0.9, (float) self::response($mine, $this->x->gap(1))->score);
        $this->assertSame(0.8, (float) self::response($mine, $this->x->gap(2))->score);
        $this->assertSame(0.56667, (float) $DB->get_field('elang_attempt', 'score', ['id' => $mine]));
    }
}
