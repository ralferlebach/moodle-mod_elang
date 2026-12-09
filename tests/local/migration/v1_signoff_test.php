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

namespace mod_elang\local\migration;

use mod_elang\fixtures\v1_legacy_schema;
use mod_elang\local\domain\version_manager;

/**
 * Provenance, states and the digest-bound sign-off of V1 migrations (#36).
 *
 * The V1 sample activity is id 1; native V2 activities come from the
 * generator. Every state set — the approval list, its count, the status of
 * one activity, the migration pending set and the decommission blockers —
 * is compared, because they must never disagree.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\migration\v1_signoff
 * @covers     \mod_elang\local\migration\v1_lifecycle
 */
final class v1_signoff_test extends \advanced_testcase {
    /** @var \stdClass A native V2 activity with a published version. */
    private $published;

    /** @var \stdClass A native V2 activity without one. */
    private $unpublished;

    /** @var \stdClass The admin user, who signs off. */
    private $admin;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/v1_legacy_schema.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        global $DB;

        parent::setUp();
        $this->resetAfterTest();
        // Sign-off and retirement run real transactions, locks and DDL; the
        // reset must not depend on rolling back an enclosing transaction.
        $this->preventResetByRollback();
        $this->admin = get_admin();

        v1_legacy_schema::create_tables();
        v1_legacy_schema::insert_sample_activity();
        (new v1_migrator())->migrate_activity(1);

