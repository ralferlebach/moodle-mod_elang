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

namespace mod_elang\output;

/**
 * The attempt overview offers only what the viewer holds (#49 AK2, #47 AK1).
 *
 * The delete action appears only with mod/elang:deleteattempts and the export
 * menu only with mod/elang:exportreports; both keep the filters of the page.
 * The figures describe the same set as the rows (an average only over finished
 * attempts, a hint share only when there are attempts), the sort headings
 * toggle, and an unknown state or a missing name never leaves an empty cell.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\output\report_overview
 */
final class report_overview_test extends \advanced_testcase {
    /**
     * One attempt summary as attempt_report returns it.
     *
     * @param mixed[] $overrides Fields to change
     * @return array
     */
    private static function attempt(array $overrides = []): array {
        return $overrides + [
            'attemptid' => 31, 'userid' => 7, 'fullname' => 'Ada Lovelace', 'attemptnumber' => 1, 'state' => 'finished',
            'score' => 0.75, 'totalgaps' => 4, 'answeredgaps' => 3, 'correctgaps' => 2, 'exactgaps' => 1,
            'hintedgaps' => 1, 'timefinish' => 1700000000,
        ];
    }

    /**
     * Export an overview.
     *
     * @param mixed[] $attempts The rows
     * @param mixed[] $aggregate The figures
     * @param bool $candelete Delete capability
     * @param bool $canexport Export capability
     * @param bool $filtered Whether a filter is in force
     * @param string $sort Sort key
     * @param string $direction Sort direction
     * @return array
     */
    private static function export(
        array $attempts,
        array $aggregate,
        bool $candelete,
        bool $canexport,
        bool $filtered,
        string $sort = 'user',
        string $direction = 'ASC'
    ): array {
        global $PAGE;
        $url = new \moodle_url('/mod/elang/report.php', ['id' => 12, 'filterstate' => 'finished']);
        return (new report_overview($url, $attempts, $aggregate, $sort, $direction, $candelete, $canexport, $filtered))
            ->export_for_template($PAGE->get_renderer('core'));
    }

    /**
     * A manager with every right: delete in the menu, four export formats
     * spreadsheet first, all carrying the active filter; figures computed
     * from the aggregate.
     *
     * @return void
     */
    public function test_a_manager_sees_delete_and_export_with_the_filters(): void {
        $this->resetAfterTest();
        $data = self::export(
            [self::attempt()],
            ['total' => 4, 'finished' => 2, 'averagescore' => 0.625, 'hinted' => 1],
            true,
            true,
            true
        );

        $this->assertTrue($data['hasexport']);
        $this->assertSame(['XLSX', 'CSV', 'ODS', 'JSON'], array_column($data['exportformats'], 'label'));
        foreach ($data['exportformats'] as $format) {
            $this->assertStringContainsString('filterstate=finished', $format['url']);
        }
        $row = $data['rows'][0];
        $this->assertStringContainsString('action=delete', $row['actions']);
        $this->assertStringContainsString('attemptid=31', $row['actions']);
        $this->assertSame('Ada Lovelace', $row['fullname']);
        $this->assertSame(75.0, (float) $row['answeredpercent']);
        $this->assertSame('badge-success bg-success', $row['stateclass']);
        $this->assertNotSame('—', $row['finished']);

        $this->assertSame(['4', '2', format_float(0.625, 2)], array_column(array_slice($data['figures'], 0, 3), 'value'));
        $this->assertSame(
            get_string('report_countpercent', 'mod_elang', (object) ['count' => 1, 'percent' => 25]),
            $data['figures'][3]['value']
        );
        $this->assertTrue($data['filtered']);
    }

    /**
     * A viewer without delete or export rights gets neither: no delete link,
     * no export formats; an attempt without gaps, name, finish time or known
     * state still renders every cell.
     *
     * @return void
     */
    public function test_a_viewer_without_rights_sees_only_view(): void {
        $this->resetAfterTest();
        $odd = self::attempt(['fullname' => '', 'state' => 'abandoned', 'totalgaps' => 0, 'answeredgaps' => 0,
            'timefinish' => 0]);
        $data = self::export([$odd], ['total' => 1, 'finished' => 0, 'averagescore' => 0, 'hinted' => 0], false, false, false);

        $this->assertFalse($data['hasexport']);
        $this->assertSame([], $data['exportformats']);
        $row = $data['rows'][0];
        $this->assertStringNotContainsString('action=delete', $row['actions']);
        $this->assertStringContainsString('attemptid=31', $row['viewurl']);
        $this->assertSame('7', $row['fullname'], 'a learner without a name is shown by id');
        $this->assertSame(0, $row['answeredpercent']);
        $this->assertSame('—', $row['finished']);
        $this->assertSame('badge-secondary bg-secondary', $row['stateclass']);
        $this->assertSame('—', $data['figures'][2]['value'], 'no average without finished attempts');
    }

    /**
     * Without attempts: no rows, the hint share is 0, and the empty message
     * depends on whether a filter is in force.
     *
     * @return void
     */
    public function test_empty_overview_messages(): void {
        $this->resetAfterTest();
        $none = ['total' => 0, 'finished' => 0, 'averagescore' => 0, 'hinted' => 0];

        $unfiltered = self::export([], $none, true, true, false);
        $this->assertFalse($unfiltered['hasrows']);
        $this->assertSame('0', $unfiltered['figures'][3]['value']);
        $this->assertSame(get_string('report_noattempts', 'mod_elang'), $unfiltered['noattempts']);

        $filtered = self::export([], $none, true, true, true);
        $this->assertSame(get_string('report_nomatchingattempts', 'mod_elang'), $filtered['noattempts']);
        $this->assertStringNotContainsString('filterstate', $filtered['reseturl'], 'reset drops the filters');
    }

    /**
     * The active heading reverses on click and announces its direction;
     * another heading starts ascending and announces none.
     *
     * @return void
     */
    public function test_sort_headings_toggle(): void {
        $this->resetAfterTest();
        $none = ['total' => 0, 'finished' => 0, 'averagescore' => 0, 'hinted' => 0];

        $asc = array_column(self::export([], $none, false, false, false, 'score', 'ASC')['headings'], null, 'key');
        $this->assertTrue($asc['score']['active']);
        $this->assertSame('ascending', $asc['score']['ariasort']);
        $this->assertStringContainsString('tdir=DESC', $asc['score']['url']);
        $this->assertSame('none', $asc['user']['ariasort']);
        $this->assertStringContainsString('tdir=ASC', $asc['user']['url']);

        $desc = array_column(self::export([], $none, false, false, false, 'score', 'DESC')['headings'], null, 'key');
        $this->assertSame('descending', $desc['score']['ariasort']);
        $this->assertStringContainsString('tdir=ASC', $desc['score']['url']);
    }
}
