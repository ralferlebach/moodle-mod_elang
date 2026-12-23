#!/usr/bin/env bash
# Negative and positive fixtures for tools/i18n_scan.php (#46 DoD1).
#
# A scan that finds nothing proves something only if it demonstrably finds what
# it is meant to find. Each case builds a minimal plugin tree in a temporary
# directory and runs the real scanner against it: one hard-coded literal per
# language and output channel must fail the scan, their localised counterparts
# must pass it, and a scan that cannot run as configured must not report green.
#
# Usage: bash tools/test_i18n_scan.sh
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
scan="$here/i18n_scan.php"
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
fail=0

expect() { # expect WANTED-EXIT DESCRIPTION [--grep PATTERN] COMMAND...
  local want=$1 what=$2; shift 2
  local pattern=''
  if [[ $1 == --grep ]]; then pattern=$2; shift 2; fi
  "$@" > "$work/out" 2>&1; local got=$?
  if [[ $got == "$want" ]] && { [[ -z $pattern ]] || grep -qE -- "$pattern" "$work/out"; }; then
    echo "ok   - $what (exit $got)"
  else
    echo "FAIL - $what: expected exit $want${pattern:+ and output matching /$pattern/}, got exit $got"
    sed 's/^/       /' "$work/out"; fail=1
  fi
}

# A minimal plugin tree with one file.
tree() { # tree NAME RELATIVE-PATH CONTENT
  local dir="$work/$1"
  mkdir -p "$dir/$(dirname "$2")" "$dir/tools"
  printf '<?php\n$plugin = new stdClass();\n' > "$dir/version.php"
  [[ -f "$dir/tools/i18n_scan_exceptions.txt" ]] || printf '# none\n' > "$dir/tools/i18n_scan_exceptions.txt"
  printf '%s\n' "$3" > "$dir/$2"
  echo "$dir"
}

# Hard-coded text, one case per channel. Each must fail.
d=$(tree php-echo index.php "<?php echo 'Nothing to migrate.';")
expect 1 "PHP: echo of an English sentence is found" --grep 'index.php:1: \[output\] "Nothing to migrate."' php "$scan" --root="$d"
d=$(tree php-cli cli/run.php "<?php cli_writeln('Done');")
expect 1 "PHP: a single capitalised word in cli_writeln is found" --grep '\[output\] "Done"' php "$scan" --root="$d"
d=$(tree php-mtrace classes/task/t.php "<?php mtrace(\"  elang {\$id}: migrated ({\$n} cues, \" . \$x);")
expect 1 "PHP: a sentence fragment interpolated into mtrace is found" --grep 'migrated' php "$scan" --root="$d"
d=$(tree php-concat admin.php "<?php \$row = s(\$name) . ' (id ' . \$id . ')';")
expect 1 "PHP: an id glued to a name with ' (id ' is found" --grep '" \(id "' php "$scan" --root="$d"
d=$(tree php-glue lib.php "<?php \$title = get_string('a', 'mod_x') . ': ' . \$value;")
expect 1 "PHP: punctuation glued to get_string() is found" --grep '\[concat\] ": "' php "$scan" --root="$d"
d=$(tree php-exception classes/x.php "<?php throw new moodle_exception('The file could not be read.');")
expect 1 "PHP: an English exception message is found" --grep 'could not be read' php "$scan" --root="$d"
d=$(tree js-text amd/src/x.js "status.textContent = 'The editor could not be loaded.';")
expect 1 "AMD: an English literal assigned to textContent is found" --grep '\[output\] "The editor could not be loaded."' php "$scan" --root="$d"
d=$(tree js-aria amd/src/x.js "button.setAttribute('aria-label', 'Close');")
expect 1 "AMD: an English aria-label is found" --grep '\[output\] "Close"' php "$scan" --root="$d"
d=$(tree js-template amd/src/x.js 'el.textContent = `${strings.player_statehinted}: ${hint}`;')
expect 1 "AMD: a translated string glued to a value in a template literal is found" --grep '\[concat\]' php "$scan" --root="$d"
d=$(tree tsx-text js/src/C.tsx 'export const C = () => (<p className="x">Save draft</p>);')
expect 1 "TSX: JSX text is found" --grep '\[output\] "Save draft"' php "$scan" --root="$d"
d=$(tree tsx-attr js/src/C.tsx 'export const C = () => (<button aria-label="Close dialog" />);')
expect 1 "TSX: a literal aria-label is found" --grep '\[output\] "Close dialog"' php "$scan" --root="$d"
d=$(tree tsx-glue js/src/C.tsx "export const C = () => (<p>{t('editor_gaprange')}: {a}–{b}</p>);")
expect 1 "TSX: punctuation between t() and a value is found" --grep '\[concat\]' php "$scan" --root="$d"
d=$(tree ts-unit js/src/size.ts "export const size = (n: number): string => n + ' KB';")
expect 1 "TS: a unit glued to a number is found" --grep '" KB"' php "$scan" --root="$d"
d=$(tree mustache-text templates/x.mustache '<div><p>Loading the exercise</p></div>')
expect 1 "Mustache: template text is found" --grep '\[output\] "Loading the exercise"' php "$scan" --root="$d"
d=$(tree mustache-attr templates/x.mustache '<section aria-label="Transcript"></section>')
expect 1 "Mustache: a literal aria-label is found" --grep '\[output\] "Transcript"' php "$scan" --root="$d"

