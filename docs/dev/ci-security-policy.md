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
  Updates für Actions (SHA + Kommentar) und für jede Datei aus
  `.github/sca-lockfiles.tsv` **nur als Pull Request gegen `development`** vor:
  Editor und Playwright wöchentlich; SBOM-, Analyse- und Mutationswerkzeuge
  monatlich. Gemergt wird nach grüner Pipeline (inkl. SCA,
  reproduzierbarem Bundle, Workflow-Security) und Review durch den Maintainer
  (`.github/CODEOWNERS`, Ruleset). Kein Auto-Merge.
- Major-Sprünge von React und Jest sind dokumentierte Entscheidungen
  (`docs/dev/dependencies.md`) und in Dependabot ausgenommen.
- `npm ci` überall (Lockfile ist Pflicht, Integritäts-Hashes werden geprüft);
  `npm install` nur bewusst lokal beim Aktualisieren.
- **SCA** (`supply-chain.yml`, Job *Dependency audit (SCA)*, blockierend):
  osv-scanner über jede Datei aus `.github/sca-lockfiles.tsv` (npm, Composer,
  Python); `npm audit --omit=dev` für die ausgelieferte Laufzeit.
  `sca-lockfiles.py` macht den Job rot, wenn eine versionierte Lock- oder
  Requirements-Datei oder ein Manifest nicht gelistet ist, Dependabot sie nicht
  abdeckt oder der Scanner nicht genau die gepinnten Pakete gelesen hat. Ein Befund wird **kontextbezogen** bewertet: Fix (Update) oder ein
  begründeter, **ablaufender** Eintrag in `.github/osv-scanner.toml` (Grund,
  Erreichbarkeit, `ignoreUntil`). Ausgeliefertes (React/ReactDOM/Scheduler) darf
  nie ausgenommen werden. Wöchentlicher Lauf für neue Advisories.
  Composer: Das Plugin selbst liefert keine PHP-Abhängigkeit aus. Die zwei
  Composer-Lockfiles der Entwicklungswerkzeuge (`tools/sast`, `tools/mutation`)
  werden gescannt.
- **Ohne Lockfile, deshalb außerhalb der SCA:** Werkzeuge, die die CI direkt
  installiert: `moodle-plugin-ci` (`^4`, mit den Abhängigkeiten seines Releases),
  PHPCompatibility, PyYAML und knip (feste Version), `update-browserslist-db`
  (jeweils aktuell, nur Browserdaten), JMeter und die per SHA-256 geprüften
  Binärdateien. Sie laufen in Jobs mit Lesetoken und ohne Secret.

## 4. Exakter Commit, Pre-Merge-Prüfung, Required Checks (AK1, AK-BL2-2)

- Eine Liste: `.github/release-gate-required.tsv` (Workflow-**Datei** + exakter
  Job-Name). Sie ist zugleich die Liste der Required Status Checks des
  Rulesets `docs/dev/rulesets/main-branch.json` – eine Fixture
  (`test-release-gate.sh`) erzwingt Gleichheit; `release-gate-ruleset.py`
  schreibt die Ruleset-Liste aus der Spec. Der Spec-Check verlangt
  Vollständigkeit: jeder Job eines gelisteten Workflows ist Pflicht oder per
  `!`-Zeile ausdrücklich ausgenommen, und jeder gelistete Workflow muss auch
  bei Pull Requests nach `main` laufen (sonst erschiene der Check nie am
  Merge-Kandidaten). Seit 2026121700 gehören die Jobs der Coverage-Messung
  dazu, darunter der „Quality gate“ (Coverage aller Scopes, Mutation, Diff,
  Baseline; `docs/dev/quality-gate.md`).
- **Pre-Merge** (Ruleset, Owner-Aktion): PR-Pflicht für `main`, alle Checks
  grün, `strict_required_status_checks_policy: true` (der PR-Stand muss gegen
  den aktuellen `main` geprüft sein), keine Force-Pushes, kein Löschen.
- **Release**: `release-artefact.yml` veröffentlicht einen Tag nur, wenn jeder
  gelistete Job in einem **Push**-Lauf auf **genau** dem getaggten Commit
  `completed/success` ist (Details: `release-gate.py`). Vorher laufen die
  Gate-Fixtures und der Spec-Check im selben Job.
