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

namespace mod_elang\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_elang\local\migration\v1_decommissioner;
use mod_elang\local\migration\v1_lifecycle;

/**
 * The personal data version 1 of the plugin leaves behind until it is retired (#47 AK3).
 *
 * On a site upgraded from version 1, the legacy table elang_users holds each
 * learner's last V1 input (one row per cue and learner, with the learner's id)
 * and elang_check the checked inputs without any user id, until the legacy
 * data is retired (#37). The site-wide approval to retire them
 * (v1_decommissioner::APPROVAL_CONFIG) names the administrator who gave it, in
 * the system context. The provider hands all of this here, so its own code
 * stays about the version 2 tables; docs/dev/privacy-matrix.md is the overview.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class version1_data {
    /** @var string Version 1 progress: one row per cue and learner, with the learner's id. */
    private const PROGRESS = 'elang_users';

    /** @var string Version 1 answer checks: the typed text, without a user id. */
    private const CHECKS = 'elang_check';

    /**
     * Describe the version 1 tables and the approval.
     *
     * @param collection $collection The metadata collection
     * @return void
     */
    public static function add_metadata(collection $collection): void {
        $collection->add_database_table(self::PROGRESS, [
            'id_user' => 'privacy_metadata_elang_users_id_user',
            'json' => 'privacy_metadata_elang_users_json',
        ], 'privacy_metadata_elang_users');
        $collection->add_database_table(self::CHECKS, [
            'user' => 'privacy_metadata_elang_check_user',
        ], 'privacy_metadata_elang_check');
        $collection->add_database_table('config_plugins', [
            'value' => 'privacy_metadata_v1decommissionapproval_value',
        ], 'privacy_metadata_v1decommissionapproval');
    }

    /**
     * Add the activities where a learner has version 1 progress, and the
     * system context when they gave the approval to retire it.
     *
     * @param contextlist $contextlist The list to add to
     * @param int $userid The user
     * @return void
     */
    public static function add_contexts(contextlist $contextlist, int $userid): void {
        if (self::table_exists(self::PROGRESS)) {
            $contextlist->add_from_sql(
                "SELECT ctx.id
                   FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :contextlevel
                   JOIN {modules} m ON m.id = cm.module AND m.name = :modname
                   JOIN {" . self::PROGRESS . "} l ON l.id_elang = cm.instance
                  WHERE l.id_user = :userid",
                ['contextlevel' => CONTEXT_MODULE, 'modname' => 'elang', 'userid' => $userid]
            );
        }
        if ($userid > 0 && self::approver() === $userid) {
            $contextlist->add_system_context();
        }
    }

    /**
     * Add the learners with version 1 progress in an activity context, or the
     * approver in the system context.
     *
     * @param userlist $userlist The list to add to
     * @return void
     */
    public static function add_users(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context instanceof \context_system) {
            if (self::approver() > 0) {
                $userlist->add_users([self::approver()]);
            }
            return;
        }
        if (!$context instanceof \context_module || !self::table_exists(self::PROGRESS)) {
            return;
        }
        $userlist->add_from_sql(
            'id_user',
            "SELECT l.id_user
               FROM {course_modules} cm
               JOIN {" . self::PROGRESS . "} l ON l.id_elang = cm.instance
              WHERE cm.id = :cmid AND l.id_user > 0",
            ['cmid' => $context->instanceid]
        );
    }

    /**
     * A learner's version 1 progress in one activity, for the export.
     *
     * @param int $elangid The activity
     * @param int $userid The learner
     * @return \stdClass[] One entry per cue: the cue id and the stored progress as recorded
     */
    public static function progress(int $elangid, int $userid): array {
        global $DB;

        if (!self::table_exists(self::PROGRESS)) {
            return [];
        }
        $rows = $DB->get_records(self::PROGRESS, ['id_elang' => $elangid, 'id_user' => $userid], 'id_cue ASC', 'id, id_cue, json');

        $progress = [];
        foreach ($rows as $row) {
            $entry = new \stdClass();
            $entry->cue = (int) $row->id_cue;
            $entry->progress = (string) $row->json;
            $progress[] = $entry;
        }

        return $progress;
    }

    /**
     * Export the approval to retire version 1 data, when the user gave it.
     *
     * @param \context $context The context being exported (only the system context carries it)
     * @param int $userid The user
     * @return void
     */
    public static function export_approval(\context $context, int $userid): void {
        $approval = v1_decommissioner::approval();
        if (!$context instanceof \context_system || $userid <= 0 || $approval === null || self::approver() !== $userid) {
            return;
        }
        $data = new \stdClass();
        $data->v1decommissionapprovaltime = transform::datetime((int) $approval->time);
        writer::with_context($context)->export_data([get_string('pluginname', 'mod_elang')], $data);
    }

    /**
     * Remove version 1 learner data of one activity: the progress rows of the
     * given learners, or, for everyone, the progress rows and the checked
     * inputs (which carry no user id and so can only go all at once).
     *
     * Runs under the version 1 lifecycle lock, before the provider removes the
     * version 2 attempts: a migration running at the same time has either
     * finished (its attempts are then removed by the provider) or starts after
     * this and no longer finds the rows. A migrated activity's verification
     * then no longer matches its source, so its sign-off has to be repeated;
     * an approved retirement whose manifest changed is refused until it is
     * approved again (v1_manifest). That is the intended outcome: the erasure
     * wins over a review of data that no longer exists.
     *
     * @param int $elangid The activity
     * @param int[]|null $userids The learners, or null for everyone
     * @return void
     */
    public static function delete(int $elangid, ?array $userids): void {
        global $DB;

        if ($userids === [] || (!self::table_exists(self::PROGRESS) && !self::table_exists(self::CHECKS))) {
            return;
        }

        v1_lifecycle::with_lock(function () use ($DB, $elangid, $userids) {
            if ($userids === null) {
                foreach ([self::PROGRESS, self::CHECKS] as $table) {
                    if (self::table_exists($table)) {
                        $DB->delete_records($table, ['id_elang' => $elangid]);
                    }
                }
                return;
            }
            if (self::table_exists(self::PROGRESS)) {
                [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
                $where = "id_elang = :elangid AND id_user $insql";
                $DB->delete_records_select(self::PROGRESS, $where, $params + ['elangid' => $elangid]);
            }
        });
    }

    /**
     * Detach the administrator from a recorded approval to retire the version 1
     * data. The approval stays valid — it is bound to the reviewed manifest,
     * not to the person — and only the identifying reference becomes 0, as for
     * an activity's migration sign-off.
     *
     * @param \context $context The context being erased (only the system context carries it)
     * @param int[]|null $userids Only when the approver is one of these, or null for any approver
     * @return void
     */
    public static function anonymise_approval(\context $context, ?array $userids): void {
        if (!$context instanceof \context_system) {
            return;
        }
        v1_lifecycle::with_lock(function () use ($userids) {
            $approval = v1_decommissioner::approval();
            $approver = (int) ($approval->userid ?? 0);
            if ($approval === null || $approver <= 0 || ($userids !== null && !in_array($approver, $userids, true))) {
                return;
            }
            $approval->userid = 0;
            set_config(v1_decommissioner::APPROVAL_CONFIG, json_encode($approval), 'mod_elang');
        });
    }

    /**
     * The administrator named in the recorded approval, 0 for none.
     *
     * @return int
     */
    private static function approver(): int {
        return (int) (v1_decommissioner::approval()->userid ?? 0);
    }

    /**
     * Whether a version 1 table still exists on this site.
     *
     * @param string $table PROGRESS or CHECKS
     * @return bool
     */
    private static function table_exists(string $table): bool {
        global $DB;

        return $DB->get_manager()->table_exists($table);
    }
}
