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
 * Prepares the Moodle core view Psalm analyses mod_elang against (#54 AK2).
 *
 * Reads a pinned Moodle core checkout (never executes it) and writes, below
 * <build dir>:
 *
 *  - moodle-aliases.phpstub: one class_alias() per old class name. Moodle 4.5
 *    keeps renamed classes alive through class_alias() next to the class
 *    (moodle_url -> core\url) and db/renamedclasses.php, read by its class
 *    loader. Psalm scans statically and knows neither.
 *  - moodle/: a copy of the core files Psalm reads (CORE_PATHS below), with
 *    two deterministic changes and nothing else:
 *     1. a class header naming an old (aliased) parent or interface names the
 *        current class instead. Psalm 6.4 crashes on an aliased parent
 *        ("Could not get class storage for renderable").
 *     2. taint annotations (TAINT below): Moodle's request parameters are
 *        declared as taint sources, its raw-SQL and raw-HTML parameters and
 *        redirect() as sinks, s()/format_string()/format_text() as escapes.
 *        Psalm reads these only from docblocks.
 *
 * Usage: php psalm-prepare.php <moodle root> <build dir>
 * Exit status 0 on success, 1 on any problem: not a Moodle checkout, no alias
 * found, an annotated function missing (a core change must not silently drop
 * a sink), a file that cannot be written. A broken input never produces an
 * empty, "passing" setup.
 *
 * Development tool only; tools/ is not part of the release.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// First statement: never over HTTP, also in a git checkout below the web root
// (#60). Nothing is read, loaded or written before it.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php psalm-prepare.php <moodle root> <build dir>\n");
    exit(1);
}
[, $root, $builddir] = $argv;
$builddir = rtrim($builddir, '/');
$root = rtrim($root, '/');
if (is_dir($root . '/public/lib')) {
    // Moodle 5.1+ keeps the code base under public/.
    $root .= '/public';
}
if (!is_file($root . '/lib/components.json')) {
    fwrite(STDERR, "Not a Moodle code base: $root\n");
    exit(1);
}

/**
 * Resolve a class name as written in a file to its fully qualified form.
 *
 * @param string $name The name as written
 * @param string $namespace The file's current namespace
 * @param string[] $uses Import alias => fully qualified name
 * @return string
 */
function sast_resolve(string $name, string $namespace, array $uses): string {
    if ($name[0] === '\\') {
        return ltrim($name, '\\');
    }
    if (stripos($name, 'namespace\\') === 0) {
        return ltrim($namespace . '\\' . substr($name, 10), '\\');
    }
    $parts = explode('\\', $name);
    $first = strtolower($parts[0]);
    if (isset($uses[$first])) {
        $parts[0] = $uses[$first];
        return implode('\\', $parts);
    }
    return ltrim($namespace . '\\' . $name, '\\');
}

/** Token ids that spell a class name. */
const SAST_NAME_TOKENS = [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE];

/**
 * The namespace a namespace statement opens.
 *
 * @param mixed[] $tokens
 * @param int $i Index of the T_NAMESPACE token
 * @return string
 */
function sast_namespace(array $tokens, int $i): string {
    $namespace = '';
    for ($i++; isset($tokens[$i]) && $tokens[$i] !== ';' && $tokens[$i] !== '{'; $i++) {
        if (is_array($tokens[$i]) && in_array($tokens[$i][0], [T_STRING, T_NAME_QUALIFIED], true)) {
            $namespace = $tokens[$i][1];
        }
    }
    return $namespace;
}

/**
 * The class import of a use statement: "use A\B;" or "use A\B as C;".
 *
 * @param mixed[] $tokens
 * @param int $i Index of the T_USE token
 * @return array<string, string> Lower-case short name => full name; empty for anything else
 */
