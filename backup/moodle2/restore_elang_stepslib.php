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

/**
 * Restore structure step for mod_elang.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_elang\local\domain\content_validator;
use mod_elang\local\domain\media_policy;
use mod_elang\local\domain\version_manager;
use mod_elang\local\domain\version_validator;
use mod_elang\local\domain\restored_attempts;

/**
 * Structure step to restore one elang activity.
 *
 * A backup is input from outside: it may come from another site, an older
 * release, or have been edited by hand. Nothing in it is trusted because it is
 * well-formed XML. The rules, documented in docs/dev/restore.md:
 *
 *  - Old ids are only ever mapping input. The activity's current-version
 *    pointer is written as empty first and set at the end, and only to a
 *    version this restore created for this activity. A missing mapping leaves
 *    the activity unpublished; a foreign id is never adopted.
 *  - Every restored version passes the same checks as the authoring channels:
 *    the storable invariants (content_validator), the media policy, and for
 *    regular-expression answers the mod/elang:useregex capability of the
 *    restoring user in the target activity. The current version additionally
 *    has to be publishable (version_validator). A version that fails is
 *    removed with its files and the attempts pinned to it, and the restore log
 *    says which and why. Nothing is converted or regraded: a regex answer is
 *    never turned into a literal one, and restored scores are never
 *    recomputed.
 *  - An attempt is kept only with a mapped learner and a version of this
 *    activity that learners could have used (published or archived), with
 *    counters that fit the version. A response is kept only for a gap of its
 *    attempt's version.
 *  - A scale grade is remapped to the destination's copy of the scale. When
 *    the scale is not in the backup, the activity is restored ungraded and the
 *    log says so; it never borrows whatever scale has that id on this site.
 */
class restore_elang_activity_structure_step extends restore_activity_structure_step {
    /** @var int|null The source site's current-version id, mapping input only. */
    private $oldcurrentversionid = null;

    /** @var bool Whether the backup referred to a scale that could not be mapped. */
    private $scalemissing = false;

    /** @var array<int, string> New version ids found unusable while their rows were read, with the reason. */
    private $invalidversions = [];

    /** @var array<int, int> New cue id => new version id. */
    private $cueversion = [];

    /** @var array<int, int> New gap id => new version id. */
    private $gapversion = [];

    /** @var array<int, int> New attempt id => new version id. */
    private $attemptversion = [];

    /** @var array<int, array<string, mixed>> New version id => running totals (content_validator::assert_totals() keys plus cues). */
    private $budget = [];

    /** @var array<string, int> Reason => number of learner records left out. */
    private $skipped = [];

    /**
     * Define the paths of the elang backup that this step restores.
     *
     * @return mixed The wrapped activity structure
     */
    protected function define_structure() {
        $paths = [];
        $userinfo = $this->get_setting_value('userinfo');

        $paths[] = new restore_path_element('elang', '/activity/elang');
        $paths[] = new restore_path_element('elang_version', '/activity/elang/versions/version');
        $paths[] = new restore_path_element('elang_cue', '/activity/elang/versions/version/cues/cue');
        $paths[] = new restore_path_element('elang_gap', '/activity/elang/versions/version/cues/cue/gaps/gap');
        $paths[] = new restore_path_element(
            'elang_gapanswer',
            '/activity/elang/versions/version/cues/cue/gaps/gap/answers/answer'
        );
        $paths[] = new restore_path_element(
            'elang_gaphint',
            '/activity/elang/versions/version/cues/cue/gaps/gap/hints/hint'
        );

        if ($userinfo) {
            $paths[] = new restore_path_element('elang_attempt', '/activity/elang/attempts/attempt');
            $paths[] = new restore_path_element(
                'elang_response',
                '/activity/elang/attempts/attempt/responses/response'
            );
        }

        return $this->prepare_activity_structure($paths);
    }

