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
 * options — plus one over the decision about every V1 activity, including the
 * version its migration made. Compared again under the lifecycle lock right
 * before each DROP.
 *
 * Fail closed on data that has no canonical form: a value json_encode()
 * cannot encode (invalid UTF-8, for example) never contributes an empty
 * string to a digest; it raises error_v1digestencoding, which refuses an
 * approval and counts as a difference for a run (#36 AK3).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_manifest {
    /**
     * @var int Format of the manifest an approval records. 1 (up to
     *      2026120804): activities as id, state, migrated version id and
     *      approved digest. 2: also the migrated version's number, revision,
     *      stored and recomputed content hash (#37 AK3).
     */
    public const FORMAT = 2;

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
     * Where the current data differs from an approval's manifest. A digest
     * that cannot be computed canonically is a difference (fail closed), and
     * so are the activities of an approval recorded in another format.
     *
     * @param \stdClass $approval The approval
     * @param string|null $step Only this structure (plus the activities); null for all not yet dropped
     * @return string[] The structures that differ
     */
    public static function differences(\stdClass $approval, ?string $step = null): array {
        $done = v1_decommissioner::progress();
        $changed = self::approval_bound($approval) ? [] : ['approval'];
        if (self::activities_differ($approval)) {
            $changed[] = 'activities';
        }
        foreach ($step === null ? v1_decommissioner::STEPS : [$step] as $name) {
            // A structure already dropped must stay gone: one that is back
            // (a partial restore, a manual re-creation) is not what the run
            // recorded, and nothing may treat the removal as done (#37 AK3).
            $differs = in_array($name, $done, true)
                ? self::structure_back($name)
                : self::structure_differs($approval, $name);
            if ($differs) {
                $changed[] = $name;
            }
        }

        return $changed;
    }

    /**
     * The structures a finished removal must have left absent but are there:
     * checked right before the run records itself as done.
     *
     * @return string[]
     */
    public static function structures_back(): array {
        return array_values(array_filter(v1_decommissioner::STEPS, fn (string $name): bool => self::structure_back($name)));
    }

    /**
     * Whether a structure exists. Any row content counts as present, an
     * empty table too; a digest that cannot be computed means the structure
     * is there.
     *
     * @param string $name A STEPS entry
     * @return bool
     */
    private static function structure_back(string $name): bool {
        try {
            return self::structure_digest($name) !== null;
        } catch (\moodle_exception $e) {
            return self::not_encodable($e);
        }
    }

    /**
     * Whether the recorded decision digest binds the stored manifest: the
     * SHA-256 of the complete manifest as approve() encoded it. A manifest
     * rewritten after the decision (2026121700 carried format-1 approvals
     * over that way, keeping the old digest) or altered by hand is not what
     * was decided, however well it matches the data now (#37 AK3).
     *
     * @param \stdClass $approval The approval
     * @return bool
     */
    public static function approval_bound(\stdClass $approval): bool {
        try {
            $encoded = self::encode($approval->manifest, 'approval manifest');
        } catch (\moodle_exception $e) {
            return !self::not_encodable($e);
        }

        $digest = $approval->digest ?? null;

        return is_string($digest) && hash_equals($digest, hash('sha256', $encoded));
    }

    /**
     * Whether the decision about the V1 activities differs from the approved
     * one, was approved in another format or has no canonical form now.
     *
     * @param \stdClass $approval The approval
     * @return bool
     */
    private static function activities_differ(\stdClass $approval): bool {
        if ((int) ($approval->format ?? 1) !== self::FORMAT) {
            return true;
        }
        try {
            return !hash_equals((string) ($approval->manifest->activities ?? ''), self::activities_digest());
        } catch (\moodle_exception $e) {
            return self::not_encodable($e);
        }
    }

    /**
     * Whether one structure differs from its approved digest (or its absence)
     * or has no canonical form now.
     *
     * @param \stdClass $approval The approval
     * @param string $name A STEPS entry
     * @return bool
     */
    private static function structure_differs(\stdClass $approval, string $name): bool {
        try {
            return ($approval->manifest->{$name} ?? null) !== self::structure_digest($name);
        } catch (\moodle_exception $e) {
            return self::not_encodable($e);
        }
    }

    /**
     * True for error_v1digestencoding — a difference, fail closed; any other
     * error is rethrown.
     *
     * @param \moodle_exception $e The error
     * @return bool
     * @throws \moodle_exception
     */
    private static function not_encodable(\moodle_exception $e): bool {
        if ($e->errorcode !== 'error_v1digestencoding') {
            throw $e;
        }

        return true;
    }

    /**
     * One line of a digest: the JSON list of the values, ended by a newline.
     *
     * @param mixed[] $values The values, in column order
     * @param string $where What they belong to, for the message
     * @return string
     * @throws \moodle_exception error_v1digestencoding when json_encode() cannot encode them
     */
    public static function encode_line(array $values, string $where): string {
        return self::encode(array_values($values), $where) . "\n";
    }

    /**
     * JSON of a value, failing closed.
     *
     * @param mixed $value The value
     * @param string $where What it belongs to, for the message
     * @return string
     * @throws \moodle_exception error_v1digestencoding when json_encode() cannot encode it
     */
    public static function encode($value, string $where): string {
        try {
            return json_encode($value, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new \moodle_exception('error_v1digestencoding', 'mod_elang', '', $where, $e->getMessage());
        }
    }

    /**
     * SHA-256 over one legacy structure: every row in id order with all its
     * fields (orphans included), or (id, options) of every activity that has
     * options. Null when the structure does not exist.
     *
     * @param string $step A STEPS entry
     * @return string|null
     * @throws \moodle_exception error_v1digestencoding when a row has no canonical form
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
        try {
            foreach ($rows as $row) {
                hash_update($hash, self::encode_line((array) $row, $step . ' #' . $row->id));
            }
        } finally {
            $rows->close();
        }

        return hash_final($hash);
    }

    /**
     * SHA-256 over the decision about every V1 activity (format 2): id,
     * state, the digest it was signed off against, and the version its
     * migration made — id, number, revision, the stored content hash and the
     * content hash recomputed from its cues, gaps, answers, hints and media.
     * A published version cannot be edited through the plugin (every content
     * change needs a draft), so later V2 publishing leaves all of this
     * unchanged; only an edit of the migrated version behind the plugin's back
     * or a changed decision does not.
     *
     * @return string
     */
    public static function activities_digest(): string {
        global $DB;

        $rows = $DB->get_records_sql(
            'SELECT e.id, e.v1state, e.v1versionid, e.v1approveddigest, v.id AS versionid, v.versionnumber,
                    v.revision, v.contenthash
               FROM {elang} e
          LEFT JOIN {elang_version} v ON v.id = e.v1versionid
              WHERE e.v1state IS NOT NULL
           ORDER BY e.id ASC'
        );
        $versions = new \mod_elang\local\domain\version_manager();
        $items = [];
        foreach ($rows as $row) {
            $exists = $row->versionid !== null;
            $items[] = [
                (int) $row->id,
                (string) $row->v1state,
                (int) $row->v1versionid,
                (string) $row->v1approveddigest,
                $exists ? (int) $row->versionnumber : 0,
                $exists ? (int) $row->revision : 0,
                $exists ? (string) $row->contenthash : '',
                $exists ? $versions->compute_content_hash((int) $row->versionid) : '',
            ];
        }

        return hash('sha256', self::encode($items, 'activities'));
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
