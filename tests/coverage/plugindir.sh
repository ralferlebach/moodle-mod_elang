#!/usr/bin/env bash
# Print where moodle-plugin-ci installed the plugin inside the Moodle tree.
# Moodle 5.1+ serves from public/, older releases from the root.
# Not part of the plugin: excluded from release archives by .gitattributes.
set -euo pipefail
for dir in "$GITHUB_WORKSPACE/moodle/public/mod/elang" "$GITHUB_WORKSPACE/moodle/mod/elang"; do
  if [ -f "$dir/version.php" ]; then
    echo "$dir"
    exit 0
  fi
done
echo "Plugin directory not found under $GITHUB_WORKSPACE/moodle" >&2
exit 1
