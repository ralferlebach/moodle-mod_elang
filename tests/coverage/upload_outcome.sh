#!/usr/bin/env bash
# Before and after the Coveralls upload of one commit (#55 AK2, AK8, DoD4).
#
#   upload_outcome.sh verify <merged.lcov> <publish.json>
#       The merged report the publish job is about to send must be byte for
#       byte the one the collector validated: its SHA-256 must match the
#       publish manifest. Exit 2 otherwise (internal error, nothing is sent).
#
#   upload_outcome.sh outcome <steps.upload.outcome> <publish.json>
#       Reports the result of the official Coveralls action, which runs with
#       continue-on-error so that this step can say what happened:
#         success  -> exit 0, "published" with SHA and branch
#         anything else (failure, cancelled, skipped, empty)
#                  -> exit 3: an EXTERNAL failure. The message says that
#                     nothing new was published, that the badge still shows an
#                     older build, and that the internal coverage gate (job
#                     "gate") is a separate result and unaffected.
#
# Not part of the plugin: excluded from release archives by .gitattributes.
set -euo pipefail

field() {
  python3 -I -c 'import json,sys
d = json.load(open(sys.argv[1]))
for k in sys.argv[2].split("."):
    d = d[k]
print(d)' "$1" "$2"
}

mode=${1:-}
case "$mode" in
  verify)
    [ "$#" -eq 3 ] || { echo "Usage: upload_outcome.sh verify <merged.lcov> <publish.json>" >&2; exit 2; }
    lcov=$2; publish=$3
    if [ ! -s "$lcov" ] || [ ! -s "$publish" ]; then
      echo "::error::Internal error: $lcov or $publish missing or empty — nothing is sent to Coveralls." >&2
      exit 2
    fi
    want=$(field "$publish" merged.sha256)
    have=$(sha256sum "$lcov" | cut -d' ' -f1)
    if [ "$want" != "$have" ]; then
      echo "::error::Internal error: $lcov (sha256 $have) is not the report the collector validated ($want) — nothing is sent to Coveralls." >&2
      exit 2
    fi
    echo "Report verified: $(field "$publish" merged.files) files, sha256 $have, commit $(field "$publish" sha) ($(field "$publish" branch))."
    ;;
  outcome)
    [ "$#" -eq 3 ] || { echo "Usage: upload_outcome.sh outcome <outcome> <publish.json>" >&2; exit 2; }
    outcome=$2; publish=$3
    sha=$(field "$publish" sha)
    branch=$(field "$publish" branch)
    if [ "$outcome" = success ]; then
      echo "Published coverage for $sha ($branch) to Coveralls."
      exit 0
    fi
    {
      echo "::error title=Coveralls (external service)::The upload of coverage for $sha ($branch) did not succeed (action outcome: '${outcome:-none}')."
      echo "This is a failure of the external publication, not a coverage result."
      echo "Nothing new was published: the Coveralls badge still shows an older build and is not current for $sha."
      echo "The internal coverage gate (job 'gate' of this workflow, and the workflow 'Coverage measurement') is a separate result and unaffected."
    } >&2
    exit 3
    ;;
  *)
    echo "Usage: upload_outcome.sh verify|outcome ..." >&2
    exit 2
    ;;
esac
