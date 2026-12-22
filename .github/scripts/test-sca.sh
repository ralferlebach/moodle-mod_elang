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

# The exception cases use the advisories the scanner itself reports for the
# vulnerable lockfile, not a fixed advisory id: an advisory whose affected
# range is corrected later (GHSA-c6wh-w8c3-cv3g, glob, now only 14.x) must
# not turn the expired-exception check into a false pass or failure.
ids=$("$osv" scan source --format json --lockfile "$work/vuln/package-lock.json" 2>/dev/null \
  | python3 -I -c 'import json, sys; d = json.load(sys.stdin); print(" ".join(sorted({v["id"] for r in d.get("results", []) for p in r.get("packages", []) for v in p.get("vulnerabilities", [])})))')
if [ -z "$ids" ]; then
  echo "FAIL - no advisory reported for handlebars 4.7.9; the exception checks would prove nothing"; fail=1
fi
exceptions() { # exceptions FILE UNTIL REASON: one entry per reported advisory
  : > "$1"
  for id in $ids; do printf '[[IgnoredVulns]]\nid = "%s"\nignoreUntil = %s\nreason = "%s"\n\n' "$id" "$2" "$3" >> "$1"; done
}
exceptions "$work/expired.toml" 2020-01-01T00:00:00Z "expired on purpose"
expect fail "an expired exception no longer hides the finding ($ids)" "$(scan --config "$work/expired.toml" --lockfile "$work/vuln/package-lock.json")"
exceptions "$work/valid.toml" 2099-01-01T00:00:00Z "fixture"
expect pass "a current, reasoned exception filters exactly those advisories" "$(scan --config "$work/valid.toml" --lockfile "$work/vuln/package-lock.json")"
# All but the last advisory current, the last one only with an expired entry.
last=${ids##* }
ids_current=${ids% "$last"}
if [ "$ids_current" != "$ids" ]; then
  ids_all=$ids; ids=$ids_current; exceptions "$work/partial.toml" 2099-01-01T00:00:00Z "fixture"; ids=$ids_all
else
  : > "$work/partial.toml"
fi
printf '[[IgnoredVulns]]\nid = "%s"\nignoreUntil = 2020-01-01T00:00:00Z\nreason = "expired on purpose"\n' "$last" >> "$work/partial.toml"
expect fail "one advisory without a current exception still fails" "$(scan --config "$work/partial.toml" --lockfile "$work/vuln/package-lock.json")"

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
