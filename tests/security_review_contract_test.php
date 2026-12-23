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
 * docs/dev/security-review.md stays true to the code (#47 AK4, DoD3, AK-PASS, DoD-PASS).
 *
 * Two claims of the review depend on what the production code contains, so
 * both are checked against it here: the threats section 4a excludes have no
 * sink in the code, and every use of a cryptographic primitive or a random
 * source is a row of the inventory in section 6 (and every row still has one).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class security_review_contract_test extends \basic_testcase {
    /** @var array Excluded threat => pattern of the sink it would need. */
    private const EXCLUDED_SINKS = [
        // The last alternative is the backtick operator, written as \x60.
        'command injection' => '~(?<![\w>:])(?:exec|shell_exec|system|passthru|proc_open|popen)\s*\(|\x60~',
        'deserialisation' => '~\bunserialize\s*\(~',
        'code injection' => '~(?<![\w>:])(?:eval|create_function)\s*\(|\b(?:include|require)(?:_once)?\s*\(?\s*\$(?!CFG->)~',
        'XML parsing' => '~\b(?:simplexml_\w+|DOMDocument|XMLReader|xml_parser_create)\b~',
        'server-side request' => '~\b(?:curl_\w+|download_file_content|fsockopen)\s*\(|file_get_contents\(\s*[\'"]https?:~',
        'open redirect' => '~redirect\(\s*(?:optional|required)_param~',
    ];

    /** @var string Calls of cryptographic primitives and random sources, in PHP and JavaScript. */
    private const CRYPTO = '~\b(?:hash|hash_init|hash_hmac|hash_equals|hash_file|sha1|md5|crc32|random_bytes|random_int|'
        . 'random_string|complex_random_string|uniqid|mt_rand|rand|openssl_\w+|sodium_\w+|password_hash|password_verify|'
        . 'sesskey|require_sesskey|confirm_sesskey)\s*\(|Math\.random\s*\(|crypto\.(?:subtle|getRandomValues|randomUUID)~';

    /**
     * The plugin root.
     *
     * @return string
     */
    private static function root(): string {
        return dirname(__DIR__);
    }

    /**
     * The production sources, repository-relative.
     *
     * @param string[] $extensions File extensions
     * @param string[] $directories Directories below the root to walk
     * @return string[]
     */
    private static function sources(array $extensions, array $directories): array {
        $root = self::root();
        $files = [];
        foreach ($directories as $directory) {
            if ($directory === '.') {
                $files = array_merge($files, array_map('basename', glob($root . '/*.php')));
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $directory));
            foreach ($iterator as $file) {
                if ($file->isFile() && in_array($file->getExtension(), $extensions, true)) {
                    $files[] = substr($file->getPathname(), strlen($root) + 1);
                }
            }
        }
        sort($files);

        return $files;
    }

    /**
     * Source text without PHP comments, so a word in a docblock is no finding.
     *
     * @param string $path Repository-relative path
     * @return string
     */
    private static function code(string $path): string {
        $source = file_get_contents(self::root() . '/' . $path);
        if (substr($path, -4) !== '.php') {
            return preg_replace('~/\*.*?\*/|//[^\n]*~s', '', $source);
        }
        $code = '';
        foreach (token_get_all($source) as $token) {
            if (!is_array($token) || !in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
                $code .= is_array($token) ? $token[1] : $token;
            }
        }

        return $code;
    }

    /**
     * The section of the review document from a heading to the next one of
     * the same level.
     *
     * @param string $heading The heading line, e.g. "## 6. "
     * @return string
     */
    private function section(string $heading): string {
        $document = self::root() . '/docs/dev/security-review.md';
        if (!is_readable($document)) {
            $this->markTestSkipped('docs/ is not part of a release archive');
        }
        $text = file_get_contents($document);
        $start = strpos($text, "\n" . $heading);
        $this->assertNotFalse($start, "security-review.md has no section $heading");
        $rest = substr($text, $start + 1);
        $end = strpos($rest, "\n## ", 3);

        return $end === false ? $rest : substr($rest, 0, $end);
    }

    /**
     * No production PHP file contains a sink of a threat the review excludes.
     *
     * @return void
     */
    public function test_excluded_sinks_are_absent(): void {
        $section = $this->section('## 4a. ');
        $files = self::sources(['php'], ['.', 'classes', 'db', 'backup', 'cli']);
        $this->assertContains('lib.php', $files);
        foreach ($files as $path) {
            $code = self::code($path);
            foreach (self::EXCLUDED_SINKS as $threat => $pattern) {
                $this->assertDoesNotMatchRegularExpression($pattern, $code, "$path: $threat is excluded in security-review.md 4a");
            }
        }
        $this->assertStringContainsString('Kommandoinjektion', $section);
    }

    /**
     * Every production file that calls a cryptographic primitive or a random
     * source is named in the inventory (section 6.1), and every file the
     * inventory names still does.
     *
     * @return void
     */
    public function test_every_crypto_use_is_inventoried(): void {
        $section = $this->section('## 6. ');
        $inventory = substr($section, 0, (int) strpos($section, '### 6.2'));
        $this->assertNotSame('', $inventory, 'security-review.md 6 has no subsection 6.1');

        $using = [];
        foreach (self::sources(['php', 'js', 'ts', 'tsx'], ['.', 'classes', 'db', 'backup', 'cli', 'amd/src', 'js/src']) as $path) {
            if (preg_match(self::CRYPTO, self::code($path))) {
                $using[] = $path;
            }
        }
        $this->assertContains('classes/local/domain/version_manager.php', $using);

        preg_match_all('~' . chr(96) . '((?:classes|amd/src|js/src|db|backup|cli)/[^' . chr(96) . ']+|[a-z_0-9]+\.php)' . chr(96)
            . '~', $inventory, $named);
        $named = array_values(array_unique($named[1]));
        foreach ($using as $path) {
            $this->assertContains($path, $named, "$path uses a cryptographic primitive or random source: list it in 6.1");
        }
        foreach ($named as $path) {
            $this->assertContains($path, $using, "security-review.md 6.1 names $path, which no longer uses one");
        }
    }

    /**
     * The release workflow signs what it publishes, as section 6.2 states.
     *
     * @return void
     */
    public function test_the_release_signature_is_where_the_review_says(): void {
        $section = $this->section('## 6. ');
        $workflow = self::root() . '/.github/workflows/release-artefact.yml';
        if (!is_readable($workflow)) {
            $this->markTestSkipped('.github/ is not part of a release archive');
        }
        $this->assertStringContainsString('release-artefact.yml', $section);
        $yaml = file_get_contents($workflow);
        $this->assertStringContainsString('cosign sign-blob', $yaml);
        $this->assertStringContainsString('cosign verify-blob', $yaml);
        $this->assertStringContainsString('actions/attest-build-provenance@', $yaml);
    }
}