function sast_use(array $tokens, int $i): array {
    $names = [];
    for ($i++; isset($tokens[$i]) && $tokens[$i] !== ';'; $i++) {
        $u = $tokens[$i];
        if (!is_array($u) || $u[0] === T_FUNCTION || $u[0] === T_CONST) {
            return [];
        }
        if (in_array($u[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            $names[] = $u[1];
        }
    }
    if (!$names) {
        return [];
    }
    $name = ltrim($names[0], '\\');
    $short = $names[1] ?? substr((string) strrchr('\\' . $name, '\\'), 1);
    return [strtolower($short) => $name];
}

/**
 * Follow namespace and use statements while walking a token list.
 *
 * @param mixed[] $tokens
 * @param int $i The current token, an array token
 * @param string $namespace Updated in place
 * @param string[] $uses Updated in place
 * @return void
 */
function sast_track(array $tokens, int $i, string &$namespace, array &$uses): void {
    if ($tokens[$i][0] === T_NAMESPACE) {
        $namespace = sast_namespace($tokens, $i);
        $uses = [];
    } else if ($tokens[$i][0] === T_USE) {
        $uses = sast_use($tokens, $i) + $uses;
    }
}

/**
 * The tokens of one call argument, without whitespace and comments.
 *
 * @param mixed[] $tokens
 * @param int $i Index of the argument's first token; moved to the ',' or ')' after it
 * @return array<int, mixed>
 */
function sast_argument_parts(array $tokens, int &$i): array {
    $parts = [];
    $depth = 0;
    for (; isset($tokens[$i]); $i++) {
        $t = $tokens[$i];
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT], true)) {
            continue;
        }
        if ($depth === 0 && in_array($t, [',', ')'], true)) {
            break;
        }
        $depth += ['(' => 1, ')' => -1][is_string($t) ? $t : ''] ?? 0;
        $parts[] = $t;
    }
    return $parts;
}

/**
 * The class a class_alias() argument names: a string literal or Name::class.
 *
 * @param mixed[] $parts From sast_argument_parts()
 * @param string $namespace
 * @param string[] $uses
 * @return string|null The class name, or null for anything dynamic
 */
function sast_argument_value(array $parts, string $namespace, array $uses): ?string {
    $shape = implode(' ', array_map(static fn($t) => is_array($t) ? token_name($t[0]) : $t, $parts));
    if ($shape === 'T_CONSTANT_ENCAPSED_STRING') {
        return ltrim(stripcslashes(substr($parts[0][1], 1, -1)), '\\');
    }
    if (preg_match('/^T_(STRING|NAME_QUALIFIED|NAME_FULLY_QUALIFIED|NAME_RELATIVE) T_DOUBLE_COLON T_CLASS$/', $shape)) {
        return sast_resolve($parts[0][1], $namespace, $uses);
    }
    return null;
}

/**
 * The alias a class_alias() call declares.
 *
 * @param mixed[] $tokens
 * @param int $i Index of the class_alias token
 * @param string $namespace
 * @param string[] $uses
 * @return array{0: string, 1: string}|null [alias, original], or null for a dynamic call
 */
function sast_class_alias(array $tokens, int $i, string $namespace, array $uses): ?array {
    $k = $i + 1;
    while (is_array($tokens[$k] ?? null) && $tokens[$k][0] === T_WHITESPACE) {
        $k++;
    }
    if (($tokens[$k] ?? null) !== '(') {
        return null;
    }
    $k++;
    $original = sast_argument_value(sast_argument_parts($tokens, $k), $namespace, $uses);
    if (($tokens[$k] ?? null) !== ',') {
        return null;
    }
    $k++;
    $alias = sast_argument_value(sast_argument_parts($tokens, $k), $namespace, $uses);
    if ($original === null || $alias === null || strcasecmp($original, $alias) === 0) {
        return null;
    }
    return [$alias, $original];
}

/**
 * Every class_alias() with constant arguments in one file.
 *
 * @param string $code
 * @return array<string, string> alias => original
 */
function sast_file_aliases(string $code): array {
    $tokens = token_get_all($code);
    $namespace = '';
    $uses = [];
    $aliases = [];
    foreach ($tokens as $i => $t) {
        if (!is_array($t)) {
            continue;
        }
        sast_track($tokens, $i, $namespace, $uses);
        if ($t[0] === T_STRING && strtolower($t[1]) === 'class_alias') {
            $pair = sast_class_alias($tokens, $i, $namespace, $uses);
            if ($pair !== null) {
                $aliases[$pair[0]] = $pair[1];
            }
        }
    }
    return $aliases;
}

