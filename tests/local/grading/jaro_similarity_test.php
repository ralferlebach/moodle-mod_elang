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
 * Jaro similarity and its upper bound, against reference values (#49 AK4).
 *
 * Word-recognised grading with a threshold below 1.0 accepts an answer when
 * the Jaro similarity of the reduced forms reaches the threshold. The
 * reference pairs are the usual ones from the record-linkage literature
 * plus pairs that depend on the match window, on unmatched characters
 * before a transposition, and on characters outside ASCII.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\answer_evaluator
 */
final class jaro_similarity_test extends \advanced_testcase {
    /**
     * Reference pairs and their Jaro similarity.
     *
     * @return mixed[][]
     */
    public static function reference_pairs(): array {
        return [
            ['MARTHA', 'MARHTA', 0.944444],
            ['DIXON', 'DICKSONX', 0.766667],
            ['JELLYFISH', 'SMELLYFISH', 0.896296],
            ['CRATE', 'TRACE', 0.733333],
            ['DWAYNE', 'DUANE', 0.822222],
            ['abcdef', 'fedcba', 0.388889],
            ['xabc', 'abcy', 0.833333],
            ['ab', 'ba', 0.0],
            ['abcd', 'dabc', 0.833333],
            ['xaybz', 'abz', 0.511111],
            ['éa', 'àa', 0.666667],
            ['àa', 'éa', 0.666667],
            ['a', 'b', 0.0],
            ['', 'a', 0.0],
            ['a', '', 0.0],
        ];
    }

    /**
     * Jaro similarity matches the reference, and the upper bound is never below it.
     *
     * @dataProvider reference_pairs
     * @param string $a First string
     * @param string $b Second string
     * @param float $expected Reference similarity (6 decimals)
     * @return void
     */
    public function test_reference_values(string $a, string $b, float $expected): void {
        $this->assertEqualsWithDelta($expected, answer_evaluator::jaro_similarity($a, $b), 0.000001);
        $this->assertGreaterThanOrEqual(answer_evaluator::jaro_similarity($a, $b), answer_evaluator::jaro_upper_bound($a, $b));
    }

    /**
     * The upper bound counts shared characters with multiplicity.
     *
     * @return void
     */
    public function test_upper_bound_values(): void {
        $this->assertSame(1.0, answer_evaluator::jaro_upper_bound('', ''));
        $this->assertSame(0.0, answer_evaluator::jaro_upper_bound('', 'a'));
        $this->assertSame(0.0, answer_evaluator::jaro_upper_bound('a', ''));
        $this->assertSame(0.0, answer_evaluator::jaro_upper_bound('abc', 'xyz'));
        $this->assertEqualsWithDelta(7 / 9, answer_evaluator::jaro_upper_bound('abc', 'abd'), 0.000001);
        $this->assertEqualsWithDelta(7 / 9, answer_evaluator::jaro_upper_bound('aab', 'abb'), 0.000001);
        $this->assertEqualsWithDelta(2.5 / 3, answer_evaluator::jaro_upper_bound('ab', 'abcd'), 0.000001);
        $this->assertEqualsWithDelta(2.5 / 3, answer_evaluator::jaro_upper_bound('abcd', 'ab'), 0.000001);
    }

    /**
     * A similarity exactly at the threshold is accepted; one just above is not.
     * For "abc"/"abd" the bound and the similarity coincide, so the shortcut
     * must not refuse what the exact computation accepts.
     *
     * @return void
     */
    public function test_similarity_at_the_threshold_is_accepted(): void {
        $evaluator = new answer_evaluator(new script_handler_manager([]));
        $threshold = answer_evaluator::jaro_similarity('abc', 'abd');
        $this->assertSame($threshold, answer_evaluator::jaro_upper_bound('abc', 'abd'));
        $at = $evaluator->evaluate('abd', answer_evaluator::ALGORITHM_WORDRECOGNIZED, [], 'en', 'abc', $threshold);
        $this->assertSame(grading_result::RESULTSTATE_WORDRECOGNIZED, $at->resultstate);
        $this->assertTrue($at->accepted);
        $above = $evaluator->evaluate('abd', answer_evaluator::ALGORITHM_WORDRECOGNIZED, [], 'en', 'abc', $threshold + 0.0001);
        $this->assertFalse($above->accepted);
    }
}
