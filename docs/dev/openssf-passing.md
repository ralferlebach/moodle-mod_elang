# OpenSSF Best Practices – Passing: Selbstauskunft mit Belegen

Projekt **17713** auf <https://www.bestpractices.dev/projects/17713> (registriert
in einer früheren Runde; keine erneute Registrierung). Nachweis zu #55 AK6,
DoD-PASS, AK-PASS-1/2. Die Matrix ist die **evidenzbasierte Vorlage** für die
Antworten des Owners im Formular; sie behauptet keinen Badge-Status. Wo ein
Kriterium eine menschliche Aussage verlangt (Wissen, Reaktion auf Meldungen),
steht **Owner-Bestätigung erforderlich** – diese Felder sind nicht vorab
ausgefüllt.

**Stand (22.12.2026, Lieferung 2026122201).** Geprüft ist PR
[#59](https://github.com/ralferlebach/moodle-mod_elang/pull/59)
(`development` → `main`): Head [`f3e65dc`](https://github.com/ralferlebach/moodle-mod_elang/tree/f3e65dc548b60510b417997edcb7753b6835ae19)
(Pluginversion 2026122200), Test-Merge `58794f4`, Base `6cc2217`. **40/40
Pflichtchecks** grün auf dem Test-Merge (Re-Audit 22.12.2026): Release CI
[51038021924](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021924) (21), Coverage
[51038021640](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021640) (12, inkl. Quality gate
[Job 157597660927](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021640/job/157597660927)), Supply chain
[51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725) (4), Playwright
[51038021782](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021782) (2), Migration
[51038021703](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021703) (1). Auf `development` (Push)
ebenfalls grün: [51038009077](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038009077),
[51038009082](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038009082), [51038009146](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038009146),
[51038008981](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038008981), [51038008958](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038008958).
`main` steht noch auf `6cc2217` (Stand 2.0.0) und enthält `SECURITY.md`,
`CONTRIBUTING.md`, `GOVERNANCE.md` und die neuen Workflows **nicht**; die
main-CI, Scorecard und Coveralls auf `main` sowie das Release 2.1.0 sind
**nicht ausgeführt**. Die Dokumentationsänderungen von 2026122201
(`SECURITY.md`, `GOVERNANCE.md`, diese Matrix) sind erst mit ihrer Übernahme
nach `development` öffentlicher Beleg. Der Formularstand auf
bestpractices.dev ist nicht erneut verifiziert (Owner).

**Folgestand.** 2026122201 (`4f589cd`, Test-Merge `2fb5806`) hatte ebenfalls
40/40 grüne Pflichtchecks ([51177005781](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51177005781),
[51177005391](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51177005391), [51177005348](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51177005348),
[51177005264](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51177005264), [51177005270](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51177005270)). Das Audit vom
23.12.2026 fand dennoch drei Lücken (#51 AK3, #60, #61); behoben in 2026122300,
dessen CI noch aussteht.

**Owner-Bestätigung vom 22.12.2026** (#55): alleiniger Maintainer mit
sensiblen Schreib-/Adminzugängen; keine externen Schwachstellenmeldungen in
den letzten sechs Monaten (22.06.–22.12.2026); Erstreaktion höchstens
7 Kalendertage (keine Behebungsfrist); koordinierte Offenlegung nach
Bereitstellung des Fixes in Abstimmung mit dem Meldenden; keine feste
maximale Embargofrist.

Legende: **Met** – erfüllt, Beleg genannt · **N/A** – nicht anwendbar, Grund
genannt · **Owner** – Owner-Bestätigung erforderlich. „Met“ stützt sich nur
auf publizierte Dateien bzw. tatsächlich ausgeführte CI-Läufe; Belege, die
erst `main` oder ein Release liefern, sind ausdrücklich als offen genannt.

## Basics (13)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 1 | description_good | MUST | Met | `README.md` erster Absatz (was das Plugin tut) |
| 2 | interact | MUST | Met | `README.md` „Bug and problem reports", „Feature proposals"; `CONTRIBUTING.md` |
| 3 | contribution | MUST | Met | `CONTRIBUTING.md` (Ablauf Issue → PR gegen `development` → Review → Release) |
| 4 | contribution_requirements | SHOULD | Met | `CONTRIBUTING.md` „Requirements for an acceptable contribution" (Stil, Tests, Checks, Lizenz, Strings, Abhängigkeiten, Workflows) |
| 5 | floss_license | MUST | Met | `LICENSE` (GNU GPL v3); Header „or (at your option) any later version" in jeder Datei |
| 6 | floss_license_osi | SUGGESTED | Met | GPL-3.0 ist OSI-anerkannt |
| 7 | license_location | MUST | Met | `LICENSE` im Wurzelverzeichnis (auch im Release-ZIP) |
| 8 | documentation_basics | MUST | Met | `README.md` (Anforderungen, Installation, Funktionen, Capabilities, Theme, Übersetzung, RTL) |
| 9 | documentation_interface | MUST | Met | Gültig für den Entwicklungsstand 2.1.0 (`development`); die veröffentlichte 2.0.0 auf `main` enthält die Referenz nicht – beim regulären 2.1.0-Release dieselbe Datei verlinken. `docs/dev/external-interfaces.md` (#56: alle Webservices, Seiten, Dateien, Exporte, CLI, Core-Verträge; Parameter/Rückgaben gegen den Code geprüft: `documentation_contract_test::test_the_interface_reference_matches_the_services`); Zugriffe je Einstiegspunkt `docs/dev/authorization-matrix.md` (Vollständigkeit gegen den Code: `entry_point_matrix_test`) |
| 10 | sites_https | MUST | Met | Repository, Issues, Releases auf github.com (HTTPS); bestpractices.dev (HTTPS) |
| 11 | discussion | MUST | Met | GitHub Issues/PRs: durchsuchbar, per URL adressierbar, ohne proprietäre Client-Software |
| 12 | english | SHOULD | Met | README, SECURITY, CONTRIBUTING, GOVERNANCE, Strings und Code-Kommentare englisch; Meldungen auf Englisch werden angenommen. Entwicklerdokumentation `docs/dev/` ist deutsch (bewusst). |
| 13 | maintained | MUST | Met | laufende Commits auf `development` (zuletzt `f3e65dc`, 22.12.2026); Release 2.0.0 2026-09-27; Issue-Bearbeitung #31–#59 |

## Change Control (9)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 14 | repo_public | MUST | Met | <https://github.com/ralferlebach/moodle-mod_elang> |
| 15 | repo_track | MUST | Met | Git: Autor, Zeitpunkt, Änderung je Commit |
| 16 | repo_interim | MUST | Met | Branch `development` mit Zwischenständen öffentlich |
| 17 | repo_distributed | SUGGESTED | Met | Git |
| 18 | version_unique | MUST | Met | `version.php`: `$plugin->version` (YYYYMMDDXX, streng monoton) und `$plugin->release` |
| 19 | version_semver | SUGGESTED | Met | Releases `2.0.0`, `2.1.0` (SemVer); zusätzlich Moodle-Build-Nummer |
| 20 | version_tags | SUGGESTED | Met | Tag `v2.0.0` → `05e4e1eb4eda74838d5a90996ee1abfc3a52d62f` (auf GitHub verifiziert, Nachabnahme 11.12.2026); Zuordnung `docs/dev/release-tags.md`. 2.1.0 ist nicht getaggt und nicht veröffentlicht |
| 21 | release_notes | MUST | Met | `CHANGELOG.md` (je Stand); Release-Text von `release-artefact.yml` |
| 22 | release_notes_vulns | MUST | Met (dev); öffentlicher Beleg mit Veröffentlichung 2.1.0 | Die öffentlichen Audit-Issues #32–#47 beschreiben Sicherheits-/Integritätsschwächen des veröffentlichten 2.0.0 (`05e4e1e`); sie sind öffentlich bekannt, auch ohne CVE. Die 2.1.0-Release-Notes nennen sie gesammelt mit Issue-Referenz: `CHANGELOG.md` „Security fixes against 2.0.0“. Es gibt keine CVE und kein Advisory; externe Schwachstellenmeldungen gab es laut Owner (22.12.2026) im Zeitraum 22.06.–22.12.2026 keine. Bisherige Releases (2.0.0 und früher) enthielten keine Behebung einer gemeldeten Schwachstelle. |

## Reporting (8)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 23 | report_process | MUST | Met | `README.md`, `CONTRIBUTING.md`: GitHub Issues |
| 24 | report_tracker | SHOULD | Met | GitHub Issues |
| 25 | report_responses | MUST | Met (akzeptiert) | Öffentliche Historie (GitHub-API, 17.12.2026, Zeitraum 17.12.2025–17.10.2026): 24 Issues (#2–#9, #13–#28; #1, #10–#12, #30 sind PRs), alle geschlossen, 0 Kommentare. Nach Art: 10 Fehler-/Defektberichte (#13 [BUG], #18, #19, #20, #21, #22–#26). Davon 7 mit verlinktem Fix im `CHANGELOG.md` (#13, #18, #22, #23, #24, #25, #26), #19 als „not planned“ entschieden, #20/#21 ohne verlinkten Fix (#21 verweist auf #18). Mehrheit (7/10) beantwortet durch dokumentierten Fix; die Schließung allein wird nicht gezählt. Owner: bestätigen, dass es außerhalb von GitHub-Issues keine Fehlerberichte gab (privat). |
| 26 | enhancement_responses | SHOULD | Met (akzeptiert) | Selber Abruf: 14 Verbesserungsvorschläge (#2–#9, #14–#17, #27, #28). Mit belegter Umsetzung: #2–#9 (`docs/sessions/session-008.md` „Stand der acht UI-Issues“, `CHANGELOG.md`; #4–#9 sind auf GitHub als „not planned“ geschlossen, obwohl umgesetzt — Schließgrund uneinheitlich), #16, #27, #28 (`CHANGELOG.md`) = 11; #14, #15, #17 ohne verlinkte Umsetzung. Reaktion durch belegte Umsetzung bei 11/14. |
| 27 | report_archive | MUST | Met | GitHub Issues sind öffentlich archiviert und durchsuchbar |
| 28 | vulnerability_report_process | MUST | Met | `SECURITY.md` |
| 29 | vulnerability_report_private | MUST | Met | GitHub Private Vulnerability Reporting (aktiv, Owner-Nachweis frühere Runde), Link in `SECURITY.md` |
| 30 | vulnerability_report_response | MUST | N/A | Keine Schwachstellenmeldung im Zeitraum 22.06.–22.12.2026 (Owner-Bestätigung 22.12.2026, #55). Zusage für künftige Meldungen: Erstreaktion innerhalb von 7 Kalendertagen (`SECURITY.md` „What happens after you report“), also innerhalb der geforderten 14 Tage. |

## Quality (13)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 31 | build | MUST | Met | `build.mjs`/`npm run build` (Editor-Bundle), Moodles Grunt (`amd/build`), `git archive` (Release); `docs/dev/generated-assets.md`, `js/vendor/react/readme_moodle.txt` |
| 32 | build_common_tools | SUGGESTED | Met | npm, esbuild, Grunt, git |
| 33 | build_floss_tools | SHOULD | Met | ausschließlich FLOSS-Werkzeuge |
| 34 | test | MUST | Met | PHPUnit, Behat, Jest, Playwright; `docs/dev/ci-gates.md` |
| 35 | test_invocation | SHOULD | Met | Standardaufrufe: `vendor/bin/phpunit`, `vendor/bin/behat`, `npm test` (`docs/dev/ci-gates.md`, „Wie man den Nachweis führt") |
| 36 | test_most | SUGGESTED | Met | **Pflicht-Quality-Gate am PR-Test-Merge `58794f4`** ([Job 157597660927](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021640/job/157597660927)): `php` 99,68 % Zeilen / 96,95 % Branches, `php_entry` 100 % / 98,54 %, `amd` 99,86 % / 99,47 %, `ts` 100 % / 100 %; Diff-Coverage 99,47 %; alle vier Scopes über den Mindestwerten. Gates je Scope (#49), ≥ 98 % Zeilen / ≥ 95 % Branches für `php`, `php_entry`, `amd`, `ts`. Branches = jede Entscheidung mit beiden Ausgängen und seit 0805 jeder kurzschließende Operand (`&&`/`||`), gezählt über alle produktiven Dateien einschließlich nie geladener (mit 0); kein Ausgang ist ausgeschlossen außer einzeln in `tests/coverage/branch_exclusions.json` (Stand: 0 PHP-Ausgänge, 10 TypeScript-Hinweise). Begründung und Abgleich roh/Gate: `docs/dev/coverage.md` §2, §3, §11.1; letzte Teilmessung `php` 95,47 % Branches (§11.2). Frühere lokale Messung (kanonischer Lauf, Produktionscode `a764591`, `coverage.md` §10.0): `php` 98,94 % Zeilen / 95,95 % Branches, `php_entry` 100,00 % / 98,54 %, `amd` 99,86 % / 99,47 %, `ts` 100,00 % / 100,00 %; alle kritischen Module ≥ 99,19 % / ≥ 97,06 %; Diff-Gate gegen `c8a15d2` 99,22 %; Gate PASS. Das interne Gate ist Pflichtcheck des PR (`docs/dev/quality-gate.md`) und auf dem Test-Merge von #59 grün gelaufen. |
| 37 | test_continuous_integration | SUGGESTED | Met | GitHub Actions bei jedem Push/PR (`moodle-ci.yml`, `moodle-release.yml`, `coverage.yml`, `playwright.yml`, `migration-v1.yml`, `supply-chain.yml`); am PR #59 alle 40 Pflichtchecks grün (Läufe siehe „Stand“), auf `development` grün. Die main-CI des 2.1.0-Stands läuft erst nach dem Merge |
| 38 | test_policy | MUST | Met | `CONTRIBUTING.md` Punkt 3 (Tests für neue Funktion, Regressionstest für Fehler) |
| 39 | tests_are_added | MUST | Met | z. B. Commits `bb917f6` (#43: 6 von 15 Dateien Tests), `4005d0c` (#36/#37: 11 von 59), `c8a15d2` (3 von 44) |
| 40 | tests_documented_added | SUGGESTED | Met | `CONTRIBUTING.md` Punkt 3 |
| 41 | warnings | MUST | Met | phpcs `--warning-severity=1`/`--max-warnings 0`, PHPMD, ESLint/Stylelint (`--max-lint-warnings=0`), `tsc --noEmit`, actionlint+shellcheck |
| 42 | warnings_fixed | MUST | Met | Warnungen sind blockierend (`docs/dev/ci-gates.md`); PHPMD-Baseline nur geprüfte Altbefunde, neue scheitern; statische Gates PHP 8.2 und 8.4 grün in [51038021924](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021924) |
| 43 | warnings_strict | SUGGESTED | Met | strengste Stufen wie 41 |

## Security (16)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 44 | know_secure_design | MUST | **Owner** | Menschliche Aussage über den Entwickler. Belege für angewandtes Wissen: Capabilities (`docs/dev/capabilities.md`), Schreibwege (`docs/dev/write-entry-points.md`), Bedrohungsmodell/Autorisierungsmatrix (#47), CI-Sicherheitsrichtlinie |
| 45 | know_common_errors | MUST | **Owner** | wie 44; Gegenmaßnahmen u. a. `require_sesskey`/POST-only für Schreibwege (#40), gebundene DML-Parameter und SAST-Regeln (#54), Escaping/XSS-Tests (#47) |
| 46 | crypto_published | MUST | Met | Nur veröffentlichte Verfahren: SHA-256 (`hash('sha256', …)`, `hash_init('sha256')`) als Integritätsdigest und `hash_equals` zum Vergleich — `version_manager::compute_content_hash()`, `v1_lifecycle::digest()`, `v1_manifest::activities_digest()`/`structure_digest()`, `v1_decommissioner::approve()`; Release: Sigstore/cosign (ECDSA P-256). Vollständige Inventur mit Datei/Symbol: `docs/dev/security-review.md` Abschnitt 6, gegen den Code geprüft von `security_review_contract_test::test_every_crypto_use_is_inventoried` |
| 47 | crypto_call | SHOULD | Met | ruft PHPs `hash()`/`hash_equals()` bzw. den Moodle-Kern (`require_sesskey()`, Sitzung, Token) auf; keine Eigenimplementierung (security-review.md 6.1/6.2) |
| 48 | crypto_floss | MUST | Met | PHP-Standardbibliothek (`ext/hash`), Moodle-Kern, cosign — alle FLOSS |
| 49 | crypto_keylength | MUST | N/A | Das Plugin erzeugt, speichert und verwendet keine Schlüssel (security-review.md 6.1, Spalte „Schlüssel, Nonce, Zufall“: keine). Die Release-Signatur nutzt kurzlebige Sigstore-Schlüssel (ECDSA P-256) in `.github/workflows/release-artefact.yml` — betrifft die Auslieferung, nicht die Software |
| 50 | crypto_working | MUST | Met | kein MD5/SHA-1/DES/RC4 o. ä. für Sicherheitszwecke: `security_review_contract_test::test_every_crypto_use_is_inventoried` findet jede Primitive in PHP/`amd/src`/`js/src`; die einzige SHA-1 ist die Kern-Dateikennung (Deduplizierung, security-review.md 6.2) |
| 51 | crypto_weaknesses | SHOULD | Met | wie 50; Digest-Vergleich zeitkonstant (`hash_equals`) |
| 52 | crypto_pfs | SHOULD | N/A | kein eigenes Netzwerkprotokoll; TLS (inkl. Forward Secrecy) konfiguriert der Webserver der Moodle-Site (security-review.md 6.2) |
| 53 | crypto_password_storage | MUST | N/A | speichert keine Passwörter; Authentifizierung und Passwort-Hashing liegen im Moodle-Kern (security-review.md 6.2) |
| 54 | crypto_random | MUST | N/A | erzeugt keine sicherheitsrelevanten Zufallswerte (security-review.md 6.1); `js/src/keys.ts` `newKey()` nutzt `Math.random()` nur für nicht-geheime Bezeichner im Editor (6.3), Sitzungsschlüssel und Token erzeugt Moodle mit `random_bytes` |
| 55 | delivery_mitm | MUST | Met | Auslieferung über HTTPS (GitHub, Moodle-Plugin-Verzeichnis). Sigstore-Signaturen (ZIP, SBOM, Reportmanifest) und Attestierungen sind im Release-Workflow implementiert, mit eigener Verifikation und Gegenprobe an einer manipulierten Kopie, aber **noch an keinem veröffentlichten Release ausgeführt** (v2.0.0 hat nur eine SHA-256-Prüfsumme); „Met“ stützt sich bis dahin allein auf HTTPS |
| 56 | delivery_unsigned | MUST | Met | Hashes nur über HTTPS bzw. als signierte Assets; kein Abruf über HTTP |
| 57 | vulnerabilities_fixed_60_days | MUST | Met zum 22.12.2026, **befristet** | Laufzeit (mod_elang): Keine Schwachstelle mittlerer oder höherer Schwere ist seit mehr als 60 Tagen öffentlich bekannt und unbehoben. Die öffentlichen Audit-Issues gegen 2.0.0 (#32–#47, eröffnet 07.12.2026) sind im Code behoben, aber noch nicht veröffentlicht; die 60-Tage-Frist endet am 05.02.2027. Erscheint 2.1.0 bis dahin nicht, wird das Kriterium Unmet. Private Meldungen gab es laut Owner (22.12.2026) im Zeitraum 22.06.–22.12.2026 keine. Entwicklungswerkzeuge (nie ausgeliefert, getrennt bewertet): osv-scanner über alle Lockfiles grün in [51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725) (SCA-Job, 6/6 Fixtures); dieser Lauf las sechs Lockfiles, die Python-Abhängigkeiten von Semgrep sind seit 2026122300 Teil des Pflichtjobs (#51 AK3); ausgelieferte Laufzeit (`npm audit --omit=dev`) 0 Befunde; 14 befristete Ausnahmen nur für Test-/Bau-/Analysewerkzeuge (u. a. Stryker-Abhängigkeiten, Semgrep-Abhängigkeiten mcp/wcmatch; GHSA-5fhc-4v76-7q52 für wcmatch am 22.12.2026 neu, nach dem PR-Lauf veröffentlicht) mit Begründung und Ablauf (`.github/osv-scanner.toml`, `docs/dev/dead-code-inventory.md`). |
| 58 | vulnerabilities_critical_fixed | SHOULD | Met | Laufzeit: keine als kritisch eingestufte Meldung, weder öffentlich noch privat (Owner, 22.12.2026). Entwicklungswerkzeuge (getrennt): kritische Befunde (handlebars, cross-spawn) am 09.12.2026 per Lockfile-Update behoben; parse5 (hoch) am 22.12.2026 per `overrides` behoben; wöchentlicher SCA-Lauf. |
| 59 | no_leaked_credentials | MUST | Met | gitleaks über die gesamte Historie: keine Credentials (geprüfte Fehlalarme, `docs/dev/ci-security-policy.md` §7); läuft bei jedem Push und PR, grün in [51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725) (Secret scan) |

## Analysis (8)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 60 | static_analysis | MUST | Met | phpcs (Moodle), PHPMD, PHPCompatibility, ESLint, `tsc`, actionlint/shellcheck bei jedem Push; PHPStan 4.5/5.3, Psalm, Psalm-Taint, Semgrep (#54): PHP-8.4-SAST am PR-Test-Merge [Job 157578727699](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021924/job/157578727699) 7/7 PASS, Artefakt `sast-reports` |
| 61 | static_analysis_common_vulnerabilities | SUGGESTED | Met | Psalm-Taint-Lauf und Semgrep-Regeln für SQL, XSS und URL mit positiven/negativen Fixtures, blockierend im Gate (#54); `docs/dev/sast.md` |
| 62 | static_analysis_fixed | MUST | Met | Blockierende SAST-Gates (#54, `docs/dev/sast.md`). Der Psalm-Befund `attempt_report.php:122 PossiblyInvalidOperand` (Lauf 50160932674) wurde in 2026121703 ohne Unterdrückung behoben; der reguläre PHP-8.4-SAST am PR-Test-Merge `58794f4` ist grün ([Job 157578727699](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021924/job/157578727699), 7/7). Analysegrenzen in `docs/dev/sast.md` |
| 63 | static_analysis_often | SUGGESTED | Met | bei jedem Push und PR |
| 64 | dynamic_analysis | SUGGESTED | Met | In CI ausgeführt am PR-Test-Merge `58794f4`: PHPUnit/Behat in der Moodle-Matrix, Playwright inkl. axe gegen echte Moodle-Instanzen ([51038021782](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021782)), Mutationstests der kritischen Module als Pflichtchecks im Quality Gate ([Job 157597660927](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021640/job/157597660927)): Infection `attempt`, `grading`, `media_policy`, `privacy`, `v1_decommission`, `version_manager` und Stryker `editor`, `player`, je 100 % über nicht äquivalente Mutanten, 0 ungeprüfte Überlebende (Rohquoten 85,25–94,41 %; Äquivalenzen in `mutation_equivalents.json`/`stryker_equivalents.json`). Fehlerinjektion/Last #52; Branch-Abdeckung wie test_most (`docs/dev/coverage.md` §3). |
| 65 | dynamic_analysis_unsafe | SUGGESTED | N/A | PHP und TypeScript sind speichersicher |
| 66 | dynamic_analysis_enable_assertions | SUGGESTED | Met | Tests laufen mit Moodle-Debug `DEVELOPER` (32767); Migration ohne Filter (`ci-gates.md`); Jest/PHPUnit-Assertions |
| 67 | dynamic_analysis_fixed | MUST | Met | Befunde der dynamischen Analyse blockieren: das Quality Gate (Coverage aller Scopes, Mutation, Diff, Baseline) ist Pflichtcheck des PR und am Test-Merge von #59 grün ([Job 157597660927](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021640/job/157597660927)); der frühere ungeprüfte Privacy-Überlebende (Lauf 50046989822) ist seit 2026121702 behoben. Rote Pflichtläufe blockieren das Release-Gate (`release-gate.sh`, Fixture-geprüft). Die Required Checks sind laut akzeptierten Owner-Exporten in den Rulesets eingerichtet (40 Namen, strikt, ohne Bypass); ihre Wirkung beim finalen Merge ist #51 AK-BL2-2 |

## Zusammenfassung

| Status | Anzahl |
|---|---|
| Met | 59 (darunter 57 befristet bis 05.02.2027; 22 als öffentlicher Beleg erst mit 2.1.0) |
| N/A mit Begründung | 6 (30, 49, 52, 53, 54, 65) |
| Owner-Bestätigung erforderlich | 2 (44, 45) |
| **Summe** | **67** |

Gegenüber 2026121700 neu Met: 25, 26 (akzeptiert), 57 (befristet), 58, 62,
67; neu N/A: 30 (Owner-Bestätigung 22.12.2026). Offen bleiben nur die beiden
menschlichen Aussagen 44 und 45 über das Wissen des Entwicklers; sie werden
von der Entwicklung nicht ausgefüllt. Der Badge-Status selbst entsteht erst
durch die Antworten des Owners auf bestpractices.dev und wird hier nicht
behauptet; die Übertragung ins Formular ist Owner-Aufgabe (#55 AK6, DoD-PASS).

## Was diese Matrix nicht abdeckt (noch nicht ausgeführt)

| Nachweis | Kriterien | Stand |
|---|---|---|
| Release 2.1.0 mit Signatur, Attestierung, SBOM am echten Asset | 22 (öffentlich), 55, 56 (Stärkung), 57 (Frist), #51 DoD2/DoD-BL2 | nicht ausgeführt; erst nach fachlicher Freigabe (Tag) |
| Wirkung der Required Checks beim finalen Merge (strict, ohne Bypass) | 67 (Ruleset-Teil), Baseline QA-03.01, #51 AK-BL2-2 | Konfiguration laut Owner-Exporten; Wirkung am finalen PR offen |
| `main`-CI, Scorecard-Publikation, Coveralls auf `main`, README-Badges | #55 AK4/AK7, DoD1/DoD2/DoD4 | nicht ausgeführt (erst nach dem Merge) |
| Formularspeicherung auf bestpractices.dev, Antworten 44/45 | alle | Owner |