$aliases = [];
$iterator = new RecursiveIteratorIterator(
    new RecursiveCallbackFilterIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        static function (SplFileInfo $file): bool {
            // Test code, third-party vendor code and build output never
            // declare aliases a plugin relies on.
            return !in_array($file->getFilename(), ['tests', 'vendor', 'node_modules', '.git'], true);
        }
    )
);
foreach ($iterator as $file) {
    if ($file->getExtension() !== 'php') {
        continue;
    }
    $path = $file->getPathname();
    $code = (string) file_get_contents($path);

    if (substr($path, -24) === '/db/renamedclasses.php') {
        // A plain array assignment; read it without running the file.
        if (preg_match_all("/^\s*'([^']+)'\s*=>\s*'([^']+)'\s*,/m", $code, $m, PREG_SET_ORDER)) {
            foreach ($m as $pair) {
                $aliases[stripcslashes($pair[1])] = stripcslashes($pair[2]);
            }
        }
        continue;
    }
    if (stripos($code, 'class_alias') === false) {
        continue;
    }

    $aliases = array_merge($aliases, sast_file_aliases($code));
}

if (!$aliases) {
    fwrite(STDERR, "No class aliases found under $root\n");
    exit(1);
}
ksort($aliases, SORT_STRING | SORT_FLAG_CASE);
$lower = array_change_key_case($aliases, CASE_LOWER);

/** Core paths Psalm reads: the APIs mod_elang calls, and their parents. */
const CORE_PATHS = [
    'lib/setuplib.php', 'lib/moodlelib.php', 'lib/weblib.php', 'lib/dmllib.php', 'lib/datalib.php',
    'lib/accesslib.php', 'lib/clilib.php', 'lib/completionlib.php', 'lib/filelib.php', 'lib/gradelib.php',
    'lib/grouplib.php', 'lib/modinfolib.php', 'lib/sessionlib.php', 'lib/upgradelib.php', 'lib/outputlib.php',
    'lib/deprecatedlib.php', 'lib/enrollib.php', 'lib/navigationlib.php', 'lib/formslib.php', 'lib/adminlib.php',
    'lib/outputrenderers.php', 'lib/outputcomponents.php', 'lib/pagelib.php', 'lib/externallib.php',
    'lib/pdflib.php', 'lib/classes', 'lib/external', 'lib/dml', 'lib/ddl', 'lib/xmldb', 'lib/filestorage',
    'lib/form', 'lib/grade', 'lib/table', 'lib/pear/HTML', 'lib/pear/PEAR.php', 'course/lib.php',
    'course/moodleform_mod.php', 'course/format/classes', 'completion/classes', 'privacy/classes',
    'user/classes', 'admin/classes', 'lib/tcpdf/tcpdf.php', 'backup/backup.class.php', 'backup/util', 'backup/moodle2', 'cache/classes',
];

/**
 * Taint annotations: path => [function or Class::method => docblock lines].
 * Sources: what a request carries. Sinks: where a string becomes SQL, HTML or
 * a Location header. Escapes: Moodle's own output cleaning.
 */
