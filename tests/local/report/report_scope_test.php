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
 * Report scope: who may see whose attempts, across every report surface.
 *
 * The fixture is one course with three groups and four learners:
 *
 *  - A and B are in the activity's grouping, C is not;
 *  - anna is in A, bert in B, cleo in A and B, dora in no group;
 *  - every learner has one attempt.
 *
 * Each test then puts a teacher with a particular set of memberships and
 * capabilities in front of it and asks all five query methods the same
 * question, so a surface that applies the scope differently fails here.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\report\report_scope
 * @covers     \mod_elang\local\report\attempt_report
 */
final class report_scope_test extends \advanced_testcase {
    /** @var \stdClass The course. */
    private \stdClass $course;

    /** @var \stdClass The activity record. */
    private \stdClass $elang;

    /** @var \stdClass[] Groups by letter. */
    private array $groups = [];

    /** @var \stdClass[] Learners by name. */
    private array $learners = [];

    /** @var \stdClass[] Attempts by learner name. */
    private array $attempts = [];

    /**
     * Build the shared fixture.
     *
     * @param int $groupmode NOGROUPS, SEPARATEGROUPS or VISIBLEGROUPS
     * @param bool $grouping Whether to restrict the activity to the grouping of A and B
     * @return void
     */
    private function build(int $groupmode, bool $grouping = false): void {
        global $DB;

        $this->resetAfterTest();
        $gen = $this->getDataGenerator();

        $this->course = $gen->create_course();
        foreach (['a', 'b', 'c'] as $letter) {
            $this->groups[$letter] = $gen->create_group(['courseid' => $this->course->id, 'name' => "Group $letter"]);
        }
        foreach (['anna', 'bert', 'cleo', 'dora'] as $name) {
            $this->learners[$name] = $gen->create_and_enrol($this->course, 'student', ['firstname' => ucfirst($name)]);
        }
        $this->join('a', 'anna');
        $this->join('b', 'bert');
        $this->join('a', 'cleo');
        $this->join('b', 'cleo');

        /** @var \mod_elang_generator $generator */
        $generator = $gen->get_plugin_generator('mod_elang');
        $this->elang = $generator->create_instance(['course' => $this->course->id]);
        $version = $generator->create_version(['elangid' => $this->elang->id, 'status' => 'published']);

        $fields = ['groupmode' => $groupmode];
        if ($grouping) {
            $gg = $gen->create_grouping(['courseid' => $this->course->id]);
            $gen->create_grouping_group(['groupingid' => $gg->id, 'groupid' => $this->groups['a']->id]);
            $gen->create_grouping_group(['groupingid' => $gg->id, 'groupid' => $this->groups['b']->id]);
            $fields['groupingid'] = $gg->id;
        }
        foreach ($fields as $field => $value) {
            $DB->set_field('course_modules', $field, $value, ['id' => $this->elang->cmid]);
        }
        rebuild_course_cache($this->course->id, true);

        $manager = new attempt_manager(new answer_evaluator(new script_handler_manager([])));
        foreach ($this->learners as $name => $learner) {
            $this->attempts[$name] = $manager->start_attempt((int) $this->elang->id, (int) $learner->id, (int) $version->id);
        }
    }

    /**
     * Add a user to a group of the fixture.
     *
     * @param string $letter Group letter
     * @param string|\stdClass $who Learner name or a user record
     * @return void
     */
    private function join(string $letter, $who): void {
        $user = is_string($who) ? $this->learners[$who] : $who;
        $this->getDataGenerator()->create_group_member(['groupid' => $this->groups[$letter]->id, 'userid' => $user->id]);
    }

    /**
     * A teacher, logged in, optionally without moodle/site:accessallgroups.
     *
     * @param bool $accessall Whether the teacher keeps access to all groups
     * @param string[] $groups Group letters the teacher belongs to
     * @return \stdClass The teacher
     */
    private function teacher(bool $accessall, array $groups = []): \stdClass {
        global $DB;

        $teacher = $this->getDataGenerator()->create_and_enrol($this->course, 'editingteacher');
        foreach ($groups as $letter) {
            $this->join($letter, $teacher);
        }
        if (!$accessall) {
            // Editing teachers hold accessallgroups by default; the restricted
            // teacher is the one the separate-groups rules exist for.
            $role = $DB->get_record('role', ['shortname' => 'editingteacher'], '*', MUST_EXIST);
            assign_capability('moodle/site:accessallgroups', CAP_PROHIBIT, $role->id, $this->context()->id, true);
            $this->context()->mark_dirty();
        }
        $this->setUser($teacher);

        return $teacher;
    }

