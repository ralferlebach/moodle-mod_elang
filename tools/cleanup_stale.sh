#!/usr/bin/env bash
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

# Remove files of earlier versions that extracting a release ZIP leaves behind
# (a ZIP only adds and updates files):
#
#  - every path listed in db/removed_files.txt;
#  - the React bundle artefacts that used to live in amd/build/ before alpha.66
#    moved the bundle to js/vendor/react/. While present they break the CI JS
#    lint job, because moodle-plugin-ci wipes amd/build/ and re-runs Grunt, then
#    flags any file Grunt did not regenerate.
#
# Run from anywhere; it works on the plugin directory it lies in. In a git
# checkout, commit the removal afterwards.
#   bash tools/cleanup_stale.sh

set -euo pipefail

cd "$(dirname "$0")/.."

stale=(
    "amd/build/editor_lazy.min.js"
    "amd/build/editor_lazy.min.js.map"
)
while IFS= read -r path; do
    [[ -z "$path" || "$path" == \#* ]] && continue
    # A path of this list never leaves the plugin directory.
    [[ "$path" != /* && "/$path/" != */../* ]] || { echo "Refusing $path in db/removed_files.txt" >&2; exit 1; }
    stale+=("$path")
done < db/removed_files.txt

removed=0
for file in "${stale[@]}"; do
    if git ls-files --error-unmatch "$file" >/dev/null 2>&1; then
        git rm --quiet "$file"
        echo "Removed from git: $file"
        removed=$((removed + 1))
    elif [ -e "$file" ]; then
        rm -f "$file"
        echo "Removed untracked file: $file"
        removed=$((removed + 1))
    fi
done

if [ "$removed" -eq 0 ]; then
    echo "Nothing to remove: no stale files."
else
    echo "Done. In a git checkout, commit the removal."
fi
