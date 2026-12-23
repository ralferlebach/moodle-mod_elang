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

/**
 * Developer tool: find visible text that bypasses the Language API (#46).
 *
 * Run from the command line:
 *   php tools/i18n_scan.php [--root=<plugin dir>] [--exceptions=<file>] [--list]
 *
 * Scans every runtime source of the plugin — PHP (including cli/ and the
 * classes/ tree), the AMD sources in amd/src, the TypeScript/React editor in
 * js/src and the Mustache templates — for human-language literals that would
 * reach a person without going through get_string(), {{#str}}, core/str or the
 * editor's t() resolver. PHP is read with PHP's own tokenizer, so a literal is
 * a literal and a comment is a comment; JavaScript, TypeScript and Mustache are
 * read after stripping comments.
 *
 * What counts as a finding is deliberately broad: any literal that reads as a
 * sentence or a label (several words, or a capitalised word, or sentence
 * punctuation), and in an output position (echo, print, cli_*, mtrace,
 * notification, textContent, JSX text, a template text node, an aria-label or
 * title attribute) any literal containing a word at all. What is ignored is
 * named: developer-only channels (coding_exception, debugging, Log.*, new Error
 * passed to a log), SQL, regular expressions and CSS class lists. Everything
 * else that is legitimately not translated has to be listed in the exceptions
 * file with a reason, and an exception that no longer matches anything fails
 * the run — the list can only shrink silently, never grow silently.
 *
 * Exit codes: 0 clean, 1 findings or stale exceptions, 2 the scan could not
 * run as configured (missing root or exceptions file, nothing scanned). A scan
 * that read no files is a failure, not a pass.
 *
 * NOT shipped with the plugin (tools/ is export-ignore in .gitattributes).
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// A git checkout puts tools/ under the web root. Reached over HTTP this script
// must do nothing.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/** The template-literal quote of JavaScript, spelled out so that PHP never sees one in code. */
define('I18N_SCAN_BACKTICK', chr(96));

/**
 * Literals that are never text for people, whatever their context: URLs,
 * paths, MIME types, format strings, SQL, CSS selectors, regular expressions,
 * template markers.
 */
const I18N_SCAN_TECHNICAL = [
    '@^(https?:|/|\./|\.\./|[a-z_]+/[a-z0-9_.+-]+$|[~#^]|%[sd]$)@i',
    '~\b(SELECT|INSERT INTO|UPDATE|DELETE FROM|FROM \{|WHERE|JOIN|ORDER BY|GROUP BY|ASC|DESC|AND|OR|IS NULL|IS NOT NULL'
        . '|DISTINCT|NOT IN)\b|\bIN \(|\b[A-Z]{3,}\(|(^|\s):[a-z]+\b|^,\s*[a-z_]+(,\s*[a-z_]+)*$~',
    '~^\s*[a-z.#]*\[[\w\-]+(=["\'][^"\']*["\'])?\]|:not\(|\(\?[:=!<]|\[A-Z|\[a-z|\{\d+\}|\{\{~',
];

/** Sentence punctuation: a literal carrying it is text, not an identifier list. */
const I18N_SCAN_SENTENCE = '~[.!?:]\s|[.!?]$~';

/**
 * Whether every word is a lower-case identifier-like token.
 *
 * @param string[] $words
 * @return bool
 */
function i18n_scan_identifier_words(array $words): bool {
    foreach ($words as $word) {
        if (!preg_match('~^[a-z0-9_\-:.*\[\]=\'"()>,]+$~', $word)) {
            return false;
        }
    }
    return true;
}

/**
 * Whether a trimmed literal is technical, not language.
 *
 * @param string $text
 * @return bool
 */
function i18n_scan_is_technical(string $text): bool {
    if ($text === '' || !preg_match('~\p{L}{2,}~u', $text)) {
        return true;
    }
    foreach (I18N_SCAN_TECHNICAL as $pattern) {
        if (preg_match($pattern, $text)) {
            return true;
        }
    }
    return false;
}

/**
 * Whether a list of lower-case tokens is a CSS class list: at least one token
 * hyphenated, underscored or numbered, and no sentence punctuation.
 *
 * @param string $text
 * @param string[] $words
 * @return bool
 */
