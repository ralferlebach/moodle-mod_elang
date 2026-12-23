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
 * What keeps the V1 legacy data from being retired (#36 AK3/AK5, #37): V1
 * activities not yet migrated or not yet signed off, activities of V1 origin
 * (legacy rows or only the options blob) without a recorded state, sign-offs
 * without a review digest, sign-offs that no longer cover their source or
 * whose data has no canonical form, and queued migrations. Fail closed:
 * anything unknown blocks.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_decommission_blockers {
    /** @var int How many example activity ids a blocker quotes. */
    private const BLOCKER_EXAMPLES = 20;

    /**
     * Reasons the legacy data may not be retired now. Empty means nothing
     * blocks it; an empty list on a site without legacy data is no approval.
     *
     * @return string[] Localised, one per blocker
     */
    public static function all(): array {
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
                $blockers[] = get_string($stringid, 'mod_elang', self::examples(
                    v1_lifecycle::ids_in_states($states, self::BLOCKER_EXAMPLES),
                    $count
                ));
            }
        }
        $unclassified = self::unclassified_ids();
        if ($unclassified !== []) {
            $blockers[] = get_string('decommission_blocker_unclassified', 'mod_elang', self::examples(
                array_slice($unclassified, 0, self::BLOCKER_EXAMPLES),
                count($unclassified)
            ));
        }
        $unreviewed = self::unreviewed_signoff_ids();
        if ($unreviewed !== []) {
            $blockers[] = get_string('decommission_blocker_unreviewedsignoff', 'mod_elang', self::examples(
                array_slice($unreviewed, 0, self::BLOCKER_EXAMPLES),
                count($unreviewed)
            ));
        }
        $stale = array_values(array_diff(self::stale_signoff_ids(), $unreviewed));
        if ($stale !== []) {
            $blockers[] = get_string('decommission_blocker_stalesignoff', 'mod_elang', self::examples(
                array_slice($stale, 0, self::BLOCKER_EXAMPLES),
                count($stale)
            ));
        }
        if (\core\task\manager::get_adhoc_tasks(\mod_elang\task\migrate_v1_activities_task::class)) {
            $blockers[] = get_string('decommission_blocker_queued', 'mod_elang');
        }

        return $blockers;
    }

    /**
     * Existing activities of V1 origin whose origin was never classified:
     * legacy rows refer to them, or they carry only the options blob
     * (options-only provenance). Unknown, so nothing may be removed (fail
     * closed).
     *
     * @return int[]
     */
    public static function unclassified_ids(): array {
        global $DB;

        $ids = v1_lifecycle::legacy_referenced_ids();
        $where = [];
        $params = [];
        if ($ids !== []) {
            [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED, 'ref');
            $where[] = "id $insql";
        }
        if ($DB->get_manager()->field_exists(new \xmldb_table('elang'), new \xmldb_field('options'))) {
            $where[] = 'options IS NOT NULL';
        }
        if ($where === []) {
            return [];
        }

        return array_map('intval', array_keys($DB->get_records_select(
            'elang',
            'v1state IS NULL AND (' . implode(' OR ', $where) . ')',
            $params,
            'id ASC',
            'id'
        )));
    }

    /**
     * Approved activities without a review digest: a sign-off that was never
     * checked against a reviewed state (#36 AK3). They block like a stale
     * sign-off. While a removal is under way the manifest guards them
     * instead (see stale_signoff_ids()).
     *
     * @return int[]
     */
    public static function unreviewed_signoff_ids(): array {
        if (v1_decommission_journal::in_progress()) {
            return [];
        }

        return array_keys(array_filter(self::approved_digests(), fn($digest) => $digest === ''));
    }

    /**
     * Approved activities whose sign-off does not cover their source now:
     * no review digest at all, a digest that differs from the review digest
     * computed now over the migrated version and every legacy source of the
     * activity (all four tables and options), or data that has no canonical
     * form. Missing tables are not skipped: they are part of what the digest
     * compares.
     *
     * Only while a recorded removal is under way is this check left to the
     * approval's manifest, which holds the approved decisions and is compared
     * before every DROP: the source is then incomplete by design, and every
     * sign-off would look stale.
     *
     * @return int[]
     */
    public static function stale_signoff_ids(): array {
        if (v1_decommission_journal::in_progress()) {
            return [];
        }
        $stale = [];
        foreach (self::approved_digests() as $elangid => $approved) {
            if ($approved === '' || !hash_equals($approved, self::review_digest($elangid))) {
                $stale[] = $elangid;
            }
        }

        return $stale;
    }

    /**
     * The approved digest of every approved activity, '' where there is none.
     *
     * @return array<int, string> elang id => approved digest, ascending
     */
    private static function approved_digests(): array {
        global $DB;

        $rows = $DB->get_records_select_menu(
            'elang',
            'v1state = :approved',
            ['approved' => v1_lifecycle::STATE_APPROVED],
            'id ASC',
            'id, v1approveddigest'
        );
        $digests = [];
        foreach ($rows as $id => $digest) {
            $digests[(int) $id] = (string) $digest;
        }

        return $digests;
    }

    /**
     * The review digest of an activity now, '' when it has no canonical form.
     *
     * @param int $elangid The activity
     * @return string
     */
    private static function review_digest(int $elangid): string {
        try {
            return (string) v1_signoff::current_digest($elangid);
        } catch (\moodle_exception $e) {
            if ($e->errorcode !== 'error_v1digestencoding') {
                throw $e;
            }
            return '';
        }
    }

    /**
     * A blocker's argument: how many, and a bounded list of example ids.
     *
     * @param int[] $examples Example ids
     * @param int $total How many there are
     * @return \stdClass With ->count and ->examples
     */
    private static function examples(array $examples, int $total): object {
        // Joined with the language's own list separator (#46).
        $listsep = get_string('listsep', 'langconfig') . ' ';
        return (object) [
            'count' => $total,
            'examples' => implode($listsep, $examples) . ($total > count($examples) ? $listsep . '…' : ''),
        ];
    }
}
