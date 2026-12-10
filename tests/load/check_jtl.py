#!/usr/bin/env python3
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
"""Judge a JMeter result file of the mod_elang read plan.

JMeter ends with exit 0 even when every assertion failed, so the samples
decide. A run passes only when

  * there is exactly one content read per session, and — with a medium —
    exactly one media request per session (the profile ran as described);
  * no content read carried a Moodle exception and none was the wrong
    content (ELANG_EXCEPTION / ELANG_CONTENT assertions, both 0);
  * at most 1 % of all samples failed (transport, latency in the gate role,
    wrong media answers);
  * no recorded URL carries a query string or a token parameter (the plan
    sends the token in POST bodies only, #51).

Prints p50/p95/p99/max and error counts per label.

Usage: check_jtl.py RESULTS.jtl --sessions N [--require-medium 0|1]
Exit 0 pass, 1 fail, 2 unreadable input.
"""
import argparse
import csv
import re
import sys

CONTENT, MEDIA = "get_version_content", "media_range"


def percentile(values, pct):
    if not values:
        return float("nan")
    ordered = sorted(values)
    rank = max(0, min(len(ordered) - 1, int(round(pct / 100.0 * len(ordered) + 0.5)) - 1))
    return ordered[rank]


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument("jtl")
    parser.add_argument("--sessions", type=int, required=True)
    parser.add_argument("--require-medium", default="0")
    args = parser.parse_args()
    try:
        with open(args.jtl, newline="") as handle:
            rows = list(csv.DictReader(handle))
    except (OSError, csv.Error) as error:
        print(f"check_jtl: cannot read {args.jtl}: {error}", file=sys.stderr)
        return 2
    if not rows or "label" not in rows[0] or "success" not in rows[0]:
        print("Keine Messwerte - der Lauf hat den Endpunkt nicht erreicht (oder die .jtl hat keine Kopfzeile).")
        return 1

    problems = []
    bylabel = {}
    for row in rows:
        bylabel.setdefault(row["label"], []).append(row)
    unknown = sorted(set(bylabel) - {CONTENT, MEDIA})
    if unknown:
        problems.append(f"unerwartete Samples: {', '.join(unknown)}")

    content = bylabel.get(CONTENT, [])
    media = bylabel.get(MEDIA, [])
    if len(content) != args.sessions:
        problems.append(f"{len(content)} Inhaltsabrufe statt {args.sessions} (eine je Sitzung)")
    if args.require_medium == "1" and len(media) != args.sessions:
        problems.append(f"{len(media)} Medienabrufe statt {args.sessions} (eine je Sitzung)")

    failed = [r for r in rows if r["success"] != "true"]
    exceptions = [r for r in content if (r.get("failureMessage") or "").startswith("ELANG_EXCEPTION")]
    wrong = [r for r in content if (r.get("failureMessage") or "").startswith("ELANG_CONTENT")]
    if exceptions:
        problems.append(f"{len(exceptions)} Antworten mit Moodle-Exception")
    if wrong:
        problems.append(f"{len(wrong)} Antworten mit falschem Inhalt")
    if len(failed) * 100 > len(rows):
        problems.append(f"mehr als 1 % fehlgeschlagen ({len(failed)} von {len(rows)})")

    for row in rows:
        url = row.get("URL") or ""
        if "?" in url or re.search(r"(?:ws)?token", url, re.I):
            problems.append("eine aufgezeichnete URL traegt eine Query bzw. einen Token-Parameter")
            break
        if row["label"] == CONTENT and not url.endswith("/webservice/rest/server.php"):
            problems.append(f"Inhaltsabruf an unerwartete URL ({url[:80]})")
            break

    for label in (CONTENT, MEDIA):
        samples = bylabel.get(label, [])
        if not samples:
            print(f"{label}: keine Samples")
            continue
        elapsed = [int(r["elapsed"]) for r in samples]
        bad = sum(1 for r in samples if r["success"] != "true")
        print(f"{label}: n={len(samples)} p50={percentile(elapsed, 50)} ms p95={percentile(elapsed, 95)} ms "
              f"p99={percentile(elapsed, 99)} ms max={max(elapsed)} ms Fehler={bad}")
    if failed:
        print("Erste Fehlermeldungen:")
        counts = {}
        for row in failed:
            key = f"{row['label']} {row.get('responseCode', '')} :: {(row.get('failureMessage') or '')[:120]}"
            counts[key] = counts.get(key, 0) + 1
        for key, count in sorted(counts.items(), key=lambda item: -item[1])[:5]:
            print(f"  {count:5d}  {key}")
    for problem in problems:
        print(f"FAIL {problem}")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
