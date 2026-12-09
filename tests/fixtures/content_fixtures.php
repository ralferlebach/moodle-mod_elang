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

namespace mod_elang\fixtures;

use mod_elang\local\domain\content_validator;
use mod_elang\local\grading\answer_evaluator;

/**
 * Valid and invalid exercise content in the save-payload shape, shared by the
 * validator tests and the channel matrix so every channel meets exactly the
 * same fixtures.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content_fixtures {
    /**
     * One valid cue with one gap, one answer and one hint.
     *
     * @param array $gapoverrides Replaced gap fields
     * @param array $cueoverrides Replaced cue fields
     * @return array A cue list
     */
    public static function payload(array $gapoverrides = [], array $cueoverrides = []): array {
        $gap = array_merge([
            'gapkey' => 'g1',
            'sortorder' => 0,
            'charstart' => 3,
            'charlength' => 4,
            'solution' => 'chat',
            'gradingalgorithm' => answer_evaluator::ALGORITHM_EXACT,
            'maxlength' => 0,
            'linkurl' => '',
            'answers' => [['sortorder' => 0, 'answer' => 'chats', 'isregex' => 0]],
            'hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => 'animal', 'penalty' => 0.25]],
        ], $gapoverrides);
        return [array_merge([
            'cuekey' => 'c1',
            'sortorder' => 0,
            'starttime' => 0,
            'endtime' => 1000,
            'transcript' => 'Le chat dort',
            'transcriptformat' => FORMAT_PLAIN,
            'gaps' => [$gap],
        ], $cueoverrides)];
    }

    /**
     * Content that must be refused, with the error each one raises.
     *
     * Shared with the channel matrix (content_channel_test), so every write
     * path is tested against exactly the same invalid fixtures.
     *
     * @return array name => [cue list, expected error code]
     */
    public static function invalid_payloads(): array {
        return [
            'negative penalty' => [self::payload(['hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => '',
                'penalty' => -0.1]]]), 'error_invalidpenalty'],
            'penalty above one' => [self::payload(['hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => '',
                'penalty' => 1.5]]]), 'error_invalidpenalty'],
            'non-finite penalty' => [self::payload(['hints' => [['level' => 1, 'hinttype' => 'text', 'hinttext' => '',
                'penalty' => INF]]]), 'error_invalidpenalty'],
            'unknown hint type' => [self::payload(['hints' => [['level' => 1, 'hinttype' => 'script', 'hinttext' => '',
                'penalty' => 0]]]), 'error_invalidhinttype'],
            'hint level zero' => [self::payload(['hints' => [['level' => 0, 'hinttype' => 'text', 'hinttext' => '',
                'penalty' => 0]]]), 'error_invalidhintlevel'],
            'duplicate hint level' => [self::payload(['hints' => [
                ['level' => 1, 'hinttype' => 'text', 'hinttext' => 'a', 'penalty' => 0],
                ['level' => 1, 'hinttype' => 'text', 'hinttext' => 'b', 'penalty' => 0],
            ]]), 'error_duplicatehintlevel'],
            'unknown algorithm' => [self::payload(['gradingalgorithm' => 'levenshtein']), 'error_invalidgradingalgorithm'],
            'invalid regex' => [self::payload(['answers' => [['sortorder' => 0, 'answer' => '(ch', 'isregex' => 1]]]),
                'error_invalidregexpattern'],
            'catastrophic regex' => [self::payload(['answers' => [['sortorder' => 0, 'answer' => '^(a+)+$', 'isregex' => 1]]]),
                'error_regextoocostly'],
            'isregex two' => [self::payload(['answers' => [['sortorder' => 0, 'answer' => 'x', 'isregex' => 2]]]),
                'error_invalidisregex'],
            'negative offset' => [self::payload(['charstart' => -1]), 'error_negativegapoffset'],
            'offset beyond any transcript' => [self::payload(['charstart' => 9999, 'charlength' => 2]), 'error_contentlimit'],
            'negative cue time' => [self::payload([], ['starttime' => -5]), 'error_invalidcuetime'],
            'cue time beyond a day' => [self::payload([], ['endtime' => content_validator::MAX_TIME_MS + 1]),
                'error_invalidcuetime'],
            'empty cue key' => [self::payload([], ['cuekey' => '']), 'error_invalidtext'],
            'overlong gap key' => [self::payload(['gapkey' => str_repeat('k', 41)]), 'error_contentlimit'],
            'invalid utf-8 transcript' => [self::payload([], ['transcript' => "Le ch\xC3\x28t"]), 'error_invalidtext'],
            'javascript link' => [self::payload(['linkurl' => 'javascript:alert(1)']), 'error_invalidlinkurl'],
            'negative maxlength' => [self::payload(['maxlength' => -1]), 'error_invalidmaxlength'],
        ];
    }
}
