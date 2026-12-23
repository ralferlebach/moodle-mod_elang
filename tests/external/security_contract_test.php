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

use core_external\external_api;

/**
 * What every external function of this plugin must do, checked for all of them
 * at once.
 *
 * The individual function tests each cover one endpoint well. What they cannot
 * cover is the endpoint nobody wrote a test for: a new function added later
 * with a missing capability declaration, or one that authorises the activity
 * but not the object it was handed. This walks db/services.php instead of a
 * hand-written list, so a function that is added without its guards fails here
 * rather than in a review.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_elang\external\attempt_helper
 * @covers     \mod_elang\external\authoring_helper
 * @covers     \mod_elang\external\get_attempt_exercise
 * @covers     \mod_elang\external\get_attempt_cues
 * @covers     \mod_elang\external\get_attempt_state
 * @covers     \mod_elang\external\start_attempt
 * @covers     \mod_elang\external\submit_response
 * @covers     \mod_elang\external\request_hint
 * @covers     \mod_elang\external\finish_attempt
 * @covers     \mod_elang\external\get_version_content
 * @covers     \mod_elang\external\preview_import
 * @covers     \mod_elang\external\generate_rule_gaps
 * @covers     \mod_elang\external\save_draft_cues
 * @covers     \mod_elang\external\save_draft_version
 * @covers     \mod_elang\external\publish_version
 * @covers     \mod_elang\external\set_draft_media
 */
final class security_contract_test extends \advanced_testcase {
    /**
     * The capabilities this plugin defines.
     *
     * Read from db/access.php rather than listed here: a list would be one more
     * thing to keep in step, and keeping things in step by hand is what this
     * class exists to stop relying on.
     *
     * @return array The capability names
     */
    private static function declared_capabilities(): array {
        global $CFG;

        $capabilities = [];
        require($CFG->dirroot . '/mod/elang/db/access.php');

        return array_keys($capabilities);
    }

    /**
     * The declared services of this plugin.
     *
     * @return array Service name => definition
     */
    private function services(): array {
        global $CFG;

        $functions = [];
        require($CFG->dirroot . '/mod/elang/db/services.php');

        return $functions;
    }

    /**
     * Every declared function names a class that really implements the
     * external API contract, and declares the capability it needs.
     *
     * A missing 'capabilities' entry does not block the call — Moodle uses it
     * to tell a mobile client what it may attempt — but its absence is a
     * reliable sign that nobody thought about who is allowed in.
     *
     * @return void
     */
    public function test_every_declared_function_is_complete(): void {
        $services = $this->services();
        $this->assertNotEmpty($services);

        foreach ($services as $name => $definition) {
            $this->assertStringStartsWith('mod_elang_', $name);

            $class = $definition['classname'];
            $this->assertTrue(class_exists($class), "$name names a class that does not exist: $class");
            $this->assertTrue(is_subclass_of($class, external_api::class), "$class is not an external_api");

            foreach (['execute', 'execute_parameters', 'execute_returns'] as $method) {
                $this->assertTrue(method_exists($class, $method), "$class is missing $method()");
            }

            $this->assertArrayHasKey('capabilities', $definition, "$name declares no capability");
            $this->assertNotEmpty($definition['capabilities'], "$name declares an empty capability");

            // The capability has to be one this plugin actually defines. A
            // renamed or mistyped one here is invisible: Moodle uses the field
            // to tell a mobile client what it may attempt, so a wrong value
            // produces no error anywhere — just a client that gives up on a
            // function it was allowed to call, or offers one it was not.
            foreach (explode(',', (string) $definition['capabilities']) as $capability) {
                $capability = trim($capability);
                if ($capability === '') {
                    continue;
                }
                $this->assertContains(
                    $capability,
                    self::declared_capabilities(),
                    "$name declares '$capability', which db/access.php does not define."
                );
            }
            $this->assertArrayHasKey('type', $definition, "$name declares no type");
            $this->assertContains($definition['type'], ['read', 'write'], "$name has an odd type");
        }
    }

