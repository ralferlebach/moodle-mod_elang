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

use mod_elang\local\domain\content_validator;

/**
 * The cost of grading one answer stays bounded at the content limits, and the
 * shortcut that bounds it never changes a result.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\answer_evaluator
 */
final class grading_budget_test extends \basic_testcase {
    /**
     * Seeded property test: the linear bound is never below the exact Jaro
     * similarity, across ASCII, accented, CJK, RTL, combining and emoji text.
     *
     * @return void
     */
    public function test_the_upper_bound_never_undercuts_jaro(): void {
        mt_srand(20261208);
        $alphabet = preg_split('//u', "abcdeéèçñßxyz 猫学习مرحبا😀\u{0301}", -1, PREG_SPLIT_NO_EMPTY);
        for ($i = 0; $i < 2000; $i++) {
            $make = static function () use ($alphabet): string {
                $s = '';
                for ($n = mt_rand(0, 24); $n > 0; $n--) {
                    $s .= $alphabet[mt_rand(0, count($alphabet) - 1)];
                }
                return $s;
            };
            [$a, $b] = [$make(), $make()];
            $this->assertGreaterThanOrEqual(
                answer_evaluator::jaro_similarity($a, $b) - 1e-12,
                answer_evaluator::jaro_upper_bound($a, $b),
                "bound below Jaro for '$a' / '$b'"
            );
        }
    }

    /**
     * Worst cases at the limits: the longest learner answer against the most
     * and longest variants, once with nothing in common and once sharing
     * every letter, for both algorithms. The times are the CI budget
     * documented in docs/dev/content-limits.md.
     *
     * @return void
     */
    public function test_grading_at_the_content_limits_stays_inside_the_budget(): void {
        $evaluator = new answer_evaluator(new script_handler_manager([]));
        $response = str_repeat('zyxwvutsrq ', 45);
        $cases = [
            'nothing in common' => [str_repeat('abcdefghij', 100), 0.5],
            'same letters' => [str_repeat('qrstuvwxyz', 100), 5.0],
        ];
        foreach ($cases as $name => [$text, $budget]) {
            $answers = [];
            for ($i = 0; $i < content_validator::MAX_ANSWERS_PER_GAP; $i++) {
                $answers[] = (object) ['id' => $i, 'answer' => substr($text . $i, 0, content_validator::MAX_ANSWER_LENGTH),
                    'isregex' => 0, 'sortorder' => $i];
            }
            foreach ([answer_evaluator::ALGORITHM_EXACT, answer_evaluator::ALGORITHM_WORDRECOGNIZED] as $algorithm) {
                $start = microtime(true);
                $result = $evaluator->evaluate($text, $algorithm, $answers, 'fr', $response, 0.8);
                $elapsed = microtime(true) - $start;
                $this->assertFalse($result->accepted);
                $this->assertLessThan($budget, $elapsed, "$name / $algorithm took " . round($elapsed, 3) . ' s');
            }
        }
    }
}