    /**
     * Restore the elang activity record.
     *
     * The current-version pointer is kept aside as mapping input and stored
     * empty; after_execute() sets it once the version it names has been
     * recreated and checked.
     *
     * @param array<string,mixed> $data The elang record from the backup
     * @return void No return value; the record is written and mapped.
     */
    protected function process_elang($data) {
        global $DB;

        $data = (object) $data;
        $data->course = $this->get_courseid();

        $this->oldcurrentversionid = empty($data->currentversionid) ? null : (int) $data->currentversionid;
        $data->currentversionid = null;

        // A restored activity is a V2 copy on this site, whatever happened to
        // the original: its V1 migration, if any, took place elsewhere and has
        // no legacy source here (#36). It therefore gets no V1 state, no
        // sign-off and no options blob — no approver id is carried over, mapped
        // or not, and nothing can make the copy look like a local migration.
        unset($data->options, $data->v1state, $data->v1digest, $data->v1discrepancies, $data->v1approveddigest, $data->v1versionid);
        $data->migrationapproveduserid = null;
        $data->migrationapprovedtime = null;

        // Core convention: a negative grade is minus a scale id. The scale is
        // in the backup (annotated) and mapped onto the destination's copy.
        $grade = (int) ($data->grade ?? 0);
        if ($grade < 0) {
            $scaleid = (int) $this->get_mappingid('scale', abs($grade));
            if ($scaleid > 0) {
                $data->grade = -$scaleid;
            } else {
                $this->scalemissing = true;
                $data->grade = 0;
            }
        } else {
            $data->grade = $grade;
        }

        $newitemid = $DB->insert_record('elang', $data);
        $this->apply_activity_instance($newitemid);

        if ($this->scalemissing) {
            $this->warn('restore_scalemissing', format_string($data->name));
        }
    }

    /**
     * Restore one version and record its id mapping (with files).
     *
     * @param array<string,mixed> $data The version record from the backup
     * @return mixed SKIP_ALL_CHILDREN when the version is not restorable at all
     */
    protected function process_elang_version($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->elangid = $this->get_new_parentid('elang');

        $statuses = [version_manager::STATUS_DRAFT, version_manager::STATUS_PUBLISHED, version_manager::STATUS_ARCHIVED];
        if (
            !in_array((string) $data->status, $statuses, true)
            || !$this->is_int_value($data->versionnumber ?? null)
            || !in_array((string) ($data->mediakind ?? ''), media_policy::KINDS, true)
            || $DB->record_exists('elang_version', ['elangid' => $data->elangid, 'versionnumber' => (int) $data->versionnumber])
        ) {
            $this->warn('restore_versionrejected', (object) [
                'version' => s((string) ($data->versionnumber ?? '?')),
                'reason' => get_string('restore_reason_structure', 'mod_elang'),
            ]);
            return self::SKIP_ALL_CHILDREN;
        }
        foreach (['revision', 'mediaduration'] as $field) {
            if (isset($data->$field) && $data->$field !== '' && !$this->is_int_value($data->$field)) {
                $data->$field = null;
            }
        }
        $data->revision = (int) ($data->revision ?? 0);

        // As above: an unmapped author becomes unknown rather than whoever
        // happens to hold that id on the destination site.
        $data->usermodified = empty($data->usermodified)
            ? 0
            : (int) $this->get_mappingid('user', $data->usermodified);

        $newitemid = $DB->insert_record('elang_version', $data);
        // The true flag records that this element owns files (media, poster).
        $this->set_mapping('elang_version', $oldid, $newitemid, true);
    }

    /**
     * Restore one cue.
     *
     * @param array<string,mixed> $data The cue record from the backup
     * @return mixed SKIP_ALL_CHILDREN when the cue cannot be stored
     */
    protected function process_elang_cue($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $versionid = (int) $this->get_new_parentid('elang_version');
        $data->versionid = $versionid;

        if (isset($this->invalidversions[$versionid])) {
            return self::SKIP_ALL_CHILDREN;
        }
        if (!$this->cue_is_wellformed($data)) {
            return $this->reject_version($versionid, 'restore_reason_structure');
        }
        if ($DB->record_exists('elang_cue', ['versionid' => $versionid, 'cuekey' => $data->cuekey])) {
            return $this->reject_version($versionid, 'restore_reason_duplicatekey');
        }
        if (!$this->charge($versionid, 'cues', [$data->transcript, $data->cuekey])) {
            return self::SKIP_ALL_CHILDREN;
        }

        $newitemid = $DB->insert_record('elang_cue', $data);
        $this->cueversion[$newitemid] = $versionid;
        $this->set_mapping('elang_cue', $oldid, $newitemid);
    }