    /**
     * Build two learners with an attempt each, in one activity.
     *
     * @return array The two attempts and the two users
     */
    private function two_learners(): array {
        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $version = $generator->create_version(['elangid' => $elang->id, 'status' => 'published']);
        $cue = $generator->create_cue(['versionid' => $version->id, 'transcript' => 'Le chat dort']);
        $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat']);

        $manager = new \mod_elang\local\domain\attempt_manager(
            new \mod_elang\local\grading\answer_evaluator(
                new \mod_elang\local\grading\script_handler_manager()
            )
        );

        $mine = $this->getDataGenerator()->create_and_enrol($course, 'student');
        $theirs = $this->getDataGenerator()->create_and_enrol($course, 'student');

        $myattempt = $manager->start_attempt((int) $elang->id, (int) $mine->id, (int) $version->id);
        $theirattempt = $manager->start_attempt((int) $elang->id, (int) $theirs->id, (int) $version->id);

        return [$mine, $myattempt, $theirs, $theirattempt, $elang, $version];
    }

    /**
     * No attempt-scoped function accepts somebody else's attempt.
     *
     * Holding mod/elang:attempt in the activity is not enough: the capability
     * is held by every learner in the course, so authorising on it alone would
     * let any of them read or write any other's work by guessing an id.
     *
     * @return void
     */
    public function test_no_attempt_function_accepts_a_foreign_attempt(): void {
        $this->resetAfterTest();

        [$mine, , , $theirattempt] = $this->two_learners();
        $this->setUser($mine);

        $calls = [
            'get_attempt_exercise' => fn(int $id) => get_attempt_exercise::execute($id),
            'get_attempt_cues' => fn(int $id) => get_attempt_cues::execute($id, 0, 10),
            'get_attempt_state' => fn(int $id) => get_attempt_state::execute($id),
            'finish_attempt' => fn(int $id) => finish_attempt::execute($id),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call((int) $theirattempt->id);
                $this->fail("$name accepted another learner's attempt.");
            } catch (\moodle_exception $e) {
                $this->assertNotEmpty($e->getMessage(), "$name failed without saying why.");
            }
        }
    }

    /**
     * No authoring function accepts a learner.
     *
     * @return void
     */
    public function test_no_authoring_function_accepts_a_learner(): void {
        $this->resetAfterTest();

        [$mine, , , , , $version] = $this->two_learners();
        $this->setUser($mine);

        $versionid = (int) $version->id;
        $calls = [
            'get_version_content' => fn() => get_version_content::execute($versionid),
            'publish_version' => fn() => publish_version::execute($versionid, 1),
            'preview_import' => fn() => preview_import::execute($versionid, 'WEBVTT', false),
            'save_draft_version' => fn() => save_draft_version::execute($versionid, 0, []),
        ];

        foreach ($calls as $name => $call) {
            try {
                $call();
                $this->fail("$name accepted a learner.");
            } catch (\moodle_exception $e) {
                $this->assertNotEmpty($e->getMessage(), "$name failed without saying why.");
            }
        }
    }

    /**
     * Answering and hinting reject a gap from outside the attempted version.
     *
     * The attempt is the caller's own, so ownership alone lets the call
     * through; what must not be assumed is that the gap it names belongs to
     * the exercise being attempted.
     *
     * @return void
     */
    public function test_answering_rejects_a_gap_from_another_exercise(): void {
        $this->resetAfterTest();

        [$mine, $myattempt] = $this->two_learners();

        // A second activity, with a gap of its own.
        $course = $this->getDataGenerator()->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $other = $generator->create_instance(['course' => $course->id]);
        $otherversion = $generator->create_version(['elangid' => $other->id, 'status' => 'published']);
        $othercue = $generator->create_cue(['versionid' => $otherversion->id, 'transcript' => 'Le chien court']);
        $othergap = $generator->create_gap(['cueid' => $othercue->id, 'solution' => 'chien']);

        $this->setUser($mine);

        try {
            submit_response::execute((int) $myattempt->id, (int) $othergap->id, 'chien');
            $this->fail('submit_response accepted a gap from another exercise.');
        } catch (\moodle_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }

        try {
            request_hint::execute((int) $myattempt->id, (int) $othergap->id);
            $this->fail('request_hint accepted a gap from another exercise.');
        } catch (\moodle_exception $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    /**
     * Every declared function is reachable the way Moodle actually calls it.
     *
     * The existing completeness test asks whether the class exists. That is not
     * the same question: Moodle dispatches through the external_functions table,
     * which is filled from db/services.php at install time, and a classname that
     * is merely *written* differently there — an extra escape, a stray
     * namespace prefix, a rename that missed this file — produces a row that
     * resolves to nothing. The plugin still passes every unit test, because
     * tests call the class directly and never go through the table.
     *
     * An audit raised exactly this about generate_rule_gaps. It turned out to be
     * a false alarm: the two escaping styles in that file look different and
     * resolve identically. This test is the answer to the underlying question,
     * which was fair even though the finding was not — nothing checked the
     * registered name against reality.
     *
     * @return void
     */
    public function test_every_declared_function_is_registered_and_resolvable(): void {
        global $DB;

        $services = $this->services();

        foreach ($services as $name => $definition) {
            $registered = $DB->get_record('external_functions', ['name' => $name]);

            $this->assertNotFalse(
                $registered,
                "$name is declared in db/services.php but not registered. "
                    . 'Has the plugin been installed since it was added?'
            );

            $this->assertTrue(
                class_exists($registered->classname),
                "$name is registered as '{$registered->classname}', which does not resolve to a class."
            );

            $this->assertTrue(
                method_exists($registered->classname, $registered->methodname),
                "$name is registered with method '{$registered->methodname}', which that class does not have."
            );

            // The stored name is what the dispatcher uses, so a difference
            // between it and the declaration means one of the two is stale.
            $this->assertSame(
                ltrim($definition['classname'], '\\'),
                $registered->classname,
                "$name is declared and registered under different class names."
            );
        }
    }

    /**
     * Calling a function through Moodle's dispatcher reaches the plugin's code.
     *
     * Not a permission test — the call is expected to be refused, because the
     * caller holds nothing. What matters is *how* it is refused: a missing or
     * unresolvable class fails while Moodle is still looking the function up,
     * with a different error and before any of the plugin's own checks run.
     *
     * @return void
     */
    public function test_the_dispatcher_reaches_the_plugin(): void {
        $this->resetAfterTest();
        $this->setUser($this->getDataGenerator()->create_user());

        foreach (array_keys($this->services()) as $name) {
            try {
                external_api::call_external_function($name, [], false);
            } catch (\Throwable $e) {
                // A parameter or permission failure means the function was
                // found and entered. Anything about a missing class or method
                // means it was not.
                $message = $e->getMessage();
                $this->assertStringNotContainsString('does not exist', $message, "$name: $message");
                $this->assertStringNotContainsString('Class', $message, "$name: $message");
            }
        }
    }

    /** @var string The solution of the published gap: no learner response may carry it. */
    private const SECRET_SOLUTION = 'zyxsecret';

    /** @var string What the other learner typed: nobody but that learner may see it. */
    private const SECRET_RESPONSE = 'FOREIGNRESPONSEqvw';

    /** @var string[] The tables whose content a refused call must leave exactly as it was. */
    private const STATE_TABLES = [
        'elang', 'elang_version', 'elang_cue', 'elang_gap', 'elang_gapanswer', 'elang_gaphint',
        'elang_attempt', 'elang_response',
    ];

    /**
     * The authorization matrix of the web services (docs/dev/authorization-matrix.md, #47).
     *
     * One row per actor and target that the matrix document names: who calls,
     * on what, and whether it must succeed. Every function has allowed and
     * refused rows; the refused ones cover the capability (role), the context
     * (another course), the ownership (another learner's attempt, a gap of
     * another exercise), the version state (published instead of draft, a stale
     * revision), the attempt state (finished) and the privileged regular
     * expression answer.
     *
     * @return array Row name => [function, actor, target, allowed]
     */
    public static function authorization_matrix_provider(): array {
        $rows = [];
        $learnerreads = ['mod_elang_get_attempt_exercise', 'mod_elang_get_attempt_cues', 'mod_elang_get_attempt_state'];
        foreach ($learnerreads as $function) {
            $rows[] = [$function, 'owner', 'ownattempt', true];
            $rows[] = [$function, 'other', 'ownattempt', false];
            $rows[] = [$function, 'teacher', 'ownattempt', false];
            $rows[] = [$function, 'editor', 'ownattempt', false];
            $rows[] = [$function, 'outsider', 'ownattempt', false];
            $rows[] = [$function, 'owner', 'otherattempt', false];
        }
        $rows[] = ['mod_elang_start_attempt', 'owner', 'cm', true];
        $rows[] = ['mod_elang_start_attempt', 'teacher', 'cm', false];
        $rows[] = ['mod_elang_start_attempt', 'outsider', 'cm', false];
        $rows[] = ['mod_elang_start_attempt', 'owner', 'foreigncm', false];
        foreach (['mod_elang_submit_response', 'mod_elang_request_hint'] as $function) {
            $rows[] = [$function, 'owner', 'ownattempt', true];
            $rows[] = [$function, 'other', 'ownattempt', false];
            $rows[] = [$function, 'teacher', 'ownattempt', false];
            $rows[] = [$function, 'owner', 'foreigngap', false];
            $rows[] = [$function, 'owner', 'finishedattempt', false];
        }
        $rows[] = ['mod_elang_finish_attempt', 'owner', 'ownattempt', true];
        $rows[] = ['mod_elang_finish_attempt', 'other', 'ownattempt', false];
        $rows[] = ['mod_elang_finish_attempt', 'teacher', 'ownattempt', false];
        // Finishing again is an idempotent replay (#42): allowed, and it changes nothing.
        $rows[] = ['mod_elang_finish_attempt', 'owner', 'finishedattempt', true];
        $rows[] = ['mod_elang_finish_attempt', 'other', 'finishedattempt', false];

        $authoring = [
            'mod_elang_get_version_content', 'mod_elang_preview_import', 'mod_elang_generate_rule_gaps',
            'mod_elang_save_draft_cues', 'mod_elang_save_draft_version', 'mod_elang_publish_version',
            'mod_elang_set_draft_media',
        ];
        foreach ($authoring as $function) {
            $rows[] = [$function, 'editor', 'draft', true];
            $rows[] = [$function, 'teacher', 'draft', false];
            $rows[] = [$function, 'owner', 'draft', false];
            $rows[] = [$function, 'outsider', 'draft', false];
            $rows[] = [$function, 'editor', 'foreigndraft', false];
        }
        $drafts = [
            'mod_elang_save_draft_cues', 'mod_elang_save_draft_version', 'mod_elang_publish_version', 'mod_elang_set_draft_media',
        ];
        foreach ($drafts as $function) {
            $rows[] = [$function, 'editor', 'published', false];
            $rows[] = [$function, 'editor', 'staledraft', false];
        }
        foreach (['mod_elang_save_draft_cues', 'mod_elang_save_draft_version'] as $function) {
            $rows[] = [$function, 'editor', 'regexdraft', false];
            $rows[] = [$function, 'regexauthor', 'regexdraft', true];
        }

        $named = [];
        foreach ($rows as $row) {
            $named[substr($row[0], 10) . ' ' . $row[1] . ' ' . $row[2] . ($row[3] ? ' allowed' : ' refused')] = $row;
        }

        return $named;
    }

    /**
     * Build the world every matrix row runs in.
     *
     * Course A holds activity E with a published version (one gap whose
     * solution is SECRET_SOLUTION) and a draft, the owner's attempt in progress
     * and the other learner's attempt with SECRET_RESPONSE recorded, and
     * activity G with the owner's finished attempt. Course B holds activity F
     * with a draft, which nobody in course A may author.
     *
     * @return \stdClass Users, ids and the draft revision
     */
    private function matrix_world(): \stdClass {
        global $DB;

        $gen = $this->getDataGenerator();
        /** @var \mod_elang_generator $generator */
        $generator = $gen->get_plugin_generator('mod_elang');
        $versions = new \mod_elang\local\domain\version_manager();
        $attempts = \mod_elang\local\domain\attempt_manager::create();

        $course = $gen->create_course();
        $foreigncourse = $gen->create_course();
        $world = (object) [
            'owner' => $gen->create_and_enrol($course, 'student'),
            'other' => $gen->create_and_enrol($course, 'student'),
            'teacher' => $gen->create_and_enrol($course, 'teacher'),
            'editor' => $gen->create_and_enrol($course, 'editingteacher'),
            'regexauthor' => $gen->create_and_enrol($course, 'manager'),
            'outsider' => $gen->create_user(),
        ];
        $gen->enrol_user($world->editor->id, $foreigncourse->id, 'student');

        $publish = function (\stdClass $elang, string $transcript, string $solution) use ($generator, $versions, $world) {
            $draft = $versions->create_draft((int) $elang->id, (int) $world->editor->id);
            $cue = $generator->create_cue(['versionid' => $draft->id, 'transcript' => $transcript]);
            $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => $solution, 'charstart' => 3]);
            $generator->create_gaphint(['gapid' => $gap->id, 'level' => 1, 'hinttype' => 'text', 'hinttext' => 'An animal']);
            $versions->publish((int) $draft->id, (int) $world->editor->id);
            return [$draft, $gap];
        };

        $elang = $generator->create_instance(['course' => $course->id]);
        [$published, $gap] = $publish($elang, 'Le ' . self::SECRET_SOLUTION . ' dort', self::SECRET_SOLUTION);
        $draft = $versions->create_draft((int) $elang->id, (int) $world->editor->id);

        $world->cmid = (int) get_coursemodule_from_instance('elang', $elang->id)->id;
        $world->publishedid = (int) $published->id;
        $world->draftid = (int) $draft->id;
        $world->draftrevision = (int) $DB->get_field('elang_version', 'revision', ['id' => $draft->id]);
        $world->gapid = (int) $gap->id;

        $world->ownattempt = (int) $attempts->start_attempt((int) $elang->id, (int) $world->owner->id, (int) $published->id)->id;
        $otherattempt = $attempts->start_attempt((int) $elang->id, (int) $world->other->id, (int) $published->id);
        $attempts->submit_response((int) $otherattempt->id, (int) $gap->id, self::SECRET_RESPONSE);
        $world->otherattempt = (int) $otherattempt->id;

        $practice = $generator->create_instance(['course' => $course->id]);
        [$practiceversion, $practicegap] = $publish($practice, 'Le chat dort', 'chat');
        $finished = $attempts->start_attempt((int) $practice->id, (int) $world->owner->id, (int) $practiceversion->id);
        $attempts->finish_attempt((int) $finished->id, \mod_elang\local\domain\learner_projection::for_attempt());
        $world->finishedattempt = (int) $finished->id;
        $world->foreigngapid = (int) $practicegap->id;

        $foreign = $generator->create_instance(['course' => $foreigncourse->id]);
        $publish($foreign, 'Le chien dort', 'chien');
        $world->foreigncmid = (int) get_coursemodule_from_instance('elang', $foreign->id)->id;
        $world->foreigndraftid = (int) $versions->create_draft((int) $foreign->id, (int) $world->editor->id)->id;

        return $world;
    }

    /**
     * The arguments of each web service in the matrix. A value starting with
     * "@" is filled in from the row's target (matrix_arguments()).
     */
    private const MATRIX_ARGUMENTS = [
        'mod_elang_get_attempt_exercise' => ['attemptid' => '@attempt'],
        'mod_elang_get_attempt_cues' => ['attemptid' => '@attempt', 'offset' => 0, 'limit' => 10],
        'mod_elang_get_attempt_state' => ['attemptid' => '@attempt'],
        'mod_elang_start_attempt' => ['cmid' => '@cm'],
        'mod_elang_submit_response' => ['attemptid' => '@attempt', 'gapid' => '@gap', 'responsetext' => 'wrong'],
        'mod_elang_request_hint' => ['attemptid' => '@attempt', 'gapid' => '@gap'],
        'mod_elang_finish_attempt' => ['attemptid' => '@attempt'],
        'mod_elang_get_version_content' => ['versionid' => '@version'],
        'mod_elang_preview_import' => [
            'versionid' => '@version', 'subtitles' => "WEBVTT\n\n00:00.000 --> 00:01.000\nHallo\n",
        ],
        'mod_elang_generate_rule_gaps' => [
            'versionid' => '@version', 'transcript' => 'Le chat dort', 'rule' => ['type' => 'words', 'words' => ['chat']],
        ],
        'mod_elang_save_draft_cues' => ['versionid' => '@version', 'expectedrevision' => '@revision', 'cues' => '@cues'],
        'mod_elang_save_draft_version' => ['versionid' => '@version', 'expectedrevision' => '@revision', 'cues' => '@cues'],
        'mod_elang_publish_version' => ['versionid' => '@version', 'expectedrevision' => '@revision'],
        'mod_elang_set_draft_media' => [
            'versionid' => '@version', 'expectedrevision' => '@revision', 'kind' => 'url',
            'url' => 'https://example.org/matrix.mp4',
        ],
    ];

    /**
     * The arguments of one matrix call.
     *
     * @param string $function The web service
     * @param string $target What the call aims at, as named in the provider
     * @param \stdClass $world The world from matrix_world()
     * @return array Arguments by name
     */
    private function matrix_arguments(string $function, string $target, \stdClass $world): array {
        $attempts = [
            'ownattempt' => $world->ownattempt,
            'otherattempt' => $world->otherattempt,
            'foreigngap' => $world->ownattempt,
            'finishedattempt' => $world->finishedattempt,
        ];
        $versions = [
            'draft' => $world->draftid,
            'staledraft' => $world->draftid,
            'regexdraft' => $world->draftid,
            'published' => $world->publishedid,
            'foreigndraft' => $world->foreigndraftid,
        ];
        // A stale revision is one the draft never had; a version that is no
        // draft (or not this activity's) is asked with revision 0, a real
        // token: the version check refuses it, not the token check (#43:
        // a negative token is refused as a parameter before anything else).
        $revisions = ['staledraft' => $world->draftrevision + 7, 'published' => 0, 'foreigndraft' => 0];
        $answers = $target === 'regexdraft' ? [['sortorder' => 1, 'answer' => 'ch.t', 'isregex' => 1]] : [];
        $values = [
            '@attempt' => $attempts[$target] ?? 0,
            // A finished attempt and a foreign gap are asked about the practice
            // exercise's gap, so the attempt state or the gap alone refuses them.
            '@gap' => in_array($target, ['foreigngap', 'finishedattempt'], true) ? $world->foreigngapid : $world->gapid,
            '@cm' => $target === 'foreigncm' ? $world->foreigncmid : $world->cmid,
            '@version' => $versions[$target] ?? 0,
            '@revision' => $revisions[$target] ?? $world->draftrevision,
            '@cues' => [[
                'cuekey' => 'matrixcue', 'sortorder' => 1, 'starttime' => 0, 'endtime' => 2000,
                'transcript' => 'Le chat dort', 'transcriptformat' => FORMAT_PLAIN,
                'gaps' => [[
                    'gapkey' => 'matrixgap', 'sortorder' => 1, 'charstart' => 3, 'charlength' => 4, 'solution' => 'chat',
                    'gradingalgorithm' => 'exact', 'maxlength' => 0, 'linkurl' => '', 'hints' => [], 'answers' => $answers,
                ]],
            ]],
        ];

        return array_map(
            static fn($value) => is_string($value) && array_key_exists($value, $values) ? $values[$value] : $value,
            self::MATRIX_ARGUMENTS[$function]
        );
    }

    /**
     * Everything a refused call must not have changed, as one fingerprint.
     *
     * @return string
     */
    private function state_fingerprint(): string {
        global $DB;

        $state = [];
        foreach (self::STATE_TABLES as $table) {
            $state[$table] = array_values($DB->get_records($table, null, 'id ASC'));
        }
        $state['files'] = array_values($DB->get_records(
            'files',
            ['component' => 'mod_elang'],
            'id ASC',
            'id, contenthash, filearea, itemid, filename'
        ));
        $state['grades'] = array_values($DB->get_records_sql(
            "SELECT gg.id, gg.userid, gg.rawgrade, gg.finalgrade
               FROM {grade_grades} gg
               JOIN {grade_items} gi ON gi.id = gg.itemid
              WHERE gi.itemmodule = 'elang'
           ORDER BY gg.id"
        ));

        return sha1(json_encode($state));
    }

    /**
     * Every row of the matrix, called the way a client calls it: through the
     * external API dispatcher, with a session key, as the named actor.
     *
     * An allowed call succeeds and hands a learner neither the solution nor
     * anybody else's answer. A refused call fails with a Moodle error, changes
     * no row of the plugin's tables, no file and no grade, and its error
     * carries neither secret either.
     *
     * @dataProvider authorization_matrix_provider
     * @param string $function The web service
     * @param string $actor Who calls it
     * @param string $target What it is called on
     * @param bool $allowed Whether the call must succeed
     * @return void
     */
    public function test_authorization_matrix(string $function, string $actor, string $target, bool $allowed): void {
        $this->resetAfterTest();
        // A refused write rolls back a real delegated transaction.
        $this->preventResetByRollback();

        $world = $this->matrix_world();
        $this->setUser($world->{$actor});
        $_POST['sesskey'] = sesskey();

        $before = $this->state_fingerprint();
        try {
            $response = external_api::call_external_function($function, $this->matrix_arguments($function, $target, $world));
        } finally {
            unset($_POST['sesskey']);
        }
        $after = $this->state_fingerprint();
        $payload = json_encode($response);

        $this->assertStringNotContainsString(self::SECRET_RESPONSE, $payload, "$function disclosed another learner's answer");
        if ($allowed) {
            $this->assertFalse($response['error'], "$function refused $actor on $target: " . $payload);
            if (strpos($function, 'mod_elang_get_attempt_') === 0 || $function === 'mod_elang_start_attempt') {
                $this->assertSame($before, $after, "$function is a read but changed stored state");
            }
            if ($target === 'finishedattempt') {
                $this->assertSame($before, $after, "$function replayed on a finished attempt changed stored state");
            }
            if (!in_array($actor, ['editor', 'regexauthor'], true)) {
                $this->assertStringNotContainsString(self::SECRET_SOLUTION, $payload, "$function disclosed the solution");
            }
        } else {
            $this->assertTrue($response['error'], "$function let $actor through on $target");
            $this->assertNotEmpty($response['exception']->errorcode);
            $this->assertSame($before, $after, "$function was refused but changed stored state");
            $this->assertStringNotContainsString(self::SECRET_SOLUTION, $payload, "$function's refusal disclosed the solution");
        }
    }

    /**
     * The matrix covers every declared web service, each with at least one
     * allowed and one refused row, so a function added later cannot ship
     * without its own rows.
     *
     * @return void
     */
    public function test_the_matrix_covers_every_service(): void {
        $outcomes = [];
        foreach (self::authorization_matrix_provider() as [$function, , , $allowed]) {
            $outcomes[$function][$allowed ? 'allowed' : 'refused'] = true;
        }
        foreach (array_keys($this->services()) as $name) {
            $this->assertArrayHasKey($name, $outcomes, "$name has no row in the authorization matrix");
            $this->assertArrayHasKey('allowed', $outcomes[$name], "$name has no allowed row");
            $this->assertArrayHasKey('refused', $outcomes[$name], "$name has no refused row");
        }
        $this->assertCount(14, $outcomes);
    }
}
