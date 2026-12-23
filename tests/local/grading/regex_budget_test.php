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
 * The regular-expression budget of grading, decision by decision (#49 AK4).
 *
 * Author patterns run against every learner answer. regex_problem() refuses
 * patterns whose cost explodes before they are stored; the budget stays in
 * force at grading time. Each test pins one part of that defence: every
 * adversarial probe, each of the three budget errors, and the lowered and
 * restored PHP limits. regex_matching_test covers matching at grading time.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\answer_evaluator
 */
final class regex_budget_test extends \advanced_testcase {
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
     * Pattern length is limited on its own, independent of the encoding check.
     *
     * @return void
     */
    public function test_pattern_length_limit(): void {
        $limit = answer_evaluator::MAX_PATTERN_LENGTH;
        $this->assertSame(answer_evaluator::REGEX_OK, answer_evaluator::regex_problem(str_repeat('a', $limit)));
        $this->assertSame(answer_evaluator::REGEX_INVALID, answer_evaluator::regex_problem(str_repeat('a', $limit + 1)));
    }

    /**
     * Provider: for each adversarial probe a pattern that explodes on exactly
     * that probe (a run of 64 "a", 48 "ab", 48 "a ", 64 "1", each followed by
     * a character that makes the match fail) and on nothing shorter, longer
     * or without the final character.
     *
     * @return string[][]
     */
    public static function probe_patterns(): array {
        return [
            'a run' => ['^(?=a{64}!)(a+)+$'],
            'ab run' => ['^(?=(?:ab){48}!)((?:ab)+)+$'],
            'words' => ['^(?=(?:a ){48}!)((?:a )+)+$'],
            'digits' => ['^(?=1{64}!)(1+)+$'],
        ];
    }

    /**
     * Every probe is tried, with its exact length and final character.
     *
     * @dataProvider probe_patterns
     * @param string $pattern A pattern that only one probe provokes
     * @return void
     */
    public function test_every_probe_is_tried(string $pattern): void {
        $this->assertSame(answer_evaluator::REGEX_TOO_COSTLY, answer_evaluator::regex_problem($pattern));
    }

    /**
     * The backtracking budget is the plugin's, not PHP's: this pattern needs
     * a few hundred thousand steps on the first probe — more than the
     * plugin's budget, less than PHP's and Moodle's limit.
     *
     * @return void
     */
    public function test_backtracking_budget_is_lowered(): void {
        $pattern = '(*NO_JIT)(*NO_START_OPT)(*NO_AUTO_POSSESS)^a*a*a*a{0,8}x';
        $this->assertSame(1, $this->steps_fit($pattern, 1000000, 100000), 'fits into PHP\'s default limits');
        $this->assertSame(answer_evaluator::REGEX_TOO_COSTLY, answer_evaluator::regex_problem($pattern));
    }

    /**
     * The recursion budget is the plugin's too, and a recursion error counts
     * as too costly: this pattern nests deeper than the plugin's recursion
     * budget allows, but well inside PHP's default.
     *
     * @return void
     */
    public function test_recursion_budget_is_lowered_and_counts(): void {
        $pattern = '(*NO_JIT)(*NO_START_OPT)^(?:' . str_repeat('(', 140) . 'a' . str_repeat(')?', 140) . ')*!x';
        $this->assertSame(1, $this->steps_fit($pattern, 1000000, 100000), 'fits into PHP\'s default limits');
        $this->assertSame(answer_evaluator::REGEX_TOO_COSTLY, answer_evaluator::regex_problem($pattern));
    }

    /**
     * Exhausting the JIT stack counts as too costly; another matching error
     * (a recursion PCRE refuses to repeat, without JIT) does not: such a
     * pattern simply never matches at grading time.
     *
     * @return void
     */
    public function test_jit_stack_errors_count_other_errors_do_not(): void {
        if (!PCRE_JIT_SUPPORT) {
            $this->markTestSkipped('PCRE without JIT support');
        }
        $jit = ini_get('pcre.jit');
        ini_set('pcre.jit', '1');
        try {
            $this->assertSame(answer_evaluator::REGEX_TOO_COSTLY, answer_evaluator::regex_problem('^(a|(?R))*x '));
        } finally {
            ini_set('pcre.jit', (string) $jit);
        }
        $this->assertSame(answer_evaluator::REGEX_OK, answer_evaluator::regex_problem('(*NO_JIT)^(a|(?R))*x '));
    }

    /**
     * PHP's own limits are back after classifying and after grading — also
     * when they were not PHP's defaults before.
     *
     * @return void
     */
    public function test_php_limits_are_restored(): void {
        $backtrack = ini_get('pcre.backtrack_limit');
        $recursion = ini_get('pcre.recursion_limit');
        ini_set('pcre.backtrack_limit', '777777');
        ini_set('pcre.recursion_limit', '7777');
        try {
            answer_evaluator::regex_problem('^(a+)+$');
            $this->assertSame('777777', ini_get('pcre.backtrack_limit'));
            $this->assertSame('7777', ini_get('pcre.recursion_limit'));
            self::evaluator()->evaluate('x', answer_evaluator::ALGORITHM_EXACT, [self::variant(1, '^ch')], 'fr', 'chat');
            $this->assertSame('777777', ini_get('pcre.backtrack_limit'));
            $this->assertSame('7777', ini_get('pcre.recursion_limit'));
        } finally {
            ini_set('pcre.backtrack_limit', (string) $backtrack);
            ini_set('pcre.recursion_limit', (string) $recursion);
        }
    }



    /**
     * Whether a pattern runs on the first probe without an error under the given limits.
     *
     * @param string $pattern The pattern
     * @param int $backtrack Backtracking limit
     * @param int $recursion Recursion limit
     * @return int 1 when it ran without an error
     */
    private function steps_fit(string $pattern, int $backtrack, int $recursion): int {
        $saved = [ini_get('pcre.backtrack_limit'), ini_get('pcre.recursion_limit')];
        ini_set('pcre.backtrack_limit', (string) $backtrack);
        ini_set('pcre.recursion_limit', (string) $recursion);
        try {
            $result = preg_match("\x01" . $pattern . "\x01u", str_repeat('a', 64) . '!');
            return $result === false ? 0 : 1;
        } finally {
            ini_set('pcre.backtrack_limit', (string) $saved[0]);
            ini_set('pcre.recursion_limit', (string) $saved[1]);
        }
    }
}
