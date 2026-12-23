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
 * The filters of the attempt report: every value is cast and range-checked
 * here, so a filter reaches a query only in the shape the query expects.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class report_filters {
    /** The states an attempt may be filtered to. */
    private const STATES = ['inprogress', 'finished', 'abandoned'];

    /**
     * Normalise a set of request filters to the ones this report understands.
     *
     * Every value is cast and range-checked here rather than at the call site,
     * so a filter can only ever reach the query in a shape the query expects.
     *
     * @param mixed[] $filters Raw filters: userid, state, from, to, attemptnumber
     * @return array<string, mixed> The accepted filters, with anything unusable removed
     */
    public static function clean(array $filters): array {
        $clean = [];

        if (!empty($filters['userid'])) {
            $clean['userid'] = (int) $filters['userid'];
        }
        if (!empty($filters['state']) && in_array($filters['state'], self::STATES, true)) {
            $clean['state'] = $filters['state'];
        }
        if (!empty($filters['from'])) {
            $clean['from'] = (int) $filters['from'];
        }
        if (!empty($filters['to'])) {
            $clean['to'] = (int) $filters['to'];
        }
        if (!empty($filters['attemptnumber'])) {
            $clean['attemptnumber'] = (int) $filters['attemptnumber'];
        }

        // A reversed range would silently return nothing and look like a bug in
        // the data rather than a typo in the form.
        if (isset($clean['from'], $clean['to']) && $clean['from'] > $clean['to']) {
            unset($clean['to']);
        }

        return $clean;
    }
}
