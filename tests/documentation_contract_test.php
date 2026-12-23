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
 * The developer documents that describe the plugin's interfaces name what the
 * code really declares (#47 AK1, AK-BL2-1).
 *
 * docs/dev/authorization-matrix.md must have a row for every entry point, and
 * docs/dev/external-interfaces.md (#56) must list every top-level parameter
 * and return field of every web service. Both documents are development
 * material and not part of a release archive (.gitattributes); without them
 * there is nothing to compare, and the test says so.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class documentation_contract_test extends \advanced_testcase {
    /**
     * docs/dev/authorization-matrix.md names every web service, page script,
     * served file area, transcript format, task and command-line script the
     * code declares, so a new entry point cannot ship without a row.
     *
     * The document is development material and not part of a release archive
     * (.gitattributes); without it there is nothing to compare.
     *
     * @return void
     */
    public function test_the_matrix_document_names_every_entry_point(): void {
        global $CFG;

        $root = $CFG->dirroot . '/mod/elang';
        $document = $root . '/docs/dev/authorization-matrix.md';
        if (!is_readable($document)) {
            $this->markTestSkipped('docs/ is not part of a release archive');
        }
        $text = file_get_contents($document);
        require_once($root . '/lib.php');

        $functions = [];
        require($root . '/db/services.php');
        $names = array_keys($functions);
        $names = array_merge($names, array_map('basename', glob($root . '/*.php')));
        $names = array_merge($names, array_map(static fn($p) => 'cli/' . basename($p), glob($root . '/cli/*.php')));
        $names = array_merge($names, array_map(static fn($p) => basename($p, '.php'), glob($root . '/classes/task/*.php')));
        $names = array_merge($names, array_keys(elang_get_file_areas(null, null, null)));
        $names = array_merge($names, ['format=txt', 'format=pdf', 'format=docx', 'format=odt', 'dataformat']);

        foreach ($names as $name) {
            // Each name appears as inline code; chr(96) is the backtick.
            $this->assertStringContainsString(chr(96) . $name . chr(96), $text, "$name has no row in the authorization matrix");
        }
    }

    /**
     * docs/dev/external-interfaces.md (#56) lists, for every web service, each
     * top-level parameter and return field the function really declares, so
     * the published interface cannot drift from the code (#47 AK-BL2-1).
     *
     * @return void
     */
    public function test_the_interface_reference_matches_the_services(): void {
        global $CFG;

        $root = $CFG->dirroot . '/mod/elang';
        $document = $root . '/docs/dev/external-interfaces.md';
        if (!is_readable($document)) {
            $this->markTestSkipped('docs/ is not part of a release archive');
        }
        $text = file_get_contents($document);
        $tick = chr(96);

        $functions = [];
        require($root . '/db/services.php');
        foreach ($functions as $name => $definition) {
            $section = $this->section($text, $name);
            foreach ($this->declared_fields($definition['classname']) as $field) {
                $this->assertStringContainsString(
                    '| ' . $tick . $field . $tick . ' |',
                    $section,
                    "$name: $field is not listed in external-interfaces.md"
                );
            }
        }
    }

    /**
     * The part of external-interfaces.md about one web service.
     *
     * @param string $text The document
     * @param string $name The web service
     * @return string From its heading to the next heading
     */
    private function section(string $text, string $name): string {
        $heading = '### ' . chr(96) . $name . chr(96);
        $start = strpos($text, $heading);
        $this->assertNotFalse($start, "$name has no section in external-interfaces.md");
        preg_match('~\n#{2,3} ~', $text, $match, PREG_OFFSET_CAPTURE, $start + strlen($heading));

        return isset($match[0]) ? substr($text, $start, $match[0][1] - $start) : substr($text, $start);
    }

    /**
     * The top-level parameter and return fields a web service declares; the
     * members of a grouped parameter as parent.member.
     *
     * @param string $class The external function class
     * @return string[]
     */
    private function declared_fields(string $class): array {
        $fields = [];
        foreach ($class::execute_parameters()->keys as $key => $description) {
            $fields[] = $key;
            if ($description instanceof \core_external\external_single_structure) {
                foreach (array_keys($description->keys) as $member) {
                    $fields[] = $key . '.' . $member;
                }
            }
        }
        $returns = $class::execute_returns();
        if ($returns instanceof \core_external\external_single_structure) {
            $fields = array_merge($fields, array_keys($returns->keys));
        }

        return $fields;
    }
}
