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
 * The manifest an approval to retire the V1 legacy data is bound to (#37
 * AK3/AK4): one SHA-256 per legacy structure — every row in id order with all
 * its fields, orphans included, or (id, options) of every activity that has
 * options — plus one over the decision about every V1 activity. Compared
 * again under the lifecycle lock right before each DROP.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_manifest {
    /**
     * The manifest of the legacy data as it is now: one SHA-256 per existing
     * structure, and one over the V1 activities' decisions.
     *
     * @return \stdClass structure => digest; absent structures are not listed
     */
    public static function current(): object {
        $manifest = (object) ['activities' => self::activities_digest()];
        foreach (v1_decommissioner::STEPS as $step) {
            $digest = self::structure_digest($step);
            if ($digest !== null) {
                $manifest->{$step} = $digest;
            }
        }

        return $manifest;
    }

    /**
     * Where the current data differs from an approval's manifest.
     *
     * @param \stdClass $approval The approval
     * @param string|null $step Only this structure (plus the activities); null for all not yet dropped
     * @return string[] The structures that differ
     */
    public static function differences(\stdClass $approval, ?string $step = null): array {
        $done = v1_decommissioner::progress();
        $changed = [];
        if (!hash_equals((string) ($approval->manifest->activities ?? ''), self::activities_digest())) {
            $changed[] = 'activities';
        }
        foreach ($step === null ? v1_decommissioner::STEPS : [$step] as $name) {
            if (in_array($name, $done, true)) {
                continue;
            }
            $approved = $approval->manifest->{$name} ?? null;
            $current = self::structure_digest($name);
            if ($approved !== $current) {
                $changed[] = $name;
            }
        }

        return $changed;
    }

    /**
     * SHA-256 over one legacy structure: every row in id order with all its
     * fields (orphans included), or (id, options) of every activity that has
     * options. Null when the structure does not exist.
     *
     * @param string $step A STEPS entry
     * @return string|null
     */
    public static function structure_digest(string $step): ?string {
        global $DB;

        $dbman = $DB->get_manager();
        $hash = hash_init('sha256');
        if ($step === 'elang.options') {
            if (!$dbman->field_exists(new \xmldb_table('elang'), new \xmldb_field('options'))) {
                return null;
            }
            $rows = $DB->get_recordset_select('elang', 'options IS NOT NULL', [], 'id ASC', 'id, options');
        } else {
            if (!$dbman->table_exists(new \xmldb_table($step))) {
                return null;
            }
            $rows = $DB->get_recordset($step, null, 'id ASC');
        }
        foreach ($rows as $row) {
            // A row json_encode() cannot encode contributes the separator
            // only, as before: the explicit (string) keeps false as '' (#54
            // Psalm, docs/dev/sast.md F-12).
            hash_update($hash, (string) json_encode(array_values((array) $row)) . "\n");
        }
        $rows->close();

        return hash_final($hash);
    }

    /**
     * SHA-256 over the decision about every V1 activity: id, state, migrated
     * version and the digest it was signed off against.
     *
     * @return string
     */
    public static function activities_digest(): string {
        global $DB;

        $rows = $DB->get_records_select(
            'elang',
            'v1state IS NOT NULL',
            [],
            'id ASC',
            'id, v1state, v1versionid, v1approveddigest'
        );
        $items = [];
        foreach ($rows as $row) {
            $items[] = [(int) $row->id, (string) $row->v1state, (int) $row->v1versionid, (string) $row->v1approveddigest];
        }

        return hash('sha256', json_encode($items, JSON_THROW_ON_ERROR));
    }

    /**
     * Legacy rows whose activity no longer exists.
     *
     * @return int
     */
    public static function orphan_rows(): int {
        global $DB;

        $count = 0;
        foreach (v1_lifecycle::LEGACY_TABLES as $table) {
            if (v1_lifecycle::has_legacy_table($table)) {
                $count += (int) $DB->count_records_sql(
                    "SELECT COUNT(1) FROM {{$table}} l LEFT JOIN {elang} e ON e.id = l.id_elang WHERE e.id IS NULL"
                );
            }
        }

        return $count;
    }
}
