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

use mod_elang\local\migration\v1_decommissioner;
use mod_elang\local\migration\v1_lifecycle;
use mod_elang\local\migration\v1_manifest;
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
     * The V2 data, which retiring must not touch: per table, primary key =>
     * SHA-256 of every field value (the elang row without the legacy options
     * column). Compared before and after, this proves that no row changed,
     * vanished or appeared — not merely that the counts agree.
     *
     * @return array<string, array<int, string>>
     */
    public static function v2_snapshot(): array {
        global $DB;

        $snapshot = [];
        foreach (
            ['elang', 'elang_version', 'elang_cue', 'elang_gap', 'elang_gapanswer', 'elang_gaphint',
                'elang_attempt', 'elang_response', 'grade_grades', 'course_modules_completion'] as $table
        ) {
            $rows = $DB->get_records($table, null, 'id ASC');
            foreach ($rows as $id => $row) {
                unset($row->options);
                if ($table === 'grade_grades') {
                    // Core touches timemodified of grades it re-reads; values count.
                    unset($row->timemodified);
                }
                $snapshot[$table][(int) $id] = hash('sha256', json_encode((array) $row));
            }
        }

        return $snapshot;
    }

    /**
     * A real activity of V1 origin with content and a learner, migrated,
     * graded, completed, verified and signed off — what a site has before it
     * retires the legacy data.
     *
     * @param \testing_data_generator $generator The test's data generator
     * @return array{0: \stdClass, 1: \stdClass, 2: \stdClass} [course, learner, activity]
     */
    public static function migrated_activity_with_learner(\testing_data_generator $generator): array {
        global $CFG, $DB;

        require_once($CFG->libdir . '/completionlib.php');
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        $course = $generator->create_course(['enablecompletion' => 1]);
        $student = $generator->create_and_enrol($course, 'student');
        $elang = $generator->create_module('elang', [
            'course' => $course->id,
            'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionfinishattempt' => 1,
        ]);
        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity((int) $elang->id, (int) $course->id, (int) $student->id);
        (new v1_migrator())->migrate_activity((int) $elang->id);
        // The learner's migrated, finished attempt in the gradebook and in
        // completion, as the site's regrade and completion run leave them.
        elang_update_grades($DB->get_record('elang', ['id' => $elang->id]), (int) $student->id);
        $cm = get_coursemodule_from_instance('elang', $elang->id);
        (new \completion_info($course))->update_state($cm, COMPLETION_UNKNOWN, (int) $student->id);
        $review = v1_signoff::record_verification((int) $elang->id);
        v1_signoff::approve((int) $elang->id, 2, $review->digest, count($review->discrepancies));

        return [$course, $student, $elang];
    }

    /**
     * Run core's plugin upgrade from the given installed version of
     * mod_elang, as admin/cli/upgrade.php does: upgrade_plugins() runs
     * xmldb_elang_upgrade() and sets the savepoints.
     *
     * @param int $from The installed version to upgrade from
     * @return string What the upgrade printed
     */
    public static function core_upgrade(int $from): string {
        global $CFG;

        require_once($CFG->libdir . '/upgradelib.php');
        set_config('version', $from, 'mod_elang');
        $noop = function (): void {
        };
        ob_start();
        try {
            upgrade_plugins('mod', $noop, $noop, false);
        } finally {
            // As admin/cli/upgrade.php does at its end, also after a failure
            // that a rerun picks up.
            upgrade_finished();
            $output = (string) ob_get_clean();
        }

        return $output;
    }

    /**
     * SHA-256 over the decision about every V1 activity as manifest format 1
     * (up to 2026120804) recorded it: id, state, migrated version id and
     * the digest it was signed off against. The plugin no longer computes
     * it (format 1 is never carried over, #37 AK3); tests use it to set up
     * an approval exactly as 2026120804 stored it.
     *
     * @return string
     */
    public static function format1_activities_digest(): string {
        global $DB;

        $fields = 'id, v1state, v1versionid, v1approveddigest';
        $rows = $DB->get_records_select('elang', 'v1state IS NOT NULL', [], 'id ASC', $fields);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [(int) $row->id, (string) $row->v1state, (int) $row->v1versionid, (string) $row->v1approveddigest];
        }

        return hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
    }

    /**
     * Turn the recorded approval into one 2026120804 recorded: no format,
     * activities as format 1 hashed them.
     *
     * @return \stdClass The stored approval
     */
    public static function as_format1_approval(): \stdClass {
        $approval = v1_decommissioner::approval();
        unset($approval->format);
        $approval->manifest->activities = self::format1_activities_digest();
        // A format-1 decision digest is the SHA-256 of its own manifest.
        $approval->digest = hash('sha256', json_encode($approval->manifest, JSON_THROW_ON_ERROR));
        set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode($approval, JSON_THROW_ON_ERROR), 'mod_elang');

        return $approval;
    }

    /**
     * A format-1 approval of a removal under way as 2026121700 left it after
     * carrying it over: the activities rewritten to the current manifest and
     * the format set to 2, the decision digest of format 1 kept
     * (v1_decommissioner::adopt_format1_approval() at f410bd3).
     *
     * @return \stdClass The stored approval
     */
    public static function as_rewritten_by_2026121700(): \stdClass {
        $approval = self::as_format1_approval();
        $approval->manifest->activities = v1_manifest::activities_digest();
        $approval->format = v1_manifest::FORMAT;
        set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode($approval, JSON_THROW_ON_ERROR), 'mod_elang');

        return $approval;
    }
}
