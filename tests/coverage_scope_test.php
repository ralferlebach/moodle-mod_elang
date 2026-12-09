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
        global $CFG;
        // Moodle 5.3 autoloads the class (and warns when the old file is
        // included by hand); 4.5 needs the file.
        if (!class_exists('phpunit_coverage_info')) {
            require_once($CFG->libdir . '/phpunit/classes/coverage_info.php');
        }

        $root = dirname(__DIR__);
        $info = require($root . '/tests/coverage.php');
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
}
