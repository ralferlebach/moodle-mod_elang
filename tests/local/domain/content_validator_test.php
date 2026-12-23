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
 * The storable invariants and resource limits of content_validator, at their
 * boundaries, with Unicode fixtures and a seeded fuzz run.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\content_validator
 * @covers     \mod_elang\local\grading\answer_evaluator
 */
final class content_validator_test extends \advanced_testcase {
    /**
     * Load the shared fixtures.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/content_fixtures.php');
        parent::setUpBeforeClass();
    }

    /**
     * One valid cue with one gap, one answer and one hint.
     *
     * @param array $gapoverrides Replaced gap fields
     * @param array $cueoverrides Replaced cue fields
     * @return array A cue list
     */
    private static function payload(array $gapoverrides = [], array $cueoverrides = []): array {
        return \mod_elang\fixtures\content_fixtures::payload($gapoverrides, $cueoverrides);
    }

    /**
     * The invalid fixtures.
     *
     * @return array
     */
    public static function invalid_payloads(): array {
        require_once(__DIR__ . '/../../fixtures/content_fixtures.php');
        return \mod_elang\fixtures\content_fixtures::invalid_payloads();
    }

    /**
     * The valid fixture passes.
     *
     * @return void
     */
    public function test_a_valid_payload_is_storable(): void {
        content_validator::assert_storable(self::payload());
        $this->assertFalse(content_validator::uses_regex(self::payload()));
    }

    /**
     * Every invalid fixture is refused with its own localised error.
     *
     * @dataProvider invalid_payloads
     * @param array $cues The cue list
     * @param string $errorcode The expected error
     * @return void
     */
    public function test_invalid_payloads_are_refused(array $cues, string $errorcode): void {
        try {
            content_validator::assert_storable($cues);
            $this->fail("Expected $errorcode");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
            $this->assertSame('mod_elang', $e->module);
        }
    }

    /**
     * Each count and length limit accepts its exact value and refuses one more.
     *
     * @return void
     */
    public function test_limits_hold_at_their_boundaries(): void {
        $answers = static fn(int $n) => array_map(
            static fn($i) => ['sortorder' => $i, 'answer' => "a$i", 'isregex' => 0],
            range(1, $n)
        );
        $hints = static fn(int $n) => array_map(
            static fn($i) => ['level' => $i, 'hinttype' => 'text', 'hinttext' => '', 'penalty' => 0],
            range(1, $n)
        );
        $cases = [
            'answers' => [
                self::payload(['answers' => $answers(content_validator::MAX_ANSWERS_PER_GAP)]),
                self::payload(['answers' => $answers(content_validator::MAX_ANSWERS_PER_GAP + 1)]),
            ],
            'hints' => [
                self::payload(['hints' => $hints(content_validator::MAX_HINTS_PER_GAP)]),
                self::payload(['hints' => $hints(content_validator::MAX_HINTS_PER_GAP + 1)]),
            ],
            'transcript' => [
                self::payload([], ['transcript' => str_repeat('é', content_validator::MAX_TRANSCRIPT_LENGTH)]),
                self::payload([], ['transcript' => str_repeat('é', content_validator::MAX_TRANSCRIPT_LENGTH + 1)]),
            ],
            'solution' => [
                self::payload(['solution' => str_repeat('猫', content_validator::MAX_ANSWER_LENGTH)]),
                self::payload(['solution' => str_repeat('猫', content_validator::MAX_ANSWER_LENGTH + 1)]),
            ],
            'hint text' => [
                self::payload(['hints' => [['level' => 1, 'hinttype' => 'text', 'penalty' => 0,
                    'hinttext' => str_repeat('x', content_validator::MAX_HINT_LENGTH)]]]),
                self::payload(['hints' => [['level' => 1, 'hinttype' => 'text', 'penalty' => 0,
                    'hinttext' => str_repeat('x', content_validator::MAX_HINT_LENGTH + 1)]]]),
            ],
            'regex length' => [
                self::payload(['answers' => [['sortorder' => 0, 'isregex' => 1,
                    'answer' => str_repeat('a', answer_evaluator::MAX_PATTERN_LENGTH)]]]),
                self::payload(['answers' => [['sortorder' => 0, 'isregex' => 1,
                    'answer' => str_repeat('a', answer_evaluator::MAX_PATTERN_LENGTH + 1)]]]),
            ],
            'maxlength' => [
                self::payload(['maxlength' => content_validator::MAX_MAXLENGTH]),
                self::payload(['maxlength' => content_validator::MAX_MAXLENGTH + 1]),
            ],
            'key length' => [
                self::payload([], ['cuekey' => str_repeat('k', content_validator::MAX_KEY_LENGTH)]),
                self::payload([], ['cuekey' => str_repeat('k', content_validator::MAX_KEY_LENGTH + 1)]),
            ],
        ];
        foreach ($cases as $name => [$atlimit, $above]) {
            content_validator::assert_storable($atlimit);
            try {
                content_validator::assert_storable($above);
                $this->fail("$name: one above the limit was accepted");
            } catch (\moodle_exception $e) {
                $this->assertContains(
                    $e->errorcode,
                    ['error_contentlimit', 'error_invalidregexpattern', 'error_invalidmaxlength'],
                    $name
                );
            }
        }

        $gaps = array_map(static fn($i) => self::payload(['gapkey' => "g$i"])[0]['gaps'][0], range(1, 101));
        $this->expectException(\moodle_exception::class);
        content_validator::assert_storable(self::payload([], ['gaps' => $gaps]));
    }

