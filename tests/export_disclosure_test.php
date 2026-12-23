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

use mod_elang\local\domain\attempt_manager;
use mod_elang\local\export\docx_writer;
use mod_elang\local\export\odt_writer;
use mod_elang\local\export\transcript_exporter;
use mod_elang\local\report\attempt_report;
use mod_elang\local\report\report_scope;

/**
 * What leaves the plugin as a file or a rendered page, read back byte for byte (#47 AK2, AK4, DoD2).
 *
 * The fixtures are harmless and synthetic: a script tag that only calls
 * alert(), spreadsheet formulas that point at example.invalid, and a solution
 * word that occurs nowhere else. Each test builds the real artefact — the
 * worksheet writers transcript.php streams, the core Dataformat writers
 * report.php streams through, the templates the report renders — and looks
 * for the fixture in the bytes, not in an intermediate array.
 *
 * Spreadsheet formulas are neutralised by core (\core\dataformat::
 * escape_spreadsheet_formula(), applied by the CSV, Excel and ODS writers);
 * these tests pin that the plugin's export goes through exactly those
 * writers, so a change to either side shows up here. Core's HTML and PDF
 * writers, on the other hand, print each cell as given: the plugin escapes
 * them (attempt_report::export_formatter(), the callback report.php passes),
 * which the HTML row below caught missing.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\export\transcript_exporter
 * @covers     \mod_elang\local\export\docx_writer
 * @covers     \mod_elang\local\export\odt_writer
 * @covers     \mod_elang\local\report\attempt_report
 * @covers     \mod_elang\output\attempt_detail
 * @covers     \mod_elang\output\report_overview
 */
final class export_disclosure_test extends \advanced_testcase {
    /** @var string The gap's solution, a word found nowhere else in the fixture. */
    private const SOLUTION = 'zyxsecret';

    /** @var string A script that would only show a dialogue if it ever ran. */
    private const SCRIPT = '<script>alert(1)</script>';

    /** @var string[] Learner first names that a spreadsheet would read as formulas. */
    private const FORMULAS = [
        '=HYPERLINK("http://example.invalid","x")',
        '+1+1',
        '-2+3',
        '@SUM(1)',
    ];

    /** @var string A learner the exporting teacher may not see (another group). */
    private const HIDDEN = 'Hiddenqvperson';

