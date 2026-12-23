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
use mod_elang\fixtures\media_revision_fixture;

/**
 * The media form shown without a draft (#43 AK1/AK3, DoD1): its token is the
 * whole state it showed — no draft, revision 0 and the published version (or
 * none) — so a draft opened, changed and published by someone else in the
 * meantime makes it stale even though there is no draft again. Malformed
 * tokens (a revision without a draft, a published version the activity does
 * not have, negative values) are refused too. Every refusal changes nothing
 * and takes over none of the form's uploads.
 *
 * The same between two real processes: media_revision_race_test.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\version_manager
 */
final class media_revision_nodraft_test extends \advanced_testcase {
    /** @var version_manager */
    private $manager;

    /** @var object The fixture: elang, teacher, student, draft */
    private $fixture;

    /** @var array A medium a stale form would send. */
    private const OTHER = ['kind' => 'url', 'url' => 'https://example.org/other.mp4'];

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        // Refusals roll back real transactions.
        $this->preventResetByRollback();
        require_once(__DIR__ . '/../../fixtures/authoring_test_fixture.php');
        require_once(__DIR__ . '/../../fixtures/media_revision_fixture.php');
        $this->fixture = authoring_test_fixture_builder::create($this);
        $this->manager = new version_manager();
        $this->setUser($this->fixture->teacher);
    }

    /**
     * A draft with publishable content and a medium.
     *
     * @param int $elangid The activity
     * @return \stdClass The draft
     */
    private function publishable_draft(int $elangid): \stdClass {
        return media_revision_fixture::publishable_draft($this->manager, $elangid);
    }

    /**
     * Assert that a call is refused with the given error and changes nothing.
     *
     * @param string $errorcode The expected error
     * @param int $elangid The activity whose state must stay
     * @param callable $call The call
     * @return void
     */
    private function assert_refused(string $errorcode, int $elangid, callable $call): void {
        media_revision_fixture::assert_refused($this, $errorcode, $elangid, $call);
    }

    /**
     * The no-draft gap (#43 AK1/AK3): A opens the media page while there is
     * no draft and P1 is published, and uploads a file. B opens a draft,
     * changes the medium and publishes it as P2 — no draft again. A's save
     * is refused: no draft is opened from P2 with A's old form, P2 keeps
     * B's medium, no file of A's upload reaches any version, and A's upload
     * stays in A's own draft area. With the token of the state now shown
     * (a reload) the same upload is accepted.
     *
     * @return void
     */
    public function test_a_form_without_draft_is_stale_after_another_publish(): void {
        $elangid = (int) $this->fixture->elang->id;
        $first = $this->publishable_draft($elangid);
        $p1 = $this->manager->publish((int) $first->id, null, (int) $first->revision);
        $this->assertNull($this->manager->get_draft($elangid));

        // A: the form shows no draft and P1.
        $upload = media_revision_fixture::upload((int) $this->fixture->teacher->id);
        $medium = ['kind' => 'file', 'mediadraftitemid' => $upload, 'posterdraftitemid' => 0];

        // B: a draft from P1, a new medium, published as P2.
        $b = $this->manager->get_or_create_draft($elangid);
        $b = $this->manager->set_activity_media(
            $elangid,
            (int) $b->id,
            (int) $b->revision,
            (int) $p1->id,
            ['kind' => 'url', 'url' => 'https://example.org/b.mp4']
        );
        $p2 = $this->manager->publish((int) $b->id, null, (int) $b->revision);
        $this->assertNull($this->manager->get_draft($elangid), 'no draft, as A saw it');

        $this->assert_refused(
            'error_draftchanged',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, 0, 0, (int) $p1->id, $medium)
        );
        $this->assertNull($this->manager->get_draft($elangid), 'no draft was opened from P2');
        $this->assertSame('https://example.org/b.mp4', $this->manager->get_published($elangid)->mediaurl);
        $teacherid = (int) $this->fixture->teacher->id;
        $this->assertSame(['a.mp4'], media_revision_fixture::draft_area($teacherid, $upload), 'the upload was not taken over');

        // A reloads: the page now shows P2, and that token is accepted.
        $saved = $this->manager->set_activity_media($elangid, 0, 0, (int) $p2->id, $medium);
        $this->assertSame('file', $saved->mediakind);
        $this->assertSame((int) $saved->id, (int) $this->manager->get_draft($elangid)->id);
    }

    /**
     * The same with nothing at all: a form shown before anything was ever
     * published or drafted is stale once someone has published, even though
     * there is no draft again.
     *
     * @return void
     */
    public function test_a_form_shown_with_nothing_is_stale_after_a_first_publish(): void {
        $elangid = (int) $this->fixture->elang->id;
        $this->manager->discard_version(
            (int) $this->fixture->draft->id,
            (int) \context_module::instance((int) $this->fixture->elang->cmid)->id
        );
        $this->assertNull($this->manager->get_draft($elangid));
        $this->assertNull($this->manager->get_published($elangid));

        $b = $this->publishable_draft($elangid);
        $this->manager->publish((int) $b->id, null, (int) $b->revision);

        $this->assert_refused(
            'error_draftchanged',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, 0, 0, 0, self::OTHER)
        );
        $this->assertNull($this->manager->get_draft($elangid));
    }

    /**
     * A token naming a published version the activity does not have — an
     * older one, or one of another activity — is refused, with and without a
     * draft.
     *
     * @return void
     */
    public function test_a_token_naming_another_published_version_is_refused(): void {
        $elangid = (int) $this->fixture->elang->id;
        $other = $this->getDataGenerator()->create_module('elang', ['course' => $this->fixture->elang->course]);
        $foreign = $this->publishable_draft((int) $other->id);
        $foreign = $this->manager->publish((int) $foreign->id, null, (int) $foreign->revision);

        $draft = $this->publishable_draft($elangid);
        $this->assert_refused(
            'error_draftchanged',
            $elangid,
            fn() => $this->manager->set_activity_media(
                $elangid,
                (int) $draft->id,
                (int) $draft->revision,
                (int) $foreign->id,
                self::OTHER
            )
        );

        $p1 = $this->manager->publish((int) $draft->id, null, (int) $draft->revision);
        foreach ([(int) $foreign->id, (int) $p1->id + 1000] as $publishedid) {
            $this->assert_refused(
                'error_draftchanged',
                $elangid,
                fn() => $this->manager->set_activity_media($elangid, 0, 0, $publishedid, self::OTHER)
            );
        }
        $this->assertNull($this->manager->get_draft($elangid));
    }

    /**
     * Without a draft the only revision a form can have shown is 0; any
     * other is a token the page never issued and is refused without opening
     * a draft.
     *
     * @return void
     */
    public function test_a_form_without_draft_but_with_a_revision_is_refused(): void {
        $elangid = (int) $this->fixture->elang->id;
        $draft = $this->publishable_draft($elangid);
        $p1 = $this->manager->publish((int) $draft->id, null, (int) $draft->revision);

        $this->assert_refused(
            'error_draftrevisionmismatch',
            $elangid,
            fn() => $this->manager->set_activity_media($elangid, 0, (int) $draft->revision, (int) $p1->id, self::OTHER)
        );
        $this->assertNull($this->manager->get_draft($elangid));
    }

    /**
     * A negative value anywhere in the form's token is a token the page never
     * issued: refused before the lock is even taken, with and without a
     * draft, and nothing changes. -1, the internal "skip the revision check",
     * is not reachable from the form's path (media.php refuses such a token
     * even earlier, media_form::submitted_token()).
     *
     * @return void
     */
    public function test_negative_tokens_are_refused(): void {
        $elangid = (int) $this->fixture->elang->id;
        $draft = $this->publishable_draft($elangid);
        $id = (int) $draft->id;
        $tokens = [[$id, -1, 0], [-1, (int) $draft->revision, 0], [$id, (int) $draft->revision, -1], [$id, -5, 0]];
        $p1 = $this->manager->publish($id, null, (int) $draft->revision);
        $tokens = array_merge($tokens, [[0, -1, (int) $p1->id], [-1, 0, (int) $p1->id], [0, 0, -1]]);

        foreach ($tokens as [$draftid, $revision, $publishedid]) {
            $this->assert_refused(
                'error_draftrevisionmismatch',
                $elangid,
                fn() => $this->manager->set_activity_media($elangid, $draftid, $revision, $publishedid, self::OTHER)
            );
        }
        $this->assertNull($this->manager->get_draft($elangid));
    }
}
