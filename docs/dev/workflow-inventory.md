# Workflow-Inventar: nicht vertrauenswürdige Metadaten, Senken, Rechte

Nachweis zu #51 AK-BL1/DoD-BL1 (OSPS-BR-01.01, BR-01.03) und AK-BL2. Jeder
Workflow unter `.github/workflows/` mit Trigger, Rechten, Secrets und jedem
`${{ }}`-Ausdruck, der nicht vertrauenswürdige oder abgeleitete Daten
(`github.event.*`, `inputs.*`, `github.head_ref`, `steps.*.outputs.*`,
`needs.*.outputs.*`, `secrets.*`) in eine Senke führt.

**Regel:** solche Daten erreichen nur `env:` (Umgebungsvariable, im Skript als
`"$VAR"` – Daten, kein Quelltext) oder `with:` einer gepinnten Action, **nie**
`run:`/`script:`. Erzwungen von `.github/scripts/check-workflow-security.py`
(Regel `injection`), isolierte Negativ-Fixtures je Kontext in
`.github/scripts/test-workflow-security.sh` (`github.event.pull_request.title`,
`github.event.issue.body`, `github.head_ref`, `inputs.*`,
`github.event.inputs.*`, `steps.*.outputs.*`, `needs.*.outputs.*`,
`secrets.*`, aus Inputs gesetzte `env.*`, `github.event.commits[0].message`,
`github-script`, versteckt hinter `||`). Spalte „VERSTOSS" kommt im Stand
nach Integration nicht vor (Generator: Nachweis `workflow_inventory.log`).

Inhaltliche Validierung dort, wo ein Wert mehr als Daten wird:

| Wert | Wo | Validierung |
|---|---|---|
| Dispatch-Input `ref` (Release) | `release-artefact.yml` | `resolve-release-ref.sh`: Ref-Muster, kein `..`, kein führendes `-`, Auflösung nur über `git rev-parse --end-of-options`; bei Tag-Läufen muss der Commit der getaggte sein (Fixtures in `test-release-gate.sh`) |
| `$plugin->release`/`version` (Dateiname des ZIP) | `release-artefact.yml` | Muster `x.y.z[-RC/beta/alpha…]` bzw. 10 Ziffern, sonst Abbruch |
| Commit-SHA für Gate/SBOM | `release-gate.py`, `sbom.sh` | genau 40 Hex-Zeichen, sonst Exit 2 |
| Dispatch-Inputs der Lasttests | `load-k6.yml`, `load-jmeter.yml` | `load-site.sh` (Fixtures `test-load-site.sh`; Credential-/Origin-Befunde: Agent ops) |
| `workflow_run`-Metadaten, Dispatch-`sha`/`branch`, Run-IDs | `coverage.yml` | ausschließlich über `env:`/`with:` (Checker: 0 Verstöße im Stand von cov); SHA-/Manifestprüfung des Collectors: #55 AK1/AK8, Agent cov |

Schreibrechte, OIDC und Secrets – vollständige Liste (Rest: lesend, keine Secrets):

