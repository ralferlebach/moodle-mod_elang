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
 * PHP branch measurement for mod_elang (#49 AK1).
 *
 * Why this exists: pcov measures lines only. Xdebug's branch/path mode
 * (--path-coverage) is the usual tool, but under Moodle's PHPUnit bootstrap it
 * does not finish: a 44-test file that takes 29 s with line coverage was
 * stopped after more than 10 minutes, and the grading tests exhausted 2 GB in
 * xdebug_get_code_coverage() (measured on Moodle 4.5, PHP 8.3, Xdebug 3.2;
 * docs/dev/coverage.md). So branches are measured the way Istanbul measures
 * them for JavaScript: by instrumenting a copy of the code.
 *
 *   php branches.php instrument <moodle root> <plugin dir> <out dir>
 *       Writes an instrumented copy of every production PHP file to
 *       <out dir>/src/, the decision map to <out dir>/branchmap.json and the
 *       include map (original path => copy) to <out dir>/includemap.json. The
 *       plugin itself is not touched: tests/coverage/branch_include.php,
 *       loaded with auto_prepend_file and ELANG_BRANCH_INCLUDE, serves the
 *       copies on include only. Each decision
 *       gets a probe that records its outcome and returns the original value:
 *         if / elseif / while / do-while / for condition  true, false
 *         ternary (also ?:)                             true, false
 *         ??                                            left used, right used
 *         && / and                                      right operand evaluated,
 *                                                       short-circuited (left false)
 *         || / or                                       right operand evaluated,
 *                                                       short-circuited (left true)
 *         switch case with statements, match arm        taken
 *         catch block                                   taken
 *       So every operand that can be skipped is a branch of its own: the
 *       left operand of each && / || must have taken both values for both
 *       outcomes to count (short-circuit per operand, as Istanbul counts the
 *       operands of a logical expression in JavaScript).
 *       Probes are inserted inside existing lines, never as new lines, so
 *       line numbers — and pcov's line coverage of the same run — stay those
 *       of the original. Constant expressions (defaults, constants,
 *       attributes) cannot call functions and are left alone.
 *
 *   php branches.php report <map.json> <hits dir> <out.lcov> [<exclusions.json>]
 *       Writes LCOV BRDA records for every outcome of the map, taken or not,
 *       with paths relative to the plugin root. The only outcomes left out
 *       are those listed one by one in tests/coverage/branch_exclusions.json
 *       (or the given file): each entry names file, line, kind, expression
 *       and outcome and must match exactly one outcome of the map. An entry
 *       that matches none or several, or an excluded outcome that was taken
 *       (so it is not unreachable), stops the report with exit 1.
 *
 * Not part of the plugin: excluded from release archives by .gitattributes.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// Runs on its own, without Moodle: there is no config.php to include.
// phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState
// The visitor methods enterNode()/leaveNode() are named by nikic/php-parser.
// phpcs:disable moodle.NamingConventions.ValidFunctionName.LowercaseMethod
define('CLI_SCRIPT', true);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

/**
 * Print usage and stop.
 *
 * @return void
 */
function mod_elang_branches_usage(): void {
    fwrite(STDERR, "Usage: php branches.php instrument <moodle root> <plugin dir> <out dir>\n"
        . "       php branches.php report <map.json> <hits dir> <out.lcov> [<exclusions.json>]\n");
    exit(2);
}

/**
 * Production PHP files of the plugin, as the php and php_entry scopes of tests/coverage/gate.json define them.
 *
 * @param string $root plugin root
 * @return string[] relative paths
 */
function mod_elang_branches_files(string $root): array {
    $config = json_decode((string) file_get_contents(__DIR__ . '/gate.json'), true);
    $toregex = static function (string $glob): string {
        $regex = '';
        $length = strlen($glob);
        for ($i = 0; $i < $length; $i++) {
            if (substr($glob, $i, 3) === '**/') {
                $regex .= '(?:.*/)?';
                $i += 2;
            } else if ($glob[$i] === '*') {
                $regex .= '[^/]*';
            } else {
                $regex .= preg_quote($glob[$i], '~');
            }
        }
        return '~^' . $regex . '$~';
    };
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $file) {
        $relative = substr($file->getPathname(), strlen($root) + 1);
        $in = false;
        foreach (['php', 'php_entry'] as $name) {
            $scope = $config['scopes'][$name];
            foreach ($scope['include'] as $glob) {
                $in = $in || preg_match($toregex($glob), $relative);
            }
            foreach (array_merge($scope['exclude'] ?? [], $config['excluded']) as $rule) {
                if (preg_match($toregex($rule['glob']), $relative)) {
                    $in = false;
                    break 2;
                }
            }
        }
        if ($in) {
            $files[] = $relative;
        }
    }
    sort($files);
    return $files;
}

