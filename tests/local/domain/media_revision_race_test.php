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

use mod_elang\fixtures\authoring_test_fixture_builder;
use mod_elang\fixtures\barrier_race;

/**
 * Media change, autosave and publish between two real processes (#43 DoD2),
 * with the barrier protocol and the helper the V1 lifecycle races use
 * (tests/fixtures/barrier_race.php, tests/fixtures/authoring_operation.php):
 * the first operation holds the activity lock at a barrier while the second
 * waits for it. Exactly one of two operations on the same revision wins, the
 * other is refused without writing, and a reload with the current revision
 * recovers. The no-draft cases (#43 AK1/AK3) bind the form to the published
 * version it showed as well.
 *
 * Starts child processes, so this file is left out of the release archive.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_manager
 */
final class media_revision_race_test extends \advanced_testcase {
    /** @var version_manager */
    private $manager;

    /** @var int */
    private $elangid;

    /** @var \stdClass The draft, with publishable content and a medium */
    private $draft;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../../fixtures/authoring_test_fixture.php');
        require_once(__DIR__ . '/../../fixtures/barrier_race.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // The children see only committed data.
        $this->preventResetByRollback();
        $fixture = authoring_test_fixture_builder::create($this);
        $this->manager = new version_manager();
        $this->elangid = (int) $fixture->elang->id;
        $this->manager->save_draft_content((int) $fixture->draft->id, authoring_test_fixture_builder::payload('chat'));
        $this->draft = $this->manager->set_draft_media(
            (int) $fixture->draft->id,
            ['kind' => 'url', 'url' => 'https://example.org/0.mp4']
        );
    }

    /**
     * Run two authoring operations against each other.
     *
     * @param string[] $first The operation that gets the lock first
     * @param string[] $second The operation started while the first holds it
     * @return array [first result, second result]
     */
    private function race(array $first, array $second): array {
        return barrier_race::run($this, __DIR__ . '/../../fixtures/authoring_operation.php', $first, $second);
    }

    /**
     * The stored draft.
     *
     * @return \stdClass
     */
    private function stored(): \stdClass {
        global $DB;

        return $DB->get_record('elang_version', ['id' => $this->draft->id], '*', MUST_EXIST);
    }

    /**
     * Two media changes from two tabs on the same revision: one wins, the
     * other is refused and does not overwrite it; the loser recovers by
     * reloading.
     *
     * @return void
     */
    public function test_concurrent_media_changes_never_overwrite_silently(): void {
        $id = (string) $this->draft->id;
        $rev = (string) $this->draft->revision;
        $elang = (string) $this->elangid;
        [$a, $b] = $this->race(['media', $elang, $id, $rev, '0', '1'], ['media', $elang, $id, $rev, '0', '2']);
        $this->assertSame(['ok' => true, 'error' => '', 'revision' => (int) $rev + 1], $a);
        $this->assertSame(['ok' => false, 'error' => 'error_draftrevisionmismatch', 'revision' => 0], $b);
        $this->assertSame('https://example.org/1.mp4', $this->stored()->mediaurl);

        // Reload: the current revision is accepted.
        $this->manager->set_activity_media(
            $this->elangid,
            (int) $id,
            (int) $this->stored()->revision,
            0,
            ['kind' => 'url', 'url' => 'https://example.org/2.mp4']
        );
        $this->assertSame('https://example.org/2.mp4', $this->stored()->mediaurl);
    }

    /**
     * Publish against a media change on the same revision, in both orders.
     *
     * @return void
     */
    public function test_publish_and_media_change_never_mix(): void {
        $id = (string) $this->draft->id;
        $rev = (string) $this->draft->revision;

        // The media change first: the publish of the older revision is refused.
        [$media, $publish] = $this->race(['media', (string) $this->elangid, $id, $rev, '0', '3'], ['publish', $id, $rev]);
        $this->assertTrue($media['ok']);
        $this->assertSame('error_draftrevisionmismatch', $publish['error']);
        $this->assertSame('draft', $this->stored()->status);

        // The publish first: the media form of that draft is stale afterwards.
        $rev = (string) $this->stored()->revision;
        [$publish, $media] = $this->race(['publish', $id, $rev], ['media', (string) $this->elangid, $id, $rev, '0', '4']);
        $this->assertTrue($publish['ok']);
        $this->assertSame('error_draftchanged', $media['error']);
        $published = $this->stored();
        $this->assertSame('published', $published->status);
        $this->assertSame('https://example.org/3.mp4', $published->mediaurl, 'exactly the confirmed medium went live');
        $this->assertNull($this->manager->get_draft($this->elangid), 'the stale form did not open a new draft');
    }

