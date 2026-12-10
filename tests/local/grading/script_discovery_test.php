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

/**
 * Discovery of elangscript subplugins and the default handler's fail-safe paths (#49 AK4).
 *
 * The test site has no elangscript subplugin installed, so these tests
 * register pretend ones with core_component for the length of one test:
 * one without a handler class, one whose handler is not a script_handler,
 * and two valid ones. The language decides which handler reduces a
 * learner's answer, so a wrong lookup changes grades.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\script_handler_manager
 * @covers     \mod_elang\local\grading\latin_script_handler
 */
final class script_discovery_test extends \advanced_testcase {
    /**
     * Run a callback while core_component lists the given elangscript subplugins.
     *
     * @param string[] $plugins Subplugin name => directory
     * @param callable $callback The code to run
     * @return mixed The callback's result
     */
    private static function with_subplugins(array $plugins, callable $callback) {
        \core_component::get_plugin_list('elangscript');
        $property = new \ReflectionProperty(\core_component::class, 'plugins');
        $property->setAccessible(true);
        $saved = $property->getValue();
        $changed = $saved;
        $changed['elangscript'] = $plugins;
        $property->setValue(null, $changed);
        try {
            return $callback();
        } finally {
            $property->setValue(null, $saved);
        }
    }

    /**
     * Every installed handler is found in plugin order; a subplugin without a
     * handler class or with a class that is not a script_handler is skipped
     * without hiding the ones after it.
     *
     * @return void
     */
    public function test_installed_handlers_are_discovered(): void {
        $fixtures = __DIR__ . '/../../fixtures';
        require_once($fixtures . '/elangscript_mutone/handler.php');
        require_once($fixtures . '/elangscript_mutzwei/handler.php');
        require_once($fixtures . '/elangscript_mutnot/handler.php');

        $manager = self::with_subplugins([
            'mutmissing' => $fixtures . '/elangscript_mutmissing',
            'mutnot' => $fixtures . '/elangscript_mutnot',
            'mutone' => $fixtures . '/elangscript_mutone',
            'mutzwei' => $fixtures . '/elangscript_mutzwei',
        ], fn() => new script_handler_manager());

        $this->assertInstanceOf(\elangscript_mutone\handler::class, $manager->get_handler_for_language('x-mutone'));
        $this->assertInstanceOf(\elangscript_mutzwei\handler::class, $manager->get_handler_for_language('x-mutzwei'));
        $this->assertInstanceOf(
            latin_script_handler::class,
            $manager->get_handler_for_language('x-mutnot'),
            'a class that is not a script_handler never grades'
        );
        $this->assertInstanceOf(latin_script_handler::class, $manager->get_handler_for_language('fr'));

        // The discovered handler really reduces the answers of its language.
        $evaluator = new answer_evaluator($manager);
        $result = $evaluator->evaluate('Chat', answer_evaluator::ALGORITHM_WORDRECOGNIZED, [], 'x-mutone', 'chat');
        $this->assertSame(
            grading_result::RESULTSTATE_INCORRECT,
            $result->resultstate,
            'the pretend handler does not fold case, the Latin one would'
        );
    }

    /**
     * A full code with a subtag, claimed in any letter case, is found by the
     * full code, not only by its primary subtag.
     *
     * @return void
     */
    public function test_full_codes_are_matched_case_insensitively(): void {
        require_once(__DIR__ . '/../../fixtures/elangscript_mutone/handler.php');
        $default = new latin_script_handler();
        $manager = new script_handler_manager([new \elangscript_mutone\handler()], $default);
        $this->assertInstanceOf(\elangscript_mutone\handler::class, $manager->get_handler_for_language('ZZ-MUT'));
        $this->assertInstanceOf(\elangscript_mutone\handler::class, $manager->get_handler_for_language(' zz-mut '));
        $this->assertSame($default, $manager->get_handler_for_language('zz'), 'zz alone is not claimed');
    }

    /**
     * Text that is not valid UTF-8 is compared as it is instead of failing:
     * the exact form of such a response keeps its bytes.
     *
     * @return void
     */
    public function test_invalid_utf8_keeps_its_bytes_in_the_exact_form(): void {
        $handler = new latin_script_handler();
        $this->assertSame("ab\xFF", $handler->normalise_for_exact(" ab\xFF "));
    }
}
