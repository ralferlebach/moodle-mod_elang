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
 * The one place that says where an activity stands in the V1 → V2 migration
 * (#36), and the lock every step of that lifecycle shares (#37).
 *
 * Provenance and state live in elang.v1state, apart from any person:
 *
 *   NULL       native V2 activity — never listed, never approvable, never
 *              blocks anything
 *   pending    V1 activity with legacy content, not migrated yet
 *   nocontent  V1 activity without any legacy row — nothing to migrate,
 *              verify or approve; it blocks nothing
 *   migrated   migrated, not verified (or verification never recorded)
 *   verified   verification recorded: elang.v1digest names exactly the
 *              migrated version (elang.v1versionid), the V1 source and the
 *              findings that were shown; elang.v1discrepancies counts them
 *   approved   signed off, and the sign-off still covers the current review:
 *              elang.v1approveddigest = the digest that was approved
 *
 * What a sign-off covers is the version the migration created
 * (elang.v1versionid), not whatever version is published later. Publishing a
 * new version after a migration is normal V2 authoring and leaves the
 * migration and its sign-off untouched; a change to the migrated version or
 * to the V1 source changes the digest and needs a new, explicit sign-off.
 * A re-verification whose digest differs from the approved one moves the
 * activity back to 'verified'; the earlier decision stays recorded in
 * v1approveddigest, the approver fields and the event log until someone
 * approves again.
 *
 * elang.migrationapproveduserid is audit data only, with fixed meanings:
 * NULL — no sign-off by a person recorded; 0 — signed off by someone who is
 * no longer known (deleted, anonymised by the privacy API, not mapped on
 * restore); > 0 — the user who signed off. Whether an activity counts as
 * approved never depends on it.
 *
 * Lists, counts, the status of one activity, the migration task, approval,
 * the verifier entry point and the decommission blockers all read the state
 * through this class, so they cannot disagree about which activities are in
 * which state.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_lifecycle {
    /** @var string V1 activity with legacy content, not migrated yet. */
    public const STATE_PENDING = 'pending';

    /** @var string V1 activity without legacy cue rows. */
    public const STATE_NOCONTENT = 'nocontent';

    /** @var string Migrated, no verification recorded. */
    public const STATE_MIGRATED = 'migrated';

    /** @var string Verification recorded with its digest. */
    public const STATE_VERIFIED = 'verified';

    /** @var string Signed off against the recorded digest. */
    public const STATE_APPROVED = 'approved';

    /** @var string[] The four tables only V1 had. */
    public const LEGACY_TABLES = ['elang_cues', 'elang_users', 'elang_help', 'elang_check'];

    /** @var int Seconds to wait for the lifecycle lock. */
    public const LOCK_TIMEOUT = 30;

    /**
     * @var callable|null Instrumentation for the concurrency tests only: called
     *      with true right after the lifecycle lock is acquired and with false
     *      right before it is released, so a second process can be held at a
     *      barrier while this one holds the lock.
     */
    public static $onlock = null;

    /**
     * Run a step of the lifecycle while holding the lock that migration,
     * verification, approval and decommissioning share, so none of them can
     * act on a state another one is changing.
     *
     * The wait defaults to LOCK_TIMEOUT seconds; the plugin setting
     * v1locktimeout (not in the admin UI) shortens it, which the concurrency
     * tests use so a refused step does not wait half a minute.
     *
     * @param callable $callback The step
     * @param int|null $timeout Seconds to wait for the lock, null for the default
     * @return mixed What the step returns
     * @throws \moodle_exception When another step holds the lock for longer than the timeout
     */
    public static function with_lock(callable $callback, ?int $timeout = null) {
        if ($timeout === null) {
            $configured = get_config('mod_elang', 'v1locktimeout');
            $timeout = $configured !== false && $configured !== '' ? max(0, (int) $configured) : self::LOCK_TIMEOUT;
        }
        $lock = \core\lock\lock_config::get_lock_factory('mod_elang')->get_lock('v1_lifecycle', $timeout);
        if (!$lock instanceof \core\lock\lock) {
            throw new \moodle_exception('error_v1lifecyclebusy', 'mod_elang');
        }
        try {
            if (self::$onlock !== null) {
                (self::$onlock)(true);
            }
            return $callback();
        } finally {
            if (self::$onlock !== null) {
                (self::$onlock)(false);
            }
            $lock->release();
        }
    }

    /**
     * Whether an approved removal of the legacy data has begun a DROP or
     * dropped anything yet (v1_decommissioner journals each step), or has
     * finished. From then on the source is incomplete: nothing may be
     * migrated or queued any more. Read from the database, not from the
     * per-process configuration cache.
     *
     * @return bool
     */
    public static function removal_started(): bool {
        global $DB;

        $settings = $DB->get_records_select_menu(
            'config_plugins',
            "plugin = 'mod_elang' AND name IN ('v1decommissionprogress', 'v1decommissioned', 'v1decommissionintent')",
            [],
            '',
            'name, value'
        );
        $progress = json_decode((string) ($settings['v1decommissionprogress'] ?? ''), true);

        return !empty($settings['v1decommissioned']) || (string) ($settings['v1decommissionintent'] ?? '') !== ''
            || (is_array($progress) && $progress !== []);
    }

    /**
     * Which legacy structures exist, each detected on its own.
     *
     * @return array<string, bool> Table name or "elang.options" => exists
     */
    public static function legacy_inventory(): array {
        global $DB;

        $dbman = $DB->get_manager();
        $inventory = [];
        foreach (self::LEGACY_TABLES as $name) {
            $inventory[$name] = $dbman->table_exists(new \xmldb_table($name));
        }
        $inventory['elang.options'] = $dbman->field_exists(new \xmldb_table('elang'), new \xmldb_field('options'));

        return $inventory;
    }

    /**
     * Whether one legacy table exists.
     *
     * @param string $name One of LEGACY_TABLES
     * @return bool
     */
    public static function has_legacy_table(string $name): bool {
        global $DB;

        return $DB->get_manager()->table_exists(new \xmldb_table($name));
    }

    /**
     * Whether any legacy structure is left, tables or column.
     *
     * @return bool
     */
    public static function legacy_present(): bool {
        return in_array(true, self::legacy_inventory(), true);
    }

    /**
     * Activity ids in the given states, ascending.
     *
     * @param string[] $states States to include
     * @param int $limit Maximum number, 0 for all
     * @param int $afterid Only ids above this one
     * @return int[]
     */
    public static function ids_in_states(array $states, int $limit = 0, int $afterid = 0): array {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED, 'v1s');
        $params['afterid'] = $afterid;
        $records = $DB->get_records_select('elang', "v1state $insql AND id > :afterid", $params, 'id ASC', 'id', 0, max(0, $limit));

        return array_map('intval', array_keys($records));
    }

    /**
     * How many activities are in the given states.
     *
     * @param string[] $states States to include
     * @return int
     */
    public static function count_in_states(array $states): int {
        global $DB;

        [$insql, $params] = $DB->get_in_or_equal($states, SQL_PARAMS_NAMED, 'v1s');

        return (int) $DB->count_records_select('elang', "v1state $insql", $params);
    }

    /**
     * The state of one activity, null for a native V2 activity.
     *
     * @param int $elangid The activity
     * @return string|null
     */
    public static function state(int $elangid): ?string {
        global $DB;

        $state = $DB->get_field('elang', 'v1state', ['id' => $elangid], MUST_EXIST);

        return $state === null || $state === '' ? null : (string) $state;
    }

    /**
     * Whether any of the four legacy tables still holds a row of this
     * activity. All four count: an activity whose cues are gone while learner
     * or help rows remain is not "without legacy content" (#36 AK5).
     *
     * @param int $elangid The activity
     * @return bool
     */
    public static function has_legacy_content(int $elangid): bool {
        global $DB;

        foreach (self::LEGACY_TABLES as $table) {
            if (self::has_legacy_table($table) && $DB->record_exists($table, ['id_elang' => $elangid])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Activities that legacy rows refer to and that still exist.
     *
     * @return int[]
     */
    public static function legacy_referenced_ids(): array {
        global $DB;

        $ids = [];
        foreach (self::LEGACY_TABLES as $table) {
            if (self::has_legacy_table($table)) {
                $ids += array_flip(array_map('intval', $DB->get_fieldset_sql(
                    "SELECT DISTINCT l.id_elang FROM {{$table}} l JOIN {elang} e ON e.id = l.id_elang"
                )));
            }
        }
        $ids = array_keys($ids);
        sort($ids);

        return $ids;
    }

    /**
     * The digest of what a review of one activity looked at (#36 AK3): the
     * version the migration created (elang.v1versionid, its content hash and
     * pinned threshold), the raw options blob, every legacy row of the
     * activity in all four legacy tables, and the findings shown. Later V2
     * versions do not enter it, so normal authoring after a migration does
     * not invalidate the sign-off; any change to the migrated version or to
     * the V1 source does.
     *
     * Fail closed: a row or finding json_encode() cannot encode (invalid
     * UTF-8, for example) raises error_v1digestencoding instead of entering
     * the hash as an empty string, so nothing built on such data can be
     * verified, signed off or counted as unchanged.
     *
     * @param int $elangid The activity
     * @param mixed[][] $discrepancies The findings of the review, language-independent
     *        (v1_verifier::finding()), so the digest is the same whichever
     *        language the reviewer works in (#46)
     * @return string SHA-256, hex
     * @throws \moodle_exception error_v1digestencoding
     */
    public static function digest(int $elangid, array $discrepancies): string {
        global $DB;

        $dbman = $DB->get_manager();
        $hasoptions = $dbman->field_exists(new \xmldb_table('elang'), new \xmldb_field('options'));
        $elang = $DB->get_record('elang', ['id' => $elangid], 'id, v1versionid' . ($hasoptions ? ', options' : ''), MUST_EXIST);
        $version = $elang->v1versionid
            ? $DB->get_record('elang_version', ['id' => $elang->v1versionid], 'id, contenthash, jarothreshold')
            : false;

        $source = hash_init('sha256');
        foreach (self::LEGACY_TABLES as $table) {
            hash_update($source, "[$table]\n");
            if (!self::has_legacy_table($table)) {
                continue;
            }
            $rows = $DB->get_recordset($table, ['id_elang' => $elangid], 'id ASC');
            try {
                foreach ($rows as $row) {
                    hash_update($source, v1_manifest::encode_line((array) $row, $table . ' #' . $row->id));
                }
            } finally {
                $rows->close();
            }
        }

        return hash('sha256', v1_manifest::encode([
            'elangid' => (int) $elang->id,
            'versionid' => $version ? (int) $version->id : 0,
            'contenthash' => $version ? (string) $version->contenthash : '',
            'jarothreshold' => $version ? (string) $version->jarothreshold : '',
            'options' => (string) ($elang->options ?? ''),
            'source' => hash_final($source),
            'discrepancies' => array_values($discrepancies),
        ], 'elang #' . $elangid));
    }
}