    /**
     * The activity's course module.
     *
     * @return \cm_info
     */
    private function course_module(): \cm_info {
        return get_fast_modinfo($this->course->id)->get_cm($this->elang->cmid);
    }

    /**
     * The activity's context.
     *
     * @return \context_module
     */
    private function context(): \context_module {
        return \context_module::instance($this->elang->cmid);
    }

    /**
     * The learner names visible through every report surface for a scope.
     *
     * All five query methods are asked; the test fails unless they agree, so
     * the result is one answer to "who can this caller see".
     *
     * @param report_scope $scope The scope
     * @param array $filters Report filters
     * @return string[] Sorted learner names
     */
    private function visible(report_scope $scope, array $filters = []): array {
        $report = new attempt_report();
        $id = (int) $this->elang->id;
        $names = array_flip(array_map(static fn($u) => (int) $u->id, $this->learners));

        $listed = array_map(static fn($row) => $names[$row['userid']], $report->list_for_activity($id, $scope, 0, 0, $filters));
        sort($listed);

        $exported = array_map(
            static fn($row) => strtolower($row['user']),
            iterator_to_array($report->export_rows($id, $scope, $filters), false)
        );
        $exported = array_map(static fn($full) => explode(' ', $full)[0], $exported);
        sort($exported);

        $filterpeople = array_map(static fn($uid) => $names[$uid], array_keys($report->filter_users($id, $scope)));
        sort($filterpeople);

        $count = $report->count_for_activity($id, $scope, $filters);
        $aggregate = $report->aggregate_for_activity($id, $scope, $filters);

        $this->assertSame($listed, $exported, "export disagrees with list for $scope");
        $this->assertSame(count($listed), $count, "count disagrees with list for $scope");
        $this->assertSame(count($listed), $aggregate['total'], "aggregate disagrees with list for $scope");
        if ($filters === []) {
            $this->assertSame($listed, $filterpeople, "person filter disagrees with list for $scope");
        }

        return $listed;
    }

    /**
     * Without group mode, everybody's attempts are in scope.
     *
     * @return void
     */
    public function test_no_groups_shows_everyone(): void {
        $this->build(NOGROUPS);
        $this->teacher(false);

        $scope = report_scope::for_activity($this->course_module(), $this->context(), 0);
        $this->assertTrue($scope->is_all());
        $this->assertSame(['anna', 'bert', 'cleo', 'dora'], $this->visible($scope));
    }

    /**
     * The reported leak: separate groups, a teacher without access to all
     * groups and in no group at all. Core answers group 0, which the report
     * used to read as "everyone". Now nothing is shown, through any surface.
     *
     * @return void
     */
    public function test_separate_groups_teacher_without_group_sees_nobody(): void {
        $this->build(SEPARATEGROUPS);
        $this->teacher(false);

        // Read the group the way report.php does, through core.
        $scope = report_scope::for_activity($this->course_module(), $this->context());
        $this->assertTrue($scope->is_none());
        $this->assertSame([], $this->visible($scope));
        $this->assertSame(0, (new attempt_report())->aggregate_for_activity((int) $this->elang->id, $scope)['finished']);
    }

    /**
     * The same teacher cannot widen the scope by naming a group in the URL or
     * the session: neither an existing group of the course nor "all".
     *
     * @return void
     */
    public function test_separate_groups_teacher_cannot_select_a_foreign_group(): void {
        $this->build(SEPARATEGROUPS);
        $this->teacher(false, ['a']);

        foreach (['b', 'c'] as $letter) {
            $scope = report_scope::for_activity($this->course_module(), $this->context(), (int) $this->groups[$letter]->id);
            $this->assertTrue($scope->is_none(), "group $letter must not be selectable");
            $this->assertSame([], $this->visible($scope));
        }

        // A group id that does not exist at all.
        $this->assertTrue(report_scope::for_activity($this->course_module(), $this->context(), 999999)->is_none());

        // In separate groups without accessallgroups there is no "All
        // participants" choice — 0 must not mean everyone.
        $this->assertTrue(report_scope::for_activity($this->course_module(), $this->context(), 0)->is_none());
    }

