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
| 2.1.0 (unveröffentlicht) | Branch `development` | geprüfter GitHub-Stand `5c6e59074402d764d7b447929944d0b5cc06a6a5` (2026120805, CI grün laut Nachabnahme 11.12.2026); Lieferung 2026121700 in Vorbereitung | 2026120805 / 2.1.0 | **nicht veröffentlicht**, kein Tag; keine Releasefreigabe vor der fachlichen Kandidatenabnahme (`release-policy.md` „Freigabe-Reihenfolge“) |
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

Bisher ist **keine** Schwachstelle von außen gemeldet und kein GitHub Security
Advisory veröffentlicht worden (*Owner-Bestätigung ausstehend*: Stand der
privaten Meldungen unter *Security → Advisories*). Intern gefundene und
behobene sicherheitsrelevante Fehler sind im `CHANGELOG.md` unter
„Security" je Stand dokumentiert, u. a.:

| Stand | Befund | Behebung |
|---|---|---|
| 2.0.0-beta.7 | Build-Werkzeug `esbuild` < 0.25 (GHSA-67mh-4wv8-2f99) | auf `^0.25` (nur Bauwerkzeug, nie ausgeliefert) |
| 2.0.0-beta.30 | `esbuild` < 0.28.1 (GHSA-gv7w-rqvm-qjhr) | auf `^0.28` |
| 2.1.0 (unveröffentlicht) | Berichts-Scope, Restore, Medienpolitik, GET ohne Seiteneffekte, Validierung aller Schreibwege (#32–#45, MDL-Shield-Befund 1) | siehe `CHANGELOG.md` „Security" in den 2.1.0-Abschnitten |
| 2.1.0 (unveröffentlicht) | Entwicklungs-Abhängigkeiten im Editor-Lockfile (brace-expansion, cross-spawn, handlebars, js-yaml, ws – nur Test-/Build-Werkzeuge) | Lockfile-Update ohne Bereichsänderung (`npm audit fix --package-lock-only`); glob-Ausnahme (GHSA-c6wh-w8c3-cv3g) mit 2026122200 entfallen (Advisory auf glob 14 eingegrenzt); parse5 8.1.1 per `overrides` (GHSA-wp8c-jm64-5g84), `docs/dev/dependencies.md` |

### Bewertung für die Passing-Kriterien (#55 AK-PASS-2)

| Kriterium | Bewertung | Grundlage |
|---|---|---|
| `release_notes_vulns` | Met ab 2.1.0 (2026121701) | 2.0.0 enthielt die öffentlich gemeldeten Schwächen #32–#47 (Audit gegen `05e4e1e`); keine CVE, kein Advisory. Die Release-Notes von 2.1.0 nennen sie gesammelt (`CHANGELOG.md` „Security fixes against 2.0.0“). Die Abhängigkeits-Updates oben betreffen nur Bau-/Testwerkzeuge und sind getrennt aufgeführt. |
| `vulnerabilities_fixed_60_days` | offen bis zur Veröffentlichung | Laufzeit: #32–#47 seit 07.12.2026 öffentlich, im Code behoben, unveröffentlicht; Frist 05.02.2027. Entwicklungswerkzeuge getrennt: SCA grün ([Supply chain 48670604667](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48670604667)). |
| `vulnerabilities_critical_fixed` | Met | Kritische Befunde der Entwicklungs-Toolchain wurden per Lockfile-Update behoben (siehe Tabelle); keine offene kritische Schwachstelle. |

Offene Befunde aus internen Audits (Issues #31 ff.) sind **keine**
veröffentlichten Schwachstellen und werden hier nicht als CVE geführt; behobene
sicherheitsrelevante Fehler stehen im `CHANGELOG.md` „Security“. Private
Meldungen der letzten sechs Monate und Reaktionszeiten: *Owner*.

Künftige Meldungen folgen `SECURITY.md`: privates Advisory → Fix → Release →
veröffentlichtes Advisory (mit CVE, falls zutreffend) → Eintrag hier und im
`CHANGELOG.md`.
