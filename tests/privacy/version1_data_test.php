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
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_elang\fixtures\v1_legacy_schema;

/**
 * Version 1 personal data on sites with none or part of it (#47 AK3).
 *
 * The metadata always declares the version 1 tables and the approval; on a
 * site without them nothing is found, exported or deleted and nothing fails;
 * with only one of the two tables left, erasure removes what is there; the
 * approval is only exported for and detached from its own administrator,
 * and only in the system context.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\privacy\version1_data
 */
final class version1_data_test extends \core_privacy\tests\provider_testcase {
    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    /**
     * The declaration names both tables and the approval.
     *
     * @return void
     */
    public function test_metadata(): void {
        $collection = new collection('mod_elang');
        version1_data::add_metadata($collection);
        $names = array_map(fn($item) => $item->get_name(), $collection->get_collection());
        $this->assertSame(['elang_users', 'elang_check', 'config_plugins'], $names);
    }

    /**
     * Without version 1 tables: nothing found, exported or deleted, no error;
     * the approval of another administrator is neither exported nor touched.
     *
     * @return void
     */
    public function test_a_site_without_version1_data(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $context = \context_module::instance($elang->cmid);
        $user = $this->getDataGenerator()->create_user();
        $approval = (object) ['userid' => 2, 'time' => 1765000000, 'manifest' => (object) [], 'digest' => 'd', 'orphanrows' => 0];
        set_config(\mod_elang\local\migration\v1_decommissioner::APPROVAL_CONFIG, json_encode($approval), 'mod_elang');

        $userlist = new userlist($context, 'mod_elang');
        version1_data::add_users($userlist);
        $this->assertSame([], $userlist->get_userids());
        $userlist = new userlist(\context_course::instance($course->id), 'mod_elang');
        version1_data::add_users($userlist);
        $this->assertSame([], $userlist->get_userids());
        $this->assertSame([], version1_data::progress((int) $elang->id, (int) $user->id));

        version1_data::export_approval(\context_system::instance(), (int) $user->id);
        version1_data::export_approval($context, 2);
        $this->assertFalse(writer::with_context(\context_system::instance())->has_any_data());

        version1_data::delete((int) $elang->id, []);
        version1_data::delete((int) $elang->id, null);
        version1_data::anonymise_approval($context, null);
        version1_data::anonymise_approval(\context_system::instance(), [(int) $user->id]);
        $this->assertSame(2, (int) \mod_elang\local\migration\v1_decommissioner::approval()->userid);
    }

    /**
     * With only one of the two tables left, erasure removes what is there.
     *
     * @return void
     */
    public function test_erasure_with_one_table_left(): void {
        global $DB;
        $this->resetAfterTest();
        $this->preventResetByRollback();
        v1_legacy_schema::create_tables();
        try {
            v1_legacy_schema::insert_row('elang_users', (object) ['id' => 1, 'id_elang' => 9, 'id_cue' => 1, 'id_user' => 5,
                'json' => '{}']);
            v1_legacy_schema::insert_row('elang_check', (object) ['id' => 1, 'id_elang' => 9, 'cue' => 1, 'guess' => 0,
                'info' => 'x', 'user' => 'x']);
            $dbman = $DB->get_manager();

            $dbman->drop_table(new \xmldb_table('elang_check'));
            version1_data::delete(9, null);
            $this->assertFalse($DB->record_exists('elang_users', ['id_elang' => 9]));

            v1_legacy_schema::create_tables();
            $dbman->drop_table(new \xmldb_table('elang_users'));
            v1_legacy_schema::insert_row('elang_check', (object) ['id' => 2, 'id_elang' => 9, 'cue' => 1, 'guess' => 0,
                'info' => 'y', 'user' => 'y']);
            version1_data::delete(9, [5]);
            $this->assertTrue($DB->record_exists('elang_check', ['id' => 2]), 'checks carry no user and stay for one learner');
        } finally {
            v1_legacy_schema::drop_tables();
        }
    }
}
