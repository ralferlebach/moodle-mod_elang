# Quality Gate: Coverage und Mutation als blockierender Pflichtcheck

Stand: 2026121700. Bezug: #49 AK3/AK4/DoD1, #51 AK1/AK-BL2-2/DoD2, #55 AK1/AK8.
Messverfahren und Schwellen: `docs/dev/coverage.md`; Lückenzuordnung der
kritischen Bereiche: `docs/dev/coverage-critical-gaps.md`; Freigabe-Reihenfolge:
`docs/dev/release-policy.md`.

## 1. Was der Gate entscheidet

Ein Job, „Quality gate (coverage of all scopes, mutation, diff, baseline)“ in
`.github/workflows/coverage-measure.yml`, entscheidet für **genau einen Commit**
über alles, was #49 als internes Qualitätsgate verlangt:

| Prüfung | Werkzeug | Fail closed bei |
|---|---|---|
| alle vier Scopes (`php`, `php_entry`, `amd`, `ts`) gegen ihre Schwellen (≥ 98 % Zeilen, ≥ 95 % Branches) | `tests/coverage/gate.py` | Schwelle unterschritten, Datei in keinem Bericht, Branches nicht gemessen |
| kritische Module | `gate.py` (`gate.json` → `critical`) | Schwelle unterschritten |
| Diff (≥ 95 % der neuen/geänderten ausführbaren Zeilen) | `gate.py --diff-base` | Unterschreitung, geänderte Datei in keinem Bericht |
| kein Rückschritt gegenüber der freigegebenen Baseline | `gate.py --baseline tests/coverage/baseline.json` | ein Scope mehr als 0,25 Prozentpunkte unter der Baseline |
| Mutation aller Pflichtmodule (Infection: `mutation.json`; Stryker: Editor, Player) | `tests/coverage/mutation_gate.py` | Bericht fehlt, ungültig, Überlebender nicht geprüft-äquivalent, < 90 % über nicht äquivalente Mutanten |
| Herkunft jedes Berichts | `tests/coverage/collect.py` | anderer Commit, Ref, Event, Run, Versuch, Workflow, Repository; unerwartetes Artefakt |

Das Ergebnis steht in `quality/quality.json` (Artefakt `quality-gate`, 90 Tage):
Commit, Ref, Event, beurteilte Läufe mit URL, Werkzeugversionen, SHA-256 jeder
Konfiguration (`gate.json`, `baseline.json`, `mutation.json`, beide
Äquivalenzlisten, `branch_exclusions.json`, `ela_regressions.json`), Zahlen je
Scope und kritischem Modul, Diff, Baseline, jedes Mutationsmodul mit Status und
SHA-256 seines Berichts, jede Eingabe mit SHA-256, Entscheidung `PASS`/`FAIL`.
Daneben liegen die vollständigen Berichte: `coverage/summary.json`,
`coverage/summary.md`, `coverage/gaps.txt` (Datei-/Branch-Lückenliste),
`coverage/outcomes.json` (jeder Branch-Ausgang), `coverage/merged.lcov`,
`mutation.json`/`mutation.log`, `inputs.json` (Herkunft jeder Eingabe).
`PASS` nur, wenn Coverage- **und** Mutations-Gate bestanden; ein fehlender Teil
ist `FAIL`, nie `PASS` (`tests/coverage/quality_manifest.py`).

Externe Publikation (Coveralls, Scorecard) ist **nicht** Teil dieses Gates. Ein
Ausfall dort ändert die interne Entscheidung nicht, und ein interner Fehler wird
nicht durch einen externen Erfolg verdeckt (`docs/dev/ci-security-policy.md` §8).

## 2. Genau dieser Commit – auch vor dem Merge

Der Gate läuft im selben Ereignis wie die Tests, deren Berichte er beurteilt:

| Ereignis | beurteilter Commit | Testläufe, auf die er wartet |
|---|---|---|
| Push auf `main` | gepushter SHA | Moodle Plugin Release CI, Playwright (je Push-Lauf dieses SHA) |
| Push auf `development` | gepushter SHA | Moodle Plugin CI, Playwright |
| Pull Request nach `main` | **Merge-Kandidat** (`github.sha` = `refs/pull/N/merge`) | Moodle Plugin Release CI, Playwright (je PR-Lauf derselben PR-Head-SHA) |
| Pull Request nach `development` | Merge-Kandidat | Moodle Plugin CI, Playwright |

