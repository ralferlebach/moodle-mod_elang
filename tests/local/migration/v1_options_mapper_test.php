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

namespace mod_elang\local\migration;

/**
 * How V1 activity options decide the grading of every migrated gap (#36, #49 AK2 grading decisions).
 *
 * V1 combined case sensitivity, transliteration and the Jaro distance with
 * OR: any one of them makes comparison lenient. Strict V1 activities become
 * exact gaps with threshold 1.0; lenient ones word-recognised gaps carrying
 * the V1 Jaro distance (1.0 when only case or transliteration made them
 * lenient).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_options_mapper
 */
final class v1_options_mapper_test extends \advanced_testcase {
    /**
     * The decision table.
     *
     * @return array
     */
    public static function options_provider(): array {
        return [
            'no options: V1 defaults are strict' => [[], ['exact', 1.0]],
            'all strict' => [['usecasesensitive' => true, 'usetransliteration' => false, 'jaroDistance' => 1], ['exact', 1.0]],
            'case-insensitive' => [['usecasesensitive' => false], ['wordrecognized', 1.0]],
            'transliteration' => [['usetransliteration' => true], ['wordrecognized', 1.0]],
            'jaro distance below 1' => [['jaroDistance' => '0.85'], ['wordrecognized', 0.85]],
            'jaro distance and case' => [['usecasesensitive' => false, 'jaroDistance' => 0.9], ['wordrecognized', 0.9]],
        ];
    }

    /**
     * Each combination maps as V1 graded it.
     *
     * @dataProvider options_provider
     * @param array $options The decoded V1 options
     * @param array $expected [algorithm, threshold]
     * @return void
     */
    public function test_mapping(array $options, array $expected): void {
        $this->assertSame($expected, v1_options_mapper::map_grading_algorithm($options));
    }
}
