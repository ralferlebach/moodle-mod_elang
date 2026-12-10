#!/usr/bin/env bash
# Decides which commit a release run builds (#51).
#
# Usage: resolve-release-ref.sh <repo dir> <requested ref> <event ref> <event sha>
#   requested ref  the optional workflow_dispatch input (may be empty)
#   event ref      GITHUB_REF of the run (refs/tags/v2.1.0, refs/heads/main, …)
#   event sha      GITHUB_SHA of the run
#
# Prints the full SHA of the commit to build on stdout; exit 1 with the reason
# on stderr when it refuses.
#
# The values arrive as arguments, never spliced into shell source, so a ref
# cannot inject commands. A requested ref must look like a ref or a hash
# (letters, digits, . _ / -, not starting with - or /, no "..") before git sees it.
# On a tag run the commit that is built, the commit whose checks the release
# gate reads and the tagged commit must be one and the same: a dispatch input
# naming anything else is refused instead of quietly building a different
# commit under the tag's name.
set -euo pipefail
repo="$1"
requested="$2"
eventref="$3"
eventsha="$4"

ref="${requested:-$eventref}"
if ! [[ "$ref" =~ ^[A-Za-z0-9_][A-Za-z0-9._/-]*$ ]] || [[ "$ref" == *..* ]] || [ "${#ref}" -gt 200 ]; then
  echo "'$ref' ist kein zulaessiger Ref (erlaubt: Buchstaben, Ziffern, . _ / -)." >&2
  exit 1
fi

if ! resolved=$(git -C "$repo" rev-parse --verify --quiet --end-of-options "${ref}^{commit}"); then
  echo "'$ref' laesst sich in diesem Repository nicht aufloesen." >&2
  exit 1
fi

case "$eventref" in
  refs/tags/*)
    # A tag that does not resolve locally leaves only the event SHA to compare.
    if ! tagged=$(git -C "$repo" rev-parse --verify --quiet --end-of-options "${eventref}^{commit}"); then
      tagged=""
    fi
    mismatch=0
    [ "$resolved" = "$eventsha" ] || mismatch=1
    if [ -n "$tagged" ] && [ "$resolved" != "$tagged" ]; then mismatch=1; fi
    if [ "$mismatch" -eq 1 ]; then
      echo "Tag-Lauf fuer ${eventref#refs/tags/} ($eventsha), angefordert ist aber $ref ($resolved)." >&2
      echo "Unter einem Tag wird nur genau der getaggte Commit veroeffentlicht." >&2
      exit 1
    fi
    ;;
esac

echo "$resolved"