function i18n_scan_is_class_list(string $text, array $words): bool {
    return i18n_scan_identifier_words($words)
        && preg_match('~[a-z][_\-][a-z0-9]|[a-z]-?[0-9]~', $text)
        && !preg_match(I18N_SCAN_SENTENCE, $text);
}

/**
 * The rule for a literal in an output position (echo, cli_*, textContent...):
 * any word is visible text, except a single lower-case identifier (a method,
 * a notification type) or a CSS class list.
 *
 * @param string $text
 * @param string[] $words
 * @return bool
 */
function i18n_scan_sink_rule(string $text, array $words): bool {
    if (count($words) === 1 && preg_match('~^[a-z0-9]+([_\-.][a-z0-9]+)*$~', $text)) {
        return false;
    }
    return !i18n_scan_is_class_list($text, $words);
}

/**
 * The rule for a fragment made to be glued to other text — ' (id ', ' cues, ':
 * word order and punctuation built in code instead of in a string with
 * placeholders. A single identifier with a separating space (a SQL column, a
 * CSS class), a key= fragment, a class list and markup are not fragments.
 *
 * @param string $raw The untrimmed literal
 * @param string $text The trimmed literal
 * @param string[] $words
 * @return bool
 */
function i18n_scan_fragment_rule(string $raw, string $text, array $words): bool {
    return preg_match('~\s~', $raw)
        && preg_match('~^\s|\s$|^[(\[:,;]|[(\[:,;]\s*$~', $raw)
        && !preg_match('~^[a-z_][a-z0-9_\-]*$|=$|^FROM$|^<|="|xmlns~', $text)
        && !i18n_scan_is_class_list($text, $words);
}

/**
 * The rule for any other literal: it reads as prose when it has at least two
 * words of letters and starts with a capital or carries punctuation.
 *
 * @param string $text
 * @param string[] $words
 * @return bool
 */
function i18n_scan_prose_rule(string $text, array $words): bool {
    if (i18n_scan_identifier_words($words) && !preg_match(I18N_SCAN_SENTENCE, $text)) {
        return false;
    }
    $letterwords = array_filter($words, static fn($word) => preg_match('~\p{L}{2,}~u', $word));
    return count($letterwords) >= 2 && preg_match('~^\p{Lu}|[.!?:,]\s|[.!?:]$~u', $text);
}

/**
 * Whether a literal reads as human language rather than as an identifier.
 *
 * @param string $raw The literal's text, unquoted.
 * @param bool $insink Whether it sits in an output position.
 * @return bool
 */
function i18n_scan_is_language(string $raw, bool $insink): bool {
    $text = trim($raw);
    if (i18n_scan_is_technical($text)) {
        return false;
    }
    $words = preg_split('~\s+~u', $text);
    if ($insink) {
        return i18n_scan_sink_rule($text, $words);
    }
    return i18n_scan_fragment_rule($raw, $text, $words) || i18n_scan_prose_rule($text, $words);
}

/**
 * Whether a literal is only punctuation that joins pieces of text.
 *
 * A newline, a lone space and a list bullet are layout, not language. A colon,
 * a bracket or a dash between a translated label and a value is grammar: French
 * puts a space before the colon, and a right-to-left language wants the pieces
 * in the other order.
 *
 * @param string $text
 * @return bool
 */
function i18n_scan_is_glue(string $text): bool {
    $text = str_replace(['\\n', '\\t'], '', $text);
    return trim($text) !== '' && preg_match('~^[\s:;,()\[\]–—|/-]+$~u', $text)
        && !preg_match('~^\s*-\s*$~', $text);
}

/**
 * Every runtime source file, relative to the root.
 *
 * Tests, language packs, generated bundles and vendored code are not scanned:
 * tests are not shown to anyone, language packs are the translations, and the
 * built files are scanned through their sources.
 *
 * @param string $root
 * @return array relative path => kind (php|js|ts|tsx|mustache)
 */
function i18n_scan_files(string $root): array {
    $kinds = ['~\.php$~' => 'php', '~^amd/src/.*\.js$~' => 'js', '~^js/src/.*\.ts$~' => 'ts',
        '~^js/src/.*\.tsx$~' => 'tsx', '~^templates/.*\.mustache$~' => 'mustache'];
    $skip = '~^(\.git|node_modules|tests|lang|amd/build|js/vendor|js/tests|vendor|coverage|docs|tools|\.github)/'
        . '|/node_modules/~';
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen($root) + 1);
        if (preg_match($skip, $relative)) {
            continue;
        }
        foreach ($kinds as $pattern => $kind) {
            if (preg_match($pattern, $relative)) {
                $files[$relative] = $kind;
                break;
            }
        }
    }
    ksort($files);
    return $files;
}

