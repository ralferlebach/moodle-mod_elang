# CI-/Supply-Chain-Sicherheitsrichtlinie

Verbindliche Regeln für Workflows, Abhängigkeiten, Build und Release von
mod_elang (#51 AK3/AK4, AK-BL1, AK-BL2, AK-BL2-1, AK-BL2-2, AK-PASS; #55 AK3/AK4).
Was hier steht, wird – soweit maschinell prüfbar – von
`.github/scripts/check-workflow-security.py` bei **jedem Push und Pull Request**
erzwungen (Job *Workflow security* in `supply-chain.yml`); jede Regel hat eine
isolierte Negativ-Fixture in `.github/scripts/test-workflow-security.sh`.

Inventar aller Workflows (Trigger, Rechte, Secrets, Datenflüsse in Senken):
`docs/dev/workflow-inventory.md`.

## 1. Regeln für Workflows

| Regel | Inhalt | Prüfung |
|---|---|---|
| **pin** | Jede fremde Action ist auf einen 40-stelligen Commit-SHA festgelegt, mit Kommentar `# vX.Y.Z` (welches Release der SHA ist). Tags und Branches sind veränderlich, ein SHA nicht. SHAs werden aus `git ls-remote https://github.com/<owner>/<action> refs/tags/<tag>` (bei annotierten Tags `^{}`) bestimmt. Heruntergeladene Werkzeuge (actionlint, osv-scanner, gitleaks) werden mit fester Version **und** fest eingetragener SHA-256 geprüft; npm-Werkzeuge nur über ein Lockfile (`.github/sbom/package-lock.json`, `npm ci --ignore-scripts`). | `pin` |
| **permissions** | Jeder Workflow deklariert `permissions:` auf oberster Ebene, dort höchstens lesend. Schreibrechte und `id-token: write` werden **pro Job** vergeben, nur wo nötig. | `permissions` |
| **injection** | In `run:` (und `actions/github-script` `script:`) dürfen in `${{ }}` nur `matrix.*`, `needs.<job>.result`, `job.status`, `steps.<id>.outcome/conclusion`, `runner.*`, feste `github.*`-Kennungen (`sha`, `repository`, `run_id`, …) und `env.<NAME>` für literal gesetzte Workflow-Variablen stehen. `github.event.*`, `github.head_ref`, `inputs.*`, `steps.*.outputs.*`, `needs.*.outputs.*`, `secrets.*` gehen **immer über `env:`** und werden als `"$VAR"` benutzt – nie in Shell-Quelltext gespleißt. Werte, die zu Dateinamen oder Refs werden, prüft das Skript zusätzlich gegen ein Muster (`resolve-release-ref.sh`, Release-Name in `release-artefact.yml`). | `injection` |
| **trigger** | Kein `pull_request_target`. Ein `workflow_run`-Workflow checkt nicht den Code des auslösenden Laufs aus. | `trigger` |
| **credentials** | `actions/checkout` immer mit `persist-credentials: false`: das Token bleibt nicht in `.git/config`, wo spätere Schritte (npm-Skripte, Tests, Moodle) es lesen könnten. | `credentials` |
| **cache** | Kein `actions/cache` und kein `cache:` einer `setup-*`-Action in einem Job mit Schreibrecht oder `id-token: write` (Cache-Poisoning aus einem PR-Lauf erreicht keinen privilegierten Job). | `cache` |
| **runner** | Nur GitHub-gehostete Runner (`ubuntu-24.04`), keine self-hosted Runner: jeder Job beginnt auf einer frischen VM, nichts überlebt zwischen Läufen. | `runner` |
| **pipefail** | Ein `run:` mit `| tee` braucht `set -o pipefail` oder `shell: bash`; kein `\|\| true` an Prüfungen. | `check-workflow-shells.py`, actionlint |

## 2. Isolation privilegierter Credentials, Artefakte, Caches, Runner (AK-BL2)

| Ressource | Wo verfügbar | Isolation |
|---|---|---|
| `GITHUB_TOKEN` mit Schreibrecht | nur `release-artefact.yml` → Job `release` (Tag-Läufe: `contents: write`, `id-token: write`, `attestations: write`) und Job `offer` (`actions: write`, nur Löschen des internen Artefakts); `scorecard.yml` → Job `analysis` (`security-events: write`, `id-token: write`) | Diese Jobs führen keinen Repository-Code, kein `npm` und keinen Cache aus; `release` läuft nur nach grünem Release-Gate und grünen Install-/Upgrade-Jobs. Alle übrigen Jobs aller Workflows haben ein lesendes Token. |
| OIDC-Token (`id-token: write`) | Signieren/Attestieren (`release`), Scorecard-Publikation (`analysis`) | Signier-Identität ist der Workflow an einem Tag, kein Schlüssel einer Person. |
| Coveralls-Upload | `coverage.yml` → Job `publish` (Agent cov): offizielle `coverallsapp/github-action` (SHA-gepinnt) mit dem lesenden `GITHUB_TOKEN`, kein Repo-Secret; nur nach `workflow_run` eines **Push**-Laufs dieses Repositorys | Forks und PRs erreichen den Job nicht. Collector-/Manifestprüfung: #55 AK1/AK8 (cov). Coveralls ist vom Owner aktiviert; der erste echte `main`-Build entsteht nach dem Push (#55 DoD1). |
| `ELANG_LOAD_TOKEN` | nicht angelegt | Externer Lastmodus bleibt bis zur Abnahme von #51 aus (Mandat). |
| Artefakte zwischen Jobs | `intern-pruefpaket` (ZIP, SHA-256, SBOM) | Die SHA-256 wird **einmal** im Build-Job als Job-Output festgehalten; jeder Konsument (Install 4.5/5.3, Upgrade, Release, Offer) vergleicht die empfangene Datei mit diesem Wert, nicht mit der mitgereisten `.sha256`-Datei. Manipulation zwischen Jobs fällt dadurch auf. |
| Caches | Composer-/npm-Caches nur in lesenden Jobs | Regel `cache`. |
| Pull Requests aus Forks | alle `pull_request`-Workflows | Lesendes Token, keine Secrets (GitHub-Standard), kein `pull_request_target`. |

## 3. Abhängigkeiten und Updates (AK4)

- **Keine ungeprüften Upgrades.** Dependabot (`.github/dependabot.yml`) schlägt
  Updates für Actions (SHA + Kommentar), das Editor-`package-lock.json`, die
  Playwright-Suite und das SBOM-Werkzeug **nur als Pull Request gegen
  `development`** vor. Gemergt wird nach grüner Pipeline (inkl. SCA,
  reproduzierbarem Bundle, Workflow-Security) und Review durch den Maintainer
  (`.github/CODEOWNERS`, Ruleset). Kein Auto-Merge.
- Major-Sprünge von React und Jest sind dokumentierte Entscheidungen
  (`docs/dev/dependencies.md`) und in Dependabot ausgenommen.
- `npm ci` überall (Lockfile ist Pflicht, Integritäts-Hashes werden geprüft);
  `npm install` nur bewusst lokal beim Aktualisieren.
- **SCA** (`supply-chain.yml`, Job *Dependency audit (SCA)*, blockierend):
  osv-scanner über alle Lockfiles; `npm audit --omit=dev` für die ausgelieferte
  Laufzeit. Ein Befund wird **kontextbezogen** bewertet: Fix (Update) oder ein
  begründeter, **ablaufender** Eintrag in `.github/osv-scanner.toml` (Grund,
  Erreichbarkeit, `ignoreUntil`). Ausgeliefertes (React/ReactDOM/Scheduler) darf
  nie ausgenommen werden. Wöchentlicher Lauf für neue Advisories.
  Composer: N/A (kein `composer.json`, im Job geprüft).

## 4. Exakter Commit, Pre-Merge-Prüfung, Required Checks (AK1, AK-BL2-2)

- Eine Liste: `.github/release-gate-required.tsv` (Workflow-**Datei** + exakter
  Job-Name). Sie ist zugleich die Liste der Required Status Checks des
  Rulesets `docs/dev/rulesets/main-branch.json` – eine Fixture
  (`test-release-gate.sh`) erzwingt Gleichheit; `release-gate-ruleset.py`
  schreibt die Ruleset-Liste aus der Spec. Der Spec-Check verlangt
  Vollständigkeit: jeder Job eines gelisteten Workflows ist Pflicht oder per
  `!`-Zeile ausdrücklich ausgenommen.
- **Pre-Merge** (Ruleset, Owner-Aktion): PR-Pflicht für `main`, alle Checks
  grün, `strict_required_status_checks_policy: true` (der PR-Stand muss gegen
  den aktuellen `main` geprüft sein), keine Force-Pushes, kein Löschen.
- **Release**: `release-artefact.yml` veröffentlicht einen Tag nur, wenn jeder
  gelistete Job in einem **Push**-Lauf auf **genau** dem getaggten Commit
  `completed/success` ist (Details: `release-gate.py`). Vorher laufen die
  Gate-Fixtures und der Spec-Check im selben Job.
- Tags `v*`: Ruleset `docs/dev/rulesets/release-tags.json` (Owner-Aktion) –
  Anlegen nur durch Admin, kein Verschieben, kein Löschen.

### Owner-Aktionen (gebündelt, nach grüner stabiler CI auf `main`)

1. Ruleset anlegen: Settings → Rules → Rulesets → *Import a ruleset* →
   `docs/dev/rulesets/main-branch.json`; ebenso `release-tags.json` und
   `development-branch.json`. (Alternativ `gh api -X POST repos/ralferlebach/moodle-mod_elang/rulesets --input <datei>`.)
   Erst anwenden, wenn `Supply chain` auf `main` einmal grün gelaufen ist –
   sonst blockiert das Ruleset jeden Merge.
2. Settings → Code security: *Dependabot alerts* und *Dependabot security
   updates* aktiv lassen/aktivieren; *Private vulnerability reporting* ist
   bereits aktiv (frühere Runde, nicht erneut belegt).
3. Settings → General → Releases: *Immutable releases* aktivieren, falls verfügbar.
4. Nach dem ersten Lauf von `scorecard.yml` auf `main`: Ergebnis unter
   <https://scorecard.dev/viewer/?uri=github.com/ralferlebach/moodle-mod_elang>
   prüfen und die Tabelle in Abschnitt 6 mit den tatsächlichen Werten ersetzen.

## 5. Signatur und Provenienz der Release-Assets (AK2, AK-BL2-1)

SHA-256 allein belegt nur Unversehrtheit, nicht Herkunft. Jedes Release trägt
daher (Job `release`):

- Sigstore-**keyless**-Signatur für ZIP und SBOM (`cosign sign-blob`, Bundle
  `*.sigstore.json`, Rekor-Eintrag), Identität
  `https://github.com/ralferlebach/moodle-mod_elang/.github/workflows/release-artefact.yml@refs/tags/<tag>`;
- GitHub-Attestierungen: Build-Provenienz (SLSA) für ZIP und SBOM, SBOM-Attestierung für das ZIP;
- Verifikation im selben Job (`cosign verify-blob`, `gh attestation verify`)
  **und** Gegenprobe: eine um ein Byte veränderte Kopie muss beide Prüfungen
  nicht bestehen, sonst bricht der Lauf ab;
- `SHA256SUMS` über alle Assets.

Die Prüflogik ist zusätzlich offline mit Wegwerf-Schlüssel belegt
(`verify-release-asset.sh`, Fixtures `test-release-signature.sh`: manipuliertes
ZIP, fremdes Bundle, fremder Schlüssel, fehlendes/leeres/abgeschnittenes/
gefälschtes Bundle, falsche SHA-256 – alles abgelehnt).

## 6. OpenSSF Scorecard (#55 AK3/AK4)

`scorecard.yml` läuft bei Push auf `main`, wöchentlich und bei Änderungen der
Branch-Protection, veröffentlicht mit `publish_results: true` (OIDC nur im
Analyse-Job) und lädt SARIF in Code Scanning. **Ein Score wird nicht
zugesagt.** Bis zur ersten tatsächlichen Publikation (Owner-Push auf `main`)
gibt es keine gemessenen Werte; die folgende Tabelle ist eine
**repo-seitige Vorabbewertung**, keine Scorecard-Messung:

| Check | Stand im Repository | Erwartung / offene Owner-Aktion |
|---|---|---|
| Pinned-Dependencies | alle eigenen Workflows und `coverage.yml` (cov) SHA-gepinnt; Patch für `gate-core`, `moodle-ci`, `load-*` liegt beim Integrator | nach Integration vollständig |
| Token-Permissions | Top-Level überall lesend (nach Integration des Patches für `moodle-ci.yml`) | – |
| Dangerous-Workflow | kein `pull_request_target`, keine Event-Daten in `run:` | – |
| Binary-Artifacts | keine ausführbaren Binärdateien im Repository (geprüft: keine .jar/.exe/.so/.pyc/.class/.phar …) | – |
| Branch-Protection / Code-Review | Ruleset-JSON vorbereitet | Owner: Ruleset anwenden; Code-Review bleibt mit einem Maintainer begrenzt (kein erfundener Zweitreviewer) |
| CI-Tests, SAST | Pflicht-Workflows; SAST: #54 (Agent sast) | – |
| Dependency-Update-Tool | `.github/dependabot.yml` | – |
| Security-Policy, License | `SECURITY.md`, `LICENSE` (GPL-3.0) | – |
| Signed-Releases | ab dem ersten Release mit dem neuen Workflow | bisherige Releases (v2.0.0) unsigniert |
| Vulnerabilities | osv-scanner grün (eine begründete, ablaufende Ausnahme, dev-only) | – |
| Fuzzing, Packaging | kein Fuzzing; Verteilung über GitHub Releases/Moodle-Verzeichnis | erwartbar niedrig, bewusst |
| CII-Best-Practices | Projekt 17713 | Selbstauskunft: `docs/dev/openssf-passing.md` |

## 7. Secret-Scan (AK-PASS/DoD-PASS)

`supply-chain.yml` → *Secret scan*: gitleaks (gepinnt) über die **gesamte
Historie** (`--log-opts=--all`, `fetch-depth: 0`), Bericht mit `--redact=100`
(Regel, Datei, Zeile, Commit – nie ein Wert). Konfiguration: `.gitleaks.toml`
(Standardregeln + eine enge Allowlist für das synthetische Fixture-Token aus der
Folge `0123456789abcdef`); geprüfte historische Fehlalarme mit Fingerprint in
`.gitleaksignore`. Fixtures (`test-secret-scan.sh`): ein zufälliger AWS-förmiger
Schlüssel und ein später wieder gelöschtes GitHub-Token werden gefunden, der
Bericht ist geschwärzt, das Dummy-Token passiert, ein echtes Token daneben nicht.

Lokale Vollhistorie am 09.12.2026 (Nachweis `secret_scan.log`, bereinigt): alle
Branches, Remote-Tracking-Refs (u. a. `main`, `development`, die Version-1-Branches,
`gh-pages`) und Tags – 624 Commits, davon 494 mit Inhalt geprüft. Mit gitleaks'
Standardregeln **7 Funde** der Regel `generic-api-key`, alle Fehlalarme:
4× das synthetische Fixture-Token aus der Folge `0123456789abcdef` (in
`.github/scripts/test-load-site.sh`, Commits 459d3eb und 779ef14, sowie in den
neuen Fixtures `test-secret-scan.sh`), 2× ein API-Funktionsname im
`CHANGELOG.md`, 1× ein Eigenschaftsname im minifizierten enyo-Framework der
Version 1 (2013). Kein Credential. Mit `.gitleaks.toml`/`.gitleaksignore`:
0 Funde.

Nachtrag 10.12.2026 (CI-Lauf 131402410174, erster Lauf auf GitHub mit der
vollständigen Historie): ein weiterer Fehlalarm derselben Regel in Commit
`de50b98` (2.0.0-alpha.38), `CHANGELOG.md` Zeile 44 – backquoted
API-Funktionsnamen (`get_attempt_exercise` / `get_attempt_cues`). Der lokale
Klon enthielt diesen Commit nicht; deshalb wird der Scan seitdem gegen einen
frischen Mirror-Klon mit allen Branches und Tags geprüft. Fingerprint in
`.gitleaksignore`, danach 0 Funde.
