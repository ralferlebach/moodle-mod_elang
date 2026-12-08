#!/usr/bin/env bash
# Fixtures for the release gate: one that must pass, and one per way of
# failing. Runs in the gate core on every push, so a change that weakens the
# gate fails CI before it can let a release through.
set -uo pipefail
here="$(cd "$(dirname "$0")" && pwd)"
dir="$(mktemp -d)"
trap 'rm -rf "$dir"' EXIT
t=$'\t'
ci="Moodle Plugin Release CI"; pw="Playwright"; mig="Migration 1.3.5 → 2.0"; self="Release artefact"

fixture() { printf '%s\n' "$@" > "$dir/$1.tsv.tmp"; tail -n +2 "$dir/$1.tsv.tmp" > "$dir/$1.tsv"; }
fixture pass "10${t}$ci${t}completed${t}success" "11${t}$pw${t}completed${t}success" \
  "12${t}$mig${t}completed${t}success" "13${t}$self${t}in_progress${t}pending" \
  "14${t}Load test (k6)${t}completed${t}failure"
fixture rerun-green "10${t}$ci${t}completed${t}failure" "15${t}$ci${t}completed${t}success" \
  "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture missing "10${t}$ci${t}completed${t}success" "11${t}$pw${t}completed${t}success"
fixture failed "10${t}$ci${t}completed${t}failure" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture pending "10${t}$ci${t}in_progress${t}pending" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture skipped "10${t}$ci${t}completed${t}skipped" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture neutral "10${t}$ci${t}completed${t}neutral" "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture stale "15${t}$ci${t}completed${t}failure" "10${t}$ci${t}completed${t}success" \
  "11${t}$pw${t}completed${t}success" "12${t}$mig${t}completed${t}success"
fixture self-only "13${t}$self${t}completed${t}success"
fixture empty

rc=0
# Exactly 0 passes and exactly 1 refuses: any other code means the gate did
# not run (126/127) or crashed, and that must not count as a refusal.
gate() { local code=0; bash "$here/release-gate.sh" "$1" > /dev/null 2>&1 || code=$?; echo "$code"; }
for name in pass rerun-green; do
  code=$(gate "$dir/$name.tsv")
  if [ "$code" = 0 ]; then echo "ok   $name passes"; else echo "FAIL $name should pass (exit $code)"; rc=1; fi
done
for name in missing failed pending skipped neutral stale self-only empty; do
  code=$(gate "$dir/$name.tsv")
  if [ "$code" = 1 ]; then echo "ok   $name is refused"; else echo "FAIL $name should be refused with exit 1 (exit $code)"; rc=1; fi
done

# Which commit a release builds (resolve-release-ref.sh): a scratch repository
# with two commits, a tag on the first and a branch at the second.
repo="$dir/repo"
git init -q "$repo"
git -C "$repo" -c user.email=t@example.invalid -c user.name=t commit -q --allow-empty -m one
git -C "$repo" tag v2.9.0
first=$(git -C "$repo" rev-parse HEAD)
git -C "$repo" -c user.email=t@example.invalid -c user.name=t commit -q --allow-empty -m two
second=$(git -C "$repo" rev-parse HEAD)
git -C "$repo" branch -q topic
resolve() { local code=0 out; out=$(bash "$here/resolve-release-ref.sh" "$repo" "$@" 2>/dev/null) || code=$?; echo "$code $out"; }
expect_ref() {
  local label="$1" want="$2"; shift 2
  local got; got=$(resolve "$@")
  if [ "$got" = "$want" ]; then echo "ok   ref: $label"; else echo "FAIL ref: $label (got '$got', want '$want')"; rc=1; fi
}
expect_ref "tag run builds the tagged commit" "0 $first" "" refs/tags/v2.9.0 "$first"
expect_ref "tag run with the tag as input" "0 $first" "v2.9.0" refs/tags/v2.9.0 "$first"
expect_ref "tag run asked for another commit is refused" "1 " "$second" refs/tags/v2.9.0 "$first"
expect_ref "tag run whose event sha is not the tag is refused" "1 " "" refs/tags/v2.9.0 "$second"
expect_ref "dispatch on a branch" "0 $second" "" refs/heads/topic "$second"
expect_ref "dispatch naming a short hash" "0 $first" "${first:0:7}" refs/heads/topic "$second"
expect_ref "unknown ref is refused" "1 " "nope" refs/heads/topic "$second"
expect_ref "option-like input is refused" "1 " "--upload-pack=touch /tmp/x" refs/heads/topic "$second"
expect_ref "command substitution is refused" "1 " "\$(id)" refs/heads/topic "$second"
expect_ref "range syntax is refused" "1 " "v2.9.0..topic" refs/heads/topic "$second"
exit $rc