/**
 * Reads the literals of one PHP file with PHP's own tokenizer.
 *
 * Tracks the call each literal sits in (to know developer channels and output
 * positions) and, per statement, whether a get_string() is being glued to
 * punctuation.
 */
final class i18n_scan_php_reader {
    /** Developer-only channels: Moodle core does not translate their text either. */
    private const DEVELOPER = ['coding_exception', 'debugging', 'error_log', 'define', 'trigger_error', 'assert',
        'invalid_parameter_exception', 'invalid_response_exception', 'file_exception', 'ddl_exception',
        'preg_match', 'preg_replace', 'preg_split', 'preg_match_all', 'preg_quote', 'json_decode',
        // Web service parameter and return descriptions: API documentation.
        'external_value', 'external_single_structure', 'external_multiple_structure',
        'external_function_parameters', 'external_format_value',
        // HTTP headers are protocol, not text.
        'header'];

    /** Calls whose string arguments reach a person. */
    private const SINKS = ['cli_writeln', 'cli_write', 'cli_error', 'cli_problem', 'cli_heading', 'cli_input',
        'cli_separator', 'mtrace', 'notification', 'heading', 'box', 'redirect', 'alist', 'tag', 'span', 'div', 'link',
        'add_success', 'add_error', 'add_warning', 'add_info', 'single_button', 'confirm', 'printf', 'print'];

    /** @var array The tokens */
    private array $tokens;
    /** @var array Findings: [line, text, kind] */
    private array $found = [];
    /** @var string[] Names of the calls the current token sits in */
    private array $stack = [];
    /** @var bool Inside echo, print or exit */
    private bool $statementsink = false;
    /** @var bool The statement calls get_string() */
    private bool $statementstrings = false;
    /** @var array Punctuation glued with . in this statement */
    private array $glue = [];
    /** @var mixed The previous significant token */
    private $previous = null;

    /**
     * Constructor.
     *
     * @param string $code PHP source
     */
    public function __construct(string $code) {
        $this->tokens = token_get_all($code);
    }

    /**
     * Read the file.
     *
     * @return array of [line, text, kind] — kind is '', 'output' or 'concat'
     */
    public function read(): array {
        foreach ($this->tokens as $index => $token) {
            if (is_array($token)) {
                $this->token($index, $token);
            } else {
                $this->punctuation($token);
            }
        }
        return $this->found;
    }

