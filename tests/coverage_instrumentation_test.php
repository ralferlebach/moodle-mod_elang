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
 * The PHP branch instrumentation counts exactly the outcomes it claims to (#49 AK1, AK2).
 *
 * tests/coverage/branches.php instruments tests/fixtures/coverage/branchplugin
 * as if it were a plugin. A child process (with the instrumentation's
 * auto_prepend_file, like the measurement runs) calls the fixture methods
 * with chosen inputs; the report must hold exactly the outcome counts worked
 * out by hand for if, ||, && (short-circuit per operand), ??, ?:, nested
 * ternaries, match arms, an early return, switch cases and catch. The same
 * driver without instrumentation must return the same values, so the probes
 * do not change a decision. A file nothing includes must appear with every
 * outcome at 0 (it lowers the figure instead of leaving the denominator).
 * Exclusions are only individual entries of tests/coverage/branch_exclusions.json;
 * stale, incomplete or contradicted entries stop the report, and the real
 * list must match the current code.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class coverage_instrumentation_test extends \advanced_testcase {
    /** @var string Expected report of the fixture plugin for the driver's calls. */
    private const EXPECTED = <<<'LCOV'
        TN:
        SF:classes/decisions.php
        BRDA:41,0,0,2
        BRDA:41,0,1,1
        BRDA:52,1,0,2
        BRDA:52,1,1,1
        BRDA:52,2,0,2
        BRDA:52,2,1,1
        BRDA:67,3,0,2
        BRDA:67,3,1,1
        BRDA:67,4,0,2
        BRDA:67,4,1,1
        BRDA:77,5,0,2
        BRDA:77,5,1,1
        BRDA:88,6,0,1
        BRDA:88,6,1,2
        BRDA:89,7,0,1
        BRDA:89,7,1,2
        BRDA:89,8,0,1
        BRDA:89,8,1,1
        BRDA:100,9,0,1
        BRDA:101,10,0,1
        BRDA:102,11,0,0
        BRDA:113,12,0,1
        BRDA:113,12,1,1
        BRDA:132,13,0,1
        BRDA:134,14,0,2
        BRDA:136,15,0,1
        BRDA:139,16,0,1
        BRF:27
        BRH:26
        end_of_record
        TN:
        SF:classes/unloaded.php
        BRDA:37,0,0,0
        BRDA:37,0,1,0
        BRDA:37,1,0,0
        BRDA:37,1,1,0
        BRF:4
        BRH:0
        end_of_record

        LCOV;

    /** @var string Calls of the driver; the counts above follow from them. */
    private const CALLS = <<<'PHP'
        $r = [];
        $r[] = d::both(true, true);
        $r[] = d::both(true, false);
        $r[] = d::both(false, true);
        $r[] = d::either(true, false);
        $r[] = d::either(false, true);
        $r[] = d::either(false, false);
        $r[] = d::chain(true, true, false);
        $r[] = d::chain(false, true, false);
        $r[] = d::chain(true, false, true);
        $r[] = d::fallback(5);
        $r[] = d::fallback(null);
        $r[] = d::fallback(7);
        $r[] = d::sign(1, 'x');
        $r[] = d::sign(-1, '');
        $r[] = d::sign(0, '');
        $r[] = d::size(1);
        $r[] = d::size(3);
        $r[] = d::total([]);
        $r[] = d::total([1, 2]);
        $r[] = d::handle('fail');
        $r[] = d::handle('ok');
        $r[] = d::handle('ok');
        $r[] = d::handle('zzz');
        echo json_encode($r);
        PHP;

    /** @var string Return values of the calls, worked out from the original code. */
    private const RESULTS = '[true,false,false,"yes","yes","no",true,false,true,5,-1,7,"x positive","value negative",'
        . '"value zero","one","few",0,3,"caught","done","done","other"]';

    /** @var string Working directory of the test. */
    private $dir;

    /**
     * Instrument the fixture plugin and run the driver once with the probes.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        if (!is_readable(self::tool()) || !is_dir(self::fixture())) {
            // Development tooling, not part of a release archive (.gitattributes).
            $this->markTestSkipped('tests/coverage/ is not part of this installation.');
        }
        $this->dir = make_request_directory();
        $this->run_php([self::tool(), 'instrument', self::moodle_root(), self::fixture(), $this->dir . '/instr']);
        $driver = "<?php\nrequire(" . var_export(self::fixture() . '/classes/decisions.php', true) . ");\n"
            . "use mod_elang\\fixtures\\coverage\\decisions as d;\n" . self::CALLS . "\n";
        file_put_contents($this->dir . '/driver.php', $driver);
        mkdir($this->dir . '/hits');
    }

    /**
     * Every outcome is counted as worked out by hand, and the probes change no decision.
     *
     * @return void
     */
    public function test_known_decisions_give_the_expected_outcomes(): void {
        $plain = $this->run_php([$this->dir . '/driver.php']);
        $instrumented = $this->run_driver();
        $this->assertSame(self::RESULTS, $plain);
        $this->assertSame($plain, $instrumented);

        $output = $this->report($this->exclusions([]));
        $this->assertSame(self::EXPECTED, file_get_contents($this->dir . '/out.lcov'));
        $this->assertStringContainsString('26 of 31 branch outcomes taken', $output);
        $this->assertStringContainsString('0 listed outcomes excluded', $output);
    }

    /**
     * The map names kind and condition of each outcome; && and || are decisions of their own.
     *
     * @return void
     */
    public function test_map_names_every_decision(): void {
        $map = json_decode(file_get_contents($this->dir . '/instr/branchmap.json'), true);
        $this->assertSame([2, 52, 'or', 2, '$a || $b'], $map['classes/decisions.php'][2]);
        $this->assertSame([3, 67, 'or', 2, '$a && $b || $c'], $map['classes/decisions.php'][3]);
        $this->assertSame([4, 67, 'and', 2, '$a && $b'], $map['classes/decisions.php'][4]);
        $this->assertSame([11, 102, 'match', 1, 'default'], $map['classes/decisions.php'][11]);
        $this->assertSame([16, 139, 'catch', 1, '\RuntimeException'], $map['classes/decisions.php'][16]);
        // The file nothing loads is instrumented as well.
        $this->assertCount(2, $map['classes/unloaded.php']);
        $this->assertSame(
            [self::fixture() . '/classes/decisions.php', self::fixture() . '/classes/unloaded.php'],
            array_keys(json_decode(file_get_contents($this->dir . '/instr/includemap.json'), true))
        );
    }

    /**
     * A listed outcome leaves the report; nothing else does.
     *
     * @return void
     */
    public function test_listed_outcome_is_the_only_one_excluded(): void {
        $this->run_driver();
        $output = $this->report($this->exclusions([self::entry(102, 'match', 'default', 0)]));
        $lcov = file_get_contents($this->dir . '/out.lcov');
        $this->assertStringNotContainsString('BRDA:102,', $lcov);
        $this->assertSame(substr_count(self::EXPECTED, 'BRDA:') - 1, substr_count($lcov, 'BRDA:'));
        $this->assertStringContainsString("BRF:26\nBRH:26\n", $lcov);
        $this->assertStringContainsString('1 listed outcomes excluded', $output);
    }

    /**
     * Stale, incomplete, duplicate or contradicted entries stop the report.
     *
     * @dataProvider wrong_entries
     * @param array $entries exclusion entries
     * @param string $message expected part of the error
     * @return void
     */
    public function test_wrong_entry_stops_the_report(array $entries, string $message): void {
        $this->run_driver();
        [$status, , $error] = $this->spawn_php([self::tool(), 'report', $this->dir . '/instr/branchmap.json',
            $this->dir . '/hits', $this->dir . '/out.lcov', $this->exclusions($entries)]);
        $this->assertSame(1, $status);
        $this->assertStringContainsString($message, $error);
    }

    /**
     * Cases for test_wrong_entry_stops_the_report().
     *
     * @return array
     */
    public static function wrong_entries(): array {
        $noreason = self::entry(102, 'match', 'default', 0);
        unset($noreason['reason']);
        return [
            'line moved' => [[self::entry(103, 'match', 'default', 0)], 'matches 0 outcomes'],
            'expression changed' => [[self::entry(102, 'match', 'else', 0)], 'matches 0 outcomes'],
            'outcome out of range' => [[self::entry(102, 'match', 'default', 1)], 'matches 0 outcomes'],
            'no reason' => [[$noreason], 'has no reason'],
            'listed twice' => [[self::entry(102, 'match', 'default', 0), self::entry(102, 'match', 'default', 0)],
                'lists an outcome twice'],
            'taken, so not unreachable' => [[self::entry(100, 'match', '1', 0)], 'was taken 1 times'],
        ];
    }

    /**
     * The real exclusion list matches the current code: every entry names exactly one outcome.
     *
     * @return void
     */
    public function test_exclusion_list_matches_the_code(): void {
        $plugin = dirname(__DIR__);
        $this->run_php([self::tool(), 'instrument', self::moodle_root(), $plugin, $this->dir . '/plugin']);
        mkdir($this->dir . '/nohits');
        file_put_contents($this->dir . '/nohits/empty.json', '{}');
        $output = $this->report(
            $plugin . '/tests/coverage/branch_exclusions.json',
            $this->dir . '/plugin/branchmap.json',
            $this->dir . '/nohits'
        );
        $list = json_decode(file_get_contents($plugin . '/tests/coverage/branch_exclusions.json'), true);
        $this->assertStringContainsString(count($list['outcomes']) . ' listed outcomes excluded', $output);
        foreach ($list['outcomes'] as $entry) {
            $this->assertArrayHasKey($entry['category'], $list['categories'], $entry['file'] . ':' . $entry['line']);
        }
    }

    /**
     * Run the driver with the instrumentation, recording into the hits directory.
     *
     * @return string driver output
     */
    private function run_driver(): string {
        return $this->run_php(
            ['-d', 'auto_prepend_file=' . dirname(self::tool()) . '/branch_include.php', $this->dir . '/driver.php'],
            ['ELANG_BRANCH_INCLUDE' => $this->dir . '/instr/includemap.json', 'ELANG_BRANCH_DIR' => $this->dir . '/hits']
        );
    }

    /**
     * Write the fixture's report with the given exclusion list.
     *
     * @param string $exclusions exclusion list file
     * @param string|null $map instrumentation map (default: the fixture's)
     * @param string|null $hits hits directory (default: the driver's)
     * @return string report summary line
     */
    private function report(string $exclusions, ?string $map = null, ?string $hits = null): string {
        return $this->run_php([self::tool(), 'report', $map ?? $this->dir . '/instr/branchmap.json',
            $hits ?? $this->dir . '/hits', $this->dir . '/out.lcov', $exclusions]);
    }

    /**
     * Write an exclusion list.
     *
     * @param array $entries
     * @return string file
     */
    private function exclusions(array $entries): string {
        $file = $this->dir . '/exclusions-' . count($entries) . '-' . random_string(6) . '.json';
        file_put_contents($file, json_encode(['outcomes' => $entries]));
        return $file;
    }

    /**
     * One exclusion entry for the fixture.
     *
     * @param int $line
     * @param string $kind
     * @param string $expression
     * @param int $outcome
     * @return array
     */
    private static function entry(int $line, string $kind, string $expression, int $outcome): array {
        return ['file' => 'classes/decisions.php', 'line' => $line, 'kind' => $kind, 'expression' => $expression,
            'outcome' => $outcome, 'category' => 'fixture', 'reason' => 'Fixture entry.'];
    }

    /**
     * Run PHP in a child process and require exit status 0.
     *
     * @param string[] $args command line arguments
     * @param string[] $env extra environment variables, by name
     * @return string stdout
     */
    private function run_php(array $args, array $env = []): string {
        [$status, $stdout, $stderr] = $this->spawn_php($args, $env);
        $this->assertSame(0, $status, implode(' ', $args) . "\n" . $stdout . $stderr);
        return $stdout;
    }

    /**
     * Run PHP in a child process without the parent's measurement settings.
     *
     * @param string[] $args command line arguments
     * @param string[] $env extra environment variables, by name
     * @return array [exit status, stdout, stderr]
     */
    private function spawn_php(array $args, array $env = []): array {
        $environment = getenv();
        // A measurement run of this suite must not leak into the child.
        unset($environment['ELANG_BRANCH_INCLUDE'], $environment['ELANG_BRANCH_DIR']);
        $process = proc_open(
            array_merge([PHP_BINARY], $args),
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes,
            $this->dir,
            array_merge($environment, $env)
        );
        $this->assertIsResource($process);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return [proc_close($process), $stdout, $stderr];
    }

    /**
     * The instrumentation script.
     *
     * @return string
     */
    private static function tool(): string {
        return dirname(__DIR__) . '/tests/coverage/branches.php';
    }

    /**
     * The fixture plugin.
     *
     * @return string
     */
    private static function fixture(): string {
        return dirname(__DIR__) . '/tests/fixtures/coverage/branchplugin';
    }

    /**
     * The directory with Moodle's Composer vendor folder (dirroot, or its parent from Moodle 5.1).
     *
     * @return string
     */
    private static function moodle_root(): string {
        global $CFG;
        return is_file($CFG->dirroot . '/vendor/autoload.php') ? $CFG->dirroot : dirname($CFG->dirroot);
    }
}
