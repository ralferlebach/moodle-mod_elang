#!/usr/bin/env bash
# Fixtures for the secret scan (#51 AK-PASS/DoD-PASS): the pinned gitleaks,
# with this repository's configuration, must find a credential-shaped string
# committed in a scratch repository (also when a later commit deletes it
# again - history counts), must not be silenced by the dummy-token allowlist,
# and must stay quiet on the synthetic fixture token. The strings are random
# per run and never valid credentials. Needs $GITLEAKS (path to the binary).
set -uo pipefail
here=$(cd "$(dirname "$0")" && pwd)
gitleaks=${GITLEAKS:?set GITLEAKS to the pinned gitleaks binary}
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
fail=0
rand() { LC_ALL=C tr -dc "$1" < /dev/urandom | head -c "$2"; }
repo() { rm -rf "$work/r"; git init -q "$work/r"; }
commit() { git -C "$work/r" add -A && git -C "$work/r" -c user.email=t@example.invalid -c user.name=t commit -q -m "$1"; }
scan() { local code=0
  "$gitleaks" git --config "$here/../../.gitleaks.toml" --redact=100 --no-banner --log-opts=--all \
    --report-format json --report-path "$work/report.json" "$work/r" > "$work/out" 2>&1 || code=$?
  echo "$code"; }
expect() { local want=$1 what=$2 got=$3
  if [ "$got" = "$want" ]; then echo "ok   - $what (exit $got)"; else echo "FAIL - $what: want exit $want, got $got"; sed 's/^/       /' "$work/out"; fail=1; fi; }

repo; printf 'aws_access_key_id = AKIA%s\naws_secret_access_key = %s\n' "$(rand 'A-Z2-7' 16)" "$(rand 'A-Za-z0-9' 40)" > "$work/r/config.ini"; commit add
expect 1 "AWS-shaped key pair in a commit is found" "$(scan)"
if grep -q 'AKIA' "$work/report.json"; then echo "FAIL - the report contains the unredacted value"; fail=1; else echo "ok   - the report is redacted"; fi

repo; printf 'token: ghp_%s\n' "$(rand 'A-Za-z0-9' 36)" > "$work/r/ci.yml"; commit add; rm "$work/r/ci.yml"; commit remove
expect 1 "GitHub token added and deleted again is still found in history" "$(scan)"

repo; printf 'TOKEN=0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef\n' > "$work/r/fixture.sh"; commit add
expect 0 "the synthetic counting-sequence fixture token is allowed" "$(scan)"

repo; printf 'TOKEN=0123456789abcdef0123456789abcdef ghp_%s\n' "$(rand 'A-Za-z0-9' 36)" > "$work/r/mixed.sh"; commit add
expect 1 "a real-shaped token next to the dummy one is still found" "$(scan)"
exit $fail
