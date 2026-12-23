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

namespace mod_elang\local\domain;

/**
 * Manages the draft/publish lifecycle of exercise versions.
 *
 * An activity has at most one draft version at a time, where content edits
 * accumulate, and at most one published version, referenced by
 * elang.currentversionid, which is what learners attempt. Publishing never
 * modifies or removes an existing version: it creates a new published state
 * for the version being published and archives whichever version was
 * previously published. Existing attempts stay linked to the version they
 * were started on (see elang_attempt.versionid) and are therefore never
 * affected by a later publish.
 *
 * Concurrency: creating a draft and publishing are both serialised per
 * activity through a Moodle lock (see with_activity_lock()), in addition to
 * the delegated transaction each already used or now uses — a plain
 * transaction alone does not stop two concurrent requests under the default
 * READ COMMITTED isolation both reading "no draft exists yet" and both
 * creating one, or both reading the same "currently published" version and
 * both ending up marked published.
 *
 * The one-draft-per-activity invariant is maintained here rather than by a
 * database constraint: a partial unique index (unique elangid only where
 * status = draft) is not portable across PostgreSQL and MariaDB through XMLDB,
 * and a full unique (elangid, status) would wrongly forbid the several archived
 * versions an activity accumulates. Instead, get_or_create_draft() is the entry
 * point authoring uses: under the per-activity lock it reuses the existing draft
 * and only creates one when none exists. create_draft() is a lower-level
 * primitive that always inserts a new draft row and is used where no draft can
 * exist yet (V1 migration seeding the first draft, and tests); authoring flows
 * must not call it directly. As a safety net, get_or_create_draft() tolerates a
 * stray second draft (from a hand-crafted call) by returning the most recent one
 * rather than failing.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class version_manager {
    use transaction_trait;

    /** @var string A version being edited, not yet visible to learners. */
    public const STATUS_DRAFT = 'draft';

    /** @var string The version currently attempted by learners. */
    public const STATUS_PUBLISHED = 'published';

    /** @var string A formerly published version, superseded by a later publish. */
    public const STATUS_ARCHIVED = 'archived';

    /** @var int Seconds to wait for a per-activity lock before giving up. */
    private const LOCK_TIMEOUT = 5;

    /**
     * @var callable|null Instrumentation for the concurrency tests only: called
     *      with true right after the activity lock is taken and with false
     *      right before it is released, so a second process can be held at a
     *      barrier while this one holds the lock.
     */
    public static $onlock = null;

    /**
     * Return the current draft for an activity without creating one.
     *
     * Pages use this on GET so that merely opening the editor or the media
     * page never writes; a draft is created only by an explicit POST.
     *
     * @param int $elangid The activity id
     * @return \stdClass|null The newest draft, or null when there is none
     */
    public function get_draft(int $elangid): ?\stdClass {
        global $DB;

        $drafts = $DB->get_records(
            'elang_version',
            ['elangid' => $elangid, 'status' => self::STATUS_DRAFT],
            'id DESC',
            '*',
            0,
            1
        );

        return $drafts ? reset($drafts) : null;
    }

    /**
     * Return the current draft for an activity, creating one if none exists.
     *
     * @param int $elangid The activity id
     * @param int|null $userid Id to record as usermodified when a draft is created; defaults to the current user
     * @return \stdClass The draft elang_version record
     */
    public function get_or_create_draft(int $elangid, ?int $userid = null): \stdClass {
        global $DB;

        return $this->with_activity_lock($elangid, function () use ($DB, $elangid, $userid) {
            // Return the most recent draft if one exists. get_records(..., 1) is
            // used rather than get_record() so a stray second draft (only
            // reachable by calling create_draft() directly, against this class's
            // contract) yields the newest draft instead of throwing.
            $drafts = $DB->get_records(
                'elang_version',
                ['elangid' => $elangid, 'status' => self::STATUS_DRAFT],
                'id DESC',
                '*',
                0,
                1
            );
            if (!empty($drafts)) {
                return reset($drafts);
            }

            return $this->create_draft_locked($elangid, $userid);
        });
    }

    /**
     * Create a new draft version for an activity.
     *
     * Low-level entry point. It always inserts a new row and does NOT enforce
     * this class's "at most one draft per activity" invariant, so ordinary
     * application code must use get_or_create_draft() instead. It exists for the
     * two callers that legitimately need an unconditional draft: the one-way V1
     * migration, which creates the very first draft of a freshly migrated
     * activity, and test fixtures.
     *
     * Not part of the stable API; ordinary callers use get_or_create_draft().
     *
     * @param int $elangid The activity id
     * @param int|null $userid Id to record as usermodified; defaults to the current user
     * @return \stdClass The created elang_version record, including its new id
     */
    public function create_draft(int $elangid, ?int $userid = null): \stdClass {
        return $this->with_activity_lock($elangid, function () use ($elangid, $userid) {
            return $this->create_draft_locked($elangid, $userid);
        });
    }

    /**
     * Return the version currently published for an activity, if any.
     *
     * @param int $elangid The activity id
     * @return \stdClass|null The published elang_version record, or null if nothing is published yet
     */
    public function get_published(int $elangid): ?\stdClass {
        global $DB;

        $currentversionid = $DB->get_field('elang', 'currentversionid', ['id' => $elangid], MUST_EXIST);
        if (empty($currentversionid)) {
            return null;
        }

        // The pointer is only trusted when it names a published version of
        // this very activity. Anything else — a version of another activity
        // left behind by a broken restore, a draft, an archived version, a
        // deleted row — is treated as "nothing published": learners get no
        // exercise rather than someone else's.
        $version = $DB->get_record('elang_version', [
            'id' => $currentversionid,
            'elangid' => $elangid,
            'status' => self::STATUS_PUBLISHED,
        ]);
        if (!$version) {
            debugging(
                "mod_elang: activity $elangid points at version $currentversionid, which is not its published version; "
                    . 'treating the activity as unpublished',
                DEBUG_DEVELOPER
            );
            return null;
        }

        return $version;
    }

    /**
     * Whether an attempt is pinned to a version of its own activity.
     *
     * Attempts are only ever started on the published version and a restore
     * keeps only attempts whose version it mapped into the same activity, so
     * this holds for every attempt the plugin wrote. It is checked again where
     * an attempt's content is read, so that a row damaged outside the plugin
     * (a hand-edited table, a broken import) yields nothing rather than
     * another activity's transcript or solutions.
     *
     * @param \stdClass $attempt An elang_attempt record
     * @return bool True when the version belongs to the attempt's activity and is not a draft
     */
    public static function attempt_version_is_own(\stdClass $attempt): bool {
        global $DB;

        $own = $DB->record_exists_select(
            'elang_version',
            'id = :versionid AND elangid = :elangid AND status <> :draft',
            ['versionid' => (int) $attempt->versionid, 'elangid' => (int) $attempt->elangid, 'draft' => self::STATUS_DRAFT]
        );
        if (!$own) {
            debugging(
                "mod_elang: attempt {$attempt->id} of activity {$attempt->elangid} is pinned to version "
                    . "{$attempt->versionid}, which is not a version of that activity; refusing to read it",
                DEBUG_DEVELOPER
            );
        }

        return $own;
    }

    /**
     * Decide whether a user may receive a file from a version's media or poster area.
     *
     * Managers (mod/elang:manage) may fetch any version of this activity — draft,
     * published or archived — so the authoring tool can preview unpublished media.
     * A learner may fetch the published version's files, and an archived version's
     * files only while one of their own attempts is pinned to that exact version,
     * so an in-progress or finished attempt keeps rendering its original medium
     * after a newer version is published. Draft media is never served to a
     * non-manager, mirroring the version protection the attempt-bound read API
     * (get_attempt_exercise) enforces, so an unpublished upload cannot leak
     * through a guessed pluginfile URL. A version that does not belong to the
     * given activity is rejected outright.
     *
     * @param int $versionid The elang_version id taken from the file path
     * @param int $elangid The activity the file must belong to
     * @param \context $context The module context, for the capability check
     * @param int $userid The user requesting the file
     * @return bool True if the user is entitled to the file, false otherwise
     */
    public static function user_can_access_version_file(
        int $versionid,
        int $elangid,
        \context $context,
        int $userid
    ): bool {
        global $DB;

        $status = $DB->get_field('elang_version', 'status', ['id' => $versionid, 'elangid' => $elangid]);
        if ($status === false) {
            return false;
        }
        if (has_capability('mod/elang:manage', $context, $userid)) {
            return true;
        }
        if ($status === self::STATUS_PUBLISHED) {
            return true;
        }
        if ($status === self::STATUS_ARCHIVED) {
            return $DB->record_exists('elang_attempt', [
                'elangid' => $elangid,
                'userid' => $userid,
                'versionid' => $versionid,
            ]);
        }

        return false;
    }

    /**
     * Publish a version: mark it published, archive whichever version was
     * previously published for the same activity, and point elang.currentversionid
     * at it.
     *
     * Refuses to publish a version that is not currently a draft (already
     * published, already archived, or otherwise) — publishing is a one-way
     * transition per version, not an operation that can be repeated or run
     * against an unexpected state.
     *
     * There is no way to publish without validation. Every caller — the
     * authoring web service, the version-1 migration, test fixtures — goes
     * through the same three checks: the storable invariants
     * (content_validator), publishability (version_validator) and the media
     * policy (media_policy). A refused publish changes nothing: the draft stays
     * a draft and the activity keeps the version it had.
     *
     * The caller confirms the revision it reviewed ($expectedrevision, #43):
     * every change to the draft — cues, gaps, medium — bumps the revision, so
     * a publish confirms exactly the content and medium the author saw, and a
     * change from another tab in between refuses it instead of going live
     * unseen. -1 skips the check (internal callers such as the migration,
     * which hold the only reference to their own draft); the web service
     * refuses a negative token before it gets here (revision_token).
     *
     * @param int $versionid The elang_version id to publish
     * @param int|null $userid Id to record as usermodified; defaults to the current user
     * @param int $expectedrevision The draft revision the publisher confirms, or -1
     * @return \stdClass The published elang_version record
     * @throws \moodle_exception error_versionnotpublishable or a content/media error when the draft may not be published,
     *         error_draftrevisionmismatch when the draft changed since the given revision
     */
    public function publish(int $versionid, ?int $userid = null, int $expectedrevision = -1): \stdClass {
        global $DB, $USER;

        $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);

        $elangid = (int) $version->elangid;

        return $this->with_activity_lock($elangid, function () use ($DB, $USER, $versionid, $userid, $expectedrevision) {
            // Publishing archives the previous version, promotes this one and
            // repoints the activity. Half of that is a broken activity: an
            // archived previous version with nothing published in its place
            // leaves learners with no exercise at all.
            return $this->in_transaction(function () use ($DB, $USER, $versionid, $userid, $expectedrevision) {
                $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);
                if ($version->status !== self::STATUS_DRAFT) {
                    throw new \moodle_exception('error_versionnotadraft', 'mod_elang');
                }
                self::require_revision($version, $expectedrevision);

                $this->assert_publishable($version);

                $previous = $this->get_published($version->elangid);
                if ($previous && (int) $previous->id !== (int) $version->id) {
                    $DB->set_field('elang_version', 'status', self::STATUS_ARCHIVED, ['id' => $previous->id]);
                }

                $version->status = self::STATUS_PUBLISHED;
                $version->contenthash = $this->compute_content_hash($versionid);
                $version->usermodified = $userid ?? (int) $USER->id;
                $DB->update_record('elang_version', $version);

                $DB->set_field('elang', 'currentversionid', $version->id, ['id' => $version->elangid]);

                return $version;
            });
        });
    }

    /**
     * Throw unless a version may be given to learners: storable content,
     * publishable content and a medium the policy allows.
     *
     * Also used by restore for the version a backup marks as current.
     *
     * @param \stdClass $version The elang_version record
     * @return void
     * @throws \moodle_exception With the first or collected problems
     */
    public function assert_publishable(\stdClass $version): void {
        content_validator::assert_storable($this->load_version_content((int) $version->id));

        $problems = (new version_validator())->validate((int) $version->id);
        if (!empty($problems)) {
            throw new \moodle_exception('error_versionnotpublishable', 'mod_elang', '', implode(' ', $problems));
        }

        $cm = get_coursemodule_from_instance('elang', $version->elangid, 0, false, IGNORE_MISSING);
        $contextid = $cm ? (int) \context_module::instance($cm->id)->id : 0;
        media_policy::assert_version_media($version, $contextid);
    }

    /**
     * Replace a draft version's content wholesale with the supplied cues,
     * gaps, accepted answers and hints, and bump its revision counter.
     *
     * The authoring editor sends the draft's full current state, so the
     * existing content is deleted and re-inserted inside one transaction under
     * the activity lock. Only a draft can be edited; a published or archived
     * version is immutable. The caller may pass the revision it last saw in
     * $expectedrevision (a per-draft optimistic-concurrency token): if the
     * stored revision has moved on, another save committed in the meantime and
     * this one is refused so the editor reloads rather than silently clobbering
     * the other change. $expectedrevision of -1 (the default) saves
     * unconditionally — for internal callers only; a token from a request is
     * refused when negative (revision_token). Version-stable cuekey/gapkey identities are taken as
     * given from the payload; the editor generates them for new content and
     * echoes them back for existing content. Only the storable invariants are
     * checked here (content_validator): a half-finished draft is a legitimate
     * save, so publishability is only required at publish time (see publish()
     * / version_validator).
     *
     * @param int $versionid The draft elang_version id to overwrite
     * @param mixed[] $cues The full cue list, each with nested gaps/answers/hints
     * @param int $expectedrevision The revision the caller last saw, or -1 to save unconditionally
     * @return \stdClass The updated elang_version record, with its new revision
     */
    public function save_draft_content(int $versionid, array $cues, int $expectedrevision = -1): \stdClass {
        global $DB, $USER;

        $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);

        return $this->with_activity_lock(
            (int) $version->elangid,
            function () use ($DB, $USER, $versionid, $cues, $expectedrevision) {
                return $this->in_transaction(function () use ($DB, $USER, $versionid, $cues, $expectedrevision) {
                    $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);
                    if ($version->status !== self::STATUS_DRAFT) {
                        throw new \moodle_exception('error_versionnotadraft', 'mod_elang');
                    }
                    if ($expectedrevision >= 0 && (int) $version->revision !== $expectedrevision) {
                        throw new \moodle_exception('error_draftrevisionmismatch', 'mod_elang');
                    }

                    // Validated before anything is removed. The delete wipes the
                    // draft's whole content, so a payload rejected afterwards
                    // would leave the author with neither their old work nor
                    // their new — and a rejected payload is the ordinary case
                    // here, not an exceptional one. The transaction remains the
                    // backstop for a genuine database failure during the insert.
                    content_validator::assert_storable($cues);

                    $this->delete_version_content($versionid);
                    $this->insert_version_content($versionid, $cues);

                    $version->revision = (int) $version->revision + 1;
                    $version->usermodified = (int) $USER->id;
                    $DB->update_record('elang_version', $version);

                    return $version;
                });
            }
        );
    }

    /**
     * Save some of a draft's cues without touching the rest.
     *
     * The wholesale save cannot express what an editor needs when one cue is
     * contradictory and its neighbours are fine. Leaving the bad cue out of a
     * wholesale payload does not protect it — it deletes it, because the
     * wholesale save reads absence as removal. So absence has to stop meaning
     * anything, and removal has to be said out loud: a cue key not mentioned at
     * all keeps whatever the server already holds for it, and only the keys in
     * $removedcuekeys are deleted.
     *
     * That is the whole point of this method. An author who types an end time
     * before its start time has made one cue unsaveable; the sentence they
     * fixed in the cue above it should still reach the server, and the last
     * good version of the broken cue should still be there when they reload.
     *
     * Everything the wholesale save guards is guarded here too: the activity
     * lock, the transaction, the draft-only rule and the revision check. The
     * revision is bumped once for the whole call, so two editors still collide
     * cleanly rather than interleaving.
     *
     * @param int $versionid The draft version
     * @param mixed[] $cues Shaped cues to insert or replace, keyed by nothing in particular
     * @param mixed[] $removedcuekeys Cue keys to delete outright
     * @param int $expectedrevision Revision the caller believes it holds, or -1 to skip the check (internal callers only)
     * @return \stdClass The updated version record
     */
    public function save_draft_cues(
        int $versionid,
        array $cues,
        array $removedcuekeys = [],
        int $expectedrevision = -1
    ): \stdClass {
        global $DB, $USER;

        $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);

        return $this->with_activity_lock(
            (int) $version->elangid,
            function () use ($DB, $USER, $versionid, $cues, $removedcuekeys, $expectedrevision) {
                return $this->in_transaction(
                    function () use ($DB, $USER, $versionid, $cues, $removedcuekeys, $expectedrevision) {
                        $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);
                        if ($version->status !== self::STATUS_DRAFT) {
                            throw new \moodle_exception('error_versionnotadraft', 'mod_elang');
                        }
                        if ($expectedrevision >= 0 && (int) $version->revision !== $expectedrevision) {
                            throw new \moodle_exception('error_draftrevisionmismatch', 'mod_elang');
                        }

                        // Checked before anything is removed, for the same
                        // reason the wholesale save does it: a rejected payload
                        // must leave the draft as it was.
                        content_validator::assert_storable($cues);

                        $touched = array_map(static fn($cue) => (string) $cue['cuekey'], $cues);
                        $remove = array_values(array_unique(array_map('strval', $removedcuekeys)));

                        // A key that is both written and removed is a caller
                        // contradicting itself. Refusing beats guessing which
                        // half was meant.
                        $both = array_intersect($touched, $remove);
                        if (!empty($both)) {
                            throw new \coding_exception(
                                'A cue key cannot be saved and removed in the same call: '
                                    . implode(', ', $both)
                            );
                        }

                        // Replaced rather than updated in place: a cue owns its
                        // gaps, and those own their answers and hints, so
                        // working out which of them changed would be a second
                        // implementation of the same thing the insert already
                        // does correctly.
                        $this->delete_cues_by_key($versionid, array_merge($touched, $remove));
                        if (!empty($cues)) {
                            $this->insert_version_content($versionid, $cues);
                        }

                        // The delta was valid on its own; the version as a
                        // whole must still be inside the limits. The counts are
                        // the only rules a delta can break across cues (keys
                        // are unique by index), so only they are re-checked.
                        $this->assert_version_size($versionid);

                        $version->revision = (int) $version->revision + 1;
                        $version->usermodified = (int) $USER->id;
                        $DB->update_record('elang_version', $version);

                        return $version;
                    }
                );
            }
        );
    }

    /**
     * Delete the named cues of a version, children first.
     *
     * @param int $versionid The version owning the cues
     * @param mixed[] $cuekeys Cue keys to remove; unknown keys are ignored
     * @return void
     */
    private function delete_cues_by_key(int $versionid, array $cuekeys): void {
        global $DB;

        $cuekeys = array_values(array_unique(array_filter(
            array_map('strval', $cuekeys),
            static fn(string $key): bool => $key !== ''
        )));
        if (empty($cuekeys)) {
            return;
        }

        [$keyin, $keyparams] = $DB->get_in_or_equal($cuekeys);
        $cueids = $DB->get_fieldset_select(
            'elang_cue',
            'id',
            "versionid = ? AND cuekey $keyin",
            array_merge([$versionid], $keyparams)
        );
        $this->delete_cues($cueids);
    }

    /**
     * Delete every cue, gap, accepted answer and hint belonging to a version,
     * children first so no foreign key is ever left dangling. Used when a draft
     * is overwritten; a draft has no attempts, so no learner response can
     * reference the rows being removed.
     *
     * @param int $versionid The version whose content is removed
     * @return void No return value.
     */
    private function delete_version_content(int $versionid): void {
        global $DB;

        $this->delete_cues($DB->get_fieldset_select('elang_cue', 'id', 'versionid = ?', [$versionid]));
    }

    /**
     * Delete cues and everything below them — accepted answers and hints, then
     * gaps, then the cues — children first so no foreign key is ever left
     * dangling. Both ways of removing draft content end here, so the order is
     * written once.
     *
     * @param int[] $cueids Ids of the cues to remove; an empty list does nothing
     * @return void
     */
    private function delete_cues(array $cueids): void {
        global $DB;

        if (empty($cueids)) {
            return;
        }

        [$cuein, $cueparams] = $DB->get_in_or_equal($cueids);
        $gapids = $DB->get_fieldset_select('elang_gap', 'id', "cueid $cuein", $cueparams);
        if (!empty($gapids)) {
            [$gapin, $gapparams] = $DB->get_in_or_equal($gapids);
            $DB->delete_records_select('elang_gapanswer', "gapid $gapin", $gapparams);
            $DB->delete_records_select('elang_gaphint', "gapid $gapin", $gapparams);
        }
        $DB->delete_records_select('elang_gap', "cueid $cuein", $cueparams);
        $DB->delete_records_select('elang_cue', "id $cuein", $cueparams);
    }

    /**
     * Remove a version completely: its attempts and their responses, its
     * content, its media and poster files, and the version row itself.
     *
     * Only restore uses this, to take out a version the backup carried but the
     * content or media policy refuses. A published version is never removed
     * here unless the activity no longer points at it.
     *
     * @param int $versionid The version to remove
     * @param int $contextid The activity context holding its files, 0 if none
     * @return void
     */
    public function discard_version(int $versionid, int $contextid): void {
        global $DB;

        $this->in_transaction(function () use ($DB, $versionid, $contextid) {
            if (
                (int) $DB->get_field_sql(
                    'SELECT COUNT(1) FROM {elang} e JOIN {elang_version} v ON v.elangid = e.id
                  WHERE v.id = ? AND e.currentversionid = v.id',
                    [$versionid]
                ) > 0
            ) {
                throw new \coding_exception('The current version of an activity cannot be discarded');
            }
            $attemptids = $DB->get_fieldset_select('elang_attempt', 'id', 'versionid = ?', [$versionid]);
            if (!empty($attemptids)) {
                [$in, $params] = $DB->get_in_or_equal($attemptids);
                $DB->delete_records_select('elang_response', "attemptid $in", $params);
                $DB->delete_records_select('elang_attempt', "id $in", $params);
            }
            $this->delete_version_content($versionid);
            if ($contextid) {
                $this->clear_version_files($contextid, $versionid);
            }
            $DB->delete_records('elang_version', ['id' => $versionid]);
        });
    }

    /**
     * Insert a full cue list (with nested gaps, accepted answers and hints)
     * into a version from the shaped array the external layer provides. A gap's
     * maxlength of 0 and empty linkurl are stored as NULL, matching how the
     * rest of the plugin represents "unset" for those optional columns.
     *
     * @param int $versionid The version the content is attached to
     * @param mixed[] $cues The cue list, each with nested gaps/answers/hints
     * @return void No return value.
     */
    private function insert_version_content(int $versionid, array $cues): void {
        global $DB;

        foreach ($cues as $cue) {
            $cueid = $DB->insert_record('elang_cue', (object) [
                'versionid' => $versionid,
                'cuekey' => $cue['cuekey'],
                'sortorder' => $cue['sortorder'],
                'starttime' => $cue['starttime'],
                'endtime' => $cue['endtime'],
                'transcript' => $cue['transcript'],
                'transcriptformat' => $cue['transcriptformat'],
            ]);

            foreach ($cue['gaps'] as $gap) {
                $gapid = $DB->insert_record('elang_gap', (object) [
                    'cueid' => $cueid,
                    'gapkey' => $gap['gapkey'],
                    'sortorder' => $gap['sortorder'],
                    'charstart' => $gap['charstart'],
                    'charlength' => $gap['charlength'],
                    'solution' => $gap['solution'],
                    'gradingalgorithm' => $gap['gradingalgorithm'],
                    'maxlength' => (int) $gap['maxlength'] > 0 ? (int) $gap['maxlength'] : null,
                    'linkurl' => $gap['linkurl'] !== '' ? $gap['linkurl'] : null,
                ]);

                foreach ($gap['answers'] as $answer) {
                    $DB->insert_record('elang_gapanswer', (object) [
                        'gapid' => $gapid,
                        'sortorder' => $answer['sortorder'],
                        'answer' => $answer['answer'],
                        'isregex' => $answer['isregex'],
                    ]);
                }

                foreach ($gap['hints'] as $hint) {
                    $DB->insert_record('elang_gaphint', (object) [
                        'gapid' => $gapid,
                        'level' => $hint['level'],
                        'hinttype' => $hint['hinttype'],
                        'hinttext' => $hint['hinttext'],
                        'penalty' => $hint['penalty'],
                        'timecreated' => time(),
                    ]);
                }
            }
        }
    }

    /**
     * Throw when a version as stored exceeds the version budget: cues, gaps,
     * answer variants, hints, regex variants or characters of text. Run after a
     * delta save, whose payload alone cannot show what the rest of the version
     * already holds.
     *
     * @param int $versionid The version
     * @return void
     * @throws \moodle_exception error_contentlimit
     */
    private function assert_version_size(int $versionid): void {
        global $DB;

        $len = fn(string $field) => 'COALESCE(SUM(' . $DB->sql_length('COALESCE(' . $field . ", '')") . '), 0)';
        $cue = $DB->get_record_sql(
            'SELECT COUNT(c.id) AS n, ' . $len('c.transcript') . ' + ' . $len('c.cuekey') . ' AS chars
               FROM {elang_cue} c WHERE c.versionid = ?',
            [$versionid]
        );
        $gap = $DB->get_record_sql(
            'SELECT COUNT(g.id) AS n, ' . $len('g.solution') . ' + ' . $len('g.gapkey') . ' + ' . $len('g.linkurl') . ' AS chars
               FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid WHERE c.versionid = ?',
            [$versionid]
        );
        $answer = $DB->get_record_sql(
            'SELECT COUNT(a.id) AS n, COALESCE(SUM(a.isregex), 0) AS regex, ' . $len('a.answer') . ' AS chars
               FROM {elang_gapanswer} a JOIN {elang_gap} g ON g.id = a.gapid JOIN {elang_cue} c ON c.id = g.cueid
              WHERE c.versionid = ?',
            [$versionid]
        );
        $hint = $DB->get_record_sql(
            'SELECT COUNT(h.id) AS n, ' . $len('h.hinttext') . ' AS chars
               FROM {elang_gaphint} h JOIN {elang_gap} g ON g.id = h.gapid JOIN {elang_cue} c ON c.id = g.cueid
              WHERE c.versionid = ?',
            [$versionid]
        );
        if ((int) $cue->n > content_validator::MAX_CUES) {
            throw new \moodle_exception('error_contentlimit', 'mod_elang', '', (object) [
                'limit' => content_validator::MAX_CUES,
                'what' => get_string('limitname_cues', 'mod_elang'),
            ]);
        }
        content_validator::assert_totals([
            'gaps' => (int) $gap->n,
            'totalanswers' => (int) $answer->n,
            'totalhints' => (int) $hint->n,
            'regexanswers' => (int) $answer->regex,
            'contentchars' => (int) $cue->chars + (int) $gap->chars + (int) $answer->chars + (int) $hint->chars,
        ]);
    }

    /**
     * Set a draft version's medium: file (uploaded video/audio plus optional
     * poster), a direct url, an embeddable provider reference, or none.
     *
     * Only a draft can be changed. The medium is versioned like all other
     * content, so this writes to the version's own file areas (itemid = the
     * version id) and media columns, leaving other versions and their
     * in-progress attempts untouched. Whichever columns and file areas do not
     * belong to the chosen kind are cleared, so switching from a file to a url
     * (or to no medium) never leaves a stale upload behind. For file media the
     * caller supplies the ids of prepared draft file areas, which are saved
     * into the version's 'media' and 'poster' areas; the version is only marked
     * file-kind if a media file actually landed.
     *
     * Bound to the revision the caller saw (#43): under the activity lock the
     * stored revision has to equal $expectedrevision, and the change bumps it
     * — the same token cue saves and publishing use, so a medium never changes
     * under an editor or a publisher without them noticing. Files and columns
     * are written in one transaction.
     *
     * @param int $versionid The draft elang_version id
     * @param mixed[] $media The medium: kind, url, provider, providerref, mime,
     *        duration, and the mediadraftitemid/posterdraftitemid draft areas
     * @param int $expectedrevision The revision the caller last saw, or -1 to skip the check (internal callers)
     * @return \stdClass The updated elang_version record, with its new revision
     * @throws \moodle_exception error_draftrevisionmismatch, error_versionnotadraft or a media policy error
     */
    public function set_draft_media(int $versionid, array $media, int $expectedrevision = -1): \stdClass {
        global $DB;

        $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);

        return $this->with_activity_lock(
            (int) $version->elangid,
            fn() => $this->set_draft_media_locked($versionid, $media, $expectedrevision)
        );
    }

    /**
     * Set the medium of an activity's draft from a form that showed a given
     * state of the activity (#43): media.php.
     *
     * The form's token is the whole state it showed: the draft (or 0 for
     * none), that draft's revision (0 without a draft), and the published
     * version (or 0 for none). The draft alone is not enough: a form shown
     * without a draft would otherwise still match after someone else opened a
     * draft, changed it and published it — "no draft" again — and the stale
     * form would open a new draft from the newer published version with the
     * old form's medium. Published versions never change and each publish
     * publishes a newer draft, so the published id stands for everything the
     * form showed when there was no draft.
     *
     * Everything is compared under one activity lock, the same one every
     * draft change and every publish takes. A form that is stale — the draft
     * was published, discarded or replaced, a different version is published,
     * or the draft changed in another tab — is refused, and nothing is
     * written: no draft is opened, and the form's file draft areas are not
     * taken over. The page reloads with the current state.
     *
     * The token comes from a request, so a negative value is refused outright
     * as a token the page never issued (error_draftrevisionmismatch): -1,
     * the internal "skip the check", is not reachable from here. media.php
     * refuses such a token even earlier (media_form::submitted_token()), the
     * web services with invalid_parameter_exception (revision_token).
     *
     * @param int $elangid The activity
     * @param int $draftid The draft the form showed, 0 for none
     * @param int $expectedrevision The revision of that draft the form showed, 0 without a draft
     * @param int $publishedid The published version the form showed, 0 for none
     * @param mixed[] $media See set_draft_media()
     * @param int|null $userid Who creates a draft, if one is created; defaults to the current user
     * @return \stdClass The updated draft
     * @throws \moodle_exception error_draftchanged, error_draftrevisionmismatch (also for a negative token value)
     *         or a media policy error
     */
    public function set_activity_media(
        int $elangid,
        int $draftid,
        int $expectedrevision,
        int $publishedid,
        array $media,
        ?int $userid = null
    ): \stdClass {
        // The token comes from a request. A negative value is one this page
        // never issued — and -1 would skip the revision check of an existing
        // draft below — so it is refused before anything is read.
        if ($draftid < 0 || $expectedrevision < 0 || $publishedid < 0) {
            throw new \moodle_exception('error_draftrevisionmismatch', 'mod_elang');
        }

        return $this->with_activity_lock($elangid, function () use (
            $elangid,
            $draftid,
            $expectedrevision,
            $publishedid,
            $media,
            $userid
        ) {
            $current = $this->get_draft($elangid);
            $published = $this->get_published($elangid);
            if ((int) ($current->id ?? 0) !== $draftid || (int) ($published->id ?? 0) !== $publishedid) {
                throw new \moodle_exception('error_draftchanged', 'mod_elang');
            }
            if ($current !== null) {
                return $this->set_draft_media_locked((int) $current->id, $media, $expectedrevision);
            }
            // No draft has no revision but 0: anything else is a token this
            // page never issued.
            if ($expectedrevision !== 0) {
                throw new \moodle_exception('error_draftrevisionmismatch', 'mod_elang');
            }

            // A draft opened for this medium only exists with it: a refused
            // medium leaves no empty draft behind.
            return $this->in_transaction(function () use ($elangid, $media, $userid) {
                $draft = $this->create_draft_locked($elangid, $userid);

                return $this->set_draft_media_locked((int) $draft->id, $media, (int) $draft->revision);
            });
        });
    }

    /**
     * set_draft_media() under the activity lock the caller holds.
     *
     * @param int $versionid The draft
     * @param mixed[] $media The medium
     * @param int $expectedrevision The revision the caller saw, or -1
     * @return \stdClass The updated draft
     */
    private function set_draft_media_locked(int $versionid, array $media, int $expectedrevision): \stdClass {
        global $DB;

        // The policy runs first and on every channel (form, web service,
        // migration): what it returns is the only medium that can be stored.
        $normalised = media_policy::normalise($media);
        $kind = $normalised['kind'];

        // The stored columns and the file areas describe one medium between
        // them. A run that saved the files and then failed to update the
        // columns would leave a version claiming one kind of medium while
        // holding another.
        return $this->in_transaction(function () use ($DB, $versionid, $media, $normalised, $kind, $expectedrevision) {
            $version = $DB->get_record('elang_version', ['id' => $versionid], '*', MUST_EXIST);
            if ($version->status !== self::STATUS_DRAFT) {
                throw new \moodle_exception('error_versionnotadraft', 'mod_elang');
            }
            self::require_revision($version, $expectedrevision);

            $cm = get_coursemodule_from_instance('elang', $version->elangid, 0, false, MUST_EXIST);
            $contextid = (int) \context_module::instance($cm->id)->id;

            $version->mediakind = $kind !== '' ? $kind : null;
            $version->mediaurl = $normalised['url'];
            $version->mediaprovider = $normalised['provider'];
            $version->mediaproviderref = $normalised['providerref'];
            $version->mediamime = $normalised['mime'];
            $version->mediaduration = $normalised['duration'];

            if ($kind === 'file') {
                // Checked before anything is copied: a draft holding an
                // HTML page renamed to .mp4, two files, or more than the
                // course allows never reaches the version's areas.
                $maxbytes = media_policy::max_bytes((int) $cm->course);
                $mediadraftid = (int) ($media['mediadraftitemid'] ?? 0);
                $posterdraftid = (int) ($media['posterdraftitemid'] ?? 0);
                $mediatype = media_policy::check_draft_files($mediadraftid, $posterdraftid, $maxbytes);

                file_save_draft_area_files(
                    $mediadraftid,
                    $contextid,
                    'mod_elang',
                    'media',
                    $versionid,
                    media_policy::media_file_options($maxbytes)
                );
                file_save_draft_area_files(
                    $posterdraftid,
                    $contextid,
                    'mod_elang',
                    'poster',
                    $versionid,
                    media_policy::poster_file_options($maxbytes)
                );

                $mediafiles = get_file_storage()->get_area_files($contextid, 'mod_elang', 'media', $versionid, 'id', false);
                if (empty($mediafiles)) {
                    // An emptied upload means no medium; a poster on
                    // its own is not a medium either.
                    $this->clear_version_files($contextid, $versionid);
                    $version->mediakind = null;
                    $version->mediamime = null;
                    $version->mediaduration = null;
                } else {
                    $version->mediamime = $mediatype ?? media_policy::content_type(reset($mediafiles));
                }
            } else {
                // URL, provider and no medium carry no files at all.
                $this->clear_version_files($contextid, $versionid);
            }

            // A new medium is a new state of the draft: an editor or a
            // publisher still holding the previous revision is refused.
            $version->revision = (int) $version->revision + 1;
            $DB->update_record('elang_version', $version);

            return $version;
        });
    }

    /**
     * Refuse a change or a publish based on an older revision of the draft.
     *
     * @param \stdClass $version The draft as stored, read under the activity lock
     * @param int $expectedrevision The revision the caller saw, or -1 to skip the check
     * @return void
     * @throws \moodle_exception error_draftrevisionmismatch
     */
    private static function require_revision(\stdClass $version, int $expectedrevision): void {
        if ($expectedrevision >= 0 && (int) $version->revision !== $expectedrevision) {
            throw new \moodle_exception('error_draftrevisionmismatch', 'mod_elang');
        }
    }

    /**
     * Remove every media and poster file from a version's file areas. Used when
     * a version switches away from file-kind media so no stale upload remains.
     *
     * @param int $contextid The activity context id
     * @param int $versionid The version whose files (itemid) are removed
     * @return void No return value.
     */
    private function clear_version_files(int $contextid, int $versionid): void {
        $fs = get_file_storage();
        $fs->delete_area_files($contextid, 'mod_elang', 'media', $versionid);
        $fs->delete_area_files($contextid, 'mod_elang', 'poster', $versionid);
    }

    /**
     * Assemble a version's full authoring content — every cue with its gaps,
     * and each gap with its accepted answers and hints, INCLUDING solutions.
     * This is the manager-facing editor view and must never be sent to a
     * learner (get_attempt_cues is the masked, attempt-bound counterpart). The
     * shape mirrors save_draft_content()'s input exactly, so the editor can
     * load, edit and save the same structure round-trip. Rows are loaded in a
     * bounded number of queries (one per table) rather than one per cue or gap.
     *
     * @param int $versionid The elang_version id to read
     * @return array<int, array<string, mixed>> A list of cues, each with nested gaps, answers and hints
     */
    public function load_version_content(int $versionid): array {
        global $DB;

        $cues = $DB->get_records('elang_cue', ['versionid' => $versionid], 'sortorder ASC, id ASC');
        if (empty($cues)) {
            return [];
        }

        [$cuein, $cueparams] = $DB->get_in_or_equal(array_keys($cues));
        $gaps = $DB->get_records_select('elang_gap', "cueid $cuein", $cueparams, 'cueid ASC, sortorder ASC, id ASC');

        $answersbygap = [];
        $hintsbygap = [];
        if (!empty($gaps)) {
            [$gapin, $gapparams] = $DB->get_in_or_equal(array_keys($gaps));

            $answers = $DB->get_records_select('elang_gapanswer', "gapid $gapin", $gapparams, 'gapid ASC, sortorder ASC, id ASC');
            foreach ($answers as $answer) {
                $answersbygap[$answer->gapid][] = [
                    'sortorder' => (int) $answer->sortorder,
                    'answer' => (string) $answer->answer,
                    'isregex' => (int) $answer->isregex,
                ];
            }

            $hints = $DB->get_records_select('elang_gaphint', "gapid $gapin", $gapparams, 'gapid ASC, level ASC, id ASC');
            foreach ($hints as $hint) {
                $hintsbygap[$hint->gapid][] = [
                    'level' => (int) $hint->level,
                    'hinttype' => (string) $hint->hinttype,
                    'hinttext' => (string) ($hint->hinttext ?? ''),
                    'penalty' => (float) $hint->penalty,
                ];
            }
        }

        $gapsbycue = [];
        foreach ($gaps as $gap) {
            $gapsbycue[$gap->cueid][] = [
                'gapkey' => (string) $gap->gapkey,
                'sortorder' => (int) $gap->sortorder,
                'charstart' => (int) $gap->charstart,
                'charlength' => (int) $gap->charlength,
                'solution' => (string) $gap->solution,
                'gradingalgorithm' => (string) $gap->gradingalgorithm,
                'maxlength' => $gap->maxlength !== null ? (int) $gap->maxlength : 0,
                'linkurl' => (string) ($gap->linkurl ?? ''),
                'answers' => $answersbygap[$gap->id] ?? [],
                'hints' => $hintsbygap[$gap->id] ?? [],
            ];
        }

        $result = [];
        foreach ($cues as $cue) {
            $result[] = [
                'cuekey' => (string) $cue->cuekey,
                'sortorder' => (int) $cue->sortorder,
                'starttime' => (int) $cue->starttime,
                'endtime' => (int) $cue->endtime,
                'transcript' => (string) $cue->transcript,
                'transcriptformat' => (int) $cue->transcriptformat,
                'gaps' => $gapsbycue[$cue->id] ?? [],
            ];
        }

        return $result;
    }

    /**
     * Compute a deterministic content hash over a version's cues, gaps,
     * accepted answers and grading algorithms.
     *
     * Used as the cache key for rendered worksheets and player payloads.
     * Hashes the JSON encoding of a single canonical structure rather than
     * fields concatenated with chosen delimiters, so content that happens to
     * contain those delimiters cannot produce an ambiguous pre-hash string
     * (two different exercises hashing alike). Includes
     * the media columns, cues, gaps, accepted answers, grading algorithms,
     * maxlength, linkurl, transcriptformat AND the gaps' hints (level, type,
     * text, penalty) — a hint change affects how a gap is solved and scored,
     * so it must invalidate the cache. The bytes of file-kind media and poster
     * images are folded in via their stored content hashes, so swapping a
     * medium changes the hash. Timestamps and row ids are deliberately
     * excluded.
     *
     * Loads cues, gaps, answers and hints in a bounded number of queries (one
     * per table, scoped by IN-lists derived from the previous query's ids)
     * rather than one query per cue or gap, so the cost stays closer to
     * constant in the number of queries rather than growing with the cue count.
     *
     * @param int $versionid The elang_version id
     * @return string A SHA-256 hash of the normalised content
     */
    public function compute_content_hash(int $versionid): string {
        global $DB;

        $media = $DB->get_record(
            'elang_version',
            ['id' => $versionid],
            'elangid, mediakind, mediaurl, mediaprovider, mediaproviderref, mediamime, mediaduration',
            MUST_EXIST
        );

        // The content hash folds in the bytes of file-kind media and poster
        // images via their stored content hashes, so a swapped video or poster
        // invalidates cached worksheets and player payloads. Resolve the
        // activity context that owns those files. The activity may have no
        // course module yet (for example a migration that inserts an elang row
        // directly, as v1_media_migrator also tolerates); with no module there
        // is no file context and hence no files to fold in.
        $cm = get_coursemodule_from_instance('elang', (int) $media->elangid, 0, false, IGNORE_MISSING);
        $contextid = $cm ? (int) \context_module::instance($cm->id)->id : 0;

        $cues = $DB->get_records('elang_cue', ['versionid' => $versionid], 'sortorder ASC, id ASC');

        $gapsbycue = [];
        $answersbygap = [];
        $hintsbygap = [];
        if (!empty($cues)) {
            [$cueinsql, $cueinparams] = $DB->get_in_or_equal(array_keys($cues));
            $gaps = $DB->get_records_select(
                'elang_gap',
                "cueid $cueinsql",
                $cueinparams,
                'cueid ASC, sortorder ASC, id ASC'
            );
            foreach ($gaps as $gap) {
                $gapsbycue[$gap->cueid][] = $gap;
            }

            if (!empty($gaps)) {
                [$gapinsql, $gapinparams] = $DB->get_in_or_equal(array_keys($gaps));
                $answers = $DB->get_records_select(
                    'elang_gapanswer',
                    "gapid $gapinsql",
                    $gapinparams,
                    'gapid ASC, sortorder ASC, id ASC'
                );
                foreach ($answers as $answer) {
                    $answersbygap[$answer->gapid][] = $answer;
                }

                $hints = $DB->get_records_select(
                    'elang_gaphint',
                    "gapid $gapinsql",
                    $gapinparams,
                    'gapid ASC, level ASC, id ASC'
                );
                foreach ($hints as $hint) {
                    $hintsbygap[$hint->gapid][] = $hint;
                }
            }
        }

        // Build a single canonical structure and hash its JSON encoding, rather
        // than concatenating fields with chosen delimiters that content could
        // itself contain and so collide. Hints are included — their type,
        // text and penalty all affect how a gap is solved and scored, so a
        // change to any of them must invalidate a cached worksheet or player
        // payload. Media columns and the media/poster files (by stored content
        // hash) are folded in for the same reason. Timestamps and row ids are
        // deliberately excluded.
        $content = [
            'media' => [
                'kind' => (string) $media->mediakind,
                'url' => (string) $media->mediaurl,
                'provider' => (string) $media->mediaprovider,
                'providerref' => (string) $media->mediaproviderref,
                'mime' => (string) $media->mediamime,
                'duration' => (string) $media->mediaduration,
                'files' => $contextid ? $this->hash_area_files($contextid, 'media', $versionid) : [],
                'poster' => $contextid ? $this->hash_area_files($contextid, 'poster', $versionid) : [],
            ],
            'cues' => [],
        ];

        foreach ($cues as $cue) {
            $cueentry = [
                'cuekey' => (string) $cue->cuekey,
                'starttime' => (int) $cue->starttime,
                'endtime' => (int) $cue->endtime,
                'transcript' => (string) $cue->transcript,
                'transcriptformat' => (int) $cue->transcriptformat,
                'gaps' => [],
            ];

            foreach ($gapsbycue[$cue->id] ?? [] as $gap) {
                $gapentry = [
                    'gapkey' => (string) $gap->gapkey,
                    'charstart' => (int) $gap->charstart,
                    'charlength' => (int) $gap->charlength,
                    'solution' => (string) $gap->solution,
                    'gradingalgorithm' => (string) $gap->gradingalgorithm,
                    'maxlength' => $gap->maxlength === null ? null : (int) $gap->maxlength,
                    'linkurl' => (string) $gap->linkurl,
                    'answers' => [],
                    'hints' => [],
                ];

                foreach ($answersbygap[$gap->id] ?? [] as $answer) {
                    $gapentry['answers'][] = [
                        'answer' => (string) $answer->answer,
                        'isregex' => (int) $answer->isregex,
                    ];
                }

                foreach ($hintsbygap[$gap->id] ?? [] as $hint) {
                    $gapentry['hints'][] = [
                        'level' => (int) $hint->level,
                        'hinttype' => (string) $hint->hinttype,
                        'hinttext' => (string) $hint->hinttext,
                        'penalty' => (float) $hint->penalty,
                    ];
                }

                $cueentry['gaps'][] = $gapentry;
            }

            $content['cues'][] = $cueentry;
        }

        return hash('sha256', json_encode($content, JSON_THROW_ON_ERROR));
    }

    /**
     * Normalise one file area of a version into a deterministic list of file
     * descriptors for the content hash. Each entry carries the file's path,
     * name, size and stored content hash — the bytes themselves are never
     * re-read, and directory placeholders are skipped. Ordering by path then
     * name keeps the result stable across calls and databases.
     *
     * @param int $contextid The activity context id owning the files
     * @param string $filearea The file area to read (media or poster)
     * @param int $itemid The version id used as the file itemid
     * @return array<int, array<string, int|string>> A list of [path, name, size, contenthash] associative arrays
     */
    private function hash_area_files(int $contextid, string $filearea, int $itemid): array {
        $fs = get_file_storage();
        $files = $fs->get_area_files($contextid, 'mod_elang', $filearea, $itemid, 'filepath, filename', false);

        $list = [];
        foreach ($files as $file) {
            $list[] = [
                'path' => $file->get_filepath(),
                'name' => $file->get_filename(),
                'size' => (int) $file->get_filesize(),
                'contenthash' => $file->get_contenthash(),
            ];
        }

        return $list;
    }

    /**
     * Create a new draft version for an activity, assuming the caller
     * already holds the activity's lock.
     *
     * Copy-on-write: when the activity already has a published version, the
     * draft branches from it — its grading settings, media columns, cues,
     * gaps, accepted answers, hints and media/poster files are deep-copied so
     * that editing produces a new version that starts as a faithful copy of
     * what learners currently see, while their in-progress attempts stay on
     * the version they began. Version-stable keys (cuekey/gapkey) are
     * preserved, so the same logical cue or gap keeps its identity across
     * versions. When there is no published version yet (a brand-new activity,
     * or the first version built during V1 migration) the draft starts empty
     * and its grading settings come from the activity defaults instead.
     *
     * @param int $elangid The activity id
     * @param int|null $userid Id to record as usermodified; defaults to the current user
     * @return \stdClass The created elang_version record, including its new id
     */
    private function create_draft_locked(int $elangid, ?int $userid = null): \stdClass {
        global $DB, $USER;

        // The row, its copied content and its copied files are one draft.
        // A version created without the content it was branched from is a
        // draft an author would silently start from nothing.
        return $this->in_transaction(function () use ($DB, $USER, $elangid, $userid) {
            $nextnumber = (int) $DB->get_field_sql(
                'SELECT COALESCE(MAX(versionnumber), 0) + 1 FROM {elang_version} WHERE elangid = ?',
                [$elangid]
            );

            $source = $this->get_published($elangid);

            $draft = new \stdClass();
            $draft->elangid = $elangid;
            $draft->versionnumber = $nextnumber;
            $draft->status = self::STATUS_DRAFT;
            $draft->contenthash = '';
            $draft->revision = 1;
            if ($source) {
                // Branch from the published version: carry over its grading
                // settings and media description. The content and files are copied
                // below, after the row exists to own them.
                $draft->language = $source->language;
                $draft->jarothreshold = $source->jarothreshold;
                $draft->mediakind = $source->mediakind;
                $draft->mediaurl = $source->mediaurl;
                $draft->mediaprovider = $source->mediaprovider;
                $draft->mediaproviderref = $source->mediaproviderref;
                $draft->mediamime = $source->mediamime;
                $draft->mediaduration = $source->mediaduration;
            } else {
                // No version to branch from: seed the grading settings from the
                // activity's current values (see elang_add_instance) and leave the
                // draft empty for the caller to fill.
                $elang = $DB->get_record('elang', ['id' => $elangid], 'language, jarothreshold', MUST_EXIST);
                $draft->language = $elang->language;
                $draft->jarothreshold = $elang->jarothreshold;
            }
            $draft->usermodified = $userid ?? (int) $USER->id;
            $draft->timecreated = time();
            $draft->id = $DB->insert_record('elang_version', $draft);

            if ($source) {
                $this->copy_version_content((int) $source->id, (int) $draft->id);
                $this->copy_version_files($elangid, (int) $source->id, (int) $draft->id);
            }

            return $draft;
        });
    }

    /**
     * Deep-copy every cue, gap, accepted answer and hint from one version to
     * another, preserving all content fields including the version-stable
     * cuekey/gapkey identities. Only row ids and the parent foreign keys are
     * reassigned; the source version is left untouched.
     *
     * @param int $sourceversionid The version to copy content from
     * @param int $draftversionid The draft version to copy content into
     * @return void No return value.
     */
    private function copy_version_content(int $sourceversionid, int $draftversionid): void {
        global $DB;

        $cues = $DB->get_records('elang_cue', ['versionid' => $sourceversionid], 'sortorder ASC, id ASC');
        if (empty($cues)) {
            return;
        }

        // Read the whole source subtree up front — all gaps, all answers, all
        // hints — in one query each, grouped by parent id. Copying a published
        // version into a new draft then costs four reads regardless of size,
        // rather than one read per cue and two per gap. The inserts stay
        // per-row because each child needs its freshly inserted parent's id.
        [$cuein, $cueparams] = $DB->get_in_or_equal(array_keys($cues));
        $gapsbycue = [];
        $gaps = $DB->get_records_select('elang_gap', "cueid $cuein", $cueparams, 'cueid ASC, sortorder ASC, id ASC');
        foreach ($gaps as $gap) {
            $gapsbycue[(int) $gap->cueid][] = $gap;
        }

        $answersbygap = [];
        $hintsbygap = [];
        if (!empty($gaps)) {
            [$gapin, $gapparams] = $DB->get_in_or_equal(array_keys($gaps));
            $answers = $DB->get_records_select(
                'elang_gapanswer',
                "gapid $gapin",
                $gapparams,
                'gapid ASC, sortorder ASC, id ASC'
            );
            foreach ($answers as $answer) {
                $answersbygap[(int) $answer->gapid][] = $answer;
            }

            $hints = $DB->get_records_select('elang_gaphint', "gapid $gapin", $gapparams, 'gapid ASC, level ASC, id ASC');
            foreach ($hints as $hint) {
                $hintsbygap[(int) $hint->gapid][] = $hint;
            }
        }

        foreach ($cues as $cue) {
            $sourcecueid = (int) $cue->id;
            unset($cue->id);
            $cue->versionid = $draftversionid;
            $newcueid = $DB->insert_record('elang_cue', $cue);

            foreach ($gapsbycue[$sourcecueid] ?? [] as $gap) {
                $sourcegapid = (int) $gap->id;
                unset($gap->id);
                $gap->cueid = $newcueid;
                $newgapid = $DB->insert_record('elang_gap', $gap);

                foreach ($answersbygap[$sourcegapid] ?? [] as $answer) {
                    unset($answer->id);
                    $answer->gapid = $newgapid;
                    $DB->insert_record('elang_gapanswer', $answer);
                }

                foreach ($hintsbygap[$sourcegapid] ?? [] as $hint) {
                    unset($hint->id);
                    $hint->gapid = $newgapid;
                    $DB->insert_record('elang_gaphint', $hint);
                }
            }
        }
    }

    /**
     * Copy a version's media and poster files into another version's file
     * areas at itemid = the target version id, in the same activity context.
     * Mirrors v1_media_migrator: with no course module there is no file
     * context, so there is nothing to copy.
     *
     * @param int $elangid The activity that owns the file context
     * @param int $sourceversionid The version whose files are copied (source itemid)
     * @param int $draftversionid The draft version the files are copied to (target itemid)
     * @return void No return value.
     */
    private function copy_version_files(int $elangid, int $sourceversionid, int $draftversionid): void {
        $cm = get_coursemodule_from_instance('elang', $elangid, 0, false, IGNORE_MISSING);
        if (!$cm) {
            return;
        }

        $contextid = (int) \context_module::instance($cm->id)->id;
        $fs = get_file_storage();

        foreach (['media', 'poster'] as $area) {
            $files = $fs->get_area_files($contextid, 'mod_elang', $area, $sourceversionid, 'id', false);
            foreach ($files as $file) {
                $fs->create_file_from_storedfile([
                    'contextid' => $contextid,
                    'component' => 'mod_elang',
                    'filearea' => $area,
                    'itemid' => $draftversionid,
                    'filepath' => $file->get_filepath(),
                    'filename' => $file->get_filename(),
                ], $file);
            }
        }
    }

    /**
     * Run a callback while holding a Moodle lock scoped to one activity's
     * version lifecycle (draft creation and publishing), releasing it
     * afterwards regardless of outcome.
     *
     * @param int $elangid The activity id
     * @param callable $callback The critical section to run while the lock is held
     * @return mixed Whatever $callback returns
     */
    private function with_activity_lock(int $elangid, callable $callback) {
        $lockfactory = \core\lock\lock_config::get_lock_factory('mod_elang');
        $lock = $lockfactory->get_lock("version_lifecycle_{$elangid}", self::LOCK_TIMEOUT);
        if (!$lock instanceof \core\lock\lock) {
            throw new \moodle_exception('error_couldnotobtainlock', 'mod_elang');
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
}