    /**
     * Whether a restored cue record has the expected field types.
     *
     * @param stdClass $data The cue record from the backup
     * @return bool
     */
    private function cue_is_wellformed(stdClass $data): bool {
        foreach (['sortorder', 'starttime', 'endtime', 'transcriptformat'] as $field) {
            if (!$this->is_int_value($data->$field ?? null)) {
                return false;
            }
        }
        return $this->is_text($data->cuekey ?? null, content_validator::MAX_KEY_LENGTH)
            && $this->is_required_text($data->transcript ?? null);
    }

    /**
     * Restore one gap and record its id mapping, so responses can find it.
     *
     * @param array<string,mixed> $data The gap record from the backup
     * @return mixed SKIP_ALL_CHILDREN when the gap cannot be stored
     */
    protected function process_elang_gap($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $cueid = (int) $this->get_new_parentid('elang_cue');
        $versionid = $this->cueversion[$cueid] ?? 0;
        $data->cueid = $cueid;

        if (!$versionid || isset($this->invalidversions[$versionid])) {
            return self::SKIP_ALL_CHILDREN;
        }
        if (
            !$this->is_int_value($data->sortorder ?? null) || !$this->is_int_value($data->charstart ?? null)
            || !$this->is_int_value($data->charlength ?? null)
            || !$this->is_text($data->gapkey ?? null, content_validator::MAX_KEY_LENGTH)
            || !$this->is_required_text($data->solution ?? null)
            || !$this->is_text($data->gradingalgorithm ?? null, 40)
            || (isset($data->maxlength) && $data->maxlength !== '' && !$this->is_int_value($data->maxlength))
            || (isset($data->linkurl) && $data->linkurl !== ''
                && !$this->is_text($data->linkurl, content_validator::MAX_LINK_LENGTH))
        ) {
            return $this->reject_version($versionid, 'restore_reason_structure');
        }
        if ($DB->record_exists('elang_gap', ['cueid' => $cueid, 'gapkey' => $data->gapkey])) {
            return $this->reject_version($versionid, 'restore_reason_duplicatekey');
        }
        if (!$this->charge($versionid, 'gaps', [$data->solution, $data->gapkey, $data->linkurl ?? ''])) {
            return self::SKIP_ALL_CHILDREN;
        }

        $newitemid = $DB->insert_record('elang_gap', $data);
        $this->gapversion[$newitemid] = $versionid;
        $this->set_mapping('elang_gap', $oldid, $newitemid);
    }

    /**
     * Restore one accepted-answer variant.
     *
     * @param array<string,mixed> $data The answer record from the backup
     * @return void No return value; the record is written.
     */
    protected function process_elang_gapanswer($data) {
        global $DB;

        $data = (object) $data;
        $gapid = (int) $this->get_new_parentid('elang_gap');
        $versionid = $this->gapversion[$gapid] ?? 0;
        $data->gapid = $gapid;

        if (!$versionid || isset($this->invalidversions[$versionid])) {
            return;
        }
        if (
            !$this->is_int_value($data->sortorder ?? null) || !$this->is_int_value($data->isregex ?? null)
            || !$this->is_required_text($data->answer ?? null)
        ) {
            $this->reject_version($versionid, 'restore_reason_structure');
            return;
        }
        $regex = (int) $data->isregex === 1 ? ['regexanswers' => 1] : [];
        if (!$this->charge($versionid, 'totalanswers', [$data->answer], $regex)) {
            return;
        }

        $DB->insert_record('elang_gapanswer', $data);
    }