    /**
     * The limit message names the limit and what it counts, in the user's language.
     *
     * @return void
     */
    public function test_limit_errors_are_localised(): void {
        try {
            content_validator::assert_storable(self::payload(['gapkey' => str_repeat('k', 41)]));
            $this->fail('Expected a limit error');
        } catch (\moodle_exception $e) {
            $this->assertStringContainsString('40', $e->getMessage());
            $this->assertStringContainsString(get_string('limitname_characters', 'mod_elang'), $e->getMessage());
        }
    }

    /**
     * Right-to-left, CJK, combining characters and emoji from the supplementary
     * planes are ordinary content: storable, and offsets count characters.
     *
     * @return void
     */
    public function test_unicode_fixtures_are_storable(): void {
        $fixtures = [
            'rtl' => ['مرحبا بالعالم', 'بالعالم', 6],
            'cjk' => ['我喜欢学习中文', '学习', 3],
            'combining' => ["Cafe\u{0301} noir", "Cafe\u{0301}", 0],
            'emoji' => ['I 😀 cats', '😀', 2],
            'hebrew' => ['שלום עולם', 'עולם', 5],
        ];
        foreach ($fixtures as $name => [$transcript, $solution, $start]) {
            $cues = self::payload(
                ['charstart' => $start, 'charlength' => \core_text::strlen($solution), 'solution' => $solution,
                    'answers' => [], 'hints' => []],
                ['transcript' => $transcript]
            );
            content_validator::assert_storable($cues);
            $this->assertSame($solution, \core_text::substr($transcript, $start, \core_text::strlen($solution)), $name);
        }
    }

