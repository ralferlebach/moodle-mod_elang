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
 * Verification and sign-off of migrated V1 activities (#36).
 *
 * A sign-off is a decision about one reviewed state, not about an activity
 * in general. record_verification() runs v1_verifier, records its findings
 * and the digest of what was compared (v1_lifecycle::digest()); approve()
 * accepts exactly that digest, recomputes it under the lifecycle lock and
 * refuses when anything has changed since — a republished version, edited
 * legacy rows, different findings — or when nothing was ever verified.
 *
 * Findings do not block a sign-off, because judging that a handful of
 * cosmetic differences are acceptable is the point of a human review; but
 * accepting findings is an explicit exception the caller has to ask for,
 * and the number accepted is recorded (elang.v1discrepancies).
 *
 * Only activities with V1 provenance (elang.v1state, see v1_lifecycle) are
 * listed, verified or approved. A native V2 activity is refused with the
 * same error as an unmigrated one, whatever its currentversionid says.
 *
 * Decommissioning reads the approved state (v1_decommission_blockers::all()).
 * Once a recorded removal of the legacy data has begun and is not finished
 * (v1_decommission_journal::in_progress()), the states are frozen: verification
 * and sign-off are refused, because the rest of the removal is checked
 * against exactly the decisions that were approved (#37 AK4).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_signoff {
    /** @var string[] States that wait for a sign-off. */
    public const AWAITING = [v1_lifecycle::STATE_MIGRATED, v1_lifecycle::STATE_VERIFIED];

    /** @var string[] States that count as migrated. */
    public const MIGRATED = [v1_lifecycle::STATE_MIGRATED, v1_lifecycle::STATE_VERIFIED, v1_lifecycle::STATE_APPROVED];

    /**
     * Verify a migrated activity and record what was verified.
     *
     * Missing legacy rows are a finding, not an error: there is then nothing
     * left to compare against, and only an explicit exception can approve it.
     *
     * @param int $elangid The activity
     * @return object{elangid: int, discrepancies: string[], digest: string}
     * @throws \moodle_exception When the activity has no migrated V1 state, a removal of the legacy
     *         data is under way or its data has no canonical form (error_v1digestencoding)
     */
    public static function record_verification(int $elangid): object {
        return v1_lifecycle::with_lock(function () use ($elangid) {
            global $DB;

            self::require_no_removal_under_way();
            self::require_state($elangid, self::MIGRATED);
            $findings = self::findings($elangid);
            $digest = v1_lifecycle::digest($elangid, $findings);
            $update = (object) [
                'id' => $elangid,
                'v1digest' => $digest,
                'v1discrepancies' => count($findings),
                'v1state' => v1_lifecycle::STATE_VERIFIED,
            ];
            // An approved activity stays approved only while the sign-off
            // still covers what is there now (#36 AK3). If the migrated
            // version or the V1 source changed, it needs a new, explicit
            // sign-off; the earlier decision stays recorded in
            // v1approveddigest, the approver fields and the event log.
            $approved = $DB->get_field('elang', 'v1approveddigest', ['id' => $elangid]);
            if (
                v1_lifecycle::state($elangid) === v1_lifecycle::STATE_APPROVED && $approved !== false && $approved !== null
                    && hash_equals((string) $approved, $digest)
            ) {
                unset($update->v1state);
            }
            $DB->update_record('elang', $update);

            return (object) [
                'elangid' => $elangid,
                'discrepancies' => v1_verifier::render($findings),
                'digest' => $digest,
            ];
        });
    }

    /**
     * The review digest of a migrated activity as its data stands now, or
     * null when it cannot be reviewed (not migrated). Read-only.
     *
     * @param int $elangid The activity
     * @return string|null
     */
    public static function current_digest(int $elangid): ?string {
        if (!in_array(v1_lifecycle::state($elangid), self::MIGRATED, true)) {
            return null;
        }

        return self::current_review($elangid)->digest;
    }

    /**
     * What a sign-off would compare against right now — findings and digest —
     * computed without writing anything, for the review page.
     *
     * @param int $elangid The activity
     * @return object{elangid: int, discrepancies: string[], digest: string}
     * @throws \moodle_exception When the activity has no migrated V1 state
     */
    public static function current_review(int $elangid): object {
        self::require_state($elangid, self::MIGRATED);
        $findings = self::findings($elangid);

        return (object) [
            'elangid' => $elangid,
            'discrepancies' => v1_verifier::render($findings),
            'digest' => v1_lifecycle::digest($elangid, $findings),
        ];
    }

    /**
     * Sign off the verified state with the given digest.
     *
     * Atomic: the state, the digest comparison and the write happen under
     * the lifecycle lock in one transaction, so of two parallel sign-offs one
     * succeeds and the other finds the activity approved; a failure leaves
     * the activity as it was.
     *
     * Findings are approvable only as an explicit exception: the reviewer
     * states how many differences they accepted, and that number has to be
     * the number the verification found — accepting "some" is not accepting
     * these.
     *
     * @param int $elangid The activity
     * @param int $userid Who signs off
     * @param string $digest The digest the reviewer saw (record_verification())
     * @param int $acceptedfindings How many findings the reviewer accepted as an exception
     * @param callable|null $beforecommit Instrumentation only: called after the write and before
     *        the commit, so a test can prove that a failure there leaves nothing behind
     * @return void
     * @throws \moodle_exception When the activity is not verified, the digest is stale,
     *         findings exist and were not explicitly accepted or a removal of the legacy data is under way
     */
    public static function approve(
        int $elangid,
        int $userid,
        string $digest,
        int $acceptedfindings = 0,
        ?callable $beforecommit = null
    ): void {
        v1_lifecycle::with_lock(function () use ($elangid, $userid, $digest, $acceptedfindings, $beforecommit) {
            global $DB;

            $transaction = $DB->start_delegated_transaction();
            try {
                self::require_no_removal_under_way();
                $discrepancies = self::reviewed_findings($elangid, $digest);
                if ($discrepancies !== [] && $acceptedfindings !== count($discrepancies)) {
                    throw new \moodle_exception('error_v1findingsnotaccepted', 'mod_elang', '', count($discrepancies));
                }
                self::record_approval($elangid, $userid, $digest, count($discrepancies));
                if ($beforecommit !== null) {
                    $beforecommit();
                }
                $transaction->allow_commit();
            } catch (\Throwable $e) {
                // Rethrows: nothing of a refused or failed sign-off is kept.
                $transaction->rollback($e);
            }
        });
    }

    /**
     * The findings of the review a sign-off refers to, after proving that
     * this review is the current one.
     *
     * @param int $elangid The activity
     * @param string $digest The digest the reviewer saw
     * @return array<int, array<string, mixed>> The findings of that review, language-independent
     * @throws \moodle_exception When the activity is approved, not verified or the digest is stale
     */
    private static function reviewed_findings(int $elangid, string $digest): array {
        global $DB;

        $elang = $DB->get_record('elang', ['id' => $elangid], 'id, v1state, v1digest', MUST_EXIST);
        if ($elang->v1state === v1_lifecycle::STATE_APPROVED) {
            throw new \moodle_exception('error_v1alreadyapproved', 'mod_elang', '', $elangid);
        }
        if ($elang->v1state === v1_lifecycle::STATE_MIGRATED) {
            // Migrated but never verified: nothing was reviewed.
            throw new \moodle_exception('error_v1stalereview', 'mod_elang', '', $elangid);
        }
        self::require_state($elangid, [v1_lifecycle::STATE_VERIFIED]);
        $discrepancies = self::findings($elangid);
        $current = v1_lifecycle::digest($elangid, $discrepancies);
        if ($digest === '' || !hash_equals((string) $elang->v1digest, $digest) || !hash_equals($current, $digest)) {
            throw new \moodle_exception('error_v1stalereview', 'mod_elang', '', $elangid);
        }

        return $discrepancies;
    }

    /**
     * Write the sign-off and its audit event (delivered only on commit).
     *
     * @param int $elangid The activity
     * @param int $userid Who signs off
     * @param string $digest The approved digest
     * @param int $discrepancies How many findings were accepted
     * @return void
     */
    private static function record_approval(int $elangid, int $userid, string $digest, int $discrepancies): void {
        global $DB;

        $DB->update_record('elang', (object) [
            'id' => $elangid,
            'v1state' => v1_lifecycle::STATE_APPROVED,
            'v1approveddigest' => $digest,
            'v1discrepancies' => $discrepancies,
            'migrationapproveduserid' => $userid,
            'migrationapprovedtime' => time(),
        ]);
        // Every real activity has a course module; an orphaned row is still
        // logged, at site level.
        $cm = get_coursemodule_from_instance('elang', $elangid, 0, false, IGNORE_MISSING);
        \mod_elang\event\v1_migration_approved::create([
            'context' => $cm ? \context_module::instance($cm->id) : \context_system::instance(),
            'objectid' => $elangid,
            'userid' => $userid,
            'other' => ['digest' => $digest, 'discrepancies' => $discrepancies],
        ])->trigger();
    }

    /**
     * Whether an activity has been signed off.
     *
     * @param int $elangid The activity
     * @return bool
     */
    public static function is_approved(int $elangid): bool {
        return v1_lifecycle::state($elangid) === v1_lifecycle::STATE_APPROVED;
    }

    /**
     * The sign-off status of one activity, for the admin page.
     *
     * @param int $elangid The activity
     * @return object{elangid: int, state: ?string, migrated: bool, approved: bool,
     *         approveduserid: ?int, approvedtime: ?int, digest: ?string, discrepancies: ?int}
     * @throws \dml_missing_record_exception if the activity does not exist
     */
    public static function get_status(int $elangid): object {
        global $DB;

        $elang = $DB->get_record('elang', ['id' => $elangid], '*', MUST_EXIST);
        $state = v1_lifecycle::state($elangid);

        return (object) [
            'elangid' => $elangid,
            'state' => $state,
            'migrated' => in_array($state, self::MIGRATED, true),
            'approved' => $state === v1_lifecycle::STATE_APPROVED,
            'approveduserid' => $elang->migrationapproveduserid !== null ? (int) $elang->migrationapproveduserid : null,
            'approvedtime' => $elang->migrationapprovedtime !== null ? (int) $elang->migrationapprovedtime : null,
            'digest' => $elang->v1digest !== null ? (string) $elang->v1digest : null,
            'approveddigest' => $elang->v1approveddigest !== null ? (string) $elang->v1approveddigest : null,
            'discrepancies' => $elang->v1discrepancies !== null ? (int) $elang->v1discrepancies : null,
        ];
    }

    /**
     * Migrated V1 activities still waiting for a sign-off.
     *
     * @param int $limit The maximum number of ids to return, or 0 for all.
     * @return int[] elang ids, ascending
     */
    public static function pending_approval_ids(int $limit = 0): array {
        return v1_lifecycle::ids_in_states(self::AWAITING, $limit);
    }

    /**
     * How many migrated V1 activities are still waiting for a sign-off.
     *
     * @return int
     */
    public static function count_pending_approval(): int {
        return v1_lifecycle::count_in_states(self::AWAITING);
    }

    /**
     * Refuse while a recorded removal of the legacy data has begun and is
     * not finished.
     *
     * @return void
     * @throws \moodle_exception error_v1removalinprogress
     */
    private static function require_no_removal_under_way(): void {
        if (v1_decommission_journal::in_progress()) {
            throw new \moodle_exception('error_v1removalinprogress', 'mod_elang');
        }
    }

    /**
     * Refuse an activity outside the given states — native V2 activities
     * included, whose state is null.
     *
     * @param int $elangid The activity
     * @param string[] $states Accepted states
     * @return void
     * @throws \moodle_exception
     */
    private static function require_state(int $elangid, array $states): void {
        if (!in_array(v1_lifecycle::state($elangid), $states, true)) {
            throw new \moodle_exception('error_v1notmigrated', 'mod_elang', '', $elangid);
        }
    }

    /**
     * The verifier's findings for an activity, a missing source included,
     * in their language-independent form (v1_verifier::finding()): they enter
     * the review digest, which must not depend on who looked in which
     * language (#46).
     *
     * @param int $elangid The activity
     * @return array<int, array<string, mixed>>
     */
    private static function findings(int $elangid): array {
        global $DB;

        // The verifier compares against the V1 cues; without them there is no
        // source to compare with, whatever else is left.
        if (!v1_lifecycle::has_legacy_table('elang_cues') || !$DB->record_exists('elang_cues', ['id_elang' => $elangid])) {
            return [v1_verifier::finding('verify_nosource')];
        }

        return (new v1_verifier())->verify_activity($elangid)->findings;
    }
}