        $course = $this->getDataGenerator()->create_course();
        $this->published = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $this->unpublished = $this->getDataGenerator()->create_module('elang', ['course' => $course->id]);
        $versions = new version_manager();
        $draft = $versions->get_or_create_draft((int) $this->published->id, (int) $this->admin->id);
        $versions->save_draft_content((int) $draft->id, [[
            'cuekey' => 'c1', 'sortorder' => 1, 'starttime' => 0, 'endtime' => 1000,
            'transcript' => 'Le chat dort', 'transcriptformat' => FORMAT_PLAIN,
            'gaps' => [[
                'gapkey' => 'g1', 'sortorder' => 1, 'charstart' => 3, 'charlength' => 4, 'solution' => 'chat',
                'gradingalgorithm' => 'exact', 'maxlength' => 0, 'linkurl' => '', 'answers' => [], 'hints' => [],
            ]],
        ]]);
        $versions->publish((int) $draft->id, (int) $this->admin->id);
        $this->assertNotEmpty($DB->get_field('elang', 'currentversionid', ['id' => $this->published->id]));
    }

    protected function tearDown(): void {
        v1_legacy_schema::drop_tables();
        parent::tearDown();
    }

    /**
     * The id sets every reader derives from the states.
     *
     * @return array
     */
    private function sets(): array {
        $blockers = v1_decommissioner::blockers();
        return [
            'awaiting' => v1_signoff::pending_approval_ids(),
            'awaitingcount' => v1_signoff::count_pending_approval(),
            'pending' => v1_detector::pending_activity_ids(),
            'pendingcount' => v1_detector::count_pending_activities(),
            'blocked' => $blockers !== [],
        ];
    }

    /**
     * Assert that a call is refused with a given error and changes nothing.
     *
     * @param string $errorcode Expected error
     * @param callable $call The call
     * @return void
     */
    private function assert_refused(string $errorcode, callable $call): void {
        global $DB;

        $fields = 'id, v1state, v1digest, v1approveddigest, migrationapproveduserid';
        $before = $DB->get_records('elang', null, 'id', $fields);
        try {
            $call();
            $this->fail("expected $errorcode");
        } catch (\moodle_exception $e) {
            $this->assertSame($errorcode, $e->errorcode);
        }
        $this->assertEquals($before, $DB->get_records('elang', null, 'id', $fields));
    }

    /**
     * Native V2 activities, published or not, have no V1 state and are never
     * listed, verified or approved — whatever their currentversionid says.
     *
     * @return void
     */
    public function test_native_v2_activities_are_never_listed_or_approvable(): void {
        foreach ([$this->published, $this->unpublished] as $activity) {
            $status = v1_signoff::get_status((int) $activity->id);
            $this->assertNull($status->state);
            $this->assertFalse($status->migrated);
            $this->assertFalse($status->approved);
            $this->assertNotContains((int) $activity->id, v1_signoff::pending_approval_ids());
            $this->assert_refused('error_v1notmigrated', fn() => v1_signoff::record_verification((int) $activity->id));
            $this->assert_refused('error_v1notmigrated', fn() => v1_signoff::approve((int) $activity->id, 2, str_repeat('a', 64)));
        }
        $this->assertSame(
            ['awaiting' => [1], 'awaitingcount' => 1, 'pending' => [], 'pendingcount' => 0, 'blocked' => true],
            $this->sets()
        );
    }

    /**
     * Pending, migrated, verified and approved move through the sets
     * consistently, and a sign-off records the reviewed digest.
     *
     * @return void
     */
    public function test_states_and_sets_agree_through_the_lifecycle(): void {
        global $DB;

        $this->assertSame(v1_lifecycle::STATE_MIGRATED, v1_lifecycle::state(1));
        $this->assert_refused('error_v1stalereview', fn() => v1_signoff::approve(1, 2, str_repeat('a', 64)));

        $review = v1_signoff::record_verification(1);
        $this->assertSame([], $review->discrepancies, 'the sample migrates cleanly');
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, v1_lifecycle::state(1));
        $this->assertSame(
            ['awaiting' => [1], 'awaitingcount' => 1, 'pending' => [], 'pendingcount' => 0, 'blocked' => true],
            $this->sets()
        );

        $sink = $this->redirectEvents();
        v1_signoff::approve(1, (int) $this->admin->id, $review->digest);
        $events = $sink->get_events();

        $status = v1_signoff::get_status(1);
        $this->assertSame(v1_lifecycle::STATE_APPROVED, $status->state);
        $this->assertTrue($status->approved);
        $this->assertSame((int) $this->admin->id, $status->approveduserid);
        $this->assertSame($review->digest, $DB->get_field('elang', 'v1approveddigest', ['id' => 1]));
        $this->assertSame(
            ['awaiting' => [], 'awaitingcount' => 0, 'pending' => [], 'pendingcount' => 0, 'blocked' => false],
            $this->sets()
        );
        $this->assertCount(1, $events);
        $this->assertInstanceOf(\mod_elang\event\v1_migration_approved::class, $events[0]);
        $this->assertSame($review->digest, $events[0]->other['digest']);

        // A second approval is refused, not repeated.
        $this->assert_refused('error_v1alreadyapproved', fn() => v1_signoff::approve(1, 2, $review->digest));
    }

    /**
     * A pending V1 activity is in the migration set only.
     *
     * @return void
     */
    public function test_a_pending_activity_is_neither_listed_nor_approvable(): void {
        global $DB;

        $DB->update_record('elang', (object) ['id' => 1, 'v1state' => v1_lifecycle::STATE_PENDING]);
        $this->assertSame(
            ['awaiting' => [], 'awaitingcount' => 0, 'pending' => [1], 'pendingcount' => 1, 'blocked' => true],
            $this->sets()
        );
        $this->assert_refused('error_v1notmigrated', fn() => v1_signoff::record_verification(1));
        $this->assert_refused('error_v1notmigrated', fn() => v1_signoff::approve(1, 2, str_repeat('a', 64)));
    }

    /**
     * Findings block a plain sign-off; accepting them is an explicit
     * exception, and their number is recorded.
     *
     * @return void
     */
    public function test_findings_need_an_explicit_exception(): void {
        global $DB;

        $DB->set_field('elang_gap', 'solution', 'tampered', ['gapkey' => 'v1-gap-11-1']);
        $review = v1_signoff::record_verification(1);
        $this->assertNotEmpty($review->discrepancies);

        $this->assert_refused('error_v1findingsnotaccepted', fn() => v1_signoff::approve(1, 2, $review->digest));
        $fewer = count($review->discrepancies) - 1;
        $this->assert_refused('error_v1findingsnotaccepted', fn() => v1_signoff::approve(1, 2, $review->digest, $fewer));
        v1_signoff::approve(1, 2, $review->digest, count($review->discrepancies));
        $this->assertTrue(v1_signoff::is_approved(1));
        $this->assertSame(count($review->discrepancies), (int) $DB->get_field('elang', 'v1discrepancies', ['id' => 1]));
    }

    /**
     * A sign-off refers to what was reviewed: a changed source, a changed
     * migrated version or a different digest makes it stale.
     *
     * @return void
     */
    public function test_a_stale_or_foreign_digest_is_refused(): void {
        global $DB;

        $review = v1_signoff::record_verification(1);
        $this->assert_refused('error_v1stalereview', fn() => v1_signoff::approve(1, 2, str_repeat('0', 64)));
        $this->assert_refused('error_v1stalereview', fn() => v1_signoff::approve(1, 2, ''));

        // The V1 source changes after the review.
        $DB->set_field('elang_cues', 'title', 'edited after review', ['id' => 10]);
        $this->assert_refused('error_v1stalereview', fn() => v1_signoff::approve(1, 2, $review->digest));

        // Reviewing again yields a new digest that is accepted.
        $again = v1_signoff::record_verification(1);
        $this->assertNotSame($review->digest, $again->digest);
        v1_signoff::approve(1, 2, $again->digest, count($again->discrepancies));
        $this->assertTrue(v1_signoff::is_approved(1));
    }

    /**
     * A failure after the write and before the commit keeps nothing: no
     * state, no approver, no digest.
     *
     * @return void
     */
    public function test_a_failure_during_sign_off_is_rolled_back(): void {
        global $DB;

        $review = v1_signoff::record_verification(1);
        $before = $DB->get_record('elang', ['id' => 1]);
        try {
            v1_signoff::approve(1, 2, $review->digest, 0, function () {
                throw new \coding_exception('injected failure before commit');
            });
            $this->fail('the injected failure was swallowed');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('injected failure before commit', $e->getMessage());
        }
        $this->assertEquals($before, $DB->get_record('elang', ['id' => 1]));
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, v1_lifecycle::state(1));
    }
}
