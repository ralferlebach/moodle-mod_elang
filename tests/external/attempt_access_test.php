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

use mod_elang\fixtures\attempt_test_fixture_builder;

/**
 * Every attempt-scoped web service checks capability and version binding itself (#49 DoD2, #47).
 *
 * Found by tests/coverage/security_mutants.py: removing the
 * mod/elang:attempt check, or the check that an attempt reads only versions
 * of its own activity, from attempt_helper went unnoticed by every test,
 * because the learners in all tests had the capability and every attempt was
 * on its own activity. These tests take each away and require all six
 * attempt-scoped services to refuse — the owner of the attempt included.
 *
 * @package    mod_elang
 * @category   test
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\external\attempt_helper
 * @covers     \mod_elang\external\get_attempt_state
 * @covers     \mod_elang\external\get_attempt_exercise
 * @covers     \mod_elang\external\get_attempt_cues
 * @covers     \mod_elang\external\submit_response
 * @covers     \mod_elang\external\request_hint
 * @covers     \mod_elang\external\finish_attempt
 */
final class attempt_access_test extends \advanced_testcase {
    /** @var object fixture: cm, gap, student, otherstudent, attemptid */
    private $fixture;

    public static function setUpBeforeClass(): void {
        require_once(__DIR__ . '/../fixtures/attempt_test_fixture.php');
        parent::setUpBeforeClass();
    }

    protected function setUp(): void {
        parent::setUp();
        $this->resetAfterTest();
        $this->fixture = attempt_test_fixture_builder::create($this);
    }

    /**
     * The calls of the six attempt-scoped services for the fixture's attempt.
     *
     * @return callable[] name => call
     */
    private function calls(): array {
        $attemptid = (int) $this->fixture->attemptid;
        $gapid = (int) $this->fixture->gap->id;
        return [
            'get_attempt_state' => fn() => get_attempt_state::execute($attemptid),
            'get_attempt_exercise' => fn() => get_attempt_exercise::execute($attemptid),
            'get_attempt_cues' => fn() => get_attempt_cues::execute($attemptid),
            'submit_response' => fn() => submit_response::execute($attemptid, $gapid, 'chat'),
            'request_hint' => fn() => request_hint::execute($attemptid, $gapid),
            'finish_attempt' => fn() => finish_attempt::execute($attemptid),
        ];
    }

    /**
     * Assert that every service refuses, with the expected kind of refusal, and nothing changed.
     *
     * @param string $expected exception class
     * @param string|null $errorcode expected error code, null for any
     * @return void
     */
    private function assert_all_refused(string $expected, ?string $errorcode): void {
        global $DB;
        $before = $DB->get_record('elang_attempt', ['id' => $this->fixture->attemptid]);
        foreach ($this->calls() as $name => $call) {
            try {
                $call();
                $this->fail("$name answered although it must refuse");
            } catch (\moodle_exception $e) {
                $this->assertInstanceOf($expected, $e, $name);
                if ($errorcode !== null) {
                    $this->assertSame($errorcode, $e->errorcode, $name);
                }
            }
        }
        $this->assertEquals($before, $DB->get_record('elang_attempt', ['id' => $this->fixture->attemptid]));
        $this->assertSame(0, $DB->count_records('elang_response', ['attemptid' => $this->fixture->attemptid]));
    }

    /**
     * The owner of an attempt whose mod/elang:attempt capability is prohibited gets nothing and changes nothing.
     *
     * @return void
     */
    public function test_owner_without_attempt_capability_is_refused_everywhere(): void {
        global $DB;
        $context = \context_module::instance($this->fixture->cm->id);
        $studentrole = $DB->get_field('role', 'id', ['shortname' => 'student'], MUST_EXIST);
        assign_capability('mod/elang:attempt', CAP_PROHIBIT, $studentrole, $context->id, true);
        accesslib_clear_all_caches_for_unit_testing();
        $this->setUser($this->fixture->student);

        $this->assert_all_refused(\required_capability_exception::class, 'nopermissions');
    }

    /**
     * An attempt pinned to another activity's version is refused before anything of that version is read.
     *
     * @return void
     */
    public function test_attempt_pinned_to_a_foreign_version_is_refused_everywhere(): void {
        global $DB;
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $other = $generator->create_instance(['course' => $this->fixture->cm->course, 'language' => 'fr']);
        $foreign = $generator->create_version(['elangid' => $other->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $foreign->id]);
        $generator->create_gap(['cueid' => $cue->id, 'solution' => 'secret']);
        $DB->set_field('elang_attempt', 'versionid', $foreign->id, ['id' => $this->fixture->attemptid]);
        $this->setUser($this->fixture->student);

        $this->assert_all_refused(\moodle_exception::class, 'error_noaccesstoattempt');
        $this->assertDebuggingCalledCount(6);
    }

    /**
     * Control: with the capability and its own version the owner is served (the refusals above are not a broken fixture).
     *
     * @return void
     */
    public function test_the_owner_is_served_normally(): void {
        $this->setUser($this->fixture->student);
        $state = get_attempt_state::execute((int) $this->fixture->attemptid);
        $this->assertSame('inprogress', $state['state']);
    }
}
