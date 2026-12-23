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
 * Matching regex answer variants at grading time (#49 AK4).
 *
 * Patterns match characters, not bytes; input beyond the regex input cap is
 * never handed to a pattern; an answer that exhausts the budget is "no
 * match" with a developer log entry that leaves out the answer; the first
 * matching variant decides, and a variant that does not match lets the
 * next ones be tried.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\answer_evaluator
 */
final class regex_matching_test extends \advanced_testcase {
    /**
     * A new evaluator with the default (Latin) handler.
     *
     * @return answer_evaluator
     */
    private static function evaluator(): answer_evaluator {
        return new answer_evaluator(new script_handler_manager([]));
    }

    /**
     * A regex answer variant record.
     *
     * @param int $id Record id
     * @param string $pattern The pattern
     * @param int $isregex 1 for a regular expression
     * @return \stdClass
     */
    private static function variant(int $id, string $pattern, int $isregex = 1): \stdClass {
        return (object) ['id' => $id, 'answer' => $pattern, 'isregex' => $isregex, 'sortorder' => $id];
    }

    /**
     * Patterns match characters, not bytes.
     *
     * @return void
     */
    public function test_patterns_match_characters(): void {
        $result = self::evaluator()->evaluate('x', answer_evaluator::ALGORITHM_EXACT, [self::variant(5, '^ch.t$')], 'fr', 'chét');
        $this->assertSame(grading_result::RESULTSTATE_EXACT, $result->resultstate);
        $this->assertSame(5, $result->matchedgapanswerid);
    }
    /**
     * Input longer than the regex input cap is never handed to a pattern;
     * input at the cap is.
     *
     * @return void
     */
    public function test_regex_input_cap(): void {
        $variants = [self::variant(3, '^a+$')];
        $atcap = self::evaluator()->evaluate('x', answer_evaluator::ALGORITHM_EXACT, $variants, 'fr', str_repeat('a', 1000));
        $this->assertTrue($atcap->accepted);
        $over = self::evaluator()->evaluate('x', answer_evaluator::ALGORITHM_EXACT, $variants, 'fr', str_repeat('a', 1001));
        $this->assertFalse($over->accepted);
        $this->assertSame(grading_result::RESULTSTATE_INCORRECT, $over->resultstate);
    }
    /**
     * An answer that exhausts the budget is "no match" for that variant, and
     * the developer log says why — without the learner's text.
     *
     * @return void
     */
    public function test_budget_error_is_logged_without_the_answer(): void {
        $result = self::evaluator()->evaluate(
            'x',
            answer_evaluator::ALGORITHM_EXACT,
            [self::variant(4, '^(a+)+$')],
            'fr',
            str_repeat('a', 30) . '!'
        );
        $this->assertFalse($result->accepted);
        $this->assertDebuggingCalled(
            'mod_elang: regex answer variant not evaluated, PCRE error ' . PREG_BACKTRACK_LIMIT_ERROR,
            DEBUG_DEVELOPER
        );
    }
    /**
     * A matching regex variant ends the search (the first one is reported);
     * a variant that does not match lets the next variants be tried.
     *
     * @return void
     */
    public function test_variant_order(): void {
        $first = self::evaluator()->evaluate(
            'x',
            answer_evaluator::ALGORITHM_EXACT,
            [self::variant(11, '^ch'), self::variant(12, 'at$'), self::variant(13, 'chat', 0)],
            'fr',
            'chat'
        );
        $this->assertSame(11, $first->matchedgapanswerid);

        $next = self::evaluator()->evaluate(
            'x',
            answer_evaluator::ALGORITHM_EXACT,
            [self::variant(21, '^z'), self::variant(22, 'chien', 0)],
            'fr',
            'chien'
        );
        $this->assertSame(grading_result::RESULTSTATE_EXACT, $next->resultstate);
        $this->assertSame(22, $next->matchedgapanswerid);
    }
}
