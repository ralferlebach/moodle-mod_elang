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

use mod_elang\local\migration\v1_lifecycle;
use mod_elang\local\migration\v1_migrator;
use mod_elang\local\migration\v1_signoff;

/**
 * Shared steps of the two V1 decommission test classes
 * (v1_decommissioner_test: approval; v1_decommission_upgrade_test: execution).
 *
 * A plain class with static methods for the reason given in
 * attempt_test_fixture: loaded with require_once() from setUpBeforeClass(),
 * it needs no file-scope statement.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class v1_decommission_fixture {
    /**
     * Put the schema back after a test that removed legacy structures.
     *
     * Retiring the legacy data removes elang.options with a DROP COLUMN
     * statement. On MySQL/MariaDB that DDL auto-commits and is NOT reverted
     * by resetAfterTest(), which resets table data only, never the schema (a
     * real, install.xml-declared table is involved here, not one of the
     * fixture's own legacy tables). Left alone, the column would stay gone
     * for every following test in the whole process — the real (native V2)
     * elang table would then reject any insert naming options with "Unknown
     * column 'options'". On PostgreSQL the same DROP is transactional and
     * never leaks, making this a no-op there. The field is re-added exactly
     * as db/install.xml declares it (nullable text, after jarothreshold) so
     * the schema matches the baseline the next reset validates against.
     *
     * @return void
     */
    public static function restore_schema(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $elangtable = new \xmldb_table('elang');
        $optionsfield = new \xmldb_field('options', XMLDB_TYPE_TEXT, null, null, null, null, null, 'jarothreshold');
        if (!$dbman->field_exists($elangtable, $optionsfield)) {
            $dbman->add_field($elangtable, $optionsfield);
        }
        v1_legacy_schema::drop_tables();
    }

    /**
     * Remove elang.options, as on a site whose legacy data is gone.
     *
     * @return void
     */
    public static function drop_options(): void {
        global $DB;

        $dbman = $DB->get_manager();
        $field = new \xmldb_field('options');
        if ($dbman->field_exists(new \xmldb_table('elang'), $field)) {
            $dbman->drop_field(new \xmldb_table('elang'), $field);
        }
    }

    /**
     * Make the sample activity migrated, verified and approved.
     *
     * @return void
     */
    public static function approve_sample(): void {
        (new v1_migrator())->migrate_activity(1);
        $review = v1_signoff::record_verification(1);
        v1_signoff::approve(1, 2, $review->digest);
    }

    /**
     * Which legacy structures exist.
     *
     * @return string[]
     */
    public static function left(): array {
        return array_keys(array_filter(v1_lifecycle::legacy_inventory()));
    }

    /**
     * The V2 data the migration produced, which retiring must not touch.
     *
     * @return int[]
     */
    public static function v2_counts(): array {
        global $DB;

        return array_map(fn($t) => $DB->count_records($t), ['elang_cue', 'elang_gap', 'elang_attempt', 'elang_response']);
    }
}