    /**
     * A teacher in group A sees exactly A's members — including cleo, who is
     * also in B — and never bert or dora.
     *
     * @return void
     */
    public function test_separate_groups_teacher_sees_own_group(): void {
        $this->build(SEPARATEGROUPS);
        $this->teacher(false, ['a']);

        $scope = report_scope::for_activity($this->course_module(), $this->context(), (int) $this->groups['a']->id);
        $this->assertSame('groups:' . $this->groups['a']->id, (string) $scope);
        $this->assertSame(['anna', 'cleo'], $this->visible($scope));

        // Core's own choice of the active group lands on the same answer.
        $this->assertSame(['anna', 'cleo'], $this->visible(report_scope::for_activity($this->course_module(), $this->context())));
    }

    /**
     * A manipulated person filter cannot reach a learner outside the scope:
     * the filter narrows the scope, it never replaces it.
     *
     * @return void
     */
    public function test_person_filter_cannot_escape_the_scope(): void {
        $this->build(SEPARATEGROUPS);
        $this->teacher(false, ['a']);

        $scope = report_scope::for_activity($this->course_module(), $this->context(), (int) $this->groups['a']->id);
        foreach (['bert', 'dora'] as $name) {
            $filters = ['userid' => (int) $this->learners[$name]->id];
            $this->assertSame([], $this->visible($scope, $filters), "$name leaked through the person filter");
        }
        $this->assertSame(['anna'], $this->visible($scope, ['userid' => (int) $this->learners['anna']->id]));

        // And the person filter does not offer names from outside the scope.
        $offered = (new attempt_report())->filter_users((int) $this->elang->id, $scope);
        $this->assertArrayNotHasKey((int) $this->learners['bert']->id, $offered);
        $this->assertArrayNotHasKey((int) $this->learners['dora']->id, $offered);
    }

    /**
     * With accessallgroups, separate groups behaves as core says: "All
     * participants" is everyone, a group is that group.
     *
     * @return void
     */
    public function test_access_all_groups_follows_core(): void {
        $this->build(SEPARATEGROUPS);
        $this->teacher(true);

        $all = report_scope::for_activity($this->course_module(), $this->context(), 0);
        $this->assertTrue($all->is_all());
        $this->assertSame(['anna', 'bert', 'cleo', 'dora'], $this->visible($all));

        $b = report_scope::for_activity($this->course_module(), $this->context(), (int) $this->groups['b']->id);
        $this->assertSame(['bert', 'cleo'], $this->visible($b));
    }

    /**
     * Visible groups: a teacher in no group may still choose "All
     * participants" or any group, as core offers them.
     *
     * @return void
     */
    public function test_visible_groups_follows_core(): void {
        $this->build(VISIBLEGROUPS);
        $this->teacher(false);

        $this->assertTrue(report_scope::for_activity($this->course_module(), $this->context(), 0)->is_all());

        $b = report_scope::for_activity($this->course_module(), $this->context(), (int) $this->groups['b']->id);
        $this->assertSame(['bert', 'cleo'], $this->visible($b));
    }

    /**
     * With a grouping, a group outside it is no choice — not even for a
     * teacher with accessallgroups.
     *
     * @return void
     */
    public function test_group_outside_the_grouping_is_refused(): void {
        $this->build(SEPARATEGROUPS, true);
        $this->teacher(true);

        $c = report_scope::for_activity($this->course_module(), $this->context(), (int) $this->groups['c']->id);
        $this->assertTrue($c->is_none());

        $a = report_scope::for_activity($this->course_module(), $this->context(), (int) $this->groups['a']->id);
        $this->assertSame(['anna', 'cleo'], $this->visible($a));
    }

