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
 * Every page and web service is classified, and every classified mutation is
 * guarded — a new entry point, or a guard removed from an existing one, fails
 * here before it ships. The HTTP behaviour itself is exercised by
 * tests/behat/write_entry_points.feature; the inventory is
 * docs/dev/write-entry-points.md.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class write_entry_points_test extends \basic_testcase {
    /** @var array Page script => how its writes are guarded ('none' for read-only). */
    private const PAGES = [
        'view.php' => 'none',
        'index.php' => 'none',
        'transcript.php' => 'none',
        'report.php' => 'post',
        'edit.php' => 'post',
        'admin_migrate_v1.php' => 'post',
        'media.php' => 'moodleform',
        'mod_form.php' => 'core',
        'settings.php' => 'core',
        'lib.php' => 'library',
        'version.php' => 'library',
    ];

    /** @var string[] Calls that change exercise, attempt or migration state. */
    private const MUTATIONS = [
        'get_or_create_draft', 'create_draft', 'set_draft_media', 'set_activity_media', 'save_draft_', '->publish(',
        'delete_attempt',
        'start_attempt', 'finish_attempt', 'submit_response', 'request_hint', 'v1_signoff::approve',
        'v1_signoff::record_verification', 'v1_decommissioner::approve', 'v1_decommissioner::revoke',
        'migrate_v1_activities_task::queue', 'elang_update_grades',
    ];

    /** @var array Web service => read or write, as declared. */
    private const SERVICES = [
        'mod_elang_get_attempt_exercise' => 'read', 'mod_elang_get_attempt_cues' => 'read',
        'mod_elang_get_attempt_state' => 'read', 'mod_elang_start_attempt' => 'write',
        'mod_elang_submit_response' => 'write', 'mod_elang_request_hint' => 'write',
        'mod_elang_finish_attempt' => 'write', 'mod_elang_save_draft_cues' => 'write',
        'mod_elang_save_draft_version' => 'write', 'mod_elang_publish_version' => 'write',
        'mod_elang_set_draft_media' => 'write', 'mod_elang_get_version_content' => 'read',
        'mod_elang_preview_import' => 'read', 'mod_elang_generate_rule_gaps' => 'read',
    ];

    /**
     * The plugin root.
     *
     * @return string
     */
    private static function root(): string {
        return dirname(__DIR__);
    }

    /**
     * Every page script at the plugin root is classified.
     *
     * @return void
     */
    public function test_every_page_is_classified(): void {
        $pages = array_map('basename', glob(self::root() . '/*.php'));
        sort($pages);
        $known = array_keys(self::PAGES);
        sort($known);
        $this->assertSame($known, $pages, 'A page script was added or removed: classify it here and in the inventory.');
    }

    /**
     * Read-only pages call nothing that changes state; POST pages refuse
     * anything but a POST with a session key before they change anything.
     *
     * @return void
     */
    public function test_pages_guard_their_mutations(): void {
        foreach (self::PAGES as $page => $guard) {
            $source = file_get_contents(self::root() . '/' . $page);
            if ($guard === 'none') {
                foreach (self::MUTATIONS as $call) {
                    $this->assertStringNotContainsString($call, $source, "$page is read-only but calls $call");
                }
            } else if ($guard === 'post') {
                $guardat = strpos($source, 'elang_require_post()');
                $this->assertNotFalse($guardat, "$page changes state without elang_require_post()");
                $this->assertStringNotContainsString("'sesskey' => sesskey()", $source, "$page puts a session key in a URL");
                foreach (self::MUTATIONS as $call) {
                    $first = strpos($source, $call);
                    if ($first !== false) {
                        $this->assertGreaterThan($guardat, $first, "$page calls $call before its POST guard");
                    }
                }
            } else if ($guard === 'moodleform') {
                $dataat = strpos($source, '->get_data()');
                $this->assertNotFalse($dataat, "$page writes outside its form submission");
                foreach (['set_activity_media'] as $call) {
                    $first = strpos($source, $call);
                    $this->assertNotFalse($first);
                    $this->assertGreaterThan($dataat, $first, "$page calls $call before the form was submitted");
                }
            }
        }
    }

    /**
     * The POST guard refuses GET and HEAD before looking at the session key.
     *
     * @return void
     */
    public function test_the_post_guard_refuses_other_methods(): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/elang/lib.php');
        $saved = $_SERVER['REQUEST_METHOD'] ?? null;
        try {
            foreach (['GET', 'HEAD', 'PUT', ''] as $method) {
                $_SERVER['REQUEST_METHOD'] = $method;
                try {
                    elang_require_post();
                    $this->fail("$method was let through");
                } catch (\moodle_exception $e) {
                    $this->assertSame('error_postrequired', $e->errorcode, $method);
                }
            }
            $_SERVER['REQUEST_METHOD'] = 'POST';
            try {
                elang_require_post();
                $this->fail('A POST without a session key was let through');
            } catch (\moodle_exception $e) {
                $this->assertContains($e->errorcode, ['missingparam', 'invalidsesskey']);
            }
        } finally {
            if ($saved === null) {
                unset($_SERVER['REQUEST_METHOD']);
            } else {
                $_SERVER['REQUEST_METHOD'] = $saved;
            }
        }
    }

    /**
     * Every web service is classified, and its declared type matches.
     *
     * @return void
     */
    public function test_every_service_is_classified(): void {
        $functions = [];
        require(self::root() . '/db/services.php');
        $declared = array_map(static fn($definition) => $definition['type'], $functions);
        ksort($declared);
        $known = self::SERVICES;
        ksort($known);
        $this->assertSame($known, $declared);
        foreach ($functions as $name => $definition) {
            $this->assertTrue($definition['ajax'] ?? false, "$name must go through core's AJAX session-key check");
        }
    }
}
