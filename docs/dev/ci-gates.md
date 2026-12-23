# Welche Prüfungen die CI blockierend abdeckt

Der Code-Review führt unter P0: „sicherstellen/dokumentieren, welche Einzelgates
blockierender Bestandteil dieser grünen CI sind". Dieses Dokument beantwortet
das — und benennt ebenso deutlich, was **nicht** blockierend ist.

Maßgeblich ist der Job **`CI complete`**. Er ist der einzige, dessen Ergebnis
zählt: er verlangt ausdrücklich, dass jeder blockierende Job erfolgreich war,
und listet bei einem Fehlschlag auf, welcher es war. Ein grünes Häkchen an
einem einzelnen Job bedeutet für sich genommen nichts.

## Gemeinsamer Gate-Kern (`.github/workflows/gate-core.yml`)

Beide Pipelines rufen denselben wiederverwendbaren Workflow auf (#50), damit
die statischen Gates nicht mehr auseinanderlaufen können. Alles darin ist
blockierend, nichts `continue-on-error`:

| Prüfung | Läufe | Was sie prüft |
|---|---|---|
| PHP Lint | PHP 8.2 und 8.4 | Syntax |
| PHPCS | PHP 8.2 und 8.4 | Moodle-Standard, `--max-warnings 0` |
| PHPMD | PHP 8.2 und 8.4 | Regelsatz von moodle-plugin-ci, **blockierend** gegen die geprüfte Baseline `.phpmd-baseline.xml` (`.github/scripts/phpmd.sh`). `moodle-plugin-ci phpmd` selbst endet immer mit 0 und kann deshalb nur informieren; die Baseline enthält die bewerteten und akzeptierten Altbefunde — überwiegend Komplexitätsmaße großer, gut getesteter Methoden (Upgrade-Schritte, Migration, Wiederherstellung) und von Moodle vorgegebene, ungenutzte Parameter in API-Signaturen. Jeder **neue** Befund lässt den Lauf scheitern. |
| PHP-8.1-Kompatibilität | PHP 8.4 | PHPCompatibility `testVersion 8.1-`, fail closed. Statischer Nachweis; zusätzlich seit 2026120804 Laufzeittest in der Zelle 4.5 / PHP 8.1 / MySQL 8.0 (#31, #50, [support-matrix.md](support-matrix.md)). |
| Stale files | 1 | keine Datei aus `db/removed_files.txt` vorhanden (`.github/scripts/check-stale-files.sh`) |
| Release-Gate-Fixtures | PHP 8.4 | `.github/scripts/test-release-gate.sh` (auch im Job *Workflow security* von `supply-chain.yml` und im Release-Workflow selbst): das Gate (`release-gate.py`) prüft je Pflicht-Job aus `.github/release-gate-required.tsv` Workflow-**Datei**, exakten Job-Namen, Push-Lauf, exakten Commit und aktuellen Versuch. Es muss bei grünen Pflicht-Jobs bestehen (auch wenn der eigene Lauf noch läuft, auch nach grünem Re-Run) und ablehnen bei fehlendem Workflow oder Job, failure, cancelled, skipped, neutral, timed_out, action_required, queued, in_progress, überholtem grünem Lauf, nur altem Versuch, nur `pull_request`-Lauf, gleichem Namen aus anderer Datei, Zeile eines fremden Commits, doppeltem Job-Namen; unbrauchbare Eingaben (leere/kaputte Spec, kurzer SHA) enden mit Exit 2. Spec-Selbstcheck: jeder gelistete Job existiert in den Workflows dieses Commits; Ruleset = Spec |
| Lasttest-Eingabe-Fixtures | PHP 8.4 | `.github/scripts/test-load-site.sh`: `load-site.sh` muss jede Dispatch-Eingabe der Lasttest-Workflows vor Gebrauch prüfen — Shell-Syntax, unbekannte Werte, Zahlen außerhalb des Bereichs, Nicht-http(s)-URLs und ein fehlendes Token-Secret werden abgelehnt, die vereinbarten Szenarien angenommen |
| Plugin-Layout-Fixtures | PHP 8.4 | `.github/scripts/test-plugin-layout.sh` prüft `check-plugin-layout.py`, das Playwright vor der Installation aufruft: genau ein `mod_elang` im Plugin-Verzeichnis; Testfixtures unter `tests/fixtures/**` (z. B. `elangscript/noclass/version.php`, Ursache des roten Laufs 48481969916) und in `db/subplugins.json` erklärte Subplugins werden akzeptiert; ein verschachteltes Plugin an jeder anderen Stelle, eine Kopie von `mod_elang` in `tests/fixtures/`, eine fremde Wurzelkomponente → Exit 1; fehlendes Verzeichnis/kaputtes `subplugins.json` → Exit 2 (#50) |
| Release-ZIP-Fixtures | PHP 8.4 | `.github/scripts/test-release-zip.sh` baut das ZIP wie `release-artefact.yml` (`git archive --prefix=elang/ HEAD`) und prüft es mit `check-release-zip.py` (denselben Aufruf nutzt `release-artefact.yml`): kein `tools/` (SAST-Werkzeugkette, Regeln, Stubs, Regel-Fixtures), keine Analyse-Abhängigkeiten (`vendor/`, `node_modules/`, Composer-Manifeste, PHPStan/Psalm/Semgrep-/Mutationskonfiguration), kein `tests/coverage/`, keine CI-/Lasttest-Werkzeuge; jede getrackte Laufzeitdatei vorhanden. 28 Negativfälle (gepflanzter Fremdinhalt, fehlende Laufzeitdatei, `.gitattributes`-Regression, Werkzeugfehler = Exit 2) (#54 AK7/DoD4) |
| Web-Erreichbarkeit | PHP 8.4 | `.github/scripts/test-web-exposure.sh` (#60): `tools/web_exposure.php` ruft jede PHP-Datei des Checkouts und des wie im Release gebauten Archivs über HTTP auf 127.0.0.1 auf; außer den sieben Seiten darf nichts antworten oder `config.php` laden. Elf eingepflanzte Defekte und vier untaugliche Aufbauten müssen abgelehnt werden |
| SAST | PHP 8.4 | PHPStan Stufe 8, Psalm Stufe 2 und Taint-Analyse, Semgrep (Regeln in `tools/sast/semgrep/`), jeweils gepinnt und fail closed über `run-check.sh`; Regel-Fixtures (`run.sh fixtures`); Berichte als JSON/SARIF-Artefakt. Pflicht-Job des Release-Gates; `test-release-gate-sast.sh` beweist, dass ein fehlender, roter oder übersprungener SAST-Lauf die Freigabe sperrt. Details: [sast.md](sast.md) (#54) |
| Negativ-Fixture | PHP 8.4 | Kopie des Plugins mit je einem absichtlichen Fehler pro Gate (Syntaxfehler, fehlender Dateikopf, ungenutzte Variable, `readonly class`, wiederbelebte entfernte Datei). Jedes Gate **muss** daran scheitern, und zwar mit Exit 1 oder 2 und dem gepflanzten Befund in seiner Ausgabe; 126/127 (Werkzeug lief nicht) oder ein Fehler ohne den Befund zählen nicht als Ablehnung. Vorher muss jedes Werkzeug das unveränderte Plugin akzeptieren (Positivkontrolle). Die Skripte unter `.github/scripts/` werden immer über `bash` aufgerufen, damit ein verlorener Dateimodus (ZIP-Overlay) sie nicht lahmlegt. |

## Blockierend — Entwicklungszweige (`.github/workflows/moodle-ci.yml`)

| Job | Läufe | Was er prüft |
|---|---|---|
| `lint-php` | 2 (PHP 8.2, 8.4) | der Gate-Kern oben (inkl. Stale files und Negativ-Fixture) |
| `lint-js` | 1 | Grunt (ESLint, Stylelint, Rollup), `gherkinlint`, `phpdoc`, `mustache`, `validate`, `savepoints`, I18n-Scan mit Fixtures (`tools/i18n_scan.php`, #46), Dead-Code-Scan (`tools/dead_code_scan.sh`: Referenzinventar, knip, beide `tsc`, #48), sowie `tsc`, Jest und die Reproduzierbarkeit des React-Bundles |
| `support-contract` | 1 | Supportvertrag `.github/support-matrix.json` gegen offizielle Moodle-/PHP-/DB-Grenzen und die tatsächlichen Matrizen (`check-support-matrix.py`, 33 Positiv-/Negativ-Fixtures inkl. nicht blockierender 5.3-Zelle und simuliertem `CI complete` mit roter 5.3-Zelle); `phpunit` hängt davon ab (#50, [support-matrix.md](support-matrix.md)) |
| `phpunit` | 15 | jedes deklarierte Release 4.5–5.3 mit niedrigster und höchster offizieller PHP-Version auf PostgreSQL, MariaDB und MySQL, darunter 4.5 / PHP 8.1 / MySQL 8.0 ([support-matrix.md](support-matrix.md)); drei Zellen führen zusätzlich die Lastbudgets aus (`tests/load/bench.php`, #52); die Zelle 5.3 / PHP 8.3 / PostgreSQL misst Coverage |
| `behat` | 4 | Moodle 4.5, 5.1, 5.2 und 5.3, Chrome über Selenium; die 5.3-Zelle misst serverseitige Coverage. 5.0 bewusst nicht: zwischen 4.5 und 5.1 liegt keine Oberflächenänderung, die PHPUnit nicht schon abdeckt |
`CI complete` fordert alle vier.

## Blockierend — `main` (`.github/workflows/moodle-release.yml`)

| Job | Läufe | Was er prüft |
|---|---|---|
| `gate-core` | 2 (PHP 8.2, 8.4) | der Gate-Kern oben |
| `ci` | 15 | dieselbe Matrix; je Kombination die Prüfungen, die einen installierten Moodle-Baum brauchen (PHPDoc, Validate, Savepoints, Mustache, Grunt, tsc, Jest, Bundle), dazu PHPUnit **und** Behat (auch 5.0); dieselben drei Zellen wie in `moodle-ci.yml` führen seit 0805 auch die Lastbudgets aus (`tests/load/bench.php`, #52 — damit Pflicht im Release-Gate); die Zelle 5.3 / PHP 8.3 / PostgreSQL misst Coverage |

## Pflicht für Merge und Release: `.github/release-gate-required.tsv`

`CI complete` ist nicht die einzige Pflicht. Die eine Liste aller
Pflicht-Jobs (Workflow-Datei + exakter Job-Name) ist
`.github/release-gate-required.tsv`: `CI complete`, die Gate-Kern-Jobs
und alle blockierenden Matrixzellen der Release CI, beide Playwright-Zellen, die
Migration und die vier Jobs von `Supply chain`. Vollständig: jeder Job dieser
Workflows ist entweder gelistet oder ausdrücklich ausgenommen (`!`-Zeile, z. B.
die experimentelle Moodle-`main`-Zelle) – eine neue Matrixzelle ohne
Entscheidung lässt den Spec-Check scheitern. Dieselbe Liste ist
Required-Status-Check-Liste des Rulesets für `main`
(`docs/dev/rulesets/main-branch.json`, Owner-Aktion) und Grundlage des
Release-Gates. Playwright, Migration und Supply chain stehen deshalb unten als
eigene Workflows, sind aber für Merge auf `main` und für jedes Release
**blockierend**.

## Nicht Teil von `CI complete`

| Prüfung | Warum |
|---|---|
| `phpunit-experimental`, `behat-experimental` (Moodle `main`) | Frühwarnung für die nächste Moodle-Version. Ein Bruch dort ist meist eine Änderung im Kern, kein Fehler hier; `continue-on-error` ist gesetzt. |
| `phpcpd` | Meldet Duplikate, informativ. |
| **Playwright** (`playwright.yml`) | Moodle 4.5 und 5.3, Chromium und Firefox, inklusive Axe (jeder Scan weist zuerst Status, Adresse und Inhalt der Seite nach, #61). Läuft bei jedem Push und PR auf `main` und `development` und manuell; eigener Workflow, deshalb nicht in `CI complete`. Vor einer Freigabe **verpflichtend** grün. |
| **k6** (`load-k6.yml`) | Lastmessung, nur manuell. Ein Schwellwert im PR-Gate erzeugt auf geteilten Runnern Fehlalarme statt Erkenntnis. Szenarien und Schwellen: `docs/dev/load-testing.md`. |
| **Release-Artefakt** (`release-artefact.yml`) | Baut das ZIP (`git archive`, zweimal, byte-identisch), prüft Tag gegen `$plugin->release`, Bundle-Reproduzierbarkeit (`npm ci`, zweimal bauen) und entfernte Dateien, erzeugt die SBOM, **installiert das ZIP** in ein frisches Moodle 4.5 **und** 5.3, legt eine Aktivität mit veröffentlichtem Inhalt an, **sichert den Kurs und stellt ihn wieder her** (beide Aktivitäten müssen danach ihre eigene veröffentlichte Version haben), führt die Migration 1.3.5 → 2.x mit dem ZIP durch signiert ZIP und SBOM (Sigstore keyless), attestiert Provenienz und SBOM, verifiziert beides samt Gegenprobe mit manipulierter Kopie und hängt alles an das GitHub-Release. Jeder Folgejob prüft das ZIP gegen die im Build-Job festgehaltene SHA-256. Bei einem Tag veröffentlicht es nur, wenn auf genau diesem Commit jeder Job aus `.github/release-gate-required.tsv` (Release CI inkl. Gate-Kern und aller Matrixzellen, Playwright, Migration, Supply chain) in einem Push-Lauf abgeschlossen und grün ist (#51) — der eigene Workflow ist nicht Teil der Liste, das Gate wartet also nicht auf sich selbst. Rechte je Job: `docs/dev/ci-security-policy.md`. |
| **Supply chain** (`supply-chain.yml`) | Bei jedem Push und PR auf `main`/`development` und wöchentlich. Vier Jobs, alle Teil des Release-Gates und der Required Checks: *Workflow security* (Pins, Rechte, Injection, Trigger, Credentials, Caches, Runner – mit Fixtures; Release-Gate-Fixtures; Signatur-Manipulations-Fixtures; actionlint, pipefail-Scan), *Dependency audit (SCA)* (osv-scanner über jede in `.github/sca-lockfiles.tsv` gelistete Datei: npm, Composer und die Python-Abhängigkeiten von Semgrep; Abgleich mit Git, Dependabot und den vom Scanner gemeldeten Paketzahlen; `npm audit --omit=dev`; Fixtures), *Reproducible build and SBOM* (Bundle und ZIP je zweimal, SBOM schema-validiert), *Secret scan* (gitleaks über die volle Historie, geschwärzter Bericht, Fixtures). Regeln: `docs/dev/ci-security-policy.md`. |
| **Coverage** (`coverage-measure.yml`, `coverage.yml`) | `coverage-measure.yml` misst bei jedem Push und PR (PHPUnit mit Zweig-Instrumentierung, Jest) und prüft die Schwellen je Scope, je kritischem Modul und für geänderte Zeilen (`tests/coverage/gate.py`, Negativ-Fixtures, Sicherheitsmutanten). `coverage.yml` führt die Berichte des getesteten Commits zusammen, validiert Herkunft (Repository, Branch, SHA, Lauf, Versuch, Manifest) und lädt nach Coveralls über die offizielle Action mit `GITHUB_TOKEN` (nur Push auf `main`/`development`); ein Upload-Fehler ist ein externer Fehler, getrennt vom Gate. Details: [coverage.md](coverage.md) (#49, #55) |
| **Scorecard** (`scorecard.yml`) | OpenSSF Scorecard bei Push auf `main`, wöchentlich und bei Branch-Protection-Änderungen; veröffentlicht das Ergebnis (Badge) und lädt SARIF in Code Scanning. Informativ, kein Gate; kein Score zugesagt. |
| **Migration 1.3.5 → 2.0** (`migration-v1.yml`) | Installiert das Plugin von 2018, füllt es, aktualisiert auf diesen Stand und prüft Aktivität, Medium, Cues, Lücken, Einstellungen und Nutzerdaten (32 Prüfungen). Bei jedem Push und PR auf `main` und `development` und manuell, Moodle 4.5 / PHP 8.2. Vor einer Freigabe **verpflichtend**. |

Zur Fehlerstrenge in diesem Lauf: Die **Version-1-Phase** (Installation und
Befüllung) läuft mit `error_reporting=8191`, also ohne Deprecation-Meldungen.
Version 1 ist Code von 2018 auf einem Moodle, für das er nie geschrieben wurde;
was PHP davon hält, ist nicht die Frage dieses Jobs — und der Code verschwindet
ohnehin, sobald der Migrationspfad entfällt (siehe `docs/dev/v1-legacy-exit.md`).

Unmittelbar **vor** dem Upgrade wird `debug` auf 32767 gesetzt. Ab dort ist jede
ausgeführte Zeile entweder Moodles oder unsere, und das Protokoll wird
ungefiltert auf `exception`, `fatal error` und `debugging` durchsucht. Global zu
dämpfen wäre die bequeme Variante gewesen und hätte genau das verborgen, wofür
der Job existiert.
| **JMeter** (`load-jmeter.yml`) | Zweite, unabhängige Messung derselben Lesestrecke. Nur manuell, braucht eine JVM. Vor einer Freigabe **verpflichtend**, aber nie Teil des Push-Gates. Siehe `docs/dev/load-testing.md`. |

### Was das für eine Freigabe bedeutet

Ein grüner CI-Lauf belegt Lint, Unit-, Integrations- und Browsertests über die
gesamte unterstützte Matrix. Er belegt **nicht**:

- dass die Barrierefreiheitsprüfungen liefen (**Playwright/Axe**),
- dass das Verhalten unter Last unverändert ist (**k6**),
- dass eine zweite, unabhängige Lastmessung dasselbe sagt (**JMeter**),
- dass Moodle `main` unterstützt wird.

Diese vier sind vor einer Stable-Freigabe **einzeln** anzustoßen und ihr
Ergebnis festzuhalten — mit demselben SHA, sonst vergleichen sie nichts.
Ein „CI grün" ersetzt keinen davon.

## Fresh Install, Upgrade, Backup/Restore

Alle drei sind Teil der blockierenden Läufe; mit dem tatsächlichen ZIP
zusätzlich im Release-Artefakt-Workflow (4.5 und 5.3):

- **Fresh Install** führt `moodle-plugin-ci install` in jedem PHPUnit- und
  Behat-Job durch — 7 Läufe je Push, über beide Datenbanken.
- **Upgrade** wird von `tests/upgrade_test.php` abgedeckt, das eine V1-förmige
  Datenbank aufbaut und `xmldb_elang_upgrade()` darüber laufen lässt; dazu prüft
  `moodle-plugin-ci savepoints` die Savepoints im Lint-Job.

  Dieser Test definiert das V1-Schema allerdings **selbst** und kann damit nur
  bestätigen, womit er geschrieben wurde. Der Workflow `migration-v1.yml`
  schließt genau diese Lücke: dort stammt das Schema aus V1s eigener
  `db/install.xml`, installiert von Moodles eigenem Installer. Wenn beide
  auseinanderlaufen, zeigt es sich dort — und nur dort.
- **Backup/Restore** decken `tests/backup/restore_test.php`,
  `restore_integrity_test.php` (manipulierte Sicherungen, Zeiger, Inhalte,
  Lernendendaten) und `restore_scale_test.php` (Skalen) in **jeder**
  PHPUnit-Zelle ab — also auf 4.5 bis 5.3, PostgreSQL und MariaDB. Siehe
  `docs/dev/restore.md`.

Der geprüfte Pfad ist der einzige, den es gibt: **Version 1 → 2.0**. Keine
2.0-Beta wurde je veröffentlicht, es existieren also außerhalb von
Entwicklungsrechnern keine Installationen eines Zwischenstands, von denen aus
aktualisiert werden müsste. Alles andere ist eine Neuinstallation, und die
bekommt ihr Schema vollständig aus `db/install.xml` — was jeder der sieben
PHPUnit- und Behat-Läufe je Push mit `moodle-plugin-ci install` durchführt.

## Wie man den Nachweis führt

```bash
# Alle blockierenden Gates lokal, in derselben Form wie die CI:
bash mod/elang/tools/check_amd_builds.sh   # Grunt mit --max-lint-warnings=0
vendor/bin/phpunit -c mod/elang
vendor/bin/behat --config <behat.yml> --profile=chrome --tags=@mod_elang
```

`check_amd_builds.sh` aktualisiert vorher die Browserslist-Datenbank, und beide
CI-Workflows tun dasselbe im **Moodle**-Baum, in dem Grunt läuft — nicht im
Plugin-Verzeichnis. Ohne das weicht der Rollup-Build ab, und ein eingechecktes
Artefakt gilt als veraltet, obwohl sich nichts daran geändert hat.

### Der Migrationslauf bleibt ein Freigabe-Gate (P2-6)

`migration-v1.yml` ist **nicht** nach der 2.0-Stable-Freigabe abzuschalten. Der
Pfad 1.3.5 → 2.0 bleibt so lange real, wie irgendeine Site noch von V1 kommt —
und das endet nicht mit einer Freigabe, sondern erst mit dem Ausstieg, den
`docs/dev/v1-legacy-exit.md` an eine Bedingung knüpft. Wird der Job vorher
entfernt, verschwindet der einzige Nachweis, dass der Migrationscode noch tut,
was er soll, während der Code selbst stehen bleibt.

Wenn der Migrationspfad entfällt, verschwinden Job **und** Code gemeinsam.

Das ist zweimal passiert: in Inkrement 20 lokal, und danach auf `main`, weil
`moodle-release.yml` den Schritt gar nicht hatte, während `moodle-ci.yml` ihn
längst hatte. Zwei Workflows, die dasselbe Werkzeug aufrufen, brauchen dieselbe
Vorbereitung — sonst ist grün auf dem einen kein Hinweis auf den anderen.

**Rest-Risiko:** Erscheint zwischen dem lokalen Build und dem CI-Lauf eine neue
`caniuse-lite`-Version, können die Bytes erneut abweichen. Der Fix ist dann
immer derselbe: `tools/check_amd_builds.sh --sync=<Arbeitsbaum>` und die
Artefakte mit einchecken.
