#!/usr/bin/env python3
"""Negative fixture: removing a security check must make the tests fail (#49 DoD2).

Usage: security_mutants.py <moodle root>

For each case below, the named check is removed from the plugin copy inside
the Moodle test site (never from a git checkout), the tests that guard it are
run, and the case passes only if they FAIL. A positive control first runs the
same tests on the unchanged code, which must pass — otherwise a red run would
prove nothing. The file is restored after every case, also on error.

Exit status: 0 every removed check was caught; 1 a removal went unnoticed or
a control failed; 2 usage or setup error (for example the text to remove is
not found exactly once: the fixture must never silently test nothing).

Not part of the plugin: excluded from release archives by .gitattributes.
"""

import os
import re
import subprocess
import sys

CASES = [
    {
        'name': 'attempt capability mod/elang:attempt',
        'file': 'classes/external/attempt_helper.php',
        'find': "require_capability('mod/elang:attempt', $context);",
        'replace': '',
        'tests': ['tests/external/attempt_access_test.php', 'tests/external/security_contract_test.php'],
    },
    {
        'name': 'authoring capability mod/elang:manage',
        'file': 'classes/external/authoring_helper.php',
        'find': "require_capability('mod/elang:manage', $context);",
        'replace': '',
        'tests': ['tests/external/security_contract_test.php', 'tests/external/save_draft_version_security_test.php'],
    },
    {
        'name': "attempt bound to its own activity's versions",
        'file': 'classes/external/attempt_helper.php',
        'find': 'if (!\\mod_elang\\local\\domain\\version_manager::attempt_version_is_own($attempt)) {',
        'replace': 'if (false) {',
        'tests': ['tests/external/attempt_access_test.php', 'tests/external/security_contract_test.php'],
    },
    {
        'name': 'regex answers need mod/elang:useregex',
        'file': 'classes/external/authoring_helper.php',
        'find': "require_capability('mod/elang:useregex', $context);",
        'replace': '',
        'tests': ['tests/external/save_draft_version_security_test.php'],
    },
    {
        'name': 'worksheet export needs mod/elang:exporttranscript',
        'file': 'lib.php',
        'find': ("    if (!has_capability('mod/elang:exporttranscript', $context, $userid)) {\n"
                 "        return false;\n"
                 "    }\n\n"
                 "    if (has_capability('mod/elang:exportsolution', $context, $userid)) {\n"
                 "        return true;\n"
                 "    }\n\n"
                 "    return !empty($elang->allowtranscriptdownload);"),
        'replace': ("    if (has_capability('mod/elang:exportsolution', $context, $userid)) {\n"
                    "        return true;\n"
                    "    }\n\n"
                    "    return !empty($elang->allowtranscriptdownload);"),
        'tests': ['tests/export_permissions_test.php', 'tests/navigation_test.php'],
    },
    {
        'name': 'no credentials in media links',
        'file': 'classes/local/domain/media_policy.php',
        'find': "if (isset($parts['user']) || isset($parts['pass'])) {",
        'replace': 'if (false) {',
        'tests': ['tests/local/domain/media_policy_test.php', 'tests/local/domain/media_policy_boundaries_test.php'],
    },
]


def main(argv):
    if len(argv) != 2:
        print('Usage: security_mutants.py <moodle root>', file=sys.stderr)
        return 2
    moodle = os.path.abspath(argv[1])
    plugin = os.path.join(moodle, 'mod', 'elang')
    if os.path.isdir(os.path.join(moodle, 'public', 'mod', 'elang')):
        plugin = os.path.join(moodle, 'public', 'mod', 'elang')
    config = os.path.join(plugin, 'phpunit.xml')
    if not os.path.isfile(config):
        print(f'No {config}: run admin/tool/phpunit/cli/util.php --buildcomponentconfigs first.', file=sys.stderr)
        return 2
    if os.path.exists(os.path.join(plugin, '.git')):
        print(f'{plugin} is a git checkout; this fixture changes files and runs on a test-site copy only.', file=sys.stderr)
        return 2

    def run(tests):
        """Run each guarding test file; passed only if every one passes."""
        outputs = []
        passed = True
        for test in tests:
            result = subprocess.run(['vendor/bin/phpunit', '-c', config, '--no-coverage', os.path.join(plugin, test)],
                                    cwd=moodle, capture_output=True, text=True)
            passed = passed and result.returncode == 0
            outputs.append(result.stdout[-1500:] + result.stderr[-500:])
        return passed, '\n'.join(outputs)

    failed = False
    for case in CASES:
        target = os.path.join(plugin, case['file'])
        passed, out = run(case['tests'])
        if not passed:
            print(f"FAIL - control: the tests guarding '{case['name']}' do not pass on the unchanged code\n{out}")
            failed = True
            continue
        with open(target, encoding='utf-8') as handle:
            original = handle.read()
        if original.count(case['find']) != 1:
            print(f"ERROR - '{case['name']}': the text to remove occurs {original.count(case['find'])} times in "
                  f"{case['file']}, expected once (fixture out of date)")
            return 2
        try:
            with open(target, 'w', encoding='utf-8') as handle:
                handle.write(original.replace(case['find'], case['replace']))
            passed, out = run(case['tests'])
        finally:
            with open(target, 'w', encoding='utf-8') as handle:
                handle.write(original)
        if passed:
            print(f"FAIL - removing '{case['name']}' ({case['file']}) went unnoticed by: {' '.join(case['tests'])}")
            failed = True
        else:
            summary = ' '.join(re.findall(r'^(?:Tests:.*|FAILURES!|ERRORS!)$', out, re.M))
            print(f"ok   - removing '{case['name']}' ({case['file']}) is caught: {summary}")
    return 1 if failed else 0


if __name__ == '__main__':
    sys.exit(main(sys.argv))
