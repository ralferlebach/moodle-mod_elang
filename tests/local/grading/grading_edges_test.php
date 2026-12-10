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

namespace mod_elang\local\grading;

use mod_elang\fixtures\fake_script_handler;

/**
 * Edge decisions of grading (#49 AK2, critical module "grading evaluator").
 *
 * Which script handler decides a language, what the default handler
 * normalises, and how a regex answer treats input it must not even try to
 * match. A grading decision that goes the wrong way here changes a learner's
 * grade.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\script_handler_manager
 * @covers     \mod_elang\local\grading\latin_script_handler
 * @covers     \mod_elang\local\grading\grading_result
 * @covers     \mod_elang\local\grading\answer_evaluator
 */
final class grading_edges_test extends \advanced_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/fake_script_handler.php');
        parent::setUpBeforeClass();
    }

    /**
     * Handler lookup: empty and unknown codes fall back, codes are trimmed and case-insensitive, subtags fall back to the primary.
     *
     * @return void
     */
    public function test_handler_lookup_rules(): void {
        $korean = new fake_script_handler(['KO']);
        $chinese = new fake_script_handler(['zh']);
        $default = new latin_script_handler();
        $manager = new script_handler_manager([$korean, $chinese], $default);

        $this->assertSame($default, $manager->get_handler_for_language(''));
        $this->assertSame($default, $manager->get_handler_for_language('   '));
        $this->assertSame($korean, $manager->get_handler_for_language(' ko '), 'trimmed, and claimed codes are case-insensitive');
        $this->assertSame($korean, $manager->get_handler_for_language('Ko-KR'), 'region subtag falls back to the language');
        $this->assertSame($chinese, $manager->get_handler_for_language('zh-Hans'));
        $this->assertSame($default, $manager->get_handler_for_language('de'));
        $this->assertSame($default, $manager->get_handler_for_language('kok'), 'a code is not matched by prefix');
    }

    /**
     * Without an explicit list the manager discovers installed elangscript subplugins and falls back to Latin rules.
     *
     * @return void
     */
    public function test_discovery_without_subplugins_uses_the_latin_default(): void {
        $manager = new script_handler_manager();
        $installed = array_keys(\core_component::get_plugin_list('elangscript'));
        foreach (['de', 'fr', 'xx-unknown'] as $code) {
            $handler = $manager->get_handler_for_language($code);
            if ($installed === []) {
                $this->assertInstanceOf(latin_script_handler::class, $handler, $code);
            }
            $this->assertInstanceOf(script_handler::class, $handler, $code);
        }
    }

    /**
     * The Latin handler claims no code, composes Unicode and collapses whitespace for exact matching.
     *
     * @return void
     */
    public function test_latin_exact_normalisation(): void {
        $handler = new latin_script_handler();
        $this->assertSame([], $handler->get_supported_codes());
        $decomposed = "cafe\u{0301}";
        $this->assertSame('café', $handler->normalise_for_exact("  $decomposed  "));
        $this->assertSame('le chat dort', $handler->normalise_for_exact("le \t chat\n\ndort"));
        $this->assertSame('Café', $handler->normalise_for_exact('Café'), 'exact matching keeps case');
    }

    /**
     * Word recognition lower-cases, unifies apostrophes, strips diacritics and collapses whitespace.
     *
     * @return void
     */
    public function test_latin_word_recognised_reduction(): void {
        $handler = new latin_script_handler();
        $this->assertSame('ecole', $handler->normalise_for_word_recognised('  ÉCOLE '));
        $this->assertSame($handler->normalise_for_word_recognised("l'eau"), $handler->normalise_for_word_recognised('l’eau'));
        $this->assertSame('a b', $handler->normalise_for_word_recognised("A \u{00A0}\t B"));
        $this->assertSame($handler->normalise_for_word_recognised('über'), $handler->normalise_for_word_recognised('uber'));
    }

    /**
     * A grading result carries exactly what it was given.
     *
     * @return void
     */
    public function test_grading_result_carries_its_values(): void {
        $result = new grading_result(grading_result::RESULTSTATE_WORDRECOGNIZED, true, 42);
        $this->assertSame('wordrecognized', $result->resultstate);
        $this->assertTrue($result->accepted);
        $this->assertSame(42, $result->matchedgapanswerid);
        $this->assertNull((new grading_result(grading_result::RESULTSTATE_INCORRECT, false))->matchedgapanswerid);
    }

    /**
     * A regex answer is not tried on input that is not valid UTF-8, and such input is not accepted otherwise either.
     *
     * @return void
     */
    public function test_regex_answer_refuses_invalid_utf8(): void {
        $evaluator = new answer_evaluator(new script_handler_manager([]));
        $variant = (object) ['id' => 7, 'answer' => '.+', 'isregex' => 1];
        $result = $evaluator->evaluate('chat', answer_evaluator::ALGORITHM_EXACT, [$variant], 'fr', "ch\xC3\x28t");
        $this->assertSame(grading_result::RESULTSTATE_INCORRECT, $result->resultstate);
        $this->assertFalse($result->accepted);
        $this->assertNull($result->matchedgapanswerid);

        $ok = $evaluator->evaluate('chat', answer_evaluator::ALGORITHM_EXACT, [$variant], 'fr', 'chien');
        $this->assertSame(7, $ok->matchedgapanswerid, 'the same pattern matches valid input');
    }
}