    /**
     * Regex classification: invalid, too costly, fine — and matching keeps its
     * meaning while the budget is in force, and puts PHP's limits back.
     *
     * @return void
     */
    public function test_regex_budget(): void {
        $this->assertSame(answer_evaluator::REGEX_OK, answer_evaluator::regex_problem('^ch(at|ien)s?$'));
        $this->assertSame(answer_evaluator::REGEX_INVALID, answer_evaluator::regex_problem('(ch'));
        $this->assertSame(answer_evaluator::REGEX_TOO_COSTLY, answer_evaluator::regex_problem('^(a+)+$'));
        $this->assertSame(answer_evaluator::REGEX_TOO_COSTLY, answer_evaluator::regex_problem('^(a|a)*$'));
        $this->assertSame(answer_evaluator::REGEX_TOO_COSTLY, answer_evaluator::regex_problem('^(\d+)+$'));
        $this->assertSame(answer_evaluator::REGEX_INVALID, answer_evaluator::regex_problem("\xC3\x28"));

        $backtrack = ini_get('pcre.backtrack_limit');
        $recursion = ini_get('pcre.recursion_limit');
        answer_evaluator::regex_problem('^(a+)+$');
        $this->assertSame($backtrack, ini_get('pcre.backtrack_limit'));
        $this->assertSame($recursion, ini_get('pcre.recursion_limit'));

        $evaluator = new answer_evaluator(new \mod_elang\local\grading\script_handler_manager([]));
        $answers = [(object) ['id' => 1, 'answer' => '^ch(at|ien)s?$', 'isregex' => 1, 'sortorder' => 0]];
        $this->assertTrue($evaluator->evaluate('chat', answer_evaluator::ALGORITHM_EXACT, $answers, 'fr', 'chiens', 0.8)->accepted);
        $this->assertFalse($evaluator->evaluate('chat', answer_evaluator::ALGORITHM_EXACT, $answers, 'fr', "ch\xC3\x28", 0.8)
            ->accepted);
    }

    /**
     * Seeded fuzzing: random mutations of a valid payload either pass or are
     * refused with a moodle_exception — never a PHP error, a type error or a
     * database exception. The seed is fixed so a failure reproduces exactly.
     *
     * @return void
     */
    public function test_seeded_fuzzing_never_escapes_as_an_unexpected_error(): void {
        mt_srand(20261208);
        $values = [-1, 0, 1, 2, 40, 41, PHP_INT_MAX, -PHP_INT_MAX, 1.5, NAN, INF, '', ' ', 'x', "\xFF", '😀', '(a+)+',
            str_repeat('a', 2001), null, '1e309', 'javascript:x', 'https://example.org/'];
        $paths = [
            ['cuekey'], ['starttime'], ['endtime'], ['transcript'],
            ['gaps', 0, 'gapkey'], ['gaps', 0, 'charstart'], ['gaps', 0, 'charlength'], ['gaps', 0, 'solution'],
            ['gaps', 0, 'gradingalgorithm'], ['gaps', 0, 'maxlength'], ['gaps', 0, 'linkurl'],
            ['gaps', 0, 'answers', 0, 'answer'], ['gaps', 0, 'answers', 0, 'isregex'],
            ['gaps', 0, 'hints', 0, 'level'], ['gaps', 0, 'hints', 0, 'hinttype'], ['gaps', 0, 'hints', 0, 'penalty'],
            ['gaps', 0, 'hints', 0, 'hinttext'],
        ];
        $refused = 0;
        for ($i = 0; $i < 400; $i++) {
            $cues = self::payload();
            for ($m = mt_rand(1, 3); $m > 0; $m--) {
                $ref = &$cues[0];
                foreach ($paths[mt_rand(0, count($paths) - 1)] as $step) {
                    $ref = &$ref[$step];
                }
                $ref = $values[mt_rand(0, count($values) - 1)];
                unset($ref);
            }
            try {
                content_validator::assert_storable($cues);
            } catch (\moodle_exception $e) {
                $refused++;
                $this->assertSame('mod_elang', $e->module, "iteration $i");
            }
        }
        $this->assertGreaterThan(200, $refused);
    }