/**
 * Read the individually listed outcome exclusions and match them against the map.
 *
 * An entry excludes exactly one outcome: same file, line, kind, expression
 * (whitespace-normalised source of the decision, as in the map) and outcome
 * index. There are no patterns. An entry without a reason, or one that
 * matches no outcome or more than one, is an error: a changed line must be
 * reviewed again.
 *
 * @param string $file exclusions JSON
 * @param array $map instrumentation map
 * @return array<string,array> "file|id|outcome" => entry
 */
function mod_elang_branches_exclusions(string $file, array $map): array {
    $data = json_decode((string) file_get_contents($file), true);
    if (!is_array($data) || !isset($data['outcomes']) || !is_array($data['outcomes'])) {
        fwrite(STDERR, "$file: not an exclusion list (object with an \"outcomes\" array).\n");
        exit(1);
    }
    $excluded = [];
    foreach ($data['outcomes'] as $index => $entry) {
        foreach (['file', 'line', 'kind', 'expression', 'outcome', 'category', 'reason'] as $field) {
            if (!isset($entry[$field]) || $entry[$field] === '') {
                fwrite(STDERR, "$file: entry $index has no $field.\n");
                exit(1);
            }
        }
        $matches = [];
        foreach ($map[$entry['file']] ?? [] as $decision) {
            [$id, $line, $kind, $outcomes] = $decision;
            if (
                $line === $entry['line'] && $kind === $entry['kind'] && ($decision[4] ?? null) === $entry['expression']
                    && $entry['outcome'] >= 0 && $entry['outcome'] < $outcomes
            ) {
                $matches[] = $entry['file'] . '|' . $id . '|' . $entry['outcome'];
            }
        }
        if (count($matches) !== 1) {
            fwrite(STDERR, sprintf(
                "%s: entry %d (%s:%d %s %s, outcome %d) matches %d outcomes of the map, not exactly one: review it again.\n",
                $file,
                $index,
                $entry['file'],
                $entry['line'],
                $entry['kind'],
                $entry['expression'],
                $entry['outcome'],
                count($matches)
            ));
            exit(1);
        }
        if (isset($excluded[$matches[0]])) {
            fwrite(STDERR, "$file: entry $index lists an outcome twice.\n");
            exit(1);
        }
        $excluded[$matches[0]] = $entry;
    }
    return $excluded;
}

if ($argc !== 5 && !($argc === 6 && $argv[1] === 'report')) {
    mod_elang_branches_usage();
}

