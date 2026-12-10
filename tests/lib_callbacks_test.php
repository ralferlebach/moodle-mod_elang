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
require_once($CFG->dirroot . '/mod/elang/lib.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * The Moodle callbacks of lib.php beyond the instance lifecycle (#49 AK2).
 *
 * File serving (#47 AK4: only this activity's versions, only media types,
 * never a directory or a missing name), the POST/sesskey guard of the page
 * actions, the gradebook configuration for points, scales and ungraded
 * activities, the grade rebuild's early exits, and the course reset of the
 * gradebook.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::mod_elang_pluginfile
 * @covers     ::elang_require_post
 * @covers     ::elang_add_instance
 * @covers     ::elang_get_coursemodule_info
 * @covers     ::elang_grade_item_update
 * @covers     ::elang_update_grades
 * @covers     ::elang_get_scale_item_count
 * @covers     ::elang_reset_course_form_definition
 * @covers     ::elang_reset_userdata
 * @covers     ::elang_reset_gradebook
 * @covers     ::elang_get_file_areas
 * @covers     ::elang_delete_instance
 * @covers     ::elang_extend_settings_navigation
 * @covers     ::elang_can_export_solution
 */
final class lib_callbacks_test extends \advanced_testcase {
    /** @var \stdClass The course */
    private \stdClass $course;

    /** @var \stdClass The learner */
    private \stdClass $student;

    /**
     * An activity with a published version, as the learner sees it.
     *
     * @param mixed[] $record Activity settings
     * @return array [activity, version, cm, context]
     */
    private function activity(array $record = []): array {
        $this->course = $this->course ?? $this->getDataGenerator()->create_course();
        $this->student = $this->student ?? $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance($record + ['course' => $this->course->id]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cm = get_coursemodule_from_instance('elang', $elang->id, $this->course->id, false, MUST_EXIST);

        return [$elang, $version, $cm, \context_module::instance($cm->id)];
    }

    /**
     * Store a file in an area of a version.
     *
     * @param \context $context The module context
     * @param string $area media or poster
     * @param int $versionid The version
     * @param string $filename The name
     * @param string $content The bytes
     * @return void
     */
    private static function store(\context $context, string $area, int $versionid, string $filename, string $content): void {
        get_file_storage()->create_file_from_string([
            'contextid' => $context->id, 'component' => 'mod_elang', 'filearea' => $area,
            'itemid' => $versionid, 'filepath' => '/', 'filename' => $filename,
        ], $content);
    }

    /**
     * Call the file callback for a request it must refuse, and capture any output.
     *
     * Serving itself (headers, then the bytes) cannot run under PHPUnit:
     * send_file() ends every output buffer before it streams, so the bytes of
     * an accepted request are checked by the browser suites instead.
     *
     * @param \stdClass $cm The course module
     * @param \context $context The context passed
     * @param string $area The file area
     * @param mixed[] $args The path segments
     * @return array [result, sent bytes]
     */
    private function serve(\stdClass $cm, \context $context, string $area, array $args): array {
        ob_start();
        try {
            $result = mod_elang_pluginfile($this->course, $cm, $context, $area, $args, false, ['dontdie' => true]);
        } finally {
            $sent = ob_get_clean();
        }
        return [$result, $sent];
    }

    /**
     * Requests that name no servable file are refused without sending anything:
     * another context level, another file area, no file name, a directory
     * entry, a missing file, and HTML stored under a video name.
     *
     * @return void
     */
    public function test_requests_without_a_servable_file_are_refused(): void {
        $this->resetAfterTest();
        [, $version, $cm, $context] = $this->activity();
        $versionid = (int) $version->id;
        self::store($context, 'media', $versionid, 'clip.mp4', file_get_contents(__DIR__ . '/fixtures/media/ratio-4x3.mp4'));
        self::store($context, 'media', $versionid, 'page.mp4', '<html><script>alert(1)</script></html>');
        $this->setUser($this->student);

        $refused = [
            'course context' => [\context_course::instance($this->course->id), 'media', [$versionid, 'clip.mp4']],
            'intro area' => [$context, 'intro', [$versionid, 'clip.mp4']],
            'no file name' => [$context, 'media', [$versionid]],
            'directory entry' => [$context, 'media', [$versionid, '.']],
            'missing file' => [$context, 'media', [$versionid, 'sub', 'clip.mp4']],
            'html as video' => [$context, 'media', [$versionid, 'page.mp4']],
        ];
        foreach ($refused as $case => [$ctx, $area, $args]) {
            [$result, $sent] = $this->serve($cm, $ctx, $area, $args);
            $this->assertFalse($result, $case);
            $this->assertSame('', $sent, $case);
        }
    }

    /**
     * Page actions refuse GET, and POST without the session key.
     *
     * @return void
     */
    public function test_state_changes_require_post_and_sesskey(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $saved = $_SERVER['REQUEST_METHOD'] ?? null;

        try {
            foreach (['GET', 'HEAD', ''] as $method) {
                $_SERVER['REQUEST_METHOD'] = $method;
                try {
                    elang_require_post();
                    $this->fail("$method was accepted");
                } catch (\moodle_exception $e) {
                    $this->assertSame('error_postrequired', $e->errorcode);
                }
            }
            unset($_SERVER['REQUEST_METHOD']);
            try {
                elang_require_post();
                $this->fail('a request without a method was accepted');
            } catch (\moodle_exception $e) {
                $this->assertSame('error_postrequired', $e->errorcode);
            }

            $_SERVER['REQUEST_METHOD'] = 'post';
            $_POST['sesskey'] = 'wrong';
            try {
                elang_require_post();
                $this->fail('a wrong session key was accepted');
            } catch (\moodle_exception $e) {
                $this->assertSame('invalidsesskey', $e->errorcode);
            }

            $_POST['sesskey'] = sesskey();
            elang_require_post();
            $this->assertSame(sesskey(), $_POST['sesskey'], 'POST with the session key passes');
        } finally {
            unset($_POST['sesskey']);
            if ($saved === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $saved;
            }
        }
    }

    /**
     * An activity created without the form (generators, web services) gets
     * explicit values for the NOT NULL columns without a schema default, and
     * a 100-point grade item.
     *
     * @return void
     */
    public function test_creating_without_the_form_supplies_the_required_defaults(): void {
        global $DB;
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();

        $id = elang_add_instance((object) ['course' => $course->id, 'name' => 'Bare', 'intro' => '', 'introformat' => 1]);

        $record = $DB->get_record('elang', ['id' => $id], '*', MUST_EXIST);
        $this->assertSame('', $record->language);
        $this->assertEqualsWithDelta(
            \mod_elang\local\grading\answer_evaluator::DEFAULT_JARO_THRESHOLD,
            (float) $record->jarothreshold,
            0.00001
        );
        $this->assertSame(100, (int) $record->grade);
        $this->assertEqualsWithDelta(time(), (int) $record->timecreated, 5);
        $item = \grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'elang', 'iteminstance' => $id, 'courseid' => $course->id,
        ]);
        $this->assertEquals(100, $item->grademax);
    }

    /**
     * The cached course-module info: nothing for a deleted activity, the
     * formatted intro only when the description is shown on the course page.
     *
     * @return void
     */
    public function test_course_module_info_reflects_the_description_setting(): void {
        global $DB;
        $this->resetAfterTest();
        [$elang, , $cm] = $this->activity(['intro' => '<p>Listen and fill in</p>']);

        $cmrecord = $DB->get_record('course_modules', ['id' => $cm->id]);
        $cmrecord->showdescription = 1;
        $info = elang_get_coursemodule_info($cmrecord);
        $this->assertSame($elang->name, $info->name);
        $this->assertStringContainsString('Listen and fill in', $info->content);

        $cmrecord->showdescription = 0;
        $this->assertEmpty(elang_get_coursemodule_info($cmrecord)->content);

        $cmrecord->instance = $elang->id + 1000;
        $this->assertFalse(elang_get_coursemodule_info($cmrecord));
    }

    /**
     * The grade item follows the activity's grade: points, a scale (negative
     * id), none; 'reset' empties the grades but keeps the item.
     *
     * @return void
     */
    public function test_the_grade_item_follows_points_scale_and_none(): void {
        $this->resetAfterTest();
        $scale = $this->getDataGenerator()->create_scale(['scale' => 'poor,fair,good,excellent']);
        [$elang] = $this->activity(['grade' => 40]);
        $fetch = static fn() => \grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'elang', 'iteminstance' => $elang->id, 'courseid' => $elang->course,
        ]);

        $this->assertSame(GRADE_TYPE_VALUE, (int) $fetch()->gradetype);
        $this->assertEquals(40, $fetch()->grademax);

        $elang->grade = -$scale->id;
        $this->assertSame(GRADE_UPDATE_OK, elang_grade_item_update($elang));
        $this->assertSame(GRADE_TYPE_SCALE, (int) $fetch()->gradetype);
        $this->assertEquals($scale->id, $fetch()->scaleid);
        $this->assertSame(4, elang_get_scale_item_count((int) $scale->id));

        // Without a name the item is still named after the plugin.
        $unnamed = clone $elang;
        unset($unnamed->name);
        $unnamed->grade = 0;
        $this->assertSame(GRADE_UPDATE_OK, elang_grade_item_update($unnamed));
        $this->assertSame(GRADE_TYPE_NONE, (int) $fetch()->gradetype);

        $elang->grade = 40;
        elang_grade_item_update($elang, [$this->student->id => (object) ['userid' => $this->student->id, 'rawgrade' => 30]]);
        $this->assertEquals(30, $fetch()->get_grade($this->student->id, false)->finalgrade);
        $this->assertSame(GRADE_UPDATE_OK, elang_grade_item_update($elang, 'reset'));
        $this->assertNull($fetch()->get_grade($this->student->id, false)->finalgrade);
    }

    /**
     * A scale that no longer exists has no items, so no scale position can be
     * computed for it.
     *
     * @return void
     */
    public function test_an_unknown_scale_has_no_items(): void {
        $this->resetAfterTest();
        $this->assertSame(0, elang_get_scale_item_count(999999));
    }

    /**
     * The grade rebuild's early exits: an ungraded activity, an activity
     * nobody attempted, and learners without a finished attempt when their
     * grade is not to be cleared — each still leaves a grade item and pushes
     * no grade.
     *
     * @return void
     */
    public function test_the_grade_rebuild_pushes_nothing_without_finished_work(): void {
        global $DB;
        $this->resetAfterTest();
        [$elang, $version] = $this->activity(['grade' => 100]);
        $fetch = static fn() => \grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'elang', 'iteminstance' => $elang->id, 'courseid' => $elang->course,
        ]);

        // Nobody attempted: the item exists, no grades.
        $DB->delete_records('grade_items', ['itemmodule' => 'elang', 'iteminstance' => $elang->id]);
        elang_update_grades($elang);
        $this->assertNotFalse($fetch());
        $this->assertSame(0, $DB->count_records('grade_grades', ['itemid' => $fetch()->id]));

        // Only an unfinished attempt, grade not to be cleared: item, no grade.
        $DB->insert_record('elang_attempt', (object) [
            'elangid' => $elang->id, 'versionid' => $version->id, 'userid' => $this->student->id, 'attemptnumber' => 1,
            'state' => 'inprogress', 'timestart' => time(), 'timemodified' => time(),
        ]);
        $DB->delete_records('grade_items', ['itemmodule' => 'elang', 'iteminstance' => $elang->id]);
        elang_update_grades($elang, (int) $this->student->id, false);
        $this->assertNotFalse($fetch());
        $this->assertSame(0, $DB->count_records('grade_grades', ['itemid' => $fetch()->id, 'userid' => $this->student->id]));

        // Ungraded: only the item is (re)configured, as type none.
        $elang->grade = 0;
        elang_update_grades($elang);
        $this->assertSame(GRADE_TYPE_NONE, (int) $fetch()->gradetype);
        $this->assertSame(0, $DB->count_records_select('grade_grades', 'itemid = ? AND finalgrade IS NOT NULL', [$fetch()->id]));
    }

    /**
     * Deleting an activity that does not exist reports failure and touches
     * nothing; the navigation of a page that is not an elang activity gets
     * no elang nodes; an activity record without a solution setting offers
     * learners no solution.
     *
     * @return void
     */
    public function test_absent_records_and_foreign_pages(): void {
        global $DB;
        $this->resetAfterTest();
        [$elang, , $cm, $context] = $this->activity();
        $count = $DB->count_records('elang');
        $this->assertFalse(elang_delete_instance((int) $elang->id + 1000));
        $this->assertSame($count, $DB->count_records('elang'));

        $page = new \moodle_page();
        $page->set_url('/course/view.php', ['id' => $this->course->id]);
        $page->set_course($this->course);
        $settings = new \settings_navigation($page);
        $node = \navigation_node::create('root');
        elang_extend_settings_navigation($settings, $node);
        $this->assertFalse($node->has_children());

        $this->setUser($this->student);
        $bare = clone $elang;
        unset($bare->solutionavailability);
        $this->assertFalse(elang_can_export_solution($bare, $context));
        $this->assertNotEmpty($cm);
    }

    /**
     * The reset form offers the option under the module's own heading, and
     * the file browser names exactly the two versioned areas.
     *
     * @return void
     */
    public function test_reset_form_and_file_areas(): void {
        global $CFG;
        require_once($CFG->libdir . '/formslib.php');
        $this->resetAfterTest();

        $mform = new \MoodleQuickForm('reset', 'post', '');
        elang_reset_course_form_definition($mform);
        $this->assertTrue($mform->elementExists('elangheader'));
        $this->assertSame('advcheckbox', $mform->getElement('reset_elang_attempts')->getType());

        $areas = elang_get_file_areas(null, null, null);
        $this->assertSame(['media', 'poster'], array_keys($areas));
        $this->assertSame(get_string('filearea_poster', 'mod_elang'), $areas['poster']);
    }

    /**
     * A reset of attempts also empties the elang grades — unless the teacher
     * resets the whole gradebook anyway, which core does itself — and
     * reports one status line.
     *
     * @return void
     */
    public function test_resetting_attempts_empties_the_grades(): void {
        $this->resetAfterTest();
        [$elang] = $this->activity(['grade' => 100]);
        $item = static fn() => \grade_item::fetch([
            'itemtype' => 'mod', 'itemmodule' => 'elang', 'iteminstance' => $elang->id, 'courseid' => $elang->course,
        ]);
        $grade = [$this->student->id => (object) ['userid' => $this->student->id, 'rawgrade' => 80]];

        // The whole gradebook is reset by core: elang leaves the grades to it.
        elang_grade_item_update($elang, $grade);
        elang_reset_userdata((object) [
            'courseid' => $this->course->id, 'reset_elang_attempts' => 1, 'reset_gradebook_grades' => 1,
        ]);
        $this->assertEquals(80, $item()->get_grade($this->student->id, false)->finalgrade);

        $status = elang_reset_userdata((object) ['courseid' => $this->course->id, 'reset_elang_attempts' => 1]);
        $this->assertNull($item()->get_grade($this->student->id, false)->finalgrade);
        $this->assertCount(1, $status);
        $this->assertFalse($status[0]['error']);
        $this->assertSame(get_string('resetattempts', 'mod_elang'), $status[0]['item']);

        // A course without any elang activity still answers with its status line.
        $empty = $this->getDataGenerator()->create_course();
        $this->assertCount(1, elang_reset_userdata((object) ['courseid' => $empty->id, 'reset_elang_attempts' => 1]));
    }
}
