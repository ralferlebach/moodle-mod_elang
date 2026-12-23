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
 * Recording behaviour shared by the statement recorders.
 *
 * Part of the query-plan phase of tests/load/bench.php (#52): the site's own
 * database driver, plus a record of the SQL and parameters of every statement
 * it sends, exactly as sent. Loaded only by bench.php, on the PHPUnit site.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * The recording behaviour shared by the driver subclasses.
 */
trait elang_bench_recording {
    /** @var array<int, array{sql: string, params: array, type: int}> Statements sent while recording. */
    public $recorded = [];

    /** @var bool Whether statements are being recorded. */
    public $recording = false;

    /**
     * Remember the statement, then let the driver do its usual bookkeeping.
     *
     * @param string $sql The statement as the driver sends it
     * @param array|null $params Its bound parameters
     * @param int $type SQL_QUERY_SELECT, SQL_QUERY_UPDATE, ...
     * @param mixed $extrainfo Driver specific
     * @return void
     */
    protected function query_start($sql, ?array $params, $type, $extrainfo = null) {
        if ($this->recording) {
            $this->recorded[] = ['sql' => (string) $sql, 'params' => array_values((array) $params), 'type' => (int) $type];
        }
        parent::query_start($sql, $params, $type, $extrainfo);
    }
}