    /**
     * Restore one hint.
     *
     * @param array<string,mixed> $data The hint record from the backup
     * @return void No return value; the record is written.
     */
    protected function process_elang_gaphint($data) {
        global $DB;

        $data = (object) $data;
        $gapid = (int) $this->get_new_parentid('elang_gap');
        $versionid = $this->gapversion[$gapid] ?? 0;
        $data->gapid = $gapid;

        if (!$versionid || isset($this->invalidversions[$versionid])) {
            return;
        }
        if (
            !$this->is_int_value($data->level ?? null)
            || !is_numeric($data->penalty ?? null) || !is_finite((float) $data->penalty)
            || !$this->is_text($data->hinttype ?? null, 40) || !$this->is_text($data->hinttext ?? '', null)
        ) {
            $this->reject_version($versionid, 'restore_reason_structure');
            return;
        }
        if ($DB->record_exists('elang_gaphint', ['gapid' => $gapid, 'level' => (int) $data->level])) {
            $this->reject_version($versionid, 'restore_reason_duplicatekey');
            return;
        }
        if (!$this->charge($versionid, 'totalhints', [$data->hinttext ?? ''])) {
            return;
        }
        $data->timecreated = $this->is_int_value($data->timecreated ?? null) ? (int) $data->timecreated : time();

        $DB->insert_record('elang_gaphint', $data);
    }

    /**
     * Restore one learner attempt, remapping its version and user.
     *
     * Left out — with its responses — when the learner or the version has no
     * mapping, the version is not one learners could have used, or the row is
     * malformed. No attempt ever ends up pointing at an id nobody restored.
     *
     * @param array<string,mixed> $data The attempt record from the backup
     * @return mixed SKIP_ALL_CHILDREN when the attempt is left out
     */
    protected function process_elang_attempt($data) {
        global $DB;

        $data = (object) $data;
        $oldid = $data->id;
        $data->elangid = $this->get_new_parentid('elang');
        $versionid = (int) $this->get_mappingid('elang_version', $data->versionid);
        $userid = (int) $this->get_mappingid('user', $data->userid);

        if (!$userid) {
            return $this->skip('restore_reason_unmappeduser');
        }
        if (
            !$versionid || isset($this->invalidversions[$versionid])
            || !$DB->record_exists('elang_version', ['id' => $versionid, 'elangid' => $data->elangid])
        ) {
            return $this->skip('restore_reason_unmappedversion');
        }
        $ints = ['attemptnumber', 'totalgaps', 'answeredgaps', 'exactgaps', 'correctgaps', 'hintedgaps', 'timestart'];
        foreach ($ints as $field) {
            if (!$this->is_int_value($data->$field ?? null) || (int) $data->$field < 0) {
                return $this->skip('restore_reason_structure');
            }
        }
        if (
            !restored_attempts::is_state((string) $data->state)
            || !is_numeric($data->score ?? null) || (float) $data->score < 0 || (float) $data->score > 1
            || $DB->record_exists('elang_attempt', [
                'elangid' => $data->elangid,
                'userid' => $userid,
                'attemptnumber' => (int) $data->attemptnumber,
            ])
        ) {
            return $this->skip('restore_reason_structure');
        }

        $data->versionid = $versionid;
        $data->userid = $userid;
        $newitemid = $DB->insert_record('elang_attempt', $data);
        $this->attemptversion[$newitemid] = $versionid;
        $this->set_mapping('elang_attempt', $oldid, $newitemid);
    }

    /**
     * Restore one response, remapping the gap it answered.
     *
     * Left out unless the gap belongs to the version its attempt is pinned to.
     *
     * @param array<string,mixed> $data The response record from the backup
     * @return void No return value; the record is written.
     */
    protected function process_elang_response($data) {
        global $DB;

        $data = (object) $data;
        $attemptid = (int) $this->get_new_parentid('elang_attempt');
        $gapid = (int) $this->get_mappingid('elang_gap', $data->gapid);

        if (!$attemptid || !isset($this->attemptversion[$attemptid])) {
            return;
        }
        if (!$gapid || ($this->gapversion[$gapid] ?? 0) !== $this->attemptversion[$attemptid]) {
            $this->skip('restore_reason_foreigngap');
            return;
        }
        if (
            !$this->is_int_value($data->tries ?? null) || (int) $data->tries < 0
            || !$this->is_int_value($data->hintlevel ?? null) || (int) $data->hintlevel < 0
            || (int) $data->hintlevel > content_validator::MAX_HINTS_PER_GAP
            || !is_numeric($data->score ?? null) || (float) $data->score < 0 || (float) $data->score > 1
            || !$this->is_required_text($data->responsetext ?? null)
            || !restored_attempts::is_result((string) ($data->resultstate ?? ''), (string) ($data->accepted ?? ''))
            || $DB->record_exists('elang_response', ['attemptid' => $attemptid, 'gapid' => $gapid])
        ) {
            $this->skip('restore_reason_structure');
            return;
        }

        $data->attemptid = $attemptid;
        $data->gapid = $gapid;
        $DB->insert_record('elang_response', $data);
    }

