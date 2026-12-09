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

namespace mod_elang\local\domain;

/**
 * Solution release and attempt limits (#39).
 *
 * Every combination that decides whether a learner gets the solution of the
 * exported version: policy (never, after a finished attempt, after the last
 * allowed attempt, always), the version the attempt was made at (A, older;
 * B, published and exported), whose attempt it is, its state, the attempt
 * limit and how many attempts were used, and the grade type. The decision
 * is format-independent — transcript.php asks elang_can_export_solution()
 * once, for the version it exports, before choosing PDF, TXT, DOCX or ODT
 * (the four formats are exercised over HTTP in solution_policy.feature).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\attempt_policy
 * @covers     ::elang_can_export_solution
 */
final class attempt_policy_test extends \advanced_testcase {
    /**
     * The matrix.
     *
     * Attempts are given as [owner, version, state]: owner 'me' or 'other',
     * version 'A' (earlier) or 'B' (published), state 'finished',
     * 'inprogress' or 'abandoned'.
     *
     * @return array
     */
    public static function cases(): array {
        $grades = ['ungraded' => 0, 'points' => 100, 'scale' => -1];
        $cases = [];
        foreach ($grades as $gradename => $grade) {
            $add = function (string $name, array $settings, array $attempts, bool $expected) use (&$cases, $gradename, $grade) {
                $cases["$gradename: $name"] = [$settings + ['grade' => $grade], $attempts, $expected];
            };
            $after = ['solutionavailability' => 'aftersubmission', 'solutionrelease' => 'finished'];
            $final = ['solutionavailability' => 'aftersubmission', 'solutionrelease' => 'final', 'attemptlimit' => 2];

            $add('never, own finished attempt at B', ['solutionavailability' => 'never'], [['me', 'B', 'finished']], false);
            $add('always, no attempt', ['solutionavailability' => 'always'], [], true);
            $add('after finished, no attempt', $after, [], false);
            $add('after finished, own attempt at B in progress', $after, [['me', 'B', 'inprogress']], false);
            $add('after finished, own attempt at B abandoned', $after, [['me', 'B', 'abandoned']], false);
            $add('after finished, own finished attempt at A only', $after, [['me', 'A', 'finished']], false);
            $add('after finished, another learner finished at B', $after, [['other', 'B', 'finished']], false);
            $add('after finished, own finished attempt at B', $after, [['me', 'B', 'finished']], true);
            $add(
                'after finished, own finished at A and new attempt at B in progress',
                $after,
                [['me', 'A', 'finished'], ['me', 'B', 'inprogress']],
                false
            );
            $add('after last, one of two attempts finished at B', $final, [['me', 'B', 'finished']], false);
            $add(
                'after last, both attempts used, last finished at B',
                $final,
                [['me', 'B', 'abandoned'], ['me', 'B', 'finished']],
                true
            );
            $add(
                'after last, both attempts used at A only',
                $final,
                [['me', 'A', 'finished'], ['me', 'A', 'finished']],
                false
            );
            $add(
                'after last, limit reached but the last attempt still in progress',
                $final,
                [['me', 'B', 'finished'], ['me', 'B', 'inprogress']],
                false
            );
            $add(
                'after last, another learner used all attempts',
                $final,
                [['other', 'B', 'finished'], ['other', 'B', 'finished']],
                false
            );
        }

        return $cases;
    }

