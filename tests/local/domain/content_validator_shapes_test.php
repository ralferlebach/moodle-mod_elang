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

use mod_elang\fixtures\content_fixtures;

/**
 * The content validator judges payloads of any shape, not only the one the
 * web services produce (#47 AK4, #49 AK2).
 *
 * Internal callers (restore, migration, the delta save) hand it arrays that
 * may lack optional keys or carry other types. Optional lists and fields may
 * be absent; a list that is not a list, a missing algorithm or hint type,
 * and numbers that are not whole are refused; integers given as whole
 * floats, digit strings or booleans are accepted as the database would store
 * them; the budget counts only countable text.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\content_validator
 */
final class content_validator_shapes_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/content_fixtures.php');
        parent::setUpBeforeClass();
    }

    /**
     * Assert that a payload is refused with an error code.
     *
     * @param array $cues The payload
     * @param string $errorcode The code
     * @return void
     */
    private function assert_refused(array $cues, string $errorcode): void {
        try {
            content_validator::assert_storable($cues);
            $this->fail('accepted');
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
    }

    /**
     * Optional keys may be absent: a cue without gaps, a gap without
     * maximum length, link, answers or hints, a hint without text.
     *
     * @return void
     */
    public function test_absent_optional_keys_are_accepted(): void {
        $cue = content_fixtures::payload()[0];
        $gap = $cue['gaps'][0];
        unset($gap['maxlength'], $gap['linkurl'], $gap['answers']);
        unset($gap['hints'][0]['hinttext']);
        $bare = $cue;
        unset($bare['gaps']);
        $bare['cuekey'] = 'c2';

        content_validator::assert_storable([array_merge($cue, ['gaps' => [$gap]]), $bare]);
        $nohints = $gap;
        unset($nohints['hints']);
        content_validator::assert_storable([array_merge($cue, ['gaps' => [$nohints]])]);
        $this->assertFalse(content_validator::uses_regex([$bare, array_merge($cue, ['gaps' => [$nohints]])]));
    }

    /**
     * Lists that are not lists, and a missing algorithm or hint type, are refused.
     *
     * @return void
     */
    public function test_wrong_shapes_are_refused(): void {
        $this->assert_refused(content_fixtures::payload([], ['gaps' => 'g1']), 'error_invalidtext');
        $this->assert_refused(content_fixtures::payload(['answers' => 'chats']), 'error_invalidtext');
        $this->assert_refused(content_fixtures::payload(['hints' => 7]), 'error_invalidtext');
        $this->assert_refused(['not a cue'], 'error_invalidtext');

        $noalgorithm = content_fixtures::payload();
        unset($noalgorithm[0]['gaps'][0]['gradingalgorithm']);
        $this->assert_refused($noalgorithm, 'error_invalidgradingalgorithm');
        $notype = content_fixtures::payload();
        unset($notype[0]['gaps'][0]['hints'][0]['hinttype']);
        $this->assert_refused($notype, 'error_invalidhinttype');
    }

    /**
     * Keys must be unique within their parent; a regex variant anywhere is
     * found by uses_regex().
     *
     * @return void
     */
    public function test_duplicate_keys_and_regex_detection(): void {
        $cue = content_fixtures::payload()[0];
        $this->assert_refused([$cue, $cue], 'error_duplicatecuekey');
        $this->assert_refused([array_merge($cue, ['gaps' => [$cue['gaps'][0], $cue['gaps'][0]]])], 'error_duplicategapkey');

        $regex = content_fixtures::payload(['answers' => [['sortorder' => 0, 'answer' => 'ch.t', 'isregex' => 1]]]);
        $this->assertTrue(content_validator::uses_regex(array_merge(content_fixtures::payload(), $regex)));
        $this->assertFalse(content_validator::uses_regex(content_fixtures::payload()));
    }

    /**
     * Whole numbers count in every representation the database accepts;
     * fractions, non-finite floats and other types are refused.
     *
     * @return void
     */
    public function test_whole_numbers_in_any_representation(): void {
        content_validator::assert_storable(content_fixtures::payload(
            ['charstart' => 3.0, 'charlength' => ' 4 ', 'maxlength' => false],
            ['starttime' => '0', 'endtime' => 1000.0]
        ));
        content_validator::assert_storable(content_fixtures::payload(['answers' => [
            ['sortorder' => 0, 'answer' => 'chats', 'isregex' => true],
        ]]));

        $this->assert_refused(content_fixtures::payload(['charstart' => 3.5]), 'error_negativegapoffset');
        $this->assert_refused(content_fixtures::payload(['charstart' => INF]), 'error_negativegapoffset');
        $this->assert_refused(content_fixtures::payload(['charstart' => '1e3']), 'error_negativegapoffset');
        $this->assert_refused(content_fixtures::payload(['charstart' => [3]]), 'error_negativegapoffset');
        $this->assert_refused(content_fixtures::payload([], ['starttime' => 1e16]), 'error_invalidcuetime');
    }

    /**
     * Totals without some counters are judged on the ones given; only text
     * values add characters to the budget.
     *
     * @return void
     */
    public function test_budget_counts_only_text(): void {
        content_validator::assert_totals([]);
        content_validator::assert_totals(['cues' => 1]);
        $this->expectException(\moodle_exception::class);
        content_validator::assert_totals(['contentchars' => content_validator::MAX_CONTENT_CHARS + 1]);
    }

    /**
     * Non-text values contribute nothing to the character budget; an
     * oversized text field still exhausts it.
     *
     * @return void
     */
    public function test_budget_ignores_non_text_values(): void {
        $big = str_repeat('a', content_validator::MAX_CONTENT_CHARS);
        content_validator::assert_budget([['cuekey' => ['x'], 'transcript' => $big, 'gaps' => 'none']]);

        $this->expectException(\moodle_exception::class);
        content_validator::assert_budget([['cuekey' => 'c1', 'transcript' => $big]]);
    }
}
