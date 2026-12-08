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
 * one), so "pending" is decided from `options` being present and
 * `currentversionid` still being empty on the SAME row, not from a second
 * table. `elang_cues` (plural, V1-only, distinct from V2's singular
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
        global $DB;

        $dbman = $DB->get_manager();

        return $dbman->table_exists(new \xmldb_table('elang_cues'));
    }

    /**
     * The elang.id of every V1 activity that still has legacy content
     * (at least one elang_cues row) and has not yet been migrated.
     *
     * "Not yet migrated" is necessarily approximate at this stage: without
     * the progress-tracking schema a real migration task will introduce,
     * the only signal available is the same elang row's own
     * currentversionid still being empty. That is a reasonable dry-run
     * heuristic, not the authoritative check the actual migration step will
     * need (a resumable task must not silently re-migrate an activity whose
     * publish step succeeded but whose own progress marker was never
     * written, for instance) — see the class docblock.
     *
     * @param int $limit The maximum number of ids to return, or 0 for all
     * @param int $afterid Only ids above this one (a cursor through the pending set), 0 for all
     * @return int[] Sorted, unique elang ids
     */
    public static function pending_activity_ids(int $limit = 0, int $afterid = 0): array {
        global $DB;

        if (!self::v1_tables_present()) {
            return [];
        }

        // Resolve the pending set in a single query: every distinct V1 activity
        // that has cues but whose V2 activity row is missing or has no published
        // current version yet. A false/empty currentversionid means "not yet
        // migrated"; a missing elang row (LEFT JOIN null) is unexpected on a real
        // site but treated as pending rather than fatal. The optional $limit is
        // applied in the database so the scheduled task's block size bounds the
        // work of finding pending activities, not just the work of migrating
        // them. $afterid lets a run walk the pending set as a cursor, so an
        // activity that fails validation is passed over rather than retried in
        // every following block.
        $sql = "SELECT DISTINCT c.id_elang
                  FROM {elang_cues} c
             LEFT JOIN {elang} e ON e.id = c.id_elang
                 WHERE (e.id IS NULL OR e.currentversionid IS NULL OR e.currentversionid = 0)
                   AND c.id_elang > :afterid
              ORDER BY c.id_elang";

        $records = $DB->get_records_sql($sql, ['afterid' => $afterid], 0, $limit > 0 ? $limit : 0);

        return array_map('intval', array_column($records, 'id_elang'));
    }

    /**
     * Count the pending V1 activities without materialising their ids, so a
     * block-processing task can report overall progress ("migrating N of M")
     * without loading the whole pending set into memory.
     *
     * @return int The number of V1 activities not yet migrated to V2
     */
    public static function count_pending_activities(): int {
        global $DB;

        if (!self::v1_tables_present()) {
            return 0;
        }

        $sql = "SELECT COUNT(1) FROM (
                    SELECT DISTINCT c.id_elang
                      FROM {elang_cues} c
                 LEFT JOIN {elang} e ON e.id = c.id_elang
                     WHERE e.id IS NULL OR e.currentversionid IS NULL OR e.currentversionid = 0
                ) pending";

        return (int) $DB->count_records_sql($sql);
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
     * @return object[] One entry per pending activity, each with ->elangid,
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
        $elangids = self::pending_activity_ids($limit);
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
                    $parseerrors[] = "cue id {$cuerecord->id} (number {$cuerecord->number}): " . $e->getMessage();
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
