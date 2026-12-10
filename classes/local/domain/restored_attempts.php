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

use mod_elang\local\grading\grading_result;
use stdClass;

/**
 * The rules a restored attempt and its answers must meet (#34 AK4).
 *
 * Restore never grades again: each answer's historical result stands as it
 * was recorded. These rules only check that the recorded values are possible
 * and that an attempt's stored totals follow from the answers restored with
 * it — the same arithmetic attempt_manager::recalculate_attempt_aggregates()
 * applies when it grades, with the hint penalties of the restored and
 * already validated version.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class restored_attempts {
    /** @var float Tolerance for scores stored with five decimals. */
    private const TOLERANCE = 0.000011;

    /** @var mixed[] Derived totals of an attempt without answers. */
    private const NO_ANSWERS = ['answered' => 0, 'exact' => 0, 'correct' => 0, 'hinted' => 0, 'points' => 0.0,
        'responsescores' => true];

    /**
     * Whether an attempt state is one the plugin writes.
     *
     * @param string $state The recorded state
     * @return bool
     */
    public static function is_state(string $state): bool {
        return in_array($state, [attempt_manager::STATE_INPROGRESS, attempt_manager::STATE_FINISHED,
            attempt_manager::STATE_ABANDONED], true);
    }

    /**
     * Whether a recorded result and acceptance can occur together: the result
     * is one the evaluator returns, and only a matching answer was accepted.
     *
     * @param string $resultstate The recorded result state
     * @param string $accepted The recorded acceptance, '0' or '1'
     * @return bool
     */
    public static function is_result(string $resultstate, string $accepted): bool {
        $states = [
            grading_result::RESULTSTATE_EXACT, grading_result::RESULTSTATE_WORDRECOGNIZED,
            grading_result::RESULTSTATE_INCORRECT, grading_result::RESULTSTATE_EMPTY,
        ];
        $matched = [grading_result::RESULTSTATE_EXACT, grading_result::RESULTSTATE_WORDRECOGNIZED];
        if (!in_array($resultstate, $states, true) || !in_array($accepted, ['0', '1'], true)) {
            return false;
        }
        return $accepted === '0' || in_array($resultstate, $matched, true);
    }

    /**
     * What each attempt's counters and scores must be, given the answers
     * that were restored with it.
     *
     * @param int $elangid The restored activity
     * @return array<int,mixed[]> attempt id => its derived totals (the keys of add())
     */
    public static function derive(int $elangid): array {
        global $DB;

        $penalties = [];
        $hints = $DB->get_recordset_sql(
            'SELECT h.gapid, h.level, h.penalty
               FROM {elang_gaphint} h
               JOIN {elang_gap} g ON g.id = h.gapid
               JOIN {elang_cue} c ON c.id = g.cueid
               JOIN {elang_version} v ON v.id = c.versionid
              WHERE v.elangid = ?',
            [$elangid]
        );
        foreach ($hints as $hint) {
            $penalties[$hint->gapid . ':' . $hint->level] = (float) $hint->penalty;
        }
        $hints->close();

        $derived = [];
        $responses = $DB->get_recordset_sql(
            'SELECT r.id, r.attemptid, r.gapid, r.resultstate, r.accepted, r.hintlevel, r.score
               FROM {elang_response} r
               JOIN {elang_attempt} a ON a.id = r.attemptid
              WHERE a.elangid = ?',
            [$elangid]
        );
        foreach ($responses as $response) {
            $derived[$response->attemptid] = self::add($derived[$response->attemptid] ?? self::NO_ANSWERS, $response, $penalties);
        }
        $responses->close();

        return $derived;
    }

    /**
     * Add one answer to an attempt's derived totals.
     *
     * @param mixed[] $d The totals so far
     * @param stdClass $response The answer
     * @param float[] $penalties "gapid:level" => penalty
     * @return mixed[] The new totals: answered, exact, correct, hinted, points, responsescores
     */
    private static function add(array $d, stdClass $response, array $penalties): array {
        $level = (int) $response->hintlevel;
        $penalty = $level > 0 ? ($penalties[$response->gapid . ':' . $level] ?? 0.0) : 0.0;
        $score = (int) $response->accepted ? min(1.0, max(0.0, 1.0 - $penalty)) : 0.0;

        $d['answered'] += $response->resultstate !== grading_result::RESULTSTATE_EMPTY ? 1 : 0;
        $d['exact'] += $response->resultstate === grading_result::RESULTSTATE_EXACT ? 1 : 0;
        $d['correct'] += (int) $response->accepted;
        $d['hinted'] += $level > 0 ? 1 : 0;
        $d['points'] += $score;
        $d['responsescores'] = $d['responsescores'] && abs((float) $response->score - $score) < self::TOLERANCE;
        return $d;
    }

    /**
     * Whether an attempt's stored counters and score follow from its answers.
     *
     * @param stdClass $attempt Attempt row with counters, totalgaps and score
     * @param mixed[]|null $derived Its entry from derive(), null when it has no answers
     * @return bool
     */
    public static function matches(stdClass $attempt, ?array $derived): bool {
        $derived = $derived ?? self::NO_ANSWERS;
        $total = (int) $attempt->totalgaps;
        $score = $total > 0 ? min(1.0, max(0.0, round($derived['points'] / $total, 5))) : 0.0;

        return $derived['responsescores']
            && (int) $attempt->answeredgaps === $derived['answered']
            && (int) $attempt->exactgaps === $derived['exact']
            && (int) $attempt->correctgaps === $derived['correct']
            && (int) $attempt->hintedgaps === $derived['hinted']
            && abs((float) $attempt->score - $score) < self::TOLERANCE;
    }
}
