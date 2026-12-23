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
        $blockers = v1_decommission_blockers::all();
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

    /**
     * What a sign-off covers (#36 AK3): the V1 source and the version the
     * migration created. Publishing a later V2 version leaves it untouched;
     * a re-verification of the unchanged state keeps it.
     *
     * @return void
     */
    public function test_a_republished_v2_version_keeps_the_sign_off(): void {
        global $DB;

        $review = v1_signoff::record_verification(1);
        v1_signoff::approve(1, 2, $review->digest, count($review->discrepancies));
        $migrated = (int) $DB->get_field('elang', 'v1versionid', ['id' => 1]);
        $this->assertSame($migrated, (int) $DB->get_field('elang', 'currentversionid', ['id' => 1]));

        $versions = new version_manager();
        $draft = $versions->get_or_create_draft(1, (int) $this->admin->id);
        $versions->save_draft_content((int) $draft->id, [[
            'cuekey' => 'new', 'sortorder' => 1, 'starttime' => 0, 'endtime' => 1000,
            'transcript' => 'Entirely new content', 'transcriptformat' => FORMAT_PLAIN,
            'gaps' => [[
                'gapkey' => 'n1', 'sortorder' => 1, 'charstart' => 0, 'charlength' => 8, 'solution' => 'Entirely',
                'gradingalgorithm' => 'exact', 'maxlength' => 0, 'linkurl' => '', 'answers' => [], 'hints' => [],
            ]],
        ]]);
        $versions->publish((int) $draft->id, (int) $this->admin->id);
        $this->assertNotSame($migrated, (int) $DB->get_field('elang', 'currentversionid', ['id' => 1]));

        $this->assertSame($review->digest, v1_signoff::current_digest(1));
        $this->assertSame([], v1_decommission_blockers::stale_signoff_ids());
        $again = v1_signoff::record_verification(1);
        $this->assertSame($review->digest, $again->digest);
        $this->assertSame(v1_lifecycle::STATE_APPROVED, v1_lifecycle::state(1));
        $this->assertSame(2, v1_signoff::get_status(1)->approveduserid);
    }

    /**
     * Changes the sign-off does not cover.
     *
     * @return array
     */
    public static function uncovered_changes(): array {
        return [
            'V1 cue edited' => ['elang_cues'],
            'V1 learner row edited' => ['elang_users'],
            'V1 help row deleted' => ['elang_help'],
            'V1 check row added' => ['elang_check'],
            'V1 options edited' => ['options'],
            'migrated version edited' => ['elang_gap'],
        ];
    }

    /**
     * A changed source or migrated version needs a new, explicit sign-off:
     * the re-verification moves the activity back to review, the earlier
     * decision (approver, time, approved digest) stays recorded until a new
     * sign-off replaces it, and only that new sign-off covers the change.
     *
     * @dataProvider uncovered_changes
     * @param string $what What changes
     * @return void
     */
    public function test_a_changed_source_needs_a_new_sign_off(string $what): void {
        global $DB;

        $review = v1_signoff::record_verification(1);
        v1_signoff::approve(1, 2, $review->digest, count($review->discrepancies));
        $decision = $DB->get_record('elang', ['id' => 1], 'v1approveddigest, migrationapproveduserid, migrationapprovedtime');
        $migrated = (int) $DB->get_field('elang', 'v1versionid', ['id' => 1]);
        switch ($what) {
            case 'elang_cues':
                $DB->set_field('elang_cues', 'title', 'edited after the sign-off', ['id' => 10]);
                break;
            case 'elang_users':
                $DB->set_field_select('elang_users', 'json', '{"edited":1}', 'id_elang = 1');
                break;
            case 'elang_help':
                // MySQL refuses a subquery on the table a DELETE changes: read first.
                $DB->delete_records('elang_help', ['id' => $DB->get_field_sql('SELECT MIN(id) FROM {elang_help}')]);
                break;
            case 'elang_check':
                v1_legacy_schema::insert_row('elang_check', (object) ['id' => 9999, 'id_elang' => 1, 'cue' => 1, 'guess' => 0,
                    'info' => 'added', 'user' => 'x']);
                break;
            case 'options':
                $DB->set_field('elang', 'options', '{"edited":1}', ['id' => 1]);
                break;
            case 'elang_gap':
                $DB->set_field_select(
                    'elang_gap',
                    'solution',
                    'edited',
                    'cueid IN (SELECT id FROM {elang_cue} WHERE versionid = ?)',
                    [$migrated]
                );
                break;
        }
        $this->assertNotSame($review->digest, v1_signoff::current_digest(1));
        $this->assertSame([1], v1_decommission_blockers::stale_signoff_ids());

        $again = v1_signoff::record_verification(1);
        $this->assertSame(v1_lifecycle::STATE_VERIFIED, v1_lifecycle::state(1));
        $this->assertEquals($decision, $DB->get_record(
            'elang',
            ['id' => 1],
            'v1approveddigest, migrationapproveduserid, migrationapprovedtime'
        ), 'the earlier decision stays recorded');
        $this->assertSame([1], v1_signoff::pending_approval_ids());
        $this->assert_refused('error_v1stalereview', fn() => v1_signoff::approve(1, 3, $review->digest, 99));

        v1_signoff::approve(1, 3, $again->digest, count($again->discrepancies));
        $this->assertSame(3, v1_signoff::get_status(1)->approveduserid);
        $this->assertSame($again->digest, $DB->get_field('elang', 'v1approveddigest', ['id' => 1]));
        $this->assertSame([], v1_decommission_blockers::stale_signoff_ids());
    }
}
