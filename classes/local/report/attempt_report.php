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

namespace mod_elang\local\report;

/**
 * Read-only assembly of learner-attempt data for the teacher report.
 *
 * Gathers attempt summaries for an activity and the full gap-by-gap detail of a
 * single attempt. It never changes anything — grade overrides stay in the
 * Moodle gradebook.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class attempt_report {
    /**
     * The columns the overview may be sorted by, mapped to their SQL.
     *
     * A whitelist, not a passthrough: the sort column arrives in a request
     * parameter, and no request may ever choose SQL. Anything not named here
     * falls back to the default order.
     */
    private const SORT_COLUMNS = [
        'user' => 'u.lastname, u.firstname',
        'attemptnumber' => 'a.attemptnumber',
        'state' => 'a.state',
        'score' => 'a.score',
        'answered' => 'a.answeredgaps',
        'correct' => 'a.correctgaps',
        'finished' => 'a.timefinish',
    ];

    /**
     * List the attempts for an activity within the caller's scope, optionally
     * narrowed by a set of filters, sorted and paged.
     *
     * @param int $elangid The activity id
     * @param report_scope $scope Whose attempts the caller may see
     * @param int $page The zero-based page to return
     * @param int $perpage The page size, or 0 to return every attempt unpaged
     * @param mixed[] $filters Filters as accepted by report_filters::clean()
     * @param string $sort A key of SORT_COLUMNS, or an empty string for the default order
     * @param string $direction ASC or DESC
     * @return array<int, array<string, mixed>> A list of attempt summary arrays
     */
    public function list_for_activity(
        int $elangid,
        report_scope $scope,
        int $page = 0,
        int $perpage = 0,
        array $filters = [],
        string $sort = '',
        string $direction = 'DESC'
    ): array {
        global $DB;

        [$from, $where, $params] = $this->build_list_query($elangid, $scope, $filters);

        $usernamefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT a.*, {$usernamefields} FROM $from WHERE $where ORDER BY " . $this->order_by($sort, $direction);

        $limitfrom = $perpage > 0 ? $page * $perpage : 0;
        $rows = $DB->get_records_sql($sql, $params, $limitfrom, $perpage);

        $summaries = [];
        foreach ($rows as $row) {
            $summaries[] = [
                'attemptid' => (int) $row->id,
                'userid' => (int) $row->userid,
                'attemptnumber' => (int) $row->attemptnumber,
                'state' => $row->state,
                'totalgaps' => (int) $row->totalgaps,
                'answeredgaps' => (int) $row->answeredgaps,
                'correctgaps' => (int) $row->correctgaps,
                'exactgaps' => (int) $row->exactgaps,
                'hintedgaps' => (int) $row->hintedgaps,
                'score' => (float) $row->score,
                'timestart' => (int) $row->timestart,
                'timefinish' => (int) $row->timefinish,
                // The learner name is joined in SQL: sorting by it has to
                // happen in the database anyway, and having it here spares the
                // page a second query over every user on the page.
                'fullname' => fullname($row),
            ];
        }

        return $summaries;
    }

    /**
     * Build the ORDER BY clause from a whitelisted sort key.
     *
     * @param string $sort A key of SORT_COLUMNS, or an empty string
     * @param string $direction ASC or DESC
     * @return string The ORDER BY body
     */
    private function order_by(string $sort, string $direction): string {
        if (!isset(self::SORT_COLUMNS[$sort])) {
            return 'a.timestart DESC, a.id DESC';
        }

        $dir = strtoupper($direction) === 'ASC' ? 'ASC' : 'DESC';
        $column = self::SORT_COLUMNS[$sort];

        // Every column of a multi-column key gets the direction. explode() and
        // implode() keep this a plain string for every PHP version (Psalm on
        // PHP 8.4 typed str_replace() here as array|string, #51/#54).
        $ordered = implode(" $dir, ", explode(', ', $column));

        // A stable tiebreak, so paging cannot show the same attempt twice or
        // skip one when several rows share a sort value.
        return "$ordered $dir, a.id DESC";
    }

    /**
     * Count the attempts an activity has, honouring the same group and filters
     * as the listing, so a paged list and its total can never disagree.
     *
     * @param int $elangid The activity id
     * @param report_scope $scope Whose attempts the caller may see
     * @param mixed[] $filters Filters as accepted by report_filters::clean()
     * @return int The total number of matching attempts
     */
    public function count_for_activity(int $elangid, report_scope $scope, array $filters = []): int {
        global $DB;

        [$from, $where, $params] = $this->build_list_query($elangid, $scope, $filters);

        return (int) $DB->count_records_sql("SELECT COUNT(1) FROM $from WHERE $where", $params);
    }

    /**
     * The headline figures for the attempts currently in view.
     *
     * One aggregate query over the same FROM/WHERE as the listing: the numbers
     * describe exactly the set the table is showing, and reading them costs one
     * query rather than one per attempt.
     *
     * @param int $elangid The activity id
     * @param report_scope $scope Whose attempts the caller may see
     * @param mixed[] $filters Filters as accepted by report_filters::clean()
     * @return array<string, mixed> total, finished, averagescore (of finished attempts) and hinted counts
     */
    public function aggregate_for_activity(int $elangid, report_scope $scope, array $filters = []): array {
        global $DB;

        [$from, $where, $params] = $this->build_list_query($elangid, $scope, $filters);

        $sql = "SELECT COUNT(1) AS total,
                       SUM(CASE WHEN a.state = 'finished' THEN 1 ELSE 0 END) AS finished,
                       SUM(CASE WHEN a.state = 'finished' THEN a.score ELSE 0 END) AS finishedscore,
                       SUM(CASE WHEN a.hintedgaps > 0 THEN 1 ELSE 0 END) AS hinted
                  FROM $from
                 WHERE $where";

        $row = $DB->get_record_sql($sql, $params);

        $total = (int) ($row->total ?? 0);
        $finished = (int) ($row->finished ?? 0);

        return [
            'total' => $total,
            'finished' => $finished,
            // Averaged over finished attempts only: an attempt still in
            // progress has a score that is simply not comparable yet, and
            // including it would drag the figure down as a matter of timing
            // rather than of performance.
            'averagescore' => $finished > 0 ? ((float) ($row->finishedscore ?? 0)) / $finished : 0.0,
            'hinted' => (int) ($row->hinted ?? 0),
        ];
    }

    /**
     * The people who may appear in the person filter.
     *
     * Built from the same FROM and WHERE as the listing, the count, the
     * aggregate and the export, so the dropdown can only ever offer people the
     * caller is already allowed to see. Its own query — "everyone with an
     * attempt in this activity" — ignored the group scope, so in separate-groups
     * mode a teacher without moodle/site:accessallgroups was offered the names
     * of learners whose attempts the report itself correctly hid.
     *
     * Only people who actually have an attempt are listed; offering every
     * enrolled user would make the list long and most of its entries would
     * return nothing.
     *
     * @param int $elangid The activity id
     * @param report_scope $scope Whose attempts the caller may see
     * @return array<string, mixed> User id => full name, sorted by name
     */
    public function filter_users(int $elangid, report_scope $scope): array {
        global $DB;

        [$from, $where, $params] = $this->build_list_query($elangid, $scope);

        $usernamefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;
        $sql = "SELECT DISTINCT a.userid, {$usernamefields} FROM $from WHERE $where";

        $options = [];
        foreach ($DB->get_records_sql($sql, $params) as $row) {
            $options[(int) $row->userid] = fullname($row);
        }

        // Sorted here rather than in SQL: fullname() decides the order the site
        // actually displays, and that depends on the name format setting.
        \core_collator::asort($options);

        return $options;
    }

    /**
     * Build the shared FROM and WHERE for the listing, the count and the
     * aggregate, so all three describe the same set of attempts.
     *
     * The scope is applied here and nowhere else, so no report surface can
     * apply it differently. A scope that shows nobody becomes a WHERE that
     * matches nothing — the query still runs, and returns the same empty shape
     * as an activity without attempts, so no caller needs a special case to
     * stay safe.
     *
     * @param int $elangid The activity id
     * @param report_scope $scope Whose attempts the caller may see
     * @param mixed[] $filters Filters as accepted by report_filters::clean()
     * @return array{0: string, 1: string, 2: array<string, mixed>} The FROM, the WHERE and their params
     */
    private function build_list_query(int $elangid, report_scope $scope, array $filters = []): array {
        global $DB;

        $params = ['elangid' => $elangid];
        $where = ['a.elangid = :elangid'];

        // Joined unconditionally: the overview sorts and displays by name, and
        // a LEFT JOIN keeps an attempt visible even when its user record has
        // gone.
        $from = "{elang_attempt} a
            LEFT JOIN {user} u ON u.id = a.userid";

        if ($scope->is_none()) {
            $where[] = '1 = 0';
        } else if (!$scope->is_all()) {
            // EXISTS rather than a JOIN: a learner in two of the listed groups
            // must still be one row per attempt, not two.
            [$insql, $inparams] = $DB->get_in_or_equal($scope->group_ids(), SQL_PARAMS_NAMED, 'scopegroup');
            $where[] = "EXISTS (SELECT 1 FROM {groups_members} gm WHERE gm.userid = a.userid AND gm.groupid $insql)";
            $params += $inparams;
        }

        $filters = report_filters::clean($filters);

        if (isset($filters['userid'])) {
            $where[] = 'a.userid = :filteruserid';
            $params['filteruserid'] = $filters['userid'];
        }
        if (isset($filters['state'])) {
            $where[] = 'a.state = :filterstate';
            $params['filterstate'] = $filters['state'];
        }
        if (isset($filters['from'])) {
            $where[] = 'a.timestart >= :filterfrom';
            $params['filterfrom'] = $filters['from'];
        }
        if (isset($filters['to'])) {
            $where[] = 'a.timestart <= :filterto';
            $params['filterto'] = $filters['to'];
        }
        if (isset($filters['attemptnumber'])) {
            $where[] = 'a.attemptnumber = :filterattemptnumber';
            $params['filterattemptnumber'] = $filters['attemptnumber'];
        }

        return [$from, implode(' AND ', $where), $params];
    }

    /**
     * The export column headings, keyed by the stable machine name each
     * export_rows() row uses. Kept next to export_rows() so the two never drift
     * apart, and passed straight to \core\dataformat::download_data().
     *
     * @return array<string, string> Column machine name mapped to its localised heading
     */
    public function export_columns(): array {
        return [
            'user' => get_string('report_user', 'mod_elang'),
            'attemptnumber' => get_string('report_attemptnumber', 'mod_elang'),
            'state' => get_string('report_state', 'mod_elang'),
            'score' => get_string('report_score', 'mod_elang'),
            'answered' => get_string('report_answered', 'mod_elang'),
            'correct' => get_string('report_correct', 'mod_elang'),
            'exact' => get_string('report_exact', 'mod_elang'),
            'hinted' => get_string('report_hinted', 'mod_elang'),
            'finished' => get_string('report_finished', 'mod_elang'),
        ];
    }

    /**
     * The row callback for the Dataformat API: escape every text cell for the
     * formats that render HTML (HTML, PDF).
     *
     * Core's HTML and PDF writers declare supports_html() and write each cell
     * as it is given, leaving escaping to the caller; the spreadsheet writers
     * write text and neutralise formulas themselves. A learner's name is data
     * the plugin does not control (an external user source can deliver
     * markup), so it must reach an HTML export as text (#47 AK4).
     *
     * @return callable(array<string, mixed>, bool): array<string, mixed> From the row and whether the
     *         format supports HTML to the row to write
     */
    public static function export_formatter(): callable {
        return static function (array $row, bool $supportshtml): array {
            if (!$supportshtml) {
                return $row;
            }
            return array_map(static fn($value) => is_string($value) ? s($value) : $value, $row);
        };
    }

    /**
     * Flatten an activity's attempt summaries into export rows keyed by the
     * stable column names of export_columns(), streamed through the Moodle
     * Dataformat API (CSV/Excel/ODS/JSON). Rows are yielded one at a time from a
     * recordset, with the learner name joined in SQL, so memory does not grow
     * with the size of the attempt history. The caller is responsible for the
     * mod/elang:exportreports capability check.
     *
     * @param int $elangid The activity id
     * @param report_scope $scope Whose attempts the caller may see
     * @param mixed[] $filters Filters as accepted by report_filters::clean()
     * @param string $sort A key of SORT_COLUMNS, or an empty string for the default order
     * @param string $direction ASC or DESC
     * @return \Generator<int, array<string, string|int|float>> One associative row per attempt, yielded lazily
     */
    public function export_rows(
        int $elangid,
        report_scope $scope,
        array $filters = [],
        string $sort = '',
        string $direction = 'DESC'
    ): \Generator {
        global $DB;

        // The same FROM/WHERE as the overview: an export that ignored the
        // filters on screen would quietly hand out more than the teacher was
        // looking at, which in separate-groups mode is a disclosure and
        // everywhere else is a surprise.
        [$from, $where, $params] = $this->build_list_query($elangid, $scope, $filters);

        // Streamed rather than materialised: the export must not grow in memory
        // with the whole attempt history of a large activity. The user record is
        // joined in SQL so there is no second pass over every user, and the
        // recordset yields one row at a time straight into the Dataformat API.
        $usernamefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;

        $sql = "SELECT a.id, a.userid, a.attemptnumber, a.state, a.score, a.answeredgaps,
                       a.correctgaps, a.exactgaps, a.hintedgaps, a.timefinish, u.id AS userrecordid, {$usernamefields}
                  FROM $from
                 WHERE $where
              ORDER BY " . $this->order_by($sort, $direction);

        $recordset = $DB->get_recordset_sql($sql, $params);
        try {
            foreach ($recordset as $record) {
                // Every driver's recordset yields stdClass rows; the check
                // types the row for fullname() (#54, PHPStan).
                if (!$record instanceof \stdClass) {
                    continue;
                }
                yield [
                    // The attempt id is always set; whether the learner's
                    // user record still exists is what decides between a name
                    // and the bare id.
                    'user' => empty($record->userrecordid) ? (string) $record->userid : fullname($record),
                    'attemptnumber' => (int) $record->attemptnumber,
                    'state' => $record->state,
                    'score' => format_float((float) $record->score, 5),
                    'answered' => (int) $record->answeredgaps,
                    'correct' => (int) $record->correctgaps,
                    'exact' => (int) $record->exactgaps,
                    'hinted' => (int) $record->hintedgaps,
                    'finished' => $record->timefinish ? userdate((int) $record->timefinish) : '',
                ];
            }
        } finally {
            $recordset->close();
        }
    }

    /**
     * Assert that the current user may act on one specific attempt.
     *
     * This is the object-level authorisation for every per-attempt action
     * (viewing a detail, deleting). It asks the same question the list, the
     * count, the aggregate, the person filter and the export ask — "is this
     * attempt inside the scope?" — through the same query builder, with the
     * scope report_scope::authorised_for_activity() returns. A second, hand-
     * written group check here could drift from the one the overview applies;
     * one shared WHERE cannot.
     *
     * The scope is the authorisation, not the group currently chosen in the
     * menu: a teacher in two groups can open an attempt from either, whichever
     * the menu shows, and none from a group they do not belong to.
     *
     * @param int $attemptid The attempt being acted on.
     * @param int $elangid The activity the attempt must belong to.
     * @param \stdClass|\cm_info $cm The course module of that activity.
     * @param \context $context The module context, for the capability checks.
     * @return \stdClass The attempt record, once access is granted.
     * @throws \moodle_exception If the attempt belongs to another activity or is outside the scope.
     */
    public function require_attempt_access(int $attemptid, int $elangid, $cm, \context $context): \stdClass {
        global $DB;

        // Found only when it belongs to this activity and is pinned to a
        // non-draft version of this activity: an attempt row that names
        // another activity's version is treated as not there at all.
        $attempt = $DB->get_record_sql(
            'SELECT a.*
               FROM {elang_attempt} a
               JOIN {elang_version} v ON v.id = a.versionid AND v.elangid = a.elangid AND v.status <> :draft
              WHERE a.id = :attemptid AND a.elangid = :elangid',
            ['attemptid' => $attemptid, 'elangid' => $elangid, 'draft' => \mod_elang\local\domain\version_manager::STATUS_DRAFT]
        );
        if ($attempt === false) {
            throw new \moodle_exception('invalidrecord', 'error');
        }

        $modcontext = $context instanceof \context_module ? $context : \context_module::instance((int) $cm->id);
        $scope = report_scope::authorised_for_activity($cm, $modcontext);
        if (!$this->attempt_in_scope($attemptid, $elangid, $scope)) {
            throw new \moodle_exception(
                'nopermissions',
                'error',
                '',
                get_string('report_heading', 'mod_elang')
            );
        }

        return $attempt;
    }

    /**
     * Whether one attempt lies inside a scope, decided by the same FROM and
     * WHERE every report query uses.
     *
     * @param int $attemptid The attempt
     * @param int $elangid The activity it must belong to
     * @param report_scope $scope The scope
     * @return bool
     */
    public function attempt_in_scope(int $attemptid, int $elangid, report_scope $scope): bool {
        global $DB;

        [$from, $where, $params] = $this->build_list_query($elangid, $scope);
        $params['scopeattemptid'] = $attemptid;

        return $DB->record_exists_sql("SELECT 1 FROM $from WHERE $where AND a.id = :scopeattemptid", $params);
    }

    /**
     * Assemble the full detail of one attempt: its aggregates and every gap of
     * the attempt's version paired with the learner's response, in cue then gap
     * order.
     *
     * @param int $attemptid The attempt id
     * @return array<string, mixed> An array with an 'attempt' summary and an ordered 'gaps' list
     */
    public function detail(int $attemptid): array {
        global $DB;

        $attempt = $DB->get_record('elang_attempt', ['id' => $attemptid], '*', MUST_EXIST);

        // Only cues of a version that belongs to the attempt's own activity:
        // a damaged attempt row then shows no content instead of another
        // activity's transcript and solutions.
        $cues = $DB->get_records_sql(
            'SELECT c.*
               FROM {elang_cue} c
               JOIN {elang_version} v ON v.id = c.versionid
              WHERE c.versionid = :versionid AND v.elangid = :elangid
           ORDER BY c.sortorder ASC, c.id ASC',
            ['versionid' => (int) $attempt->versionid, 'elangid' => (int) $attempt->elangid]
        );
        $gaps = [];
        if (!empty($cues)) {
            [$cuein, $cueparams] = $DB->get_in_or_equal(array_keys($cues));
            $gaps = $DB->get_records_select('elang_gap', "cueid $cuein", $cueparams, 'cueid ASC, sortorder ASC, id ASC');
        }

        $responsesbygap = [];
        foreach ($DB->get_records('elang_response', ['attemptid' => $attemptid]) as $response) {
            $responsesbygap[(int) $response->gapid] = $response;
        }

        $gaprows = [];
        foreach ($gaps as $gap) {
            $cue = $cues[$gap->cueid];
            $response = $responsesbygap[(int) $gap->id] ?? null;
            $gaprows[] = [
                'transcript' => (string) $cue->transcript,
                'solution' => (string) $gap->solution,
                'gradingalgorithm' => (string) $gap->gradingalgorithm,
                'responsetext' => $response ? (string) $response->responsetext : '',
                'resultstate' => $response ? (string) $response->resultstate : '',
                'accepted' => $response ? (int) $response->accepted : 0,
                'tries' => $response ? (int) $response->tries : 0,
                'hintlevel' => $response ? (int) $response->hintlevel : 0,
                'score' => $response ? (float) $response->score : 0.0,
            ];
        }

        return [
            'attempt' => [
                'attemptid' => (int) $attempt->id,
                'elangid' => (int) $attempt->elangid,
                'userid' => (int) $attempt->userid,
                'versionid' => (int) $attempt->versionid,
                'state' => $attempt->state,
                'totalgaps' => (int) $attempt->totalgaps,
                'answeredgaps' => (int) $attempt->answeredgaps,
                'correctgaps' => (int) $attempt->correctgaps,
                'exactgaps' => (int) $attempt->exactgaps,
                'hintedgaps' => (int) $attempt->hintedgaps,
                'score' => (float) $attempt->score,
                'timestart' => (int) $attempt->timestart,
                'timefinish' => (int) $attempt->timefinish,
            ],
            'gaps' => $gaprows,
        ];
    }
}