    /**
     * The activity restore task this step runs in.
     *
     * base_step types its task as base_task|null; an activity structure step
     * only ever runs inside a restore_activity_task, which this makes explicit
     * instead of calling activity methods on the base type (#54, PHPStan).
     *
     * @return restore_activity_task
     */
    private function activity_task(): restore_activity_task {
        // Should it ever be another task, the return type stops it here.
        assert($this->task instanceof restore_activity_task);
        return $this->task;
    }

    /**
     * Reattach files, check every restored version, and set the current-version
     * pointer once it is known to be safe.
     *
     * @return void No return value.
     */
    protected function after_execute() {
        global $DB;

        $this->add_related_files('mod_elang', 'intro', null);
        $this->add_related_files('mod_elang', 'media', 'elang_version');
        $this->add_related_files('mod_elang', 'poster', 'elang_version');

        $task = $this->activity_task();
        $elangid = (int) $task->get_activityid();
        $context = context_module::instance($task->get_moduleid());
        $manager = new version_manager();
        $canregex = has_capability('mod/elang:useregex', $context, $task->get_userid());

        $current = $this->oldcurrentversionid ? (int) $this->get_mappingid('elang_version', $this->oldcurrentversionid) : 0;

        $versions = $DB->get_records('elang_version', ['elangid' => $elangid], 'versionnumber ASC');
        foreach ($versions as $version) {
            $reason = $this->invalidversions[(int) $version->id] ?? $this->check_version($version, $context, $canregex, $manager);
            $iscurrent = (int) $version->id === $current;

            if ($reason === null && $version->status === version_manager::STATUS_PUBLISHED && !$iscurrent) {
                // Only the version the backup points at can be the published
                // one; any other "published" row is history.
                $version->status = version_manager::STATUS_ARCHIVED;
                $DB->set_field('elang_version', 'status', $version->status, ['id' => $version->id]);
            }
            if ($reason === null && $iscurrent) {
                if ($version->status === version_manager::STATUS_PUBLISHED) {
                    $reason = $this->check_current($version);
                } else {
                    // The pointer names a draft or an archived version: keep
                    // the version as it is, but publish nothing.
                    $current = 0;
                }
            }
            if ($reason !== null) {
                if ($iscurrent) {
                    $current = 0;
                }
                $manager->discard_version((int) $version->id, (int) $context->id);
                unset($versions[$version->id]);
                $this->warn('restore_versionrejected', (object) [
                    'version' => (int) $version->versionnumber,
                    'reason' => get_string($reason, 'mod_elang'),
                ]);
                continue;
            }

            if ($version->status !== version_manager::STATUS_DRAFT) {
                // The hash describes this site's rows and files, not the
                // source's; recompute it from what was actually restored.
                $DB->set_field('elang_version', 'contenthash', $manager->compute_content_hash((int) $version->id), [
                    'id' => $version->id,
                ]);
            }
        }

        // At most one draft: the editor works on exactly one.
        $drafts = array_filter($versions, static fn($v) => $v->status === version_manager::STATUS_DRAFT);
        array_pop($drafts);
        foreach ($drafts as $draft) {
            $manager->discard_version((int) $draft->id, (int) $context->id);
            $this->warn('restore_versionrejected', (object) [
                'version' => (int) $draft->versionnumber,
                'reason' => get_string('restore_reason_extradraft', 'mod_elang'),
            ]);
        }

        if (
            $current && $DB->record_exists('elang_version', [
            'id' => $current,
            'elangid' => $elangid,
            'status' => version_manager::STATUS_PUBLISHED,
            ])
        ) {
            $DB->set_field('elang', 'currentversionid', $current, ['id' => $elangid]);
        } else if ($this->oldcurrentversionid) {
            $this->warn('restore_unpublished', format_string((string) $DB->get_field('elang', 'name', ['id' => $elangid])));
        }

        $this->check_attempts($elangid);

        foreach ($this->skipped as $reason => $count) {
            $this->warn('restore_learnerdataskipped', (object) [
                'count' => $count,
                'reason' => get_string($reason, 'mod_elang'),
            ]);
        }
    }

