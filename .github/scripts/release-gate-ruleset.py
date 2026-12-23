#!/usr/bin/env python3
"""Write the required status checks of the main ruleset from the gate spec.

    release-gate-ruleset.py [SPEC] [RULESET]

Defaults: .github/release-gate-required.tsv and
docs/dev/rulesets/main-branch.json. Replaces the required_status_checks list
with exactly the required (non-"!") jobs of the spec, in spec order, as checks
of the GitHub Actions app (integration id 15368). test-release-gate.sh fails
whenever the two lists differ, so after changing the spec run this and commit
both files (#51 AK-BL2-2).
"""
import json
import sys

spec = sys.argv[1] if len(sys.argv) > 1 else ".github/release-gate-required.tsv"
target = sys.argv[2] if len(sys.argv) > 2 else "docs/dev/rulesets/main-branch.json"
jobs = []
with open(spec, encoding="utf-8") as handle:
    for line in handle:
        line = line.rstrip("\n")
        if line.strip() and not line.startswith("#"):
            path, job = line.split("\t")
            if not job.startswith("!"):
                jobs.append(job)
with open(target, encoding="utf-8") as handle:
    ruleset = json.load(handle)
rules = [r for r in ruleset["rules"] if r["type"] == "required_status_checks"]
if len(rules) != 1:
    sys.exit(f"{target}: expected exactly one required_status_checks rule")
rules[0]["parameters"]["required_status_checks"] = [{"context": j, "integration_id": 15368} for j in jobs]
with open(target, "w", encoding="utf-8") as handle:
    json.dump(ruleset, handle, ensure_ascii=False, indent=2)
    handle.write("\n")
print(f"{target}: {len(jobs)} required status checks")
