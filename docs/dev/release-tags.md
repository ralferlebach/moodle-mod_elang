# Releases, Tags, Commits und Schwachstellen-Historie

Nachweis zu #51 AK-PASS/DoD-PASS („tatsächliche Release-/Tag-Zuordnung") und
#55 AK-PASS-2 (Release-/Vulnerability-Historie). Quelle der Tag-Zuordnung:
`git ls-remote --tags https://github.com/ralferlebach/moodle-mod_elang`
(anonym, lesend, 09.12.2026) und die lokale Historie; Rohdaten im Nachweis
`release_tags.log`.

## Veröffentlichte Stände vs. `development`

| Stand | Ref | Commit | `$plugin->version` / `release` | Status |
|---|---|---|---|---|
| **2.0.0** | Tag `v2.0.0` (leichtgewichtig) | `05e4e1eb4eda74838d5a90996ee1abfc3a52d62f` (2026-09-27) | 2026092700 / 2.0.0, MATURITY_STABLE | letzte veröffentlichte Version 2.x |
| 2.1.0 (unveröffentlicht) | Branch `development`, PR [#59](https://github.com/ralferlebach/moodle-mod_elang/pull/59) | geprüfter GitHub-Stand `f3e65dc548b60510b417997edcb7753b6835ae19` (2026122200); am Test-Merge `58794f4` 40/40 Pflichtchecks grün ([Release CI 51038021924](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021924), [Coverage 51038021640](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021640), [Supply chain 51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725), [Playwright 51038021782](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021782), [Migration 51038021703](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021703)). Lieferung 2026122201 (nur Dokumentation und Buildnummer) noch nicht übernommen | 2026122200 / 2.1.0 | **nicht veröffentlicht**, kein Tag; Merge, main-CI, fachliche Freigabe und Tag nach `release-policy.md` „Freigabe-Reihenfolge“ |
| 1.1.0 | Tag `1.1.0` (annotiert) | `92a4c412d2d7951ad0255012d745c3ae1ea1f180` (2015-06-17) | Version 1 (CeCILL-B, andere Codebasis) | nicht unterstützt |
| 1.1.0-rc2, 1.1.0-rc1, 1.0.0, 1.0.0-rc1, beta-0.1.0, alpha-0.0.2, alpha-0.0.1 | annotierte Tags | siehe Rohdaten | Version 1 | historisch, nicht unterstützt |

`CHANGELOG.md` führt die 2.x-Stände; Abschnitte mit `## [2.1.0] … (20261208xx)`
sind interne Lieferstände desselben unveröffentlichten Release 2.1.0, kein
eigenes Release. `v2.0.0` ist Vorfahre des aktuellen Stands (geprüft mit
`git merge-base --is-ancestor`).

Unabhängig geprüft (Auditor, 08. und 11.12.2026): Tag `v2.0.0` zeigt auf
`05e4e1eb4eda74838d5a90996ee1abfc3a52d62f`; das GitHub-Release `v2.0.0` ist
öffentlich, **ohne angehängte Assets**. Der Release-Text nennt eine
Veröffentlichung im Moodle-Plugin-Verzeichnis. Eigene Recherche
(17.12.2026): Die öffentliche Seite `moodle.org/plugins/mod_elang` zeigt nur
die alte V1-Datei `mod_elang_moodle31_2016070301.zip` (Moodle 3.1) und den
Hinweis „defective or outdated“; ein Eintrag 2.0.0 (2026092700) ist dort
nicht zu finden, die Versionsliste ist für automatische Abrufe gesperrt
(robots.txt). Ob 2.0.0 im Verzeichnis eingereicht, in Prüfung oder
abgelehnt ist, ist nur im Maintainer-Konto sichtbar (*Owner*, privat). Für
2.0.0 gibt es daher keine
maschinell belegte Zuordnung Asset → Commit; ab 2.1.0 schon (nächster
Abschnitt).

## Ab dem nächsten Release: Zuordnung ist maschinell belegt

Jedes künftige Release entsteht ausschließlich durch `release-artefact.yml` auf
einem Tag `v2.*` und trägt:

- im Release-Text Commit-SHA, `$plugin->version`, `release`, SHA-256;
- die Prüfung, dass Tag, Commit und `$plugin->release` übereinstimmen
  (`resolve-release-ref.sh`, Versionsprüfung) und dass alle Pflicht-Jobs auf
  genau diesem Commit grün waren (`release-gate.py`);
- Sigstore-Signatur (Identität = Workflow **am Tag**) und GitHub-Attestierung,
  deren Subjekt der SHA-256 des ZIP ist – Tag, Commit und Datei sind damit
  kryptografisch verknüpft;
- ein deterministisches ZIP (`git archive`): jeder kann es aus dem Tag
  nachbauen und den Hash vergleichen.

Tags `v*` werden nach dem Owner-Ruleset (`rulesets/release-tags.json`) weder
verschoben noch gelöscht.

## Schwachstellen-Historie

### Externe Meldungen (Owner-Bestätigung)

Von außen ist **keine** Schwachstelle gemeldet worden, weder öffentlich noch
über das private Meldeverfahren; kein GitHub Security Advisory ist
veröffentlicht. Für den Zeitraum 22.06.–22.12.2026 hat der Owner das am
22.12.2026 bestätigt (#55). Zusage für künftige Meldungen: Erstreaktion
innerhalb von 7 Kalendertagen, koordinierte Offenlegung (`SECURITY.md`).

### Öffentliche Audit-Befunde und intern gefundene Fehler

Getrennt davon: Sicherheitsrelevante Fehler, die bei Audits oder intern
gefunden wurden. Sie sind keine externen Meldungen und haben keine CVE; ihre
Behebung steht im `CHANGELOG.md` unter „Security“.

| Stand | Befund | Behebung |
|---|---|---|
| 2.0.0-beta.7 | Build-Werkzeug `esbuild` < 0.25 (GHSA-67mh-4wv8-2f99) | auf `^0.25` (nur Bauwerkzeug, nie ausgeliefert) |
| 2.0.0-beta.30 | `esbuild` < 0.28.1 (GHSA-gv7w-rqvm-qjhr) | auf `^0.28` |
| 2.1.0 (unveröffentlicht) | Öffentliche Audit-Issues gegen 2.0.0 (#32–#47, eröffnet ab 07.12.2026): Berichts-Scope, Restore, Medienpolitik, GET ohne Seiteneffekte, Validierung aller Schreibwege, Autorisierung/Export/Privacy (MDL-Shield-Befund 1) | `CHANGELOG.md` „[2.1.0] — release notes (consolidated)“, Abschnitt „Security“ |
| 2.1.0 (unveröffentlicht) | Entwicklungs-Abhängigkeiten (brace-expansion, cross-spawn, handlebars, js-yaml, ws, parse5 – nur Test-/Build-Werkzeuge) | Lockfile-Update ohne Bereichsänderung (`npm audit fix --package-lock-only`); parse5 8.1.1 per `overrides` (GHSA-wp8c-jm64-5g84); glob-Ausnahme (GHSA-c6wh-w8c3-cv3g) mit 2026122200 entfallen (Advisory auf glob 14 eingegrenzt); `docs/dev/dependencies.md` |

### Bewertung für die Passing-Kriterien (#55 AK-PASS-2)

| Kriterium | Bewertung | Grundlage |
|---|---|---|
| `release_notes_vulns` | Met (dev); öffentlich mit 2.1.0 | 2.0.0 enthielt die öffentlich gemeldeten Schwächen #32–#47 (Audit gegen `05e4e1e`); keine CVE, kein Advisory. Die Release-Notes von 2.1.0 nennen sie gesammelt (`CHANGELOG.md` „[2.1.0] — release notes (consolidated)“, „Security“). Die Abhängigkeits-Updates betreffen nur Bau-/Testwerkzeuge und sind getrennt aufgeführt. |
| `vulnerabilities_fixed_60_days` | Met zum 22.12.2026, befristet | Laufzeit: #32–#47 seit 07.12.2026 öffentlich, im Code behoben, unveröffentlicht; Frist 05.02.2027 — ohne Veröffentlichung von 2.1.0 bis dahin Unmet. Keine privaten Meldungen (Owner). Entwicklungswerkzeuge getrennt: SCA grün am PR-Test-Merge ([Supply chain 51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725)). |
| `vulnerabilities_critical_fixed` | Met | Keine kritische Meldung (Owner). Kritische Befunde der Entwicklungs-Toolchain wurden per Lockfile-Update behoben (siehe Tabelle). |

Offene Befunde aus internen Audits (Issues #31 ff.) sind **keine**
veröffentlichten Schwachstellen und werden hier nicht als CVE geführt; behobene
sicherheitsrelevante Fehler stehen im `CHANGELOG.md` „Security“. Private
Meldungen gab es im Zeitraum 22.06.–22.12.2026 keine (Owner-Bestätigung).

Künftige Meldungen folgen `SECURITY.md`: privates Advisory → Fix → Release →
veröffentlichtes Advisory (mit CVE, falls zutreffend) → Eintrag hier und im
`CHANGELOG.md`.
