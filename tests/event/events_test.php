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

namespace mod_elang\event;

/**
 * The plugin's log events record what the audit trail needs (#36, #37, #47 AK3).
 *
 * The two approvals of the version 1 exit are logged with the digest they
 * approved and refuse to be logged without it; the view event is a
 * participating read of the activity.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\event\v1_migration_approved
 * @covers     \mod_elang\event\v1_decommission_approved
 * @covers     \mod_elang\event\course_module_viewed
 */
final class events_test extends \advanced_testcase {
    /**
     * The migration sign-off names the activity, the approver and the
     * reviewed digest, maps like the activity on restore and maps nothing in
     * other.
     *
     * @return void
     */
    public function test_migration_approval_event(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $sink = $this->redirectEvents();

        v1_migration_approved::create([
            'context' => \context_module::instance($elang->cmid),
            'objectid' => $elang->id,
            'userid' => 2,
            'other' => ['digest' => str_repeat('a', 64), 'discrepancies' => 1],
        ])->trigger();

        $event = $sink->get_events()[0];
        $this->assertInstanceOf(v1_migration_approved::class, $event);
        $this->assertSame('u', $event->crud);
        $this->assertSame(\core\event\base::LEVEL_OTHER, $event->edulevel);
        $this->assertSame('elang', $event->objecttable);
        $this->assertSame(get_string('event_v1migrationapproved', 'mod_elang'), $event::get_name());
        $this->assertStringContainsString(str_repeat('a', 64), $event->get_description());
        $this->assertStringContainsString("'{$elang->id}'", $event->get_description());
        $this->assertSame('/mod/elang/admin_migrate_v1.php', $event->get_url()->out_as_local_url(false));
        $this->assertSame(['db' => 'elang', 'restore' => 'elang'], v1_migration_approved::get_objectid_mapping());
        $this->assertFalse(v1_migration_approved::get_other_mapping());

        $this->expectException(\coding_exception::class);
        v1_migration_approved::create([
            'context' => \context_module::instance($elang->cmid),
            'objectid' => $elang->id,
            'other' => ['digest' => 'x'],
        ]);
    }

    /**
     * The approval to retire the legacy data is a site-level delete event
     * carrying the approved digest; without digest and orphan count it is
     * refused.
     *
     * @return void
     */
    public function test_decommission_approval_event(): void {
        $this->resetAfterTest();
        $sink = $this->redirectEvents();

        v1_decommission_approved::create([
            'context' => \context_system::instance(),
            'userid' => 2,
            'other' => ['digest' => str_repeat('b', 64), 'orphanrows' => 0],
        ])->trigger();

        $event = $sink->get_events()[0];
        $this->assertSame('d', $event->crud);
        $this->assertSame(\core\event\base::LEVEL_OTHER, $event->edulevel);
        $this->assertSame(get_string('event_v1decommissionapproved', 'mod_elang'), $event::get_name());
        $this->assertStringContainsString(str_repeat('b', 64), $event->get_description());
        $this->assertSame('/mod/elang/admin_migrate_v1.php', $event->get_url()->out_as_local_url(false));
        $this->assertFalse(v1_decommission_approved::get_other_mapping());

        $this->expectException(\coding_exception::class);
        v1_decommission_approved::create(['context' => \context_system::instance(), 'other' => ['orphanrows' => 0]]);
    }

    /**
     * Viewing is a participating read of the elang record.
     *
     * @return void
     */
    public function test_view_event(): void {
        $this->resetAfterTest();
        $course = $this->getDataGenerator()->create_course();
        $elang = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);

        $event = course_module_viewed::create([
            'context' => \context_module::instance($elang->cmid),
            'objectid' => $elang->id,
        ]);

        $this->assertSame('r', $event->crud);
        $this->assertSame(\core\event\base::LEVEL_PARTICIPATING, $event->edulevel);
        $this->assertSame('elang', $event->objecttable);
        $this->assertStringContainsString('/mod/elang/view.php', $event->get_url()->out(false));
    }
}