    /**
     * Bring the grade item in line with the restored activity once the
     * gradebook has been restored, when the scale could not be mapped.
     *
     * @return void
     */
    protected function after_restore() {
        global $CFG, $DB;

        if (!$this->scalemissing) {
            return;
        }
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        $elang = $DB->get_record('elang', ['id' => $this->activity_task()->get_activityid()], '*', MUST_EXIST);
        elang_grade_item_update($elang);
    }

    /**
     * Check one restored version against the storable invariants, the media
     * policy and the regex capability.
     *
     * @param stdClass $version The restored version row
     * @param context_module $context The target activity context
     * @param bool $canregex Whether the restoring user holds mod/elang:useregex here
     * @param version_manager $manager For loading the content
     * @return string|null A restore_reason_* string id, or null when the version is fine
     */
    private function check_version(stdClass $version, context_module $context, bool $canregex, version_manager $manager): ?string {
        $content = $manager->load_version_content((int) $version->id);
        try {
            content_validator::assert_storable($content);
        } catch (moodle_exception $e) {
            return 'restore_reason_content';
        }
        if (!$canregex && content_validator::uses_regex($content)) {
            return 'restore_reason_regex';
        }
        try {
            media_policy::assert_version_media($version, (int) $context->id);
        } catch (moodle_exception $e) {
            return 'restore_reason_media';
        }
        return null;
    }

    /**
     * Check the published version the activity will point at: it has to be
     * publishable, not merely storable.
     *
     * @param stdClass $version The restored version row
     * @return string|null A restore_reason_* string id, or null when it may be published
     */
    private function check_current(stdClass $version): ?string {
        if (!empty((new version_validator())->validate((int) $version->id))) {
            return 'restore_reason_notpublishable';
        }
        return null;
    }

    /**
     * Remove attempts whose version is a draft or whose counters do not fit the
     * version they are pinned to.
     *
     * @param int $elangid The restored activity
     * @return void
     */
    private function check_attempts(int $elangid): void {
        global $DB;

        $derived = restored_attempts::derive($elangid);

        $attempts = $DB->get_records_sql(
            'SELECT a.id, a.totalgaps, a.answeredgaps, a.exactgaps, a.correctgaps, a.hintedgaps, a.score, v.status,
                    (SELECT COUNT(g.id) FROM {elang_gap} g JOIN {elang_cue} c ON c.id = g.cueid
                      WHERE c.versionid = a.versionid) AS versiongaps,
                    (SELECT COUNT(r.id) FROM {elang_response} r WHERE r.attemptid = a.id) AS responses
               FROM {elang_attempt} a
          LEFT JOIN {elang_version} v ON v.id = a.versionid AND v.elangid = a.elangid
              WHERE a.elangid = ?',
            [$elangid]
        );
        foreach ($attempts as $attempt) {
            $total = (int) $attempt->totalgaps;
            $fits = in_array($attempt->status, [version_manager::STATUS_PUBLISHED, version_manager::STATUS_ARCHIVED], true)
                && $total === (int) $attempt->versiongaps
                && (int) $attempt->responses <= $total
                && max(
                    (int) $attempt->answeredgaps,
                    (int) $attempt->exactgaps,
                    (int) $attempt->correctgaps,
                    (int) $attempt->hintedgaps
                ) <= $total
                && (int) $attempt->exactgaps <= (int) $attempt->answeredgaps
                && restored_attempts::matches($attempt, $derived[$attempt->id] ?? null);
            if (!$fits) {
                $DB->delete_records('elang_response', ['attemptid' => $attempt->id]);
                $DB->delete_records('elang_attempt', ['id' => $attempt->id]);
                $this->skip('restore_reason_inconsistentattempt');
            }
        }
    }