    /**
     * A version at every total limit at once: MAX_CUES cues, MAX_GAPS gaps,
     * MAX_ANSWERS answer variants (MAX_REGEX_ANSWERS of them regular
     * expressions), MAX_HINTS hints and exactly MAX_CONTENT_CHARS characters.
     *
     * @return array The cue list
     */
    private static function maximum_version(): array {
        $regexleft = content_validator::MAX_REGEX_ANSWERS;
        $cues = [];
        $gapsleft = content_validator::MAX_GAPS;
        for ($c = 0; $c < content_validator::MAX_CUES; $c++) {
            $n = intdiv($gapsleft, content_validator::MAX_CUES - $c);
            $gapsleft -= $n;
            $gaps = [];
            for ($g = 0; $g < $n; $g++) {
                $gaps[] = self::maximum_gap($g, $regexleft);
            }
            $cues[] = ['cuekey' => "c$c", 'sortorder' => $c, 'starttime' => $c * 1000, 'endtime' => $c * 1000 + 900,
                'transcript' => '', 'transcriptformat' => FORMAT_PLAIN, 'gaps' => $gaps];
        }
        // Fill the transcripts up to exactly the character budget.
        $left = content_validator::MAX_CONTENT_CHARS - self::counted_chars($cues);
        foreach (array_keys($cues) as $c) {
            $len = intdiv($left, content_validator::MAX_CUES - $c);
            $left -= $len;
            $cues[$c]['transcript'] = mb_substr(str_repeat('chat é ', intdiv($len, 7) + 1), 0, $len);
        }
        return $cues;
    }

    /**
     * One gap of the maximum version, with its share of the answer variants
     * and hints; the first MAX_REGEX_ANSWERS variants are regular expressions.
     *
     * @param int $g The gap's position in its cue
     * @param int $regexleft Regular expressions still to hand out, counted down
     * @return array
     */
    private static function maximum_gap(int $g, int &$regexleft): array {
        $answers = [];
        for ($a = 0; $a < intdiv(content_validator::MAX_ANSWERS, content_validator::MAX_GAPS); $a++) {
            $isregex = $regexleft > 0 ? 1 : 0;
            $regexleft -= $isregex;
            // Distinct patterns: every one is compiled and probed.
            $pattern = 'ch[ae]t' . $regexleft . 's?';
            $answers[] = ['sortorder' => $a, 'answer' => $isregex ? $pattern : 'chats', 'isregex' => $isregex];
        }
        $hints = [];
        for ($h = 1; $h <= intdiv(content_validator::MAX_HINTS, content_validator::MAX_GAPS); $h++) {
            $hints[] = ['level' => $h, 'hinttype' => 'text', 'hinttext' => 'animal', 'penalty' => 0.1];
        }
        return ['gapkey' => "g$g", 'sortorder' => $g, 'charstart' => $g * 5, 'charlength' => 4,
            'solution' => 'chat', 'gradingalgorithm' => answer_evaluator::ALGORITHM_EXACT, 'maxlength' => 0,
            'linkurl' => '', 'answers' => $answers, 'hints' => $hints];
    }

    /**
     * The characters the budget counts in a cue list, transcripts aside.
     *
     * @param array $cues The cue list
     * @return int
     */
    private static function counted_chars(array $cues): int {
        $used = 0;
        foreach ($cues as $cue) {
            $used += mb_strlen($cue['cuekey']);
            foreach ($cue['gaps'] as $gap) {
                $used += mb_strlen($gap['solution']) + mb_strlen($gap['gapkey']);
                $used += array_sum(array_map('mb_strlen', array_column($gap['answers'], 'answer')));
                $used += array_sum(array_map('mb_strlen', array_column($gap['hints'], 'hinttext')));
            }
        }
        return $used;
    }

