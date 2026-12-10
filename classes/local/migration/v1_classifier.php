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
 * Classifies existing elang rows of V1 origin when the 2.1 states are
 * introduced, and on every later upgrade for rows still without a state
 * (#36 AK5): the state each row gets is the one its data proves, and only a
 * provable earlier sign-off is taken over.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class v1_classifier {
    /**
     * Give every activity of V1 origin that has no state yet the state its
     * data proves (#36 AK5). Runs from the upgrade step and from fixtures.
     *
     * V1 origin is the options blob or any legacy row that refers to the
     * activity: an activity whose options were lost while legacy rows remain
     * is still of V1 origin, and ambiguous rather than native.
     *
     * Only a sign-off that can be proved is taken over: with legacy content,
     * a fresh verification without findings by a user who still exists; with
     * no legacy content at all, only on a site whose earlier removal of the
     * legacy data is recorded (v1_decommissioner::DONE_CONFIG). Everything
     * else stays subject to review — 'migrated' or 'verified', blocking the
     * removal of the legacy data until someone decides explicitly. An old
     * approver id and missing cue rows are never enough.
     *
     * @return void
     */
    public static function classify(): void {
        global $DB;

        $rows = self::unclassified();
        $removed = (bool) get_config('mod_elang', 'v1decommissioned');
        $verify = [];
        foreach ($rows as $row) {
            $elangid = (int) $row->id;
            $state = self::initial_state(
                v1_lifecycle::has_legacy_content($elangid),
                !empty($row->currentversionid),
                $row->migrationapproveduserid !== null,
                $removed
            );
            if ($state === null) {
                $verify[$elangid] = (int) $row->migrationapproveduserid;
                continue;
            }
            $DB->set_field('elang', 'v1state', $state, ['id' => $elangid]);
            if ($state !== v1_lifecycle::STATE_PENDING && $state !== v1_lifecycle::STATE_NOCONTENT) {
                self::record_migrated_version($elangid);
            }
        }

        foreach ($verify as $elangid => $approverid) {
            self::record_migrated_version($elangid);
            self::take_over_signoff($elangid, $approverid);
        }
    }

    /**
     * Rows of V1 origin without a state: with the options blob or referred
     * to by any legacy row.
     *
     * @return \stdClass[] id, currentversionid, migrationapproveduserid
     */
    private static function unclassified(): array {
        global $DB;

        $hasoptions = $DB->get_manager()->field_exists(new \xmldb_table('elang'), new \xmldb_field('options'));
        $referenced = v1_lifecycle::legacy_referenced_ids();
        if (!$hasoptions && $referenced === []) {
            // A site installed as V2: no V1 rows.
            return [];
        }
        $origin = $hasoptions ? ['options IS NOT NULL'] : [];
        $params = [];
        if ($referenced !== []) {
            [$insql, $params] = $DB->get_in_or_equal($referenced, SQL_PARAMS_NAMED, 'ref');
            $origin[] = "id $insql";
        }

        return $DB->get_records_select(
            'elang',
            'v1state IS NULL AND (' . implode(' OR ', $origin) . ')',
            $params,
            'id ASC',
            'id, currentversionid, migrationapproveduserid'
        );
    }

    /**
     * Remember which version a migration made, for rows migrated before
     * 2.1.0 recorded it: the activity's first version, the one the
     * migration published. Rows that already name one keep it.
     *
     * @param int $elangid The activity
     * @return void
     */
    public static function record_migrated_version(int $elangid): void {
        global $DB;

        if (!$DB->get_manager()->field_exists(new \xmldb_table('elang'), new \xmldb_field('v1versionid'))) {
            return;
        }
        if ($DB->get_field('elang', 'v1versionid', ['id' => $elangid])) {
            return;
        }
        $first = $DB->get_field_sql(
            'SELECT MIN(id) FROM {elang_version} WHERE elangid = :elangid AND status <> :draft',
            ['elangid' => $elangid, 'draft' => 'draft']
        );
        if ($first) {
            $DB->set_field('elang', 'v1versionid', (int) $first, ['id' => $elangid]);
        }
    }

    /**
     * The state a V1 row gets from what can be proved about it.
     *
     * @param bool $legacycontent Whether any legacy table still holds rows of it
     * @param bool $migrated Whether it has a migrated version
     * @param bool $signedoff Whether someone signed it off before 2.1
     * @param bool $removed Whether this site's removal of the legacy data is recorded
     * @return string|null The state, or null when an earlier sign-off has to be verified first
     */
    private static function initial_state(bool $legacycontent, bool $migrated, bool $signedoff, bool $removed): ?string {
        if (!$migrated) {
            return $legacycontent ? v1_lifecycle::STATE_PENDING : v1_lifecycle::STATE_NOCONTENT;
        }
        if (!$signedoff) {
            return v1_lifecycle::STATE_MIGRATED;
        }
        if ($legacycontent) {
            return null;
        }

        // No source left. Only a recorded removal proves that this is the end
        // of a completed V1 retirement; otherwise the source may be missing
        // for any reason, and the old sign-off is not evidence of anything.
        return $removed ? v1_lifecycle::STATE_APPROVED : v1_lifecycle::STATE_MIGRATED;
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

        $DB->set_field('elang', 'v1state', v1_lifecycle::STATE_MIGRATED, ['id' => $elangid]);
        $review = v1_signoff::record_verification($elangid);
        $approverknown = $approverid > 0 && $DB->record_exists('user', ['id' => $approverid, 'deleted' => 0]);
        if ($review->discrepancies === [] && $approverknown) {
            $DB->update_record('elang', (object) [
                'id' => $elangid,
                'v1state' => v1_lifecycle::STATE_APPROVED,
                'v1approveddigest' => $review->digest,
            ]);
        }
    }
}
