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

namespace mod_elang;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/course/modlib.php');
require_once($CFG->dirroot . '/mod/elang/mod_form.php');

/**
 * The activity settings form (#49 AK2; #39 AK3 grading warning).
 *
 * The form is the first line of the policy decisions the server enforces
 * later: which content language a new activity starts with, which values a
 * hand-crafted post may store (thresholds, player modes, solution release,
 * attempt limit), and when the teacher is warned that the solution can be
 * read before a graded attempt that still counts. Each decision is asserted
 * here on the real form, built the way course/modedit.php builds it.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang_mod_form
 */
final class mod_form_test extends \advanced_testcase {
    /**
     * Build the form for adding an activity to a course, as modedit.php does.
     *
     * @param \stdClass $course The course
     * @return \mod_elang_mod_form
     */
    private function add_form(\stdClass $course): \mod_elang_mod_form {
        global $PAGE;
        // Each form gets a fresh page, as each request to modedit.php does.
        $PAGE = new \moodle_page();
        $PAGE->set_url('/course/modedit.php', ['add' => 'elang', 'course' => $course->id]);
        $PAGE->set_course($course);
        [, , , , $data] = prepare_new_moduleinfo_data($course, 'elang', 0);
        $data->return = 0;
        $data->sr = 0;
        $data->add = 'elang';

        return new \mod_elang_mod_form($data, 0, null, $course);
    }

    /**
     * Build the form for editing an existing activity, as modedit.php does.
     *
     * @param \stdClass $course The course
     * @param int $cmid The course module
     * @return \mod_elang_mod_form
     */
    private function update_form(\stdClass $course, int $cmid): \mod_elang_mod_form {
        global $PAGE;
        $cm = get_coursemodule_from_id('elang', $cmid, 0, false, MUST_EXIST);
        $PAGE = new \moodle_page();
        $PAGE->set_url('/course/modedit.php', ['update' => $cmid]);
        $PAGE->set_cm($cm, $course);
        [, , , $data] = get_moduleinfo_data($cm, $course);
        $data->return = 0;
        $data->sr = 0;
        $data->update = $cmid;

        return new \mod_elang_mod_form($data, 0, $cm, $course);
    }

    /**
     * The form values, validated settings of a graded practice activity.
     *
     * @param mixed[] $overrides Values to change
     * @return mixed[]
     */
    private static function values(array $overrides = []): array {
        return $overrides + [
            'modulename' => 'elang',
            'instance' => 0,
            'coursemodule' => 0,
            'cmidnumber' => '',
            'availabilityconditionsjson' => '',
            'grade' => 100,
            'name' => 'Dictation',
            'jarothreshold' => 0.9,
            'subtitleposition' => 'below',
            'cuepausemode' => 'auto',
            'solutionavailability' => 'never',
            'solutionrelease' => 'finished',
            'attemptlimit' => 0,
        ];
    }

    /**
     * Read a protected property of the wrapped QuickForm.
     *
     * @param \mod_elang_mod_form $form The form
     * @return \MoodleQuickForm
     */
    private static function quickform(\mod_elang_mod_form $form): \MoodleQuickForm {
        $property = new \ReflectionProperty(\moodleform::class, '_form');
        $property->setAccessible(true);
        return $property->getValue($form);
    }

    /**
     * A new activity offers the course language as content language when the
     * site allows it, and every field starts at its documented safe default:
     * nothing handed out to learners, no attempt limit, release after a
     * finished attempt.
     *
     * @return void
     */
    public function test_a_new_activity_starts_with_the_course_language_and_closed_defaults(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['lang' => 'en']);

        $mform = self::quickform($this->add_form($course));

        $this->assertSame(['en'], (array) $mform->exportValue('language'));
        $this->assertEquals(1.0, $mform->exportValue('jarothreshold'));
        $this->assertSame('below', $mform->exportValue('subtitleposition'));
        $this->assertSame('auto', $mform->exportValue('cuepausemode'));
        $this->assertEquals(0, $mform->exportValue('allowtranscriptdownload'));
        $this->assertSame('never', $mform->exportValue('solutionavailability'));
        $this->assertEquals(0, $mform->exportValue('attemptlimit'));
        $this->assertSame('finished', $mform->exportValue('solutionrelease'));

