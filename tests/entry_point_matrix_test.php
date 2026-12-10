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

/**
 * Every entry point the code declares has a row in the authorization matrix,
 * and every row names a positive and a negative test that really exists
 * (#47 AK1, AK2, DoD1, DoD-BL2).
 *
 * The entry points are read from the code, not from a list kept beside it:
 * the web services of db/services.php, the scripts at the plugin root and
 * their actions and switches, the file areas of elang_get_file_areas(), the
 * transcript formats of transcript.php, core's standard dataformats offered on
 * report.php, the scheduled tasks of db/tasks.php and the ad-hoc tasks under
 * classes/task, the command-line scripts, and the capabilities of
 * db/access.php. The output kinds of #47 AK2 are a fixed list.
 *
 * docs/dev/authorization-matrix.md, section 7, holds one row per entry point
 * with its tests. A reference is "tests/<file>.php::<method>" (optionally
 * "#<data set>", which must be a key of the method's data provider),
 * "tests/behat/<file>.feature#<scenario>" or
 * "tests/playwright/tests/<file>.spec.ts#<test title>". A reference that does
 * not resolve, a row without a positive or a negative reference, a missing
 * row and a row for an entry point that no longer exists all fail here.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class entry_point_matrix_test extends \advanced_testcase {
    /** @var string[] The output kinds #47 AK2 names, each with its own row. */
    private const OUTPUTS = [
        'output:masked-transcript', 'output:worksheet', 'output:json', 'output:html', 'output:preview',
        'output:a11y-text', 'output:hidden-fields', 'output:error-message', 'output:csv', 'output:xlsx', 'output:ods',
        'output:json-export', 'output:html-export', 'output:pdf-export', 'output:txt', 'output:pdf', 'output:docx',
        'output:odt', 'output:formula', 'output:privacy-export', 'output:backup',
    ];

    /**
     * The plugin root.
     *
     * @return string
     */
    private static function root(): string {
        return dirname(__DIR__);
    }

    /**
     * The entry points the code declares, as row keys.
     *
     * @return string[]
     */
    private function declared_entry_points(): array {
        global $CFG;
        require_once($CFG->dirroot . '/mod/elang/lib.php');

        $root = self::root();
        $functions = [];
        require($root . '/db/services.php');
        $keys = array_merge(array_keys($functions), $this->page_entry_points());

        foreach (array_keys(elang_get_file_areas(null, null, null)) as $area) {
            $keys[] = "pluginfile:$area";
        }
        $tasks = [];
        if (is_readable($root . '/db/tasks.php')) {
            require($root . '/db/tasks.php');
        }
        foreach ($tasks as $task) {
            $keys[] = substr(strrchr('\\' . ltrim($task['classname'], '\\'), '\\'), 1);
        }
        foreach (glob($root . '/classes/task/*.php') as $path) {
            $keys[] = basename($path, '.php');
        }
        foreach (glob($root . '/cli/*.php') as $path) {
            $keys[] = 'cli/' . basename($path);
        }
        $capabilities = [];
        require($root . '/db/access.php');
        $keys = array_merge($keys, array_keys($capabilities), self::OUTPUTS);

        return array_values(array_unique($keys));
    }

    /**
     * The scripts at the plugin root with their actions and switches, the
     * transcript formats and the report dataformats.
     *
     * @return string[]
     */
    private function page_entry_points(): array {
        $root = self::root();
        $keys = [];
        foreach (glob($root . '/*.php') as $path) {
            $page = basename($path);
            $keys[] = $page;
            $source = file_get_contents($path);
            preg_match_all("~\\\$action === '([a-z]+)'~", $source, $actions);
            preg_match_all("~optional_param\\('([a-z]+)', 0, PARAM_BOOL\\)~", $source, $switches);
            $keys = array_merge(
                $keys,
                array_map(static fn($action) => "$page action=$action", $actions[1]),
                array_map(static fn($switch) => "$page $switch=1", $switches[1])
            );
        }
        preg_match_all("~\\\$format === '([a-z]+)'~", file_get_contents($root . '/transcript.php'), $formats);
        $keys = array_merge($keys, array_map(static fn($format) => "transcript.php format=$format", $formats[1]));
        $this->assertStringContainsString('\\core\\dataformat::download_data(', file_get_contents($root . '/report.php'));
        foreach (\core_plugin_manager::standard_plugins_list('dataformat') as $dataformat) {
            $keys[] = "report.php dataformat=$dataformat";
        }

        return $keys;
    }

    /**
     * The rows of section 7 of the matrix document.
     *
     * @return array Key => ['positive' => string[], 'negative' => string[]]
     */
    private function documented_rows(): array {
        $document = self::root() . '/docs/dev/authorization-matrix.md';
        if (!is_readable($document)) {
            $this->markTestSkipped('docs/ is not part of a release archive');
        }
        $text = file_get_contents($document);
        $start = strpos($text, "\n## 7. ");
        $this->assertNotFalse($start, 'authorization-matrix.md has no section 7 (tests per row)');
        $section = substr($text, $start + 1);
        $end = strpos($section, "\n## ");
        $section = $end === false ? $section : substr($section, 0, $end);

        $rows = [];
        foreach (explode("\n", $section) as $line) {
            if (!preg_match(str_replace('T', chr(96), '~^\| T([^T]+)T \|[^|]*\|([^|]*)\|([^|]*)\|~'), $line, $cells)) {
                continue;
            }
            $this->assertArrayNotHasKey($cells[1], $rows, "{$cells[1]} has two rows");
            $refs = static function (string $cell): array {
                preg_match_all(str_replace('T', chr(96), '~T(tests/[^T]+)T~'), $cell, $found);
                return $found[1];
            };
            $rows[$cells[1]] = ['positive' => $refs($cells[2]), 'negative' => $refs($cells[3])];
        }

        return $rows;
    }

    /**
     * Every declared entry point has exactly one row, and every row is an
     * entry point the code still declares.
     *
     * @return void
     */
    public function test_every_entry_point_has_a_row(): void {
        $declared = $this->declared_entry_points();
        $rows = $this->documented_rows();

        $missing = array_diff($declared, array_keys($rows));
        $this->assertSame([], array_values($missing), 'entry points without a row in section 7 of authorization-matrix.md');
        $stale = array_diff(array_keys($rows), $declared);
        $this->assertSame([], array_values($stale), 'rows in section 7 for entry points the code no longer declares');
        // The 14 web services of the matrix, read from the code.
        $this->assertCount(14, preg_grep('~^mod_elang_~', $declared));
    }

    /**
     * Every row names at least one positive and one negative test, and each
     * reference resolves to a test that exists.
     *
     * @return void
     */
    public function test_every_row_names_tests_that_exist(): void {
        $rows = $this->documented_rows();
        $this->assertNotEmpty($rows);
        foreach ($rows as $key => $row) {
            foreach (['positive', 'negative'] as $kind) {
                $this->assertNotEmpty($row[$kind], "$key has no $kind test");
                foreach ($row[$kind] as $reference) {
                    $this->assertTrue($this->resolves($reference), "$key: $kind test $reference does not exist");
                }
            }
        }
    }

    /**
     * Whether a test reference names something that exists.
     *
     * @param string $reference tests/<file>.php::<method>[#<data set>], or a
     *        Behat or Playwright file with #<title>
     * @return bool
     */
    private function resolves(string $reference): bool {
        [$location, $title] = array_pad(explode('#', $reference, 2), 2, null);
        [$file, $method] = array_pad(explode('::', $location, 2), 2, null);
        $path = self::root() . '/' . $file;
        if (!is_readable($path)) {
            return false;
        }
        $source = file_get_contents($path);
        if (substr($file, -8) === '.feature' || substr($file, -8) === '.spec.ts') {
            return $title !== null && $this->names_a_browser_test($source, $title);
        }
        if ($method === null || !preg_match('~public function ' . preg_quote($method, '~') . '\\(~', $source)) {
            return false;
        }

        return $title === null || in_array($title, $this->data_sets($path, $source, $method), true);
    }

    /**
     * Whether a Behat feature has the scenario, or a Playwright spec the test.
     *
     * @param string $source The feature or spec
     * @param string $title The scenario or test title
     * @return bool
     */
    private function names_a_browser_test(string $source, string $title): bool {
        $scenario = '~^\\s*Scenario(?: Outline)?: ' . preg_quote($title, '~') . '\\s*$~m';
        // A Playwright title, quoted or as a template literal.
        return preg_match($scenario, $source) === 1
            || strpos($source, "test('" . $title . "'") !== false
            || strpos($source, 'test(' . chr(96) . $title . chr(96)) !== false;
    }

    /**
     * The data set names a test method's data provider yields.
     *
     * @param string $path The test file
     * @param string $source Its source
     * @param string $method The test method
     * @return string[]
     */
    private function data_sets(string $path, string $source, string $method): array {
        $pattern = '~@dataProvider\s+(\w+)(?:(?!\*/).)*\*/\s*public function ' . preg_quote($method, '~') . '\(~s';
        if (!preg_match($pattern, $source, $provider)) {
            return [];
        }
        preg_match('~^namespace\s+([^;]+);~m', $source, $namespace);
        preg_match('~^(?:final\s+)?class\s+(\w+)~m', $source, $class);
        $classname = (isset($namespace[1]) ? $namespace[1] . '\\' : '') . $class[1];
        if (!class_exists($classname, false)) {
            require_once($path);
        }

        return array_map('strval', array_keys($classname::{$provider[1]}()));
    }
}