- Tags `v*`: Ruleset `docs/dev/rulesets/release-tags.json` (Owner-Aktion) –
  Anlegen nur durch Admin, kein Verschieben, kein Löschen.

### Owner-Aktionen (gebündelt; Ruleset vor dem ersten Merge nach `main`, nach grünen Pflichtchecks am PR)

1. Ruleset anlegen: Settings → Rules → Rulesets → *Import a ruleset* →
   `docs/dev/rulesets/main-branch.json`; ebenso `release-tags.json` und
   `development-branch.json`. (Alternativ `gh api -X POST repos/ralferlebach/moodle-mod_elang/rulesets --input <datei>`.)
   Erst anwenden, wenn die Pflicht-Checks am Pull Request `development` →
   `main` auf dem exakten Merge-Kandidaten mit genau den Namen der Spec
   erschienen und grün sind – sonst blockiert das Ruleset jeden Merge oder
   verlangt einen Check, der am PR nie entsteht. Ablauf:
   `docs/dev/release-policy.md` „Freigabe-Reihenfolge“.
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
| Pinned-Dependencies | alle Workflows SHA-gepinnt, geprüft vom Job „Workflow security“ (grün auf `5c6e590`, [48670604667](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48670604667)) | – |
| Token-Permissions | Top-Level überall lesend; Schreibrechte nur jobweise (`GOVERNANCE.md` „Technical access“) | – |
| Dangerous-Workflow | kein `pull_request_target`, keine Event-Daten in `run:` | – |
| Binary-Artifacts | keine ausführbaren Binärdateien im Repository (geprüft: keine .jar/.exe/.so/.pyc/.class/.phar …) | – |
| Branch-Protection / Code-Review | Ruleset-JSON vorbereitet | Owner: Ruleset anwenden; Code-Review bleibt mit einem Maintainer begrenzt (kein erfundener Zweitreviewer) |
| CI-Tests, SAST | Pflicht-Workflows; SAST #54 abgenommen, 7/7 in [Job 149595308343](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48670602018/job/149595308343) | – |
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

## 8. Externe Publikation – Status getrennt vom technischen Gate (#55 AK8, DoD4)

Externe Dienste veröffentlichen Ergebnisse; sie entscheiden nichts. Das
technische Gate (Release-Gate, internes Coverage-/Mutation-Gate, SAST, SCA)
ist allein maßgeblich, und ein Ausfall eines Dienstes wird als Ausfall
gemeldet, nie als Erfolg und nie mit einem älteren Wert. Das gemeinsame
Pre-Publish-Reportmanifest, das interne Checks und diese Links verbindet,
beschreibt `docs/dev/quality-gate.md` (ab 2026121700).

| Dienst | Stand (16.12.2026) | Beleg | Offen |
|---|---|---|---|
| Coveralls, `development` | **publiziert**, erster echter Upload für genau `5c6e590` | [Job 149607465030](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48673577104/job/149607465030) (API-Erfolg im Log), Coveralls-Job 193157192; die Coveralls-Seite selbst war für den Auditor nicht unabhängig abrufbar | kein erneuter manueller Upload |
| Coveralls, `main` | **nicht publiziert** | – | erst mit der regulären main-CI nach dem Merge (`release-policy.md` „Freigabe-Reihenfolge“, Schritt 6); Vergleich öffentlicher Line-Wert ↔ interner Bericht danach |
| OpenSSF Scorecard | **nicht publiziert**; `scorecard.yml` liegt nur auf `development`, läuft auf `main` | – | erste Publikation nach dem Merge; Befunde einzeln auswerten (Tabelle in Abschnitt 6 ersetzen) |
| OpenSSF Best Practices, Projekt 17713 | Selbstauskunft des Owners; letzter bekannter Exportstand 91 % (Passing), Baseline-Formulare 20/24 bzw. 9/19 (08.12.2026), nicht erneut verifiziert | `docs/dev/openssf-passing.md`, `docs/dev/osps-baseline.md` | Owner trägt ein und bestätigt |
| README-Badges (CI, Coveralls `main`, Scorecard, Best Practices) | Links vorhanden, Funktion nicht belegt, solange `main` nicht publiziert hat | – | nach Schritt 6 prüfen, ob jedes Badge den richtigen öffentlichen Bericht öffnet |

Vertrauliche Befunde (private Advisories, nicht veröffentlichte Audit-Details)
und personenbezogene Testdaten werden über keinen dieser Dienste
veröffentlicht.

