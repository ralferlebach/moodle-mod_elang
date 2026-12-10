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

namespace mod_elang;

use mod_elang\local\domain\version_manager;

/**
 * The authorization matrix outside the web services (#47 AK1, DoD1).
 *
 * docs/dev/authorization-matrix.md lists who may do what on every page, served
 * file, export, task and privileged action. The web services are walked row by
 * row in tests/external/security_contract_test.php; this covers the role
 * defaults the matrix is built on, the served-file decision for every version
 * state, the worksheet and solution decision per role and activity setting,
 * and the administration page. The reconcile task is
 * tests/task/reconcile_learner_task_test.php; that the document names every
 * entry point is tests/documentation_contract_test.php. The HTTP behaviour of
 * the page actions (method, session key, wrong role, database before and
 * after) is tests/behat/write_entry_points.feature.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::mod_elang_pluginfile
 * @covers     ::elang_can_export_worksheet
 * @covers     ::elang_can_export_solution
 * @covers     \mod_elang\local\domain\version_manager
 */
final class authorization_matrix_test extends \advanced_testcase {
    /** @var array Capability => roles that hold it by default, as the matrix document states. */
    private const ROLE_DEFAULTS = [
        'mod/elang:view' => ['student', 'teacher', 'editingteacher', 'manager'],
        'mod/elang:attempt' => ['student'],
        'mod/elang:manage' => ['editingteacher', 'manager'],
        'mod/elang:useregex' => ['manager'],
        'mod/elang:viewreports' => ['teacher', 'editingteacher', 'manager'],
        'mod/elang:exportreports' => ['teacher', 'editingteacher', 'manager'],
        'mod/elang:deleteattempts' => ['editingteacher', 'manager'],
        'mod/elang:exporttranscript' => ['student', 'teacher', 'editingteacher', 'manager'],
        'mod/elang:exportsolution' => ['teacher', 'editingteacher', 'manager'],
    ];

    /** @var string[] The course roles the matrix distinguishes. */
    private const ROLES = ['student', 'teacher', 'editingteacher', 'manager'];

    /**
     * One activity in one course, with a user per role and one outsider.
     *
     * @return \stdClass
     */
    private function world(): \stdClass {
        $gen = $this->getDataGenerator();
        $course = $gen->create_course();
        /** @var \mod_elang_generator $generator */
        $generator = $gen->get_plugin_generator('mod_elang');
        $elang = $generator->create_instance(['course' => $course->id]);
        $world = (object) [
            'course' => $course,
            'elang' => $elang,
            'cm' => get_coursemodule_from_instance('elang', $elang->id),
            'context' => \context_module::instance((int) $elang->cmid),
            'outsider' => $gen->create_user(),
        ];
        // Enrolment may send a welcome message; delivering it sets up the page
        // theme, after which serving a file could no longer set the course.
        // The messages are not what this test is about.
        $messages = $this->redirectMessages();
        foreach (self::ROLES as $role) {
            $world->{$role} = $gen->create_and_enrol($course, $role);
        }
        $messages->close();

        return $world;
    }

    /**
     * The role defaults, one row per capability and role.
     *
     * @return array
     */
    public static function role_default_provider(): array {
        $rows = [];
        foreach (self::ROLE_DEFAULTS as $capability => $holders) {
            foreach (self::ROLES as $role) {
                $rows["$capability $role"] = [$capability, $role, in_array($role, $holders, true)];
            }
        }

        return $rows;
    }

    /**
     * The roles hold exactly the capabilities the matrix document says, in the
     * activity's context; nobody outside the course holds any.
     *
     * @dataProvider role_default_provider
     * @param string $capability The capability
     * @param string $role The course role
     * @param bool $held Whether the role holds it by default
     * @return void
     */
    public function test_role_defaults(string $capability, string $role, bool $held): void {
        $this->resetAfterTest();
        $world = $this->world();

        $this->assertSame($held, has_capability($capability, $world->context, $world->{$role}));
        $this->assertFalse(has_capability($capability, $world->context, $world->outsider));
    }

