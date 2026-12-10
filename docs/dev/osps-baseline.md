# OpenSSF OSPS Baseline – Level 1 (24) und Level 2 (19): Matrix mit Belegen

Nachweis zu #55 AK-BL1/DoD-BL1 und DoD-BL2 (mit Bezügen zu #47 und #51).
Kriterien-IDs wie im Baseline-Formular von bestpractices.dev (Projekt 17713).
Status: **Met** – im Repository belegt · **Extern** – Repository-Seite
vollständig vorbereitet, wirksam erst nach einem Owner-Schritt auf GitHub
(genannt) · **Owner** – Owner-Entscheidung/-Bestätigung nötig · **Abh.** – Beleg
aus anderem Issue dieser Runde · **Abweichung** – bewusst, normativ begründet.
Kein Badge-Status wird behauptet.

## Baseline Level 1 (24)

| # | ID | Anforderung (Kurzform) | Status | Beleg |
|---|---|---|---|---|
| 1 | osps_ac_01_01 | MFA für sensiblen Repository-Zugang | Met | Owner-Nachweis (MFA) aus früherer Runde; laut Mandat §8 nicht erneut zu belegen |
| 2 | osps_ac_02_01 | neue Collaborators: manuelle Rechte bzw. niedrigste Rolle | Met (Richtlinie) / Owner | `GOVERNANCE.md` „Access to sensitive resources"; Liste der tatsächlichen Collaborators: Owner-Bestätigung |
| 3 | osps_ac_03_01 | keine direkten Commits auf den Primärzweig | Extern | `docs/dev/rulesets/main-branch.json` (PR-Pflicht, keine Force-Pushes); Owner: Ruleset importieren (`ci-security-policy.md` §4) |
| 4 | osps_ac_03_02 | Löschen des Primärzweigs nur mit Bestätigung | Extern | Regel `deletion` im selben Ruleset |
| 5 | osps_br_01_01 | nicht vertrauenswürdige Metadaten in CI/CD bereinigen/validieren | Met | `check-workflow-security.py` (Regel `injection`) + Fixtures; Inventar `docs/dev/workflow-inventory.md`; Validierung `resolve-release-ref.sh`, `load-site.sh` |
| 6 | osps_br_01_03 | nicht vertrauenswürdiger Code ohne Zugriff auf privilegierte Credentials | Met | kein `pull_request_target`; `persist-credentials: false`; Schreibrechte/OIDC nur in Jobs ohne Repository-Code (`ci-security-policy.md` §2); Fixtures `trigger`, `credentials`, `cache` |
| 7 | osps_br_03_01 | offizielle URIs nur verschlüsselt | Met | github.com, bestpractices.dev, scorecard.dev, Moodle-Verzeichnis: HTTPS |
| 8 | osps_br_03_02 | Distributionskanäle gegen MITM geschützt | Met | HTTPS; ab nächstem Release Sigstore-Signatur + Attestierung (`SECURITY.md`) |
| 9 | osps_br_07_01 | keine unverschlüsselten Secrets in der Versionsverwaltung | Met | gitleaks über die volle Historie bei jedem Push (`supply-chain.yml`), lokaler Volllauf ohne Credential-Fund (`ci-security-policy.md` §7) |
| 10 | osps_do_01_01 | Nutzerdokumentation der Grundfunktionen | Met | `README.md` |
| 11 | osps_do_02_01 | Anleitung zum Melden von Fehlern | Met | `README.md` „Bug and problem reports", `CONTRIBUTING.md` |
| 12 | osps_gv_02_01 | öffentliche Diskussion von Änderungen und Nutzungsproblemen | Met | GitHub Issues/PRs |
| 13 | osps_gv_03_01 | Beitragsprozess dokumentiert | Met | `CONTRIBUTING.md` |
| 14 | osps_le_02_01 | Quellcode-Lizenz OSI/FSF | Met | GPL-3.0-or-later (`LICENSE`) |
| 15 | osps_le_02_02 | Lizenz der Release-Assets OSI/FSF | Met | dasselbe; `thirdpartylibs.xml` (React/ReactDOM/Scheduler MIT) |
| 16 | osps_le_03_01 | Lizenz in LICENSE/COPYING im Repository | Met | `LICENSE` |
| 17 | osps_le_03_02 | Lizenz bei den Release-Assets | Met | `LICENSE` im ZIP – Pflichtdatei-Prüfung in `release-artefact.yml` („Refuse to publish without the files a site needs") |
| 18 | osps_qa_01_01 | Repository öffentlich unter statischer URL | Met | <https://github.com/ralferlebach/moodle-mod_elang> |
| 19 | osps_qa_01_02 | VCS protokolliert Änderungen, Autoren, Zeitpunkte | Met | Git |
| 20 | osps_qa_02_01 | Liste der direkten Abhängigkeiten | Met | `package.json`/`package-lock.json`, `tests/playwright/package*.json`, `thirdpartylibs.xml`; PHP: keine (kein `composer.json`, in SCA-Job geprüft); SBOM je Release |
| 21 | osps_qa_04_01 | bei mehreren Repositories: Codebasen dokumentiert | Met | ein Repository; Version 1 liegt in Branches desselben Repositorys (`Version-1.3.5-(installable)`), beschrieben in `README.md` „Provenance" und `docs/dev/v1-legacy-exit.md` |
| 22 | osps_qa_05_01 | keine generierten ausführbaren Artefakte im VCS | Abweichung | `amd/build/*.min.js` und `js/vendor/react/editor.bundle.js`: von Moodle verlangt; Reproduzierbarkeit bei jedem Push bewiesen – `docs/dev/generated-assets.md` |
| 23 | osps_qa_05_02 | keine nicht reviewbaren Binärartefakte | Met | keine ausführbaren Binärdateien; Testvideos/PNG nicht ausführbar, Videos nicht im Release (`generated-assets.md`) |
| 24 | osps_vm_02_01 | Sicherheitskontakte dokumentiert | Met | `SECURITY.md` (privater Meldeweg) |

## Baseline Level 2 (19)

| # | ID | Anforderung (Kurzform) | Status | Beleg |
|---|---|---|---|---|
| 1 | osps_ac_04_01 | CI-Aufgaben ohne Rechteangabe erhalten die niedrigsten Rechte | Met / Extern | jeder Workflow mit lesendem Top-Level-`permissions` (Regel `permissions`, nach Integration des Patches für `moodle-ci.yml`); Owner: Settings → Actions → *Workflow permissions: Read repository contents* bestätigen |
| 2 | osps_br_02_01 | eindeutige Versionskennung je Release | Met | `version.php` (`version`, `release`); Tag `v<release>` wird gegen `release` geprüft |
| 3 | osps_br_04_01 | Änderungsprotokoll mit funktionalen und Sicherheitsänderungen | Met | `CHANGELOG.md` (Abschnitte „Security") |
| 4 | osps_br_05_01 | Abhängigkeiten über Standardwerkzeuge | Met | `npm ci` aus Lockfiles; Moodle-Abhängigkeiten über Moodle/Composer in CI |
| 5 | osps_br_06_01 | Releases signiert oder signiertes Manifest | Extern | `release-artefact.yml` Job `release`: Sigstore keyless + Attestierung + Selbstprüfung inkl. manipulierter Kopie; Prüflogik offline belegt (`test-release-signature.sh`). Wirksam mit dem ersten Tag-Lauf (Owner). v2.0.0 ist unsigniert. |
| 6 | osps_do_06_01 | Auswahl, Bezug und Verfolgung von Abhängigkeiten dokumentiert | Met | `docs/dev/dependencies.md`, `.github/dependabot.yml`, `.github/osv-scanner.toml` |
| 7 | osps_do_07_01 | Build der Software und Abhängigkeiten dokumentiert | Met | `js/vendor/react/readme_moodle.txt`, `docs/dev/generated-assets.md`, `docs/dev/moodle-test-environment-setup.md`, `docs/dev/release-policy.md` |
| 8 | osps_gv_01_01 | Personen mit Zugang zu sensiblen Ressourcen gelistet | Met | `GOVERNANCE.md` „Access to sensitive resources" |
| 9 | osps_gv_01_02 | Rollen und Verantwortlichkeiten beschrieben | Met | `GOVERNANCE.md` „Roles" |
| 10 | osps_gv_03_02 | Beitragsleitfaden mit Annahmekriterien | Met | `CONTRIBUTING.md` „Requirements" |
| 11 | osps_le_01_01 | rechtliche Bestätigung je Commit (z. B. DCO) | **Owner** | offene Owner-Entscheidung (`GOVERNANCE.md`); bis dahin nicht erfüllt |
| 12 | osps_qa_03_01 | Statuschecks vor Merge auf den Primärzweig | Extern | Ruleset `main-branch.json` (Required Checks = alle Pflicht-Jobs der Release-Gate-Spec, strict); Owner: importieren |
| 13 | osps_qa_06_01 | CI führt vor Annahme mindestens eine Testsuite aus | Met | PHPUnit/Behat/Jest/Playwright bei jedem PR (`docs/dev/ci-gates.md`) |
| 14 | osps_sa_01_01 | Design-Dokumentation: Aktionen und Akteure | Met / Abh. | `docs/dev/capabilities.md`, `docs/dev/write-entry-points.md`, `docs/dev/external-interfaces.md`; Bedrohungsmodell/Autorisierungsmatrix #47 (Agent sec) |
| 15 | osps_sa_02_01 | alle externen Softwareschnittstellen dokumentiert | Met | `docs/dev/external-interfaces.md` (#56) |
| 16 | osps_sa_03_01 | Sicherheitsbewertung der wahrscheinlichsten/folgenreichsten Probleme | Abh. | Anwendung: #47 Threat Model (Agent sec); Lieferkette/CI: `docs/dev/ci-security-policy.md`, `docs/dev/workflow-inventory.md` |
| 17 | osps_vm_01_01 | CVD-Richtlinie mit Reaktionsfrist | Met / **Owner** | `SECURITY.md` (Triage, Fix, Release, Advisory, Embargo); Reaktionsfrist: Owner-Bestätigung ausstehend |
| 18 | osps_vm_03_01 | privater Meldekanal | Met | GitHub Private Vulnerability Reporting (`SECURITY.md`) |
| 19 | osps_vm_04_01 | Schwachstellendaten öffentlich | Met | GitHub Security Advisories (Prozess `SECURITY.md`), `CHANGELOG.md` „Security", `docs/dev/release-tags.md` „Schwachstellen-Historie" |

Owner-Schritte, die mehrere Zeilen betreffen, gebündelt in
`docs/dev/ci-security-policy.md` §4.
