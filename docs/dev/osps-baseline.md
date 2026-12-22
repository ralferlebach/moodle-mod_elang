# OpenSSF OSPS Baseline – Level 1 (24) und Level 2 (19): Matrix mit Belegen

Nachweis zu #55 AK-BL1/DoD-BL1 und DoD-BL2 (mit Bezügen zu #47 und #51).

**Kriterienfassung:** v2026.08.28, wie im Projektformular von bestpractices.dev
(Projekt 17713). Die Kriterien-IDs und ihre Zuordnung zu Level 1 (24) und
Level 2 (19) sind gegen <https://baseline.openssf.org/versions/2026-08-28>
abgeglichen (abgerufen 16.12.2026): alle 43 IDs stimmen mit dieser Matrix
überein, keine fehlt, keine ist hinzugekommen. Die Kurzformen unten sind
sinngemäß; maßgeblich ist der Wortlaut dort. Die frühere Owner-Liste zitierte
teils die Fassung 2025-10-10; wo sich Wortlaute unterscheiden, gilt v2026.08.28.

**Stand (22.12.2026, Lieferung 2026122201).** Geprüft ist PR #59
(`development` → `main`) auf Head `f3e65dc548b60510b417997edcb7753b6835ae19`,
Test-Merge `58794f4`: 40/40 Pflichtchecks grün (Läufe in
`docs/dev/openssf-passing.md` „Stand“). `main` steht auf `6cc2217`:
`SECURITY.md`, `CONTRIBUTING.md`, `GOVERNANCE.md` und die neuen Workflows sind
dort **noch nicht** enthalten. Ein signiertes Release, die main-CI und
Scorecard sind **nicht ausgeführt**. Owner-Bestätigung vom 22.12.2026 (#55):
alleiniger Maintainer mit sensiblen Zugängen; Erstreaktion auf
Schwachstellenmeldungen höchstens 7 Kalendertage; koordinierte Offenlegung
ohne feste maximale Embargofrist; keine externen Meldungen im Zeitraum
22.06.–22.12.2026.

Level 3 gehört nicht zum Auftrag; es wird keine Level-3-Konformität und keine
Zertifizierung behauptet.

Status: **Met** – belegt (Datei auf `development` oder ausgeführter Lauf bzw.
akzeptierter Owner-Nachweis) · **Met (dev)** – belegt auf `development`, auf dem
Default-Branch `main` erst nach der regulären Übernahme sichtbar · **Unmet** –
nicht erfüllt, mit Grund · **Owner** – Owner-Entscheidung/-Bestätigung nötig.
Kein Badge-Status wird behauptet.

## Baseline Level 1 (24)

| # | ID | Anforderung (Kurzform) | Status | Beleg |
|---|---|---|---|---|
| 1 | OSPS-AC-01.01 | MFA für sensiblen Repository-Zugang | Met | Owner-Nachweis (MFA) aus früherer Runde, akzeptiert; nicht erneut anzufordern |
| 2 | OSPS-AC-02.01 | neue Collaborators: manuelle Rechte bzw. niedrigste Rolle | Met | GitHub verlangt bei jeder Einladung die manuelle Wahl der Rolle; Richtlinie `GOVERNANCE.md` „Access to sensitive resources“. Owner-Bestätigung 22.12.2026 (#55): keine weitere Person mit Schreib- oder Adminrechten |
| 3 | OSPS-AC-03.01 | keine direkten Commits auf den Primärzweig | Met | aktives Ruleset „Protect main“ (ID 28971716, per GitHub-API bestätigt, #51 Ergänzung BL1): PR-Pflicht, keine Bypass-Akteure. Vorlage `docs/dev/rulesets/main-branch.json` |
| 4 | OSPS-AC-03.02 | Löschen des Primärzweigs nur mit Bestätigung | Met | dasselbe Ruleset: Deletion- und Force-Push-Schutz |
| 5 | OSPS-BR-01.01 | nicht vertrauenswürdige Metadaten in CI/CD bereinigen/validieren | Met | `check-workflow-security.py` (Regel `injection`) + Fixtures, grün im Job „Workflow security“ von [Supply chain 51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725); Inventar `docs/dev/workflow-inventory.md`; Validierung `resolve-release-ref.sh`, `load-site.sh` |
| 6 | OSPS-BR-01.03 | nicht vertrauenswürdiger Code ohne Zugriff auf privilegierte Credentials | Met | kein `pull_request_target`; `persist-credentials: false`; Schreibrechte/OIDC nur in Jobs ohne Repository-Code (`ci-security-policy.md` §2); Fixtures `trigger`, `credentials`, `cache` im selben Lauf |
| 7 | OSPS-BR-03.01 | offizielle URIs nur verschlüsselt | Met | github.com, bestpractices.dev, Moodle-Plugin-Verzeichnis: HTTPS |
| 8 | OSPS-BR-03.02 | Distributionskanäle gegen MITM geschützt | Met | HTTPS (GitHub, Moodle-Plugin-Verzeichnis). Die Sigstore-Signatur ist implementiert, aber noch an keinem veröffentlichten Release ausgeführt; „Met“ stützt sich bis dahin allein auf HTTPS |
| 9 | OSPS-BR-07.01 | keine unverschlüsselten Secrets in der Versionsverwaltung | Met | gitleaks über die volle Historie bei jedem Push und PR, grün im Job „Secret scan“ von [51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725); Fehlalarme begründet (`ci-security-policy.md` §7) |
| 10 | OSPS-DO-01.01 | Nutzerdokumentation der Grundfunktionen | Met | `README.md` |
| 11 | OSPS-DO-02.01 | Anleitung zum Melden von Fehlern | Met | `README.md` „Bug and problem reports“; zusätzlich `CONTRIBUTING.md` (dev) |
| 12 | OSPS-GV-02.01 | öffentliche Diskussion von Änderungen und Nutzungsproblemen | Met | GitHub Issues/PRs |
| 13 | OSPS-GV-03.01 | Beitragsprozess dokumentiert | Met (dev) | `CONTRIBUTING.md` |
| 14 | OSPS-LE-02.01 | Quellcode-Lizenz OSI/FSF | Met | GPL-3.0-or-later (`LICENSE`) |
| 15 | OSPS-LE-02.02 | Lizenz der Release-Assets OSI/FSF | Met | dasselbe; `thirdpartylibs.xml` (React/ReactDOM/Scheduler MIT) |
| 16 | OSPS-LE-03.01 | Lizenz in LICENSE/COPYING im Repository | Met | `LICENSE` |
| 17 | OSPS-LE-03.02 | Lizenz bei den Release-Assets | Met | `LICENSE` im ZIP; Pflichtdatei-Prüfung in `release-artefact.yml`, im manuellen ZIP-Lauf [48148418190](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48148418190) ausgeführt (Teststand, kein veröffentlichtes Release) |
| 18 | OSPS-QA-01.01 | Repository öffentlich unter statischer URL | Met | <https://github.com/ralferlebach/moodle-mod_elang> |
| 19 | OSPS-QA-01.02 | VCS protokolliert Änderungen, Autoren, Zeitpunkte | Met | Git |
| 20 | OSPS-QA-02.01 | Liste der direkten Abhängigkeiten | Met | `package.json`/`package-lock.json`, `tests/playwright/package*.json`, `thirdpartylibs.xml`; das Plugin selbst hat keine PHP-Abhängigkeit, Composer-Manifeste gibt es nur für exportierte Entwicklungswerkzeuge (`tools/`), von der SCA geprüft; SBOM je Release |
| 21 | OSPS-QA-04.01 | bei mehreren Repositories: Codebasen dokumentiert | Met | ein Repository; Version 1 liegt in Branches desselben Repositorys, beschrieben in `README.md` „Provenance“ und `docs/dev/v1-legacy-exit.md` |
| 22 | OSPS-QA-05.01 | keine generierten ausführbaren Artefakte im VCS | **Unmet** (begründete Abweichung) | `amd/build/*.min.js` und `js/vendor/react/editor.bundle.js` sind von Moodle für Git-Installationen verlangt; Reproduzierbarkeit bei jedem Push belegt (`docs/dev/generated-assets.md`). Ein konformer Weg, der Git-Installationen nicht beschädigt, ist nicht nachgewiesen; daher Unmet, keine zusätzliche Release-Sperre |
| 23 | OSPS-QA-05.02 | keine nicht reviewbaren Binärartefakte | Met | keine ausführbaren Binärdateien; Testvideos/PNG sind keine Programme und nicht im Release (`generated-assets.md`) |
| 24 | OSPS-VM-02.01 | Sicherheitskontakte dokumentiert | Met (dev) | `SECURITY.md` (privater Meldeweg über GitHub Private Vulnerability Reporting, aktiv laut Owner-Nachweis) |

**Level 1:** 23 Met (davon 2 nur auf `development`: #13, #24), 1 Unmet
(#22, QA-05.01). Owner-Formular: Stand dort zuletzt 20/24 (Export
08.12.2026), Deltas nicht verifiziert.

## Baseline Level 2 (19)

| # | ID | Anforderung (Kurzform) | Status | Beleg |
|---|---|---|---|---|
| 1 | OSPS-AC-04.01 | CI-Aufgaben ohne Rechteangabe erhalten die niedrigsten Rechte | Met | Repository-Default-Token read-only (Owner-Nachweis, #51 Ergänzung BL1, akzeptiert); zusätzlich lesendes Top-Level-`permissions` in jedem Workflow (Regel `permissions`, grün in [51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725)) |
| 2 | OSPS-BR-02.01 | eindeutige Versionskennung je Release | Met | `version.php` (`version`, `release`); Tag `v<release>` wird im Release-Workflow gegen `release` geprüft |
| 3 | OSPS-BR-04.01 | Änderungsprotokoll mit funktionalen und Sicherheitsänderungen | Met | `CHANGELOG.md` (Abschnitte „Security“) |
| 4 | OSPS-BR-05.01 | Abhängigkeiten über Standardwerkzeuge | Met | `npm ci` aus Lockfiles; Werkzeuge über Composer mit Lockfile |
| 5 | OSPS-BR-06.01 | Releases signiert oder signiertes Manifest | **Unmet** (implementiert, Release-Nachweis offen) | `.github/workflows/release-artefact.yml` Job `release` (Tag-Läufe): Sigstore-keyless-Signaturen für ZIP, SBOM und Reportmanifest, Build-Provenance- und SBOM-Attestierung, eigene Verifikation (`cosign verify-blob`, `gh attestation verify --signer-workflow`) und Gegenprobe an einer manipulierten Kopie vor der Veröffentlichung; Prüflogik offline belegt (`test-release-signature.sh`). Noch kein signiertes Release veröffentlicht; v2.0.0 hat nur eine SHA-256-Prüfsumme. Met erst, wenn die Signatur am veröffentlichten 2.1.0 unabhängig verifiziert ist (`docs/dev/release-policy.md` Schritt 10) |
| 6 | OSPS-DO-06.01 | Auswahl, Bezug und Verfolgung von Abhängigkeiten dokumentiert | Met | `docs/dev/dependencies.md`, `.github/dependabot.yml`, `.github/osv-scanner.toml` |
| 7 | OSPS-DO-07.01 | Build der Software und Abhängigkeiten dokumentiert | Met | `js/vendor/react/readme_moodle.txt`, `docs/dev/generated-assets.md`, `docs/dev/moodle-test-environment-setup.md`, `docs/dev/release-policy.md`; Build in CI reproduziert (Job „Reproducible build and SBOM“, [51038021725](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021725)) |
| 8 | OSPS-GV-01.01 | Personen mit Zugang zu sensiblen Ressourcen gelistet | Met (dev) | `GOVERNANCE.md` „Access to sensitive resources“ (Personen) und „Technical access“ (Identitäten ohne Person); Owner-Bestätigung 22.12.2026 (#55): alleiniger Maintainer mit sensiblen Zugängen |
| 9 | OSPS-GV-01.02 | Rollen und Verantwortlichkeiten beschrieben | Met (dev) | `GOVERNANCE.md` „Roles“ |
| 10 | OSPS-GV-03.02 | Beitragsleitfaden mit Annahmekriterien | Met (dev) | [`CONTRIBUTING.md`](https://github.com/ralferlebach/moodle-mod_elang/blob/f3e65dc548b60510b417997edcb7753b6835ae19/CONTRIBUTING.md) „Requirements for an acceptable contribution“ auf `development`; auf `main` erst nach dem Merge |
| 11 | OSPS-LE-01.01 | rechtliche Bestätigung je Commit (z. B. DCO) | **Unmet** | keine DCO-Pflicht eingeführt (Auftrag: nicht ungefragt); GitHub ToS D.6 gilt als Plattformregel, ist aber keine Bestätigung je Commit. Optionale Owner-Entscheidung (`GOVERNANCE.md`) |
| 12 | OSPS-QA-03.01 | Statuschecks vor Merge auf den Primärzweig | Met (Konfiguration), Wirkung am finalen Merge offen | Rulesets „Protect main“ (28971716) und „Preparation to merge to main“ (30116136) laut akzeptierten Owner-Exporten: 40 Required Checks = Pflichtliste `.github/release-gate-required.tsv`, strikt, 0 Bypass-Akteure. Am PR #59 erscheinen alle 40 Checks unter diesen Namen und sind grün. Die Wirkung beim finalen Merge (strict up to date, keine Umgehung) ist #51 AK-BL2-2 |
| 13 | OSPS-QA-06.01 | CI führt vor Annahme mindestens eine Testsuite aus | Met | PHPUnit/Behat/Jest/Playwright bei jedem Push und PR (`docs/dev/ci-gates.md`); am PR #59 als Pflichtchecks ausgeführt ([51038021924](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021924), [51038021782](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021782), [51038021640](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/51038021640)) |
| 14 | OSPS-SA-01.01 | Design-Dokumentation: Aktionen und Akteure | Met | `docs/dev/capabilities.md`, `docs/dev/write-entry-points.md`, `docs/dev/authorization-matrix.md`, `docs/dev/external-interfaces.md` (#47 abgenommen) |
| 15 | OSPS-SA-02.01 | alle externen Softwareschnittstellen dokumentiert | Met (dev) | `docs/dev/external-interfaces.md` (#56) für 2.1.0; die veröffentlichte 2.0.0 enthält die Referenz nicht |
| 16 | OSPS-SA-03.01 | Sicherheitsbewertung der wahrscheinlichsten/folgenreichsten Probleme | Met | Anwendung: `docs/dev/security-review.md`, Autorisierungs-/Privacy-Matrix (#47 abgenommen); Lieferkette/CI: `docs/dev/ci-security-policy.md`, `docs/dev/workflow-inventory.md` |
| 17 | OSPS-VM-01.01 | CVD-Richtlinie mit klarer Reaktionsfrist | Met (dev) | `SECURITY.md` „What happens after you report“: Erstreaktion innerhalb von 7 Kalendertagen, Triage, Fix, Release, Advisory, koordinierte Offenlegung in Abstimmung mit dem Meldenden; keine feste maximale Embargofrist (Owner-Bestätigung 22.12.2026, #55) |
| 18 | OSPS-VM-03.01 | privater Meldekanal | Met | GitHub Private Vulnerability Reporting (aktiv, Owner-Nachweis), Link in `SECURITY.md` |
| 19 | OSPS-VM-04.01 | Schwachstellendaten öffentlich | Met | Advisory-Seite des Repositorys (bisher keine Advisories), `CHANGELOG.md` „Security“, `docs/dev/release-tags.md` „Schwachstellen-Historie“; keine privaten Meldungen im Zeitraum 22.06.–22.12.2026 (Owner) |

**Level 2:** 17 Met (davon 5 nur auf `development`: #8, #9, #10, #15, #17;
bei #12 ist die Wirkung beim finalen Merge offen), 2 Unmet: BR-06.01 bis zum
unabhängig verifizierten signierten Release, LE-01.01 (keine DCO-Pflicht, vom
Owner nicht beauftragt). Formularstand zuletzt 9/19 (Export 08.12.2026),
nicht erneut verifiziert.

Owner-Schritte, die mehrere Zeilen betreffen: `docs/dev/release-policy.md`
„Freigabe-Reihenfolge“ und `docs/dev/ci-security-policy.md` §4.
