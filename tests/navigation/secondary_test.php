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

namespace mod_elang\navigation\views;

/**
 * The activity's secondary navigation keeps all six modes reachable as tabs
 * (#49 AK2, #53 AK1).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\navigation\views\secondary
 */
final class secondary_test extends \advanced_testcase {
    /**
     * Build the secondary navigation of the activity page for an editing
     * teacher who is offered the transcript export.
     *
     * @return secondary
     */
    private function navigation(): secondary {
        global $PAGE;
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', [
            'course' => $course->id, 'allowtranscriptdownload' => 1,
        ]);
        $cm = get_coursemodule_from_instance('elang', $elang->id, $course->id, false, MUST_EXIST);
        $this->setUser($this->getDataGenerator()->create_and_enrol($course, 'editingteacher'));

        $PAGE = new \moodle_page();
        $PAGE->set_url('/mod/elang/view.php', ['id' => $cm->id]);
        $PAGE->set_cm($cm, $course);
        $PAGE->set_pagelayout('incourse');
        $view = $PAGE->secondarynav;
        $this->assertInstanceOf(secondary::class, $view, 'Moodle picks the activity\'s own class');
        $view->initialise();

        return $view;
    }

    /**
     * The modes come in workflow order directly after the activity itself
     * and none of them is pushed into "More", although core shows only five
     * tabs.
     *
     * @return void
     */
    public function test_the_modes_are_tabs_in_workflow_order(): void {
        $this->resetAfterTest();
        $view = $this->navigation();

        $tabs = [];
        foreach ($view->children as $child) {
            if (!$child->forceintomoremenu) {
                $tabs[] = (string) $child->key;
            }
        }
        $modes = ['modedit', 'mod_elang_media', 'mod_elang_editcontent', 'mod_elang_reports', 'mod_elang_exporttranscript'];
        $this->assertSame($modes, array_values(array_intersect($tabs, $modes)));
        $this->assertCount(secondary::MAX_DISPLAYED_ELANG_NAV_NODES, $tabs);
        $this->assertGreaterThan(secondary::MAX_DISPLAYED_NAV_NODES, secondary::MAX_DISPLAYED_ELANG_NAV_NODES);
    }

    /**
     * An explicit limit of the caller is not raised: only core's default is.
     *
     * @return void
     */
    public function test_an_explicit_limit_is_respected(): void {
        $this->resetAfterTest();
        $view = $this->navigation();
        foreach ($view->children as $child) {
            $child->set_force_into_more_menu(false);
        }

        $method = new \ReflectionMethod($view, 'force_nodes_into_more_menu');
        $method->setAccessible(true);
        $method->invoke($view, [], 2);

        $shown = 0;
        foreach ($view->children as $child) {
            $shown += $child->forceintomoremenu ? 0 : 1;
        }
        $this->assertSame(2, $shown);
    }
}
