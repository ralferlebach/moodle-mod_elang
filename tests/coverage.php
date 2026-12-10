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

/**
 * Coverage scope for mod_elang: every production PHP file of the plugin.
 *
 * Moodle's default scope is classes/, tests/generator/ and a few well-known
 * lib files. That leaves out the entry-point pages, backup/restore, the
 * database definitions and the command-line scripts — the code Behat and
 * Playwright exercise, and code PHPUnit partly reaches too. A coverage figure
 * over the default scope is a figure over part of the plugin, so the scope is
 * the whole production tree here. Files no test loads are reported as 0 %,
 * which is what makes the denominator honest.
 *
 * Deliberately not in scope: tests/ (including the data generator Moodle
 * would otherwise add: test support, not production code), lang/ (string
 * tables, no logic), version.php (metadata), node_modules and the generated
 * JavaScript bundles, which are not PHP. db/access.php and db/services.php are
 * constant arrays Moodle reads at install and upgrade, before any test or
 * request is measured; they are never "run" in a measured context, and their
 * contents are asserted by tests/external/security_contract_test.php instead.
 * tests/coverage/gate.json, the gate's view of the same scope, carries the
 * same exclusions with their reasons; tests/coverage_scope_test.php checks
 * that both agree and that the excluded files really hold no logic.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Coverage scope of mod_elang.
 *
 * A named class rather than an anonymous one, as moodlecheck requires.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_elang_coverage extends phpunit_coverage_info {
    /** @var array Folders relative to the plugin root to include. */
    protected $includelistfolders = [
        'classes',
        'backup',
        'db',
        'cli',
    ];

    /** @var array Files relative to the plugin root to include. */
    protected $includelistfiles = [
        'lib.php',
        'mod_form.php',
        'settings.php',
        'index.php',
        'view.php',
        'edit.php',
        'media.php',
        'report.php',
        'transcript.php',
        'admin_migrate_v1.php',
    ];

    /** @var array Folders relative to the plugin root to exclude. */
    protected $excludelistfolders = [
        'tests/generator',
    ];

    /** @var array Files relative to the plugin root to exclude. */
    protected $excludelistfiles = [
        'db/access.php',
        'db/services.php',
    ];
}

return new mod_elang_coverage();