const TAINT = [
    'lib/moodlelib.php' => [
        'required_param' => ['@psalm-taint-source input'],
        'optional_param' => ['@psalm-taint-source input'],
        'required_param_array' => ['@psalm-taint-source input'],
        'optional_param_array' => ['@psalm-taint-source input'],
    ],
    'lib/weblib.php' => [
        's' => ['@psalm-taint-escape html', '@psalm-taint-escape has_quotes'],
        'format_string' => ['@psalm-taint-escape html', '@psalm-taint-escape has_quotes'],
        'format_text' => ['@psalm-taint-escape html', '@psalm-taint-escape has_quotes'],
        'redirect' => ['@psalm-taint-sink header $url'],
    ],
    'lib/classes/output/html_writer.php' => [
        'html_writer::tag' => ['@psalm-taint-sink html $contents'],
        'html_writer::nonempty_tag' => ['@psalm-taint-sink html $contents'],
        'html_writer::div' => ['@psalm-taint-sink html $content'],
        'html_writer::span' => ['@psalm-taint-sink html $content'],
        'html_writer::link' => ['@psalm-taint-sink html $text'],
    ],
    'lib/classes/output/core_renderer.php' => [
        'core_renderer::notification' => ['@psalm-taint-sink html $message'],
        'core_renderer::heading' => ['@psalm-taint-sink html $text'],
        'core_renderer::box' => ['@psalm-taint-sink html $contents'],
        'core_renderer::container' => ['@psalm-taint-sink html $contents'],
    ],
    'lib/dml/moodle_database.php' => [
        'moodle_database::execute' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::get_recordset_sql' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::get_records_sql' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::get_records_sql_menu' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::get_record_sql' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::get_field_sql' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::get_fieldset_sql' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::count_records_sql' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::record_exists_sql' => ['@psalm-taint-sink sql $sql'],
        'moodle_database::get_recordset_select' => ['@psalm-taint-sink sql $select', '@psalm-taint-sink sql $sort',
            '@psalm-taint-sink sql $fields'],
        'moodle_database::get_records_select' => ['@psalm-taint-sink sql $select', '@psalm-taint-sink sql $sort',
            '@psalm-taint-sink sql $fields'],
        'moodle_database::get_records_select_menu' => ['@psalm-taint-sink sql $select', '@psalm-taint-sink sql $sort',
            '@psalm-taint-sink sql $fields'],
        'moodle_database::get_record_select' => ['@psalm-taint-sink sql $select', '@psalm-taint-sink sql $fields'],
        'moodle_database::get_field_select' => ['@psalm-taint-sink sql $select', '@psalm-taint-sink sql $return'],
        'moodle_database::get_fieldset_select' => ['@psalm-taint-sink sql $select', '@psalm-taint-sink sql $return'],
        'moodle_database::count_records_select' => ['@psalm-taint-sink sql $select', '@psalm-taint-sink sql $countitem'],
        'moodle_database::record_exists_select' => ['@psalm-taint-sink sql $select'],
        'moodle_database::delete_records_select' => ['@psalm-taint-sink sql $select'],
        'moodle_database::set_field_select' => ['@psalm-taint-sink sql $select'],
        'moodle_database::get_records' => ['@psalm-taint-sink sql $sort', '@psalm-taint-sink sql $fields'],
        'moodle_database::get_recordset' => ['@psalm-taint-sink sql $sort', '@psalm-taint-sink sql $fields'],
        'moodle_database::get_records_list' => ['@psalm-taint-sink sql $sort', '@psalm-taint-sink sql $fields'],
        'moodle_database::get_recordset_list' => ['@psalm-taint-sink sql $sort', '@psalm-taint-sink sql $fields'],
        'moodle_database::get_records_menu' => ['@psalm-taint-sink sql $sort', '@psalm-taint-sink sql $fields'],
    ],
];

/**
 * Type corrections: path => [function or Class::method => [tag line to replace => new tag line]].
 * The same narrowings tools/sast/stubs/moodle-core.phpstub gives PHPStan, each
 * following the core implementation (line references there). Psalm reads
 * whole classes from stubs, so they are applied to the docblocks here instead.
 */
const CORRECTIONS = [
    'lib/classes/context/module.php' => ['module::instance' => ['@return' => '@return ($strictness is 2 ? module : module|false)']],
    'lib/classes/context/course.php' => ['course::instance' => ['@return' => '@return ($strictness is 2 ? course : course|false)']],
    'lib/classes/context/user.php' => ['user::instance' => ['@return' => '@return ($strictness is 2 ? user : user|false)']],
    'lib/classes/context.php' => ['context::instance_by_id' => ['@return' => '@return ($strictness is 2 ? context : context|false)']],
    'lib/moodlelib.php' => ['get_file_storage' => ['@return' => '@return ($reset is true ? null : file_storage)']],
    'lib/filelib.php' => ['file_prepare_draft_area' => ['@param int $itemid' => '@param int|null $itemid']],
    'lib/datalib.php' => ['get_coursemodule_from_id' => ['@return' => '@return ($strictness is 2 ? stdClass : stdClass|false)']],
    'lib/clilib.php' => ['cli_error' => ['@return' => '@return never']],
    'course/moodleform_mod.php' => ['moodleform_mod::get_course' => ['@return' => '@return stdClass']],
    'lib/xmldb/xmldb_table.php' => [
        'xmldb_table::add_index' => ['@param int $type' => '@param bool $type'],
        // Typo in core: "xmlddb_field".
        'xmldb_table::add_field' => ['@return' => '@return xmldb_field'],
    ],
    'lib/xmldb/xmldb_index.php' => ['xmldb_index::__construct' => ['@param string $type' => '@param bool|null $type']],
    'lib/filestorage/file_storage.php' => ['file_storage::get_file' => ['@return' => '@return stored_file|false']],
    'lib/classes/lock/lock_factory.php' => ['lock_factory::get_lock' => ['@return' => '@return \core\lock\lock|false']],
    // The method's own text documents arrays, NOT_MAPPED strings and false.
    'lib/classes/event/base.php' => [
        'base::get_objectid_mapping' => ['@return' => '@return array<string, string>|string|false'],
        'base::get_other_mapping' => ['@return' => '@return array<string, mixed>|false'],
    ],
    // "context" in the docblock resolves inside the interface's namespace.
    'privacy/classes/local/request/core_user_data_provider.php' => [
        'core_user_data_provider::delete_data_for_all_users_in_context' => ['@param   context' => '@param \context $context'],
    ],
    // Every driver returns the rows as stdClass objects ("An array of Objects").
    'lib/dml/moodle_database.php' => [
        'moodle_database::get_records' => ['@return' => '@return array<stdClass>'],
        'moodle_database::get_records_list' => ['@return' => '@return array<stdClass>'],
        'moodle_database::get_records_select' => ['@return' => '@return array<stdClass>'],
        'moodle_database::get_records_sql' => ['@return' => '@return array<stdClass>'],
    ],
];