if ($argv[1] === 'report') {
    [, , $mapfile, $hitsdir, $out] = $argv;
    $exclusionsfile = $argv[5] ?? __DIR__ . '/branch_exclusions.json';
    $map = json_decode((string) file_get_contents($mapfile), true);
    if (!is_array($map)) {
        fwrite(STDERR, "$mapfile is not an instrumentation map.\n");
        exit(1);
    }
    $excluded = mod_elang_branches_exclusions($exclusionsfile, $map);
    $hits = [];
    $files = glob(rtrim($hitsdir, '/') . '/*.json') ?: [];
    foreach ($files as $file) {
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data)) {
            fwrite(STDERR, "Unreadable hits file: $file\n");
            exit(1);
        }
        foreach ($data as $key => $count) {
            $hits[$key] = ($hits[$key] ?? 0) + (int) $count;
        }
    }
    if ($files === []) {
        fwrite(STDERR, "No branch hits recorded in $hitsdir: the probes were not active.\n");
        exit(1);
    }
    $lcov = '';
    $total = 0;
    $taken = 0;
    $skipped = 0;
    ksort($map);
    foreach ($map as $relative => $decisions) {
        $lcov .= "TN:\nSF:$relative\n";
        $brf = 0;
        $brh = 0;
        foreach ($decisions as [$id, $line, $kind, $outcomes]) {
            $counts = [];
            for ($outcome = 0; $outcome < $outcomes; $outcome++) {
                $counts[$outcome] = $hits[$relative . '|' . $id . '|' . $outcome] ?? 0;
            }
            if ($kind === 'coalesce') {
                // Outcome 0 was counted on every evaluation; the evaluations
                // that used the right side are not "left used".
                $counts[0] -= $counts[1];
            }
            foreach ($counts as $outcome => $count) {
                if (isset($excluded[$relative . '|' . $id . '|' . $outcome])) {
                    if ($count > 0) {
                        fwrite(STDERR, "$relative:$line ($kind, outcome $outcome) is listed as unreachable in "
                            . "$exclusionsfile but was taken $count times: the exclusion is wrong.\n");
                        exit(1);
                    }
                    $skipped++;
                    continue;
                }
                $lcov .= "BRDA:$line,$id,$outcome,$count\n";
                $brf++;
                $brh += $count > 0 ? 1 : 0;
            }
        }
        $lcov .= "BRF:$brf\nBRH:$brh\nend_of_record\n";
        $total += $brf;
        $taken += $brh;
    }
    file_put_contents($out, $lcov);
    printf(
        "%d hit files, %d files, %d of %d branch outcomes taken (%.2f%%), %d listed outcomes excluded\n",
        count($files),
        count($map),
        $taken,
        $total,
        $total ? 100 * $taken / $total : 100,
        $skipped
    );
    exit(0);
}

if ($argv[1] !== 'instrument') {
    mod_elang_branches_usage();
}
[, , $moodleroot, $plugin, $outdir] = $argv;
$plugin = rtrim(realpath($plugin), '/');
if (!is_dir($outdir) && !mkdir($outdir, 0777, true)) {
    fwrite(STDERR, "Cannot create $outdir\n");
    exit(1);
}
$outdir = rtrim(realpath($outdir), '/');
if (strpos($outdir . '/', $plugin . '/') === 0) {
    fwrite(STDERR, "The output directory must not be inside the plugin.\n");
    exit(1);
}
require(rtrim($moodleroot, '/') . '/vendor/autoload.php');

use PhpParser\Node;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;