`tests/coverage/quality_runs.py` wählt die Läufe: Workflow-Datei **und** Name,
Event, Head-SHA, Head-Branch, Repository und Head-Repository müssen passen; der
neueste Lauf (Laufnummer, dann Versuch) zählt; ein noch laufender wird
abgewartet (Abfrage jede Minute, höchstens 200 Minuten), ein roter oder
ausgebliebener lässt den Gate scheitern. Die Berichte selbst prüft `collect.py`
gegen **den eigenen** Commit: Jeder Bericht trägt in seinem Manifest
(`tests/coverage/keep.sh`) `GITHUB_SHA`, `GITHUB_REF` und `GITHUB_EVENT_NAME`
seines Laufs; bei einem Pull Request ist das der Merge-Commit und
`refs/pull/N/merge`. Ein Bericht eines anderen Commits, eines Pushs statt des
Pull Requests oder eines älteren Versuchs wird abgewiesen.

Es wird **kein** `workflow_run`-Lauf als Merge-Check verwendet: `coverage.yml`
(Coveralls) läuft auf dem Default-Branch-Kontext und bleibt reine Publikation.

**Annahme, die der erste echte Pull Request belegt:** Alle Workflows eines
`pull_request`-Ereignisses erhalten denselben Merge-Commit als `GITHUB_SHA`. Ist
das nicht so, scheitert der Gate an der Manifestprüfung (fail closed) und meldet
den abweichenden SHA; er besteht nicht fälschlich.

## 3. Mutation regelmäßig in CI

`mutation-php` (Infection 0.29.14, gepinnt über `tools/mutation/composer.lock`)
läuft je Modul von `tests/coverage/mutation.json` auf **einer** Konfiguration
(Moodle 4.5 / PHP 8.3 / PostgreSQL 16), nicht je Matrixzelle; `mutation-js`
(Stryker 8.7.1, `tools/mutation/stryker/package-lock.json`) für Editor und
Player. Beide laufen bei Pushes auf `main`/`development` und Pull Requests
dorthin. Die Lockfiles prüft der SCA-Job (`supply-chain.yml`); die sieben
bewerteten Advisories des Stryker-Werkzeugbaums stehen begründet und befristet
in `.github/osv-scanner.toml`. Dass die Matrix genau den Modulen von
`mutation.json` entspricht, prüft `tests/coverage/test_gate.sh`.