    /**
     * Add one restored row to its version's running totals, and reject the
     * version as soon as they exceed the version budget — while the backup is
     * still being read, before the rest of an oversized version is inserted
     * and long before it would be loaded for validation.
     *
     * @param int $versionid The new version id
     * @param string $what The counter for this row: cues, gaps, totalanswers or totalhints
     * @param mixed[] $texts The row's text fields, charged as characters
     * @param mixed[] $extra Further counters to add (regexanswers)
     * @return bool False when the version is now rejected
     */
    private function charge(int $versionid, string $what, array $texts, array $extra = []): bool {
        $totals = $this->budget[$versionid] ?? ['cues' => 0, 'gaps' => 0, 'totalanswers' => 0, 'totalhints' => 0,
            'regexanswers' => 0, 'contentchars' => 0];
        $totals[$what]++;
        foreach ($extra as $key => $n) {
            $totals[$key] += $n;
        }
        foreach ($texts as $text) {
            $totals['contentchars'] += is_scalar($text) ? mb_strlen((string) $text, 'UTF-8') : 0;
        }
        $this->budget[$versionid] = $totals;
        try {
            if ($totals['cues'] > content_validator::MAX_CUES) {
                throw new \moodle_exception('error_contentlimit', 'mod_elang');
            }
            content_validator::assert_totals($totals);
        } catch (\moodle_exception $e) {
            $this->reject_version($versionid, 'restore_reason_content');
            return false;
        }
        return true;
    }

    /**
     * Mark a version as unusable and skip the element being processed.
     *
     * @param int $versionid The version
     * @param string $reason A restore_reason_* string id
     * @return int SKIP_ALL_CHILDREN
     */
    private function reject_version(int $versionid, string $reason): int {
        $this->invalidversions[$versionid] = $this->invalidversions[$versionid] ?? $reason;
        return self::SKIP_ALL_CHILDREN;
    }

    /**
     * Count a left-out learner record.
     *
     * @param string $reason A restore_reason_* string id
     * @return int SKIP_ALL_CHILDREN
     */
    private function skip(string $reason): int {
        $this->skipped[$reason] = ($this->skipped[$reason] ?? 0) + 1;
        return self::SKIP_ALL_CHILDREN;
    }

    /**
     * Write a localised warning to the restore log.
     *
     * @param string $identifier A mod_elang string id
     * @param mixed $a Its placeholder value
     * @return void
     */
    private function warn(string $identifier, $a): void {
        // Already translated: the log shows it as it is. (The display flag would
        // look the text up again as a string identifier of core_backup.)
        $this->log(get_string($identifier, 'mod_elang', $a), backup::LOG_WARNING);
    }

    /**
     * Whether a backup value is an integer (as the XML carries it, a string of digits).
     *
     * @param mixed $value The value
     * @return bool
     */
    private function is_int_value($value): bool {
        return is_int($value) || (is_string($value) && preg_match('/^-?\d{1,18}$/', $value) === 1);
    }

    /**
     * Whether a backup value is present, valid UTF-8 text for a NOT NULL text
     * column (transcript, solution, answer, response): a backup without the
     * field is malformed, not empty (#49 AK2). Inserting the record without
     * it would end the whole restore with a database error.
     *
     * @param mixed $value The value
     * @return bool
     */
    private function is_required_text($value): bool {
        return $value !== null && $this->is_text($value, null);
    }

    /**
     * Whether a backup value is valid UTF-8 text within a column length.
     *
     * @param mixed $value The value
     * @param int|null $maxlength Maximum length in characters, null for a text column
     * @return bool
     */
    private function is_text($value, ?int $maxlength): bool {
        if ($value === null) {
            return $maxlength === null;
        }
        if (!is_string($value) && !is_int($value)) {
            return false;
        }
        $value = (string) $value;
        if (!mb_check_encoding($value, 'UTF-8')) {
            return false;
        }
        return $maxlength === null || ($value !== '' && mb_strlen($value, 'UTF-8') <= $maxlength);
    }
}