/**
 * Replace one tag line in the docblock of a function or method.
 *
 * @param string $code
 * @param string $name function or Class::method
 * @param string $old The tag the line starts with: a return tag, or a param tag with type and name
 * @param string $new The replacement tag line
 * @return string|null The new code, or null when the declaration or tag was not found
 */
function sast_retag(string $code, string $name, string $old, string $new): ?string {
    $marked = sast_annotate($code, $name, ['@sast-retag']);
    if ($marked === null) {
        return null;
    }
    $mark = strpos($marked, '@sast-retag');
    $start = strrpos(substr($marked, 0, $mark), '/**');
    $block = substr($marked, $start, $mark - $start);
    $pattern = '/^([ \t]*\*[ \t]*)' . preg_quote($old, '/') . '(?=\s).*$/m';
    if (!preg_match($pattern, $block)) {
        return null;
    }
    $block = preg_replace($pattern, '${1}' . str_replace(['\\', '$'], ['\\\\', '\\$'], $new), $block, 1);
    $rest = substr($marked, $mark);
    // Drop the marker line again.
    $rest = substr($rest, strpos($rest, "\n") + 1);
    $block = substr($block, 0, strrpos($block, "\n") + 1);
    return substr($marked, 0, $start) . $block . $rest;
}

/**
 * Replace aliased names in class headers by the current class name.
 *
 * @param string $code
 * @param string[] $lower lower-case alias => current name
 * @return string
 */
function sast_canonicalise(string $code, array $lower): string {
    $tokens = token_get_all($code);
    $state = ['namespace' => '', 'uses' => [], 'inheader' => false];
    $out = '';
    foreach (array_keys($tokens) as $i) {
        $out .= sast_canonical_token($tokens, $i, $state, $lower);
    }
    return $out;
}

/**
 * One token of sast_canonicalise(), with the walk's state.
 *
 * @param mixed[] $tokens
 * @param int $i
 * @param mixed[] $state Updated in place
 * @param string[] $lower lower-case alias => current name
 * @return string The token's text, canonicalised where it names an aliased parent
 */
function sast_canonical_token(array $tokens, int $i, array &$state, array $lower): string {
    $t = $tokens[$i];
    if (!is_array($t)) {
        if (in_array($t, ['{', ';'], true)) {
            $state['inheader'] = false;
        }
        return $t;
    }
    if (!$state['inheader']) {
        sast_track($tokens, $i, $state['namespace'], $state['uses']);
    }
    if (in_array($t[0], [T_EXTENDS, T_IMPLEMENTS], true)) {
        $state['inheader'] = true;
    } else if ($state['inheader'] && in_array($t[0], SAST_NAME_TOKENS, true)) {
        $full = strtolower(sast_resolve($t[1], $state['namespace'], $state['uses']));
        return isset($lower[$full]) ? '\\' . $lower[$full] : $t[1];
    }
    return $t[1];
}

/**
 * Add lines to the docblock of a function or method.
 *
 * @param string $code
 * @param string $name function or Class::method
 * @param string[] $lines
 * @return string|null The new code, or null when the declaration was not found
 */
