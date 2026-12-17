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
 *    explicit, auditable decision: who, when, and a manifest of exactly what
 *    is approved for removal (logged as \mod_elang\event\v1_decommission_approved).
 *    Nothing is dropped. Possible only while nothing blocks it; it can be
 *    withdrawn until it has been carried out.
 *
 * 2. Execution — inside a versioned XMLDB upgrade step only, before that
 *    step's savepoint (db/upgrade.php; tests/upgrade_test.php checks that the
 *    newest step calls elang_upgrade_retire_v1_legacy_data(), and so run_from_upgrade(), before its savepoint). A failure
 *    leaves the plugin version unchanged, so running the upgrade again
 *    resumes the same target version; a site that approves after its last
 *    upgrade reaches the removal with the next release's upgrade; a site that
 *    never approves keeps its data. No page and no CLI script drops anything.
 *
 * The manifest binds the decision to the data (#37 AK3/AK4, v1_manifest): per
 * structure a SHA-256 over every row in id order (all fields, orphans
 * included) or, for elang.options, over (id, options) of every row that has
 * one; plus the V1 activities with their state, approved digest and the
 * version the migration made (id, number, revision, stored and recomputed
 * content hash). Right before each DROP everything not yet dropped is hashed
 * again and compared with the manifest, under the lifecycle lock that
 * migration, verification, sign-off and the queueing of migrations share. A
 * structure that changed, appeared or vanished unexpectedly stops the run
 * (fail closed). Normal V2 data is not part of the manifest and is never
 * touched.
 *
 * DDL is not transactional on every database (MySQL/MariaDB commit each
 * statement), so each DROP is journalled (#37 AK4): before it, INTENT_CONFIG
 * names the step and the approval; after it, the step is added to
 * PROGRESS_CONFIG and the intent is cleared in one transaction. A run that
 * finds an open intent for step S accepts a missing S as done only if S is
 * exactly the next step and everything else still matches the manifest; if S
 * is still there, its DROP is repeated after the usual check; anything else
 * stops the run without dropping anything. From the first intent on, nothing
 * of the lifecycle can be changed any more (v1_decommission_journal::in_progress()): no new approval,
 * no withdrawal, no migration, verification or sign-off. Take a database
 * backup before the upgrade that carries out an approval;
 * docs/dev/v1-legacy-exit.md describes the crash analysis and recovery.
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

    /** @var string Plugin config listing the structures an approved run has dropped so far. */
    public const PROGRESS_CONFIG = 'v1decommissionprogress';

    /** @var string Plugin config naming the step whose DROP is under way: the journal entry written before the DDL. */
    public const INTENT_CONFIG = 'v1decommissionintent';

    /** @var string[] Drop order: elang_cues last of the tables, elang.options at the very end. */
    public const STEPS = ['elang_check', 'elang_help', 'elang_users', 'elang_cues', 'elang.options'];

    /**
     * @var callable|null Instrumentation for the real-upgrade tests only:
     *      called with the name of each completed step, so a test can make
     *      the core upgrade fail after any of them.
     */
    public static $afterstep = null;

    /**
     * @var callable|null Instrumentation for the real-upgrade tests only:
     *      called with the name of a step right after its DROP and before its
     *      progress is recorded, so a test can make the core upgrade fail in
     *      exactly the gap a crash between DDL and the progress commit leaves.
     */
    public static $afterdrop = null;

    /**
     * What is there to retire and what has been decided about it.
     *
     * @return object{inventory: array<string, bool>, orphanrows: int, approval: ?\stdClass,
     *         approvalcurrent: bool, done: ?int, progress: string[], intent: ?\stdClass, blockers: string[]}
     */
    public static function status(): object {
        $approval = self::approval();
        $done = v1_decommission_journal::config(self::DONE_CONFIG);

        return (object) [
            'inventory' => v1_lifecycle::legacy_inventory(),
            'orphanrows' => v1_manifest::orphan_rows(),
            'approval' => $approval,
            'approvalcurrent' => $approval !== null && v1_manifest::differences($approval) === [],
            'done' => $done ? (int) $done : null,
            'progress' => self::progress(),
            'intent' => self::intent(),
            'blockers' => v1_decommission_blockers::all(),
        ];
    }

    /**
     * Record the explicit decision to retire the legacy data. Drops nothing.
     * Refused once a recorded removal has started and is not finished: a new
     * approval must never restart or re-interpret a removal half carried out.
     *
     * @param int $userid Who decides
     * @return \stdClass The recorded approval
     * @throws \moodle_exception When nothing is left to retire, something blocks it, the data cannot
     *         be hashed canonically or a removal is under way
     */
    public static function approve(int $userid): object {
        return v1_lifecycle::with_lock(function () use ($userid) {
            if (v1_decommission_journal::in_progress()) {
                throw new \moodle_exception('error_v1removalinprogress', 'mod_elang');
            }
            if (!v1_lifecycle::legacy_present()) {
                throw new \moodle_exception('error_v1nolegacydata', 'mod_elang');
            }
            $blockers = v1_decommission_blockers::all();
            if ($blockers !== []) {
                throw new \moodle_exception('error_v1decommissionblocked', 'mod_elang', '', implode('; ', $blockers));
            }
            $manifest = v1_manifest::current();
            $approval = (object) [
                'userid' => $userid,
                'time' => time(),
                'format' => v1_manifest::FORMAT,
                'manifest' => $manifest,
                'digest' => hash('sha256', json_encode($manifest, JSON_THROW_ON_ERROR)),
                'orphanrows' => v1_manifest::orphan_rows(),
            ];
            set_config(self::APPROVAL_CONFIG, json_encode($approval, JSON_THROW_ON_ERROR), 'mod_elang');
            \mod_elang\event\v1_decommission_approved::create([
                'context' => \context_system::instance(),
                'userid' => $userid,
                'other' => ['digest' => $approval->digest, 'orphanrows' => $approval->orphanrows],
            ])->trigger();

            return $approval;
        });
    }

    /**
     * Withdraw a recorded approval that has not been carried out yet. A run
     * that has begun a DROP (open intent) or already dropped some structures
     * cannot be withdrawn: the rest of it would have no source left to
     * protect.
     *
     * @return bool Whether there was one to withdraw
     */
    public static function revoke(): bool {
        return v1_lifecycle::with_lock(function () {
            if (self::approval() === null || v1_decommission_journal::in_progress()) {
                return false;
            }
            unset_config(self::APPROVAL_CONFIG, 'mod_elang');

            return true;
        });
    }

    /**
     * The recorded approval, read from the database (not the configuration
     * cache another process may not have purged yet).
     *
     * @return \stdClass|null With ->userid, ->time, ->manifest, ->digest and ->orphanrows
     */
    public static function approval(): ?object {
        $raw = v1_decommission_journal::config(self::APPROVAL_CONFIG);
        $approval = $raw ? json_decode((string) $raw) : null;

        return $approval instanceof \stdClass && isset($approval->digest, $approval->manifest)
                && $approval->manifest instanceof \stdClass
            ? $approval : null;
    }

    /**
     * Carry an approval recorded before the manifest bound the migrated
     * versions (format 1, up to 2026120804) over to the current format —
     * only for a removal already under way, which can neither be withdrawn
     * nor approved again, only while the activities are exactly what format
     * 1 approved, and only when the migrated versions are proven unchanged
     * against the V1 sources left (v1_manifest::format1_migrations_proven()).
     * Otherwise the run stays stopped, nothing is dropped, and the recovery
     * is the backup. The stored decision (who, when, its digest) stays.
     * An approval not carried out yet is left as it is: it no longer matches
     * the current manifest and needs a new approval. Called from the
     * 2026120805 upgrade step and again before every removal run (db/upgradelib.php).
     *
     * @return bool Whether an approval was carried over
     */
    public static function adopt_format1_approval(): bool {
        $approval = self::approval();
        if ($approval === null || (int) ($approval->format ?? 1) !== 1 || !v1_decommission_journal::in_progress()) {
            return false;
        }

        return v1_lifecycle::with_lock(function () {
            $approval = self::approval();
            if (
                $approval === null || (int) ($approval->format ?? 1) !== 1 || !v1_decommission_journal::in_progress()
                    || !hash_equals((string) ($approval->manifest->activities ?? ''), v1_manifest::activities_digest_format1())
                    || !v1_manifest::format1_migrations_proven()
            ) {
                return false;
            }
            $approval->manifest->activities = v1_manifest::activities_digest();
            $approval->format = v1_manifest::FORMAT;
            set_config(self::APPROVAL_CONFIG, json_encode($approval, JSON_THROW_ON_ERROR), 'mod_elang');

            return true;
        }, 5);
    }

    /**
     * Carry out a recorded approval. Called by db/upgrade.php inside the
     * newest upgrade step, before its savepoint; does nothing without an
     * approval.
     *
     * @param callable|null $afterstep Instrumentation only: called with the name of each completed
     *        step, so a test can interrupt the run after any of them
     * @return object{executed: bool, reason: string, dropped: string[], changed: string[]}
     */
    public static function run_from_upgrade(?callable $afterstep = null): object {
        $result = (object) ['executed' => false, 'reason' => '', 'dropped' => [], 'changed' => []];
        try {
            // Everything, the approval included, is read under the lock: a
            // withdrawal or a queued migration in another process either
            // happened before this run or waits for it.
            return v1_lifecycle::with_lock(fn () => self::execute($result, $afterstep ?? self::$afterstep), 5);
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'error_v1lifecyclebusy') {
                throw $e;
            }
            // Another lifecycle step holds the lock: wait for the next upgrade.
            $result->reason = 'busy';
            return $result;
        }
    }

    /**
     * The steps, under the lifecycle lock.
     *
     * @param \stdClass $result Filled in and returned
     * @param callable|null $afterstep See run_from_upgrade()
     * @return \stdClass
     */
    private static function execute(\stdClass $result, ?callable $afterstep): object {
        global $DB;

        // Another process may have dropped structures since this one cached
        // the schema metadata; decide on what is there now.
        $DB->reset_caches();
        $approval = self::approval();
        $done = self::resume($approval, $result);
        if ($done === null) {
            return $result;
        }
        // Resume() returns null whenever the approval is missing.
        assert($approval !== null);
        foreach (self::STEPS as $step) {
            if (in_array($step, $done, true)) {
                continue;
            }
            // Checked again immediately before each DROP: every structure not
            // yet dropped and the decision about the V1 activities must still
            // be exactly what was approved — a change anywhere stops the run
            // before anything else goes.
            $result->changed = v1_manifest::differences($approval);
            if ($result->changed !== []) {
                $result->reason = 'stale';
                return $result;
            }
            if (isset($approval->manifest->{$step})) {
                // The journal entry first: a crash after the DROP and before
                // the progress below leaves exactly this intent behind.
                v1_decommission_journal::open($approval, $step);
                self::drop($step);
                if (self::$afterdrop !== null) {
                    (self::$afterdrop)($step);
                }
                $result->dropped[] = $step;
            }
            $done[] = $step;
            v1_decommission_journal::close($done);
            if ($afterstep !== null) {
                $afterstep($step);
            }
        }
        // The end state is checked, not assumed: every structure gone. One
        // that is back (restored, re-created) stops the run before it is
        // recorded as done, so the upgrade cannot reach its savepoint with a
        // legacy source present (#37 AK3).
        $DB->reset_caches();
        $result->changed = v1_manifest::structures_back();
        if ($result->changed !== []) {
            $result->reason = 'stale';
            return $result;
        }
        v1_decommission_journal::finish();
        $result->executed = true;
        $result->reason = 'done';

        return $result;
    }

    /**
     * Where the run starts: nothing without an approval, nothing while
     * something blocks a removal not yet begun, and after an open intent
     * only what v1_decommission_journal::resolve() accepts.
     *
     * @param \stdClass|null $approval The approval
     * @param \stdClass $result Gets ->reason and ->changed when the run stops
     * @return string[]|null The steps done, null to stop
     */
    private static function resume(?\stdClass $approval, \stdClass $result): ?array {
        $done = self::progress();
        $intent = self::intent();
        $started = $done !== [] || $intent !== null;
        if ($approval === null) {
            // A removal under way without its approval cannot be checked
            // against anything: stop, drop nothing.
            $result->reason = $started ? 'stale' : 'noapproval';
            $result->changed = $started ? ['approval'] : [];
            return null;
        }
        if (!$started && v1_decommission_blockers::all() !== []) {
            $result->reason = 'blocked';
            return null;
        }
        if ($intent === null) {
            return $done;
        }
        $done = v1_decommission_journal::resolve($approval, $intent, $done, $result);
        if ($done === null) {
            $result->reason = 'stale';
        }

        return $done;
    }

    /**
     * Drop one structure.
     *
     * @param string $step A STEPS entry
     * @return void
     */
    private static function drop(string $step): void {
        global $DB;

        $dbman = $DB->get_manager();
        if ($step === 'elang.options') {
            $dbman->drop_field(new \xmldb_table('elang'), new \xmldb_field('options'));
        } else {
            $dbman->drop_table(new \xmldb_table($step));
        }
    }

    /**
     * The structures an approved run has dropped so far.
     *
     * @return string[]
     */
    public static function progress(): array {
        return v1_decommission_journal::progress();
    }

    /**
     * The open intent of a DROP under way (v1_decommission_journal::intent()).
     *
     * @return \stdClass|null With ->step, ->digest and ->structure
     */
    public static function intent(): ?object {
        return v1_decommission_journal::intent();
    }
}
