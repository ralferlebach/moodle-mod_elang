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
 * Every production PHP file is inside the coverage scope.
 *
 * tests/coverage.php lists folders and files explicitly. A new entry-point
 * page or a new top-level folder that nobody adds there would silently drop
 * out of the coverage figure — the figure would rise by leaving code out.
 * This fails instead.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang_coverage
 */
final class coverage_scope_test extends \basic_testcase {
    /**
     * Define mod_elang_coverage (tests/coverage.php), which this class covers,
     * before any of its tests runs.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        self::info();
        parent::setUpBeforeClass();
    }

    /** @var string[] Paths that are not production code, relative to the plugin root. */
    private const NOT_PRODUCTION = [
        '~^tests/~',
        '~^lang/~',
        '~^node_modules/~',
        '~^vendor/~',
        '~^coverage/~',
        // Development tooling, excluded from releases (.gitattributes).
        '~^tools/~',
        '~^version\.php$~',
    ];

    /**
     * Every production PHP file is matched by an include folder or file.
     *
     * @return void
     */
    public function test_every_production_file_is_in_scope(): void {
        $root = dirname(__DIR__);
        $info = self::info();
        // The include lists as Moodle hands them to PHPUnit: <directory> and
        // <file> elements relative to the plugin root.
        $folders = [];
        $files = [];
        foreach ($info->get_includelists('') as $element) {
            if (preg_match('~<directory[^>]*>([^<]+)</directory>~', $element, $m)) {
                $folders[] = rtrim($m[1], '/') . '/';
            } else if (preg_match('~<file[^>]*>([^<]+)</file>~', $element, $m)) {
                $files[] = $m[1];
            }
        }
        $this->assertContains('classes/', $folders, 'The include lists could not be read.');

        $included = function (string $relative) use ($folders, $files): bool {
            if (in_array($relative, $files, true)) {
                return true;
            }
            foreach ($folders as $folder) {
                if (strpos($relative, $folder) === 0) {
                    return true;
                }
            }
            return false;
        };

        $missing = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root) + 1);
            foreach (self::NOT_PRODUCTION as $pattern) {
                if (preg_match($pattern, $relative)) {
                    continue 2;
                }
            }
            if (!$included($relative)) {
                $missing[] = $relative;
            }
        }
        sort($missing);

        $this->assertSame([], $missing, "Production PHP outside the coverage scope (add it to tests/coverage.php):\n"
            . implode("\n", $missing));
    }

    /**
     * The gate (tests/coverage/gate.json) and Moodle's scope (tests/coverage.php) exclude the same PHP files.
     *
     * Two lists that drift apart would let the PHPUnit report and the gate
     * measure different denominators, and one of them would then be wrong.
     *
     * @return void
     */
    public function test_gate_and_moodle_scope_exclude_the_same_files(): void {
        $root = dirname(__DIR__);
        $gate = json_decode(file_get_contents($root . '/tests/coverage/gate.json'), true);
        $this->assertIsArray($gate, 'tests/coverage/gate.json is not valid JSON.');

        $gateexcluded = [];
        foreach (self::php_exclusions($gate) as $rule) {
            $this->assertNotEmpty(trim($rule['reason'] ?? ''), "Exclusion {$rule['glob']} has no reason.");
            $gateexcluded[] = $rule['glob'];
        }
        sort($gateexcluded);

        $moodleexcluded = array_merge(self::excludelistfiles(), ['version.php']);
        sort($moodleexcluded);
        $this->assertSame(
            $moodleexcluded,
            $gateexcluded,
            'tests/coverage.php ($excludelistfiles, plus version.php which it never includes) and the php scope '
            . 'exclusions of tests/coverage/gate.json must name the same files.'
        );
    }

    /**
     * Every exclusion marked declarative really holds no logic.
     *
     * An exclusion is only acceptable for code that cannot make a decision.
     * If somebody adds a condition, a loop or a function to such a file, it
     * has become code the tests must reach, and this fails.
     *
     * @return void
     */
    public function test_declarative_exclusions_hold_no_logic(): void {
        $root = dirname(__DIR__);
        $gate = json_decode(file_get_contents($root . '/tests/coverage/gate.json'), true);
        $logic = [T_FUNCTION, T_FN, T_IF, T_ELSE, T_ELSEIF, T_FOR, T_FOREACH, T_WHILE, T_DO, T_SWITCH, T_MATCH,
            T_CLASS, T_TRY, T_COALESCE, T_BOOLEAN_AND, T_LOGICAL_AND, T_LOGICAL_OR, T_INCLUDE, T_INCLUDE_ONCE,
            T_REQUIRE, T_REQUIRE_ONCE, T_EVAL, T_NEW, T_STATIC, T_GLOBAL];
        $checked = 0;
        foreach (self::php_exclusions($gate) as $rule) {
            if (empty($rule['declarative'])) {
                continue;
            }
            $source = file_get_contents($root . '/' . $rule['glob']);
            // The one permitted statement besides assignments: Moodle's guard.
            $source = str_replace("defined('MOODLE_INTERNAL') || die();", '', $source);
            $found = [];
            $assigned = 0;
            foreach (token_get_all($source) as $token) {
                if (is_array($token) && $token[0] === T_VARIABLE) {
                    // Top-level assignments to the variables Moodle reads.
                    $assigned++;
                    continue;
                }
                if (is_array($token) && in_array($token[0], $logic, true)) {
                    $found[] = token_name($token[0]) . ' on line ' . $token[2];
                } else if ($token === '?') {
                    $found[] = 'ternary';
                }
            }
            $this->assertSame([], $found, "{$rule['glob']} is excluded from coverage as declarative but holds logic.");
            $this->assertGreaterThan(0, $assigned, "{$rule['glob']} assigns nothing: not the file the exclusion means.");
            $checked++;
        }
        $this->assertSame(3, $checked, 'version.php, db/access.php and db/services.php are the declarative exclusions.');
    }

    /**
     * Exclusions of the PHP scopes of the gate (php and php_entry).
     *
     * @param array $gate decoded tests/coverage/gate.json
     * @return array[] rules with glob and reason
     */
    private static function php_exclusions(array $gate): array {
        $rules = [];
        foreach (['php', 'php_entry'] as $scope) {
            $rules = array_merge($rules, $gate['scopes'][$scope]['exclude'] ?? []);
        }
        return $rules;
    }

    /**
     * The scope object of tests/coverage.php, loaded once (it declares a class).
     *
     * @return \phpunit_coverage_info
     */
    private static function info(): \phpunit_coverage_info {
        global $CFG;
        static $info = null;
        if ($info === null) {
            // Moodle 5.3 autoloads the class (and warns when the old file is
            // included by hand); 4.5 needs the file.
            if (!class_exists('phpunit_coverage_info')) {
                require_once($CFG->libdir . '/phpunit/classes/coverage_info.php');
            }
            $info = require(dirname(__DIR__) . '/tests/coverage.php');
        }
        return $info;
    }

    /**
     * The files tests/coverage.php excludes, relative to the plugin root.
     *
     * @return string[]
     */
    private static function excludelistfiles(): array {
        $files = [];
        foreach (self::info()->get_excludelists('') as $element) {
            if (preg_match('~<file[^>]*>([^<]+)</file>~', $element, $m)) {
                $files[] = $m[1];
            }
        }
        return $files;
    }
}