    /**
     * The matrix document states the same defaults as db/access.php.
     *
     * @return void
     */
    public function test_role_defaults_match_access_php(): void {
        global $CFG;

        $capabilities = [];
        require($CFG->dirroot . '/mod/elang/db/access.php');
        foreach (self::ROLE_DEFAULTS as $capability => $holders) {
            $this->assertArrayHasKey($capability, $capabilities);
            $declared = array_keys(array_filter($capabilities[$capability]['archetypes'] ?? [], fn($p) => $p === CAP_ALLOW));
            sort($declared);
            $expected = $holders;
            sort($expected);
            $this->assertSame($expected, $declared, $capability);
        }
        // Every capability of db/access.php has its row; addinstance is a
        // course-level capability and is checked by core's course/modedit.php.
        $inmatrix = array_keys(self::ROLE_DEFAULTS);
        $declared = array_values(array_diff(array_keys($capabilities), ['mod/elang:addinstance']));
        sort($inmatrix);
        sort($declared);
        $this->assertSame($declared, $inmatrix, 'every capability of db/access.php is in the matrix');
    }

    /**
     * Served files: who may receive a version's media or poster.
     *
     * @return array Row name => [actor, version, allowed]
     */
    public static function served_file_provider(): array {
        $rows = [];
        $rule = [
            // Version state => roles that may receive it (managers of the activity: every version).
            'published' => ['student', 'teacher', 'editingteacher', 'manager'],
            'draft' => ['editingteacher', 'manager'],
            'archivedpinned' => ['student', 'editingteacher', 'manager'],
            'archivedother' => ['editingteacher', 'manager'],
            'foreign' => [],
        ];
        foreach ($rule as $version => $allowed) {
            foreach (array_merge(self::ROLES, ['outsider']) as $actor) {
                $rows["$actor $version"] = [$actor, $version, in_array($actor, $allowed, true)];
            }
        }

        return $rows;
    }

    /**
     * A version's files reach exactly the people the matrix names. Refused
     * requests are asked of the real pluginfile callback, which must decline
     * before anything is sent; allowed ones are asked of the decision it uses,
     * because sending a file ends the request (the serving itself runs in the
     * browser tests).
     *
     * @dataProvider served_file_provider
     * @param string $actor Who asks
     * @param string $versionkey Which version
     * @param bool $allowed Whether the file may be served
     * @return void
     */
    public function test_served_files(string $actor, string $versionkey, bool $allowed): void {
        $this->resetAfterTest();
        $world = $this->world();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');

        $versions = [
            'archivedpinned' => $generator->create_version(['elangid' => $world->elang->id, 'status' => 'archived']),
            'archivedother' => $generator->create_version(['elangid' => $world->elang->id, 'status' => 'archived']),
            'published' => $generator->create_version(['elangid' => $world->elang->id, 'status' => 'published']),
            'draft' => $generator->create_version(['elangid' => $world->elang->id, 'status' => 'draft']),
        ];
        $other = $generator->create_instance(['course' => $world->course->id]);
        $versions['foreign'] = $generator->create_version(['elangid' => $other->id, 'status' => 'published']);
        // The student's own attempt pins the first archived version.
        $GLOBALS['DB']->insert_record('elang_attempt', (object) [
            'elangid' => $world->elang->id, 'versionid' => $versions['archivedpinned']->id, 'userid' => $world->student->id,
            'attemptnumber' => 1, 'state' => 'finished', 'totalgaps' => 0, 'answeredgaps' => 0, 'exactgaps' => 0,
            'correctgaps' => 0, 'hintedgaps' => 0, 'score' => 0, 'timestart' => time(), 'timemodified' => time(),
        ]);
        $version = $versions[$versionkey];
        foreach (['media', 'poster'] as $area) {
            get_file_storage()->create_file_from_string([
                'contextid' => $world->context->id, 'component' => 'mod_elang', 'filearea' => $area,
                'itemid' => (int) $version->id, 'filepath' => '/', 'filename' => $area === 'media' ? 'clip.mp4' : 'p.png',
            ], 'bytes');
        }

        $user = $world->{$actor};
        $this->setUser($user);
        if ($actor !== 'outsider') {
            // Somebody outside the course never reaches this decision: the
            // callback's require_login() turns them away first (below).
            $decision = version_manager::user_can_access_version_file(
                (int) $version->id,
                (int) $world->elang->id,
                $world->context,
                (int) $user->id
            );
            $this->assertSame($allowed, $decision);
        }

        if (!$allowed) {
            foreach (['media' => 'clip.mp4', 'poster' => 'p.png'] as $area => $file) {
                try {
                    $served = mod_elang_pluginfile(
                        get_course($world->course->id),
                        $world->cm,
                        $world->context,
                        $area,
                        [(int) $version->id, $file],
                        false
                    );
                    $this->assertNotSame('outsider', $actor, 'somebody outside the course got past require_login()');
                    $this->assertFalse($served, "$area of a $versionkey version was served to $actor");
                } catch (\moodle_exception $e) {
                    // The require_login() call sends an outsider to the enrolment page;
                    // under PHPUnit that redirect surfaces as an exception.
                    $this->assertSame('outsider', $actor, "$actor was refused by an exception: " . $e->getMessage());
                }
            }
        }
    }

