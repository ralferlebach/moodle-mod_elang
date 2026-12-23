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

namespace mod_elang\local\migration;

/**
 * Detects a version 1 (mod_elang 1.x) install alongside V2, and produces the
 * read-only "Trockenlauf" (dry run) report
 * 2 calls for — before any migration step is allowed to write anything.
 *
 * V1 and V2 share the same `elang` table — a V1 activity's row already
 * exists before any V2 schema step runs (Moodle requires exactly one
 * activity instance row per course module) and simply gains new columns
 * over time. Since 2026072407
 * that includes a nullable `options` column purely so V1's JSON blob
 * survives from schema upgrade to data migration; the table's mere
 * existence is still never a usable signal on its own (every elang row has
 * one). Whether an activity is pending is its recorded state
 * (v1_lifecycle, elang.v1state), set by the upgrade from the options blob
 * and the legacy rows and changed only by the migration itself. `elang_cues` (plural, V1-only, distinct from V2's singular
 * `elang_cue`) is the signal for whether V1 legacy content exists at all —. 1 ("Grundsatz: Die Migration wird an der
 * Existenz der Legacy-Tabellen festgemacht, nicht an Versionsnummern").
 *
 * This class only reads. It does not migrate anything, does not create the
 * progress-tracking schema a resumable migration task will need, and does
 * not decide how elang_check/elang_help's aggregate counts should be
 * reported — those remain open per
 * deliberately out of scope here.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_detector {
    /**
     * How many pending activities a single dry-run report describes.
     *
     * The report is an admin preview, not an inventory: it reads several rows
     * per activity, so it takes a bounded block rather than the whole backlog of
     * a large site. Callers that need more can raise the limit deliberately.
     */
    public const DRY_RUN_LIMIT = 100;

    /**
     * Whether V1 legacy tables are present on this site at all.
     *
     * @return bool True when the condition holds, false otherwise.
     */
    public static function v1_tables_present(): bool {
        // Any of the four, each detected on its own: after a partly completed
        // decommissioning elang_cues may be gone while another table is left.
        $inventory = v1_lifecycle::legacy_inventory();
        unset($inventory['elang.options']);

        return in_array(true, $inventory, true);
    }

    /**
     * The elang.id of every V1 activity waiting to be migrated: state
     * "pending" in v1_lifecycle, which the upgrade gives every V1 row with
     * legacy content and no migrated version, and which the migration
     * changes in the same transaction as it publishes.
     *
     * @param int $limit The maximum number of ids to return, or 0 for all
     * @param int $afterid Only ids above this one (a cursor through the pending set), 0 for all
     * @return int[] Sorted, unique elang ids
     */
    public static function pending_activity_ids(int $limit = 0, int $afterid = 0): array {
        // The pending set is the recorded state (v1_lifecycle), the same one
        // the sign-off lists, the status and the decommission blockers read.
        // $afterid lets a run walk the set as a cursor, so an activity that
        // fails validation is passed over rather than retried in every block.
        return v1_lifecycle::ids_in_states([v1_lifecycle::STATE_PENDING], $limit, $afterid);
    }

    /**
     * Count the pending V1 activities without materialising their ids.
     *
     * @return int The number of V1 activities not yet migrated to V2
     */
    public static function count_pending_activities(): int {
        return v1_lifecycle::count_in_states([v1_lifecycle::STATE_PENDING]);
    }

    /**
     * Build the dry-run report for a bounded block of pending V1 activities:
     * quantities only, no writes, safe to run repeatedly.
     *
     * The activities, their legacy cues and their learner counts are each read
     * in one batched query, and the number of activities per run is capped, so
     * the cost does not grow with the size of the backlog on a large site.
     *
     * @param int $limit The maximum number of pending activities to describe.
     * @return \stdClass[] One entry per pending activity, each with ->elangid,
     *         ->name, ->cuecount, ->gapcount, ->learnercount,
     *         ->gradingalgorithm ('exact'|'wordrecognized'), ->jarothreshold,
     *         and ->parseerrors (string[], empty when every cue parsed cleanly)
     */
    public static function dry_run_report(int $limit = self::DRY_RUN_LIMIT): array {
        global $DB;

        $report = [];

        // Bounded and batched: the previous shape issued a handful of queries per
        // pending activity and materialised every one of them, which does not
        // survive a large site. Take a bounded block of activities, then read the
        // activities, their cues and their learner counts in one query each.
        $elangids = v1_lifecycle::has_legacy_table('elang_cues') ? self::pending_activity_ids($limit) : [];
        if (empty($elangids)) {
            return $report;
        }

        [$insql, $inparams] = $DB->get_in_or_equal($elangids, SQL_PARAMS_NAMED);

        $elangs = $DB->get_records_select('elang', "id $insql", $inparams);

        $cuesbyactivity = [];
        $cuerecordset = $DB->get_recordset_select('elang_cues', "id_elang $insql", $inparams, 'id_elang ASC, id ASC');
        foreach ($cuerecordset as $cuerecord) {
            $cuesbyactivity[(int) $cuerecord->id_elang][] = $cuerecord;
        }
        $cuerecordset->close();

        $learnercounts = $DB->get_records_sql(
            "SELECT id_elang, COUNT(DISTINCT id_user) AS learners
               FROM {elang_users}
              WHERE id_elang $insql
           GROUP BY id_elang",
            $inparams
        );

        foreach ($elangids as $elangid) {
            $elang = $elangs[$elangid] ?? null;
            if (!$elang || ($elang->options ?? null) === null) {
                // No options blob to read: either a race with something
                // deleting the row between the two queries, or (should not
                // happen given v1_tables_present() and pending_activity_ids()
                // already checked) a V2-only activity that coincidentally
                // shares this id. Fail safe by skipping, not guessing.
                continue;
            }

            $options = json_decode((string) ($elang->options ?? ''), true) ?? [];
            [$gradingalgorithm, $jarothreshold] = v1_options_mapper::map_grading_algorithm($options);

            $cuerecords = $cuesbyactivity[$elangid] ?? [];
            $gapcount = 0;
            $parseerrors = [];

            foreach ($cuerecords as $cuerecord) {
                try {
                    $parsed = v1_cue_parser::parse($cuerecord->json);
                    $gapcount += count($parsed->gaps);
                } catch (\Throwable $e) {
                    $parseerrors[] = get_string('migratev1_parseerror', 'mod_elang', (object) [
                        'cueid' => $cuerecord->id,
                        'number' => $cuerecord->number,
                        'message' => $e->getMessage(),
                    ]);
                }
            }

            $report[] = (object) [
                'elangid' => $elangid,
                'name' => (string) $elang->name,
                'cuecount' => count($cuerecords),
                'gapcount' => $gapcount,
                'learnercount' => (int) ($learnercounts[$elangid]->learners ?? 0),
                'gradingalgorithm' => $gradingalgorithm,
                'jarothreshold' => $jarothreshold,
                'parseerrors' => $parseerrors,
            ];
        }

        return $report;
    }
}
