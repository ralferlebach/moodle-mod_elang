#!/usr/bin/env python3
# This file is part of Moodle - http://moodle.org/
#
# Moodle is free software: you can redistribute it and/or modify
# it under the terms of the GNU General Public License as published by
# the Free Software Foundation, either version 3 of the License, or
# (at your option) any later version.
#
# Moodle is distributed in the hope that it will be useful,
# but WITHOUT ANY WARRANTY; without even the implied warranty of
# MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
# GNU General Public License for more details.
#
# You should have received a copy of the GNU General Public License
# along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

"""Reference inventory of mod_elang (#48).

Lists every symbol the plugin declares -- PHP classes, methods, global
functions and class constants, Mustache templates, AMD modules, TypeScript
modules and their exports (import graph from the esbuild entry of build.mjs),
assets (pix/, amd/build/, js/vendor/react/, styles.css), the export kinds,
the runtime registrations (services, capabilities, tasks, hooks, events,
subplugins), language strings with their AMOS status, test files and tool
scripts -- together with where it is referenced and who owns it,
including the ways Moodle reaches code without a literal call: lib.php
callbacks found by name, db/services.php, db/access.php, events, tasks,
backup steps, templates rendered by name, get_string() identifiers assembled
from a prefix, and form help buttons.

A symbol with no reference at all is reported as UNREFERENCED. That is a
candidate, not a verdict: every one is reviewed by hand before anything is
removed, and the review is recorded in docs/dev/dead-code-inventory.md.

Usage: python3 -I tools/reference_inventory.py <plugin-root> [--json out.json]
Exit code: 0 when the scan ran (findings are data, not failures), 2 when the
plugin root is not a mod_elang checkout. With --fail-on-unreferenced the exit
code is 1 when a non-allowlisted candidate remains.
"""

import json
import os
import re
import subprocess
import sys

# tools/sast/fixtures holds deliberately bad and good samples for the SAST
# rules (#54): they are inputs to tools/sast/run.sh fixtures, never code.
SKIP_DIRS = {'node_modules', '.git', 'amd/build', 'js/vendor', 'coverage', 'vendor', 'tools/sast/fixtures', 'tools/sast/build'}

# Functions core calls by name: "{modname}_{suffix}" or "mod_elang_{suffix}".
CORE_CALLBACK_SUFFIXES = {
    'supports', 'add_instance', 'update_instance', 'delete_instance', 'get_coursemodule_info',
    'grade_item_update', 'update_grades', 'reset_course_form_definition', 'reset_course_form_defaults',
    'reset_userdata', 'get_file_areas', 'pluginfile', 'extend_settings_navigation', 'is_branded',
}

# Methods core or a framework calls on a class it was handed.
FRAMEWORK_METHODS = {
    '__construct', 'execute', 'execute_parameters', 'execute_returns', 'get_name', 'init',
    'get_description', 'get_url', 'get_objectid_mapping', 'get_other_mapping', 'validate_data',
    'define_structure', 'define_my_settings', 'define_my_steps', 'encode_content_links',
    'define_decode_contents', 'define_decode_rules', 'define_restore_log_rules',
    'define_restore_log_rules_for_course', 'after_execute', 'after_restore', 'process_elang',
    'export_for_template', 'definition', 'validation', 'definition_after_data', 'data_preprocessing',
    'data_postprocessing', 'add_completion_rules', 'completion_rule_enabled', 'get_data',
    'get_metadata', 'get_contexts_for_userid', 'get_users_in_context', 'export_user_data',
    'delete_data_for_all_users_in_context', 'delete_data_for_user', 'delete_data_for_users',
    'get_state', 'get_defined_custom_rules', 'get_custom_rule_descriptions', 'get_sort_order',
    'get_extra_overview_items', 'get_actions_overview', 'get_due_date_overview',
    'get_grades_overview', 'get_extra_submissions_overview', 'initialise', 'get_default_tab_order',
    'get_default_module_mapping', 'get_default_admin_more_mapping', 'is_uninstall_allowed',
    'get_manage_url', 'uninstall_cleanup', 'get_settings_section_name', 'load_settings',
    'is_enabled', 'get_enabled_plugins', 'enable_plugin', 'get_plugins', 'get_handler',
    'evaluate', 'normalise', 'reduce', 'handles', 'language_codes', 'setUp', 'tearDown',
    'setUpBeforeClass', 'tearDownAfterClass', 'process_version', 'process_cue', 'process_gap',
    'process_answer', 'process_hint', 'process_attempt', 'process_response', 'get_activity_overview',
    'get_other_values',
}

