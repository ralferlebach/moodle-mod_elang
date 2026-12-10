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
 * What keeps the V1 legacy data from being retired (#36 AK5, #37): V1
 * activities not yet migrated or not yet signed off, activities that legacy
 * rows refer to without a recorded origin, sign-offs that no longer cover
 * their source, and queued migrations. Fail closed: anything unknown blocks.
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
        $stale = self::stale_signoff_ids();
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
     * Existing activities that legacy rows refer to but whose V1 origin was
     * never classified: unknown, so nothing may be removed (fail closed).
     *
     * @return int[]
     */
    public static function unclassified_ids(): array {
        global $DB;

        $ids = v1_lifecycle::legacy_referenced_ids();
        if ($ids === []) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids);

        return array_map('intval', $DB->get_fieldset_select('elang', 'id', "id $insql AND v1state IS NULL", $params));
    }

    /**
     * Approved activities whose sign-off no longer covers their source: the
     * review digest, computed now, differs from the approved one. Checked only
     * while the source is complete (before the first DROP); afterwards the
     * manifest guards what is left.
     *
     * @return int[]
     */
    public static function stale_signoff_ids(): array {
        global $DB;

        if (!v1_lifecycle::has_legacy_table('elang_cues')) {
            return [];
        }
        $stale = [];
        $rows = $DB->get_records_select(
            'elang',
            'v1state = :approved AND v1approveddigest IS NOT NULL',
            ['approved' => v1_lifecycle::STATE_APPROVED],
            'id ASC',
            'id, v1approveddigest, v1discrepancies'
        );
        foreach ($rows as $row) {
            $current = v1_signoff::current_digest((int) $row->id);
            if ($current === null || !hash_equals((string) $row->v1approveddigest, $current)) {
                $stale[] = (int) $row->id;
            }
        }

        return $stale;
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