    /**
     * Handle a token that is not punctuation.
     *
     * @param int $index Its position
     * @param array $token [id, text, line]
     */
    private function token(int $index, array $token): void {
        [$id, $text, $line] = $token;
        if (in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            return;
        }
        $this->statementsink = $this->statementsink || in_array($id, [T_ECHO, T_PRINT, T_EXIT], true);
        $this->statementstrings = $this->statementstrings || ($id === T_STRING && $text === 'get_string');
        if ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE) {
            $value = $id === T_CONSTANT_ENCAPSED_STRING ? substr($text, 1, -1) : $text;
            $this->literal($index, $value, $line);
        }
        $this->previous = $token;
    }

    /**
     * Handle one string literal.
     *
     * @param int $index Its token position
     * @param string $value Its text
     * @param int $line Its line
     */
    private function literal(int $index, string $value, int $line): void {
        if (array_intersect($this->stack, self::DEVELOPER) !== []) {
            return;
        }
        $next = $this->next($index);
        $context = end($this->stack) ?: '';
        $insink = $this->statementsink || in_array($context, self::SINKS, true);
        // Array keys and get_string() identifiers are not text.
        $iskey = is_array($next) && $next[0] === T_DOUBLE_ARROW;
        if (!$iskey && $context !== 'get_string' && i18n_scan_is_language($value, $insink)) {
            $this->found[] = [$line, $value, $insink ? 'output' : ''];
        }
        $this->collect_glue($next, $value, $line);
    }

    /**
     * Remember punctuation glued with a dot to something in this statement,
     * as in get_string(...) . ': ' . $value.
     *
     * @param mixed $next The next token
     * @param string $value The literal
     * @param int $line Its line
     */
    private function collect_glue($next, string $value, int $line): void {
        if (($this->previous === '.' || $next === '.') && i18n_scan_is_glue($value)) {
            $this->glue[] = [$line, $value, 'concat'];
        }
    }

    /**
     * The next token that is not whitespace.
     *
     * @param int $index
     * @return mixed
     */
    private function next(int $index) {
        $count = count($this->tokens);
        for ($j = $index + 1; $j < $count; $j++) {
            $token = $this->tokens[$j];
            if (!is_array($token) || $token[0] !== T_WHITESPACE) {
                return $token;
            }
        }
        return null;
    }

    /**
     * Handle punctuation: calls open and close, statements end.
     *
     * @param string $token
     */
    private function punctuation(string $token): void {
        if ($token === '(') {
            $this->stack[] = $this->call_name();
        } else if ($token === ')') {
            array_pop($this->stack);
        } else if ($token === ';') {
            $this->end_statement();
        }
        $this->previous = $token;
    }

    /**
     * The lower-case name of the function or class a parenthesis opens a call of.
     *
     * @return string
     */
    private function call_name(): string {
        $names = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED];
        if (!is_array($this->previous) || !in_array($this->previous[0], $names, true)) {
            return '';
        }
        $parts = explode('\\', $this->previous[1]);
        return strtolower(end($parts));
    }

    /**
     * End a statement: report its glue if it used get_string(), reset state.
     */
    private function end_statement(): void {
        if ($this->statementstrings) {
            array_push($this->found, ...$this->glue);
        }
        $this->statementsink = false;
        $this->statementstrings = false;
        $this->glue = [];
        $this->stack = [];
    }
}

/**
 * Remove comments from JavaScript or TypeScript, keeping strings and line numbers.
 *
 * @param string $code
 * @return string
 */
function i18n_scan_strip_js_comments(string $code): string {
    $bt = I18N_SCAN_BACKTICK;
    $pattern = '~("(?:\\\\.|[^"\\\\])*"|\'(?:\\\\.|[^\'\\\\])*\'|' . $bt . '(?:\\\\.|[^' . $bt . '\\\\])*' . $bt
        . ')|//[^\n]*|/\*.*?\*/~s';
    return preg_replace_callback($pattern, static function (array $match): string {
        if (($match[1] ?? '') !== '') {
            return $match[1];
        }
        return str_repeat("\n", substr_count($match[0], "\n"));
    }, $code);
}

/**
 * The line number of an offset.
 *
 * @param string $code
 * @param int $offset
 * @return int
 */
function i18n_scan_line(string $code, int $offset): int {
    return substr_count(substr($code, 0, $offset), "\n") + 1;
}

/**
 * Classify one JavaScript string or template literal.
 *
 * @param string $quote The quote character
 * @param string $text The literal's content
 * @param string $before Up to 80 characters of code before it
 * @return string|null null when it is not text, else '' / 'output' / 'concat'
 */
function i18n_scan_js_literal(string $quote, string $text, string $before): ?string {
    if (i18n_scan_js_concat($quote, $text, $before)) {
        return 'concat';
    }
    if (i18n_scan_js_ignored($before)) {
        return null;
    }
    $insink = (bool) preg_match('~(textContent|innerText|innerHTML|title|placeholder|alt|label|ariaLabel)\s*=\s*$|'
        . 'setAttribute\(\s*[\'"](aria-label|title|placeholder|alt)[\'"]\s*,\s*$|alert\(\s*$|confirm\(\s*$~', $before);
    $plain = $quote === I18N_SCAN_BACKTICK ? preg_replace('~\$\{[^}]*\}~', ' ', $text) : $text;
    if (!i18n_scan_is_language($plain, $insink)) {
        return null;
    }
    return $insink ? 'output' : '';
}

/**
 * Whether a JavaScript literal glues a translated string to other text: a
 * template literal holding strings.x or t(...) and more besides, or
 * punctuation added to one with +.
 *
 * @param string $quote The quote character
 * @param string $text The literal's content
 * @param string $before Code before it
 * @return bool
 */