# Where the suffixes of an assembled string identifier come from. A string
# that matches an assembled prefix only counts as used when its suffix is one
# the code can actually produce; anything else under the prefix is reported.
ASSEMBLY_SOURCES = {
    'report_': ('classes/output/report_overview.php', r"SORTABLE = \[([^\]]*)\]", 'list'),
    'report_state_': ('classes/local/report/attempt_report.php', r"STATES = \[([^\]]*)\]", 'list'),
    'limitname_': ('classes/local/domain/content_validator.php', r"self::limit\([^;]*?'([a-z]+)'\)", 'each'),
    'provider_': ('classes/local/media/provider_registry.php', r"PROVIDERS = \[([^\]]*)\]", 'list'),
    'upgrade_v1notremoved_': ('classes/local/migration/v1_decommissioner.php', r"->reason = '([a-z]+)'", 'each'),
}

STANDARD_STRINGS = {
    'pluginname', 'modulename', 'modulenameplural', 'modulename_help', 'modulename_link',
    'pluginadministration', 'subplugintype_elangscript', 'subplugintype_elangscript_plural',
}


def walk(root, exts):
    """Yield repository-relative paths with one of the given extensions."""
    for base, dirs, files in os.walk(root):
        rel = os.path.relpath(base, root).replace(os.sep, '/')
        dirs[:] = sorted(d for d in dirs
                         if d not in SKIP_DIRS and (rel + '/' + d).lstrip('./') not in SKIP_DIRS
                         and not d.startswith('.') or d == '.github')
        for name in sorted(files):
            if name.endswith(exts):
                yield os.path.relpath(os.path.join(base, name), root).replace(os.sep, '/')


def read(root, path):
    with open(os.path.join(root, path), encoding='utf-8', errors='replace') as handle:
        return handle.read()


PHP_STRIPPER = r"""
$out = [];
foreach (json_decode(stream_get_contents(STDIN), true) as $path) {
    $text = '';
    foreach (token_get_all(file_get_contents($path)) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $text .= str_repeat("\n", substr_count($token[1], "\n"));
        } else {
            $text .= is_array($token) ? $token[1] : $token;
        }
    }
    $out[$path] = $text;
}
echo json_encode($out);
"""


def strip_php_comments(root, paths):
    """PHP sources without comments (line numbers kept), via PHP's own tokenizer.

    A regular expression cannot tell a comment from a string that merely
    contains one -- 'audio/*' opens a block comment to a naive pattern.
    """
    proc = subprocess.run(['php', '-r', PHP_STRIPPER], input=json.dumps([os.path.join(root, p) for p in paths]),
                          capture_output=True, text=True, check=True)
    stripped = json.loads(proc.stdout)
    return {p: stripped[os.path.join(root, p)] for p in paths}


def php_symbols(root, files):
    """Declared PHP symbols: classes, methods, functions and class constants."""
    symbols = []
    for path in files:
        source = read(root, path)
        namespace = re.search(r'^namespace\s+([^;]+);', source, re.M)
        namespace = namespace.group(1) if namespace else ''
        for match in re.finditer(r'^\s*(?:final\s+|abstract\s+)?(class|trait|interface)\s+(\w+)', source, re.M):
            symbols.append({'kind': match.group(1), 'name': match.group(2), 'namespace': namespace,
                            'file': path, 'line': source[:match.start()].count('\n') + 1})
        for match in re.finditer(
                r'^(\s*)((?:public|private|protected|static|final|abstract)\s+)*function\s+(\w+)\s*\(',
                source, re.M):
            indent = len(match.group(1))
            visibility = re.search(r'(public|private|protected)', match.group(0) or '')
            owner = re.findall(r'^\s*(?:final\s+|abstract\s+)?(?:class|trait|interface)\s+(\w+)',
                               source[:match.start()], re.M)
            symbols.append({
                'kind': 'method' if indent > 0 else 'function',
                'static': ' static ' in ' ' + match.group(0) + ' ',
                'owner': owner[-1] if owner and indent > 0 else '',
                'name': match.group(3),
                'visibility': visibility.group(1) if visibility else ('public' if indent > 0 else ''),
                'file': path, 'line': source[:match.start()].count('\n') + 1,
            })
        for match in re.finditer(r'^\s*(?:(?:public|private|protected)\s+)?const\s+(\w+)\s*=', source, re.M):
            symbols.append({'kind': 'const', 'name': match.group(1), 'file': path,
                            'line': source[:match.start()].count('\n') + 1})
    return symbols


