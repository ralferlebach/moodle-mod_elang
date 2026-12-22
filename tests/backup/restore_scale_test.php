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

namespace mod_elang\backup;

use backup;
use backup_controller;
use restore_controller;
use restore_dbops;
use mod_elang\local\domain\attempt_manager;
use mod_elang\local\domain\version_manager;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->libdir . '/gradelib.php');

/**
 * Grade types survive backup and restore: points, no grade, a scale mapped
 * onto the same or a new copy, and a scale that is not in the backup at all.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_elang_activity_structure_step
 * @covers     \restore_elang_activity_structure_step
 */
final class restore_scale_test extends \advanced_testcase {
    /**
     * Define the backup and restore classes this class covers.
     *
     * @return void
     */
    public static function setUpBeforeClass(): void {
        // The classes named as covered must exist before any test of the class.
        require_once(__DIR__ . '/../fixtures/backup_classes.php');
        parent::setUpBeforeClass();
    }

    /** @var string[] Warnings the last restore wrote to its log. */
    private $warnings = [];

    /**
     * A course with a graded activity and one learner with a finished, fully
     * correct attempt pushed to the gradebook.
     *
     * @param int $grade The activity's grade field
     * @return \stdClass
     */
    private function seed(int $grade): \stdClass {
        global $CFG;
        require_once($CFG->dirroot . '/mod/elang/lib.php');

        $seed = new \stdClass();
        $seed->course = $this->getDataGenerator()->create_course();
        $seed->student = $this->getDataGenerator()->create_and_enrol($seed->course, 'student');
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $seed->elang = $generator->create_instance(['course' => $seed->course->id, 'grade' => $grade]);

        $versions = new version_manager();
        $draft = $versions->get_or_create_draft($seed->elang->id);
        $cue = $generator->create_cue(['versionid' => $draft->id, 'transcript' => 'Le chat dort']);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat', 'charstart' => 3, 'charlength' => 4]);
        $published = $versions->publish($draft->id);

        $attempts = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $attempt = $attempts->start_attempt($seed->elang->id, $seed->student->id, $published->id);
        $attempts->submit_response($attempt->id, $gap->id, 'chat');
        $attempts->finish_attempt($attempt->id, static function ($finished) use ($seed): void {
            global $DB;
            elang_update_grades($DB->get_record('elang', ['id' => $finished->elangid]), (int) $finished->userid);
        });
        return $seed;
    }

    /**
     * Back up a course with users and restore it into a new course.
     *
     * @param int $courseid The course
     * @return \stdClass The restored elang record, with ->courseid
     */
    private function copy(int $courseid): \stdClass {
        global $CFG, $DB, $USER;
        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $courseid,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            (int) $USER->id
        );
        $bc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $bc->get_plan()->get_setting('users')->set_value(true);
        $backupid = $bc->get_backupid();
        $bc->execute_plan();
        $bc->destroy();

        $newcourseid = restore_dbops::create_new_course('Copy', 'C' . random_string(6), 1);
        $rc = new restore_controller(
            $backupid,
            $newcourseid,
            backup::INTERACTIVE_NO,
            backup::MODE_GENERAL,
            (int) $USER->id,
            backup::TARGET_NEW_COURSE
        );
        $rc->get_plan()->get_setting('users')->set_status(\backup_setting::NOT_LOCKED);
        $rc->get_plan()->get_setting('users')->set_value(true);
        require_once(__DIR__ . '/../fixtures/restore_warning_capture.php');
        \mod_elang\fixtures\restore_warning_capture::$messages = [];
        $logger = $rc->get_logger();
        while ($logger->get_next() !== null) {
            $logger = $logger->get_next();
        }
        $logger->set_next(new \mod_elang\fixtures\restore_warning_capture(backup::LOG_WARNING));
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();
        $this->warnings = \mod_elang\fixtures\restore_warning_capture::$messages;

