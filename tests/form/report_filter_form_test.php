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

namespace mod_elang\form;

/**
 * The report filter form: a GET form over the learners who attempted, and a
 * reversed date range is an error rather than an empty table (#49 AK2).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\form\report_filter_form
 */
final class report_filter_form_test extends \advanced_testcase {
    /**
     * Build the form as report.php does.
     *
     * @return report_filter_form
     */
    private static function form(): report_filter_form {
        return new report_filter_form(
            new \moodle_url('/mod/elang/report.php'),
            ['users' => [0 => 'Any', 7 => 'Ada Lovelace']],
            'get'
        );
    }

    /**
     * The form is a GET form offering only the given learners and the four
     * state choices.
     *
     * @return void
     */
    public function test_the_form_offers_the_learners_and_states(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $html = self::form()->render();

        $this->assertMatchesRegularExpression('/<form[^>]*method="get"/i', $html);
        $this->assertStringContainsString('Ada Lovelace', $html);
        foreach (['inprogress', 'finished', 'abandoned'] as $state) {
            $this->assertStringContainsString('value="' . $state . '"', $html);
        }
        $this->assertStringContainsString('name="filterattemptnumber"', $html);
    }

    /**
     * From after to is refused on the "to" field; equal, open-ended or
     * ordered ranges pass.
     *
     * @return void
     */
    public function test_a_reversed_range_is_an_error(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $form = self::form();

        $errors = $form->validation(['filterfrom' => 2000, 'filterto' => 1000], []);
        $this->assertSame(get_string('report_filterrangeerror', 'mod_elang'), $errors['filterto']);

        $this->assertSame([], $form->validation(['filterfrom' => 1000, 'filterto' => 1000], []));
        $this->assertSame([], $form->validation(['filterfrom' => 1000, 'filterto' => 2000], []));
        $this->assertSame([], $form->validation(['filterfrom' => 2000, 'filterto' => 0], []));
        $this->assertSame([], $form->validation(['filterfrom' => 0, 'filterto' => 1000], []));
        $this->assertSame([], $form->validation([], []));
    }
}