def count_refs(name, kind, corpus, own_file, own_line):
    """Count uses of a PHP symbol across the corpus, excluding its declaration."""
    if kind in ('class', 'trait', 'interface'):
        pattern = re.compile(r'(?<![\w$])' + re.escape(name) + r'(?![\w])')
    elif kind == 'const':
        pattern = re.compile(r'(::|\bself::|\bstatic::)' + re.escape(name) + r'\b|\b' + re.escape(name) + r'\b')
    else:
        pattern = re.compile(r'(->|::|\b)' + re.escape(name) + r'\s*\(|[\'"]' + re.escape(name) + r'[\'"]')
    refs = []
    for path, text in corpus.items():
        for match in pattern.finditer(text):
            line = text[:match.start()].count('\n') + 1
            if path == own_file and line == own_line:
                continue
            # The declaration line itself, for functions and methods.
            snippet = text[text.rfind('\n', 0, match.start()) + 1:text.find('\n', match.end())]
            if re.search(r'function\s+' + re.escape(name) + r'\s*\(', snippet):
                continue
            if kind in ('class', 'trait', 'interface') and re.search(
                    r'(class|trait|interface)\s+' + re.escape(name) + r'\b', snippet):
                continue
            if kind == 'const' and re.search(r'const\s+' + re.escape(name) + r'\s*=', snippet):
                continue
            refs.append(f'{path}:{line}')
    return refs


def static_call_matches(symbol, ref, corpus):
    """Whether a reference to a static method really reaches the declaring class.

    Accepted: Owner::name(), $variable::name() (a class held in a variable), a
    'name' callable string, and self::/static::/parent::name() in a file that
    is the declaring one or mentions the owner (a subclass).
    """
    path, line = ref.rsplit(':', 1)
    text = corpus[path].split('\n')[int(line) - 1]
    name = re.escape(symbol['name'])
    owner = re.escape(symbol['owner'])
    if re.search(r'\b' + owner + r'::' + name + r'\s*\(|\$\w+::' + name + r'\s*\(|[\'"]' + name + r'[\'"]', text):
        return True
    if re.search(r'\b(self|static|parent)::' + name + r'\s*\(', text):
        return path == symbol['file'] or re.search(r'\b' + owner + r'\b', corpus[path]) is not None
    return False


def assembled_suffixes(root):
    """The suffixes each assembled prefix can really take, read from the code."""
    result = {}
    for prefix, (path, pattern, mode) in ASSEMBLY_SOURCES.items():
        text = read(root, path) if os.path.isfile(os.path.join(root, path)) else ''
        found = re.findall(pattern, text, re.S)
        if mode == 'list':
            found = re.findall(r"'([a-z0-9_]+)'", ' '.join(found))
        result[prefix] = set(found)
    return result


def lang_inventory(root, sources):
    """Language strings with their uses, literal and assembled."""
    source = read(root, 'lang/en/elang.php')
    declared = re.findall(r"^\$string\['([^']+)'\]", source, re.M)
    prefixes = set()
    helpbuttons = set()
    for path, text in sources.items():
        for match in re.finditer(r"""(?:get_string|getString|lang_string|key:)\s*\(?\s*['"]([a-z0-9_:]+_)['"]\s*[.+]""", text):
            prefixes.add(match.group(1))
        for match in re.finditer(r"""['"]([a-z0-9_]+_)['"]\s*\.\s*\$""", text):
            prefixes.add(match.group(1))
        for match in re.finditer(r"""`([a-z0-9_]+_)\$\{""", text):
            prefixes.add(match.group(1))
        for match in re.finditer(r"""addHelpButton\(\s*['"][^'"]+['"]\s*,\s*['"]([a-z0-9_]+)['"]""", text):
            helpbuttons.add(match.group(1))
    suffixes = assembled_suffixes(root)
    result = []
    for key in declared:
        literal = []
        testonly = []
        token = re.compile(r"""(?<![\w])['"`]""" + re.escape(key) + r"""['"`]|\{\{#str\}\}\s*""" + re.escape(key)
                           + r'\s*,|' + r"""(?<![\w:])""" + re.escape(key) + r"""(?=\s*,\s*mod_elang)""")
        for path, text in sources.items():
            if token.search(text):
                (testonly if path.startswith('tests/') else literal).append(path)
        how = []
        if literal:
            how.append('literal')
        if key in STANDARD_STRINGS:
            how.append('core-standard')
        if ':' in key and key.startswith('elang:'):
            how.append('capability')
        if key.endswith('_help') and key[:-5] in helpbuttons:
            how.append('helpbutton')
        if key.endswith('_desc') and key[:-5] in declared:
            how.append('setting-description-pair')
        # The longest matching prefix decides (report_state_ before report_).
        for prefix in sorted(prefixes, key=len, reverse=True):
            if key.startswith(prefix):
                known = suffixes.get(prefix)
                if known is None or key[len(prefix):] in known:
                    how.append('assembled:' + prefix)
                break
        result.append({'key': key, 'how': how, 'sources': sorted(literal)[:5], 'tests': sorted(testonly)[:3]})
    return result, sorted(prefixes)


