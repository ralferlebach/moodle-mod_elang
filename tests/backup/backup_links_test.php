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

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');
require_once($CFG->dirroot . '/backup/moodle2/backup_plan_builder.class.php');
require_once($CFG->dirroot . '/backup/moodle2/restore_plan_builder.class.php');
require_once($CFG->dirroot . '/mod/elang/backup/moodle2/backup_elang_activity_task.class.php');
require_once($CFG->dirroot . '/mod/elang/backup/moodle2/restore_elang_activity_task.class.php');

/**
 * Links in the description follow the copy (#49 AK2, restore decisions).
 *
 * A description linking to this activity or to the course's activity index
 * must point at the restored copy and its course afterwards, not back at the
 * original; the log entries of the activity are mapped the same way.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \backup_elang_activity_task
 * @covers     \restore_elang_activity_task
 */
final class backup_links_test extends \advanced_testcase {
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

    /**
     * Encoding replaces exactly the two link forms.
     *
     * @return void
     */
    public function test_links_are_encoded(): void {
        global $CFG;
        $content = "<a href=\"$CFG->wwwroot/mod/elang/view.php?id=12\">x</a> "
            . "<a href=\"$CFG->wwwroot/mod/elang/index.php?id=3\">y</a> <a href=\"$CFG->wwwroot/mod/quiz/view.php?id=12\">z</a>";

        $encoded = \backup_elang_activity_task::encode_content_links($content);

        $this->assertStringContainsString('$@ELANGVIEWBYID*12@$', $encoded);
        $this->assertStringContainsString('$@ELANGINDEX*3@$', $encoded);
        $this->assertStringContainsString("$CFG->wwwroot/mod/quiz/view.php?id=12", $encoded);
    }

    /**
     * A restored copy links to itself and to its own course.
     *
     * @return void
     */
    public function test_restored_links_point_at_the_copy(): void {
        global $CFG, $DB, $USER;
        $this->resetAfterTest();
        $this->setAdminUser();
        $CFG->backup_file_logger_level = backup::LOG_NONE;
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $DB->set_field('elang', 'intro', "<a href=\"$CFG->wwwroot/mod/elang/view.php?id={$elang->cmid}\">me</a>"
            . "<a href=\"$CFG->wwwroot/mod/elang/index.php?id={$course->id}\">all</a>", ['id' => $elang->id]);

        $bc = new backup_controller(
            backup::TYPE_1COURSE,
            $course->id,
            backup::FORMAT_MOODLE,
            backup::INTERACTIVE_NO,
            backup::MODE_IMPORT,
            (int) $USER->id
        );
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
        $this->assertTrue($rc->execute_precheck());
        $rc->execute_plan();
        $rc->destroy();

        $cms = get_coursemodules_in_course('elang', $newcourseid);
        $cm = reset($cms);
        $intro = $DB->get_field('elang', 'intro', ['id' => $cm->instance]);
        $this->assertStringContainsString("/mod/elang/view.php?id={$cm->id}", $intro);
        $this->assertStringContainsString("/mod/elang/index.php?id={$newcourseid}", $intro);

        $rules = \restore_elang_activity_task::define_restore_log_rules();
        $this->assertCount(2, $rules);
        $this->assertContainsOnlyInstancesOf(\restore_log_rule::class, $rules);
    }
}
