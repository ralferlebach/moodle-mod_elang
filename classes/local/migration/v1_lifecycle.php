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
 *   nocontent  V1 activity without legacy cue rows — nothing to migrate,
 *              verify or approve; it blocks nothing
 *   migrated   migrated, not verified (or verification never recorded)
 *   verified   verification recorded: elang.v1digest names exactly the
 *              migrated version, the V1 source and the findings that were
 *              shown; elang.v1discrepancies counts the findings
 *   approved   signed off against that digest (elang.v1approveddigest)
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
        if (!$lock) {
            throw new \moodle_exception('error_v1lifecyclebusy', 'mod_elang');
        }
        try {
            return $callback();
        } finally {
            $lock->release();
        }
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
     * Whether legacy cue rows exist for an activity.
     *
     * @param int $elangid The activity
     * @return bool
     */
    public static function has_legacy_content(int $elangid): bool {
        global $DB;

        return self::has_legacy_table('elang_cues') && $DB->record_exists('elang_cues', ['id_elang' => $elangid]);
    }

    /**
     * Give every V1 row that has no state yet its state, from what can be
     * proved about it. Used by the upgrade step (once, for the rows an
     * upgrade from 1.x or an earlier 2.x leaves) and by test fixtures that
     * build a V1 site; idempotent, rows that already have a state are kept.
     *
     * A V1 row is one that still carries V1's options blob. Earlier sign-offs
     * are taken over only with belastbare provenance: the legacy source is
     * still there, a fresh verification is clean, and the person who signed
     * off still exists. Every other earlier sign-off becomes "verified" and
     * needs a new, explicit approval; nothing is approved wholesale. Where the
     * legacy tables are already gone, a recorded sign-off is historical and
     * stays approved (there is nothing left to compare or to remove).
     *
     * @return void
     */
    public static function classify(): void {
        global $DB;

        // Only V1 had the options blob; a site installed as V2 has no such
        // column and therefore no V1 rows.
        $dbman = $DB->get_manager();
        if (!$dbman->field_exists(new \xmldb_table('elang'), new \xmldb_field('options'))) {
            return;
        }
        $legacytables = $dbman->table_exists(new \xmldb_table('elang_cues'));
        $rows = $DB->get_recordset_select(
            'elang',
            'options IS NOT NULL AND v1state IS NULL',
            [],
            'id ASC',
            'id, currentversionid, migrationapproveduserid'
        );
        $verify = [];
        foreach ($rows as $row) {
            $elangid = (int) $row->id;
            $state = self::initial_state(
                $legacytables && self::has_legacy_content($elangid),
                !empty($row->currentversionid),
                $row->migrationapproveduserid !== null
            );
            if ($state === null) {
                $verify[$elangid] = (int) $row->migrationapproveduserid;
                continue;
            }
            $DB->set_field('elang', 'v1state', $state, ['id' => $elangid]);
        }
        $rows->close();

        foreach ($verify as $elangid => $approverid) {
            self::take_over_signoff($elangid, $approverid);
        }
    }

    /**
     * The state a V1 row gets from what can be proved about it.
     *
     * @param bool $legacycontent Whether the legacy tables still hold its content
     * @param bool $migrated Whether it has a migrated version
     * @param bool $signedoff Whether someone signed it off before 2.1
     * @return string|null The state, or null when an earlier sign-off has to be verified first
     */
    private static function initial_state(bool $legacycontent, bool $migrated, bool $signedoff): ?string {
        if (!$migrated) {
            return $legacycontent ? self::STATE_PENDING : self::STATE_NOCONTENT;
        }
        if (!$signedoff) {
            return self::STATE_MIGRATED;
        }
        // Without the source there is nothing left to verify against: the
        // earlier sign-off is all there is.
        return $legacycontent ? null : self::STATE_APPROVED;
    }

    /**
     * Decide about a sign-off recorded before states existed.
     *
     * @param int $elangid The activity
     * @param int $approverid The recorded approver
     * @return void
     */
    private static function take_over_signoff(int $elangid, int $approverid): void {
        global $DB;

        $DB->set_field('elang', 'v1state', self::STATE_MIGRATED, ['id' => $elangid]);
        $review = v1_signoff::record_verification($elangid);
        $approverknown = $approverid > 0 && $DB->record_exists('user', ['id' => $approverid, 'deleted' => 0]);
        if ($review->discrepancies === [] && $approverknown) {
            $DB->update_record('elang', (object) [
                'id' => $elangid,
                'v1state' => self::STATE_APPROVED,
                'v1approveddigest' => $review->digest,
            ]);
        }
    }

    /**
     * The digest a sign-off refers to: the activity, its current version's
     * content hash and threshold, the complete V1 source (cues and learner
     * rows) and the findings the reviewer saw. Any change to one of them —
     * a republished version, an edited legacy row, a different finding —
     * gives a different digest.
     *
     * @param int $elangid The activity
     * @param string[] $discrepancies The findings shown
     * @return string SHA-256, hex
     */
    public static function digest(int $elangid, array $discrepancies): string {
        global $DB;

        $dbman = $DB->get_manager();
        $hasoptions = $dbman->field_exists(new \xmldb_table('elang'), new \xmldb_field('options'));
        $fields = 'id, currentversionid, jarothreshold' . ($hasoptions ? ', options' : '');
        $elang = $DB->get_record('elang', ['id' => $elangid], $fields, MUST_EXIST);
        $contenthash = $elang->currentversionid
            ? (string) $DB->get_field('elang_version', 'contenthash', ['id' => $elang->currentversionid])
            : '';

        $source = hash_init('sha256');
        if ($dbman->table_exists(new \xmldb_table('elang_cues'))) {
            $cues = $DB->get_recordset('elang_cues', ['id_elang' => $elangid], 'id ASC');
            foreach ($cues as $cue) {
                hash_update($source, json_encode(array_values((array) $cue)) . "\n");
            }
            $cues->close();
        }
        if ($dbman->table_exists(new \xmldb_table('elang_users'))) {
            $users = $DB->get_recordset('elang_users', ['id_elang' => $elangid], 'id ASC');
            foreach ($users as $user) {
                hash_update($source, json_encode(array_values((array) $user)) . "\n");
            }
            $users->close();
        }

        return hash('sha256', json_encode([
            'elangid' => (int) $elang->id,
            'versionid' => (int) $elang->currentversionid,
            'contenthash' => $contenthash,
            'jarothreshold' => (string) $elang->jarothreshold,
            'options' => (string) ($elang->options ?? ''),
            'source' => hash_final($source),
            'discrepancies' => array_values($discrepancies),
        ]));
    }
}
