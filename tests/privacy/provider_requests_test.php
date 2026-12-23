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

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\writer;

/**
 * Privacy requests that span several contexts at once (#49 AK4).
 *
 * A real request lists the system context (the version 1 retirement
 * approval) next to activity contexts, activities without data for the
 * user, and activities whose course module is already gone. Each context
 * must be handled on its own: one that is skipped must not end the request
 * for the ones after it. Erasure must be committed, and user ids arrive as
 * the database delivers them (strings).
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\privacy\provider
 */
final class provider_requests_test extends \core_privacy\tests\provider_testcase {
    /** @var \stdClass The person */
    private $user;
    /** @var \stdClass The course */
    private $course;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->preventResetByRollback();
        $this->course = $this->getDataGenerator()->create_course();
        $this->user = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
    }

    /**
     * An activity, optionally with one finished attempt of the person.
     *
     * @param bool $withattempt Whether the person attempted it
     * @return \context_module
     */
    private function activity(bool $withattempt): \context_module {
        global $DB;
        $elang = $this->getDataGenerator()->get_plugin_generator('mod_elang')->create_instance(['course' => $this->course->id]);
        if ($withattempt) {
            $DB->insert_record('elang_attempt', (object) ['elangid' => $elang->id, 'versionid' => 0,
                'userid' => $this->user->id, 'attemptnumber' => 7, 'state' => 'finished', 'totalgaps' => 1,
                'answeredgaps' => 1, 'exactgaps' => 1, 'correctgaps' => 1, 'hintedgaps' => 0, 'score' => 1,
                'timestart' => 1650000000, 'timefinish' => 1650000100, 'timemodified' => 1650000100]);
        }
        return \context_module::instance(get_coursemodule_from_instance('elang', $elang->id)->id);
    }

    /**
     * Record the version 1 retirement approval as given by the person.
     *
     * @return void
     */
    private function approve(): void {
        set_config(\mod_elang\local\migration\v1_decommissioner::APPROVAL_CONFIG, json_encode((object) [
            'userid' => (int) $this->user->id,
            'time' => 1765000000,
            'manifest' => (object) ['activities' => 'x'],
            'digest' => hash('sha256', 'manifest'),
            'orphanrows' => 0,
        ]), 'mod_elang');
    }

    /**
     * The approver recorded now.
     *
     * @return int
     */
    private static function approver(): int {
        return (int) \mod_elang\local\migration\v1_decommissioner::approval()->userid;
    }

    /**
     * Attempts of the person in an activity context.
     *
     * @param \context_module $context The activity
     * @return int
     */
    private function attempts(\context_module $context): int {
        global $DB;
        $elangid = (int) get_coursemodule_from_id('elang', $context->instanceid)->instance;
        return $DB->count_records('elang_attempt', ['elangid' => $elangid, 'userid' => $this->user->id]);
    }

    /**
     * The metadata names the video providers as an external location and the
     * version 1 tables.
     *
     * @return void
     */
    public function test_metadata_names_video_providers_and_version1_tables(): void {
        $items = [];
        foreach (provider::get_metadata(new collection('mod_elang'))->get_collection() as $item) {
            $items[$item->get_name()] = $item;
        }
        $this->assertArrayHasKey('videoprovider', $items);
        $this->assertInstanceOf(\core_privacy\local\metadata\types\external_location::class, $items['videoprovider']);
        $this->assertSame(['ipaddress', 'useragent'], array_keys($items['videoprovider']->get_privacy_fields()));
        $this->assertArrayHasKey('elang_users', $items);
    }

    /**
     * Export: the system context first, then an activity without data for
     * the person, then the activity with the person's attempt — all handled.
     *
     * @return void
     */
    public function test_export_handles_every_listed_context(): void {
        $this->approve();
        $empty = $this->activity(false);
        $full = $this->activity(true);
        $system = \context_system::instance();
        writer::reset();
        provider::export_user_data(new approved_contextlist($this->user, 'mod_elang', [$system->id, $empty->id, $full->id]));

        $name = [get_string('pluginname', 'mod_elang')];
        $this->assertNotEmpty(writer::with_context($system)->get_data($name)->v1decommissionapprovaltime);
        $this->assertFalse(writer::with_context($empty)->has_any_data());
        $data = writer::with_context($full)->get_data($name);
        $this->assertCount(1, $data->attempts);
        $this->assertSame(7, $data->attempts[0]->attemptnumber);
    }

    /**
     * Erasure for one user: the system context, an activity whose course
     * module is gone, and an activity with data — the last is still erased,
     * the approval detached, and the erasure committed.
     *
     * @return void
     */
    public function test_erasure_for_the_user_handles_every_listed_context(): void {
        global $DB;
        $this->approve();
        $gone = $this->activity(true);
        $full = $this->activity(true);
        $DB->delete_records('course_modules', ['id' => $gone->instanceid]);
        $system = \context_system::instance();

        provider::delete_data_for_user(new approved_contextlist($this->user, 'mod_elang', [$system->id, $gone->id, $full->id]));

        $this->assertFalse($DB->is_transaction_started(), 'the erasure is committed');
        $this->assertSame(0, self::approver());
        $this->assertSame(0, $this->attempts($full));
    }

    /**
     * Erasure of the system context for everybody detaches the approver;
     * erasure of an activity for everybody is committed.
     *
     * @return void
     */
    public function test_erasure_for_all_users(): void {
        global $DB;
        $this->approve();
        $full = $this->activity(true);

        provider::delete_data_for_all_users_in_context(\context_system::instance());
        $this->assertSame(0, self::approver());
        $this->assertSame(1, $this->attempts($full), 'the system context holds no activity data');

        provider::delete_data_for_all_users_in_context($full);
        $this->assertFalse($DB->is_transaction_started(), 'the erasure is committed');
        $this->assertSame(0, $this->attempts($full));
    }

    /**
     * Erasure for listed users in the system context, with the user ids as
     * strings as a userlist read from the database holds them, detaches the
     * approver; in an activity it is committed.
     *
     * @return void
     */
    public function test_erasure_for_listed_users_takes_ids_as_strings(): void {
        global $DB;
        $this->approve();
        $full = $this->activity(true);

        provider::delete_data_for_users(new approved_userlist(
            \context_system::instance(),
            'mod_elang',
            [(string) $this->user->id]
        ));
        $this->assertSame(0, self::approver());

        provider::delete_data_for_users(new approved_userlist($full, 'mod_elang', [(string) $this->user->id]));
        $this->assertFalse($DB->is_transaction_started(), 'the erasure is committed');
        $this->assertSame(0, $this->attempts($full));
    }

    /**
     * A context of another level lists nobody from an activity, even when its
     * instance id equals the activity's course module id (ids of different
     * tables do coincide on real sites).
     *
     * @return void
     */
    public function test_other_context_levels_list_no_activity_users(): void {
        global $DB;
        $activity = $this->activity(true);
        $cmid = (int) $activity->instanceid;
        $this->assertFalse($DB->record_exists('user', ['id' => $cmid]), 'test precondition: the id is free');
        $DB->insert_record_raw('user', (object) ['id' => $cmid, 'username' => 'sameid', 'auth' => 'manual',
            'confirmed' => 1, 'mnethostid' => $DB->get_field('mnet_host', 'id', [], IGNORE_MULTIPLE)], false, false, true);
        $usercontext = \context_user::instance($cmid);

        $userlist = new \core_privacy\local\request\userlist($usercontext, 'mod_elang');
        provider::get_users_in_context($userlist);
        $this->assertSame([], $userlist->get_userids());

        $userlist = new \core_privacy\local\request\userlist($activity, 'mod_elang');
        provider::get_users_in_context($userlist);
        $this->assertSame([(int) $this->user->id], array_map('intval', $userlist->get_userids()));
    }
}
