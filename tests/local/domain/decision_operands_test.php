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
 * Operands of critical decisions that only the short-circuit measurement shows (#49 AK1, AK2).
 *
 * Since tests/coverage/branches.php counts the left operand of every && and
 * || on both values, three operands of critical modules showed up that no
 * test had decided alone: each condition was only ever reached through its
 * other operand. Each case here takes exactly that operand.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\media_policy::normalise
 * @covers     \mod_elang\local\domain\attempt_manager::submit_response
 * @covers     \mod_elang\local\domain\version_validator::validate
 */
final class decision_operands_test extends \advanced_testcase {
    /**
     * A duration that is not a number is refused before its value is looked at.
     *
     * media_policy::normalise(): `!is_numeric($duration) || (int) $duration < 0 || …`.
     *
     * @dataProvider not_numeric_durations
     * @param mixed $duration
     * @return void
     */
    public function test_media_duration_that_is_not_a_number_is_refused($duration): void {
        $this->expectException(\moodle_exception::class);
        $this->expectExceptionMessage(get_string('error_invalidmediaduration', 'mod_elang'));
        media_policy::normalise(['kind' => 'url', 'url' => 'https://example.org/a.mp4', 'duration' => $duration]);
    }

    /**
     * Cases for test_media_duration_that_is_not_a_number_is_refused().
     *
     * @return array
     */
    public static function not_numeric_durations(): array {
        return [
            'text' => ['twelve'],
            'unit' => ['12s'],
            'list' => [[12]],
        ];
    }

    /**
     * An answer sent with a try counter two or more behind is stale, even with the stored text.
     *
     * attempt_manager::submit_response(): `$expectedtries !== $currenttries - 1 || … !== $responsetext`.
     * Only the request for the latest try can be a resend; an older one
     * comes from a client that missed a later answer.
     *
     * @return void
     */
    public function test_answer_two_tries_behind_is_stale(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $user = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $gap = (int) $generator->create_gap(['cueid' => $generator->create_cue(['versionid' => $version->id])->id,
            'solution' => 'chat'])->id;
        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $attempt = (int) $manager->start_attempt((int) $elang->id, (int) $user->id, (int) $version->id)->id;

        $this->assertFalse($manager->submit_response($attempt, $gap, 'chien', 0)->accepted);
        $this->assertFalse($manager->submit_response($attempt, $gap, 'chien', 1)->accepted);
        try {
            // Same text as the stored answer, but two tries behind.
            $manager->submit_response($attempt, $gap, 'chien', 0);
            $this->fail('an answer two tries behind is stale');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_staleattemptstate', $e->errorcode);
        }
        $this->assertSame(2, (int) $DB->get_field('elang_response', 'tries', ['attemptid' => $attempt, 'gapid' => $gap]));
        // The latest try is still replayed.
        $this->assertFalse($manager->submit_response($attempt, $gap, 'chien', 1)->accepted);
        $this->assertSame(2, (int) $DB->get_field('elang_response', 'tries', ['attemptid' => $attempt, 'gapid' => $gap]));
    }

    /**
     * A gap starting before the transcript is outside it, whatever its length.
     *
     * version_validator::validate(): `$charstart < 0 || $charstart + $charlength > $transcriptlength`.
     *
     * @return void
     */
    public function test_gap_starting_before_the_transcript_is_outside(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'draft']);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat dort.']);
        // Start -1, length 2: the end (1) lies inside the text, only the start is wrong.
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'Le', 'charstart' => -1, 'charlength' => 2]);

        $problems = (new version_validator())->validate((int) $version->id);

        $where = get_string('validate_where', 'mod_elang', (object) ['gapkey' => $gap->gapkey, 'cuekey' => $cue->cuekey]);
        $this->assertContains(get_string('validate_rangeoutside', 'mod_elang', $where), $problems);
    }
}