# Ownership: the subsystem each path belongs to. The maintainer comes from
# .github/CODEOWNERS (one maintainer for everything, GOVERNANCE.md).
OWNERSHIP = [
    ('classes/external/', 'Webservices'), ('classes/local/domain/', 'Domäne (Versuche, Versionen, Inhalte)'),
    ('classes/local/grading/', 'Bewertung'), ('classes/local/migration/', 'V1-Migration/-Stilllegung'),
    ('classes/local/report/', 'Bericht'), ('classes/local/export/', 'Transkript-Export'),
    ('classes/local/import/', 'Untertitel-Import'), ('classes/local/media/', 'Medien/Anbieter'),
    ('classes/local/player/', 'Player-Einstellungen'), ('classes/local/settings/', 'Einstellungen'),
    ('classes/local/authoring/', 'Autorenwerkzeuge'), ('classes/privacy/', 'Privacy'), ('classes/event/', 'Ereignisse'),
    ('classes/task/', 'Aufgaben'), ('classes/output/', 'Ausgabe'), ('classes/form/', 'Formulare'),
    ('classes/completion/', 'Abschluss'), ('classes/courseformat/', 'Kursübersicht'), ('classes/navigation/', 'Navigation'),
    ('classes/plugininfo/', 'Subplugins'), ('classes/', 'Plugin-Klassen'), ('backup/', 'Sicherung/Wiederherstellung'),
    ('db/', 'Schema/Upgrade/Registrierung'), ('cli/', 'Kommandozeile (V1)'), ('amd/', 'Player/Editor-Lader (AMD)'),
    ('js/src/', 'Editor (TypeScript/React)'), ('js/vendor/', 'Editor-Bundle (generiert)'), ('js/tests/', 'Tests (Jest)'),
    ('templates/', 'Templates'), ('pix/', 'Icons'), ('lang/en/', 'Sprachstrings (Quelle für AMOS)'),
    ('lang/', 'Sprachpakete (AMOS nach Veröffentlichung)'), ('tests/', 'Tests'), ('tools/', 'Entwicklerwerkzeuge'),
    ('.github/', 'CI'), ('script/', 'Entwicklerwerkzeuge'), ('styles.css', 'Styles'), ('build.mjs', 'Build'),
]


def owner(path, maintainer):
    """The subsystem and maintainer of a repository path."""
    for prefix, area in OWNERSHIP:
        if path.startswith(prefix):
            return {'area': area, 'maintainer': maintainer}
    if '/' not in path and path.endswith('.php'):
        return {'area': 'Seiten/Kern-Callbacks', 'maintainer': maintainer}
    return {'area': 'nicht zugeordnet', 'maintainer': maintainer}


def maintainer_of(root):
    path = os.path.join(root, '.github', 'CODEOWNERS')
    if not os.path.isfile(path):
        return ''
    for line in read(root, '.github/CODEOWNERS').split('\n'):
        parts = line.split()
        if parts and parts[0] == '*' and len(parts) > 1:
            return parts[1]
    return ''


TS_IMPORT = re.compile(r"""(?:^|\n)\s*(import|export)\s+(type\s+)?([^;'"]*?)\s*from\s*['"]([^'"]+)['"]""")
TS_SIDE_EFFECT = re.compile(r"""(?:^|\n)\s*import\s+['"]([^'"]+)['"]""")
TS_DYNAMIC = re.compile(r"""\b(?:import|require)\(\s*['"]([^'"]+)['"]\s*\)""")
TS_EXPORT = re.compile(r'(?:^|\n)\s*export\s+(default\s+)?(?:declare\s+)?(?:async\s+)?'
                       r'(?:function\*?|const|let|var|class|interface|type|enum|abstract\s+class)\s+([A-Za-z_$][\w$]*)')
TS_EXPORT_LIST = re.compile(r'(?:^|\n)\s*export\s*\{([^}]*)\}(?!\s*from)')
TS_EXPORT_DEFAULT = re.compile(r'(?:^|\n)\s*export\s+default\s+(?!function|class|async)')


def resolve_ts(source, spec, modules):
    """The module a relative import names, or None for a package."""
    if not spec.startswith('.'):
        return None
    base = os.path.normpath(os.path.join(os.path.dirname(source), spec)).replace(os.sep, '/')
    for candidate in (base, base + '.ts', base + '.tsx', base + '/index.ts', base + '/index.tsx', base + '.js'):
        if candidate in modules:
            return candidate
    return None