    /**
     * A learner in two groups of a multi-group scope is one row per attempt,
     * not one per membership.
     *
     * @return void
     */
    public function test_multiple_memberships_do_not_duplicate_rows(): void {
        $this->build(NOGROUPS);
        $this->teacher(true);

        $both = report_scope::groups([(int) $this->groups['a']->id, (int) $this->groups['b']->id]);
        $this->assertSame(['anna', 'bert', 'cleo'], $this->visible($both));
    }

    /**
     * An empty group list is "no groups", not "no restriction".
     *
     * @return void
     */
    public function test_empty_group_list_is_none(): void {
        $this->assertTrue(report_scope::groups([])->is_none());
        $this->assertTrue(report_scope::groups([0, -3])->is_none());
        $this->assertFalse(report_scope::groups([0, -3])->is_all());
        $this->assertSame([4, 7], report_scope::groups(['7', 4, 7])->group_ids());
        $this->assertSame('none', (string) report_scope::none());
        $this->assertSame('all', (string) report_scope::all());
    }

    /**
     * Detail and delete reach exactly the attempts the overview can list.
     *
     * For each kind of teacher, every attempt is opened by its id, and the
     * result is compared with the union of what the group menu could ever show
     * them. The two must be the same set: an attempt the list never offers must
     * not open by id, and one it offers must open — including from a group
     * other than the one currently selected.
     *
     * @return void
     */
    public function test_detail_and_delete_reach_exactly_what_the_list_can_show(): void {
        foreach ([SEPARATEGROUPS, VISIBLEGROUPS, NOGROUPS] as $groupmode) {
            foreach ([[false, []], [false, ['a']], [false, ['a', 'b']], [true, []]] as [$accessall, $groups]) {
                $this->groups = $this->learners = $this->attempts = [];
                $this->build($groupmode);
                $this->teacher($accessall, $groups);
                $label = "mode $groupmode, accessall " . (int) $accessall . ', groups ' . implode('', $groups);

                // What the menu could ever show: "All participants" where it
                // exists, and each group the person may pick.
                $listable = [];
                $choices = array_merge([0], array_keys(groups_get_activity_allowed_groups($this->course_module())));
                foreach ($choices as $choice) {
                    $scope = report_scope::for_activity($this->course_module(), $this->context(), (int) $choice);
                    $listable = array_merge($listable, $this->visible($scope));
                }
                $listable = array_values(array_unique($listable));
                sort($listable);

                $openable = [];
                foreach ($this->attempts as $name => $attempt) {
                    try {
                        (new attempt_report())->require_attempt_access(
                            (int) $attempt->id,
                            (int) $this->elang->id,
                            $this->course_module(),
                            $this->context()
                        );
                        $openable[] = $name;
                    } catch (\moodle_exception $e) {
                        $this->assertSame('nopermissions', $e->errorcode, $label);
                    }
                }
                sort($openable);

                $this->assertSame($listable, $openable, $label);
            }
        }
    }

    /**
     * The detail and delete paths refuse the ungrouped teacher in separate
     * groups too, and still serve the teacher who shares a group.
     *
     * @return void
     */
    public function test_detail_and_delete_paths_follow_the_same_rule(): void {
        $this->build(SEPARATEGROUPS);
        $report = new attempt_report();

        $this->teacher(false, ['a']);
        $elangid = (int) $this->elang->id;
        $cm = $this->course_module();
        $granted = $report->require_attempt_access((int) $this->attempts['cleo']->id, $elangid, $cm, $this->context());
        $this->assertSame((int) $this->learners['cleo']->id, (int) $granted->userid);

        $this->teacher(false);
        $cm = $this->course_module();
        foreach (['anna', 'bert', 'cleo', 'dora'] as $name) {
            try {
                $report->require_attempt_access((int) $this->attempts[$name]->id, $elangid, $cm, $this->context());
                $this->fail("ungrouped teacher reached $name's attempt");
            } catch (\moodle_exception $e) {
                // A refusal must not name the learner.
                $this->assertStringNotContainsStringIgnoringCase($name, $e->getMessage());
            }
        }
    }
}
