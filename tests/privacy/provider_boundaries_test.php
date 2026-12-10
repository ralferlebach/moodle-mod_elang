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

namespace mod_elang\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Boundaries of the privacy provider (#49 AK2: security and error decisions).
 *
 * Every request API of the provider must act on the activity's module context
 * only, and must do nothing — not fail, not reach elsewhere — for a context of
 * another level, for a module context whose course module no longer exists,
 * and for an empty request. Export must say honestly whether an attempt was
 * finished and must not invent data for a user who has none.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\privacy\provider
 */
final class provider_boundaries_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass course */
    private $course;
    /** @var \stdClass course module */
    private $cm;
    /** @var \context_module */
    private $context;
    /** @var \stdClass learner with one finished and one open attempt */
    private $student;
    /** @var \stdClass enrolled user without any data */
    private $bystander;
    /** @var int */
    private $finishedid;
    /** @var int */
    private $openid;

    protected function setUp(): void {
        global $DB;
        parent::setUp();
        $this->resetAfterTest();
        $this->course = $this->getDataGenerator()->create_course();
        $this->student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $this->bystander = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $this->course->id, 'language' => 'fr']);
        $this->cm = get_coursemodule_from_instance('elang', $elang->id);
        $this->context = \context_module::instance($this->cm->id);

        // The provider only reads and deletes rows; they are written directly.
        $attempt = ['elangid' => $elang->id, 'versionid' => 1, 'userid' => $this->student->id, 'totalgaps' => 1,
            'answeredgaps' => 1, 'exactgaps' => 1, 'correctgaps' => 1, 'hintedgaps' => 0, 'score' => 1,
            'timestart' => 100, 'timemodified' => 200];
        $this->finishedid = (int) $DB->insert_record(
            'elang_attempt',
            (object) ($attempt + ['attemptnumber' => 1, 'state' => 'finished', 'timefinish' => 200])
        );
        $DB->insert_record('elang_response', (object) ['attemptid' => $this->finishedid, 'gapid' => 1,
            'responsetext' => 'chat', 'resultstate' => 'exact', 'accepted' => 1, 'tries' => 1, 'hintlevel' => 0,
            'score' => 1, 'timecreated' => 150, 'timemodified' => 150]);
        // A second attempt, started but never answered or finished.
        $this->openid = (int) $DB->insert_record('elang_attempt', (object) (['attemptnumber' => 2, 'state' => 'inprogress',
            'timefinish' => null, 'answeredgaps' => 0] + $attempt));
    }

    /**
     * Export: the finished attempt carries its finish time, the open one says null, the open one has no responses.
     *
     * @return void
     */
    public function test_export_reports_open_and_finished_attempts_as_they_are(): void {
        $this->export_for($this->student, [$this->context->id]);
        $data = writer::with_context($this->context)->get_data([get_string('pluginname', 'mod_elang')]);
        $this->assertCount(2, $data->attempts);
        $byfinish = [];
        foreach ($data->attempts as $attempt) {
            $byfinish[$attempt->timefinish === null ? 'open' : 'finished'] = $attempt;
        }
        $this->assertArrayHasKey('open', $byfinish, 'an unfinished attempt is exported with timefinish null');
        $this->assertArrayHasKey('finished', $byfinish);
        $this->assertSame([], $byfinish['open']->responses, 'an attempt without answers exports no responses');
        $this->assertCount(1, $byfinish['finished']->responses);
        $this->assertSame('chat', $byfinish['finished']->responses[0]->responsetext);
        $this->assertObjectNotHasProperty('authoredversions', $data, 'a learner authored nothing');
        $this->assertObjectNotHasProperty('migrationapprovedtime', $data, 'a learner approved no migration');
    }

    /**
     * Export: a user without data in the activity gets nothing written, not an empty record.
     *
     * @return void
     */
    public function test_export_writes_nothing_for_a_user_without_data(): void {
        $this->export_for($this->bystander, [$this->context->id]);
        $this->assertFalse(writer::with_context($this->context)->has_any_data());
    }

    /**
     * Export: other context levels in the approved list are skipped; an empty list exports nothing.
     *
     * @return void
     */
    public function test_export_ignores_other_context_levels_and_empty_requests(): void {
        $coursecontext = \context_course::instance($this->course->id);
        $this->export_for($this->student, [$coursecontext->id, \context_system::instance()->id]);
        $this->assertFalse(writer::with_context($coursecontext)->has_any_data());
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());
        $this->assertFalse(writer::with_context($this->context)->has_any_data());

        writer::reset();
        provider::export_user_data(new approved_contextlist($this->student, 'mod_elang', []));
        $this->assertFalse(writer::with_context($this->context)->has_any_data());
    }

    /**
     * The userlist of a context other than a module context stays empty.
     *
     * @return void
     */
    public function test_userlist_is_empty_outside_a_module_context(): void {
        foreach ([\context_course::instance($this->course->id), \context_system::instance()] as $context) {
            $userlist = new userlist($context, 'mod_elang');
            provider::get_users_in_context($userlist);
            $this->assertSame([], $userlist->get_userids(), $context->get_context_name());
        }
        $userlist = new userlist($this->context, 'mod_elang');
        provider::get_users_in_context($userlist);
        $this->assertContainsEquals($this->student->id, $userlist->get_userids());
        $this->assertNotContainsEquals($this->bystander->id, $userlist->get_userids());
    }

    /**
     * Deleting for one user: other context levels are skipped and leave the data alone.
     *
     * @return void
     */
    public function test_delete_for_user_skips_other_context_levels(): void {
        global $DB;
        provider::delete_data_for_user(new approved_contextlist(
            $this->student,
            'mod_elang',
            [\context_course::instance($this->course->id)->id, \context_system::instance()->id]
        ));
        $this->assertSame(2, $DB->count_records('elang_attempt', ['userid' => $this->student->id]));
        $this->assertSame(1, $DB->count_records('elang_response', ['attemptid' => $this->finishedid]));
    }

    /**
     * Deleting for listed users: another context level, or nobody listed, deletes nothing.
     *
     * @return void
     */
    public function test_delete_for_users_needs_a_module_context_and_users(): void {
        global $DB;
        provider::delete_data_for_users(new approved_userlist(
            \context_course::instance($this->course->id),
            'mod_elang',
            [$this->student->id]
        ));
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_elang', []));
        $this->assertSame(2, $DB->count_records('elang_attempt', ['userid' => $this->student->id]));

        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_elang', [$this->student->id]));
        $this->assertSame(0, $DB->count_records('elang_attempt', ['userid' => $this->student->id]));
        $this->assertSame(0, $DB->count_records('elang_response', ['attemptid' => $this->finishedid]));
    }

    /**
     * A module context whose course module is gone: every delete API returns quietly and touches nothing.
     *
     * The context can outlive its course module for a moment during course
     * module deletion; the provider must not fail the privacy request then,
     * and must not fall back to deleting by some other key.
     *
     * @return void
     */
    public function test_a_context_without_its_course_module_is_left_alone(): void {
        global $DB;
        $DB->delete_records('course_modules', ['id' => $this->cm->id]);

        provider::delete_data_for_all_users_in_context($this->context);
        provider::delete_data_for_user(new approved_contextlist($this->student, 'mod_elang', [$this->context->id]));
        provider::delete_data_for_users(new approved_userlist($this->context, 'mod_elang', [$this->student->id]));

        $this->assertSame(2, $DB->count_records('elang_attempt', ['userid' => $this->student->id]));
        $this->assertSame(1, $DB->count_records('elang_response', ['attemptid' => $this->finishedid]));
    }

    /**
     * Run export for one user and context ids, with a clean writer.
     *
     * @param \stdClass $user
     * @param int[] $contextids
     * @return void
     */
    private function export_for(\stdClass $user, array $contextids): void {
        writer::reset();
        provider::export_user_data(new approved_contextlist($user, 'mod_elang', $contextids));
    }
}