function sast_annotate(string $code, string $name, array $lines): ?string {
    $parts = explode('::', $name);
    $function = end($parts);
    $offset = 0;
    if (count($parts) === 2) {
        if (!preg_match('/\n(?:abstract\s+|final\s+)?(?:class|interface)\s+' . preg_quote($parts[0], '/') . '\b/', $code, $m,
                PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $offset = $m[0][1];
    }
    $pattern = '/\/\*\*(?:(?!\*\/).)*?\*\/\s*(?:(?:abstract|public|protected|private|static|final)\s+)*function\s+'
        . preg_quote($function, '/') . '\s*\(/s';
    if (!preg_match($pattern, $code, $m, PREG_OFFSET_CAPTURE, $offset)) {
        return null;
    }
    $block = $m[0][0];
    $end = strpos($block, '*/');
    $indent = preg_match('/\n([ \t]*)\*\//', substr($block, 0, $end + 2), $im) ? $im[1] : ' ';
    $insert = '';
    foreach ($lines as $line) {
        $insert .= $indent . '* ' . $line . "\n";
    }
    $lineend = strrpos(substr($block, 0, $end), "\n");
    $newblock = substr($block, 0, $lineend + 1) . $insert . substr($block, $lineend + 1);
    return substr($code, 0, $m[0][1]) . $newblock . substr($code, $m[0][1] + strlen($block));
}

$target = $builddir . '/moodle';
if (is_dir($target)) {
    $remove = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($target, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($remove as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
}
$copied = 0;
foreach (CORE_PATHS as $path) {
    $source = $root . '/' . $path;
    if (is_file($source)) {
        $files = [$source];
    } else if (is_dir($source)) {
        $files = [];
        $it = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
            new RecursiveDirectoryIterator($source, FilesystemIterator::SKIP_DOTS),
            static fn(SplFileInfo $f): bool => !in_array($f->getFilename(), ['tests', 'vendor', 'node_modules', 'amd'], true)
        ));
        foreach ($it as $f) {
            if ($f->getExtension() === 'php') {
                $files[] = $f->getPathname();
            }
        }
    } else {
        fwrite(STDERR, "Core path missing: $path\n");
        exit(1);
    }
    foreach ($files as $file) {
        $relative = substr($file, strlen($root) + 1);
        $code = sast_canonicalise((string) file_get_contents($file), $lower);
        foreach (CORRECTIONS[$relative] ?? [] as $name => $tags) {
            foreach ($tags as $old => $new) {
                $corrected = sast_retag($code, $name, $old, $new);
                if ($corrected === null) {
                    fwrite(STDERR, "Type correction target not found: $relative $name $old\n");
                    exit(1);
                }
                $code = $corrected;
            }
        }
        foreach (TAINT[$relative] ?? [] as $name => $lines) {
            $annotated = sast_annotate($code, $name, $lines);
            if ($annotated === null) {
                fwrite(STDERR, "Taint annotation target not found: $relative $name\n");
                exit(1);
            }
            $code = $annotated;
        }
        $dest = $target . '/' . $relative;
        if (!is_dir(dirname($dest)) && !mkdir(dirname($dest), 0777, true)) {
            fwrite(STDERR, "Cannot create " . dirname($dest) . "\n");
            exit(1);
        }
        if (file_put_contents($dest, $code) === false) {
            fwrite(STDERR, "Cannot write $dest\n");
            exit(1);
        }
        $copied++;
    }
}
foreach (array_merge(array_keys(TAINT), array_keys(CORRECTIONS)) as $relative) {
    if (!is_file($target . '/' . $relative)) {
        fwrite(STDERR, "Annotated file not copied: $relative\n");
        exit(1);
    }
}

$out = "<?php\n// Generated by tools/sast/psalm-prepare.php. Do not edit.\n";
foreach ($aliases as $alias => $original) {
    $out .= 'class_alias(' . var_export($original, true) . ', ' . var_export($alias, true) . ");\n";
}
if (file_put_contents($builddir . '/moodle-aliases.phpstub', $out) === false) {
    fwrite(STDERR, "Cannot write $builddir/moodle-aliases.phpstub\n");
    exit(1);
}
fwrite(STDOUT, count($aliases) . " aliases, $copied core files prepared in $builddir\n");
exit(0);