    /**
     * File areas the callback does not own, and files the media policy would
     * not deliver, are refused even to a manager.
     *
     * @return void
     */
    public function test_unknown_areas_and_unservable_files_are_refused(): void {
        $this->resetAfterTest();
        $world = $this->world();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $version = $generator->create_version(['elangid' => $world->elang->id, 'status' => 'published']);
        get_file_storage()->create_file_from_string([
            'contextid' => $world->context->id, 'component' => 'mod_elang', 'filearea' => 'media',
            'itemid' => (int) $version->id, 'filepath' => '/', 'filename' => 'page.html',
        ], '<html><script>alert(1)</script></html>');
        $this->setUser($world->manager);

        foreach ([['intro', 'x.png'], ['content', 'x.png'], ['media', 'page.html']] as [$area, $file]) {
            $this->assertFalse(mod_elang_pluginfile(
                get_course($world->course->id),
                $world->cm,
                $world->context,
                $area,
                [(int) $version->id, $file],
                false
            ), "$area/$file was served");
        }
    }

    /**
     * The transcript exports per role and activity setting.
     *
     * @return array Row name => [role, allowtranscriptdownload, solutionavailability, worksheet, solution]
     */
    public static function transcript_export_provider(): array {
        $rows = [];
        foreach ([0, 1] as $download) {
            foreach (['never', 'always'] as $availability) {
                foreach (self::ROLES as $role) {
                    $staff = $role !== 'student';
                    $rows["$role download=$download solution=$availability"] = [
                        $role, $download, $availability,
                        $staff || $download === 1,
                        $staff || $availability === 'always',
                    ];
                }
                $rows["outsider download=$download solution=$availability"] = ['outsider', $download, $availability, false, false];
            }
        }

        return $rows;
    }

    /**
     * transcript.php streams the worksheet and the solution only to those the
     * matrix names. The after-submission and final-release rules are the
     * matrix of tests/local/domain/attempt_policy_test.php.
     *
     * @dataProvider transcript_export_provider
     * @param string $role Who asks
     * @param int $download The allowtranscriptdownload setting
     * @param string $availability The solutionavailability setting
     * @param bool $worksheet Whether the worksheet may be downloaded
     * @param bool $solution Whether the solution may be downloaded
     * @return void
     */
    public function test_transcript_exports(
        string $role,
        int $download,
        string $availability,
        bool $worksheet,
        bool $solution
    ): void {
        $this->resetAfterTest();
        $world = $this->world();
        /** @var \mod_elang_generator $generator */
        $generator = $this->getDataGenerator()->get_plugin_generator('mod_elang');
        $versions = new version_manager();
        $draft = $versions->create_draft((int) $world->elang->id, (int) $world->editingteacher->id);
        $cue = $generator->create_cue(['versionid' => $draft->id, 'transcript' => 'Le chat dort']);
        $generator->create_gap(['cueid' => $cue->id, 'solution' => 'chat', 'charstart' => 3]);
        $versions->publish((int) $draft->id, (int) $world->editingteacher->id);
        $elang = $world->elang;
        $elang->allowtranscriptdownload = $download;
        $elang->solutionavailability = $availability;
        $user = (int) $world->{$role}->id;

        $this->assertSame($worksheet, elang_can_export_worksheet($elang, $world->context, $user));
        $this->assertSame($solution, elang_can_export_solution($elang, $world->context, $user));
    }

    /**
     * The migration page is site administration: moodle/site:config, which no
     * course role carries.
     *
     * @return void
     */
    public function test_the_migration_page_is_site_administration(): void {
        $this->resetAfterTest();
        $world = $this->world();

        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        // The tree is built for whoever asks; settings.php adds the page for
        // site administrators.
        $this->setAdminUser();
        $page = \admin_get_root(true, true)->locate('elangmigratev1');
        $this->assertInstanceOf(\admin_externalpage::class, $page);
        $this->assertSame(['moodle/site:config'], (array) $page->req_capability);
        $this->assertTrue($page->check_access());
        foreach (self::ROLES as $role) {
            $this->setUser($world->{$role});
            $this->assertFalse($page->check_access(), "$role reached the migration page");
        }
    }
}
