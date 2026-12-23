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

namespace mod_elang;

use mod_elang\local\report\attempt_report;

/**
 * Spreadsheet formula injection in the report export, as the core writers really behave (#47 AK2).
 *
 * report.php hands every row to \core\dataformat::download_data() with
 * attempt_report::export_formatter(). The plugin adds no formula escaping of
 * its own: core's CSV, Excel and ODS writers apply
 * \core\dataformat::escape_spreadsheet_formula() to every text cell. This
 * pins what that does with each leading character a spreadsheet reads as a
 * formula (=, +, -, @), also behind leading whitespace, and that the plugin's
 * formatter leaves the value for those writers untouched, so the core
 * protection is what reaches the file. Numbers stay numbers; Moodle's "-"
 * placeholder for an empty value stays as it is.
 *
 * If a core release stopped escaping one of these, this test fails and the
 * plugin has to escape itself (docs/dev/security-review.md, TB8).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\report\attempt_report::export_formatter
 */
final class export_formula_test extends \advanced_testcase {
    /** @var array Label => [cell text, what a spreadsheet must receive]. */
    private const CELLS = [
        'equals' => ['=HYPERLINK("http://example.invalid","x")', '\'=HYPERLINK("http://example.invalid","x")'],
        'plus' => ['+1+1', "'+1+1"],
        'minus' => ['-2+3', "'-2+3"],
        'at' => ['@SUM(1)', "'@SUM(1)"],
        'space equals' => [' =1+1', "' =1+1"],
        'tab equals' => ["\t=1+1", "'\t=1+1"],
        'dash placeholder' => ['-', '-'],
        'plain' => ['Plain name', 'Plain name'],
    ];

    /**
     * Every spreadsheet writer with every leading formula character.
     *
     * @return array Row name => [dataformat, cell text, expected cell]
     */
    public static function formula_provider(): array {
        $rows = [];
        foreach (['csv', 'excel', 'ods'] as $format) {
            foreach (self::CELLS as $label => [$text, $expected]) {
                $rows["$format $label"] = [$format, $text, $expected];
            }
        }

        return $rows;
    }

    /**
     * The real core writer, given one exported row through the plugin's
     * formatter, writes the cell as text that no spreadsheet evaluates.
     *
     * @dataProvider formula_provider
     * @param string $format The dataformat
     * @param string $text The learner-controlled text
     * @param string $expected The cell as it must be written
     * @return void
     */
    public function test_spreadsheet_cell(string $format, string $text, string $expected): void {
        $this->resetAfterTest();

        $row = ['user' => $text, 'attemptnumber' => 1, 'score' => -1.5];
        $path = \core\dataformat::write_data(
            'formula',
            $format,
            ['user' => 'user', 'attemptnumber' => 'attemptnumber', 'score' => 'score'],
            [$row],
            attempt_report::export_formatter()
        );
        $cells = $this->cells($format, $path);

        $this->assertContains($expected, $cells, "$format wrote " . json_encode($cells));
        $this->assertSame($expected, \core\dataformat::escape_spreadsheet_formula($text));
        // A number is data, never a formula, and keeps its sign.
        $this->assertNotContains("'-1.5", $cells);
    }

    /**
     * The formatter changes nothing for writers that do not render HTML, so
     * the core escaping above is what applies; for the HTML-rendering writers
     * (HTML, PDF) it escapes markup, which is not a formula concern.
     *
     * @return void
     */
    public function test_the_formatter_leaves_spreadsheet_cells_to_core(): void {
        $formatter = attempt_report::export_formatter();
        foreach (self::CELLS as [$text]) {
            $this->assertSame(['user' => $text, 'score' => 1], $formatter(['user' => $text, 'score' => 1], false));
        }
        $html = ['csv' => false, 'excel' => false, 'ods' => false, 'json' => false, 'html' => true, 'pdf' => true];
        foreach ($html as $format => $supportshtml) {
            $this->assertSame($supportshtml, \core\dataformat::get_format_instance($format)->supports_html(), $format);
        }
        $this->assertSame(['user' => '&lt;b&gt;=1+1'], $formatter(['user' => '<b>=1+1'], true));
    }

    /**
     * The cell texts of a written spreadsheet.
     *
     * @param string $format csv, excel or ods
     * @param string $path The written file
     * @return string[]
     */
    private function cells(string $format, string $path): array {
        if ($format === 'csv') {
            $cells = [];
            $handle = fopen($path, 'r');
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $cells = array_merge($cells, $row);
            }
            fclose($handle);
            return $cells;
        }
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path) === true);
        $xml = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('~(sheet\d*\.xml|sharedStrings\.xml|content\.xml)$~', $name)) {
                $xml .= $zip->getFromName($name);
            }
        }
        $zip->close();
        // A cell's text: <t> in OOXML (shared or inline strings), <text:p> in ODF.
        preg_match_all('~<(?:t|text:p)(?:\s[^>]*)?>(.*?)</(?:t|text:p)>~s', $xml, $matches);

        return array_map(
            static fn(string $cell): string => html_entity_decode($cell, ENT_QUOTES | ENT_XML1, 'UTF-8'),
            $matches[1]
        );
    }
}