    /**
     * A published version whose transcript carries the fixtures around one gap.
     *
     * @return array [elang, version, gap, context, course]
     */
    private function exercise(): array {
        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'name' => 'Export ' . self::SCRIPT]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cue = $generator->create_cue([
            'versionid' => $version->id,
            'transcript' => 'Le ' . self::SOLUTION . ' dort ' . self::FORMULAS[0] . ' ' . self::SCRIPT,
        ]);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => self::SOLUTION, 'charstart' => 3]);
        $context = \context_module::instance((int) $elang->cmid);

        return [$elang, $version, $gap, $context, $course];
    }

    /**
     * The worksheet formats transcript.php streams, built by the same writers.
     *
     * @return array Format => [format]
     */
    public static function worksheet_format_provider(): array {
        return ['txt' => ['txt'], 'docx' => ['docx'], 'odt' => ['odt']];
    }

    /**
     * Build one transcript export exactly as transcript.php does and return the
     * text a reader would see: the plain text, or the XML part of the document.
     *
     * @param string $format txt, docx or odt
     * @param int $versionid The version
     * @param string $title The activity name
     * @param bool $masked Worksheet (true) or solution (false)
     * @return string The readable bytes
     */
    private function transcript_bytes(string $format, int $versionid, string $title, bool $masked): string {
        $exporter = new transcript_exporter();
        if ($format === 'txt') {
            return $exporter->plain_text($versionid, $masked);
        }
        $writer = $format === 'docx' ? new docx_writer() : new odt_writer();
        $bytes = $writer->build(format_string($title), $exporter->paragraphs($versionid, $masked));

        $path = make_request_directory() . '/export.' . $format;
        file_put_contents($path, $bytes);
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path) === true, "$format is not a zip archive");
        $part = $zip->getFromName($format === 'docx' ? 'word/document.xml' : 'content.xml');
        $zip->close();
        $this->assertNotFalse($part);

        return $part;
    }

    /**
     * The worksheet never carries the solution in any format, the solution
     * export does, and markup in the transcript arrives as text, not as markup.
     *
     * @dataProvider worksheet_format_provider
     * @param string $format The export format
     * @return void
     */
    public function test_worksheet_bytes_never_carry_the_solution(string $format): void {
        $this->resetAfterTest();
        [$elang, $version] = $this->exercise();

        $worksheet = $this->transcript_bytes($format, (int) $version->id, $elang->name, true);
        $solution = $this->transcript_bytes($format, (int) $version->id, $elang->name, false);

        $this->assertStringNotContainsString(self::SOLUTION, $worksheet);
        $this->assertStringContainsString(self::SOLUTION, $solution);
        if ($format !== 'txt') {
            // Inside a document the fixture is character data, never an element.
            foreach ([$worksheet, $solution] as $xml) {
                $this->assertStringNotContainsString('<script>', $xml);
                $this->assertStringContainsString('&lt;script&gt;', $xml);
            }
        }
    }

    /**
     * The report export formats offered on the report page.
     *
     * @return array Format => [dataformat]
     */
    public static function report_format_provider(): array {
        return [
            'csv' => ['csv'],
            'excel' => ['excel'],
            'ods' => ['ods'],
            'json' => ['json'],
            'html' => ['html'],
        ];
    }

    /**
     * Learners with harmful-looking names, two groups, a separate-groups
     * teacher of the first one, and one finished attempt each.
     *
     * @return array [elang, context, teacher, learners by first name]
     */
    private function report_fixture(): array {
        global $DB;

        [$elang, $version, $gap, $context, $course] = $this->exercise();
        $gen = $this->getDataGenerator();
        $visible = $gen->create_group(['courseid' => $course->id]);
        $hidden = $gen->create_group(['courseid' => $course->id]);
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $elang->cmid]);
        rebuild_course_cache($course->id, true);

        $teacher = $gen->create_and_enrol($course, 'teacher');
        $gen->create_group_member(['groupid' => $visible->id, 'userid' => $teacher->id]);

        $manager = attempt_manager::create();
        $learners = [];
        foreach (array_merge(self::FORMULAS, [self::SCRIPT, self::HIDDEN]) as $name) {
            $learner = $gen->create_and_enrol($course, 'student', ['firstname' => 'Placeholder', 'lastname' => 'Learner']);
            // Stored as is, the way an external user source can deliver it:
            // creating the account through the API would clean the markup away.
            $DB->set_field('user', 'firstname', $name, ['id' => $learner->id]);
            $learner->firstname = $name;
            $group = $name === self::HIDDEN ? $hidden : $visible;
            $gen->create_group_member(['groupid' => $group->id, 'userid' => $learner->id]);
            $attempt = $manager->start_attempt((int) $elang->id, (int) $learner->id, (int) $version->id);
            $manager->submit_response((int) $attempt->id, (int) $gap->id, self::SCRIPT);
            $manager->finish_attempt((int) $attempt->id);
            $learners[$name] = $learner;
        }

        return [$elang, $context, $teacher, $learners];
    }

    /**
     * Read a written export back from its bytes.
     *
     * @param string $format The dataformat
     * @param string $path The written file
     * @return array [the readable bytes, the cell values (spreadsheet formats only)]
     */
    private function readable(string $format, string $path): array {
        if ($format === 'csv') {
            $bytes = file_get_contents($path);
            $cells = [];
            $handle = fopen($path, 'r');
            while (($row = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                $cells = array_merge($cells, $row);
            }
            fclose($handle);
            return [$bytes, $cells];
        }
        if ($format === 'excel' || $format === 'ods') {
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
            $cells = array_map(
                static fn(string $text): string => html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8'),
                $matches[1]
            );
            return [implode("\n", $cells), $cells];
        }
        return [file_get_contents($path), []];
    }

    /**
     * The attempt export, written by the real core Dataformat writer, shows the
     * separate-groups teacher only their own group, hands no spreadsheet a
     * formula to evaluate, and hands no browser markup to run.
     *
     * @dataProvider report_format_provider
     * @param string $format The dataformat
     * @return void
     */
    public function test_report_export_bytes(string $format): void {
        $this->resetAfterTest();
        [$elang, $context, $teacher] = $this->report_fixture();
        $this->setUser($teacher);

        $cm = get_coursemodule_from_instance('elang', $elang->id);
        $scope = report_scope::for_activity($cm, $context);
        $this->assertFalse($scope->is_none());

        $report = new attempt_report();
        $path = \core\dataformat::write_data(
            'attempts',
            $format,
            $report->export_columns(),
            $report->export_rows((int) $elang->id, $scope),
            attempt_report::export_formatter()
        );
        [$bytes, $cells] = $this->readable($format, $path);

        $this->assertStringNotContainsString(self::HIDDEN, $bytes, 'a learner outside the teacher\'s groups was exported');
        $this->assertStringNotContainsString(self::SOLUTION, $bytes);

        if (in_array($format, ['csv', 'excel', 'ods'], true)) {
            foreach (self::FORMULAS as $formula) {
                $this->assertContains("'" . $formula . ' Learner', $cells, "$formula did not reach the sheet as text");
            }
            foreach ($cells as $cell) {
                $this->assertDoesNotMatchRegularExpression('~^\s*[=+@-]~', $cell, "a cell starts a formula: $cell");
            }
        }
        if ($format === 'html') {
            $this->assertStringNotContainsString(self::SCRIPT, $bytes);
            $this->assertStringContainsString('&lt;script&gt;', $bytes);
        }
        if ($format === 'json') {
            $sheets = json_decode($bytes, true);
            $this->assertIsArray($sheets);
            // One sheet of rows: the visible learners, nobody else.
            $rows = isset($sheets[0][0]) && is_array($sheets[0][0]) ? $sheets[0] : $sheets;
            $this->assertCount(count(self::FORMULAS) + 1, $rows);
        }
    }

    /**
     * The PDF export: core's PDF writer embeds font subsets, so the names
     * cannot be read back from its bytes. What the real writer is handed is
     * recorded instead, through the very callback report.php passes: the
     * separate-groups teacher's own group only, every text escaped (the
     * writer renders HTML), and the result is a PDF document.
     *
     * @return void
     */
    public function test_report_pdf_export_is_written_from_scoped_escaped_rows(): void {
        $this->resetAfterTest();
        [$elang, $context, $teacher] = $this->report_fixture();
        $this->setUser($teacher);

        $cm = get_coursemodule_from_instance('elang', $elang->id);
        $scope = report_scope::for_activity($cm, $context);
        $report = new attempt_report();
        $formatter = attempt_report::export_formatter();
        $written = [];
        $recording = static function (array $row, bool $supportshtml) use ($formatter, &$written): array {
            $written[] = $formatter($row, $supportshtml);
            return end($written);
        };
        $path = \core\dataformat::write_data(
            'attempts',
            'pdf',
            $report->export_columns(),
            $report->export_rows((int) $elang->id, $scope),
            $recording
        );

        $this->assertStringStartsWith('%PDF-', file_get_contents($path));
        $this->assertCount(count(self::FORMULAS) + 1, $written);
        $cells = json_encode($written);
        $this->assertStringNotContainsString(self::HIDDEN, $cells);
        $this->assertStringNotContainsString(self::SOLUTION, $cells);
        $this->assertStringNotContainsString(self::SCRIPT, $cells);
        $this->assertStringContainsString(trim(json_encode(s(self::SCRIPT)), '"'), $cells);
    }

    /**
     * The report overview and the attempt detail render a learner's name and
     * typed answer as text: the script fixture appears escaped, never as an
     * element.
     *
     * @return void
     */
    public function test_rendered_report_escapes_learner_input(): void {
        global $PAGE, $DB;

        $this->resetAfterTest();
        [$elang, $context, $teacher, $learners] = $this->report_fixture();
        $this->setUser($teacher);
        $PAGE->set_url('/mod/elang/report.php', ['id' => $elang->cmid]);
        $PAGE->set_context($context);
        $renderer = $PAGE->get_renderer('core');

        $cm = get_coursemodule_from_instance('elang', $elang->id);
        $scope = report_scope::for_activity($cm, $context);
        $report = new attempt_report();
        $overview = new \mod_elang\output\report_overview(
            new \moodle_url('/mod/elang/report.php', ['id' => $elang->cmid]),
            $report->list_for_activity((int) $elang->id, $scope, 0, 50),
            $report->aggregate_for_activity((int) $elang->id, $scope),
            '',
            'DESC',
            false,
            true,
            false
        );
        $html = $renderer->render_from_template('mod_elang/report_overview', $overview->export_for_template($renderer));

        $attemptid = (int) $DB->get_field('elang_attempt', 'id', ['userid' => $learners[self::SCRIPT]->id]);
        $detail = $report->detail($attemptid);
        $html .= $renderer->render_from_template('mod_elang/attempt_detail', (new \mod_elang\output\attempt_detail(
            $detail['attempt'],
            $detail['gaps'],
            fullname($learners[self::SCRIPT]),
            (int) $elang->cmid
        ))->export_for_template($renderer));

        $this->assertStringNotContainsString(self::SCRIPT, $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringNotContainsString(self::HIDDEN, $html);
    }

    /**
     * report.php streams the export with the same escaping callback the bytes
     * test uses, so the test speaks for the page.
     *
     * @return void
     */
    public function test_the_report_page_streams_through_the_formatter(): void {
        global $CFG;

        $page = file_get_contents($CFG->dirroot . '/mod/elang/report.php');
        $call = substr($page, strpos($page, '\\core\\dataformat::download_data('));
        $call = substr($call, 0, strpos($call, ');'));
        $this->assertStringContainsString('attempt_report::export_formatter()', $call);
    }
}
