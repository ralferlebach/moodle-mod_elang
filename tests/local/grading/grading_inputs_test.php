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

namespace mod_elang\local\grading;

/**
 * Hostile learner input is graded, never crashes grading and never matches by
 * accident (#49 AK2, #47 AK4).
 *
 * A response that is not valid UTF-8 is compared as it is (Normalizer refuses
 * it, the bytes stay), so it cannot become equal to the solution by
 * normalisation; an over-long response is never handed to a regular
 * expression answer, which bounds the matching work per gap.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\answer_evaluator
 * @covers     \mod_elang\local\grading\latin_script_handler
 */
final class grading_inputs_test extends \advanced_testcase {
    /**
     * Invalid UTF-8 keeps its bytes under exact normalisation and is graded
     * incorrect against a solution it only resembles; valid text around it is
     * still normalised.
     *
     * @return void
     */
    public function test_invalid_utf8_is_compared_as_is(): void {
        $handler = new latin_script_handler();
        $this->assertSame("ch\xC3\x28t", $handler->normalise_for_exact("  ch\xC3\x28t "));
        $this->assertSame('café', $handler->normalise_for_exact("cafe\u{301}"), 'valid text is composed (NFC)');

        $evaluator = new answer_evaluator(new script_handler_manager([]));
        foreach ([answer_evaluator::ALGORITHM_EXACT, answer_evaluator::ALGORITHM_WORDRECOGNIZED] as $algorithm) {
            $result = $evaluator->evaluate('chat', $algorithm, [], 'fr', "ch\xC3\x28t");
            $this->assertFalse($result->accepted, $algorithm);
            $this->assertSame(grading_result::RESULTSTATE_INCORRECT, $result->resultstate, $algorithm);
        }
    }

    /**
     * A response longer than the regex input limit does not reach a regex
     * answer, even one that would match anything; the same answer accepts a
     * response within the limit.
     *
     * @return void
     */
    public function test_an_over_long_response_never_reaches_a_regex_answer(): void {
        $evaluator = new answer_evaluator(new script_handler_manager([]));
        $anything = (object) ['id' => 9, 'answer' => '.+', 'isregex' => 1];

        $long = $evaluator->evaluate('chat', answer_evaluator::ALGORITHM_EXACT, [$anything], 'fr', str_repeat('a', 1001));
        $this->assertFalse($long->accepted);
        $this->assertNull($long->matchedgapanswerid);

        $short = $evaluator->evaluate('chat', answer_evaluator::ALGORITHM_EXACT, [$anything], 'fr', str_repeat('a', 1000));
        $this->assertTrue($short->accepted);
        $this->assertSame(9, $short->matchedgapanswerid);
    }
}
