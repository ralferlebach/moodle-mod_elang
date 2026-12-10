# OpenSSF Best Practices – Passing: Selbstauskunft mit Belegen

Projekt **17713** auf <https://www.bestpractices.dev/projects/17713> (registriert
in einer früheren Runde; keine erneute Registrierung). Nachweis zu #55 AK6,
DoD-PASS, AK-PASS-1/2. Die Matrix ist die **evidenzbasierte Vorlage** für die
Antworten des Owners im Formular; sie behauptet keinen Badge-Status. Wo ein
Kriterium eine menschliche Aussage verlangt (Wissen, Reaktion auf Meldungen),
steht **Owner-Bestätigung erforderlich** – diese Felder sind nicht vorab
ausgefüllt. Stand: Integrationsstand 2026120804, nicht veröffentlicht; Belege
mit Pfad gelten ab Merge auf `main`.

Legende: **Met** – erfüllt, Beleg genannt · **N/A** – nicht anwendbar, Grund
genannt · **Owner** – Owner-Bestätigung erforderlich.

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
| 9 | documentation_interface | MUST | Met | `docs/dev/external-interfaces.md` (#56: alle Webservices, Seiten, Dateien, Exporte, CLI, Core-Verträge; Parameter/Rückgaben gegen den Code geprüft: `documentation_contract_test::test_the_interface_reference_matches_the_services`); Zugriffe je Einstiegspunkt `docs/dev/authorization-matrix.md` (Vollständigkeit gegen den Code: `entry_point_matrix_test`) |
| 10 | sites_https | MUST | Met | Repository, Issues, Releases auf github.com (HTTPS); bestpractices.dev (HTTPS) |
| 11 | discussion | MUST | Met | GitHub Issues/PRs: durchsuchbar, per URL adressierbar, ohne proprietäre Client-Software |
| 12 | english | SHOULD | Met | README, SECURITY, CONTRIBUTING, GOVERNANCE, Strings und Code-Kommentare englisch; Meldungen auf Englisch werden angenommen. Entwicklerdokumentation `docs/dev/` ist deutsch (bewusst). |
| 13 | maintained | MUST | Met | laufende Commits auf `development` (2026); Release 2.0.0 2026-09-27; Issue-Bearbeitung #31–#56 |

## Change Control (9)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 14 | repo_public | MUST | Met | <https://github.com/ralferlebach/moodle-mod_elang> |
| 15 | repo_track | MUST | Met | Git: Autor, Zeitpunkt, Änderung je Commit |
| 16 | repo_interim | MUST | Met | Branch `development` mit Zwischenständen öffentlich |
| 17 | repo_distributed | SUGGESTED | Met | Git |
| 18 | version_unique | MUST | Met | `version.php`: `$plugin->version` (YYYYMMDDXX, streng monoton) und `$plugin->release` |
| 19 | version_semver | SUGGESTED | Met | Releases `2.0.0`, `2.1.0` (SemVer); zusätzlich Moodle-Build-Nummer |
| 20 | version_tags | SUGGESTED | Met | Tag `v2.0.0`; Zuordnung `docs/dev/release-tags.md` |
| 21 | release_notes | MUST | Met | `CHANGELOG.md` (je Stand); Release-Text von `release-artefact.yml` |
| 22 | release_notes_vulns | MUST | N/A | Bisher keine öffentlich bekannte Laufzeit-Schwachstelle mit CVE in mod_elang 2.x (`docs/dev/release-tags.md`, Schwachstellen-Historie). Prozess für künftige: `SECURITY.md` („Disclosure": CHANGELOG „Security" + Advisory). |

## Reporting (8)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 23 | report_process | MUST | Met | `README.md`, `CONTRIBUTING.md`: GitHub Issues |
| 24 | report_tracker | SHOULD | Met | GitHub Issues |
| 25 | report_responses | MUST | **Owner** | Verlangt: Mehrheit der Fehlerberichte der letzten 2–12 Monate beantwortet. Aus der Sandbox nicht lesbar (Issue-Zugriff gesperrt). Owner prüft die Issue-Liste und bestätigt. |
| 26 | enhancement_responses | SHOULD | **Owner** | wie 25 für Feature-Vorschläge |
| 27 | report_archive | MUST | Met | GitHub Issues sind öffentlich archiviert und durchsuchbar |
| 28 | vulnerability_report_process | MUST | Met | `SECURITY.md` |
| 29 | vulnerability_report_private | MUST | Met | GitHub Private Vulnerability Reporting (aktiv, Owner-Nachweis frühere Runde), Link in `SECURITY.md` |
| 30 | vulnerability_report_response | MUST | **Owner** / N/A | Erstreaktion ≤ 14 Tage in den letzten 6 Monaten. Sind keine Meldungen eingegangen: N/A – Owner bestätigt den Eingang (Security → Advisories). Zielzeit in `SECURITY.md`: Owner-Bestätigung ausstehend. |

## Quality (13)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 31 | build | MUST | Met | `build.mjs`/`npm run build` (Editor-Bundle), Moodles Grunt (`amd/build`), `git archive` (Release); `docs/dev/generated-assets.md`, `js/vendor/react/readme_moodle.txt` |
| 32 | build_common_tools | SUGGESTED | Met | npm, esbuild, Grunt, git |
| 33 | build_floss_tools | SHOULD | Met | ausschließlich FLOSS-Werkzeuge |
| 34 | test | MUST | Met | PHPUnit, Behat, Jest, Playwright; `docs/dev/ci-gates.md` |
| 35 | test_invocation | SHOULD | Met | Standardaufrufe: `vendor/bin/phpunit`, `vendor/bin/behat`, `npm test` (`docs/dev/ci-gates.md`, „Wie man den Nachweis führt") |
| 36 | test_most | SUGGESTED | Met | Blockierende Coverage-Gates je Scope (#49), ≥ 98 % Zeilen / ≥ 95 % Branches für `php`, `php_entry`, `amd`, `ts`. Branches = jede Entscheidung mit beiden Ausgängen und seit 0805 jeder kurzschließende Operand (`&&`/`||`), gezählt über alle produktiven Dateien einschließlich nie geladener (mit 0); kein Ausgang ist ausgeschlossen außer einzeln in `tests/coverage/branch_exclusions.json` (Stand: 0 PHP-Ausgänge, 10 TypeScript-Hinweise). Begründung und Abgleich roh/Gate: `docs/dev/coverage.md` §2, §3, §11.1; letzte Teilmessung `php` 95,47 % Branches (§11.2). **Endzahlen (kanonischer Lauf, Produktionscode `a764591`, `coverage.md` §10.0): `php` 98,94 % Zeilen / 95,95 % Branches, `php_entry` 100,00 % / 98,54 %, `amd` 99,86 % / 99,47 %, `ts` 100,00 % / 100,00 %; alle kritischen Module ≥ 99,19 % / ≥ 97,06 %; Diff-Gate gegen `c8a15d2` 99,22 %; Gate PASS.** |
| 37 | test_continuous_integration | SUGGESTED | Met | GitHub Actions bei jedem Push/PR (`moodle-ci.yml`, `moodle-release.yml`, `playwright.yml`, `migration-v1.yml`, `supply-chain.yml`) |
| 38 | test_policy | MUST | Met | `CONTRIBUTING.md` Punkt 3 (Tests für neue Funktion, Regressionstest für Fehler) |
| 39 | tests_are_added | MUST | Met | z. B. Commits `bb917f6` (#43: 6 von 15 Dateien Tests), `4005d0c` (#36/#37: 11 von 59), `c8a15d2` (3 von 44) |
| 40 | tests_documented_added | SUGGESTED | Met | `CONTRIBUTING.md` Punkt 3 |
| 41 | warnings | MUST | Met | phpcs `--warning-severity=1`/`--max-warnings 0`, PHPMD, ESLint/Stylelint (`--max-lint-warnings=0`), `tsc --noEmit`, actionlint+shellcheck |
| 42 | warnings_fixed | MUST | Met | Warnungen sind blockierend (`docs/dev/ci-gates.md`); PHPMD-Baseline nur geprüfte Altbefunde, neue scheitern |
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
| 55 | delivery_mitm | MUST | Met | Auslieferung über HTTPS (GitHub Releases, Moodle-Verzeichnis); ab dem nächsten Release Sigstore-Signatur + Attestierung (`SECURITY.md`, „Verifying a release") |
| 56 | delivery_unsigned | MUST | Met | Hashes nur über HTTPS bzw. als signierte Assets; kein Abruf über HTTP |
| 57 | vulnerabilities_fixed_60_days | MUST | Met | osv-scanner über alle Lockfiles grün; ausgelieferte Laufzeit (`npm audit --omit=dev`) 0 Befunde; die einzige Ausnahme (glob, moderat, nur Testwerkzeug, Ablauf 2027-03-31) betrifft keine ausgelieferte Software (`.github/osv-scanner.toml`) |
| 58 | vulnerabilities_critical_fixed | SHOULD | Met | kritische Befunde der Dev-Toolchain (handlebars, cross-spawn) am 09.12.2026 per Lockfile-Update behoben, wöchentlicher SCA-Lauf |
| 59 | no_leaked_credentials | MUST | Met | gitleaks über die gesamte Historie: keine Credentials (7 geprüfte Fehlalarme, `docs/dev/ci-security-policy.md` §7); läuft bei jedem Push |

## Analysis (8)

| # | Kriterium | Stufe | Status | Beleg / Begründung |
|---|---|---|---|---|
| 60 | static_analysis | MUST | Met | phpcs (Moodle), PHPMD, PHPCompatibility, ESLint, `tsc`, actionlint/shellcheck bei jedem Push; PHPStan/Psalm/Semgrep: #54 |
| 61 | static_analysis_common_vulnerabilities | SUGGESTED | Met | Psalm-Taint-Lauf und Semgrep-Regeln für SQL, XSS und URL mit positiven/negativen Fixtures, blockierend im Gate (#54); `docs/dev/sast.md` |
| 62 | static_analysis_fixed | MUST | Met | blockierende Gates: jeder neue Befund lässt CI scheitern; Bewertung der SAST-Befunde: #54 DoD-PASS |
| 63 | static_analysis_often | SUGGESTED | Met | bei jedem Push und PR |
| 64 | dynamic_analysis | SUGGESTED | Met | PHPUnit/Behat/Playwright inkl. axe gegen echte Moodle-Instanzen; Fehlerinjektion/Last #52; qualifizierende Branch-Abdeckung (#49, Kriterien wie test_most, Messverfahren `docs/dev/coverage.md` §3) und Mutationstests der kritischen Module (Infection/Stryker, ≥ 90 % über nicht äquivalente Mutanten, jeder Überlebende geprüft-äquivalent in `mutation_equivalents.json`/`stryker_equivalents.json` oder durch Test getötet). Befundbehandlung: Überlebende und ungedeckte Operanden führten zu Tests (`coverage.md` §10, §11.2); Zahlen des Freeze-Laufs (Produktionscode `a764591`, `coverage.md` §10.0): **Infection MSI über nicht äquivalente Mutanten 100 % in `attempt`, `media_policy`, `version_manager`, `v1_decommission` (alle Mutanten 89,57 / 85,25 / 88,68 / 91,32 %), Stryker Editor 100 % (93,18 %), Player 100 % (94,41 %); Befunde des Laufs (Gate-Unterschreitung V1-Modul, 25 nicht äquivalente PHP- und 3 Player-Überlebende, veraltete Behat-Szenarien) durch Tests behoben.** |
| 65 | dynamic_analysis_unsafe | SUGGESTED | N/A | PHP und TypeScript sind speichersicher |
| 66 | dynamic_analysis_enable_assertions | SUGGESTED | Met | Tests laufen mit Moodle-Debug `DEVELOPER` (32767); Migration ohne Filter (`ci-gates.md`); Jest/PHPUnit-Assertions |
| 67 | dynamic_analysis_fixed | MUST | Met | rote Testläufe blockieren Merge und Release (Release-Gate, Ruleset) |

## Zusammenfassung

| Status | Anzahl |
|---|---|
| Met | 56 |
| N/A mit Begründung | 6 (22, 49, 52, 53, 54, 65) |
| Owner-Bestätigung erforderlich | 5 (25, 26, 30, 44, 45) |
| **Summe** | **67** |

(Kriterium 30 ist je nach Eingang von Meldungen N/A oder Owner; es ist in der
Owner-Zeile gezählt, nicht doppelt.) Alle MUST-Kriterien außer den
Owner-Feldern 25, 30, 44, 45 sind mit Repository-Belegen erfüllt oder begründet
N/A. Der Badge-Status selbst entsteht erst durch die Antworten des Owners auf
bestpractices.dev und wird hier nicht behauptet.