# Localised counterparts and non-text literals. Each must pass.
d=$(tree ok-php index.php "<?php
echo get_string('migratev1_notablespresent', 'mod_elang');
cli_writeln(get_string('done', 'mod_elang', (object) ['id' => 1]));
\$sql = 'SELECT id FROM {elang} WHERE course = :course ORDER BY id ASC';
throw new coding_exception('Developer message for a programming error.');
debugging('Developer message.', DEBUG_DEVELOPER);
echo html_writer::div('', 'form-check mb-2');
echo \$OUTPUT->notification(get_string('x', 'mod_elang'), 'info');")
expect 0 "PHP: Language API calls, SQL, developer channels and class lists pass" php "$scan" --root="$d"
d=$(tree ok-js amd/src/x.js "Log.error(new Error('Bundle did not load.'));
const region = document.querySelector('[data-region=\"status\"]');
region.textContent = strings.player_ready;
link.setAttribute('aria-label', fill(strings.player_gaplinkfor, label));
reject(new Error('Bundle did not load.'));")
expect 0 "AMD: strings from core/str, selectors and logged errors pass" php "$scan" --root="$d"
d=$(tree ok-tsx js/src/C.tsx "export const C = ({t}: P) => (
    <button className=\"btn btn-secondary\" aria-label={t('editor_importcancel')} onClick={() => go(1)}>
        <span aria-hidden=\"true\">&times;</span>
        {fillString(t('editor_timerange'), {start: a, end: b})}
    </button>
);
const [x, setX] = useState<Media | null>(null);")
expect 0 "TSX: t() lookups, entities, class names and type arguments pass" php "$scan" --root="$d"
d=$(tree ok-mustache templates/x.mustache '{{!
    @template mod_x/x
    Example context (json): {"a": "Some example text"}
}}
<div data-loaderror="{{#cleanstr}} player_loaderror, mod_elang {{/cleanstr}}">
    <p>{{#str}} player_loading, mod_elang {{/str}}</p>
    <section aria-label="{{#str}} player_transcriptheading, mod_elang {{/str}}">{{name}}</section>
</div>')
expect 0 "Mustache: str/cleanstr helpers, variables and comments pass" php "$scan" --root="$d"

# The exceptions list: a listed literal passes, a stale entry fails, a reason is required.
d=$(tree exc-ok index.php "<?php echo 'Nothing to migrate.';")
printf 'index.php|Nothing to migrate|a reason\n' > "$d/tools/i18n_scan_exceptions.txt"
expect 0 "an excepted literal with a reason passes" php "$scan" --root="$d"
printf 'index.php|Nothing to migrate|a reason\nindex.php|Gone long ago|another reason\n' > "$d/tools/i18n_scan_exceptions.txt"
expect 1 "a stale exception fails the scan" --grep 'STALE EXCEPTION' php "$scan" --root="$d"
printf 'index.php|Nothing to migrate|\n' > "$d/tools/i18n_scan_exceptions.txt"
expect 2 "an exception without a reason is a configuration error" php "$scan" --root="$d"

# A scan that cannot run must not be green.
mkdir -p "$work/empty/tools"; printf '<?php\n' > "$work/empty/version.php"; printf '# none\n' > "$work/empty/tools/i18n_scan_exceptions.txt"
expect 2 "a tree without any source file is an error, not a clean scan" php "$scan" --root="$work/empty"
expect 2 "a directory that is not a plugin is an error" php "$scan" --root="$work/does-not-exist"
d=$(tree noexc index.php "<?php echo get_string('x', 'mod_x');"); rm "$d/tools/i18n_scan_exceptions.txt"
expect 2 "a missing exceptions file is an error" php "$scan" --root="$d"

# The real tree.
expect 0 "the plugin itself scans clean" php "$scan" --root="$here/.."

if [[ $fail != 0 ]]; then
  echo "FAIL: i18n scan fixtures"
  exit 1
fi
echo "OK: i18n scan fixtures"