def ts_inventory(root, maintainer):
    """TypeScript modules of js/src with their exports, the import graph and reachability.

    Entries are the esbuild entry points of build.mjs. An export counts as used
    when another module (production or test) imports it by name, imports the
    module as a namespace, or re-exports it; the entry's exports are the
    bundle's public surface. Jest tests (js/tests) import production modules
    too and are listed separately, as knip does with its test entries.
    """
    sources = [p for p in walk(root, ('.ts', '.tsx')) if p.startswith('js/src/')]
    tests = [p for p in walk(root, ('.ts', '.tsx')) if p.startswith('js/tests/')]
    texts = {p: read(root, p) for p in sources + tests}
    build = read(root, 'build.mjs') if os.path.isfile(os.path.join(root, 'build.mjs')) else ''
    entries = re.findall(r"entryPoints:\s*\[([^\]]*)\]", build)
    entries = re.findall(r"'([^']+)'", ' '.join(entries)) or ['js/src/mount.tsx']

    imports = {p: [] for p in texts}
    used = {p: set() for p in sources}
    usedbytests = {p: set() for p in sources}
    for path, text in texts.items():
        found = [(m.group(3), m.group(4)) for m in TS_IMPORT.finditer(text)]
        found += [('*', m.group(1)) for m in TS_SIDE_EFFECT.finditer(text)]
        found += [('*', m.group(1)) for m in TS_DYNAMIC.finditer(text)]
        for clause, spec in found:
            target = resolve_ts(path, spec, texts)
            if target is None or target not in used:
                continue
            imports[path].append(target)
            names = set()
            braces = re.search(r'\{([^}]*)\}', clause or '')
            if braces:
                names |= {n.strip().split(' as ')[0].replace('type ', '').strip()
                          for n in braces.group(1).split(',') if n.strip()}
            head = re.sub(r'\{[^}]*\}', '', clause or '').strip().strip(',').strip()
            if head.startswith('*') or clause == '*':
                names.add('*')
            elif head:
                names.add('default')
            (usedbytests if path.startswith('js/tests/') else used)[target] |= names

    reachable = set()
    queue = [e for e in entries if e in texts]
    while queue:
        current = queue.pop()
        if current in reachable:
            continue
        reachable.add(current)
        queue += [t for t in imports.get(current, []) if t not in reachable]

    modules = []
    candidates = []
    for path in sources:
        text = texts[path]
        exports = [m.group(2) for m in TS_EXPORT.finditer(text)]
        exports += ['default'] if TS_EXPORT_DEFAULT.search(text) or re.search(r'export\s+default\s+(?:function|class)', text) else []
        for block in TS_EXPORT_LIST.findall(text):
            exports += [n.strip().split(' as ')[-1].strip() for n in block.split(',') if n.strip()]
        exports = sorted(set(exports))
        importers = sorted(p for p in texts if path in imports[p] and not p.startswith('js/tests/'))
        testimporters = sorted(p for p in texts if path in imports[p] and p.startswith('js/tests/'))
        entry = path in entries
        rows = []
        for name in exports:
            prod = entry or name in used[path] or '*' in used[path]
            test = name in usedbytests[path] or '*' in usedbytests[path]
            # A type or interface that an exported function's signature uses
            # is part of that function's public surface (knip treats it so).
            signature = re.search(r'export\s+(?:interface|type)\s+' + re.escape(name) + r'\b', text) and len(
                re.findall(r'\b' + re.escape(name) + r'\b', text)) > 1
            used_as = 'production' if prod else ('tests' if test else ('signature' if signature else ''))
            infile = len(re.findall(r'\b' + re.escape(name) + r'\b', text)) > 1
            rows.append({'name': name, 'used': used_as, 'usedinfile': infile})
            if not used_as:
                candidates.append(('ts-export', f'{path}:{name}', path))
        status = 'entry' if entry else ('reachable' if path in reachable else ('tests-only' if testimporters else ''))
        if not status:
            candidates.append(('ts-module', path, path))
        modules.append({'file': path, 'status': status, 'importedby': importers, 'testedby': testimporters[:5],
                        'exports': rows, 'owner': owner(path, maintainer)})
    return {'entries': entries, 'modules': modules, 'tests': len(tests)}, candidates


def asset_inventory(root, corpus, maintainer):
    """Shipped non-code assets with how Moodle or the code reaches them."""
    assets = []
    candidates = []
    docs = {p: read(root, p) for p in walk(root, ('.md', '.xml', '.txt')) if not p.startswith('lang/')}
    # The vendored bundle's own provenance files (walk() skips js/vendor).
    vendor = os.path.join(root, 'js', 'vendor', 'react')
    if os.path.isdir(vendor):
        docs.update({'js/vendor/react/' + n: read(root, 'js/vendor/react/' + n) for n in os.listdir(vendor)
                     if n.endswith(('.md', '.txt'))})
    texts = dict(corpus)
    texts.update(docs)
    paths = [p for p in walk(root, ('.svg', '.png', '.gif', '.jpg')) if p.startswith('pix/')]
    for name in sorted(os.listdir(os.path.join(root, 'amd', 'build'))) if os.path.isdir(os.path.join(root, 'amd', 'build')) else []:
        paths.append('amd/build/' + name)
    if os.path.isdir(os.path.join(root, 'js', 'vendor', 'react')):
        paths += ['js/vendor/react/' + n for n in sorted(os.listdir(os.path.join(root, 'js', 'vendor', 'react')))]
    if os.path.isfile(os.path.join(root, 'styles.css')):
        paths.append('styles.css')
    for path in paths:
        name = os.path.basename(path)
        how = []
        if path.startswith('pix/') and re.match(r'(monologo|icon)\.(svg|png|gif)$', name):
            how.append('core: activity icon by file name (pix/monologo.*, pix/icon.*)')
        if path == 'styles.css':
            how.append('core: plugin styles.css is loaded by the theme')
        if path.startswith('amd/build/'):
            source = 'amd/src/' + re.sub(r'\.min\.js(\.map)?$', '.js', name)
            if os.path.isfile(os.path.join(root, source)):
                how.append('generated from ' + source + ' (grunt; tools/check_amd_builds.sh)')
        refs = sorted(p for p, t in texts.items() if p != path and (path in t or (name in t and not path.startswith('amd/build/'))))
        if refs:
            how.append('referenced')
        if path.startswith('js/vendor/react/') and name == 'editor.bundle.js':
            how.append('generated from js/src by build.mjs; loaded by edit.php')
        assets.append({'file': path, 'how': how, 'refs': refs[:5], 'owner': owner(path, maintainer)})
        if not how:
            candidates.append(('asset', path, path))
    return assets, candidates


