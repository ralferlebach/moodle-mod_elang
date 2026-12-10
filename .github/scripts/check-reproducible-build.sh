#!/usr/bin/env bash
# Reproducible build of the React editor bundle (#51 AK2, #55 AK-BL2).
#
#   check-reproducible-build.sh PLUGIN-DIR [REPORT]
#
# 1. `npm ci` from the committed package-lock.json (fails if package.json and
#    the lockfile disagree; installs exactly the locked, integrity-checked
#    tarballs).
# 2. Builds js/vendor/react/editor.bundle.js twice from js/src.
# 3. Both builds and the committed file must be byte-identical (SHA-256), and
#    no source map may be produced by the production build.
# The committed file is restored afterwards from git, so the working tree is
# left as it was found. The three hashes go to REPORT (default stdout).
# amd/build/*.min.js are checked by Moodle's own Grunt in the CI lint jobs
# (moodle-plugin-ci grunt: "File is stale and needs to be rebuilt").
set -euo pipefail
plugin=$(cd "$1" && pwd)
report=${2:-/dev/stdout}
bundle=js/vendor/react/editor.bundle.js
cd "$plugin"
[ -f "$bundle" ] || { echo "no committed $bundle" >&2; exit 2; }
committed=$(sha256sum "$bundle" | cut -d' ' -f1)
npm ci --no-audit --no-fund
npm run build
first=$(sha256sum "$bundle" | cut -d' ' -f1)
npm run build
second=$(sha256sum "$bundle" | cut -d' ' -f1)
maps=$(find js/vendor/react -name '*.map' | wc -l)
if git -C "$plugin" rev-parse --git-dir > /dev/null 2>&1; then
  git -C "$plugin" checkout -- "$bundle"
fi
{
  echo "committed $committed"
  echo "build-1   $first"
  echo "build-2   $second"
  echo "maps      $maps"
} > "$report"
[ "$report" = /dev/stdout ] || cat "$report"
if [ "$first" != "$second" ]; then
  echo "NOT REPRODUCIBLE: two builds from the same lockfile differ" >&2; exit 1
fi
if [ "$first" != "$committed" ]; then
  echo "STALE: the committed bundle does not match its sources (rebuild and commit it)" >&2; exit 1
fi
if [ "$maps" -ne 0 ]; then
  echo "the production build wrote a source map" >&2; exit 1
fi
echo "Bundle reproducible: $first"