    /**
     * An autosave and a publish on the same revision: the autosave commits
     * first, so the publish of content the publisher has not seen is refused.
     *
     * @return void
     */
    public function test_autosave_before_publish_refuses_the_publish(): void {
        global $DB;

        $id = (string) $this->draft->id;
        $rev = (string) $this->draft->revision;
        [$save, $publish] = $this->race(['save', $id, $rev, 'chien'], ['publish', $id, $rev]);
        $this->assertSame((int) $rev + 1, $save['revision']);
        $this->assertSame('error_draftrevisionmismatch', $publish['error']);
        $this->assertSame('draft', $this->stored()->status);
        $this->assertSame(['chien'], $DB->get_fieldset_sql('SELECT g.solution FROM {elang_gap} g
            JOIN {elang_cue} c ON c.id = g.cueid WHERE c.versionid = ?', [$id]));
    }

    /**
     * The no-draft gap (#43 AK1/AK3): A opens the media page while nothing is
     * a draft and P1 is published. B opens a draft, changes its medium and
     * publishes it as P2 while A's save waits for the lock — afterwards there
     * is no draft again, exactly as A saw it. A is still refused, because the
     * published version is part of A's token: no draft is opened from P2
     * with A's old form, and P2 keeps B's medium.
     *
     * @return void
     */
    public function test_a_form_without_draft_is_stale_after_a_concurrent_publish(): void {
        $this->setAdminUser();
        $p1 = $this->manager->publish((int) $this->draft->id, null, (int) $this->draft->revision);
        $this->assertNull($this->manager->get_draft($this->elangid));
        $elang = (string) $this->elangid;

        $b = $this->manager->get_or_create_draft($this->elangid);
        $b = $this->manager->set_activity_media(
            $this->elangid,
            (int) $b->id,
            (int) $b->revision,
            (int) $p1->id,
            ['kind' => 'url', 'url' => 'https://example.org/b.mp4']
        );

        [$publish, $media] = $this->race(
            ['publish', (string) $b->id, (string) $b->revision],
            ['media', $elang, '0', '0', (string) $p1->id, '5']
        );
        $this->assertTrue($publish['ok']);
        $this->assertSame(['ok' => false, 'error' => 'error_draftchanged', 'revision' => 0], $media);
        $this->assertNull($this->manager->get_draft($this->elangid), 'the stale form did not open a draft from P2');
        $published = $this->manager->get_published($this->elangid);
        $this->assertSame((int) $b->id, (int) $published->id);
        $this->assertSame('https://example.org/b.mp4', $published->mediaurl);

        // Reload: the token of the state now shown is accepted.
        $saved = $this->manager->set_activity_media(
            $this->elangid,
            0,
            0,
            (int) $published->id,
            ['kind' => 'url', 'url' => 'https://example.org/5.mp4']
        );
        $this->assertSame('https://example.org/5.mp4', $saved->mediaurl);
    }

    /**
     * Two tabs that both showed "no draft" save at the same time: the first
     * opens the draft, the second is refused instead of writing into it.
     *
     * @return void
     */
    public function test_two_forms_without_draft_open_exactly_one(): void {
        global $DB;

        $this->setAdminUser();

        $p1 = $this->manager->publish((int) $this->draft->id, null, (int) $this->draft->revision);
        $token = [(string) $this->elangid, '0', '0', (string) $p1->id];

        [$a, $b] = $this->race(array_merge(['media'], $token, ['6']), array_merge(['media'], $token, ['7']));
        $this->assertTrue($a['ok']);
        $this->assertSame('error_draftchanged', $b['error']);
        $this->assertSame(1, $DB->count_records('elang_version', ['elangid' => $this->elangid, 'status' => 'draft']));
        $this->assertSame('https://example.org/6.mp4', $this->manager->get_draft($this->elangid)->mediaurl);
    }
}
