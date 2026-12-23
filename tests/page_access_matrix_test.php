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

/**
 * The page rows of the authorization matrix, requested as a browser would (#47 AK1, AK2, DoD1).
 *
 * docs/dev/authorization-matrix.md, section 2, names who may open each page
 * script and what each refused request must not do. Every row here runs the
 * real page script, unchanged except for the Moodle bootstrap line (the test
 * runner has already bootstrapped Moodle) and a final exit (which would end the
 * test runner), as the named person with the named parameters and request
 * method.
 *
 * An allowed request renders without an error and hands a learner neither the
 * solution nor another learner's answer, in the visible text, in hidden fields
 * or in the accessibility text of the page. A refused request ends in a Moodle
 * error before anything changes: no row of the plugin's tables, no file, no
 * grade, no plugin setting and no queued task differs afterwards, and neither
 * secret appears in the output or in the error, debug information included.
 *
 * Downloads (transcript formats, report dataformats) end the request when they
 * send; their refused rows are here, their bytes are tests/export_disclosure_test.php.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class page_access_matrix_test extends \advanced_testcase {
    /** @var string A gap's solution, a word found nowhere else. */
    private const SECRET_SOLUTION = 'qzsolutionword';

    /** @var string Another learner's typed answer, a word found nowhere else. */
    private const SECRET_RESPONSE = 'qzotheranswer';

    /** @var string[] Plugin tables a refused request must leave untouched. */
    private const STATE_TABLES = [
        'elang', 'elang_version', 'elang_cue', 'elang_gap', 'elang_gapanswer', 'elang_gaphint',
        'elang_attempt', 'elang_response',
    ];

    /**
     * One row per page, person, parameters and method.
     *
     * Targets: "cm" is the activity of course A, "foreigncm" the activity of
     * course B, "course" course A, "otherattempt" the other learner's attempt
     * in A, "foreignattempt" an attempt in B. Expected error codes are the ones
     * core and the plugin raise for that refusal.
     *
     * @return array Row name => [script, actor, parameters, method, expected error code or '' for allowed]
     */
    public static function page_provider(): array {
        $rows = [
            'view.php owner' => ['view.php', 'owner', ['id' => '@cm'], 'GET', ''],
            'view.php outsider' => ['view.php', 'outsider', ['id' => '@cm'], 'GET', 'redirecterrordetected'],
            'view.php owner foreigncm' => ['view.php', 'owner', ['id' => '@foreigncm'], 'GET', 'redirecterrordetected'],
            'index.php owner' => ['index.php', 'owner', ['id' => '@course'], 'GET', ''],
            'index.php outsider' => ['index.php', 'outsider', ['id' => '@course'], 'GET', 'redirecterrordetected'],
            'transcript.php teacher' => ['transcript.php', 'teacher', ['id' => '@cm'], 'GET', ''],
            'transcript.php owner closed' => ['transcript.php', 'owner', ['id' => '@cm'], 'GET', 'error_transcriptnotavailable'],
            'transcript.php outsider' => ['transcript.php', 'outsider', ['id' => '@cm'], 'GET', 'redirecterrordetected'],
            'report.php teacher' => ['report.php', 'teacher', ['id' => '@cm'], 'GET', ''],
            'report.php owner' => ['report.php', 'owner', ['id' => '@cm'], 'GET', 'nopermissions'],
            'report.php outsider' => ['report.php', 'outsider', ['id' => '@cm'], 'GET', 'redirecterrordetected'],
            'report.php teacher foreigncm' => ['report.php', 'teacher', ['id' => '@foreigncm'], 'GET', 'redirecterrordetected'],
            'report.php teacher detail' => ['report.php', 'teacher', ['id' => '@cm', 'attemptid' => '@otherattempt'], 'GET', ''],
            'report.php teacher foreign detail' => [
                'report.php', 'teacher', ['id' => '@cm', 'attemptid' => '@foreignattempt'], 'GET', 'invalidrecord',
            ],
            'report.php action=delete editingteacher confirmation' => [
                'report.php', 'editingteacher', ['id' => '@cm', 'action' => 'delete', 'attemptid' => '@otherattempt'], 'GET', '',
            ],
            'report.php action=delete editingteacher by GET' => [
                'report.php', 'editingteacher',
                ['id' => '@cm', 'action' => 'delete', 'attemptid' => '@otherattempt', 'confirm' => 1], 'GET', 'error_postrequired',
            ],
            'report.php action=delete teacher' => [
                'report.php', 'teacher',
                ['id' => '@cm', 'action' => 'delete', 'attemptid' => '@otherattempt', 'confirm' => 1], 'POST', 'nopermissions',
            ],
            'report.php action=delete editingteacher foreign attempt' => [
                'report.php', 'editingteacher',
                ['id' => '@cm', 'action' => 'delete', 'attemptid' => '@foreignattempt', 'confirm' => 1], 'POST', 'invalidrecord',
            ],
            'edit.php editingteacher' => ['edit.php', 'editingteacher', ['id' => '@cm'], 'GET', ''],
            'edit.php teacher' => ['edit.php', 'teacher', ['id' => '@cm'], 'GET', 'nopermissions'],
            'edit.php owner' => ['edit.php', 'owner', ['id' => '@cm'], 'GET', 'nopermissions'],
            'edit.php createdraft editingteacher by GET' => [
                'edit.php', 'editingteacher', ['id' => '@cm', 'createdraft' => 1], 'GET', 'error_postrequired',
            ],
            'edit.php createdraft teacher' => ['edit.php', 'teacher', ['id' => '@cm', 'createdraft' => 1], 'POST', 'nopermissions'],
            'media.php editingteacher' => ['media.php', 'editingteacher', ['id' => '@cm'], 'GET', ''],
            'media.php teacher' => ['media.php', 'teacher', ['id' => '@cm'], 'GET', 'nopermissions'],
            'media.php owner' => ['media.php', 'owner', ['id' => '@cm'], 'GET', 'nopermissions'],
            'admin_migrate_v1.php admin' => ['admin_migrate_v1.php', 'admin', [], 'GET', ''],
            'admin_migrate_v1.php manager' => ['admin_migrate_v1.php', 'manager', [], 'GET', 'accessdenied'],
            'admin_migrate_v1.php action=migrate admin confirmation' => [
                'admin_migrate_v1.php', 'admin', ['action' => 'migrate'], 'POST', '',
            ],
        ];
        foreach (['txt', 'pdf', 'docx', 'odt'] as $format) {
            $rows["transcript.php format=$format owner closed"] = [
                'transcript.php', 'owner', ['id' => '@cm', 'format' => $format], 'GET', 'error_transcriptnotavailable',
            ];
            $rows["transcript.php format=$format solution=1 owner closed"] = [
                'transcript.php', 'owner', ['id' => '@cm', 'format' => $format, 'solution' => 1], 'GET',
                'error_transcriptnotavailable',
            ];
            $rows["transcript.php format=$format outsider"] = [
                'transcript.php', 'outsider', ['id' => '@cm', 'format' => $format], 'GET', 'redirecterrordetected',
            ];
        }
        foreach (['csv', 'excel', 'ods', 'json', 'html', 'pdf'] as $dataformat) {
            $rows["report.php dataformat=$dataformat owner"] = [
                'report.php', 'owner', ['id' => '@cm', 'dataformat' => $dataformat], 'GET', 'nopermissions',
            ];
            $rows["report.php dataformat=$dataformat outsider"] = [
                'report.php', 'outsider', ['id' => '@cm', 'dataformat' => $dataformat], 'GET', 'redirecterrordetected',
            ];
        }
        foreach (['migrate', 'verify', 'approve', 'decommission', 'revokedecommission'] as $action) {
            $rows["admin_migrate_v1.php action=$action admin by GET"] = [
                'admin_migrate_v1.php', 'admin', ['action' => $action, 'confirm' => 1, 'elangid' => '@elangid'], 'GET',
                'error_postrequired',
            ];
            $rows["admin_migrate_v1.php action=$action manager"] = [
                'admin_migrate_v1.php', 'manager', ['action' => $action, 'confirm' => 1, 'elangid' => '@elangid'], 'POST',
                'accessdenied',
            ];
        }

        return $rows;
    }

    /**
     * Two courses, one activity each with a published exercise, and one
     * person per role the matrix names.
     *
     * Course A's activity keeps the transcript closed to learners (no
     * worksheet, solution never). Its gap's solution is SECRET_SOLUTION; the
     * owner has an attempt in progress, the other learner a finished one whose
     * answer is SECRET_RESPONSE. Course B has its own activity and attempt.
     *
     * @return \stdClass
     */
    private function world(): \stdClass {
        $gen = $this->getDataGenerator();
        /** @var \mod_elang_generator $generator */
        $generator = $gen->get_plugin_generator('mod_elang');
        $versions = new \mod_elang\local\domain\version_manager();
        $attempts = \mod_elang\local\domain\attempt_manager::create();

        $course = $gen->create_course();
        $foreigncourse = $gen->create_course();
        $messages = $this->redirectMessages();
        $world = (object) [
            'course' => $course,
            'owner' => $gen->create_and_enrol($course, 'student'),
            'other' => $gen->create_and_enrol($course, 'student'),
            'teacher' => $gen->create_and_enrol($course, 'teacher'),
            'editingteacher' => $gen->create_and_enrol($course, 'editingteacher'),
            'manager' => $gen->create_and_enrol($course, 'manager'),
            'outsider' => $gen->create_user(),
            'admin' => get_admin(),
        ];
        $foreignlearner = $gen->create_and_enrol($foreigncourse, 'student');
        $messages->close();

        $publish = function (int $courseid) use ($generator, $versions, $world): array {
            $elang = $generator->create_instance([
                'course' => $courseid, 'allowtranscriptdownload' => 0, 'solutionavailability' => 'never',
            ]);
            $draft = $versions->create_draft((int) $elang->id, (int) $world->editingteacher->id);
            $cue = $generator->create_cue(['versionid' => $draft->id, 'transcript' => 'Le ' . self::SECRET_SOLUTION . ' dort']);
            $gap = $generator->create_gap(['cueid' => $cue->id, 'solution' => self::SECRET_SOLUTION, 'charstart' => 3]);
            $versions->publish((int) $draft->id, (int) $world->editingteacher->id);
            return [$elang, $draft, $gap];
        };

        [$elang, $version, $gap] = $publish((int) $course->id);
        $attempts->start_attempt((int) $elang->id, (int) $world->owner->id, (int) $version->id);
        $other = $attempts->start_attempt((int) $elang->id, (int) $world->other->id, (int) $version->id);
        $attempts->submit_response((int) $other->id, (int) $gap->id, self::SECRET_RESPONSE);
        $attempts->finish_attempt((int) $other->id);

        [$foreign, $foreignversion, $foreigngap] = $publish((int) $foreigncourse->id);
        $foreignattempt = $attempts->start_attempt((int) $foreign->id, (int) $foreignlearner->id, (int) $foreignversion->id);
        $attempts->submit_response((int) $foreignattempt->id, (int) $foreigngap->id, self::SECRET_RESPONSE);

        $world->targets = [
            '@cm' => (int) $elang->cmid,
            '@foreigncm' => (int) $foreign->cmid,
            '@course' => (int) $course->id,
            '@otherattempt' => (int) $other->id,
            '@foreignattempt' => (int) $foreignattempt->id,
            '@elangid' => (int) $elang->id,
        ];

        return $world;
    }

    /**
     * Everything a request may change, as one fingerprint: the plugin's
     * tables, its files, its grades, its settings and its queued tasks.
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
        $state['config'] = $DB->get_records_menu('config_plugins', ['plugin' => 'mod_elang'], 'name ASC', 'name, value');
        $state['tasks'] = array_values($DB->get_records('task_adhoc', ['component' => 'mod_elang'], 'id ASC', 'id, classname'));

        return sha1(json_encode($state));
    }

    /**
     * Run one page script as a request and return what it printed and threw.
     *
     * The copy differs from the page in two lines only: the Moodle bootstrap
     * (already done by the test runner) becomes the declaration of the globals
     * it would have set up, and a top-level exit,
     * which would end the test runner, becomes the equivalent return of an
     * included file.
     *
     * @param string $script The page script at the plugin root
     * @param array $params Request parameters
     * @param string $method GET or POST (a POST carries a valid session key)
     * @return array [printed output, the Moodle exception or null]
     */
    private function request(string $script, array $params, string $method): array {
        global $CFG;

        $root = $CFG->dirroot . '/mod/elang';
        $source = file_get_contents($root . '/' . $script);
        $bootstrap = "require(__DIR__ . '/../../config.php');";
        $this->assertSame(1, substr_count($source, $bootstrap), "$script bootstraps Moodle differently");
        // What config.php establishes for a page: Moodle's globals in scope.
        $globals = 'global $CFG, $DB, $PAGE, $OUTPUT, $USER, $SITE, $COURSE, $SESSION;';
        $source = str_replace([$bootstrap, '__DIR__'], [$globals, var_export($root, true)], $source);
        $source = preg_replace('~^(\s*)exit;~m', '$1return;', $source);
        $copy = make_request_directory() . '/' . $script;
        file_put_contents($copy, $source);

        $_SERVER['REQUEST_METHOD'] = $method;
        if ($method === 'POST') {
            $_POST = $params + ['sesskey' => sesskey()];
        } else {
            $_GET = $params;
        }
        $error = null;
        ob_start();
        try {
            self::include_page($copy);
        } catch (\moodle_exception $e) {
            $error = $e;
        } finally {
            $output = ob_get_clean();
            $_GET = [];
            $_POST = [];
            unset($_SERVER['REQUEST_METHOD']);
        }

        return [$output, $error];
    }

    /**
     * Include a page script; its copy declares the globals itself.
     *
     * @param string $file The script
     * @return void
     */
    private static function include_page(string $file): void {
        include($file);
    }

    /**
     * Each page row: allowed requests render without disclosing the secrets,
     * refused ones fail with the expected Moodle error, disclose nothing and
     * change nothing.
     *
     * @dataProvider page_provider
     * @param string $script The page script
     * @param string $actor Who requests it
     * @param array $params Request parameters ("@" values are the world's targets)
     * @param string $method GET or POST
     * @param string $refusal The expected error code, or '' when the request is allowed
     * @return void
     */
    public function test_page(string $script, string $actor, array $params, string $method, string $refusal): void {
        $this->resetAfterTest();
        $world = $this->world();
        $params = array_map(static fn($value) => $world->targets[$value] ?? $value, $params);
        $this->setUser($world->{$actor});

        $before = $this->state_fingerprint();
        [$output, $error] = $this->request($script, $params, $method);
        $after = $this->state_fingerprint();
        $this->resetDebugging();

        $disclosed = $output . ($error ? $error->getMessage() . ' ' . $error->debuginfo : '');
        $this->assertSame($before, $after, "$script changed stored state for $actor");
        $this->assertStringNotContainsString(self::SECRET_RESPONSE, $this->without_allowed_detail($disclosed, $refusal, $params));
        if ($actor === 'owner' || $actor === 'outsider' || $refusal !== '') {
            $this->assertStringNotContainsString(self::SECRET_SOLUTION, $disclosed, "$script disclosed the solution to $actor");
        }
        if ($refusal === '') {
            $this->assertNull($error, "$script refused $actor: " . ($error ? $error->errorcode . ' ' . $error->debuginfo : ''));
            $this->assertNotSame('', $output);
        } else {
            $this->assertNotNull($error, "$script let $actor through");
            $this->assertSame($refusal, $error->errorcode, "$script refused $actor for another reason: " . $error->debuginfo);
        }
    }

    /**
     * The output without the one legitimate place another learner's answer
     * appears: the attempt detail a teacher was allowed to open.
     *
     * @param string $disclosed Everything the request returned
     * @param string $refusal The expected error code, '' for allowed
     * @param array $params The request parameters
     * @return string
     */
    private function without_allowed_detail(string $disclosed, string $refusal, array $params): string {
        if ($refusal === '' && !empty($params['attemptid']) && empty($params['action'])) {
            return str_replace(self::SECRET_RESPONSE, '', $disclosed);
        }
        return $disclosed;
    }

    /**
     * The two administration pages of the plugin, per person.
     *
     * @return array Row name => [admin section, actor, allowed]
     */
    public static function admin_page_provider(): array {
        $rows = [];
        foreach (['modsettingelang', 'elangmigratev1'] as $section) {
            foreach (['admin' => true, 'manager' => false, 'editingteacher' => false, 'owner' => false] as $actor => $allowed) {
                $rows["$section $actor"] = [$section, $actor, $allowed];
            }
        }

        return $rows;
    }

    /**
     * settings.php and the migration page are site administration: only a
     * site administrator reaches them, a course manager does not.
     *
     * @dataProvider admin_page_provider
     * @param string $section The admin tree section settings.php adds
     * @param string $actor Who asks
     * @param bool $allowed Whether they may open it
     * @return void
     */
    public function test_admin_page(string $section, string $actor, bool $allowed): void {
        global $CFG;
        require_once($CFG->libdir . '/adminlib.php');

        $this->resetAfterTest();
        $world = $this->world();
        $this->setAdminUser();
        $page = \admin_get_root(true, true)->locate($section);
        $this->assertNotNull($page, "$section is not in the administration tree");
        $this->setUser($world->{$actor});
        $this->assertSame($allowed, $page->check_access(), "$section for $actor");
    }

    /**
     * Adding an activity, per course role.
     *
     * @return array Row name => [role, allowed]
     */
    public static function add_instance_provider(): array {
        return [
            'editingteacher' => ['editingteacher', true],
            'manager' => ['manager', true],
            'teacher' => ['teacher', false],
            'owner' => ['owner', false],
            'outsider' => ['outsider', false],
        ];
    }

    /**
     * mod/elang:addinstance, which core's course/modedit.php checks in the
     * course context before mod_form.php is shown, is held by exactly the
     * roles the matrix names.
     *
     * @dataProvider add_instance_provider
     * @param string $actor Who asks
     * @param bool $allowed Whether they may add the activity
     * @return void
     */
    public function test_adding_an_activity(string $actor, bool $allowed): void {
        $this->resetAfterTest();
        $world = $this->world();

        $context = \context_course::instance((int) $world->course->id);
        $this->assertSame($allowed, has_capability('mod/elang:addinstance', $context, $world->{$actor}));
    }

    /**
     * The scripts at the plugin root that core includes rather than a browser requests.
     *
     * lib.php has no MOODLE_INTERNAL guard on purpose (its header says why):
     * it only declares functions and one constant, so requesting it runs nothing.
     *
     * @return array Row name => [script, symbol it declares inside Moodle, behaviour outside Moodle]
     */
    public static function library_script_provider(): array {
        return [
            'lib.php' => ['lib.php', 'function:elang_supports', 'declarations'],
            'version.php' => ['version.php', 'plugin:mod_elang', 'guard'],
            'settings.php' => ['settings.php', 'guard', 'guard'],
            'mod_form.php' => ['mod_form.php', 'class:mod_elang_mod_form', 'guard'],
        ];
    }

    /**
     * Inside Moodle, a library script declares what core includes it for.
     *
     * @dataProvider library_script_provider
     * @param string $script The script
     * @param string $declares What it declares
     * @param string $outside How it behaves outside Moodle (test_library_script_outside_moodle)
     * @return void
     */
    public function test_library_script_inside_moodle(string $script, string $declares, string $outside): void {
        global $CFG;

        $path = $CFG->dirroot . '/mod/elang/' . $script;
        $this->assertContains($outside, ['guard', 'declarations']);
        [$kind, $name] = array_pad(explode(':', $declares, 2), 2, '');
        if ($kind === 'function') {
            require_once($path);
            $this->assertTrue(function_exists($name));
        } else if ($kind === 'class') {
            require_once($CFG->dirroot . '/course/moodleform_mod.php');
            require_once($path);
            $this->assertTrue(class_exists($name));
        } else if ($kind === 'plugin') {
            $plugin = new \stdClass();
            include($path);
            $this->assertSame($name, $plugin->component);
        } else {
            // The administration tree includes settings.php (test_admin_page).
            $this->assertStringContainsString("defined('MOODLE_INTERNAL') || die();", file_get_contents($path));
        }
    }

    /**
     * Requested directly, outside Moodle, a library script prints nothing and
     * does nothing: a guarded one stops at its MOODLE_INTERNAL guard (not even
     * the marker after the include is reached), lib.php only declares (the
     * marker is all there is). Any top-level code that needed Moodle would
     * show up here as a PHP error.
     *
     * @dataProvider library_script_provider
     * @param string $script The script
     * @param string $declares What it declares inside Moodle
     * @param string $outside guard or declarations
     * @return void
     */
    public function test_library_script_outside_moodle(string $script, string $declares, string $outside): void {
        global $CFG;

        $path = $CFG->dirroot . '/mod/elang/' . $script;
        $code = 'include ' . var_export($path, true) . '; echo "REACHED";';
        $output = [];
        $status = -1;
        exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=1 -r ' . escapeshellarg($code) . ' 2>&1', $output, $status);
        $this->assertSame(0, $status, implode("\n", $output));
        $this->assertSame($outside === 'guard' ? [] : ['REACHED'], $output, "$script ran outside Moodle");
        $this->assertNotSame('', $declares);
    }
}
