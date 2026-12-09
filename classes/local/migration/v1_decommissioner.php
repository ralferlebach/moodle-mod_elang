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
 * Retires the V1 legacy data: the four legacy tables and elang.options (#37).
 *
 * Two separate acts, deliberately:
 *
 * 1. Approval — admin_migrate_v1.php or cli/decommission_v1.php records an
 *    explicit, auditable decision (who, when, for exactly which approved set,
 *    logged as \mod_elang\event\v1_decommission_approved). Nothing is dropped.
 *    Possible only while nothing blocks it; it can be withdrawn until it has
 *    been carried out.
 *
 * 2. Execution — inside the Moodle upgrade pipeline only. db/upgrade.php calls
 *    run_from_upgrade() at the end of every plugin upgrade, independent of
 *    the version a site comes from: a site that approves after its last
 *    upgrade reaches the step with its next one, and a site that never
 *    approves keeps its data for good. No page and no CLI script drops
 *    anything at run time any more.
 *
 * Execution takes the lifecycle lock that migration and sign-off share,
 * checks the blockers again and compares the approved set with the current
 * one immediately before the first DDL statement. Each step drops one
 * structure and is skipped when it is already gone, so a run interrupted
 * after any step continues at the next upgrade and converges on the schema
 * db/install.xml declares. Legacy rows of activities that no longer exist
 * (orphans) carry no migration to protect; the approval names their number
 * explicitly, and they go with their tables.
 *
 * DDL is not transactional on every database (MySQL/MariaDB commit each
 * statement), which is why the steps are idempotent rather than wrapped in a
 * transaction. Take a database backup before the upgrade that carries out an
 * approval; docs/dev/v1-legacy-exit.md describes recovery.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_decommissioner {
    /** @var string Plugin config holding the recorded approval. */
    public const APPROVAL_CONFIG = 'v1decommissionapproval';

    /** @var string Plugin config holding the time the legacy data was removed. */
    public const DONE_CONFIG = 'v1decommissioned';

    /** @var string[] Drop order: elang_cues last, so its presence marks an unfinished run. */
    public const STEPS = ['elang_check', 'elang_help', 'elang_users', 'elang_cues', 'elang.options'];

    /** @var int How many example activity ids a blocker quotes. */
    private const BLOCKER_EXAMPLES = 20;

    /**
     * Reasons the legacy data may not be retired now. Empty means nothing
     * blocks it; an empty list on a site without legacy data is no approval.
     *
     * @return string[] Localised, one per blocker
     */
    public static function blockers(): array {
        if (!v1_lifecycle::legacy_present()) {
            return [];
        }

        $blockers = [];
        foreach (
            [
                'decommission_blocker_pending' => [v1_lifecycle::STATE_PENDING],
                'decommission_blocker_unapproved' => v1_signoff::AWAITING,
            ] as $stringid => $states
        ) {
            $count = v1_lifecycle::count_in_states($states);
            if ($count > 0) {
                $blockers[] = get_string($stringid, 'mod_elang', (object) [
                    'count' => $count,
                    'examples' => self::examples(v1_lifecycle::ids_in_states($states, self::BLOCKER_EXAMPLES), $count),
                ]);
            }
        }
        if (\core\task\manager::get_adhoc_tasks(\mod_elang\task\migrate_v1_activities_task::class)) {
            $blockers[] = get_string('decommission_blocker_queued', 'mod_elang');
        }

        return $blockers;
    }

    /**
     * What is there to retire and what has been decided about it.
     *
     * @return object{inventory: array<string, bool>, orphanrows: int, approval: ?object,
     *         approvalcurrent: bool, done: ?int, blockers: string[]}
     */
    public static function status(): object {
        $approval = self::approval();

        return (object) [
            'inventory' => v1_lifecycle::legacy_inventory(),
            'orphanrows' => self::orphan_rows(),
            'approval' => $approval,
            'approvalcurrent' => $approval !== null && hash_equals($approval->digest, self::snapshot_digest()),
            'done' => get_config('mod_elang', self::DONE_CONFIG) ? (int) get_config('mod_elang', self::DONE_CONFIG) : null,
            'blockers' => self::blockers(),
        ];
    }

    /**
     * Record the explicit decision to retire the legacy data. Drops nothing.
     *
     * @param int $userid Who decides
     * @return object The recorded approval
     * @throws \moodle_exception When nothing is left to retire or something blocks it
     */
    public static function approve(int $userid): object {
        return v1_lifecycle::with_lock(function () use ($userid) {
            if (!v1_lifecycle::legacy_present()) {
                throw new \moodle_exception('error_v1nolegacydata', 'mod_elang');
            }
            $blockers = self::blockers();
            if ($blockers !== []) {
                throw new \moodle_exception('error_v1decommissionblocked', 'mod_elang', '', implode('; ', $blockers));
            }
            $approval = (object) [
                'userid' => $userid,
                'time' => time(),
                'digest' => self::snapshot_digest(),
                'orphanrows' => self::orphan_rows(),
            ];
            set_config(self::APPROVAL_CONFIG, json_encode($approval), 'mod_elang');
            \mod_elang\event\v1_decommission_approved::create([
                'context' => \context_system::instance(),
                'userid' => $userid,
                'other' => ['digest' => $approval->digest, 'orphanrows' => $approval->orphanrows],
            ])->trigger();

            return $approval;
        });
    }

    /**
     * Withdraw a recorded approval that has not been carried out yet.
     *
     * @return bool Whether there was one
     */
    public static function revoke(): bool {
        return v1_lifecycle::with_lock(function () {
            $had = self::approval() !== null;
            unset_config(self::APPROVAL_CONFIG, 'mod_elang');

            return $had;
        });
    }

    /**
     * The recorded approval, if any.
     *
     * @return object|null {userid, time, digest, orphanrows}
     */
    public static function approval(): ?object {
        $raw = get_config('mod_elang', self::APPROVAL_CONFIG);
        $approval = $raw ? json_decode((string) $raw) : null;

        return is_object($approval) && isset($approval->digest) ? $approval : null;
    }

    /**
     * Carry out a recorded approval. Called by db/upgrade.php at the end of
     * every plugin upgrade; does nothing without an approval.
     *
     * @param callable|null $afterstep Instrumentation only: called with the name of each completed
     *        step, so a test can interrupt the run after any of them
     * @return object{executed: bool, reason: string, dropped: string[]}
     */
    public static function run_from_upgrade(?callable $afterstep = null): object {
        $result = (object) ['executed' => false, 'reason' => '', 'dropped' => []];
        if (self::approval() === null) {
            $result->reason = 'noapproval';
            return $result;
        }
        try {
            // A migration step holding the lock is a reason to wait for the
            // next upgrade, never a reason to fail this one.
            return v1_lifecycle::with_lock(fn () => self::execute($result, $afterstep), 5);
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'error_v1lifecyclebusy') {
                throw $e;
            }
            $result->reason = 'busy';
            return $result;
        }
    }

    /**
     * The steps, under the lifecycle lock.
     *
     * @param object $result Filled in and returned
     * @param callable|null $afterstep See run_from_upgrade()
     * @return object
     */
    private static function execute(object $result, ?callable $afterstep): object {
        global $DB;

        // Checked again immediately before the first DDL statement.
        if (self::blockers() !== []) {
            $result->reason = 'blocked';
            return $result;
        }
        $approval = self::approval();
        if (!hash_equals($approval->digest, self::snapshot_digest())) {
            $result->reason = 'stale';
            return $result;
        }

        $dbman = $DB->get_manager();
        foreach (self::STEPS as $step) {
            if ($step === 'elang.options') {
                $table = new \xmldb_table('elang');
                $field = new \xmldb_field('options');
                if ($dbman->field_exists($table, $field)) {
                    $dbman->drop_field($table, $field);
                    $result->dropped[] = $step;
                }
            } else {
                $table = new \xmldb_table($step);
                if ($dbman->table_exists($table)) {
                    $dbman->drop_table($table);
                    $result->dropped[] = $step;
                }
            }
            if ($afterstep !== null) {
                $afterstep($step);
            }
        }

        set_config(self::DONE_CONFIG, time(), 'mod_elang');
        unset_config(self::APPROVAL_CONFIG, 'mod_elang');
        $result->executed = true;
        $result->reason = 'done';

        return $result;
    }

    /**
     * The digest of what an approval covers: every V1 activity with its
     * state and the digest it was signed off against. Unchanged by the drop
     * steps themselves, so an interrupted run resumes under its approval; a
     * newly approved, migrated or restored V1 activity changes it.
     *
     * @return string SHA-256, hex
     */
    public static function snapshot_digest(): string {
        global $DB;

        $rows = $DB->get_records_select('elang', 'v1state IS NOT NULL', [], 'id ASC', 'id, v1state, v1approveddigest');
        $items = [];
        foreach ($rows as $row) {
            $items[] = [(int) $row->id, (string) $row->v1state, (string) $row->v1approveddigest];
        }

        return hash('sha256', json_encode($items));
    }

    /**
     * Legacy rows whose activity no longer exists.
     *
     * @return int
     */
    public static function orphan_rows(): int {
        global $DB;

        $count = 0;
        foreach (['elang_cues', 'elang_users', 'elang_help', 'elang_check'] as $table) {
            if (v1_lifecycle::has_legacy_table($table)) {
                $count += (int) $DB->count_records_sql(
                    "SELECT COUNT(1) FROM {{$table}} l LEFT JOIN {elang} e ON e.id = l.id_elang WHERE e.id IS NULL"
                );
            }
        }

        return $count;
    }

    /**
     * A bounded list of example ids.
     *
     * @param int[] $examples Example ids
     * @param int $total How many there are
     * @return string
     */
    private static function examples(array $examples, int $total): string {
        return implode(', ', $examples) . ($total > count($examples) ? ', …' : '');
    }
}