def export_inventory(root):
    """The export kinds the plugin offers, read from the code that produces them."""
    exports = []
    transcript = read(root, 'transcript.php') if os.path.isfile(os.path.join(root, 'transcript.php')) else ''
    producers = {'txt': 'transcript_exporter::plain_text()', 'pdf': 'core pdf (TCPDF) from transcript_exporter::plain_text()',
                 'docx': 'docx_writer::build()', 'odt': 'odt_writer::build()'}
    for fmt in sorted(set(re.findall(r"\$format === '([a-z]+)'", transcript))):
        for variant in ('worksheet', 'solution'):
            exports.append({'kind': f'transcript {fmt} ({variant})', 'entry': f'transcript.php format={fmt}'
                            + (' solution=1' if variant == 'solution' else ''), 'producer': producers.get(fmt, '?'),
                            'guard': 'elang_can_export_worksheet()' if variant == 'worksheet' else 'elang_can_export_solution()'})
    report = read(root, 'report.php') if os.path.isfile(os.path.join(root, 'report.php')) else ''
    if 'download_data(' in report:
        for fmt in ('csv', 'excel', 'html', 'json', 'ods', 'pdf'):
            exports.append({'kind': f'report {fmt}', 'entry': f'report.php dataformat={fmt}',
                            'producer': 'core dataformat_' + fmt + ' via attempt_report::export_rows()/export_formatter()',
                            'guard': 'mod/elang:exportreports + report_scope'})
    if os.path.isfile(os.path.join(root, 'classes', 'privacy', 'provider.php')):
        exports.append({'kind': 'privacy export', 'entry': 'core privacy API', 'producer': 'privacy\\provider::export_user_data()',
                        'guard': 'core (tool_dataprivacy)'})
    if os.path.isdir(os.path.join(root, 'backup', 'moodle2')):
        exports.append({'kind': 'backup (.mbz)', 'entry': 'core backup', 'producer': 'backup/moodle2/backup_elang_stepslib.php',
                        'guard': 'core (moodle/backup:*, userinfo)'})
    return exports


def registration_inventory(root):
    """What core finds through registration files and naming, per mechanism."""
    found = []

    def load(path):
        return read(root, path) if os.path.isfile(os.path.join(root, path)) else ''

    for name in re.findall(r"'(mod_elang_\w+)'\s*=>\s*\[", load('db/services.php')):
        found.append({'mechanism': 'db/services.php', 'name': name})
    for name in re.findall(r"'(mod/elang:\w+)'\s*=>", load('db/access.php')):
        found.append({'mechanism': 'db/access.php', 'name': name})
    for path in ('db/tasks.php', 'db/hooks.php', 'db/events.php', 'db/messages.php', 'db/caches.php'):
        text = load(path)
        for name in re.findall(r"'(?:classname|callback|eventname)'\s*=>\s*'([^']+)'", text):
            found.append({'mechanism': path, 'name': name})
        if not text:
            found.append({'mechanism': path, 'name': '(file absent: nothing registered)'})
    for path in walk(root, ('.php',)):
        if path.startswith('classes/task/'):
            found.append({'mechanism': 'ad-hoc task (queued by class)', 'name': os.path.basename(path)[:-4]})
        if path.startswith('classes/event/'):
            found.append({'mechanism': 'event (triggered by class)', 'name': os.path.basename(path)[:-4]})
    if os.path.isfile(os.path.join(root, 'db', 'subplugins.json')):
        for name, path in json.loads(load('db/subplugins.json')).get('subplugintypes', {}).items():
            found.append({'mechanism': 'db/subplugins.json', 'name': f'{name} -> {path}'})
    return found


