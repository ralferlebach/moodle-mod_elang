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
 * Installed elangscript subplugins decide the grading of their languages
 * (#49 AK2 grading decisions).
 *
 * Discovery takes the handler of every installed subplugin that really
 * implements script_handler, matches its codes case-insensitively, and
 * ignores a subplugin without a handler class or with a class that is not a
 * handler — those languages keep the Latin rules instead of breaking grading.
 * The subplugins are mocked in core_component's plugin list.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\grading\script_handler_manager
 */
final class script_handler_discovery_test extends \advanced_testcase {
    /**
     * Discovery uses the valid subplugin and skips the two broken ones.
     *
     * The three subplugins are added to core_component's plugin list for the
     * duration of the test and the list is restored afterwards (what
     * add_mocked_plugin() does, without needing a separate process).
     *
     * @return void
     */
    public function test_discovery_uses_only_real_handlers(): void {
        $this->resetAfterTest();
        $fixtures = __DIR__ . '/../../fixtures/elangscript';
        require_once("$fixtures/good/classes/handler.php");
        require_once("$fixtures/nothandler/classes/handler.php");

        $component = new \ReflectionClass(\core_component::class);
        $saved = $component->getStaticPropertyValue('plugins');
        $mocked = $saved;
        foreach (['good', 'nothandler', 'noclass'] as $name) {
            $mocked['elangscript'][$name] = "$fixtures/$name";
        }
        try {
            $component->setStaticPropertyValue('plugins', $mocked);
            $manager = new script_handler_manager();
        } finally {
            $component->setStaticPropertyValue('plugins', $saved);
        }

        $this->assertInstanceOf(\elangscript_good\handler::class, $manager->get_handler_for_language('xx'));
        $this->assertInstanceOf(\elangscript_good\handler::class, $manager->get_handler_for_language('YY-Latn'));
        $this->assertInstanceOf(
            latin_script_handler::class,
            $manager->get_handler_for_language('zz'),
            'a class that is not a script_handler is not used'
        );
        $this->assertInstanceOf(latin_script_handler::class, $manager->get_handler_for_language('fr'));
        $this->assertSame('good:Hallo', $manager->get_handler_for_language('xx')->normalise_for_word_recognised(' Hallo '));
        $this->assertInstanceOf(
            latin_script_handler::class,
            (new script_handler_manager())->get_handler_for_language('xx'),
            'the plugin list is restored'
        );
    }

    /**
     * A code that has no primary subtag ("-") falls back to the default
     * handler instead of matching an empty code.
     *
     * @return void
     */
    public function test_a_code_without_primary_subtag_uses_the_default(): void {
        $default = new latin_script_handler();
        $manager = new script_handler_manager([], $default);

        $this->assertSame($default, $manager->get_handler_for_language('-'));
        $this->assertSame($default, $manager->get_handler_for_language('  '));
    }
}