/**
 * Collects the edits for one file.
 *
 * @package    mod_elang
 * @copyright  2026 Ralf Erlebach
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_elang_branches_visitor extends NodeVisitorAbstract {
    /** @var array[] [offset, group, priority, text] */
    public $edits = [];
    /** @var array[] [id, line, kind, outcomes, expression] */
    public $decisions = [];
    /** @var int depth inside constant expressions */
    private $constant = 0;
    /** @var string file key */
    private $key;
    /** @var string source */
    private $source;

    /**
     * Constructor.
     *
     * @param string $key file key (relative path)
     * @param string $source file contents
     */
    public function __construct(string $key, string $source) {
        $this->key = var_export($key, true);
        $this->source = $source;
    }

    /**
     * Whether a node opens a constant-expression context.
     *
     * @param Node $node
     * @return bool
     */
    private static function is_constant_context(Node $node): bool {
        return $node instanceof Node\Const_ || $node instanceof Node\Param || $node instanceof Node\Attribute
            || $node instanceof Node\PropertyItem || $node instanceof Node\StaticVar
            || $node instanceof Node\Stmt\EnumCase || $node instanceof Node\Stmt\Declare_;
    }

    /**
     * The source of nodes, whitespace collapsed: what a decision is about.
     *
     * @param Node[] $nodes
     * @param string $glue
     * @return string
     */
    private function text(array $nodes, string $glue = ', '): string {
        $parts = [];
        foreach ($nodes as $node) {
            $start = $node->getStartFilePos();
            $parts[] = preg_replace('/\s+/', ' ', substr($this->source, $start, $node->getEndFilePos() + 1 - $start));
        }
        return implode($glue, $parts);
    }

    /**
     * Register a decision.
     *
     * @param Node $node
     * @param string $kind
     * @param int $outcomes
     * @param string $expression source of the condition (see text())
     * @return int id
     */
    private function decision(Node $node, string $kind, int $outcomes, string $expression): int {
        $id = count($this->decisions);
        $this->decisions[] = [$id, $node->getStartLine(), $kind, $outcomes, $expression];
        return $id;
    }

    /**
     * Wrap an expression in a probe call.
     *
     * @param Node\Expr $expr
     * @param string $prefix call up to and including the comma before the value
     * @return void
     */
    private function wrap(Node\Expr $expr, string $prefix): void {
        $start = $expr->getStartFilePos();
        $end = $expr->getEndFilePos() + 1;
        $span = $end - $start;
        $this->edits[] = [$start, 1, -$span, $prefix];
        $this->edits[] = [$end, 0, $span, ')'];
    }

    /**
     * Insert a statement before a position.
     *
     * @param int $offset
     * @param string $text
     * @return void
     */
    private function insert(int $offset, string $text): void {
        $this->edits[] = [$offset, 2, 0, $text];
    }

    /**
     * Record edits for decision nodes.
     *
     * @param Node $node
     * @return null
     */
    public function enterNode(Node $node) {
        if (self::is_constant_context($node)) {
            $this->constant++;
        }
        if ($this->constant > 0) {
            return null;
        }
        $probe = '\\mod_elang_branch_probe::';
        if (
            $node instanceof Node\Stmt\If_ || $node instanceof Node\Stmt\ElseIf_ || $node instanceof Node\Stmt\While_
                || $node instanceof Node\Stmt\Do_
        ) {
            $id = $this->decision($node, 'if', 2, $this->text([$node->cond]));
            $this->wrap($node->cond, "{$probe}d({$this->key}, $id, ");
        } else if ($node instanceof Node\Stmt\For_ && $node->cond) {
            $id = $this->decision($node, 'for', 2, $this->text([end($node->cond)]));
            $this->wrap(end($node->cond), "{$probe}d({$this->key}, $id, ");
        } else if ($node instanceof Node\Expr\Ternary) {
            $id = $this->decision($node, 'ternary', 2, $this->text([$node->cond]));
            $this->wrap($node->cond, "{$probe}d({$this->key}, $id, ");
        } else if ($node instanceof Node\Expr\BinaryOp\Coalesce) {
            // Outcome 0 (left used) is counted by the outer probe on every
            // evaluation and taken back by the right-hand probe; see report.
            $id = $this->decision($node, 'coalesce', 2, $this->text([$node]));
            $this->wrap($node, "{$probe}t({$this->key}, $id, 0, ");
            $this->wrap($node->right, "{$probe}t({$this->key}, $id, 1, ");
        } else if (
            $node instanceof Node\Expr\BinaryOp\BooleanAnd || $node instanceof Node\Expr\BinaryOp\LogicalAnd
                || $node instanceof Node\Expr\BinaryOp\BooleanOr || $node instanceof Node\Expr\BinaryOp\LogicalOr
        ) {
            // Short-circuit per operand: the value of the left operand decides
            // whether the right one runs (outcome 0) or is skipped (outcome 1).
            $and = $node instanceof Node\Expr\BinaryOp\BooleanAnd || $node instanceof Node\Expr\BinaryOp\LogicalAnd;
            $id = $this->decision($node, $and ? 'and' : 'or', 2, $this->text([$node]));
            $this->wrap($node->left, "{$probe}" . ($and ? 'a' : 'o') . "({$this->key}, $id, ");
        } else if ($node instanceof Node\Stmt\Case_ && $node->stmts) {
            $id = $this->decision($node, 'case', 1, $node->cond ? 'case ' . $this->text([$node->cond]) : 'default');
            $this->insert($node->stmts[0]->getStartFilePos(), "{$probe}t({$this->key}, $id, 0); ");
        } else if ($node instanceof Node\MatchArm) {
            $id = $this->decision($node, 'match', 1, $node->conds ? $this->text($node->conds) : 'default');
            $this->wrap($node->body, "{$probe}t({$this->key}, $id, 0, ");
        } else if ($node instanceof Node\Stmt\Catch_) {
            $id = $this->decision($node, 'catch', 1, $this->text($node->types, '|'));
            if ($node->stmts) {
                $offset = $node->stmts[0]->getStartFilePos();
            } else {
                $offset = strpos($this->source, '{', $node->getStartFilePos()) + 1;
            }
            $this->insert($offset, "{$probe}t({$this->key}, $id, 0); ");
        }
        return null;
    }

    /**
     * Leave constant contexts.
     *
     * @param Node $node
     * @return null
     */
    public function leaveNode(Node $node) {
        if (self::is_constant_context($node)) {
            $this->constant--;
        }
        return null;
    }
}

