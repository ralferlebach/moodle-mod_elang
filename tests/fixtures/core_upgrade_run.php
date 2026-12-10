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

/**
 * What the real-upgrade tests of the V1 lifecycle (#36, #37) read around
 * v1_decommission_fixture::core_upgrade(): the installed and the declared
 * version, an upgrade that has to fail, and the schema diff against
 * install.xml.
 *
 * A plain class with static methods, loaded with require_once() from
 * setUpBeforeClass() after v1_decommission_fixture.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class core_upgrade_run {
    /**
     * The installed version of mod_elang, read from the database.
     *
     * @return int
     */
    public static function installed(): int {
        global $DB;

        return (int) $DB->get_field('config_plugins', 'value', ['plugin' => 'mod_elang', 'name' => 'version']);
    }

    /**
     * The version the plugin code declares.
     *
     * @return int
     */
    public static function target(): int {
        global $CFG;

        $plugin = new \stdClass();
        require($CFG->dirroot . '/mod/elang/version.php');

        return (int) $plugin->version;
    }

    /**
     * Schema diff of every table install.xml declares.
     *
     * @return array
     */
    public static function schema_diff(): array {
        global $CFG, $DB;

        $file = new \xmldb_file($CFG->dirroot . '/mod/elang/db/install.xml');
        $file->loadXMLStructure();
        $tables = array_map(fn($t) => $t->getName(), $file->getStructure()->getTables());
        $diff = $DB->get_manager()->check_database_schema($file->getStructure());

        return array_intersect_key($diff, array_flip($tables));
    }

    /**
     * Run core's upgrade (v1_decommission_fixture::core_upgrade()) and
     * expect it to fail.
     *
     * @param \advanced_testcase $test The test, for its assertions
     * @param int $from The installed version to upgrade from
     * @return \Throwable What it failed with
     */
    public static function failing(\advanced_testcase $test, int $from): \Throwable {
        try {
            v1_decommission_fixture::core_upgrade($from);
        } catch (\Throwable $e) {
            return $e;
        }
        $test->fail('the upgrade did not fail');
    }
}
