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

namespace mod_elang\external;

use mod_elang\fixtures\authoring_test_fixture_builder;
use mod_elang\local\domain\version_manager;

/**
 * The authoring web services refuse a negative revision token (#43 AK1).
 *
 * Inside the plugin -1 means "skip the revision check", for trusted internal
 * callers only. A token from a request is either one the server issued — 0
 * or more — or it is refused as a parameter: neither passed through to the
 * internal API (where -1 would save or publish unconditionally) nor clamped
 * to 0 (where it would become a valid-looking revision). The caller here is
 * an editing teacher who may do all of this with a real token, so the token
 * is the only reason for the refusal, and the refusal changes nothing.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\local\domain\revision_token
 * @covers     \mod_elang\external\set_draft_media
 * @covers     \mod_elang\external\publish_version
 * @covers     \mod_elang\external\save_draft_cues
 * @covers     \mod_elang\external\save_draft_version
 */
final class revision_token_test extends \advanced_testcase {
    /** @var object The fixture: elang, teacher, student, draft */
    private $fixture;

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        require_once(__DIR__ . '/../fixtures/authoring_test_fixture.php');
        $this->fixture = authoring_test_fixture_builder::create($this);

        // A publishable draft with a medium, so that every call below would
        // succeed with the real revision.
        $manager = new version_manager();
        $draftid = (int) $this->fixture->draft->id;
        $manager->save_draft_content($draftid, authoring_test_fixture_builder::payload('chat'));
        $manager->set_draft_media($draftid, ['kind' => 'url', 'url' => 'https://example.org/first.mp4']);
        $this->setUser($this->fixture->teacher);
    }

    /**
     * Everything a refused call must leave as it was.
     *
     * @return array
     */
    private function snapshot(): array {
        global $DB;

        $elangid = (int) $this->fixture->elang->id;
        $contextid = \context_module::instance((int) $this->fixture->elang->cmid)->id;
        $files = [];
        foreach (['media', 'poster'] as $area) {
            foreach (get_file_storage()->get_area_files($contextid, 'mod_elang', $area) as $file) {
                $files[] = [$area, $file->get_itemid(), $file->get_filename(), $file->get_contenthash()];
            }
        }

        return [
            $DB->get_records('elang_version', ['elangid' => $elangid], 'id'),
            $DB->get_field('elang', 'currentversionid', ['id' => $elangid]),
            (new version_manager())->load_version_content((int) $this->fixture->draft->id),
            $files,
        ];
    }

    /**
     * Every authoring web service with a revision token, called with a token.
     *
     * @return array<string, array{0: callable}>
     */
    public static function services(): array {
        return [
            'set_draft_media' => [
                fn(int $versionid, int $token) => set_draft_media::execute(
                    $versionid,
                    $token,
                    'url',
                    'https://example.org/stale.mp4'
                ),
            ],
            'publish_version' => [fn(int $versionid, int $token) => publish_version::execute($versionid, $token)],
            'save_draft_cues' => [
                fn(int $versionid, int $token) => save_draft_cues::execute(
                    $versionid,
                    $token,
                    authoring_test_fixture_builder::payload('chien')
                ),
            ],
            'save_draft_version' => [
                fn(int $versionid, int $token) => save_draft_version::execute(
                    $versionid,
                    $token,
                    authoring_test_fixture_builder::payload('chien')
                ),
            ],
        ];
    }

    /**
     * -1 (the internal "skip the check") and any other negative token are
     * refused as an invalid parameter, and nothing changes.
     *
     * @dataProvider services
     * @param callable $call The web service, as fn(versionid, token)
     * @return void
     */
    public function test_a_negative_token_is_refused_without_change(callable $call): void {
        $versionid = (int) $this->fixture->draft->id;
        $before = $this->snapshot();

        foreach ([-1, -2, -1000000] as $token) {
            try {
                $call($versionid, $token);
                $this->fail("token $token was accepted");
            } catch (\invalid_parameter_exception $e) {
                $this->assertSame('invalidparameter', $e->errorcode);
            }
            $this->assertEquals($before, $this->snapshot(), "token $token changed something");
        }
    }

    /**
     * 0 is a token the server issues ("no draft", "nothing published"), so
     * the boundary is accepted as it is; only below it is refused.
     *
     * @return void
     */
    public function test_zero_is_an_issued_token(): void {
        $this->assertSame(0, \mod_elang\local\domain\revision_token::from_request(0, 'publishedid'));
        $this->assertSame(1, \mod_elang\local\domain\revision_token::from_request(1));
        $this->expectException(\invalid_parameter_exception::class);
        $this->expectExceptionMessage('publishedid must be a revision or id the server issued (0 or more), not -1');
        \mod_elang\local\domain\revision_token::from_request(-1, 'publishedid');
    }

    /**
     * The same call with the token the server issued goes through: the
     * refusal above is about the token and nothing else.
     *
     * @dataProvider services
     * @param callable $call The web service, as fn(versionid, token)
     * @return void
     */
    public function test_the_issued_token_is_accepted(callable $call): void {
        global $DB;

        $versionid = (int) $this->fixture->draft->id;
        $revision = (int) $DB->get_field('elang_version', 'revision', ['id' => $versionid]);
        $result = $call($versionid, $revision);

        $this->assertSame($versionid, (int) $result['versionid']);
    }
}
