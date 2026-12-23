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

use xmldb_field;
use xmldb_index;
use xmldb_table;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/upgradelib.php');
require_once($CFG->dirroot . '/mod/elang/db/upgrade.php');

/**
 * The upgrade can be resumed and heals what its recorded version claims (#37 AK1/AK2, #49 AK2).
 *
 * An upgrade interrupted after some of its DDL ran is run again by Moodle
 * from the version recorded before it: every step must then find its own
 * work done and skip it without touching data. A site whose recorded version
 * claims columns it does not have is healed by the self-healing step, and a
 * site from the oldest V1 baseline (only V1's own columns) ends with every
 * column a fresh install has.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \xmldb_elang_upgrade
 */
final class upgrade_resume_test extends \advanced_testcase {
    /** The V1 mod_elang version; anything below the first savepoint is "V1". */
    private const V1_VERSION = 2018091012;

    /** The columns of version 1's elang table that stay. */
    private const V1_COLUMNS = ['id', 'course', 'name', 'intro', 'introformat', 'timecreated', 'timemodified'];

    /**
     * The columns of the elang table, sorted.
     *
     * @return string[]
     */
    private static function columns(): array {
        global $DB;
        $DB->reset_caches();
        $columns = array_keys($DB->get_columns('elang', false));
        sort($columns);
        return $columns;
    }

    /**
     * Run the upgrade from a version, as Moodle does after recording it.
     *
     * @param int $from The recorded version
     * @return void
     */
    private function upgrade_from(int $from): void {
        set_config('version', $from, 'mod_elang');
        $this->assertTrue(xmldb_elang_upgrade($from));
    }

    /**
     * Running every step again over a complete schema changes neither the
     * schema nor any activity, and a site already at this version has nothing
     * to do.
     *
     * @return void
     */
    public function test_rerunning_the_upgrade_changes_nothing(): void {
        global $DB, $CFG;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id, 'grade' => 40,
            'attemptlimit' => 3, 'solutionrelease' => 'final', 'solutionavailability' => 'aftersubmission']);
        $columns = self::columns();
        $before = $DB->get_records('elang', null, 'id ASC');

        $this->upgrade_from(self::V1_VERSION);
        $this->assertSame($columns, self::columns());
        $this->assertEquals($before, $DB->get_records('elang', null, 'id ASC'));

        $plugin = new \stdClass();
        require($CFG->dirroot . '/mod/elang/version.php');
        $this->upgrade_from((int) $plugin->version);
        $this->assertSame($columns, self::columns());
        $this->assertSame('3', (string) $DB->get_field('elang', 'attemptlimit', ['id' => $elang->id]));
    }

    /**
     * A site recorded past the grade and completion steps but missing both
     * columns (the incident the self-healing step was written for) gets them
     * back with their defaults; its activities keep their data.
     *
     * @return void
     */
    public function test_columns_the_recorded_version_claims_are_healed(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id, 'name' => 'Kept']);
        $dbman = $DB->get_manager();
        foreach (['grade', 'completionfinishattempt'] as $name) {
            $dbman->drop_field(new xmldb_table('elang'), new xmldb_field($name));
        }

        $this->upgrade_from(2026072307);

        $row = $DB->get_record('elang', ['id' => $elang->id], '*', MUST_EXIST);
        $this->assertSame('Kept', $row->name);
        $this->assertSame('100', (string) $row->grade);
        $this->assertSame('0', (string) $row->completionfinishattempt);
    }

    /**
     * From the oldest V1 baseline — nothing but V1's own columns — the
     * upgrade adds every column a fresh install has.
     *
     * @return void
     */
    public function test_the_oldest_baseline_converges_on_the_installed_columns(): void {
        global $DB;
        $this->resetAfterTest();
        $installed = self::columns();
        $dbman = $DB->get_manager();
        $table = new xmldb_table('elang');
        foreach (['currentversionid', 'v1state'] as $indexed) {
            $index = new xmldb_index($indexed, XMLDB_INDEX_NOTUNIQUE, [$indexed]);
            if ($dbman->index_exists($table, $index)) {
                $dbman->drop_index($table, $index);
            }
        }
        foreach (array_diff($installed, self::V1_COLUMNS) as $name) {
            $dbman->drop_field($table, new xmldb_field($name));
        }
        $this->assertSame(self::V1_COLUMNS, array_values(array_intersect(self::V1_COLUMNS, self::columns())));
        $this->assertCount(count(self::V1_COLUMNS), self::columns());

        $this->upgrade_from(self::V1_VERSION);

        $this->assertSame($installed, self::columns());
        $this->assertTrue($dbman->index_exists($table, new xmldb_index('v1state', XMLDB_INDEX_NOTUNIQUE, ['v1state'])));
    }
}