    /**
     * Performance budget at the real limits: a version at every total limit
     * at once (cues, gaps, answers, regex answers, hints, characters) is
     * validated inside the documented runtime and memory budget, and one more
     * of anything is refused — quickly, before the item checks run.
     *
     * Runtime and peak memory are written to the test output for the record
     * in docs/dev/content-limits.md.
     *
     * The group lets targeted mutation runs (tests/coverage/mutation.json)
     * leave this cost measurement out; every normal suite runs it.
     *
     * @group mod_elang_budget
     * @return void
     */
    public function test_maximum_size_content_stays_inside_the_budget(): void {
        $before = memory_get_usage();
        $cues = self::maximum_version();
        $payload = (memory_get_usage() - $before) / 1048576;
        $count = fn(string $k) => array_sum(array_map(fn($c) => array_sum(array_map(fn($g) => count($g[$k]), $c['gaps'])), $cues));
        $this->assertCount(content_validator::MAX_CUES, $cues);
        $this->assertSame(content_validator::MAX_GAPS, array_sum(array_map(fn($c) => count($c['gaps']), $cues)));
        $this->assertSame(content_validator::MAX_ANSWERS, $count('answers'));
        $this->assertSame(content_validator::MAX_HINTS, $count('hints'));

        $memory = memory_get_usage();
        // PHP 8.2+ can reset the peak, so it measures this validation alone.
        // The plugin supports PHP 8.1, where the function does not exist; it is
        // called by name behind the check, so the file still runs on 8.1 and the
        // static 8.1 check judges the code as it executes there. On 8.1 the peak
        // would be that of the whole test run, so it is not asserted there.
        $resetpeak = 'memory_reset_peak_usage';
        $measurable = function_exists($resetpeak);
        if ($measurable) {
            $resetpeak();
        }
        $start = microtime(true);
        content_validator::assert_storable($cues);
        $elapsed = microtime(true) - $start;
        $peak = (memory_get_peak_usage() - $memory) / 1048576;
        $format = "\n[budget] maximum version (payload %.1f MB in PHP): validated in %.2f s, peak %s above the payload\n";
        fwrite(STDERR, sprintf($format, $payload, $elapsed, $measurable ? sprintf('%.1f MB', $peak) : 'not measurable on PHP 8.1'));
        $this->assertLessThan(20.0, $elapsed, 'Validating the maximum size took ' . round($elapsed, 2) . ' s');
        if ($measurable) {
            $this->assertLessThan(64.0, $peak, 'Validating the maximum size used ' . round($peak, 1) . ' MB');
        }

        $last = count($cues) - 1;
        $over = [
            'one cue more' => function (array &$c) {
                $c[] = self::payload([], ['cuekey' => 'one-too-many', 'transcript' => '', 'gaps' => []])[0];
            },
            'one gap more' => function (array &$c) use ($last) {
                $gap = $c[$last]['gaps'][0];
                $gap['gapkey'] = 'extra';
                $gap['answers'] = [];
                $gap['hints'] = [];
                $gap['solution'] = '';
                $c[$last]['gaps'][] = $gap;
            },
            'one answer more' => function (array &$c) use ($last) {
                $c[$last]['gaps'][0]['answers'][] = ['sortorder' => 99, 'answer' => '', 'isregex' => 0];
            },
            'one regex answer more' => function (array &$c) use ($last) {
                $c[$last]['gaps'][0]['answers'][0]['isregex'] = 1;
            },
            'one hint more' => function (array &$c) use ($last) {
                $c[$last]['gaps'][0]['hints'][] = ['level' => 9, 'hinttype' => 'text', 'hinttext' => '', 'penalty' => 0];
            },
            'one character more' => function (array &$c) use ($last) {
                $c[$last]['transcript'] .= 'x';
            },
        ];
        foreach ($over as $name => $grow) {
            $copy = $cues;
            $grow($copy);
            $start = microtime(true);
            try {
                content_validator::assert_storable($copy);
                $this->fail("$name above the limit was accepted");
            } catch (\moodle_exception $e) {
                $this->assertSame('error_contentlimit', $e->errorcode, $name);
            }
            $refusal = microtime(true) - $start;
            fwrite(STDERR, sprintf("[budget] %s: refused in %.3f s\n", $name, $refusal));
            $this->assertLessThan(2.0, $refusal, "$name: the refusal must come from counting, before the item checks");
        }
    }
}
