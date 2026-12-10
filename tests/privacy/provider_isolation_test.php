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
use core_privacy\local\request\writer;

/**
 * Privacy requests stay inside the requested activity (#49 AK4, mutants of the privacy provider).
 *
 * One person is learner, author and migration sign-off user in two
 * activities at once. Export of activity A must contain A's data only, with
 * every attempt's own responses and exact types; erasure in A must remove or
 * anonymise A's data and leave B untouched. Written from the mutants Infection
 * left alive: dropping the activity condition of a query or of an
 * anonymisation, or an anonymisation itself, was not noticed before.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\privacy\provider
 */
final class provider_isolation_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass the person */
    private $user;
    /** @var array activity A: elang, context, attempt ids */
    private $a;
    /** @var array activity B */
    private $b;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $this->user = $this->getDataGenerator()->create_and_enrol($course, 'editingteacher');
        $this->a = $this->activity($course, 2, 1700000001);
        $this->b = $this->activity($course, 1, 1700000002);
    }

    /**
     * One activity where the user made attempts with responses, authored a version and signed off the migration.
     *
     * @param \stdClass $course
     * @param int $attempts how many finished attempts, each with two responses
     * @param int $approvedtime sign-off time
     * @return array
     */
    private function activity(\stdClass $course, int $attempts, int $approvedtime): array {
        global $DB;
        $elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')->create_instance(['course' => $course->id]);
        $context = \context_module::instance(get_coursemodule_from_instance('elang', $elang->id)->id);
        $versionid = (int) $DB->insert_record('elang_version', (object) ['elangid' => $elang->id, 'versionnumber' => 3,
            'status' => 'published', 'revision' => 1, 'usermodified' => $this->user->id, 'timecreated' => 1600000000,
            'timemodified' => 1600000000]);
        $DB->update_record('elang', (object) ['id' => $elang->id, 'migrationapproveduserid' => $this->user->id,
            'migrationapprovedtime' => $approvedtime]);
        $ids = [];
        for ($n = 1; $n <= $attempts; $n++) {
            $id = (int) $DB->insert_record('elang_attempt', (object) ['elangid' => $elang->id, 'versionid' => $versionid,
                'userid' => $this->user->id, 'attemptnumber' => $n, 'state' => 'finished', 'totalgaps' => 4,
                'answeredgaps' => 3, 'exactgaps' => 2, 'correctgaps' => 3, 'hintedgaps' => 1, 'score' => 0.75,
                'timestart' => 1650000000, 'timefinish' => 1650000100, 'timemodified' => 1650000100]);
            foreach (['eins' . $n, 'zwei' . $n] as $gap => $text) {
                $DB->insert_record('elang_response', (object) ['attemptid' => $id, 'gapid' => $gap + 1,
                    'responsetext' => $text, 'resultstate' => 'exact', 'accepted' => 1, 'tries' => 2, 'hintlevel' => 1,
                    'score' => 0.5, 'timecreated' => 1650000050, 'timemodified' => 1650000060]);
            }
            $ids[] = $id;
        }
        return ['elang' => $elang, 'context' => $context, 'attempts' => $ids, 'versionid' => $versionid];
    }

    /**
     * Export of A holds A's attempts, each with its own responses, A's version and A's sign-off — with exact types.
     *
     * @return void
     */
    public function test_export_holds_this_activity_only_with_exact_types(): void {
        writer::reset();
        provider::export_user_data(new approved_contextlist($this->user, 'mod_elang', [$this->a['context']->id]));
        $data = writer::with_context($this->a['context'])->get_data([get_string('pluginname', 'mod_elang')]);

        $this->assertCount(2, $data->attempts, 'only the two attempts at A, not the one at B');
        $texts = [];
        foreach ($data->attempts as $attempt) {
            $this->assertCount(2, $attempt->responses, 'every attempt keeps its own responses');
            foreach ($attempt->responses as $response) {
                $texts[] = $response->responsetext;
                $this->assertSame(true, $response->accepted);
                $this->assertSame(2, $response->tries);
                $this->assertSame(1, $response->hintlevel);
                $this->assertSame(0.5, $response->score);
                $this->assertSame('exact', $response->resultstate);
            }
            $this->assertSame($this->a['versionid'], $attempt->versionid);
            $this->assertSame(4, $attempt->totalgaps);
            $this->assertSame(3, $attempt->answeredgaps);
            $this->assertSame(2, $attempt->exactgaps);
            $this->assertSame(3, $attempt->correctgaps);
            $this->assertSame(1, $attempt->hintedgaps);
            $this->assertSame(0.75, $attempt->score);
            $this->assertSame('finished', $attempt->state);
            $this->assertNotNull($attempt->timefinish);
        }
        sort($texts);
        $this->assertSame(['eins1', 'eins2', 'zwei1', 'zwei2'], $texts);
        $this->assertCount(1, $data->authoredversions, 'only the version authored at A');
        $this->assertSame(3, $data->authoredversions[0]->versionnumber);
        $this->assertSame('published', $data->authoredversions[0]->status);
        $this->assertSame(\core_privacy\local\request\transform::datetime(1700000001), $data->migrationapprovedtime);
        $this->assertFalse(writer::with_context($this->b['context'])->has_any_data());
    }

    /**
     * A sign-off alone, without attempts or versions, is still exported.
     *
     * @return void
     */
    public function test_a_signoff_alone_is_exported(): void {
        global $DB;
        $DB->delete_records('elang_response');
        $DB->delete_records('elang_attempt');
        $DB->set_field('elang_version', 'usermodified', 0);
        writer::reset();
        provider::export_user_data(new approved_contextlist($this->user, 'mod_elang', [$this->a['context']->id]));
        $data = writer::with_context($this->a['context'])->get_data([get_string('pluginname', 'mod_elang')]);
        $this->assertSame([], $data->attempts);
        $this->assertObjectNotHasProperty('authoredversions', $data);
        $this->assertSame(\core_privacy\local\request\transform::datetime(1700000001), $data->migrationapprovedtime);
    }

    /**
     * Erasure for the user in A deletes A's attempts and detaches A's authorship; B keeps everything.
     *
     * @return void
     */
    public function test_erasure_for_the_user_stays_in_the_activity(): void {
        provider::delete_data_for_user(new approved_contextlist($this->user, 'mod_elang', [$this->a['context']->id]));
        $this->assert_erased($this->a);
        $this->assert_untouched($this->b);
    }

    /**
     * Erasure for listed users in A: the same, set-based.
     *
     * @return void
     */
    public function test_erasure_for_listed_users_stays_in_the_activity(): void {
        provider::delete_data_for_users(new approved_userlist($this->a['context'], 'mod_elang', [$this->user->id]));
        $this->assert_erased($this->a);
        $this->assert_untouched($this->b);
    }

    /**
     * Erasure of everybody in A: the same.
     *
     * @return void
     */
    public function test_erasure_of_all_users_stays_in_the_activity(): void {
        provider::delete_data_for_all_users_in_context($this->a['context']);
        $this->assert_erased($this->a);
        $this->assert_untouched($this->b);
    }

    /**
     * A's attempts, responses and identifying references are gone; content and sign-off time stay.
     *
     * @param array $activity
     * @return void
     */
    private function assert_erased(array $activity): void {
        global $DB;
        $this->assertSame(0, $DB->count_records('elang_attempt', ['elangid' => $activity['elang']->id]));
        [$in, $params] = $DB->get_in_or_equal($activity['attempts']);
        $this->assertSame(0, $DB->count_records_select('elang_response', "attemptid $in", $params));
        $this->assertSame(0, (int) $DB->get_field('elang_version', 'usermodified', ['id' => $activity['versionid']]));
        $this->assertSame(0, (int) $DB->get_field('elang', 'migrationapproveduserid', ['id' => $activity['elang']->id]));
        $this->assertTrue($DB->record_exists('elang_version', ['id' => $activity['versionid']]), 'content is kept');
    }

    /**
     * B is exactly as before.
     *
     * @param array $activity
     * @return void
     */
    private function assert_untouched(array $activity): void {
        global $DB;
        $this->assertSame(count($activity['attempts']), $DB->count_records('elang_attempt', ['elangid' => $activity['elang']->id]));
        [$in, $params] = $DB->get_in_or_equal($activity['attempts']);
        $this->assertSame(2 * count($activity['attempts']), $DB->count_records_select('elang_response', "attemptid $in", $params));
        $this->assertSame(
            (int) $this->user->id,
            (int) $DB->get_field('elang_version', 'usermodified', ['id' => $activity['versionid']])
        );
        $this->assertSame(
            (int) $this->user->id,
            (int) $DB->get_field('elang', 'migrationapproveduserid', ['id' => $activity['elang']->id])
        );
    }
}