function i18n_scan_js_concat(string $quote, string $text, string $before): bool {
    if ($quote === I18N_SCAN_BACKTICK) {
        return preg_match('~\$\{\s*(strings\.|t\()~', $text) && trim(preg_replace('~\$\{[^}]*\}~', '', $text)) !== '';
    }
    return i18n_scan_is_glue($text) && preg_match('~(strings\.\w+|\bt\([^)]*\))\s*\+\s*$~', substr($before, -60));
}

/**
 * Whether the code before a JavaScript literal makes it something other than
 * text: a log message, an identifier lookup, an import, a selector, a class.
 *
 * @param string $before Code before the literal
 * @return bool
 */
function i18n_scan_js_ignored(string $before): bool {
    $ignored = [
        // The log and errors that are only ever logged.
        '~(Log\.\w+|console\.\w+|new Error|reject\(new Error|throw new \w*Error)\(\s*$~',
        // Identifier lookups: the t() and getString() helpers and key: properties.
        '~(\bt|getString|get_string|key:|component:)\(?\s*$~',
        // Imports, selectors, DOM API names and class names.
        '~(import|from|require|querySelector(All)?|closest|matches|addEventListener|createElement|getAttribute|'
            . 'setAttribute\(\s*[\'"](?!aria-label|title|placeholder|alt)[a-z-]+[\'"],|classList\.\w+|className\s*=|'
            . 'dataset\.\w+\s*=)\s*\(?\s*$~',
    ];
    foreach ($ignored as $pattern) {
        if (preg_match($pattern, $before)) {
            return true;
        }
    }
    return false;
}

/**
 * String and template literals of a JavaScript or TypeScript file.
 *
 * @param string $code Code without comments
 * @return array of [line, text, kind]
 */