        // The attempt limit offers "unlimited" for 0 and the plain number otherwise.
        $limits = [];
        foreach ($mform->getElement('attemptlimit')->_options as $option) {
            $limits[$option['attr']['value']] = $option['text'];
        }
        $this->assertSame(get_string('attemptlimit_unlimited', 'mod_elang'), $limits[0]);
        $this->assertSame('3', $limits[3]);
        $this->assertCount(count(\mod_elang\local\domain\attempt_policy::LIMITS), $limits);
    }

    /**
     * A course without its own language falls back to the site language; a
     * candidate the site does not allow leaves the generic choice selected
     * instead of a language the dropdown does not offer.
     *
     * @return void
     */
    public function test_the_default_language_falls_back_and_never_selects_a_disallowed_one(): void {
        global $CFG;
        $this->resetAfterTest();
        $this->setAdminUser();

        $course = $this->getDataGenerator()->create_course(['lang' => '']);
        $CFG->lang = 'en';
        $mform = self::quickform($this->add_form($course));
        $this->assertSame(['en'], (array) $mform->exportValue('language'));

        // Only French and German offered: English cannot be the default.
        set_config('allowedlanguages', 'fr,de', 'mod_elang');
        $mform = self::quickform($this->add_form($course));
        $this->assertSame([''], (array) $mform->exportValue('language'));
        $offered = array_column(array_column($mform->getElement('language')->_options, 'attr'), 'value');
        $this->assertNotContains('en', $offered);
    }

    /**
     * Editing keeps the stored language selectable even when the site no
     * longer allows it, so saving the form does not change it silently.
     *
     * @return void
     */
    public function test_editing_keeps_the_stored_language_and_completion_rule(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course(['enablecompletion' => 1]);
        $elang = $this->getDataGenerator()->create_module('elang', [
            'course' => $course->id, 'language' => 'it', 'completion' => COMPLETION_TRACKING_AUTOMATIC,
            'completionfinishattempt' => 1,
        ]);
        set_config('allowedlanguages', 'fr', 'mod_elang');

        $form = $this->update_form($course, (int) $elang->cmid);
        $mform = self::quickform($form);

        $offered = array_column(array_column($mform->getElement('language')->_options, 'attr'), 'value');
        $this->assertContains('it', $offered, 'the stored language stays selectable');
        $suffix = $form->get_suffix();
        $this->assertTrue($mform->elementExists('completionfinishattempt' . $suffix));
        $this->assertTrue($form->completion_rule_enabled(['completionfinishattempt' . $suffix => 1]));
        $this->assertFalse($form->completion_rule_enabled(['completionfinishattempt' . $suffix => 0]));
        $this->assertFalse($form->completion_rule_enabled([]));
    }

    /**
     * Values a hand-crafted post could send but the player, the export page or
     * the attempt policy would not understand are refused field by field.
     *
     * @dataProvider invalid_values_provider
     * @param mixed[] $overrides The submitted values that differ from a valid post
     * @param string $field The field that must carry the error
     * @param string $stringkey The expected message
     * @return void
     */
    public function test_validation_refuses_values_the_activity_could_not_use(
        array $overrides,
        string $field,
        string $stringkey
    ): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $form = $this->add_form($course);

        $errors = $form->validation(self::values($overrides), []);

        $this->assertArrayHasKey($field, $errors);
        $this->assertSame(get_string($stringkey, 'mod_elang'), $errors[$field]);
    }

    /**
     * Invalid posts and the field and message each must produce.
     *
     * @return array
     */
    public static function invalid_values_provider(): array {
        return [
            'threshold below 0' => [['jarothreshold' => -0.1], 'jarothreshold', 'jarothresholdrange'],
            'threshold above 1' => [['jarothreshold' => 1.01], 'jarothreshold', 'jarothresholdrange'],
            'unknown subtitle position' => [['subtitleposition' => 'left'], 'subtitleposition', 'error_invalidsubtitleposition'],
            'unknown pause mode' => [['cuepausemode' => 'sometimes'], 'cuepausemode', 'error_invalidcuepausemode'],
            'unknown availability' => [['solutionavailability' => 'afterlastattempt'], 'solutionavailability',
                'error_invalidsolutionavailability'],
            'limit outside the offered range' => [['attemptlimit' => 11], 'attemptlimit', 'error_invalidattemptlimit'],
            'unknown release' => [['solutionrelease' => 'later'], 'solutionrelease', 'error_invalidsolutionrelease'],
            'final release without a last attempt' => [
                ['solutionavailability' => 'aftersubmission', 'solutionrelease' => 'final', 'attemptlimit' => 0],
                'solutionrelease', 'error_solutionreleasenolimit',
            ],
        ];
    }

    /**
     * Valid boundary values pass: both ends of the threshold range, every
     * position and pause mode, and a final release that has a last attempt.
     *
     * @return void
     */
    public function test_validation_accepts_every_offered_value(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $form = $this->add_form($course);

        $this->assertSame([], $form->validation(self::values(['jarothreshold' => 0]), []));
        $this->assertSame([], $form->validation(self::values(['jarothreshold' => 1]), []));
        foreach (\mod_elang\local\player\playback_settings::positions() as $position) {
            $this->assertSame([], $form->validation(self::values(['subtitleposition' => $position]), []));
        }
        foreach (\mod_elang\local\player\playback_settings::pausemodes() as $mode) {
            $this->assertSame([], $form->validation(self::values(['cuepausemode' => $mode]), []));
        }
        $this->assertSame([], $form->validation(self::values([
            'solutionavailability' => 'aftersubmission', 'solutionrelease' => 'final', 'attemptlimit' => 2,
        ]), []));
        // After a finished attempt without release and limit fields: the
        // defaults (release after a finished attempt) need no last attempt.
        $this->assertSame([], $form->validation(['name' => 'Dictation', 'modulename' => 'elang', 'instance' => 0,
            'coursemodule' => 0, 'cmidnumber' => '', 'availabilityconditionsjson' => '',
            'solutionavailability' => 'aftersubmission'], []));
        // A post without the optional fields (older clients) is not refused for them.
        $this->assertSame([], $form->validation(
            ['name' => 'Dictation', 'modulename' => 'elang', 'instance' => 0, 'coursemodule' => 0, 'cmidnumber' => '',
                'availabilityconditionsjson' => ''],
            []
        ));
    }

    /**
     * The grading warning follows attempt_policy::grading_at_risk() for the
     * values the form holds — the same rule the activity page uses (#39 AK3):
     * shown for a graded activity whose solution a learner can read before a
     * further counted attempt, removed otherwise. In particular switching
     * from aftersubmission/final to always keeps the warning although
     * 'final' is still selected.
     *
     * @dataProvider warning_provider
     * @param mixed[] $settings The values in the form
     * @param bool $expected Whether the warning is shown
     * @return void
     */
    public function test_the_grading_warning_follows_the_policy(array $settings, bool $expected): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $form = $this->add_form($course);
        $form->set_data((object) $settings);

        $html = $form->render();
        $mform = self::quickform($form);

        $this->assertSame($expected, $mform->elementExists('gradingriskwarning'));
        $this->assertSame($expected, strpos($html, get_string('gradingriskwarning', 'mod_elang')) !== false);
        $this->assertSame(
            $expected,
            \mod_elang\local\domain\attempt_policy::grading_at_risk((object) $settings),
            'form and policy agree'
        );

        // Finalising again (a second definition_after_data) changes nothing.
        $form->definition_after_data();
        $this->assertSame($expected, $mform->elementExists('gradingriskwarning'));
    }

    /**
     * Form values and whether the warning must show.
     *
     * @return array
     */
    public static function warning_provider(): array {
        // Strings, as the values reach the form from the database or a post:
        // the grade element only accepts an integer-like string as points.
        $graded = ['grade' => '100'];
        return [
            'always, final still selected, graded' => [
                $graded + ['solutionavailability' => 'always', 'solutionrelease' => 'final', 'attemptlimit' => 3], true,
            ],
            'always, unlimited, graded' => [
                $graded + ['solutionavailability' => 'always', 'solutionrelease' => 'finished', 'attemptlimit' => 0], true,
            ],
            'after a finished attempt, several attempts' => [
                $graded + ['solutionavailability' => 'aftersubmission', 'solutionrelease' => 'finished', 'attemptlimit' => 2],
                true,
            ],
            'after a finished attempt, single attempt' => [
                $graded + ['solutionavailability' => 'aftersubmission', 'solutionrelease' => 'finished', 'attemptlimit' => 1],
                false,
            ],
            'after the last attempt' => [
                $graded + ['solutionavailability' => 'aftersubmission', 'solutionrelease' => 'final', 'attemptlimit' => 3],
                false,
            ],
            'never' => [
                $graded + ['solutionavailability' => 'never', 'solutionrelease' => 'finished', 'attemptlimit' => 0], false,
            ],
            'ungraded, always' => [
                ['grade' => '0', 'solutionavailability' => 'always', 'solutionrelease' => 'finished', 'attemptlimit' => 0],
                false,
            ],
        ];
    }
}
