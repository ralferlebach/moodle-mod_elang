#!/usr/bin/env bash
# Fails when a file listed in db/removed_files.txt still exists in the given
# plugin directory (default: the current directory).
#
# Unpacking a plugin ZIP adds and overwrites files but never deletes any, so a
# file removed upstream survives in an installed copy or in a repository updated
# that way. It then still autoloads, duplicates a class, or reads columns that no
# longer exist. This turns that into a loud failure.
set -euo pipefail
dir="${1:-.}"
list="$dir/db/removed_files.txt"
if [[ ! -f "$list" ]]; then
  echo "No list of removed files - nothing to check."
  exit 0
fi
rc=0
while IFS= read -r path; do
  [[ -z "$path" || "$path" == \#* ]] && continue
  if [[ -e "$dir/$path" ]]; then
    echo "::error::Stale file still present: $path"
    rc=1
  fi
done < "$list"
if [[ $rc -ne 0 ]]; then
  echo "These files were removed in earlier releases and must be deleted."
  exit 1
fi
echo "No stale files."