def amos_status(root):
    """Language packs: lang/en is the AMOS source; the others are export-ignored."""
    attributes = read(root, '.gitattributes') if os.path.isfile(os.path.join(root, '.gitattributes')) else ''
    packs = sorted(d for d in os.listdir(os.path.join(root, 'lang')) if os.path.isdir(os.path.join(root, 'lang', d)))
    return {'source': 'lang/en/elang.php', 'packs': packs,
            'shipped': ['en'] if re.search(r'^lang/\*\s+export-ignore', attributes, re.M) else packs,
            'note': 'AMOS imports lang/en from the plugin directory; the other packs are maintained in AMOS after release.'}


def main(argv):
    if len(argv) < 2:
        print(__doc__)
        return 2
    root = os.path.abspath(argv[1])
    if not os.path.isfile(os.path.join(root, 'version.php')) or 'mod_elang' not in read(root, 'version.php'):
        print('not a mod_elang checkout: ' + root, file=sys.stderr)
        return 2
    out = argv[argv.index('--json') + 1] if '--json' in argv else None

    phpfiles = [p for p in walk(root, ('.php',)) if not p.startswith('lang/')]
    prodphp = [p for p in phpfiles if not p.startswith('tests/')]
    otherfiles = [p for p in walk(root, ('.js', '.ts', '.tsx', '.mustache', '.feature', '.xml', '.json', '.sh',
                                          '.py', '.yml', '.mjs', '.md')) if not p.startswith('lang/')]
    corpus = strip_php_comments(root, phpfiles)
    corpus.update({p: read(root, p) for p in otherfiles if not p.endswith('.md')})

    inventory = {'php': [], 'templates': [], 'amd': [], 'strings': [], 'tests': [], 'tools': []}
    candidates = []
    maintainer = maintainer_of(root)

    for symbol in php_symbols(root, prodphp):
        # A private member can only be reached from its own file (one class per
        # file here), so a same-named member of another class must not count.
        scope = corpus
        istrait = re.search(r'^\s*trait\s+\w+', corpus.get(symbol['file'], ''), re.M)
        if not istrait and symbol.get('visibility') == 'private' or (symbol['kind'] == 'const' and re.search(
                r'private\s+const\s+' + re.escape(symbol['name']) + r'\b', corpus.get(symbol['file'], ''))):
            scope = {symbol['file']: corpus[symbol['file']]}
        refs = count_refs(symbol['name'], symbol['kind'], scope, symbol['file'], symbol['line'])
        if symbol['kind'] == 'method' and symbol.get('static') and symbol.get('owner') and not istrait:
            refs = [r for r in refs if static_call_matches(symbol, r, scope)]
        reason = []
        if symbol['kind'] == 'function':
            for suffix in CORE_CALLBACK_SUFFIXES:
                if symbol['name'] in ('elang_' + suffix, 'mod_elang_' + suffix):
                    reason.append('core-callback')
            if symbol['file'].startswith('db/') and symbol['name'].startswith('xmldb_elang_'):
                reason.append('core-upgrade-hook')
        if symbol['kind'] == 'method' and symbol['name'] in FRAMEWORK_METHODS:
            reason.append('framework-method')
        if symbol['kind'] == 'method' and symbol['name'].startswith('test_'):
            reason.append('phpunit')
        if symbol['kind'] == 'method' and symbol['name'].startswith('__'):
            reason.append('php-magic')
        if (symbol['kind'] == 'method' and symbol['file'].startswith('backup/')
                and symbol['name'].startswith('process_')):
            reason.append('restore-path-processor')
        if symbol['kind'] in ('class', 'trait', 'interface') and symbol['file'].startswith(
                ('classes/event/', 'classes/privacy/', 'classes/completion/', 'classes/courseformat/',
                 'classes/navigation/', 'classes/plugininfo/', 'backup/', 'classes/task/')):
            reason.append('core-discovered-by-path')
        prodrefs = [r for r in refs if not r.startswith('tests/')]
        entry = dict(symbol, refs=len(refs), prodrefs=len(prodrefs), discovered=reason, sample=refs[:3],
                     owner=owner(symbol['file'], maintainer)['area'])
        inventory['php'].append(entry)
        if not refs and not reason:
            candidates.append(('php', f"{symbol['kind']} {symbol['name']}", f"{symbol['file']}:{symbol['line']}"))
        elif refs and not prodrefs and not reason and symbol['kind'] != 'const':
            entry['testonly'] = True

    for path in walk(root, ('.mustache',)):
        name = os.path.basename(path)[:-len('.mustache')]
        refs = [p for p, t in corpus.items() if re.search(r"mod_elang/" + re.escape(name) + r"\b", t)
                and p != path]
        inventory['templates'].append({'name': 'mod_elang/' + name, 'file': path, 'refs': refs,
                                       'owner': owner(path, maintainer)['area']})
        if not refs:
            candidates.append(('template', 'mod_elang/' + name, path))

    for path in walk(root, ('.js',)):
        if not path.startswith('amd/src/'):
            continue
        name = os.path.basename(path)[:-3]
        refs = [p for p, t in corpus.items() if re.search(r"mod_elang/" + re.escape(name) + r"\b", t)
                and p != path and not p.startswith('amd/build')]
        inventory['amd'].append({'name': 'mod_elang/' + name, 'file': path, 'refs': refs,
                                 'owner': owner(path, maintainer)['area']})
        if not refs:
            candidates.append(('amd', 'mod_elang/' + name, path))

    strings, prefixes = lang_inventory(root, corpus)
    inventory['strings'] = strings
    inventory['assembledprefixes'] = prefixes
    for entry in strings:
        if not entry['how']:
            candidates.append(('string', entry['key'], 'lang/en/elang.php' + (' (tests only)' if entry['tests'] else '')))

    for path in walk(root, ('.php', '.feature', '.ts', '.tsx', '.js')):
        if not path.startswith(('tests/', 'js/tests/')):
            continue
        base = os.path.basename(path)
        if (base.endswith('_test.php') or base.endswith('.feature')
                or (path.startswith('tests/behat/') and base.startswith('behat_'))) or base.endswith(('.test.ts', '.test.tsx',
                                                                                         '.spec.ts')):
            how = 'runner-discovered'
            refs = []
        else:
            stem = base.rsplit('.', 1)[0]
            refs = [p for p, t in corpus.items() if p != path and (base in t or re.search(
                r"""['"/]""" + re.escape(stem) + r"""['"]""", t) or re.search(r'\b' + re.escape(stem) + r'::', t))]
            how = 'referenced' if refs else ''
        inventory['tests'].append({'file': path, 'how': how, 'refs': refs[:3]})
        if not how:
            candidates.append(('test-support', path, path))

    for path in sorted(set(walk(root, ('.sh', '.py', '.php', '.mjs', '.json')))):
        if not path.startswith(('tools/', '.github/scripts/', 'cli/', 'script/')) and path not in ('build.mjs',):
            continue
        base = os.path.basename(path)
        refs = [p for p, t in {**corpus, **{q: read(root, q) for q in walk(root, ('.md', 'makefile'))}}.items()
                if p != path and base in t]
        inventory['tools'].append({'file': path, 'refs': refs[:5]})
        if not refs:
            candidates.append(('tool', path, path))

    inventory['ts'], tscandidates = ts_inventory(root, maintainer)
    candidates += tscandidates
    inventory['assets'], assetcandidates = asset_inventory(root, corpus, maintainer)
    candidates += assetcandidates
    inventory['exports'] = export_inventory(root)
    inventory['registrations'] = registration_inventory(root)
    inventory['amos'] = amos_status(root)
    inventory['maintainer'] = maintainer
    areas = {}
    for entry in inventory['php'] + inventory['templates'] + inventory['amd']:
        areas[entry['owner']] = areas.get(entry['owner'], 0) + 1
    for entry in inventory['ts']['modules'] + inventory['assets']:
        areas[entry['owner']['area']] = areas.get(entry['owner']['area'], 0) + 1
    inventory['ownership'] = dict(sorted(areas.items()))

    counts = {
        'php_symbols': len(inventory['php']),
        'php_testonly': sum(1 for e in inventory['php'] if e.get('testonly')),
        'templates': len(inventory['templates']),
        'amd_modules': len(inventory['amd']),
        'strings': len(inventory['strings']),
        'test_files': len(inventory['tests']),
        'tool_scripts': len(inventory['tools']),
        'ts_modules': len(inventory['ts']['modules']),
        'ts_exports': sum(len(m['exports']) for m in inventory['ts']['modules']),
        'ts_exports_tests_only': sum(1 for m in inventory['ts']['modules'] for e in m['exports'] if e['used'] == 'tests'),
        'assets': len(inventory['assets']),
        'export_kinds': len(inventory['exports']),
        'registrations': len(inventory['registrations']),
        'unowned': inventory['ownership'].get('nicht zugeordnet', 0),
        'candidates': len(candidates),
    }
    inventory['counts'] = counts
    inventory['candidates'] = [{'type': t, 'symbol': s, 'where': w} for t, s, w in candidates]

    if out:
        with open(out, 'w', encoding='utf-8') as handle:
            json.dump(inventory, handle, indent=1, sort_keys=True)
    print(json.dumps(counts, sort_keys=True))
    for kind, symbol, where in candidates:
        print(f'UNREFERENCED {kind:13} {symbol:60} {where}')
    testonly = [e for e in inventory['php'] if e.get('testonly')]
    for entry in testonly:
        print(f"TESTONLY     {entry['kind']:13} {entry['name']:60} {entry['file']}:{entry['line']}")

    if '--fail-on-unreferenced' in argv and candidates:
        return 1
    return 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
