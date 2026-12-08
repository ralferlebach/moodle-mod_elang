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
| PHP-8.1-Kompatibilität | PHP 8.4 | PHPCompatibility `testVersion 8.1-`, fail closed. Statischer Nachweis, **kein** Laufzeittest unter 8.1 (#31). |
| Stale files | 1 | keine Datei aus `db/removed_files.txt` vorhanden (`.github/scripts/check-stale-files.sh`) |
| Release-Gate-Fixtures | PHP 8.4 | `.github/scripts/test-release-gate.sh`: das Gate des Release-Workflows (`release-gate.sh`) muss bei grünen Pflicht-Workflows bestehen (auch wenn der eigene Lauf noch läuft) und bei fehlendem, fehlgeschlagenem, laufendem, übersprungenem, neutralem oder durch einen neueren roten Lauf überholtem Pflicht-Workflow ablehnen |
| Lasttest-Eingabe-Fixtures | PHP 8.4 | `.github/scripts/test-load-site.sh`: `load-site.sh` muss jede Dispatch-Eingabe der Lasttest-Workflows vor Gebrauch prüfen — Shell-Syntax, unbekannte Werte, Zahlen außerhalb des Bereichs, Nicht-http(s)-URLs und ein fehlendes Token-Secret werden abgelehnt, die vereinbarten Szenarien angenommen |
| Negativ-Fixture | PHP 8.4 | Kopie des Plugins mit je einem absichtlichen Fehler pro Gate (Syntaxfehler, fehlender Dateikopf, ungenutzte Variable, `readonly class`, wiederbelebte entfernte Datei). Jedes Gate **muss** daran scheitern, und zwar mit Exit 1 oder 2 und dem gepflanzten Befund in seiner Ausgabe; 126/127 (Werkzeug lief nicht) oder ein Fehler ohne den Befund zählen nicht als Ablehnung. Vorher muss jedes Werkzeug das unveränderte Plugin akzeptieren (Positivkontrolle). Die Skripte unter `.github/scripts/` werden immer über `bash` aufgerufen, damit ein verlorener Dateimodus (ZIP-Overlay) sie nicht lahmlegt. |

## Blockierend — Entwicklungszweige (`.github/workflows/moodle-ci.yml`)

| Job | Läufe | Was er prüft |
|---|---|---|
| `lint-php` | 2 (PHP 8.2, 8.4) | der Gate-Kern oben (inkl. Stale files und Negativ-Fixture) |
| `lint-js` | 1 | Grunt (ESLint, Stylelint, Rollup), `gherkinlint`, `phpdoc`, `mustache`, `validate`, `savepoints`, sowie `tsc`, Jest und die Reproduzierbarkeit des React-Bundles |
| `phpunit` | 8 | Moodle 4.5 / 5.0 / 5.1 / 5.2 / 5.3 × PHP 8.2–8.4 × PostgreSQL und MariaDB (5.3: PostgreSQL 17 / MariaDB 11.4); die Zelle 5.3 / PHP 8.3 / PostgreSQL misst Coverage |
| `behat` | 4 | Moodle 4.5, 5.1, 5.2 und 5.3, Chrome über Selenium; die 5.3-Zelle misst serverseitige Coverage. 5.0 bewusst nicht: zwischen 4.5 und 5.1 liegt keine Oberflächenänderung, die PHPUnit nicht schon abdeckt |
`CI complete` fordert alle vier.

## Blockierend — `main` (`.github/workflows/moodle-release.yml`)

| Job | Läufe | Was er prüft |
|---|---|---|
| `gate-core` | 2 (PHP 8.2, 8.4) | der Gate-Kern oben |
| `ci` | 8 | dieselbe Matrix; je Kombination die Prüfungen, die einen installierten Moodle-Baum brauchen (PHPDoc, Validate, Savepoints, Mustache, Grunt, tsc, Jest, Bundle), dazu PHPUnit **und** Behat (auch 5.0); die Zelle 5.3 / PHP 8.3 / PostgreSQL misst Coverage |

## Ausdrücklich **nicht** blockierend

| Prüfung | Warum |
|---|---|
| `phpunit-experimental`, `behat-experimental` (Moodle `main`) | Frühwarnung für die nächste Moodle-Version. Ein Bruch dort ist meist eine Änderung im Kern, kein Fehler hier; `continue-on-error` ist gesetzt. |
| `phpcpd` | Meldet Duplikate, informativ. |
| **Playwright** (`playwright.yml`) | Moodle 4.5 und 5.3, Chromium und Firefox, inklusive Axe. Läuft bei jedem Push und PR auf `main` und `development` und manuell; eigener Workflow, deshalb nicht in `CI complete`. Vor einer Freigabe **verpflichtend** grün. |
| **k6** (`load-k6.yml`) | Lastmessung, nur manuell. Ein Schwellwert im PR-Gate erzeugt auf geteilten Runnern Fehlalarme statt Erkenntnis. Szenarien und Schwellen: `docs/dev/load-testing.md`. |
| **Release-Artefakt** (`release-artefact.yml`) | Baut das ZIP, prüft Tag gegen `$plugin->release`, Bundle-Reproduzierbarkeit und entfernte Dateien, **installiert das ZIP** in ein frisches Moodle 4.5 **und** 5.3, legt eine Aktivität mit veröffentlichtem Inhalt an, **sichert den Kurs und stellt ihn wieder her** (beide Aktivitäten müssen danach ihre eigene veröffentlichte Version haben), führt die Migration 1.3.5 → 2.x mit dem ZIP durch und hängt Archiv samt SHA-256 an das GitHub-Release. Bei einem Tag veröffentlicht es nur, wenn auf genau diesem Commit die geforderten Workflows `Moodle Plugin Release CI`, `Playwright` und `Migration 1.3.5 → 2.0` abgeschlossen und grün sind (#51) — der eigene Workflow ist nicht Teil der Liste, das Gate wartet also nicht mehr auf sich selbst. |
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
