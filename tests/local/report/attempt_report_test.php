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

namespace mod_elang\local\report;

use mod_elang\local\domain\attempt_manager;
use mod_elang\local\grading\answer_evaluator;
use mod_elang\local\grading\script_handler_manager;

/**
 * Tests for attempt_report.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\report\attempt_report
 * @covers     \mod_elang\local\report\report_filters
 */
final class attempt_report_test extends \advanced_testcase {
    /**
     * An activity with a published version and one attempt by each learner.
     *
     * Three tests need exactly this arrangement before they can ask the report
     * anything, and each had its own copy. The copies were identical, which is
     * how the duplication detector found them — but the reason to fold them
     * together is that a change to how an attempt starts should not have to be
     * made in three places and remembered in none.
     *
     * @param \stdClass $course
     * @param \stdClass $first A learner who attempts the activity
     * @param \stdClass $second Another learner who attempts it
     * @return array [the activity, a report over it]
     */
    private function activity_attempted_by(
        \stdClass $course,
        \stdClass $first,
        \stdClass $second
    ): array {
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $manager->start_attempt((int) $elang->id, (int) $first->id, (int) $version->id);
        $manager->start_attempt((int) $elang->id, (int) $second->id, (int) $version->id);

        return [$elang, new attempt_report()];
    }

    /**
     * A finished attempt appears in the activity listing and its detail pairs
     * every gap with the learner's response in order.
     *
     * @return void
     */
    public function test_report_lists_and_details_an_attempt(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat et le chien']);
        $gapone = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat', 'sortorder' => 1]);
        $gaptwo = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chien', 'sortorder' => 2]);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $attempt = $manager->start_attempt((int) $elang->id, (int) $student->id, (int) $version->id);
        $manager->submit_response($attempt->id, (int) $gapone->id, 'chat');
        $manager->submit_response($attempt->id, (int) $gaptwo->id, 'wrong');
        $manager->finish_attempt($attempt->id);

        $report = new attempt_report();

        $list = $report->list_for_activity((int) $elang->id, report_scope::all());
        $this->assertCount(1, $list);
        $this->assertSame((int) $attempt->id, $list[0]['attemptid']);
        $this->assertSame((int) $student->id, $list[0]['userid']);
        $this->assertSame('finished', $list[0]['state']);
        $this->assertSame(2, $list[0]['answeredgaps']);

        $detail = $report->detail((int) $attempt->id);
        $this->assertSame((int) $elang->id, $detail['attempt']['elangid']);
        $this->assertSame('finished', $detail['attempt']['state']);
        $this->assertCount(2, $detail['gaps']);

        $this->assertSame('chat', $detail['gaps'][0]['solution']);
        $this->assertSame('chat', $detail['gaps'][0]['responsetext']);
        $this->assertSame('exact', $detail['gaps'][0]['resultstate']);

        $this->assertSame('chien', $detail['gaps'][1]['solution']);
        $this->assertSame('wrong', $detail['gaps'][1]['responsetext']);
        $this->assertSame('incorrect', $detail['gaps'][1]['resultstate']);
    }

    /**
     * An activity with no attempts lists nothing.
     *
     * @return void
     */
    public function test_activity_with_no_attempts_lists_nothing(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);