        $cms = get_coursemodules_in_course('elang', $newcourseid);
        $elang = $DB->get_record('elang', ['id' => reset($cms)->instance], '*', MUST_EXIST);
        $elang->courseid = $newcourseid;
        return $elang;
    }

    /**
     * The activity's grade item.
     *
     * @param \stdClass $elang The activity, with ->course
     * @return \grade_item
     */
    private static function item(\stdClass $elang): \grade_item {
        return \grade_item::fetch(['courseid' => $elang->course, 'itemtype' => 'mod', 'itemmodule' => 'elang',
            'iteminstance' => $elang->id, 'itemnumber' => 0]);
    }

    /**
     * A site scale is mapped onto itself; the grade item stays a scale grade
     * with the learner's raw grade.
     *
     * @return void
     */
    public function test_site_scale_is_kept(): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => 0, 'scale' => 'Weak,Fair,Good,Excellent']);
        $seed = $this->seed(-(int) $scale->id);

        $copy = $this->copy($seed->course->id);
        $this->assertSame(-(int) $scale->id, (int) $copy->grade);
        $item = self::item($copy);
        $this->assertEquals(GRADE_TYPE_SCALE, $item->gradetype);
        $this->assertEquals($scale->id, $item->scaleid);
        $this->assertEquals(4.0, (float) $item->get_grade($seed->student->id, false)->rawgrade);
    }

    /**
     * A course scale gets a new copy in the new course: the grade points at the
     * copy, with the same items, never at the source id.
     *
     * @return void
     */
    public function test_course_scale_is_remapped_to_its_copy(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $course = $this->getDataGenerator()->create_course();
        $scale = $this->getDataGenerator()->create_scale(['courseid' => $course->id, 'scale' => 'No,Partly,Yes']);
        $seed = $this->seed(-(int) $scale->id);
        // The scale belongs to another course than the activity's: a course-only
        // scale the destination does not have.
        $DB->set_field('scale', 'courseid', $seed->course->id, ['id' => $scale->id]);

        $copy = $this->copy($seed->course->id);
        $newscaleid = -(int) $copy->grade;
        $this->assertGreaterThan(0, $newscaleid);
        $this->assertNotEquals((int) $scale->id, $newscaleid);
        $this->assertSame('No,Partly,Yes', $DB->get_field('scale', 'scale', ['id' => $newscaleid]));
        $this->assertEquals($copy->courseid, $DB->get_field('scale', 'courseid', ['id' => $newscaleid]));
        $item = self::item($copy);
        $this->assertEquals(GRADE_TYPE_SCALE, $item->gradetype);
        $this->assertEquals($newscaleid, $item->scaleid);
        $this->assertEquals(3.0, (float) $item->get_grade($seed->student->id, false)->rawgrade);
    }

    /**
     * A scale that no longer exists cannot travel with the backup. The copy is
     * ungraded — never pointing at whatever scale holds that id here — and its
     * grade item agrees.
     *
     * @return void
     */
    public function test_missing_scale_is_restored_ungraded(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();
        $seed = $this->seed(100);
        $ghost = (int) $DB->get_field_sql('SELECT COALESCE(MAX(id), 0) + 1000 FROM {scale}');
        $DB->set_field('elang', 'grade', -$ghost, ['id' => $seed->elang->id]);
        $DB->set_field('grade_items', 'gradetype', GRADE_TYPE_SCALE, ['itemmodule' => 'elang', 'iteminstance' => $seed->elang->id]);
        $DB->set_field('grade_items', 'scaleid', $ghost, ['itemmodule' => 'elang', 'iteminstance' => $seed->elang->id]);

        $copy = $this->copy($seed->course->id);
        $this->assertSame(0, (int) $copy->grade);
        $this->assertEquals(GRADE_TYPE_NONE, self::item($copy)->gradetype);
        // Never silent: the restore log says what happened and what to do.
        $this->assertContains(get_string('restore_scalemissing', 'mod_elang', format_string($copy->name)), $this->warnings);
    }

    /**
     * Points and "no grade" keep their meaning, attempts included.
     *
     * @return void
     */
    public function test_points_and_no_grade_are_unchanged(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setAdminUser();

        $points = $this->copy($this->seed(80)->course->id);
        $this->assertSame(80, (int) $points->grade);
        $item = self::item($points);
        $this->assertEquals(GRADE_TYPE_VALUE, $item->gradetype);
        $this->assertEquals(80.0, (float) $item->grademax);
        $attempt = $DB->get_record('elang_attempt', ['elangid' => $points->id], '*', MUST_EXIST);
        $this->assertEquals(1.0, (float) $attempt->score);

        $none = $this->copy($this->seed(0)->course->id);
        $this->assertSame(0, (int) $none->grade);
    }
}