    /**
     * One case of the matrix for a learner, and the same activity for staff.
     *
     * @dataProvider cases
     * @param array $settings Activity settings
     * @param array $attempts The attempts present
     * @param bool $expected Whether the learner gets the solution of version B
     * @return void
     */
    public function test_solution_release_matrix(array $settings, array $attempts, bool $expected): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id] + $settings);
        $context = \context_module::instance($elang->cmid);
        $me = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $other = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $teacher = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');

        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $versions = [
            'A' => $generator->create_version(['elangid' => $elang->id, 'status' => 'archived']),
            'B' => $generator->create_version(['elangid' => $elang->id, 'status' => 'published']),
        ];
        $DB->set_field('elang', 'currentversionid', $versions['B']->id, ['id' => $elang->id]);
        $numbers = [];
        foreach ($attempts as [$owner, $version, $state]) {
            $userid = $owner === 'me' ? (int) $me->id : (int) $other->id;
            $numbers[$userid] = ($numbers[$userid] ?? 0) + 1;
            $DB->insert_record('elang_attempt', (object) [
                'elangid' => $elang->id,
                'versionid' => $versions[$version]->id,
                'userid' => $userid,
                'attemptnumber' => $numbers[$userid],
                'state' => $state,
                'timestart' => time(),
                'timemodified' => time(),
            ]);
        }
        $record = $DB->get_record('elang', ['id' => $elang->id]);

        $this->setUser($me);
        $this->assertSame($expected, elang_can_export_solution($record, $context));
        $this->assertSame($expected, elang_can_export_solution($record, $context, null, (int) $versions['B']->id));
        // Never the solution of the earlier version for a learner, whatever
        // the attempts: only staff may export anything but the published one.
        $this->assertFalse(elang_can_export_solution($record, $context, null, (int) $versions['A']->id));

        // Staff hold mod/elang:exportsolution and are unaffected.
        $this->setUser($teacher);
        $this->assertTrue(elang_can_export_solution($record, $context));
        $this->assertTrue(elang_can_export_solution($record, $context, null, (int) $versions['A']->id));
    }

    /**
     * The limit is enforced when an attempt is started, resuming one is not
     * a new attempt, and after the solution was released under 'final' no
     * attempt can follow — so the grade (best finished attempt) cannot be
     * raised with the solution at hand.
     *
     * @return void
     */
    public function test_the_limit_is_enforced_on_start_and_closes_the_release(): void {
        global $DB;

        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', [
            'course' => $course->id,
            'grade' => 100,
            'attemptlimit' => 2,
            'solutionavailability' => 'aftersubmission',
            'solutionrelease' => 'final',
        ]);
        $context = \context_module::instance($elang->cmid);
        $me = $this->getDataGenerator()->create_and_enrol($course, 'student');
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $DB->set_field('elang', 'currentversionid', $version->id, ['id' => $elang->id]);
        $record = $DB->get_record('elang', ['id' => $elang->id]);
        $manager = new attempt_manager(new \mod_elang\local\grading\answer_evaluator(
            new \mod_elang\local\grading\script_handler_manager()
        ));
        $this->setUser($me);

        $first = $manager->start_attempt((int) $elang->id, (int) $me->id, (int) $version->id);
        $this->assertSame(
            (int) $first->id,
            (int) $manager->start_attempt((int) $elang->id, (int) $me->id, (int) $version->id)->id,
            'resuming the open attempt is not a new attempt'
        );
        $DB->set_field('elang_attempt', 'state', 'finished', ['id' => $first->id]);
        $this->assertFalse(elang_can_export_solution($record, $context), 'one attempt left');
        $this->assertTrue(attempt_policy::can_start($record, (int) $me->id));

        $second = $manager->start_attempt((int) $elang->id, (int) $me->id, (int) $version->id);
        $this->assertFalse(elang_can_export_solution($record, $context), 'the last attempt is still open');
        $DB->set_field('elang_attempt', 'state', 'finished', ['id' => $second->id]);
        $this->assertTrue(elang_can_export_solution($record, $context));
        $this->assertTrue(attempt_policy::attempts_exhausted($record, (int) $me->id));

        $before = $DB->count_records('elang_attempt', ['elangid' => $elang->id, 'userid' => $me->id]);
        try {
            $manager->start_attempt((int) $elang->id, (int) $me->id, (int) $version->id);
            $this->fail('a third attempt was started');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_attemptlimitreached', $e->errorcode);
        }
        $this->assertSame($before, $DB->count_records('elang_attempt', ['elangid' => $elang->id, 'userid' => $me->id]));
    }

    /**
     * The teacher warning: graded, and the solution reachable while further
     * attempts remain.
     *
     * @return void
     */
    public function test_grading_risk(): void {
        $risk = fn(array $settings) => attempt_policy::grading_at_risk((object) $settings);
        $graded = ['grade' => 100, 'attemptlimit' => 0, 'solutionrelease' => 'finished'];

        $this->assertFalse($risk(['solutionavailability' => 'never'] + $graded));
        $this->assertTrue($risk(['solutionavailability' => 'always'] + $graded));
        $this->assertTrue($risk(['solutionavailability' => 'always', 'grade' => -3] + $graded), 'a scale is graded too');
        $this->assertTrue($risk(['solutionavailability' => 'aftersubmission'] + $graded), 'best score, unlimited, solution');
        $this->assertTrue($risk(['solutionavailability' => 'aftersubmission', 'attemptlimit' => 3] + $graded));
        $this->assertFalse($risk(['solutionavailability' => 'aftersubmission', 'attemptlimit' => 1] + $graded));
        $this->assertFalse($risk(['solutionavailability' => 'aftersubmission', 'attemptlimit' => 3,
            'solutionrelease' => 'final'] + $graded));
        $this->assertFalse($risk(['solutionavailability' => 'always', 'grade' => 0] + $graded), 'practice');
    }
}