$parser = (new ParserFactory())->createForHostVersion();
$probefile = __DIR__ . '/branch_probe.php';
$map = [];
$includes = [];
$decisions = 0;
foreach (mod_elang_branches_files($plugin) as $relative) {
    $path = $plugin . '/' . $relative;
    $source = (string) file_get_contents($path);
    $ast = $parser->parse($source);
    $visitor = new mod_elang_branches_visitor($relative, $source);
    $traverser = new NodeTraverser();
    $traverser->addVisitor($visitor);
    $traverser->traverse($ast);
    if (!$visitor->decisions) {
        continue;
    }
    $edits = $visitor->edits;
    // Load the probe class without adding a line: right after the opening
    // tag, or after a namespace declaration, which must come first.
    if (strpos($source, '<?php') !== 0) {
        fwrite(STDERR, "$relative does not start with <?php\n");
        exit(1);
    }
    $load = ' require_once(' . var_export($probefile, true) . ');';
    $at = 5;
    foreach ($ast as $stmt) {
        if ($stmt instanceof Node\Stmt\Namespace_ && $stmt->name !== null) {
            $at = strpos($source, ';', $stmt->name->getEndFilePos()) + 1;
        }
        break;
    }
    $edits[] = [$at, -1, 0, $load];
    usort($edits, static fn(array $a, array $b): int => [$a[0], $a[1], $a[2]] <=> [$b[0], $b[1], $b[2]]);
    $out = '';
    $pos = 0;
    foreach ($edits as [$offset, , , $text]) {
        $out .= substr($source, $pos, $offset - $pos) . $text;
        $pos = $offset;
    }
    $out .= substr($source, $pos);
    if (substr_count($out, "\n") !== substr_count($source, "\n")) {
        fwrite(STDERR, "$relative: instrumentation changed the line count\n");
        exit(1);
    }
    // The rewritten file must still be valid PHP.
    try {
        $parser->parse($out);
    } catch (PhpParser\Error $error) {
        fwrite(STDERR, "$relative: instrumented code does not parse: {$error->getMessage()}\n");
        exit(1);
    }
    $copy = $outdir . '/src/' . $relative;
    if (!is_dir(dirname($copy))) {
        mkdir(dirname($copy), 0777, true);
    }
    file_put_contents($copy, $out);
    $includes[realpath($path)] = $copy;
    $map[$relative] = $visitor->decisions;
    $decisions += count($visitor->decisions);
}
ksort($includes);
file_put_contents($outdir . '/branchmap.json', json_encode($map, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
file_put_contents($outdir . '/includemap.json', json_encode($includes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
printf("%d files instrumented, %d decisions\n", count($map), $decisions);
