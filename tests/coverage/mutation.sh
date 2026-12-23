#!/usr/bin/env bash
# Targeted mutation testing of one critical module with Infection (#49 AK4).
#
# Usage: mutation.sh <moodle root> <infection binary> <module> <out dir> [infection options...]
#   module   a key of tests/coverage/mutation.json (grading, attempt, ...)
#
# A module may name exclude_groups: PHPUnit groups of its test files that are
# left out of the mutation run only (for example performance budgets that
# measure time and memory instead of behaviour). They still run in every
# normal PHPUnit suite.
#
# Runs from the Moodle root of an initialised PHPUnit site with the plugin
# installed (a test site, never a production one). Writes a PHPUnit
# configuration with just the module's tests and coverage scope and an
# Infection configuration into <out dir>, runs Infection with pcov, and keeps
# its text, summary, JSON and HTML logs there. Fails when Infection itself
# fails, when a survivor is not a reviewed equivalent mutant of
# mutation_equivalents.json, or when the MSI over non-equivalent mutants is
# below min_msi of mutation.json (mutation_report.py, report.log).
#
# Not part of the plugin: excluded from release archives by .gitattributes.
set -euo pipefail

if [ "$#" -lt 4 ]; then
  echo "Usage: mutation.sh <moodle root> <infection binary> <module> <out dir> [infection options...]" >&2
  exit 2
fi
moodle=$(cd "$1" && pwd)
infection=$2
module=$3
out=$4
shift 4
here=$(cd "$(dirname "$0")" && pwd)
plugin=$moodle/mod/elang
[ -d "$moodle/public/mod/elang" ] && plugin=$moodle/public/mod/elang
mkdir -p "$out"
out=$(cd "$out" && pwd)

read -r minmsi sources tests ignore exclude < <(python3 -I - "$here/mutation.json" "$module" <<'PY'
import json, sys
config = json.load(open(sys.argv[1]))
module = config['modules'].get(sys.argv[2])
if module is None:
    sys.exit(f'unknown module {sys.argv[2]}; known: {", ".join(config["modules"])}')
ignore = json.dumps(module.get('ignore_methods', []))
exclude = ','.join(module.get('exclude_groups', [])) or '-'
print(config['min_msi'], ','.join(module['sources']), ','.join(module['tests']), ignore.replace(' ', ''), exclude)
PY
)

{
  echo '<?xml version="1.0" encoding="UTF-8"?>'
  echo "<phpunit bootstrap=\"$moodle/lib/phpunit/bootstrap.php\" convertErrorsToExceptions=\"true\""
  echo '    convertNoticesToExceptions="true" convertWarningsToExceptions="true" processIsolation="false"'
  echo '    backupGlobals="false" backupStaticAttributes="false" cacheResult="false"'
  echo '    beStrictAboutTestsThatDoNotTestAnything="false" beStrictAboutOutputDuringTests="true">'
  echo '  <php><const name="PHPUNIT_SEQUENCE_START" value="175000"/></php>'
  echo "  <testsuites><testsuite name=\"mod_elang_mutation_$module\">"
  IFS=, read -ra list <<< "$tests"
  for t in "${list[@]}"; do echo "    <file>$plugin/$t</file>"; done
  echo '  </testsuite></testsuites>'
  if [ "$exclude" != - ]; then
    echo '  <groups><exclude>'
    IFS=, read -ra list <<< "$exclude"
    for g in "${list[@]}"; do echo "    <group>$g</group>"; done
    echo '  </exclude></groups>'
  fi
  echo '  <coverage><include>'
  IFS=, read -ra list <<< "$sources"
  for s in "${list[@]}"; do echo "    <file>$plugin/$s</file>"; done
  echo '  </include></coverage>'
  echo '</phpunit>'
} > "$out/phpunit.xml"

cat > "$out/infection.json5" <<JSON
{
  "\$schema": "https://raw.githubusercontent.com/infection/infection/0.29.14/resources/schema.json",
  "source": {"directories": ["$plugin/classes"]},
  "bootstrap": "$here/infection_bootstrap.php",
  "phpUnit": {"configDir": "$out", "customPath": "$moodle/vendor/bin/phpunit"},
  "tmpDir": "$out/tmp",
  "timeout": 120,
  "logs": {
    "text": "$out/infection.log",
    "summary": "$out/summary.log",
    "json": "$out/infection.json",
    "html": "$out/infection.html"
  },
  "mutators": {"@default": true, "global-ignore": $ignore}
}
JSON

filter=$(echo "$sources" | sed "s#\\(^\\|,\\)#\\1$plugin/#g")
cd "$moodle"
export ELANG_MOODLE_ROOT="$moodle"
status=0
"$infection" --configuration="$out/infection.json5" --filter="$filter" \
  --initial-tests-php-options="-d pcov.enabled=1 -d pcov.directory=$plugin" \
  --threads=1 --no-progress --only-covering-test-cases --no-interaction "$@" 2>&1 | tee "$out/run.log" || status=$?
echo "Infection exit $status for module $module" | tee -a "$out/run.log"
if [ "$status" -ne 0 ]; then
  exit "$status"
fi
# The score that counts is the one over non-equivalent mutants; every
# survivor must be a reviewed equivalent (tests/coverage/mutation_equivalents.json).
report=0
python3 -I "$here/mutation_report.py" "$out/infection.json" "$module" "$here/mutation_equivalents.json" "$minmsi" \
  "$here/mutation.json" \
  | tee "$out/report.log" || report=$?
echo "Mutation report exit $report for module $module (min MSI $minmsi over non-equivalent mutants)" | tee -a "$out/run.log"
exit "$report"