| Workflow / Job | Rechte | Secrets | Auslöser, die ihn erreichen |
|---|---|---|---|
| `release-artefact.yml` / `artefact` | `contents: read`, `actions: read` | – | Tag `v2.*`, manuell |
| `release-artefact.yml` / `release` | `contents: write`, `id-token: write`, `attestations: write` | – | nur Tag-Läufe, nach grünem Gate, Install und Upgrade |
| `release-artefact.yml` / `offer` | `actions: write` | – | nach grünem Install/Upgrade |
| `scorecard.yml` / `analysis` | `security-events: write`, `id-token: write`, Rest lesend | – | Push `main`, Zeitplan, Branch-Protection-Änderung |
| `coverage.yml` / `collect`, `gate`, `publish` | `contents: read` (`collect` zusätzlich `actions: read`) | nur `GITHUB_TOKEN` an die offizielle, SHA-gepinnte `coverallsapp/github-action` (Job `publish`); kein Coveralls-Repo-Token | `workflow_run` nur von Push-Läufen dieses Repositorys; manuell (Implementierung und Collector-Härtung: #55 AK1/AK2/AK8, Agent cov) |
| `load-k6.yml`, `load-jmeter.yml` | lesend | `ELANG_LOAD_TOKEN` (nicht angelegt) | nur manuell |

Kein Workflow nutzt `pull_request_target`; `pull_request`-Läufe aus Forks
erhalten ein lesendes Token ohne Secrets.

**Stand dieses Branches vs. integrierter Stand.** Die Tabellen unten zeigen den
Stand nach Anwendung des Patches für die Dateien anderer Arbeitsstränge
(`gate-core.yml`, `moodle-ci.yml`, `load-k6.yml`, `load-jmeter.yml`: SHA-Pins,
`persist-credentials: false`, Top-Level-`permissions` in `moodle-ci.yml`);
`coverage.yml` ist im Stand des Agenten cov bereits regelkonform (offizielle
`coverallsapp/github-action`, SHA-gepinnt, `GITHUB_TOKEN`). Ohne den Patch
meldet der Checker für die vier Dateien Pin-, Credential- und
Permissions-Befunde (Nachweis `workflow_security.log`).

## Workflows (generiert)

### `coverage.yml` — Coverage

Trigger: workflow_run, workflow_dispatch. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `collect` | `{'contents': 'read', 'actions': 'read'}` | – | `steps.runs.outputs.sha` → with.ref; `steps.runs.outputs.runs` → env.RUNS; `steps.runs.outputs.sha` → env.VSHA; `steps.runs.outputs.branch` → env.VBRANCH |
| `gate` | `{'contents': 'read'}` | – | `needs.collect.outputs.sha` → with.ref |
| `publish` | `{'contents': 'read'}` | GITHUB_TOKEN | `needs.collect.outputs.sha` → with.ref; `secrets.GITHUB_TOKEN` → with.github-token; `needs.collect.outputs.sha` → with.git-commit; `needs.collect.outputs.branch` → with.git-branch |

### `gate-core.yml` — Gate core

Trigger: workflow_call. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `static` | `(Top-Level)` | – | `inputs.php` → with.php-version; `inputs.php` → with.name |
| `stale` | `(Top-Level)` | – | – |

### `load-jmeter.yml` — Load test (JMeter)

Trigger: workflow_dispatch. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `jmeter` | `(Top-Level)` | ELANG_LOAD_TOKEN | `steps.scenario.outputs.cues` → env.LOAD_CUES; `secrets.ELANG_LOAD_TOKEN` → env.LOAD_EXT_TOKEN; `inputs.mode == 'selfcontained' && '1' || '0'` → env.LOAD_REQUIRE_MEDIUM; `steps.scenario.outputs.role` → env.ROLE; `steps.scenario.outputs.learners` → env.LEARNERS; `steps.scenario.outputs.threads` → env.THREADS; `steps.scenario.outputs.rampup` → env.RAMPUP; `steps.scenario.outputs.loops` → env.LOOPS; `steps.scenario.outputs.arrivals` → env.ARRIVALS; `steps.scenario.outputs.p95` → env.P95; `steps.scenario.outputs.latencyassertion` → env.LATENCY_ASSERTION; `steps.scenario.outputs.mode` → env.OUT_MODE; `steps.scenario.outputs.scenario` → env.OUT_SCENARIO; `steps.scenario.outputs.role` → env.OUT_ROLE; `steps.scenario.outputs.learners` → env.OUT_LEARNERS; `steps.scenario.outputs.cues` → env.OUT_CUES; `steps.scenario.outputs.duration` → env.OUT_DURATION; `steps.scenario.outputs.p95` → env.OUT_P95; `steps.scenario.outputs.p95target` → env.OUT_P95TARGET; `steps.scenario.outputs.threads` → env.OUT_THREADS; `steps.scenario.outputs.loops` → env.OUT_LOOPS; `steps.scenario.outputs.rampup` → env.OUT_RAMPUP |

### `load-k6.yml` — Load test (k6)

Trigger: workflow_dispatch. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `k6` | `(Top-Level)` | ELANG_LOAD_TOKEN | `steps.scenario.outputs.cues` → env.LOAD_CUES; `secrets.ELANG_LOAD_TOKEN` → env.LOAD_EXT_TOKEN; `inputs.mode == 'selfcontained' && '1' || '0'` → env.LOAD_REQUIRE_MEDIUM; `steps.scenario.outputs.role` → env.ROLE; `steps.scenario.outputs.learners` → env.LEARNERS; `steps.scenario.outputs.p95` → env.P95; `steps.scenario.outputs.p95target` → env.P95_TARGET; `steps.scenario.outputs.mode` → env.OUT_MODE; `steps.scenario.outputs.scenario` → env.OUT_SCENARIO; `steps.scenario.outputs.role` → env.OUT_ROLE; `steps.scenario.outputs.learners` → env.OUT_LEARNERS; `steps.scenario.outputs.cues` → env.OUT_CUES; `steps.scenario.outputs.duration` → env.OUT_DURATION; `steps.scenario.outputs.p95` → env.OUT_P95; `steps.scenario.outputs.p95target` → env.OUT_P95TARGET; `steps.scenario.outputs.threads` → env.OUT_THREADS; `steps.scenario.outputs.loops` → env.OUT_LOOPS; `steps.scenario.outputs.rampup` → env.OUT_RAMPUP |

### `migration-v1.yml` — Migration 1.3.5 → 2.0

Trigger: workflow_dispatch, push, pull_request, workflow_call. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `migrate` | `(Top-Level)` | – | `inputs.artefact` → with.name; `inputs.artefact` → env.ARTEFACT; `inputs.artefact-sha256` → env.ARTEFACT_SHA256 |

### `moodle-ci.yml` — Moodle Plugin CI

Trigger: push, pull_request. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `lint-php` | `(Top-Level)` | – | `matrix.php` → reusable input php; `matrix.php == '8.4'` → reusable input phpcompat; ruft `./.github/workflows/gate-core.yml` |
| `lint-js` | `(Top-Level)` | – | – |
| `phpunit` | `(Top-Level)` | – | – |
| `behat` | `(Top-Level)` | – | – |
| `phpunit-experimental` | `(Top-Level)` | – | – |
| `behat-experimental` | `(Top-Level)` | – | – |
| `ci-complete` | `(Top-Level)` | – | – |

### `moodle-release.yml` — Moodle Plugin Release CI

Trigger: push, pull_request. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `ci` | `(Top-Level)` | – | – |
| `ci-experimental` | `(Top-Level)` | – | – |
| `gate-core` | `(Top-Level)` | – | `matrix.php` → reusable input php; `matrix.php == '8.4'` → reusable input phpcompat; ruft `./.github/workflows/gate-core.yml` |
| `ci-complete` | `(Top-Level)` | – | – |

### `playwright.yml` — Playwright

Trigger: workflow_dispatch, push, pull_request. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `playwright` | `(Top-Level)` | – | – |

### `release-artefact.yml` — Release artefact

Trigger: push, workflow_dispatch. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `artefact` | `{'contents': 'read', 'actions': 'read'}` | – | `github.event.inputs.ref` → env.REQUESTED_REF; `steps.ref.outputs.resolved` → env.SHA; `steps.version.outputs.version` → env.VERSION; `steps.version.outputs.release` → env.RELEASE; `steps.zip.outputs.name` → env.NAME; `steps.version.outputs.maturity` → env.MATURITY; `steps.zip.outputs.name` → with.path |
| `install` | `{'contents': 'read'}` | – | `needs.artefact.outputs.name` → env.NAME; `needs.artefact.outputs.sha256` → env.EXPECTED |
| `upgrade` | `{'contents': 'read'}` | – | `needs.artefact.outputs.sha256` → reusable input artefact-sha256; ruft `./.github/workflows/migration-v1.yml` |
| `release` | `{'contents': 'write', 'id-token': 'write', 'attestations': 'write'}` | – | `needs.artefact.outputs.name` → with.subject-path; `needs.artefact.outputs.name` → with.sbom-path; `needs.artefact.outputs.name` → with.files; `contains(needs.artefact.outputs.release, 'RC') || contains(needs.artefact.outputs.release, 'beta')` → with.prerelease; `needs.artefact.outputs.release` → with.body; `needs.artefact.outputs.version` → with.body; `needs.artefact.outputs.commit` → with.body; `needs.artefact.outputs.moodlerange` → with.body; `needs.artefact.outputs.maturity` → with.body; `needs.artefact.outputs.sha256` → with.body; `needs.artefact.outputs.name` → with.body |
| `offer` | `{'actions': 'write'}` | – | `needs.artefact.outputs.name` → env.NAME; `needs.artefact.outputs.sha256` → env.EXPECTED; `needs.artefact.outputs.name` → with.path; `needs.artefact.outputs.internid` → env.ID |

### `scorecard.yml` — Scorecard

Trigger: push, schedule, branch_protection_rule, workflow_dispatch. Top-Level-Rechte: `read-all`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `analysis` | `{'security-events': 'write', 'id-token': 'write', 'contents': 'read', 'actions': 'read', 'checks': 'read', 'issues': 'read', 'pull-requests': 'read'}` | – | – |
| `report` | `{}` | – | `needs.analysis.outputs.published` → env.PUBLISHED; `needs.analysis.outputs.status` → env.STATUS |

### `supply-chain.yml` — Supply chain

Trigger: push, pull_request, schedule, workflow_dispatch. Top-Level-Rechte: `{'contents': 'read'}`.

| Job | Rechte | Secrets | Untrusted/abgeleitete Daten → Senke |
|---|---|---|---|
| `workflow-security` | `(Top-Level)` | – | – |
| `sca` | `(Top-Level)` | – | – |
| `build` | `(Top-Level)` | – | – |
| `secrets` | `(Top-Level)` | – | – |

