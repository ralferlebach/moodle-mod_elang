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

use mod_elang\local\grading\answer_evaluator;

/**
 * The hard invariants every stored piece of exercise content must satisfy.
 *
 * One validator for every way content reaches the database: the editor's full
 * and delta saves, publishing, the version-1 migration and backup restore. Each
 * of those used to check what it happened to know about, and restore checked
 * nothing at all. Now they all ask this class, so a rule added here holds on
 * every path at once.
 *
 * Two levels, deliberately:
 *
 *  - storable (this class): what may be in the database at all — types, enums,
 *    identity keys, offsets and times inside fixed bounds, valid UTF-8, hint
 *    levels, penalties, regular expressions that compile and stay inside the
 *    evaluation budget, and the size limits below. A half-finished draft must
 *    still pass this, because whatever is stored is eventually read by the
 *    grading engine.
 *  - publishable (version_validator): what learners may be given — every gap
 *    inside its transcript, cues in time order, at least one gap, and so on.
 *    A draft may legitimately be unfinished; a published version may not.
 *
 * The limits are generous for real exercises (a 90-minute lecture has a few
 * hundred cues) and exist so that no request, import or backup can make the
 * server store or grade something unbounded. They are documented in
 * docs/dev/content-limits.md.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class content_validator {
    /** @var int Cues per version. Same bound as the subtitle importer. */
    public const MAX_CUES = 4000;

    /** @var int Gaps in one cue. */
    public const MAX_GAPS_PER_CUE = 100;

    /** @var int Gaps in one version. */
    public const MAX_GAPS = 10000;

    /** @var int Accepted-answer variants per gap. */
    public const MAX_ANSWERS_PER_GAP = 50;

    /** @var int Hint levels per gap; levels run from 1 to this. */
    public const MAX_HINTS_PER_GAP = 10;

    /** @var int Characters in one cue's transcript. */
    public const MAX_TRANSCRIPT_LENGTH = 10000;

    /** @var int Characters in a solution or a plain answer variant. */
    public const MAX_ANSWER_LENGTH = 1000;

    /** @var int Characters in a hint text. */
    public const MAX_HINT_LENGTH = 2000;

    /** @var int Characters in a cue or gap key (database column length). */
    public const MAX_KEY_LENGTH = 40;

    /** @var int Characters in a gap link (database column length). */
    public const MAX_LINK_LENGTH = 255;

    /** @var int Upper bound of a gap's learner input limit. */
    public const MAX_MAXLENGTH = 1000;

    /** @var int Cue times in milliseconds: no recording is longer than a day. */
    public const MAX_TIME_MS = 86400000;

    /**
     * @var int Accepted-answer variants in one version, all gaps together.
     * The per-gap bound alone would allow 10 000 x 50; this keeps a version's
     * grading data, and the regex checks it triggers, proportionate.
     */
    public const MAX_ANSWERS = 20000;

    /** @var int Hints in one version, all gaps together. */
    public const MAX_HINTS = 20000;

    /** @var int Answer variants marked as regular expressions in one version (each is probed when saved). */
    public const MAX_REGEX_ANSWERS = 1000;

    /**
     * @var int Characters of text in one version: transcripts, solutions,
     * answer variants, hint texts, keys and links together. The per-field
     * limits alone would allow hundreds of millions; 4 million characters is
     * far beyond any real exercise (a 90-minute lecture transcript is about
     * 100 000) and bounds what one request, import or backup can make the
     * server hold and store.
     */
    public const MAX_CONTENT_CHARS = 4000000;

    /** @var string[] Hint types the player knows how to render. */
    public const HINT_TYPES = ['text', 'firstletter', 'wordlength', 'partial', 'solution', 'translation'];

    /**
     * Throw on the first storable-invariant violation in a cue list.
     *
     * @param array<string,mixed>[] $cues The cue list in the save-payload shape, each with nested gaps/answers/hints
     * @return void
     * @throws \moodle_exception With a localised message naming the problem
     */
    public static function assert_storable(array $cues): void {
        self::limit(count($cues), self::MAX_CUES, 'cues');
        // The whole payload is measured first, with nothing but counting, so
        // an oversized one is refused before any per-item work (UTF-8 checks,
        // regex probes) is spent on it.
        self::assert_budget($cues);

        $knownalgorithms = [answer_evaluator::ALGORITHM_EXACT, answer_evaluator::ALGORITHM_WORDRECOGNIZED];
        $totalgaps = 0;
        $seencuekeys = [];
        foreach ($cues as $cue) {
            $cuekey = (string) $cue['cuekey'];
            self::key($cuekey);
            if (isset($seencuekeys[$cuekey])) {
                throw new \moodle_exception('error_duplicatecuekey', 'mod_elang', '', s($cuekey));
            }
            $seencuekeys[$cuekey] = true;

            foreach (['starttime', 'endtime'] as $field) {
                $time = self::int_value($cue[$field] ?? null);
                if ($time === null || $time < 0 || $time > self::MAX_TIME_MS) {
                    throw new \moodle_exception('error_invalidcuetime', 'mod_elang');
                }
            }
            self::text((string) $cue['transcript'], self::MAX_TRANSCRIPT_LENGTH);

            $gaps = $cue['gaps'] ?? [];
            if (!is_array($gaps)) {
                throw new \moodle_exception('error_invalidtext', 'mod_elang');
            }
            self::limit(count($gaps), self::MAX_GAPS_PER_CUE, 'gapspercue');
            $totalgaps += count($gaps);
            self::limit($totalgaps, self::MAX_GAPS, 'gaps');

            $seengapkeys = [];
            foreach ($gaps as $gap) {
                $gapkey = (string) $gap['gapkey'];
                self::key($gapkey);
                if (isset($seengapkeys[$gapkey])) {
                    throw new \moodle_exception('error_duplicategapkey', 'mod_elang', '', s($gapkey));
                }
                $seengapkeys[$gapkey] = true;

                $charstart = self::int_value($gap['charstart'] ?? null);
                $charlength = self::int_value($gap['charlength'] ?? null);
                if ($charstart === null || $charlength === null || $charstart < 0 || $charlength < 0) {
                    throw new \moodle_exception('error_negativegapoffset', 'mod_elang');
                }
                // Each is bounded before they are added, so the sum cannot overflow.
                self::limit($charstart, self::MAX_TRANSCRIPT_LENGTH, 'characters');
                self::limit($charlength, self::MAX_TRANSCRIPT_LENGTH, 'characters');
                self::limit($charstart + $charlength, self::MAX_TRANSCRIPT_LENGTH, 'characters');

                self::text((string) $gap['solution'], self::MAX_ANSWER_LENGTH);
                if (!in_array($gap['gradingalgorithm'] ?? null, $knownalgorithms, true)) {
                    $algorithm = s((string) ($gap['gradingalgorithm'] ?? ''));
                    throw new \moodle_exception('error_invalidgradingalgorithm', 'mod_elang', '', $algorithm);
                }
                $maxlength = self::int_value($gap['maxlength'] ?? 0);
                if ($maxlength === null || $maxlength < 0 || $maxlength > self::MAX_MAXLENGTH) {
                    throw new \moodle_exception('error_invalidmaxlength', 'mod_elang', '', self::MAX_MAXLENGTH);
                }
                self::link((string) ($gap['linkurl'] ?? ''));

                $answers = $gap['answers'] ?? [];
                if (!is_array($answers)) {
                    throw new \moodle_exception('error_invalidtext', 'mod_elang');
                }
                self::limit(count($answers), self::MAX_ANSWERS_PER_GAP, 'answers');
                foreach ($answers as $answer) {
                    $isregex = self::int_value($answer['isregex'] ?? null);
                    if ($isregex !== 0 && $isregex !== 1) {
                        throw new \moodle_exception('error_invalidisregex', 'mod_elang');
                    }
                    if ($isregex === 1) {
                        self::text((string) $answer['answer'], answer_evaluator::MAX_PATTERN_LENGTH);
                        $pattern = (string) $answer['answer'];
                        $problem = answer_evaluator::regex_problem($pattern);
                        if ($problem === answer_evaluator::REGEX_INVALID) {
                            throw new \moodle_exception('error_invalidregexpattern', 'mod_elang', '', s($pattern));
                        }
                        if ($problem === answer_evaluator::REGEX_TOO_COSTLY) {
                            throw new \moodle_exception('error_regextoocostly', 'mod_elang', '', s($pattern));
                        }
                    } else {
                        self::text((string) $answer['answer'], self::MAX_ANSWER_LENGTH);
                    }
                }

                $hints = $gap['hints'] ?? [];
                if (!is_array($hints)) {
                    throw new \moodle_exception('error_invalidtext', 'mod_elang');
                }
                self::limit(count($hints), self::MAX_HINTS_PER_GAP, 'hints');
                $seenlevels = [];
                foreach ($hints as $hint) {
                    $level = self::int_value($hint['level'] ?? null);
                    if ($level === null || $level < 1 || $level > self::MAX_HINTS_PER_GAP) {
                        throw new \moodle_exception('error_invalidhintlevel', 'mod_elang', '', self::MAX_HINTS_PER_GAP);
                    }
                    if (isset($seenlevels[$level])) {
                        throw new \moodle_exception('error_duplicatehintlevel', 'mod_elang', '', $level);
                    }
                    $seenlevels[$level] = true;

                    $penalty = $hint['penalty'] ?? null;
                    if (
                        !is_numeric($penalty) || !is_finite((float) $penalty)
                        || (float) $penalty < 0.0 || (float) $penalty > 1.0
                    ) {
                        throw new \moodle_exception('error_invalidpenalty', 'mod_elang');
                    }
                    if (!in_array($hint['hinttype'] ?? null, self::HINT_TYPES, true)) {
                        $hinttype = s((string) ($hint['hinttype'] ?? ''));
                        throw new \moodle_exception('error_invalidhinttype', 'mod_elang', '', $hinttype);
                    }
                    self::text((string) ($hint['hinttext'] ?? ''), self::MAX_HINT_LENGTH);
                }
            }
        }
    }

    /**
     * Refuse a cue list whose totals exceed the version budget.
     *
     * Only counts and lengths: cheap enough to run before anything else, and
     * shared by every channel (the same totals are checked against the stored
     * version after a delta save, and while a backup is being read).
     *
     * @param array<string,mixed>[] $cues The cue list
     * @return void
     * @throws \moodle_exception error_contentlimit naming the exceeded total
     */
    public static function assert_budget(array $cues): void {
        $totals = ['gaps' => 0, 'totalanswers' => 0, 'totalhints' => 0, 'regexanswers' => 0, 'contentchars' => 0];
        foreach ($cues as $cue) {
            if (!is_array($cue)) {
                throw new \moodle_exception('error_invalidtext', 'mod_elang');
            }
            $totals['contentchars'] += self::chars($cue['transcript'] ?? '') + self::chars($cue['cuekey'] ?? '');
            $gaps = is_array($cue['gaps'] ?? null) ? $cue['gaps'] : [];
            $totals['gaps'] += count($gaps);
            foreach ($gaps as $gap) {
                $totals['contentchars'] += self::chars($gap['solution'] ?? '') + self::chars($gap['gapkey'] ?? '')
                    + self::chars($gap['linkurl'] ?? '');
                $answers = is_array($gap['answers'] ?? null) ? $gap['answers'] : [];
                $hints = is_array($gap['hints'] ?? null) ? $gap['hints'] : [];
                $totals['totalanswers'] += count($answers);
                $totals['totalhints'] += count($hints);
                foreach ($answers as $answer) {
                    $totals['contentchars'] += self::chars($answer['answer'] ?? '');
                    $totals['regexanswers'] += (int) (($answer['isregex'] ?? 0) == 1);
                }
                foreach ($hints as $hint) {
                    $totals['contentchars'] += self::chars($hint['hinttext'] ?? '');
                }
            }
            // Checked as the totals grow, so a huge payload stops early.
            self::assert_totals($totals);
        }
    }

    /**
     * Refuse totals above the version budget.
     *
     * @param mixed[] $totals gaps, totalanswers, totalhints, regexanswers, contentchars
     * @return void
     */
    public static function assert_totals(array $totals): void {
        self::limit($totals['gaps'] ?? 0, self::MAX_GAPS, 'gaps');
        self::limit($totals['totalanswers'] ?? 0, self::MAX_ANSWERS, 'totalanswers');
        self::limit($totals['totalhints'] ?? 0, self::MAX_HINTS, 'totalhints');
        self::limit($totals['regexanswers'] ?? 0, self::MAX_REGEX_ANSWERS, 'regexanswers');
        self::limit($totals['contentchars'] ?? 0, self::MAX_CONTENT_CHARS, 'contentchars');
    }

    /**
     * Length of a value in characters for budgeting; bytes for invalid UTF-8,
     * which the item checks refuse later anyway.
     *
     * @param mixed $value The value
     * @return int
     */
    private static function chars($value): int {
        if (!is_scalar($value)) {
            return 0;
        }
        $value = (string) $value;
        return mb_check_encoding($value, 'UTF-8') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    /**
     * Whether any answer variant of a cue list is a regular expression.
     *
     * @param array<string,mixed>[] $cues The cue list
     * @return bool
     */
    public static function uses_regex(array $cues): bool {
        foreach ($cues as $cue) {
            foreach ($cue['gaps'] ?? [] as $gap) {
                foreach ($gap['answers'] ?? [] as $answer) {
                    if ((int) $answer['isregex'] === 1) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /**
     * An integer value as the database will store it, or null when the value
     * is not a whole number in range: a float with a fraction, NaN, infinity,
     * a numeric string with an exponent or decimals, an array.
     *
     * @param mixed $value The value
     * @return int|null
     */
    private static function int_value($value): ?int {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value)) {
            return is_finite($value) && floor($value) === $value && abs($value) < 1e15 ? (int) $value : null;
        }
        if (is_string($value) && preg_match('/^-?\d{1,15}$/', trim($value))) {
            return (int) $value;
        }
        if (is_bool($value)) {
            return (int) $value;
        }
        return null;
    }

    /**
     * Refuse a count or length above its limit.
     *
     * @param int $value The value
     * @param int $limit Its maximum
     * @param string $what cues, gaps, answers, hints or characters
     * @return void
     * @throws \moodle_exception When the value exceeds the limit
     */
    private static function limit(int $value, int $limit, string $what): void {
        if ($value > $limit) {
            throw new \moodle_exception('error_contentlimit', 'mod_elang', '', (object) [
                'limit' => $limit,
                'what' => get_string('limitname_' . $what, 'mod_elang'),
            ]);
        }
    }

    /**
     * Refuse text that is not valid UTF-8 or longer than allowed.
     *
     * @param string $text The text
     * @param int $limit Maximum length in characters
     * @return void
     * @throws \moodle_exception When the text is invalid or too long
     */
    private static function text(string $text, int $limit): void {
        if (!mb_check_encoding($text, 'UTF-8')) {
            throw new \moodle_exception('error_invalidtext', 'mod_elang');
        }
        self::limit(\core_text::strlen($text), $limit, 'characters');
    }

    /**
     * Refuse an empty or over-long identity key.
     *
     * @param string $key The cue or gap key
     * @return void
     * @throws \moodle_exception When the key is unusable
     */
    private static function key(string $key): void {
        if ($key === '' || !mb_check_encoding($key, 'UTF-8')) {
            throw new \moodle_exception('error_invalidtext', 'mod_elang');
        }
        self::limit(\core_text::strlen($key), self::MAX_KEY_LENGTH, 'characters');
    }

    /**
     * Refuse a gap link that is not an absolute http(s) address.
     *
     * @param string $url The link, or an empty string for none
     * @return void
     * @throws \moodle_exception When the link is not acceptable
     */
    private static function link(string $url): void {
        if ($url === '') {
            return;
        }
        self::limit(\core_text::strlen($url), self::MAX_LINK_LENGTH, 'characters');
        if (!media_policy::is_http_url($url)) {
            throw new \moodle_exception('error_invalidlinkurl', 'mod_elang');
        }
    }
}
