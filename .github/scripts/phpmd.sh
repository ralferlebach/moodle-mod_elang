#!/usr/bin/env bash
# PHP Mess Detector as a blocking gate.
#
# moodle-plugin-ci's own phpmd command always exits 0, so it can only ever
# inform. This runs PHPMD with the same ruleset against the plugin and fails on
# every finding that is not in the reviewed baseline (.phpmd-baseline.xml): the
# baseline holds the findings that were assessed and accepted (see
# docs/dev/ci-gates.md), so only new findings fail the build.
#
# Usage: phpmd.sh <plugindir> <ruleset.xml>
set -euo pipefail
dir="$1"
ruleset="$2"
phpmd "$dir" text "$ruleset" \
  --exclude 'vendor/*,node_modules/*,*/node_modules/*,js/vendor/*,coverage/*,amd/build/*' \
  --baseline-file "$dir/.phpmd-baseline.xml"
