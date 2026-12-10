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
 * The language contract between the code and the packs, beyond key parity (#46).
 *
 * lang_strings_test checks the packs against each other: same keys, same
 * placeholders, nothing declared twice. This checks the packs against the
 * code that asks for them and against the rules docs/dev/terminology.md sets:
 * every identifier named in the code exists, every string the editor and the
 * player read is actually loaded first, English counts never need a plural
 * form, rejected terms stay out of visible text, and only English ships.
 *
 * The scan for literals that bypass the Language API altogether is
 * tools/i18n_scan.php; it needs no Moodle and runs in CI before PHPUnit.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @coversNothing
 */
final class lang_contract_test extends \basic_testcase {
    /**
     * The identifiers declared in one language file.
     *
     * @param string $lang The language directory
     * @return array The identifiers
     */
    private function declared(string $lang): array {
        global $CFG;

        $source = file_get_contents($CFG->dirroot . '/mod/elang/lang/' . $lang . '/elang.php');
        preg_match_all('~^\$string\[\'([^\']+)\'\]~m', $source, $matches);

        return $matches[1];
    }

    /**
     * The strings of one language file, as PHP itself sees them.
     *
     * @param string $lang
     * @return array Identifier => text
     */
    private function values(string $lang): array {
        global $CFG;

        $load = static function (string $path): array {
            $string = [];
            require($path);

            return $string;
        };

        return $load($CFG->dirroot . '/mod/elang/lang/' . $lang . '/elang.php');
    }

    /**
     * Every runtime source file of this plugin, excluding generated and vendored code.
     *
     * @return array Absolute paths
     */
    private function sources(): array {
        global $CFG;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($CFG->dirroot . '/mod/elang', \FilesystemIterator::SKIP_DOTS)
        );
        $files = [];
        foreach ($iterator as $file) {
            $path = str_replace('\\', '/', $file->getPathname());
            if (preg_match('~/(node_modules|amd/build|js/vendor|\.git)/~', $path)) {
                continue;
            }
            if (preg_match('~\.(php|js|ts|tsx|mustache)$~', $path)) {
                $files[] = $path;
            }
        }

        return $files;
    }

    /**
     * The identifiers of a key list in an AMD module, as written in its source.
     *
     * @param string $source The module source
     * @param string $start Text that opens the list
     * @return string[]
     */
    private function key_list(string $source, string $start): array {
        $from = strpos($source, $start);
        $this->assertNotFalse($from, "Key list '$start' not found.");
        $to = strpos($source, '];', $from);
        preg_match_all('~\'([a-z][a-z0-9_]*)\'~', substr($source, $from, $to - $from), $matches);

        return $matches[1];
    }

    /**
     * Every string identifier the code names literally is declared in English.
     *
     * Moodle reports a missing string only when that line runs, as "[[key]]" on
     * a page or as a debugging notice nobody sees in production. Read from the
     * source instead, it fails before any page is opened: PHP get_string(),
     * lang_string and moodle_exception with this component, Mustache {{#str}}
     * and {{#cleanstr}}, getString() in the AMD modules and t() in the editor.
     *
     * @return void
     */
    public function test_every_literal_identifier_is_declared(): void {
        $declared = array_flip($this->declared('en'));
        $component = '(?:mod_elang|elang)';
        $patterns = [
            '~\bget_string\(\s*\'([a-z][a-z0-9_:]*)\'\s*,\s*\'' . $component . '\'~',
            '~\blang_string\(\s*\'([a-z][a-z0-9_:]*)\'\s*,\s*\'' . $component . '\'~',
            '~moodle_exception\(\s*\'([a-z][a-z0-9_]*)\'\s*,\s*\'' . $component . '\'~',
            '~\{\{#(?:str|cleanstr)\}\}\s*([a-z][a-z0-9_]*)\s*,\s*' . $component . '\s*\{\{/~',
            '~getString\(\s*\'([a-z][a-z0-9_]*)\'\s*,\s*\'' . $component . '\'~',
            '~\bt\(\s*\'([a-z][a-z0-9_]*)\'\s*\)~',
        ];

        $missing = [];
        $checked = 0;
        foreach ($this->sources() as $path) {
            if (strpos($path, '/tests/') !== false || strpos($path, '/lang/') !== false) {
                continue;
            }
            $code = file_get_contents($path);
            foreach ($patterns as $pattern) {
                preg_match_all($pattern, $code, $matches);
                foreach ($matches[1] as $id) {
                    $checked++;
                    if (!isset($declared[$id])) {
                        $missing[] = basename($path) . ": '$id'";
                    }
                }
            }
        }

        // A pattern that silently matched nothing would make this test pass
        // by finding nothing to check.
        $this->assertGreaterThan(300, $checked, 'Too few identifiers found; the patterns no longer match the code.');
        $this->assertSame([], array_values(array_unique($missing)), 'Used but not declared in English.');
    }

    /**
     * Every string the editor asks for is in the list the AMD module loads.
     *
     * The React editor gets its strings from amd/src/editor.js, which fetches
     * exactly the identifiers in STRING_KEYS. A key used in js/src but missing
     * there does not fail anywhere: t() falls back to the identifier, and the
     * author reads "editor_timerange" on the screen. Assembled identifiers
     * (t('editor_hinttype_' + type)) need at least one loaded key with that
     * prefix.
     *
     * @return void
     */
    public function test_editor_strings_are_loaded_before_use(): void {
        global $CFG;

        $root = $CFG->dirroot . '/mod/elang';
        $loaded = $this->key_list(file_get_contents($root . '/amd/src/editor.js'), 'const STRING_KEYS');
        $declared = $this->declared('en');
        $this->assertSame([], array_values(array_diff($loaded, $declared)), 'STRING_KEYS names undeclared strings.');

        $problems = [];
        $used = 0;
        foreach ($this->sources() as $path) {
            if (!preg_match('~/js/src/.*\.tsx?$~', $path)) {
                continue;
            }
            $code = file_get_contents($path);
            preg_match_all('~\bt\(\s*\'([a-z][a-z0-9_]*)\'\s*\)~', $code, $literal);
            foreach ($literal[1] as $id) {
                $used++;
                if (!in_array($id, $loaded, true)) {
                    $problems[] = basename($path) . ": t('$id') is not in STRING_KEYS";
                }
            }
            preg_match_all('~\bt\(\s*\'([a-z][a-z0-9_]*_)\'\s*\+~', $code, $prefixes);
            foreach ($prefixes[1] as $prefix) {
                $used++;
                $any = array_filter($loaded, static fn($id) => strpos($id, $prefix) === 0);
                if ($any === []) {
                    $problems[] = basename($path) . ": t('$prefix' + ...) has no loaded string with that prefix";
                }
            }
        }

        $this->assertGreaterThan(100, $used, 'Too few t() calls found; the pattern no longer matches the editor.');
        $this->assertSame([], array_values(array_unique($problems)), implode("\n", $problems));
    }

    /**
     * Every string the player reads from its string map is loaded into it.
     *
     * The player keeps its strings in a map filled by loadStrings(); reading a
     * key that was never loaded yields undefined, which a browser prints as the
     * word "undefined".
     *
     * @return void
     */
    public function test_player_strings_are_loaded_before_use(): void {
        global $CFG;

        $source = file_get_contents($CFG->dirroot . '/mod/elang/amd/src/player.js');
        $loaded = $this->key_list($source, 'const loadStrings');
        $this->assertSame([], array_values(array_diff($loaded, $this->declared('en'))), 'loadStrings() names undeclared strings.');

        preg_match_all('~\bstrings\.(player_[a-z0-9_]+)~', $source, $matches);
        $this->assertNotEmpty($matches[1]);
        $this->assertSame([], array_values(array_unique(array_diff($matches[1], $loaded))), 'Read but never loaded.');
    }

    /**
     * English never builds a plural in the string or puts a count before its noun.
     *
     * docs/dev/terminology.md: "Untertitel: {$a}", not "{$a} Untertitel". In
     * Polish, Czech, Ukrainian, Sorbian, Finnish, Hungarian and Turkish the
     * noun's form depends on the number, and Sorbian has a dual; a string
     * that puts a count before its noun cannot be translated correctly into
     * them at all. The English source is where the shape is decided, so that
     * is what is checked: no "(s)"-style plural, no "activity/activities", and
     * no count placeholder directly followed by a word, except units that do
     * not inflect.
     *
     * @return void
     */
    public function test_english_counts_do_not_need_plural_forms(): void {
        $problems = [];
        foreach ($this->values('en') as $id => $text) {
            if (preg_match('~\p{L}\((s|es|ies)\)|\b(\p{L}+)/\2(s|es)\b|\b\p{L}+y/\p{L}+ies\b~u', $text)) {
                $problems[] = "$id: plural built into the string";
            }
            if (
                preg_match(
                    '~\{\$a->(count|total|done|max|min|pending|succeeded|failed|cues|gaps)\} '
                        . '(?!(of|ms|B|KB|MB|in|/)\b)\p{L}~u',
                    $text
                )
            ) {
                $problems[] = "$id: a count placeholder directly before a word";
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * The words docs/dev/terminology.md rules out do not appear in visible text.
     *
     * English: "cue" is the WebVTT term for the data object and stays in
     * identifiers and in what administrators and debugging read (error_,
     * validate_, verify_, import_, the migration and restore messages); an
     * author or learner reads "subtitle". German: the rejected alternatives
     * of the table. Known drifts that need a native decision are listed
     * below by string, so the list can only get shorter.
     *
     * @return void
     */
    public function test_terminology_rules_out_rejected_words(): void {
        $adminprefixes = '~^(error_|validate_|verify_|import_|migratev1_|task_|cli_|restore_|upgrade_|decommission_|elang:)~';
        $problems = [];
        foreach ($this->values('en') as $id => $text) {
            if (!preg_match($adminprefixes, $id) && preg_match('~\bcues?\b~i', $text)) {
                $problems[] = "en/$id: 'cue' in text an author or learner reads";
            }
        }

        // Rejected German alternatives (terminology.md, column "Nicht verwenden").
        // "Untertitelblock" is how the German pack renders "cue", so like "cue"
        // it is allowed where administrators and debugging read.
        $rejected = ['Leerstelle', 'Auslassung', 'Abschrift', 'Mitschrift', 'Lösungstranskript', 'Tipp', 'Hör-Garten',
            'Sprachübung', 'Durchgang', 'Segment', 'Untertitelblock', 'Untertitelblöcke'];
        $technical = ['Untertitelblock', 'Untertitelblöcke'];
        // Open native-review items (terminology.md, "Offene Punkte").
        $open = [
            'limitname_cues' => 'Untertitelblöcke',
            'limitname_gapspercue' => 'Untertitelblock',
            'modulename_help' => 'Segment',
            'cuepausemode_help' => 'Durchgang',
        ];
        foreach ($this->values('de') as $id => $text) {
            foreach (preg_match($adminprefixes, $id) ? array_diff($rejected, $technical) : $rejected as $word) {
                if (
                    preg_match('~(?<!\p{L})' . preg_quote($word, '~') . '(?!\p{L})~u', $text)
                        && ($open[$id] ?? null) !== $word
                ) {
                    $problems[] = "de/$id: '$word'";
                }
            }
        }

        $this->assertSame([], $problems, implode("\n", $problems));
    }

    /**
     * Only English ships in a release; the other packs go through AMOS.
     *
     * The plugin directory serves translations from AMOS once a plugin is
     * listed, so .gitattributes keeps every pack but English out of the
     * archive. Two lines do that together — lang/* export-ignore and
     * lang/en/ -export-ignore — and losing either one silently ships
     * twenty-seven packs or none at all. A partial pack is a regional variant
     * that inherits from its parent (docs/dev/terminology.md); one without a
     * full parent pack would show English wherever it is silent.
     *
     * @return void
     */
    public function test_only_english_is_shipped_and_partial_packs_have_parents(): void {
        global $CFG;

        $root = $CFG->dirroot . '/mod/elang';
        $english = count($this->declared('en'));
        $full = [];
        $partial = [];
        foreach (glob($root . '/lang/*/elang.php') as $file) {
            $lang = basename(dirname($file));
            if (count($this->declared($lang)) === $english) {
                $full[] = $lang;
            } else {
                $partial[] = $lang;
            }
        }
        sort($partial);
        // Named here as in lang_strings_test::REGIONAL_PACKS and terminology.md.
        $this->assertSame(['es_mx', 'pt_br'], array_values(array_intersect($partial, ['es_mx', 'pt_br'])));
        foreach (['es_mx', 'pt_br'] as $lang) {
            $parent = substr($lang, 0, strpos($lang, '_'));
            $this->assertFileExists($root . "/lang/$parent/elang.php", "Regional pack '$lang' has no parent pack.");
        }

        $this->assertFileIsReadable($root . '/.gitattributes');
        $rules = [];
        foreach (file($root . '/.gitattributes') as $line) {
            $line = trim(preg_replace('~#.*$~', '', $line));
            if ($line !== '') {
                $rules[] = preg_replace('~\s+~', ' ', $line);
            }
        }
        $this->assertContains('lang/* export-ignore', $rules);
        $this->assertContains('lang/en/ -export-ignore', $rules);
        $this->assertContains('tools/ export-ignore', $rules, 'The i18n scanner is development tooling.');
    }
}
