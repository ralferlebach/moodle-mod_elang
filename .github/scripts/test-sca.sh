#!/usr/bin/env bash
# Negative fixtures for the SCA gate (#51 AK3, DoD2): the pinned osv-scanner
# must fail on a lockfile with a known-vulnerable package, must fail again
# when an exception has expired, and must not accept an exception without a
# reason. Needs $OSV_SCANNER (path to the pinned binary) and network access to
# the OSV database; a scanner that cannot run exits with 127/128+ and is
# reported as a failure, never as a pass.
set -uo pipefail
osv=${OSV_SCANNER:?set OSV_SCANNER to the pinned osv-scanner binary}
work=$(mktemp -d); trap 'rm -rf "$work"' EXIT
fail=0
lock() { # a minimal npm v3 lockfile with one dependency
  mkdir -p "$work/$1"
  cat > "$work/$1/package-lock.json" <<JSON
{"name":"fx","version":"1.0.0","lockfileVersion":3,"requires":true,"packages":{
 "":{"name":"fx","version":"1.0.0","dependencies":{"$2":"$3"}},
 "node_modules/$2":{"version":"$3","resolved":"https://registry.npmjs.org/$2/-/$2-$3.tgz","license":"MIT"}}}
JSON
}
scan() { local code=0; "$osv" scan source "$@" > "$work/out" 2>&1 || code=$?; echo "$code"; }
expect() { local want=$1 what=$2 got=$3
  if { [ "$want" = fail ] && [ "$got" = 1 ]; } || { [ "$want" = pass ] && [ "$got" = 0 ]; }; then
    echo "ok   - $what (exit $got)"
  else
    echo "FAIL - $what: want $want, got exit $got"; tail -20 "$work/out" | sed 's/^/       /'; fail=1
  fi
}
lock vuln handlebars 4.7.9
expect fail "lockfile with handlebars 4.7.9 (GHSA-8r5x-fm3f-whwj, critical) is refused" "$(scan --lockfile "$work/vuln/package-lock.json")"
lock clean handlebars 4.7.10
expect pass "the same lockfile with the fixed handlebars 4.7.10 passes" "$(scan --lockfile "$work/clean/package-lock.json")"

lock glob glob 7.2.3
cat > "$work/expired.toml" <<'TOML'
[[IgnoredVulns]]
id = "GHSA-c6wh-w8c3-cv3g"
ignoreUntil = 2020-01-01T00:00:00Z
reason = "expired on purpose"
TOML
expect fail "an expired exception no longer hides the finding" "$(scan --config "$work/expired.toml" --lockfile "$work/glob/package-lock.json")"
cat > "$work/valid.toml" <<'TOML'
[[IgnoredVulns]]
id = "GHSA-c6wh-w8c3-cv3g"
ignoreUntil = 2099-01-01T00:00:00Z
reason = "fixture"
TOML
expect pass "a current, reasoned exception filters exactly that advisory" "$(scan --config "$work/valid.toml" --lockfile "$work/glob/package-lock.json")"

# Policy on the repository's own exception file: every entry needs a reason
# and an expiry date (osv-scanner itself accepts entries without either).
python3 - "$(dirname "$0")/../osv-scanner.toml" <<'PY' || fail=1
import sys, tomllib
data = tomllib.load(open(sys.argv[1], "rb"))
bad = [v.get("id", "?") for v in data.get("IgnoredVulns", []) if not v.get("reason", "").strip() or "ignoreUntil" not in v]
if bad:
    print(f"FAIL - exceptions without reason or expiry: {bad}"); sys.exit(1)
print(f"ok   - {len(data.get('IgnoredVulns', []))} exception(s) in .github/osv-scanner.toml, each with reason and expiry")
PY
exit $fail
