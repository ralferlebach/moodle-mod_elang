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
 * Fixture: the accepted forms. None may be reported.
 *
 * Deliberately insecure or deliberately safe code for the SAST rule tests
 * (#54 DoD2, tools/sast/run.sh fixtures). Never loaded; tools/ is not part
 * of the release.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The accepted forms.
 */
class fixture_good_dml {
    /** @var string Table name from a constant. */
    private const TABLE = 'elang_attempt';

    /**
     * Bound parameters, get_in_or_equal(), sql_like(), constants and casts.
     *
     * @param int[] $userids
     * @param string $state
     * @param string $search
     * @return array
     */
    public function run(array $userids, string $state, string $search): array {
        global $DB;
        $id = required_param('id', PARAM_INT);
        [$insql, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['state'] = $state;
        $params['search'] = '%' . $DB->sql_like_escape($search) . '%';
        $sql = "SELECT a.id
                  FROM {" . self::TABLE . "} a
                 WHERE a.userid $insql
                   AND a.state = :state
                   AND " . $DB->sql_like('a.note', ':search', false) . "
                   AND a.elangid = " . (int) $id;
        $rows = $DB->get_records_sql($sql, $params);
        $DB->delete_records_select(self::TABLE, 'elangid = ? AND state = ?', [$id, $state]);
        return $rows + $DB->get_records(self::TABLE, ['state' => $state], 'id ASC');
    }
}