function i18n_scan_js_strings(string $code): array {
    $bt = I18N_SCAN_BACKTICK;
    preg_match_all('~([\'"' . $bt . '])((?:\\\\.|(?!\1).)*)\1~s', $code, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    $found = [];
    foreach ($matches as $match) {
        $offset = $match[0][1];
        $before = substr($code, max(0, $offset - 80), min(80, $offset));
        $kind = i18n_scan_js_literal($match[1][0], $match[2][0], $before);
        if ($kind !== null) {
            $found[] = [i18n_scan_line($code, $offset), $match[2][0], $kind];
        }
    }
    return $found;
}

/**
 * JSX text nodes, punctuation glued to t() in JSX, and literal JSX attributes.
 *
 * @param string $code Code without comments
 * @return array of [line, text, kind]
 */
function i18n_scan_jsx(string $code): array {
    return array_merge(i18n_scan_jsx_text($code), i18n_scan_jsx_glue($code), i18n_scan_jsx_attributes($code));
}

/**
 * JSX text nodes.
 *
 * A tag opens where '<' is not preceded by an identifier (that would be a type
 * argument, useState<T>) and closes at a '>' that is not part of '=>' or '>='.
 * Code the pattern reaches across an arrow function or a comparison, and HTML
 * entities, are not text.
 *
 * @param string $code Code without comments
 * @return array of [line, text, kind]
 */
function i18n_scan_jsx_text(string $code): array {
    $found = [];
    $nodes = '~(?<![\w$.\])])<[A-Za-z][^<>]*?(?<![=-])>(?!=)([^<>{}]+)(?=[<{])|\}([^<>{}' . I18N_SCAN_BACKTICK
        . '\'"();=]+)(?=<[/A-Za-z])~';
    $codelike = '~;|=>|\s=\s|^\s*[\w.]+\($|&&|\|\||^\s*&[a-z]+;\s*$~';
    preg_match_all($nodes, $code, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    foreach ($matches as $match) {
        $text = ($match[1][0] ?? '') !== '' ? $match[1] : $match[2];
        if (preg_match('~\p{L}~u', $text[0]) && !preg_match($codelike, $text[0])) {
            $found[] = [i18n_scan_line($code, $text[1]), trim($text[0]), 'output'];
        }
    }
    return $found;
}

/**
 * Punctuation between t() and a value in JSX, as in a label, a colon, a value.
 *
 * @param string $code Code without comments
 * @return array of [line, text, kind]
 */
function i18n_scan_jsx_glue(string $code): array {
    $found = [];
    preg_match_all('~\{\s*t\(\s*\'[a-z0-9_]+\'\s*\)[^{}]*\}([^<>{}\n]+)\{~', $code, $glues, PREG_OFFSET_CAPTURE | PREG_SET_ORDER);
    foreach ($glues as $glue) {
        if (i18n_scan_is_glue($glue[1][0])) {
            $found[] = [i18n_scan_line($code, $glue[1][1]), $glue[0][0], 'concat'];
        }
    }
    return $found;
}

/**
 * JSX attributes that are read aloud or shown, with a literal value.
 *
 * @param string $code Code without comments
 * @return array of [line, text, kind]
 */
function i18n_scan_jsx_attributes(string $code): array {
    $found = [];
    preg_match_all(
        '~\b(aria-label|aria-description|title|placeholder|alt|label)=("([^"]*)"|\'([^\']*)\')~',
        $code,
        $attrs,
        PREG_OFFSET_CAPTURE | PREG_SET_ORDER
    );
    foreach ($attrs as $attr) {
        $text = ($attr[3][0] ?? '') !== '' ? $attr[3][0] : ($attr[4][0] ?? '');
        if (preg_match('~\p{L}~u', $text)) {
            $found[] = [i18n_scan_line($code, $attr[0][1]), $text, 'output'];
        }
    }
    return $found;
}

/**
 * Literals in a JavaScript or TypeScript/TSX file, each reported once.
 *
 * @param string $code
 * @param bool $jsx Whether JSX text nodes and attributes are to be read too.
 * @return array of [line, text, kind]
 */
function i18n_scan_js(string $code, bool $jsx): array {
    $code = i18n_scan_strip_js_comments($code);
    $found = array_merge(i18n_scan_js_strings($code), $jsx ? i18n_scan_jsx($code) : []);
    $unique = [];
    foreach ($found as $entry) {
        $unique[$entry[0] . "\0" . $entry[1]] = $entry;
    }
    return array_values($unique);
}

/**
 * Blank out a part of a template, keeping its line breaks.
 *
 * @param string $pattern
 * @param string $code
 * @return string
 */
function i18n_scan_blank(string $pattern, string $code): string {
    return preg_replace_callback($pattern, static fn($m) => str_repeat("\n", substr_count($m[0], "\n")), $code);
}

/**
 * Visible literals in a Mustache template.
 *
 * @param string $code
 * @return array of [line, text, kind]
 */
function i18n_scan_mustache(string $code): array {
    // Comments (the docblock and its example context), script blocks, and the
    // Language API helpers, which take identifiers rather than text.
    $code = i18n_scan_blank('~\{\{!.*?\}\}~s', $code);
    $code = i18n_scan_blank('~\{\{#js\}\}.*?\{\{/js\}\}~s', $code);
    $code = i18n_scan_blank('~\{\{#(str|cleanstr|pix)\}\}.*?\{\{/\1\}\}~s', $code);
    $tags = '~\{\{\{?[^}]*\}?\}\}~';
    $found = [];
    preg_match_all('~>([^<>]+)<~', $code, $nodes, PREG_OFFSET_CAPTURE);
    foreach ($nodes[1] as [$text, $offset]) {
        $plain = preg_replace($tags, ' ', $text);
        if (preg_match('~\p{L}{2,}~u', $plain)) {
            $found[] = [i18n_scan_line($code, $offset), trim(preg_replace('~\s+~', ' ', $plain)), 'output'];
        }
    }
    preg_match_all(
        '~\b(aria-label|aria-description|title|placeholder|alt)="([^"]*)"~',
        $code,
        $attrs,
        PREG_OFFSET_CAPTURE | PREG_SET_ORDER
    );
    foreach ($attrs as $attr) {
        $plain = preg_replace($tags, ' ', $attr[2][0]);
        if (preg_match('~\p{L}{2,}~u', $plain)) {
            $found[] = [i18n_scan_line($code, $attr[2][1]), trim($plain), 'output'];
        }
    }
    return $found;
}

/**
 * The exceptions file: path|literal|reason per line.
 *
 * The literal is matched as a substring of the finding; a literal of * excuses
 * every finding in that one file, for files that by their nature contain no
 * text for people (web service definitions). Every entry needs a reason.
 *
 * @param string $path
 * @return array list of ['path', 'literal', 'reason', 'line', 'used']
 * @throws InvalidArgumentException For an entry without path, literal and reason
 */
function i18n_scan_exceptions(string $path): array {
    $entries = [];
    foreach (file($path) as $number => $line) {
        $line = rtrim($line, "\r\n");
        if (trim($line) === '' || $line[0] === '#') {
            continue;
        }
        $parts = explode('|', $line, 3);
        if (count($parts) !== 3 || trim($parts[2]) === '') {
            throw new InvalidArgumentException("{$path}:" . ($number + 1) . " needs path|literal|reason, with a reason.");
        }
        $entries[] = ['path' => trim($parts[0]), 'literal' => $parts[1], 'reason' => trim($parts[2]),
            'line' => $number + 1, 'used' => false];
    }
    return $entries;
}

/**
 * The literals of one file.
 *
 * @param string $kind php, js, ts, tsx or mustache
 * @param string $code
 * @return array of [line, text, kind]
 */
function i18n_scan_file(string $kind, string $code): array {
    switch ($kind) {
        case 'php':
            return (new i18n_scan_php_reader($code))->read();
        case 'mustache':
            return i18n_scan_mustache($code);
        default:
            return i18n_scan_js($code, $kind === 'tsx');
    }
}

/**
 * Whether an exception excuses a finding; marks the exception as used.
 *
 * @param array $exceptions
 * @param string $relative
 * @param string $text
 * @return bool
 */
function i18n_scan_excused(array &$exceptions, string $relative, string $text): bool {
    $excused = false;
    foreach ($exceptions as $index => $exception) {
        if (
            $exception['path'] === $relative
                && ($exception['literal'] === '*' || strpos($text, $exception['literal']) !== false)
        ) {
            $exceptions[$index]['used'] = true;
            $excused = true;
        }
    }
    return $excused;
}

$options = getopt('', ['root:', 'exceptions:', 'list']);
$root = rtrim($options['root'] ?? dirname(__DIR__), '/');
$exceptionsfile = $options['exceptions'] ?? $root . '/tools/i18n_scan_exceptions.txt';

if (!is_dir($root) || !is_file($root . '/version.php')) {
    fwrite(STDERR, "ERROR: {$root} is not a plugin root (no version.php).\n");
    exit(2);
}
if (!is_readable($exceptionsfile)) {
    fwrite(STDERR, "ERROR: exceptions file {$exceptionsfile} is missing or unreadable.\n");
    exit(2);
}

$files = i18n_scan_files($root);
unset($files['version.php']);
if ($files === []) {
    fwrite(STDERR, "ERROR: no source files found under {$root}; refusing to report a clean scan.\n");
    exit(2);
}
try {
    $exceptions = i18n_scan_exceptions($exceptionsfile);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(2);
}

$findings = [];
$perkind = array_count_values($files);
foreach ($files as $relative => $kind) {
    foreach (i18n_scan_file($kind, file_get_contents($root . '/' . $relative)) as [$line, $text, $type]) {
        if (!i18n_scan_excused($exceptions, $relative, $text)) {
            $findings[] = sprintf('%s:%d: %s"%s"', $relative, $line, $type !== '' ? "[{$type}] " : '', $text);
        }
    }
}
$stale = array_filter($exceptions, static fn($e) => !$e['used']);

printf(
    "i18n scan of %s: %d PHP, %d AMD JS, %d TS/TSX, %d Mustache files; %d exceptions listed.\n",
    $root,
    $perkind['php'] ?? 0,
    $perkind['js'] ?? 0,
    ($perkind['ts'] ?? 0) + ($perkind['tsx'] ?? 0),
    $perkind['mustache'] ?? 0,
    count($exceptions)
);
if (isset($options['list'])) {
    foreach ($exceptions as $exception) {
        printf("  excepted %s \"%s\": %s\n", $exception['path'], $exception['literal'], $exception['reason']);
    }
}
foreach ($findings as $finding) {
    echo "FINDING: {$finding}\n";
}
foreach ($stale as $exception) {
    printf(
        "STALE EXCEPTION: %s line %d (%s \"%s\") matches nothing any more; remove it.\n",
        basename($exceptionsfile),
        $exception['line'],
        $exception['path'],
        $exception['literal']
    );
}
if ($findings !== [] || $stale !== []) {
    printf("FAIL: %d finding(s), %d stale exception(s).\n", count($findings), count($stale));
    exit(1);
}
echo "OK: every visible literal goes through the Language API or is a listed exception.\n";
exit(0);
