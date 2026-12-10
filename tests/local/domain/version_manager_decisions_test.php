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
 * Refusals and edge decisions of the version manager (#49 AK2, critical module).
 *
 * The revision checks, the draft-only rule, the guard that keeps an attempt on
 * its own activity's versions, the current-version protection of discard and
 * the activity lock each decide between "go on" and "refuse". These tests
 * take the refusing side of each, which the functional tests leave out, and
 * check that a refusal changes nothing.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_manager
 */
final class version_manager_decisions_test extends \advanced_testcase {
    /** @var version_manager */
    private $manager;
    /** @var \stdClass */
    private $elang;
    /** @var \mod_elang_generator */
    private $generator;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Refusals roll back delegated transactions; that must not dispose the test's own.
        $this->preventResetByRollback();
        $this->manager = new version_manager();
        $course = $this->getDataGenerator()->create_course();
        $this->generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $this->elang = $this->generator->create_instance(['course' => $course->id]);
    }

    /**
     * get_draft(): null without a draft, the newest draft when there are several.
     *
     * @return void
     */
    public function test_get_draft_returns_null_or_the_newest_draft(): void {
        $this->assertNull($this->manager->get_draft($this->elang->id));
        $first = $this->manager->create_draft($this->elang->id, 2);
        $second = $this->manager->create_draft($this->elang->id, 2);
        $this->assertSame((int) $second->id, (int) $this->manager->get_draft($this->elang->id)->id);
        $this->assertNotSame((int) $first->id, (int) $second->id);
    }

    /**
     * An attempt is only allowed to read a published version of its own activity.
     *
     * @return void
     */
    public function test_attempt_version_is_own_refuses_foreign_and_draft_versions(): void {
        $draft = $this->manager->create_draft($this->elang->id, 2);
        $this->manager->save_draft_cues($draft->id, [$this->cue('a', 'Le chat dort')]);
        $published = $this->manager->publish($draft->id, 2);
        $own = (object) ['id' => 1, 'elangid' => $this->elang->id, 'versionid' => $published->id];
        $this->assertTrue(version_manager::attempt_version_is_own($own));
        $this->assertDebuggingNotCalled();

        $other = $this->generator->create_instance(['course' => $this->elang->course]);
        $foreign = (object) ['id' => 2, 'elangid' => $other->id, 'versionid' => $published->id];
        $this->assertFalse(version_manager::attempt_version_is_own($foreign));
        $this->assertDebuggingCalled();

        $newdraft = $this->manager->create_draft($this->elang->id, 2);
        $ondraft = (object) ['id' => 3, 'elangid' => $this->elang->id, 'versionid' => $newdraft->id];
        $this->assertFalse(version_manager::attempt_version_is_own($ondraft), 'a draft is never readable by an attempt');
        $this->assertDebuggingCalled();
    }

    /**
     * save_draft_cues(): a published version is refused, and so is a stale revision; neither changes anything.
     *
     * @return void
     */
    public function test_save_draft_cues_refuses_published_versions_and_stale_revisions(): void {
        global $DB;
        $draft = $this->manager->create_draft($this->elang->id, 2);
        $this->manager->save_draft_cues($draft->id, [$this->cue('a', 'Le chat dort')]);
        $revision = (int) $DB->get_field('elang_version', 'revision', ['id' => $draft->id]);

        try {
            $this->manager->save_draft_cues($draft->id, [$this->cue('a', 'Le chien dort')], [], $revision - 1);
            $this->fail('a stale revision must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_draftrevisionmismatch', $e->errorcode);
        }
        $this->assertSame('Le chat dort', $DB->get_field('elang_cue', 'transcript', ['versionid' => $draft->id]));

        $published = $this->manager->publish($draft->id, 2);
        try {
            $this->manager->save_draft_cues($published->id, [$this->cue('b', 'Neu')]);
            $this->fail('a published version must not be edited');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_versionnotadraft', $e->errorcode);
        }
        $this->assertSame(1, $DB->count_records('elang_cue', ['versionid' => $published->id]));
    }

    /**
     * Removing cue keys that are empty or unknown is a no-op that still saves.
     *
     * @return void
     */
    public function test_removing_unknown_or_empty_cue_keys_changes_nothing(): void {
        global $DB;
        $draft = $this->manager->create_draft($this->elang->id, 2);
        $this->manager->save_draft_cues($draft->id, [$this->cue('a', 'Le chat dort')]);
        $this->manager->save_draft_cues($draft->id, [], ['', 'nosuchkey']);
        $this->assertSame(1, $DB->count_records('elang_cue', ['versionid' => $draft->id]));
        $this->manager->save_draft_cues($draft->id, [], []);
        $this->assertSame(1, $DB->count_records('elang_cue', ['versionid' => $draft->id]));
    }

    /**
     * discard_version(): never the current version; another version goes with its attempts and responses.
     *
     * @return void
     */
    public function test_discard_protects_the_current_version_and_removes_attempts_of_others(): void {
        global $DB;
        $first = $this->manager->create_draft($this->elang->id, 2);
        $this->manager->save_draft_cues($first->id, [$this->cue('a', 'Le chat dort')]);
        $first = $this->manager->publish($first->id, 2);
        $second = $this->manager->get_or_create_draft($this->elang->id, 2);
        $second = $this->manager->publish($second->id, 2);
        $context = \context_module::instance(get_coursemodule_from_instance('elang', $this->elang->id)->id);

        try {
            $this->manager->discard_version((int) $second->id, (int) $context->id);
            $this->fail('the current version must not be discarded');
        } catch (\coding_exception $e) {
            $this->assertStringContainsString('current version', $e->getMessage());
        }
        $this->assertTrue($DB->record_exists('elang_version', ['id' => $second->id]));

        $attemptid = $DB->insert_record('elang_attempt', (object) [
            'elangid' => $this->elang->id, 'versionid' => $first->id, 'userid' => 2, 'attemptnumber' => 1,
            'state' => 'finished', 'timestart' => 1, 'timemodified' => 1,
        ]);
        $DB->insert_record('elang_response', (object) [
            'attemptid' => $attemptid, 'gapid' => 1, 'responsetext' => 'x', 'resultstate' => 'wrong',
            'timecreated' => 1, 'timemodified' => 1,
        ]);
        $this->manager->discard_version((int) $first->id, 0);
        $this->assertFalse($DB->record_exists('elang_version', ['id' => $first->id]));
        $this->assertFalse($DB->record_exists('elang_attempt', ['id' => $attemptid]));
        $this->assertFalse($DB->record_exists('elang_response', ['attemptid' => $attemptid]));
        $this->assertSame(0, $DB->count_records('elang_cue', ['versionid' => $first->id]));
    }

    /**
     * set_activity_media(): a draft id that is no longer the activity's draft is refused.
     *
     * @return void
     */
    public function test_set_activity_media_refuses_a_draft_that_is_no_longer_current(): void {
        $old = $this->manager->create_draft($this->elang->id, 2);
        $this->manager->create_draft($this->elang->id, 2);
        try {
            $this->manager->set_activity_media(
                $this->elang->id,
                (int) $old->id,
                (int) $old->revision,
                0,
                ['mediakind' => 'url', 'mediaurl' => 'https://example.com/a.mp4']
            );
            $this->fail('a stale draft id must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_draftchanged', $e->errorcode);
        }
    }

    /**
     * set_activity_media() for an activity without a draft and draft id 0 creates the draft it saves to.
     *
     * @return void
     */
    public function test_set_activity_media_without_a_draft_creates_one(): void {
        $this->assertNull($this->manager->get_draft($this->elang->id));
        $saved = $this->manager->set_activity_media($this->elang->id, 0, 0, 0, ['mediakind' => '', 'mediaurl' => ''], 2);
        $this->assertSame(version_manager::STATUS_DRAFT, $saved->status);
        $this->assertSame((int) $saved->id, (int) $this->manager->get_draft($this->elang->id)->id);
    }

    /**
     * set_draft_media() with a stale revision changes nothing.
     *
     * @return void
     */
    public function test_set_draft_media_refuses_a_stale_revision(): void {
        global $DB;
        $draft = $this->manager->create_draft($this->elang->id, 2);
        try {
            $this->manager->set_draft_media(
                $draft->id,
                ['mediakind' => 'url', 'mediaurl' => 'https://example.com/a.mp4'],
                (int) $draft->revision + 5
            );
            $this->fail('a stale revision must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_draftrevisionmismatch', $e->errorcode);
        }
        $this->assertNull($DB->get_field('elang_version', 'mediaurl', ['id' => $draft->id]));
    }

    /**
     * An empty draft is refused at publish time: a version without cues cannot be published.
     *
     * @return void
     */
    public function test_an_empty_draft_cannot_be_published(): void {
        global $DB;
        $empty = $this->manager->create_draft($this->elang->id, 2);
        try {
            $this->manager->publish($empty->id, 2);
            $this->fail('an empty draft must not be published');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_versionnotpublishable', $e->errorcode);
        }
        $this->assertSame(version_manager::STATUS_DRAFT, $DB->get_field('elang_version', 'status', ['id' => $empty->id]));
        $this->assertEmpty($DB->get_field('elang', 'currentversionid', ['id' => $this->elang->id]));
    }

    /**
     * When the activity lock cannot be obtained, nothing is published and the caller is told.
     *
     * @return void
     */
    public function test_a_held_activity_lock_refuses_instead_of_racing(): void {
        global $CFG, $DB;
        $draft = $this->manager->create_draft($this->elang->id, 2);
        $this->manager->save_draft_cues($draft->id, [$this->cue('a', 'Le chat dort')]);
        // File locks conflict between two handles of the same process, so the
        // test can play the other process; database locks are re-entrant.
        $CFG->lock_factory = '\\core\\lock\\file_lock_factory';
        $factory = \core\lock\lock_config::get_lock_factory('mod_elang');
        $held = $factory->get_lock("version_lifecycle_{$this->elang->id}", 1);
        $this->assertNotFalse($held, 'test precondition: the lock is free');
        try {
            $this->manager->publish($draft->id, 2);
            $this->fail('publishing while another process holds the lock must be refused');
        } catch (\moodle_exception $e) {
            $this->assertSame('error_couldnotobtainlock', $e->errorcode);
        } finally {
            $held->release();
        }
        $this->assertSame(version_manager::STATUS_DRAFT, $DB->get_field('elang_version', 'status', ['id' => $draft->id]));
    }

    /**
     * One cue with one exact gap, in the shape save_draft_cues() expects.
     *
     * @param string $key
     * @param string $transcript
     * @return array
     */
    private function cue(string $key, string $transcript): array {
        return [
            'cuekey' => $key, 'sortorder' => 1, 'starttime' => 0, 'endtime' => 2000,
            'transcript' => $transcript, 'transcriptformat' => FORMAT_PLAIN,
            'gaps' => [[
                'gapkey' => $key . '-g1', 'sortorder' => 1, 'charstart' => 0, 'charlength' => 3,
                'solution' => mb_substr($transcript, 0, 3), 'gradingalgorithm' => 'exact', 'maxlength' => 0,
                'linkurl' => '', 'answers' => [], 'hints' => [],
            ]],
        ];
    }
}