**Gültigkeit eines Laufs (#49 AK4).** Ein Bericht wird nur gewertet, wenn er
etwas beweist:

- Infection (`mutation_report.py`): mindestens ein Mutant; die Zähler addieren
  sich zur Gesamtzahl und stimmen mit den gelisteten Mutanten überein; keine
  übersprungenen und keine Syntaxfehler-Mutanten; mindestens ein nicht
  äquivalenter Mutant (sonst wären 0/0 = 100 %); ein „errored“ Mutant zählt nur
  dann als erkannt, wenn seine Ausgabe keinen Werkzeug-/Umgebungsfehler zeigt
  (Datenbankverbindung, Moodle-PHPUnit-Umgebung, fehlende Datei, Speicher in
  `vendor/`); jeder Mutant liegt in den Quellen des Moduls, jede Quelle hat
  Mutanten.
- Stryker (`stryker_report.py`): jeder Status ist eingeordnet. `Killed`,
  `Timeout` erkannt; `Survived`, `NoCoverage` überlebt (außer geprüft-äquivalent);
  `RuntimeError` erkannt, wenn der Grund in eine mutierte Quelldatei zeigt (der
  Mutant selbst lässt das Modul abstürzen), sonst ungültiger Lauf;
  `CompileError` und `Ignored` gezählt und ausgewiesen, nicht gewertet;
  `Pending` und unbekannte Status machen den Lauf ungültig. Jede Datei der
  `mutate`-Liste hat Mutanten, kein Mutant liegt außerhalb.
- `mutation_gate.py`: jedes Pflichtmodul hat seinen Bericht; ein fehlender
  Bericht (Job abgebrochen, nichts hochgeladen) scheitert wie ein Modul unter
  der Schwelle.

Die Äquivalenzlisten und die Sicherheitsmutanten-Regel bleiben: Jeder
Überlebende ist geprüft-äquivalent oder durch einen Test zu töten; kein
Sicherheitsmutant (Zugriff, Revision, Token, Sperre, Manifest/Digest,
Abbau-Journal) ist als äquivalent eingestuft. Die sechs echten
Sicherheitsmutanten (`security_mutants.py`) laufen weiter im PHP-Job.

## 4. Pflichtcheck im Release-Gate und im Ruleset

Alle Jobs der Coverage-Messung stehen in `.github/release-gate-required.tsv`:
der Quality Gate, der bisherige Coverage-Gate (php/amd/ts + Diff je Push), die
beiden Messjobs und alle acht Mutationsjobs. Ein fehlender, übersprungener,
roter, laufender oder einem anderen Commit gehörender Check blockiert die
Veröffentlichung (`release-gate.sh`). Der Quality Gate entscheidet auch dann,
wenn ein Messjob scheitert (`if: always()`): Ein übersprungener Pflichtcheck
wäre kein Erfolg, deshalb scheitert er selbst an dem fehlenden Bericht.

Dieselben Namen sind die Pflichtchecks des main-Rulesets
(`docs/dev/rulesets/main-branch.json`, erzeugt mit
`.github/scripts/release-gate-ruleset.py`; `test-release-gate.sh` prüft die
Gleichheit). `release-gate-spec-check.py` verlangt jetzt zusätzlich, dass jeder
gelistete Workflow auch bei Pull Requests nach `main` läuft: Ein reiner
Push-Check erschiene nie auf einem Merge-Kandidaten und würde jeden Merge
blockieren. Experimentelle Jobs bleiben ausgenommen (`!`-Zeilen). Die
Aktivierung des Rulesets ist Owner-Aufgabe und erst nach dem ersten grünen
Pull-Request-Lauf mit diesen Checknamen vorgesehen (`docs/dev/release-policy.md`).

## 5. Pre-Publish-Reportmanifest des Releases (#55 AK8)

`release-artefact.yml` schreibt nach SBOM und ZIP
`<zip>.report-manifest.json` (`.github/scripts/release-report-manifest.py`):

- Artefakt: ZIP und SBOM mit SHA-256, Version, Release;
- Pflichtchecks: jeder Job des Release-Gates mit Lauf, Versuch, Status (nur
  Tag-Läufe; sonst „nicht gelaufen“);
- Quality Gate: Entscheidung, Lauf und SHA-256 von `quality.json` des
  Push-Laufs der Coverage-Messung **dieses** Commits;
- interne Nachweise: die Push-Läufe dieses Commits von Moodle Plugin Release CI
  (Tests, statische Gates, SAST mit Artefakt `sast-reports`), Supply Chain
  (SCA, Secret-Scan, reproduzierbarer Build, SBOM), Coverage-Messung,
  Playwright, Migration – je Lauf-URL, Ergebnis und Artefakte mit ID und Digest,
  ohne Befundtexte;
- öffentliche Links mit eigenem Status: Coveralls, OpenSSF Scorecard, OpenSSF
  Best Practices. „not published for this commit“ ist ein Status, kein Fehler;
  ältere Werte werden nicht eingesetzt.

Bei einem Tag-Lauf ist das Manifest ein Gate: kein `PASS` des Quality Gates
für genau diesen Commit (Push), ein fehlender oder roter interner Nachweislauf
oder ein fehlendes SAST-/Quality-Artefakt → keine Veröffentlichung. Das Manifest
wird wie ZIP und SBOM signiert (Sigstore), verifiziert, als Release-Asset
veröffentlicht und steht in `SHA256SUMS`. Fixtures:
`.github/scripts/test-release-report-manifest.sh` (im Supply-Chain-Workflow).

## 6. Grenzen

- Der Gate wartet auf andere Workflows; deren Laufzeit bestimmt seine. Ein
  Neustart eines Testlaufs (neuer Versuch) wird erst beim nächsten Lauf des
  Gates gesehen; dann zählt der neueste Versuch.
- Die Baseline-Toleranz (0,25 pp) fängt Rundung bei wachsendem Nenner ab; neue
  Zeilen beurteilt der Diff-Gate. Eine Anhebung oder Absenkung der Baseline ist
  eine geprüfte Änderung von `baseline.json` mit Lauf-Nachweis.
- Branch-Messung der PHP-Seite: eigene Instrumentierung mit Grenzen bei
  Fallthrough und Pfaden, siehe `docs/dev/coverage-critical-gaps.md`; kein
  Anspruch auf Pfad-Coverage.
- Bis zum ersten Lauf auf `development` nach dem Import von 2026121700 ist der
  Gate nur durch seine Fixtures und lokale Läufe belegt, nicht durch CI.