        $this->assertSame([], (new attempt_report())->list_for_activity((int) $elang->id, report_scope::all()));
    }

    /**
     * Passing a group id restricts the listing to that group's members.
     *
     * @return void
     */
    public function test_list_filters_by_group(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $insider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $outsider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $group = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $group->id, 'userid' => $insider->id]);

        [$elang, $report] = $this->activity_attempted_by($course, $insider, $outsider);
        $this->assertCount(2, $report->list_for_activity((int) $elang->id, report_scope::all()));

        $grouponly = $report->list_for_activity((int) $elang->id, report_scope::groups([(int) $group->id]));
        $this->assertCount(1, $grouponly);
        $this->assertSame((int) $insider->id, $grouponly[0]['userid']);
    }

    /**
     * In separate-groups mode, a teacher may reach an attempt of a learner in
     * their own group but not one from another group — the check that guards
     * both the detail view and the destructive delete action.
     *
     * @return void
     */
    public function test_attempt_access_is_restricted_to_the_teachers_groups(): void {
        global $DB;

        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $insider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $outsider = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $groupa = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $groupb = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $teacher->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupa->id, 'userid' => $insider->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $groupb->id, 'userid' => $outsider->id]);

        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);

        // Put the activity into separate-groups mode.
        $DB->set_field('course_modules', 'groupmode', SEPARATEGROUPS, ['id' => $elang->cmid]);
        rebuild_course_cache($course->id, true);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $own = $manager->start_attempt((int) $elang->id, (int) $insider->id, (int) $version->id);
        $foreign = $manager->start_attempt((int) $elang->id, (int) $outsider->id, (int) $version->id);

        $cm = get_coursemodule_from_instance('elang', $elang->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        // Teachers hold moodle/site:accessallgroups by default, which bypasses the
        // separate-groups restriction; this teacher is confined to their own groups.
        $teacherrole = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
        assign_capability(
            'moodle/site:accessallgroups',
            CAP_PROHIBIT,
            $teacherrole->id,
            $context->id,
            true
        );
        $context->mark_dirty();

        $report = new attempt_report();

        // The teacher shares group A with the insider, so that attempt is reachable.
        $this->setUser($teacher);
        $allowed = $report->require_attempt_access((int) $own->id, (int) $elang->id, $cm, $context);
        $this->assertSame((int) $insider->id, (int) $allowed->userid);

        // The outsider's attempt is in another group and must be refused, so it
        // can be neither inspected nor deleted.
        $this->expectException(\moodle_exception::class);
        $report->require_attempt_access((int) $foreign->id, (int) $elang->id, $cm, $context);
    }

    /**
     * An attempt belonging to a different activity is refused even when the
     * capability and group checks would pass.
     *
     * @return void
     */
    public function test_attempt_access_rejects_a_foreign_activity(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $first = $generator->create_instance(['course' => $course->id]);
        $second = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $first->id, 'status' => 'published']);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $attempt = $manager->start_attempt((int) $first->id, (int) $student->id, (int) $version->id);

        $cm = get_coursemodule_from_instance('elang', $second->id, $course->id, false, MUST_EXIST);
        $context = \context_module::instance($cm->id);

        $this->setUser($teacher);
        $this->expectException(\moodle_exception::class);
        (new attempt_report())->require_attempt_access((int) $attempt->id, (int) $second->id, $cm, $context);
    }

    /**
     * The export streams: it yields rows lazily from a recordset rather than
     * building the whole result in memory, so a large attempt history exports
     * without the memory cost growing with it.
     *
     * @return void
     */
    public function test_export_rows_streams_lazily(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();

        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        for ($i = 0; $i < 5; $i++) {
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $manager->start_attempt((int) $elang->id, (int) $student->id, (int) $version->id);
        }

        $report = new attempt_report();
        $rows = $report->export_rows((int) $elang->id, report_scope::all());

        // A generator, not a materialised array.
        $this->assertInstanceOf(\Generator::class, $rows);

        $count = 0;
        foreach ($rows as $row) {
            $this->assertSame(array_keys($report->export_columns()), array_keys($row));
            $count++;
        }
        $this->assertSame(5, $count);
    }

    /**
     * export_rows() flattens each attempt into one row keyed by the stable
     * column names of export_columns(), ready for the Dataformat API.
     *
     * @return void
     */
    public function test_export_rows_match_the_export_columns(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $student = $this->getDataGenerator()->create_and_enrol($course, 'student');

        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat dort']);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        $attempt = $manager->start_attempt((int) $elang->id, (int) $student->id, (int) $version->id);
        $manager->submit_response($attempt->id, (int) $gap->id, 'chat');
        $manager->finish_attempt($attempt->id);

        $report = new attempt_report();
        $columns = $report->export_columns();
        $this->assertArrayHasKey('user', $columns);
        $this->assertArrayHasKey('score', $columns);

        // The export streams, so materialise it here for the assertions.
        $rows = iterator_to_array($report->export_rows((int) $elang->id, report_scope::all()), false);
        $this->assertCount(1, $rows);
        $row = reset($rows);
        $this->assertSame(array_keys($columns), array_keys($row));
        $this->assertSame(fullname($student), $row['user']);
    }

    /**
     * The activity listing pages through attempts and reports a total count, so
     * the report never has to load an activity's whole history at once.
     *
     * @return void
     */
    public function test_listing_pages_and_counts_attempts(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat dort']);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        for ($i = 0; $i < 3; $i++) {
            $student = $this->getDataGenerator()->create_and_enrol($course, 'student');
            $attempt = $manager->start_attempt((int) $elang->id, (int) $student->id, (int) $version->id);
            $manager->submit_response($attempt->id, (int) $gap->id, 'chat');
            $manager->finish_attempt($attempt->id);
        }

        $report = new attempt_report();
        $this->assertSame(3, $report->count_for_activity((int) $elang->id, report_scope::all()));

        $firstpage = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 2);
        $this->assertCount(2, $firstpage);

        $secondpage = $report->list_for_activity((int) $elang->id, report_scope::all(), 1, 2);
        $this->assertCount(1, $secondpage);

        // A perpage of 0 keeps the unpaged behaviour the export relies on.
        $this->assertCount(3, $report->list_for_activity((int) $elang->id, report_scope::all()));
    }

    /**
     * Build an activity with three attempts in known, distinguishable states.
     *
     * @return array The activity, the version, the gap and the three learners
     */
    private function make_filter_fixture(): array {
        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat dort']);
        $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);
        // A hint has to exist before one can be taken; without it the
        // "used a hint" figure could never be anything but zero.
        $generator->create_gaphint(['gapid' => $gap->id, 'level' => 1, 'hinttext' => 'an animal']);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));

        $anna = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => 'Aaltonen']);
        $bruno = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => 'Bianchi']);
        $carla = $this->getDataGenerator()->create_and_enrol($course, 'student', ['lastname' => 'Costa']);

        // Anna finishes correctly, Bruno finishes after a hint, Carla is still
        // going — one attempt per state the filters distinguish.
        $first = $manager->start_attempt((int) $elang->id, (int) $anna->id, (int) $version->id);
        $manager->submit_response($first->id, (int) $gap->id, 'chat');
        $manager->finish_attempt($first->id);

        $second = $manager->start_attempt((int) $elang->id, (int) $bruno->id, (int) $version->id);
        $manager->request_hint($second->id, (int) $gap->id);
        $manager->submit_response($second->id, (int) $gap->id, 'chien');
        $manager->finish_attempt($second->id);

        $manager->start_attempt((int) $elang->id, (int) $carla->id, (int) $version->id);

        return [$elang, $version, $gap, ['anna' => $anna, 'bruno' => $bruno, 'carla' => $carla]];
    }

    /**
     * Filtering by state narrows the list, and the count agrees with it.
     *
     * @return void No return value.
     */
    public function test_state_filter_narrows_list_and_count(): void {
        $this->resetAfterTest();

        [$elang, , , ] = $this->make_filter_fixture();
        $report = new attempt_report();

        $this->assertSame(3, $report->count_for_activity((int) $elang->id, report_scope::all()));

        $finished = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 0, ['state' => 'finished']);
        $this->assertCount(2, $finished);
        $this->assertSame(2, $report->count_for_activity((int) $elang->id, report_scope::all(), ['state' => 'finished']));

        $inprogress = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 0, ['state' => 'inprogress']);
        $this->assertCount(1, $inprogress);
    }

    /**
     * Filtering by person returns only that person's attempts.
     *
     * @return void No return value.
     */
    public function test_user_filter_returns_only_that_persons_attempts(): void {
        $this->resetAfterTest();

        [$elang, , , $users] = $this->make_filter_fixture();
        $report = new attempt_report();

        $rows = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 0, ['userid' => (int) $users['anna']->id]);

        $this->assertCount(1, $rows);
        $this->assertSame((int) $users['anna']->id, $rows[0]['userid']);
    }

    /**
     * A value the report does not understand is dropped rather than reaching a
     * query — a made-up state must not silently return everything either.
     *
     * @return void No return value.
     */
    public function test_unknown_filter_values_are_discarded(): void {
        $this->assertSame([], report_filters::clean(['state' => 'elsewhere']));
        $this->assertSame([], report_filters::clean(['userid' => 0]));
        $this->assertSame(['state' => 'finished'], report_filters::clean(['state' => 'finished']));

        // A reversed range would return nothing and read as an empty activity,
        // so the impossible end is dropped instead.
        $cleaned = report_filters::clean(['from' => 2000, 'to' => 1000]);
        $this->assertSame(['from' => 2000], $cleaned);
    }

    /**
     * Sorting happens in the database and covers both directions.
     *
     * @return void No return value.
     */
    public function test_sorting_is_applied_server_side(): void {
        $this->resetAfterTest();

        [$elang, , , ] = $this->make_filter_fixture();
        $report = new attempt_report();

        $ascending = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 0, [], 'user', 'ASC');
        $descending = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 0, [], 'user', 'DESC');

        $this->assertSame('Aaltonen', substr($ascending[0]['fullname'], -8));
        $this->assertSame('Costa', substr($descending[0]['fullname'], -5));
        $this->assertSame(
            array_column($ascending, 'attemptid'),
            array_reverse(array_column($descending, 'attemptid'))
        );
    }

    /**
     * An unknown sort key falls back to the default order instead of reaching
     * the query, which is what keeps a request parameter from choosing SQL.
     *
     * @return void No return value.
     */
    public function test_unknown_sort_key_falls_back_to_the_default_order(): void {
        $this->resetAfterTest();

        [$elang, , , ] = $this->make_filter_fixture();
        $report = new attempt_report();

        $default = $report->list_for_activity((int) $elang->id, report_scope::all());
        $bogus = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 0, [], 'a.id; DROP TABLE', 'ASC');

        $this->assertSame(array_column($default, 'attemptid'), array_column($bogus, 'attemptid'));
    }

    /**
     * The headline figures describe exactly the filtered set.
     *
     * @return void No return value.
     */
    public function test_aggregate_describes_the_filtered_set(): void {
        $this->resetAfterTest();

        [$elang, , , $users] = $this->make_filter_fixture();
        $report = new attempt_report();

        $all = $report->aggregate_for_activity((int) $elang->id, report_scope::all());
        $this->assertSame(3, $all['total']);
        $this->assertSame(2, $all['finished']);
        // Bruno took a hint; Anna and Carla did not.
        $this->assertSame(1, $all['hinted']);

        // The average covers finished attempts only, so the one still in
        // progress cannot drag it down as a matter of timing.
        $finished = $report->list_for_activity((int) $elang->id, report_scope::all(), 0, 0, ['state' => 'finished']);
        $expected = array_sum(array_column($finished, 'score')) / 2;
        $this->assertEqualsWithDelta($expected, $all['averagescore'], 0.0001);

        $onlyanna = $report->aggregate_for_activity((int) $elang->id, report_scope::all(), ['userid' => (int) $users['anna']->id]);
        $this->assertSame(1, $onlyanna['total']);
        $this->assertSame(0, $onlyanna['hinted']);
    }

    /**
     * An activity nobody has attempted reports zeroes rather than dividing by
     * none.
     *
     * @return void No return value.
     */
    public function test_aggregate_of_an_empty_activity_is_zero(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id, 'language' => 'fr']);

        $aggregate = (new attempt_report())->aggregate_for_activity((int) $elang->id, report_scope::all());

        $this->assertSame(0, $aggregate['total']);
        $this->assertSame(0, $aggregate['finished']);
        $this->assertSame(0.0, $aggregate['averagescore']);
    }

    /**
     * The export sees the same set as the screen: an export that ignored the
     * filters would hand out more than the teacher was looking at.
     *
     * @return void No return value.
     */
    public function test_export_respects_the_filters(): void {
        $this->resetAfterTest();

        [$elang, , , $users] = $this->make_filter_fixture();
        $report = new attempt_report();

        $onlyanna = ['userid' => (int) $users['anna']->id];
        $rows = iterator_to_array($report->export_rows((int) $elang->id, report_scope::all(), $onlyanna));

        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Aaltonen', $rows[0]['user']);
    }

    /**
     * The person filter offers nobody outside the caller's group scope.
     *
     * The dropdown used to be built from its own query — everyone with an
     * attempt in this activity — while the report itself was correctly scoped.
     * In separate-groups mode a teacher was therefore shown the names of
     * learners whose attempts they were not allowed to see. A name is personal
     * data; leaking it through a filter is the same disclosure as leaking the
     * row.
     *
     * @return void
     */
    public function test_the_person_filter_stays_inside_the_group_scope(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $insider = $this->getDataGenerator()->create_and_enrol(
            $course,
            'student',
            ['lastname' => 'Innen', 'firstname' => 'Ines']
        );
        $outsider = $this->getDataGenerator()->create_and_enrol(
            $course,
            'student',
            ['lastname' => 'Aussen', 'firstname' => 'Ansgar']
        );

        $mine = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $theirs = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $mine->id, 'userid' => $insider->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $theirs->id, 'userid' => $outsider->id]);

        [$elang, $report] = $this->activity_attempted_by($course, $insider, $outsider);

        // Scoped to one group: only that group's learner is offered.
        $scoped = $report->filter_users((int) $elang->id, report_scope::groups([(int) $mine->id]));
        $this->assertSame([(int) $insider->id], array_keys($scoped));
        $this->assertStringContainsString('Innen', reset($scoped));

        // The other group sees the other person, and only them.
        $other = $report->filter_users((int) $elang->id, report_scope::groups([(int) $theirs->id]));
        $this->assertSame([(int) $outsider->id], array_keys($other));

        // Without a group restriction — no groups, or accessallgroups — both
        // are offered, which is the unchanged behaviour.
        $all = $report->filter_users((int) $elang->id, report_scope::all());
        $this->assertCount(2, $all);
    }

    /**
     * Naming a person from another group in the filter parameter returns
     * nothing rather than their attempts.
     *
     * Hiding a name from the dropdown is not a protection if the id behind it
     * still works when typed into the URL. The filter runs through the same
     * group-scoped query as everything else, so it cannot.
     *
     * @return void
     */
    public function test_a_foreign_userid_in_the_filter_returns_nothing(): void {
        $this->resetAfterTest();

        $course = $this->getDataGenerator()->create_course();
        $insider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $outsider = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $mine = $this->getDataGenerator()->create_group(['courseid' => $course->id]);
        $this->getDataGenerator()->create_group_member(['groupid' => $mine->id, 'userid' => $insider->id]);

        [$elang, $report] = $this->activity_attempted_by($course, $insider, $outsider);
        $filters = ['userid' => (int) $outsider->id];

        $myscope = report_scope::groups([(int) $mine->id]);
        $this->assertCount(0, $report->list_for_activity((int) $elang->id, $myscope, 0, 0, $filters));
        $this->assertSame(0, $report->count_for_activity((int) $elang->id, $myscope, $filters));
        $this->assertSame(0, $report->aggregate_for_activity((int) $elang->id, $myscope, $filters)['total']);
        $this->assertCount(
            0,
            iterator_to_array($report->export_rows((int) $elang->id, $myscope, $filters))
        );
    }
}
