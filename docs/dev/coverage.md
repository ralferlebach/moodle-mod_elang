# Coverage, Branches, Mutation und Coveralls

Dieses Dokument beschreibt, wie mod_elang Testabdeckung misst, welche Schwellen
blockieren, wie Mutationstests die Aussagekraft der Tests prüfen und wie die
Berichte zu Coveralls gelangen (#49, #55 AK1/AK2/AK8, Nachtrag Coveralls vom
09.12.2026). Es gilt für den Stand, in dem es liegt; die Zahlen im Abschnitt
„Aktueller Stand" sind Messwerte mit Tree-SHA, keine Zusagen.

Seit 2026121700 entscheidet **ein** blockierender Pflichtcheck über Coverage
aller vier Scopes, kritische Module, Diff, Baseline und Mutation für genau den
geprüften Commit bzw. Merge-Kandidaten: `docs/dev/quality-gate.md`. Die
Zuordnung jeder Lücke in kritischen Bereichen steht in
`docs/dev/coverage-critical-gaps.md`.

## 1. Testpyramide und keine doppelten E2E-Kopien

| Ebene | Werkzeug | Was dort geprüft wird | Was dort bewusst **nicht** geprüft wird |
|---|---|---|---|
| Einheit | PHPUnit (`tests/local/**`), Jest (`js/tests/**`) | jede Entscheidung: Bewertung, Versuchsgrenzen, Lösungsfreigabe, Revisionen, Medienregeln, Migration/Rückbau, Privacy, Exportmaskierung, Autosave, Zeit-/Cue-Logik | Seitenaufbau, Browserverhalten |
| Integration | PHPUnit mit Datenbank (`tests/external/**`, `tests/backup/**`, `tests/privacy/**`, `tests/upgrade_test.php`, Mehrprozess-Tests) | Webservices mit Rollen/Kontext/Eigentum, Backup/Restore, Upgrade, Sperren und Wettläufe | Darstellung |
| Ende-zu-Ende | Behat (`tests/behat/*.feature`), Playwright (`tests/playwright/tests/*.spec.ts`) | dass Seiten, Formulare, Exporte und Player die geprüften Entscheidungen **anschließen**: Formularfluss, Schreib-Einstiegspunkte mit POST/sesskey, Berichtsfilter und Export-Bytes über die Oberfläche, Player/Editor im Browser, Barrierefreiheit, Layout | die Entscheidungstabellen selbst |

Regel gegen redundante E2E-Kopien: Eine Entscheidung wird genau einmal
vollständig (alle Zeilen ihrer Tabelle) auf der niedrigsten Ebene geprüft, die
sie erreicht. E2E-Szenarien nehmen je Entscheidung nur einen Vertreter pro
Ausgang, um die Verdrahtung zu zeigen. Beispiele:

| Entscheidung | vollständig | E2E nur Verdrahtung |
|---|---|---|
| Berichtsumfang bei Gruppen (ELA-01) | `tests/local/report/report_scope_test.php` | `tests/behat/report_groups.feature` (Export-Bytes, URL-Manipulation) |
| Schreib-Einstiegspunkte | `tests/write_entry_points_test.php` | `tests/behat/write_entry_points.feature` |
| Lösungsfreigabe/Versuchsgrenzen | `tests/local/domain/attempt_policy*_test.php` | `tests/behat/solution_policy.feature` |
| Autosave/Konflikte | `js/tests/autosave.test.ts`, `js/tests/critical-decisions.test.ts` | `tests/playwright/tests/studio.spec.ts` |
| Editor: Speichern/Veröffentlichen mit erwarteter Revision, Ablehnung, Sperre bei Problemen, Import, Medium (#43) | `js/tests/editor-app.test.tsx` (gegen `js/tests/helpers/server.ts`, einen In-Memory-Server mit der Revisionsregel von `version_manager`) | `tests/playwright/tests/studio.spec.ts` |
| Editor-Komponenten (Zeile, Lücke, Liste, Zeitleiste, Import-Dialog) | `js/tests/cue-row.test.tsx`, `js/tests/cue-list-timeline.test.tsx`, `js/tests/import-modal.test.tsx` | — |
| Medienregeln | `tests/local/domain/media_policy*_test.php` | Playwright Player-/Consent-Specs; `tests/behat/entry_pages.feature` (fremder Upload-Bereich, Formular ohne Quelle, Abbrechen) |
| V1-Migration und Rückbau | `tests/local/migration/*_test.php` | `tests/behat/cli_v1.feature` (Optionen, Rückfragen, Exitcodes der CLI-Skripte), `tests/behat/migration_page.feature` (Zustände und Bestätigungen der Seite) |
| Kursindex, Einstellungen, Export-/Berichtsseiten | — (Seitenlogik) | `tests/behat/entry_pages.feature` |

## 2. Scopes und Nenner (AK1)

Maßgeblich ist `tests/coverage/gate.json`. Jede Code-Datei des Repositorys
(`.php`, `.js`, `.mjs`, `.cjs`, `.ts`, `.tsx`) gehört genau einem Scope an oder
ist mit Begründung ausgeschlossen; eine Datei ohne beides lässt das Gate
scheitern (`code file in no coverage scope`). Der erste passende Scope in der
Reihenfolge der Datei gewinnt (`lib.php` gehört zu `php`, nicht zu `php_entry`).

| Scope | Umfang | gemessen durch |
|---|---|---|
| `php` | `classes/**`, `lib.php`, `mod_form.php`, `backup/**`, `db/**` | PHPUnit: Zeilen mit pcov, Branches mit Instrumentierung (Abschnitt 3) |
| `php_entry` | Seiten im Wurzelverzeichnis (`view.php`, `edit.php`, `media.php`, `report.php`, `transcript.php`, `index.php`, `admin_migrate_v1.php`), `settings.php`, `cli/**` | Behat und Playwright serverseitig (`tests/coverage/prepend.php`), Zeilen und Branches; die CLI-Skripte als Kindprozesse des Behat-Schritts (Abschnitt 3); diese Dateien beginnen mit `require(config.php)`, das PHPUnit nicht erneut ausführen kann |
| `amd` | `amd/src/**` | Jest (Istanbul), getrennt ausgewiesen |
| `ts` | `js/src/**` (TypeScript/React) | Jest (Istanbul), `collectCoverageFrom` schließt nie importierte Module ein |

Ausschlüsse (alle in `gate.json` mit Begründung):

| Ausschluss | Begründung |
|---|---|
| `tests/**`, `js/tests/**` | Testcode misst, wird nicht gemessen (einschließlich des Moodle-Datengenerators, den `tests/coverage.php` ebenfalls ausschließt) |
| `amd/build/**` | minifizierte Ausgabe von `amd/src`, über die Quelle gemessen |
| `js/vendor/**` | erzeugtes React-Bundle aus `js/src` und react/react-dom; über die Quelle gemessen, Drittcode (`thirdpartylibs.xml`) |
| `node_modules/**`, `vendor/**` | installierte Drittabhängigkeiten |
| `build.mjs` | esbuild-Aufruf; Entwicklungswerkzeug, dessen Ergebnis die Build-Konsistenzprüfung prüft |
| `tools/**` | Entwicklungswerkzeuge, per `.gitattributes` nicht im Release |
| `lang/**` | Stringtabellen ohne Logik (`tests/lang_strings_test.php`) |
| `version.php`, `db/access.php`, `db/services.php` | **deklarativ**: konstante Zuweisungen, die Moodle bei Installation/Upgrade liest, bevor irgendein Test oder Request gemessen wird. `tests/coverage_scope_test.php` prüft per Tokenizer, dass sie keine Bedingung, Schleife, Funktion oder Klasse enthalten; der Inhalt wird von `tests/external/security_contract_test.php` und `tests/write_entry_points_test.php` geprüft |

`tests/coverage.php` (Moodles Scope für den PHPUnit-Bericht) und `gate.json`
müssen dieselben PHP-Dateien ausschließen; `tests/coverage_scope_test.php`
prüft das und dass jede produktive PHP-Datei im Moodle-Scope liegt.

Keine pauschalen `@codeCoverageIgnore`/`istanbul ignore`, keine Muster- oder
Glob-Ausschlüsse einzelner Ausgänge. Jeder Ausschluss eines Ausgangs steht
**einzeln** in `tests/coverage/branch_exclusions.json` (Datei, Zeile,
Ausdruck bzw. Hinweiszeile und geschützte Codezeile, Ausgang, Kategorie,
Begründung):

- `outcomes`: PHP-Branch-Ausgänge, die `branches.php report` aus dem LCOV
  lässt. Ein Eintrag muss genau einen Ausgang der Instrumentierungskarte
  treffen (Datei, Zeile, Art, Ausdruck, Ausgang); ein veralteter, doppelter,
  unvollständiger oder **genommener** Eintrag (dann ist er nicht
  unerreichbar) bricht den Bericht ab. `tests/coverage_instrumentation_test.php`
  prüft die Liste bei jedem PHPUnit-Lauf gegen den Code. **Stand: leer.**
  Kein PHP-Ausgang ist ausgeschlossen; unerreichbare Ausgänge (z. B. das
  `die()` hinter `defined('MOODLE_INTERNAL') ||`) bleiben als ungedeckt im
  Nenner (Abschnitt 11).
- `istanbul`: die einzigen zulässigen `istanbul ignore`-Hinweise in `js/src`
  und `amd/src`; `php_ignore`: die einzigen zulässigen `@codeCoverageIgnore`
  in produktivem PHP (Stand: keiner). `tests/coverage/check_exclusions.py`
  (in `test_gate.sh`) scheitert an jedem Hinweis im Code, der nicht genau so
  gelistet ist, und an jedem Eintrag, dessen Hinweis nicht mehr im Code steht.

**TypeScript (`ts`), 10 Hinweise** (vorher 13). Entfernt statt ausgenommen:
`formatBytes` (Byte- und KB-Zweig, 2 Hinweise) ist exportiert und wird mit
seinen Grenzen 1024 B und 1 MB getestet (`js/tests/format-bytes.test.ts`);
die Einheiten gehören zum Vertrag der Funktion, auch wenn der Dialog derzeit
nur MB zeigt. `resync.ts` `mapPosition`: der Zweig `oldSpan <= 0` war
beweisbar tot (beide Bias-Zweige kehren zurück, außer wenn
`prefix < pos < oldTailStart`; Positionen sind ganze Codepoints, also
`oldSpan ≥ 2`) und ist entfernt. Mit den 10 verbleibenden Hinweisen misst der
Scope 100 % / 100 % (902/902, 418/418).

| Datei | Stelle | Kategorie | warum unerreichbar |
|---|---|---|---|
| `js/src/components/CueRow.tsx` | `addGapFromSelection`: `if (!textarea)` | ref-while-rendered | Schaltfläche und Textfeld werden gemeinsam gerendert; der Ref ist gesetzt, solange die Schaltfläche bedienbar ist |
| `js/src/components/EditorApp.tsx` | `handleSave`, `handlePublish`: `: save()` (2×) | effect-before-event | der Autosave-Controller entsteht in einem Effekt, der vor jedem möglichen Klick läuft (React führt ausstehende Effekte vor diskreten Ereignissen aus) |
| `js/src/components/EditorApp.tsx` | `repairProposal`: `if (index < 0)` | index-from-rendered-list | wird nur für die geöffnete Untertitelzeile aufgerufen, die aus derselben Liste stammt, die `cuesRef` in diesem Render hält |
| `js/src/components/EditorApp.tsx` | `repairCueByKey`: `if (index < 0)` | index-from-rendered-list | die Reparatur-Schaltfläche gehört zur geöffneten Zeile; kein Ereignis kann sie im selben Batch entfernen. Der Nachbarzweig `repaired === null` ist erreichbar (Abspielposition hat sich seit dem Render bewegt) und getestet |
| `js/src/components/ImportModal.tsx` | `focusable`: `?? []` | ref-while-rendered | der Tastatur-Listener wird vor dem Unmount entfernt, der Dialog-Ref ist also gesetzt |
| `js/src/components/ImportModal.tsx` | `preview`: leerer Text | disabled-control | die Prüfen-Schaltfläche ist bei leerem Text deaktiviert (React löst auf deaktivierten Schaltflächen kein `onClick` aus) |
| `js/src/components/ImportModal.tsx` | `apply`: `parsed === null` | disabled-control | beide Übernehmen-Schaltflächen sind bis zu einer erfolgreichen Prüfung deaktiviert |
| `js/src/components/RuleGapControl.tsx` | `handleApply`: `pending === null` | disabled-control | die Schaltfläche wird nur gerendert, solange ein Ergebnis vorliegt |
| `js/src/components/Timeline.tsx` | `handleDrag`: `if (!strip)` | ref-while-rendered | die Griffe sind Kinder des Streifens; sein Ref ist gesetzt, solange sie Ereignisse erhalten |

**AMD (`amd`)**: kein Hinweis. Die eine ungedeckte Zeile (`player.js`
`advance`: `if (!cue) return;`, die nächste offene Lücke stammt aus den
Cue-Elementen, `closest()` findet immer eine Cue) ist **nicht** ausgenommen,
sie zählt als ungedeckt (691/692 Zeilen, 183/184 Branches).

## 3. Wie gemessen wird

**PHP-Zeilen.** pcov im PHPUnit-Lauf, Clover-Bericht. PHPUnit wertet
`@covers` aus: eine Zeile zählt nur für Tests, die die Einheit ausdrücklich
abdecken (strenger als bloßes Ausführen). Das gilt identisch in der
Moodle-CI-Zelle, in `coverage-measure.yml` und lokal.

**PHP-Branches.** pcov kennt keine Branches. Xdebugs Branch-/Pfadmodus
(`--path-coverage`) ist unter Moodles PHPUnit-Bootstrap nicht nutzbar
(gemessen: Moodle 4.5, PHP 8.3, Xdebug 3.2: eine Testdatei mit 44 Tests
braucht mit Zeilen-Coverage 29 s und lief mit Pfad-Coverage nach über 10
Minuten noch; die Bewertungstests brachen mit 2 GB Speicherverbrauch in
`xdebug_get_code_coverage()` ab). Deshalb werden Branches wie bei Istanbul
durch Instrumentierung gemessen:

- `tests/coverage/branches.php instrument` schreibt für jede produktive
  PHP-Datei eine instrumentierte Kopie in ein separates Verzeichnis. Jede
  Entscheidung erhält eine Sonde, die ihren Ausgang zählt und den
  Originalwert unverändert zurückgibt: `if`/`elseif`/`while`/`do`/`for`
  (wahr/falsch), Ternär auch `?:` (wahr/falsch), `??` (links/rechts
  verwendet), `case` mit Anweisungen, `match`-Arm, `catch` (jeweils
  genommen). Sonden werden innerhalb bestehender Zeilen eingefügt; die
  Zeilennummern und damit die pcov-Zeilen desselben Laufs bleiben die des
  Originals (geprüft: gleiche Zeilenzahl, die Kopie muss parsen).
  Konstantausdrücke (Defaults, Konstanten, Attribute) bleiben unberührt.
- `tests/coverage/branch_include.php` (per `auto_prepend_file`) liefert die
  Kopien ausschließlich bei `include`/`require` aus; jede andere Dateioperation
  sieht das unveränderte Original. Tests, die Quelltext lesen (z. B.
  `upgrade_test.php`), prüfen also weiterhin das Original. Auf der Platte wird
  nichts umgeschrieben.
- `tests/coverage/branch_probe.php` sammelt die Zählungen je Prozess und
  schreibt sie bei Prozessende als JSON; `branches.php report` erzeugt daraus
  LCOV-`BRDA`-Sätze für **jeden** Ausgang, genommen oder nicht.

**Kurzschluss je Operand.** Seit 0805 zählt die Instrumentierung auch jeden
`&&`/`||`/`and`/`or` als eigene Entscheidung mit zwei Ausgängen: rechter
Operand ausgewertet bzw. übersprungen (für `&&` linker Operand wahr bzw.
falsch, für `||` umgekehrt). Damit muss jeder linke Operand jeder logischen
Verknüpfung beide Werte angenommen haben, damit beide Ausgänge zählen – wie
Istanbul die Operanden logischer Ausdrücke in JavaScript zählt. Eine Kette
`a && b || c` ergibt zwei Entscheidungen (`a` und `a && b`); der Wert des
letzten Operanden wird von der umgebenden Entscheidung (`if`, Ternär) erfasst,
in einem bloßen `return a && b;` nicht. Eine frühe Rückkehr ist keine eigene
Entscheidung: gezählt wird die Bedingung davor (`if` wahr/falsch).
`tests/coverage_instrumentation_test.php` belegt die Zählung mit exakt
erwarteten Ausgangszahlen auf einer Fixture
(`tests/fixtures/coverage/branchplugin`: `&&`, `||`, Kette, `??`, `?:`,
verschachtelte Ternäre, `match` mit `default`, frühe Rückkehr, `switch`,
`catch`), dass die instrumentierte Kopie dieselben Werte liefert wie das
Original, und dass eine nie geladene Datei mit allen Ausgängen auf 0 im
Bericht steht (sie senkt die Quote, statt aus dem Nenner zu fallen). Für
Zeilen gilt dasselbe über den Clover-Bericht und die Vollständigkeitsprüfung
des Gates (`in scope … but in no report`); `test_gate.sh` zeigt, dass eine
Datei mit Ausgängen auf 0 die Quote halbiert.

**Warum keine Pfadabdeckung (Xdebug).** Xdebugs Branch-/Pfadmodus läuft
unter Moodles PHPUnit-Bootstrap nicht durch (Messung oben). Pfadabdeckung
zählt außerdem jede Kombination von Grundblöcken einer Funktion; schon wenige
unabhängige `if` ergeben exponentiell viele Pfade, von denen die meisten
fachlich gleichwertig oder unmöglich sind, und keine Schwelle der Issues
bezieht sich auf Pfade. Die Ausgangsmessung deckt dagegen jede Entscheidung
(beide Ausgänge), jeden kurzschließenden Operanden, jeden `??`, jeden
`case`/`match`-Arm und jeden `catch` ab; Wechselwirkungen mehrerer
Entscheidungen prüft die Mutationsanalyse der kritischen Module (Abschnitt 5).
Die Messung ist keine Pfadmessung und wird nicht so bezeichnet.

Grenzen: Kindprozesse der Mehrprozess-Tests laden kein `auto_prepend_file`
und zählen daher keine Branches (ihre Zeilen zählen ebenfalls nicht, da pcov
nur den PHPUnit-Prozess misst). `xor` schließt nicht kurz und ist kein
eigener Ausgang. `switch` ohne `default` hat keinen gezählten
„kein Fall"-Ausgang.

**Gate-Abgleich (keine stillen Ausschlüsse).** Der PHPUnit-Lauf instrumentiert
beide PHP-Scopes (`php` und `php_entry`), weil dieselbe Karte auch die
Browserläufe bedient. Das Gate des PHPUnit-Jobs beurteilt `--scope php`;
die Ausgänge der Einstiegspunkte stehen im selben Bericht, gehören aber zum
Scope `php_entry`, den `coverage.yml` über die zusammengeführten Berichte von
PHPUnit, Behat und Playwright beurteilt. `gate.py` weist das für jeden Lauf
aus („Branch outcomes in the reports: … = php … + php_entry … (scope not
judged in this run). None is dropped by the gate.") und schreibt jeden
Ausgang mit Scope, Art und Ausdruck nach `outcomes.json`. Ausgänge einer
Datei außerhalb jedes Scopes lassen das Gate scheitern. Siehe Abschnitt 11
für die Auflösung „85,89 % roh gegen 95,35 % Gate".

Für `php_entry` (Seiten, `settings.php`, CLI) messen die Behat- und
Playwright-Läufe Zeilen und Branches auf dem Server: `prepend.php` zeichnet
je Request die Zeilen mit pcov auf und lädt `branch_include.php`, sodass die
instrumentierten Kopien ausgeliefert werden (Abschnitt 8). Zwei Messdetails:

- **Zeilen wie PHPUnit zählen.** pcov meldet nur, was die Engine übersetzt:
  die erste Zeile einer Datei, aber nie die schließende Zeile `]);` einer
  mehrzeiligen Anweisung, und weder ein `const` auf Dateiebene noch ein
  `define()` mit Literal. PHPUnits Bericht, mit dem der Collector die
  Browserberichte je Zeile vereinigt und der für nie geladene Dateien den
  Nenner liefert, nimmt die ausführbaren Zeilen aus der statischen Analyse
  von php-code-coverage und rechnet eine gelaufene Zeile ihrem ganzen
  Grundblock zu. Roh vereinigt blieben dadurch je Seite einige Zeilen
  ungedeckt, so gründlich die Seite auch getestet ist. `merge.php` wendet
  deshalb mit `<moodle> <plugin>` dieselben drei Schritte wie
  php-code-coverage an (nur statisch ausführbare Zeilen, Grundblock,
  `@codeCoverageIgnore`), mit dem php-code-coverage des getesteten
  Moodle-Baums; ohne ihn bricht es ab statt anders zu zählen. `report.php`
  hält seine Seiteneinstellungen deshalb in Variablen statt Konstanten.
- **CLI-Skripte.** Die Skripte in `cli/` laufen in Behat
  (`tests/behat/cli_v1.feature`) als eigener PHP-Prozess gegen die
  Behat-Site (`BEHAT_CLI=1`, wie ein Administrator sie startet), mit
  Prüfung von Exitcode, Ausgabe und dem, was in der Datenbank steht. Im
  Coverage-Lauf startet der Schritt sie mit `prepend.php` und
  `ELANG_COVERAGE_CLI=1` (nur dann misst `prepend.php` außerhalb des
  Webservers) über `tests/coverage/cli_launcher.php`: PHPs CLI öffnet das
  auf der Kommandozeile genannte Skript, bevor `auto_prepend_file` läuft,
  sodass ein direkt gestartetes Skript nie die instrumentierte Kopie wäre;
  der Launcher bindet es mit unverändertem `argv` per `include` ein.
  Entschieden gegen PHPUnit-Kindprozesse: die Skripte binden
  `config.php` selbst ein und würden sich mit der echten statt der
  PHPUnit-Site verbinden; ein Umbiegen hätte mehr Testinfrastruktur als
  Prüfung bedeutet, während `BEHAT_CLI` genau dafür im Kern vorgesehen ist.

**AMD und TypeScript.** Jest mit Istanbul (`package.json`:
`collectCoverageFrom` = `js/src/**/*.{ts,tsx}` ohne `.d.ts`, plus
`amd/src/**/*.js`), Zeilen und Branches, Berichte LCOV, Cobertura, Clover,
HTML, JSON-Summary. React-Komponenten werden mit `@testing-library/react`
16.3.3 und `@testing-library/dom` 10.4.2 (exakt gepinnte
Entwicklungsabhängigkeiten, nicht im Release) gerendert und bedient; die
Tests übersetzen mit den ausgelieferten englischen Strings aus
`lang/en/elang.php` (`js/tests/helpers/strings.ts`), sodass ein Schlüssel,
den eine Komponente anfragt und das Sprachpaket nicht hat, den Test scheitern
lässt, und Platzhalter mit ihren eingesetzten Werten geprüft werden.

Die AMD-Module (`amd/src/*.js`) sind ES-Module, die Moodles Grunt erst beim
Bauen in `define()`-Aufrufe übersetzt; Jest lädt die Quelle direkt. Ihre
Kern-Abhängigkeiten zeigt `moduleNameMapper` in `package.json` auf kleine
Doppel in `js/tests/support/core/` (`core/ajax` mit einer Antwort je
Webservice, die unerwartete Aufrufe ablehnt; `core/str` antwortet aus dem
echten `lang/en/elang.php`, sodass Platzhalter wie `%score%` oder `{$a}` gegen
den wirklichen String geprüft werden und fehlende Schlüssel auffallen;
`core/log`, `core/notification`), `mod_elang/*` auf `amd/src`.
`js/tests/support/amd.ts` lädt je Test eine frische Kopie von Modul und
Doppeln (der Player hat Modulzustand); `js/tests/support/player.ts` stellt die
Player-Seite nach `templates/player.mustache` und einen kleinen
Versuchs-Server mit der Wiederholungsregel von
`attempt_manager::submit_response` bereit. Die Tests liegen in
`js/tests/amd/` (Editor-Bootstrap; Player: Start/Fortsetzen, Antworten und
Hinweise, Medien/Einwilligung/Vollbild/Höhenbudget, Wiedergabe und
Cue-Stopps, Fortschritt und Abschluss). Für die Wiedergabe ersetzt eine
kleine Uhr das Medium (jsdom spielt nichts ab), die sich in den vom Player
genutzten Punkten wie ein Browser verhält: `currentTime` setzen ist ein Seek
und meldet `seeked` asynchron.

## 4. Schwellen und Gates (AK3)

| Gate | Schwelle | wo |
|---|---|---|
| je Scope `php`, `amd`, `ts` | ≥ 98 % Zeilen, ≥ 95 % Branches; Branches müssen gemessen sein | `coverage-measure.yml`, Job `gate` (Push und Pull Request) |
| `php_entry` | ≥ 98 % / ≥ 95 %; Branches müssen gemessen sein (`--require-branches php_entry`) | `coverage.yml`, Job `gate` (nach allen Testläufen eines Pushes, über die zusammengeführten Berichte von PHPUnit, Behat und Playwright) |
| kritische Module | ≥ 98 % / ≥ 95 %: Bewertung, Versuchsregeln/-verwaltung, version_manager, V1-Rückbau und Manifest, Medienregeln, Privacy-Provider, Webservice-Zugriffsprüfung, Autosave/Webservice-Client, Player-Wiedergabeentscheidungen | beide Gates |
| Diff-Gate | ≥ 95 % der neuen oder geänderten ausführbaren Zeilen (gegen PR-Basis bzw. vorherigen Push) | `coverage-measure.yml` |
| Vollständigkeit | jede Datei eines Scopes muss in einem Bericht stehen; jede Code-Datei muss einem Scope angehören oder begründet ausgeschlossen sein | beide Gates |

`tests/coverage/gate.py` endet mit 0 (bestanden), 1 (Gate verfehlt) oder 2
(Eingabefehler: fehlender, leerer oder kaputter Bericht, absoluter Pfad,
unbekannte Diff-Basis). Ein Eingabefehler ist nie ein Bestehen. Es schreibt
`summary.json`, `summary.md` und `gaps.txt` (ungedeckte Zeilen und nicht
genommene Branches je Datei).

Negativ-Fixtures (DoD2): `tests/coverage/test_gate.sh` läuft vor jedem Gate.
Es zeigt mit synthetischen Eingaben, dass das Gate scheitert, wenn ein neues
Modul ungetestet ist (fehlt im Bericht / 0 % im Diff), wenn eine
Zugriffsprüfung eines kritischen Moduls nicht mehr getestet ist, wenn
Branches nicht gemessen wurden, bei unklassifiziertem Code und bei kaputten
Eingaben. `tests/coverage/security_mutants.py` entfernt in der Testsite-Kopie
echte Sicherheitsprüfungen (Capabilities `mod/elang:attempt`,
`mod/elang:manage`, `mod/elang:useregex`, `exporttranscript`, die Bindung
eines Versuchs an Versionen seiner Aktivität, das Verbot von Zugangsdaten in
Medienlinks) und verlangt, dass die zuständigen Tests dann scheitern — nach
einer Positivkontrolle auf unverändertem Code.

## 5. Mutationstests (AK4)

| Werkzeug | Module | Aufruf |
|---|---|---|
| Infection 0.29.14 (PHPUnit, pcov) | `tests/coverage/mutation.json`: grading, attempt, version_manager, v1_decommission, media_policy, privacy | `bash tests/coverage/mutation.sh <moodle> <infection> <modul> <ausgabe>` |
| Stryker 8.7.1 (Jest) | `tests/coverage/stryker.conf.json`: `js/src/studio/autosave.ts`, `js/src/api/service.ts`, `js/src/studio/cue-validation.ts`, `js/src/studio/mediacheck.ts`, `js/src/studio/mask.ts`, `js/src/studio/time.ts`, `js/src/components/EditorApp.tsx`, `js/src/components/ImportModal.tsx`, `amd/src/playback.js` | `bash tests/coverage/stryker.sh <verzeichnis mit stryker>`; das Verzeichnis enthält `@stryker-mutator/core`, `@stryker-mutator/jest-runner` (8.7.1) und `typescript` in der Version aus `package-lock.json` (Strykers Kern lädt es für die tsconfig) |
| Stryker 8.7.1 (Jest) | Entscheidungscode von `amd/src/player.js` (Zeilenbereiche in `stryker-player.conf.json`: Fehlertext und Platzhalter, Anbieter-Einwilligung, Ergebnisanzeige, Absenden/Verlassen/Enter, Cue-Stopp und Fortsetzen, aktive Cue, Abschluss, Fortsetzen eines Versuchs; nach Verschiebungen im Code anzupassen) | `bash tests/coverage/stryker.sh <verzeichnis mit stryker> tests/coverage/stryker-player.conf.json` (ca. 17 min) |

Infection läuft im Moodle-Wurzelverzeichnis einer initialisierten
PHPUnit-Testsite; `mutation.sh` erzeugt je Modul eine PHPUnit-Konfiguration
mit genau den Tests des Moduls und eine Infection-Konfiguration. Infections
eigener Prozess lädt Moodle nur bis zum Klassenlader
(`tests/coverage/infection_bootstrap.php`, `ABORT_AFTER_CONFIG`). Tests mit
Kindprozessen sind nicht gelistet: ihre Kinder laden den unmutierten Code.

Ziel: ≥ 90 % MSI über nicht äquivalente Mutanten je Modul; jeder
überlebende sicherheitsrelevante Mutant wird durch einen Test getötet, nie
als äquivalent eingestuft. `mutation.sh` prüft das blockierend: nach dem
Infection-Lauf berechnet `tests/coverage/mutation_report.py` die MSI über
alle und über nicht äquivalente Mutanten (`report.log`) und scheitert, wenn
ein Überlebender (entkommen oder ungedeckt) nicht in
`tests/coverage/mutation_equivalents.json` steht oder die MSI über nicht
äquivalente Mutanten unter `min_msi` liegt. Ein Eintrag gilt nur für dieselbe
Datei, denselben Mutator, dieselbe Original- und dieselbe mutierte Zeile:
Ändert sich die Zeile, muss der Mutant neu geprüft werden. Kommt derselbe
Schlüssel im Lauf an mehreren Stellen vor, gilt ein Eintrag nur mit
umschließender Funktion (`function`) und, wenn nötig, Position darin
(`occurrence`), sonst deckt er keine dieser Stellen (seit 2026121701,
`tests/coverage/occurrence.py`; Fixture „mehrdeutiger Schlüssel“ in
`test_gate.sh`). Eine deklarierte Quelldatei ohne Mutanten braucht eine
Begründung (`without_mutants` in `mutation.json`). Jeder Überlebende
ist damit entweder ein geprüfter äquivalenter Mutant oder muss durch einen
Test getötet werden; ein bestandener Lauf hat 100 % über nicht äquivalente
Mutanten, `min_msi` bleibt als zweite Schranke geprüft. Ein Infection-Fehler
(Exitcode ≠ 0, Syntaxfehler eines Mutanten) ist nie ein PASS; die Fixtures in
`tests/coverage/test_gate.sh` prüfen das Skript selbst.

Für Stryker gilt dieselbe Regel: `stryker.sh` ruft nach dem Lauf
`tests/coverage/stryker_report.py` mit dem JSON-Bericht des Laufs und
`tests/coverage/stryker_equivalents.json` (Modul `editor` für
`stryker.conf.json`, `player` für `stryker-player.conf.json`) auf. Ein
Überlebender (Survived oder NoCoverage) gilt nur als geprüft äquivalent bei
gleicher Datei, gleichem Mutator, gleicher Quellzeile, gleichem ersetzten
Ausdruck und gleicher Ersetzung (bei mehreren Stellen zusätzlich Funktion und
Position, wie oben); sonst scheitert der Lauf, ebenso unter 90 % über nicht
äquivalente Mutanten. `RuntimeError` zählt als erkannt nur bei Strykers
Endlosschleifen-Schutz oder einem Absturz mit Fundstelle in der mutierten
Datei, `CompileError` nur mit Compiler-Diagnose (nicht ausführbar,
ausgewiesen), `Ignored` nur als genehmigter Ausschluss (`ignored` in
`stryker_equivalents.json`); jeder andere solche Status, insbesondere ein
Werkzeug- oder Umgebungsfehler, macht den Lauf ungültig. Jeder Eintrag beider Listen hat eine
Begründungsklasse, die im Kopf der Liste ausformuliert ist; `test_gate.sh`
prüft, dass jeder Eintrag vollständig ist und jede Klasse existiert und
verwendet wird.

Ein Modul kann `exclude_groups` nennen: PHPUnit-Gruppen seiner Testdateien,
die nur im Mutationslauf fehlen. Bewertung nutzt das für den
Höchstgrößen-Kostentest von `content_validator_test` (Gruppe
`mod_elang_budget`, 30-MB-Nutzlast, Zeit- und Speichergrenzen): er misst
Kosten, keine Bewertungsentscheidung, und wurde unter Infections
Coverage-Lauf abgebrochen. Er läuft in jeder normalen PHPUnit-Suite
unverändert mit; alle übrigen Tests der Datei (Regex-Budget, Grenzen,
Fuzzing) sind Teil des Mutationslaufs.

Die Äquivalenzklassen und jede einzelne Stelle stehen in Abschnitt 10
(Tabellen je Modul); die Infection-JSON-Berichte der Nachweise enthalten die
vollständigen Diffs.

## 6. Coveralls und Collector (#55)

`coverage.yml` führt keine Tests aus. Es sammelt die Berichte der Testläufe
genau eines gepushten Commits und veröffentlicht sie als **einen**
Coveralls-Build:

1. `select_runs.py` bestimmt die Läufe: automatisch Head-SHA und Head-Branch
   des auslösenden Push-Laufs (`workflow_run`), manuell den im Dialog
   gewählten Branch (nie ein Tag) und dessen aktuellen Head oder einen
   optionalen historischen SHA. Ein Lauf zählt nur, wenn Workflow-Datei und
   -Name, Ereignis `push`, Head-SHA, Head-Branch, Repository und
   Head-Repository passen; vom selben Workflow zählt der neueste Lauf (Nummer,
   dann Versuch). Fehlende, rote oder laufende Pflichtläufe: automatisch grün
   mit „Not published", manuell **Fehler**. Mehrere automatische Auslöser:
   nur der zuletzt fertige sammelt. Ein Commit, der nicht mehr Branch-Head
   ist, wird automatisch nicht als aktuell veröffentlicht.
2. `collect.py` lädt nur die `coverage-*`-Artefakte dieser Läufe (je
   Browsersuite zwei Berichte: Zeilen `behat.lcov`/`playwright.lcov` und
   Branches `behatbranches.lcov`/`playwrightbranches.lcov`) und
   verweigert bei jedem Widerspruch: anderes Repository, anderer SHA, Ref,
   Ereignis, Lauf, Laufversuch oder Workflow im Manifest, unerwartetes
   Artefakt, unerwartete Datei oder symbolischer Link, fehlendes Artefakt oder
   Bericht, absoluter oder ausbrechender Pfad, Datei, die im getesteten Commit
   nicht existiert, produktive Datei ohne jeden Bericht. Es führt die Berichte
   je Datei und Zeile zusammen (eine Zeile ist gedeckt, wenn ein Bericht sie
   deckt), sodass eine von PHPUnit, Behat und Playwright gemessene Datei
   **einmal** zählt; die Ausgabe ist sortiert und byteweise reproduzierbar.
   Das Pre-Publish-Manifest (`publish.json`) nennt jede Eingabe mit SHA-256,
   Lauf, Versuch und Job sowie die Summen und erscheint in der Job-Summary.
3. Job `gate`: das interne Gate über alle Scopes, getrennt von der
   Veröffentlichung.
4. Job `publish`: prüft, dass der Bericht byteweise der validierte ist, und
   sendet ihn mit der offiziellen `coverallsapp/github-action` (per Commit-SHA
   gepinnt, Reporter v0.6.15) und ausschließlich dem automatisch
   bereitgestellten `GITHUB_TOKEN`, zugeordnet zu getestetem SHA und Branch.
   Scheitert der Upload, meldet `upload_outcome.sh` einen **externen** Fehler
   (Exit 3: „Coveralls (external service)", nichts Neues veröffentlicht, Badge
   nicht aktuell, internes Gate unberührt) — nie als Coverage-Ergebnis.

Rechte: global `contents: read`, je Job nur `contents: read` und für die
Laufauswahl `actions: read`; jeder Checkout ohne gespeicherte Zugangsdaten;
Ereignisdaten und Lauf-IDs nur über `env:`. Keine Pull-Request-Auslösung,
keine Forks, keine weiteren Secrets. Veröffentlicht wird für `main` und
`development`.

Fixture-Nachweis: `tests/coverage/test_gate.sh` (Abschnitte `select_runs.py`,
`collect.py`, `upload_outcome.sh`, `coverage.yml`). Mit
`COVERALLS_REPORTER_BIN` läuft zusätzlich der echte Reporter gegen einen
lokalen Stub-Dienst, der mit 500 antwortet.

Extern und nur nach dem Push durch den Owner möglich: der erste echte
Coveralls-Build und das Badge.

## 7. Reproduktion

```bash
# Gate-, Collector- und Auswahl-Fixtures (nur bash, git, python3)
bash tests/coverage/test_gate.sh

# Jest mit Coverage (TS und AMD)
npm ci && npx jest --coverage

# PHPUnit mit Zeilen und Branches auf einer initialisierten Testsite
cd <moodle>
php admin/tool/phpunit/cli/util.php --buildcomponentconfigs
php mod/elang/tests/coverage/branches.php instrument . mod/elang /tmp/instr
mkdir -p /tmp/hits
ELANG_BRANCH_DIR=/tmp/hits ELANG_BRANCH_INCLUDE=/tmp/instr/includemap.json \
  php -d auto_prepend_file=mod/elang/tests/coverage/branch_include.php \
      -d pcov.enabled=1 -d pcov.directory=$PWD/mod/elang \
      vendor/bin/phpunit -c mod/elang/phpunit.xml --coverage-clover /tmp/clover.xml
php mod/elang/tests/coverage/branches.php report /tmp/instr/branchmap.json /tmp/hits /tmp/phpbranches.lcov

# Gate (lokal: absolute Pfade des Clover-Berichts mit --strip entfernen)
python3 tests/coverage/gate.py --config tests/coverage/gate.json --root . \
  --clover /tmp/clover.xml --lcov /tmp/phpbranches.lcov --lcov coverage/lcov.info \
  --strip <moodle>/mod/elang/ --scope php --scope amd --scope ts \
  --require-branches php --require-branches amd --require-branches ts --out /tmp/gate

# Einstiegspunkte (php_entry) mit Behat und Playwright auf einer Behat-Site:
# vor dem Start des Webservers instrumentieren, den Server mit prepend.php,
# pcov und der Include-Map starten, danach Zeilen und Branches berichten.
php mod/elang/tests/coverage/branches.php instrument . mod/elang /tmp/instr
mkdir -p /tmp/lines /tmp/branchhits
ELANG_COVERAGE_DIR=/tmp/lines ELANG_COVERAGE_PLUGINDIR=$PWD/mod/elang \
ELANG_BRANCH_INCLUDE=/tmp/instr/includemap.json ELANG_BRANCH_DIR=/tmp/branchhits \
  php -d pcov.enabled=1 -d pcov.directory=$PWD/mod/elang \
      -d auto_prepend_file=$PWD/mod/elang/tests/coverage/prepend.php -S <behat_wwwroot> -t . &
# Behat aus derselben Shell (dieselben Variablen: der CLI-Schritt misst seine
# Kindprozesse), danach ggf. Playwright gegen einen ebenso gestarteten Server
vendor/bin/behat --config <behat.yml> mod/elang/tests/behat/cli_v1.feature
php mod/elang/tests/coverage/merge.php /tmp/lines /tmp/entry.lcov . mod/elang
php mod/elang/tests/coverage/branches.php report /tmp/instr/branchmap.json /tmp/branchhits /tmp/entrybranches.lcov
python3 tests/coverage/gate.py --config tests/coverage/gate.json --root . \
  --clover /tmp/clover.xml --strip <moodle>/mod/elang/ --lcov /tmp/entry.lcov --lcov /tmp/entrybranches.lcov \
  --scope php_entry --require-branches php_entry --out /tmp/gate-entry

# Sicherheits-Negativfixture und Mutation
python3 mod/elang/tests/coverage/security_mutants.py <moodle>
bash mod/elang/tests/coverage/mutation.sh <moodle> <infection> media_policy /tmp/mut
```

## 8. Browser-Branches der Einstiegspunkte (CI)

Die Coverage-Zellen der Browsersuiten messen `php_entry` vollständig — Behat
in `moodle-ci.yml` (Push auf `development`) und `moodle-release.yml` (Push auf
`main`), jeweils Moodle 5.3, sowie Playwright in `playwright.yml` (5.3). Je
Zelle zwei Schritte um den bestehenden Testlauf, kein zusätzlicher Lauf:

1. **Vor dem Webserverstart:** `branches.php instrument moodle <plugindir>
   $RUNNER_TEMP/instr` (Plugin-Verzeichnis über `plugindir.sh` bzw.
   `$PLUGINDIR`, weil 5.1+ aus `public/` ausliefert). Der Testschritt
   exportiert zusätzlich `ELANG_BRANCH_INCLUDE` (Include-Map) und
   `ELANG_BRANCH_DIR`; der Webserver, den moodle-plugin-ci bzw. der
   Playwright-Schritt startet, und die vom Behat-Schritt gestarteten
   CLI-Skripte erben sie. Die Playwright-Zelle installiert dafür zuerst Moodles
   eigene, per `composer.lock` des Moodle-Zweigs gepinnte
   Entwicklungsabhängigkeiten (`--no-scripts`), die Behat-Zellen haben sie
   über moodle-plugin-ci bereits.
2. **Nach dem Lauf:** `merge.php <Requests> behat.lcov moodle <plugindir>`
   (Zeilen wie PHPUnit gezählt, Abschnitt 3), `branches.php report …
   behatbranches.lcov` und `keep.sh` für beide; hochgeladen im bestehenden
   Artefakt (`coverage-behat`, `coverage-MOODLE_503_STABLE`,
   `coverage-playwright`). `collect.py` erwartet die Branch-Berichte und
   weist ein Artefakt ohne sie ab (Fixture in `test_gate.sh`);
   `coverage.yml` verlangt `--require-branches php_entry`.

Regeln nach #51 in den geänderten Workflows: Actions per Commit-SHA gepinnt,
kein Checkout mit gespeicherten Zugangsdaten, Token nur `contents: read`
(`moodle-ci.yml` hat dafür einen globalen `permissions`-Block erhalten),
`set -euo pipefail` in den neuen Schritten; geprüft mit actionlint,
`check-workflow-security.py` und `check-workflow-shells.py`.

**Bewusst ungedeckte Ausgänge (keine Ignore-Annotation):** Die Schwelle gilt
je Scope; die folgenden Ausgänge sind durch keinen Request erreichbar und
bleiben als ungedeckt gezählt, statt ausgenommen zu werden:

| Stelle | Ausgang | Warum unerreichbar |
|---|---|---|
| `media.php:105` (bis 0804: Z. 92) `$data->mediaurl ?? ''` | rechte Seite | Die Seite setzt `mediaurl` immer per `set_data()`; ein Textfeld ohne übermittelten Wert exportiert diesen Standardwert, auch bei einem POST ohne das Feld (Behat `entry_pages.feature` sendet genau das). |
| `report.php:213/214` `$formdata->filterfrom/filterto ?? 0` | rechte Seite | Ein optionaler `date_selector` exportiert immer `0` oder einen Zeitstempel, auch wenn alle seine Felder fehlen (geprüft mit einer Filteranfrage ohne Felder). |

Zwei frühere Verteidigungszweige ohne erreichbaren Ausgang wurden entfernt
statt ausgenommen: `settings.php` prüfte `$hassiteconfig`, das der Kern beim
Einbinden der `settings.php` eines Aktivitätsmoduls immer als wahr übergibt
(`core\plugininfo\mod::load_settings()` kehrt sonst vorher zurück); in
`report.php` war die Prüfung des Filterformulars auf `null` nach der
Scope-Prüfung nie falsch und ist in diese Prüfung gezogen.

## 9. ELA-Regressionen und CI-Zuordnung (DoD3)

Alle 24 Befunde des Audits (ELA-01 bis ELA-24) mit ihrem Issue, den
Regressionstests im Repository und den CI-Jobs, die sie ausführen.
Maschinenlesbar in `tests/coverage/ela_regressions.json`;
`tests/coverage/check_ela.py` (läuft in `tests/coverage/test_gate.sh`, also im
Job `gate` von `coverage-measure.yml`) prüft bei jedem Lauf, dass jede genannte
Testdatei existiert, jeder mit `datei::name` genannte Test in seiner Datei
steht, jeder CI-Job in seinem Workflow existiert, jede Kennung genau einmal
vorkommt und die Tabelle unten exakt der JSON-Datei entspricht.

Zuordnung ELA ↔ Issue: „Issue-Titel" = Titel `[ELA-xx]` der offenen Issues
im Issue-Export vom 10.12.2026; „Repository" = im Repository zusammen mit der
Issue-Nummer genannt (CHANGELOG, frühere Fassung dieses Abschnitts);
„Issue-Titel (Abruf 16.12.2026)" = Titel der geschlossenen Issue-Seite, am
16.12.2026 gelesen; „Audit 11.12.2026" = Titel laut CI-Nachabnahme (Seite
selbst nicht abrufbar); „Issue-Titel (Re-Audit 17.12.2026)" = #33, #40,
#42, #45: zuvor aus der fortlaufenden Nummerierung #32…#55 = ELA-01…ELA-24
abgeleitet, vom Re-Audit 2026121700 (#49 DoD1) gegen die Issue-Titel
bestätigt. Abgeleitete, unbestätigte Zuordnungen gibt es damit keine mehr.
Delta der Zuordnung: `docs/dev/coverage-critical-gaps.md`.

<!-- ela-table:start -->
| ELA | Issue | Zuordnung | Gegenstand | Regressionstests | CI-Jobs (Workflow: Job) |
|---|---|---|---|---|---|
| ELA-01 | #32 | Repository | Report scope with groups fails closed; detail and delete use the report's scope | `tests/local/report/report_scope_test.php`<br>`tests/local/report/attempt_report_filters_test.php`<br>`tests/behat/report_groups.feature` | `moodle-ci.yml:phpunit`<br>`moodle-ci.yml:behat`<br>`moodle-release.yml:ci`<br>`coverage-measure.yml:php` |
| ELA-02 | #33 | Issue-Titel (Re-Audit 17.12.2026) | One content validator for every write path; restore fails closed | `tests/local/domain/content_channel_test.php`<br>`tests/local/domain/content_validator_test.php`<br>`tests/local/domain/content_validator_shapes_test.php`<br>`tests/backup/restore_malformed_test.php` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci`<br>`coverage-measure.yml:php` |
| ELA-03 | #34 | Issue-Titel (Abruf 16.12.2026) | Restore references and the published pointer fail closed: old ids only as mapping input, attempts and responses of the own versions, content hash and totals checked | `tests/backup/restore_integrity_test.php::test_pointer_manipulations_fail_closed`<br>`tests/backup/restore_integrity_test.php::test_an_inconsistent_pointer_yields_no_foreign_data`<br>`tests/backup/restore_integrity_test.php::test_an_attempt_on_a_foreign_version_yields_no_foreign_data`<br>`tests/backup/restore_integrity_test.php::test_unmappable_learner_records_are_left_out`<br>`tests/backup/restore_integrity_test.php::test_a_genuine_copy_is_complete_and_reproducible`<br>`tests/backup/restore_integrity_test.php::test_attempt_totals_must_follow_from_the_restored_answers`<br>`tests/local/domain/restored_attempts_test.php`<br>`tests/backup/restore_test.php::test_restore_does_not_reassign_an_unmapped_user_id` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci`<br>`release-artefact.yml:install`<br>`coverage-measure.yml:php` |
| ELA-04 | #35 | Issue-Titel (Abruf 16.12.2026) | Grade scales backed up and remapped completely: site scale kept, course scale remapped, missing scale restored ungraded, points and no grade unchanged | `tests/backup/restore_scale_test.php::test_site_scale_is_kept`<br>`tests/backup/restore_scale_test.php::test_course_scale_is_remapped_to_its_copy`<br>`tests/backup/restore_scale_test.php::test_missing_scale_is_restored_ungraded`<br>`tests/backup/restore_scale_test.php::test_points_and_no_grade_are_unchanged` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci`<br>`coverage-measure.yml:php` |
| ELA-05 | #36 | Issue-Titel | V1 provenance and sign-off independent of person IDs | `tests/local/migration/v1_signoff_test.php`<br>`tests/local/migration/v1_lifecycle_test.php`<br>`tests/local/migration/v1_detector_test.php`<br>`tests/local/migration/v1_decommission_blockers_test.php`<br>`tests/privacy/version1_data_test.php`<br>`tests/behat/migration_page.feature` | `moodle-ci.yml:phpunit`<br>`moodle-ci.yml:behat`<br>`moodle-release.yml:ci`<br>`migration-v1.yml:migrate`<br>`coverage-measure.yml:php` |
| ELA-06 | #37 | Issue-Titel | Legacy DDL only in the upgrade pipeline; decommission transaction-safe | `tests/local/migration/v1_decommissioner_test.php`<br>`tests/local/migration/v1_decommission_upgrade_test.php`<br>`tests/local/migration/v1_decommission_journal_test.php`<br>`tests/local/migration/v1_decommission_residual_test.php`<br>`tests/local/migration/v1_approval_binding_test.php`<br>`tests/local/migration/v1_decommission_restore_test.php`<br>`tests/local/migration/v1_lifecycle_lock_test.php`<br>`tests/upgrade_test.php`<br>`tests/upgrade_resume_test.php`<br>`tests/behat/cli_v1.feature` | `moodle-ci.yml:phpunit`<br>`moodle-ci.yml:behat`<br>`moodle-release.yml:ci`<br>`migration-v1.yml:migrate`<br>`coverage-measure.yml:php` |
| ELA-07 | #38 | Audit 11.12.2026 | One binding validation core for migration and publication (and every other write channel: editor, web services, restore) | `tests/local/migration/v1_validation_test.php`<br>`tests/local/domain/content_channel_test.php`<br>`tests/local/domain/version_validator_test.php`<br>`tests/external/save_draft_version_security_test.php`<br>`tests/external/save_draft_cues_test.php` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci`<br>`coverage-measure.yml:php` |
| ELA-08 | #39 | Issue-Titel (Abruf 16.12.2026) | Solution release and attempt limit belong to one version | `tests/local/domain/attempt_policy_test.php`<br>`tests/local/domain/attempt_policy_matrix_test.php`<br>`tests/local/domain/attempt_interleaving_test.php`<br>`tests/mod_form_test.php`<br>`tests/behat/solution_policy.feature` | `moodle-ci.yml:phpunit`<br>`moodle-ci.yml:behat`<br>`moodle-release.yml:ci`<br>`coverage-measure.yml:php` |
| ELA-09 | #40 | Issue-Titel (Re-Audit 17.12.2026) | GET never changes anything; POST with sesskey for every write | `tests/write_entry_points_test.php::test_pages_guard_their_mutations`<br>`tests/write_entry_points_test.php::test_the_post_guard_refuses_other_methods`<br>`tests/behat/write_entry_points.feature`<br>`tests/behat/migration_page.feature` | `moodle-ci.yml:phpunit`<br>`moodle-ci.yml:behat`<br>`moodle-release.yml:ci` |
| ELA-10 | #41 | Issue-Titel (Abruf 16.12.2026) | Removed developer script tools/fix_phpdoc.php stays removed | `tests/artefacts_test.php::test_every_removed_file_is_actually_removed`<br>`.github/scripts/check-stale-files.sh` | `gate-core.yml:stale`<br>`moodle-ci.yml:phpunit`<br>`release-artefact.yml:artefact` |
| ELA-11 | #42 | Issue-Titel (Re-Audit 17.12.2026) | Attempt lifecycle under one learner lock; gradebook/completion repaired | `tests/local/domain/attempt_lock_test.php`<br>`tests/local/domain/attempt_interleaving_test.php`<br>`tests/task/reconcile_learner_task_test.php`<br>`tests/load/restart_task_test.php` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci` |
| ELA-12 | #43 | Issue-Titel | Media changes and publishing bound to the draft revision | `tests/local/domain/media_revision_test.php`<br>`tests/local/domain/media_revision_race_test.php`<br>`tests/local/domain/media_revision_nodraft_test.php`<br>`tests/external/revision_token_test.php`<br>`tests/external/set_draft_media_test.php`<br>`tests/external/publish_version_test.php`<br>`tests/form/media_form_test.php`<br>`js/tests/editor-app.test.tsx`<br>`tests/playwright/tests/media-revision.spec.ts` | `moodle-ci.yml:phpunit`<br>`moodle-ci.yml:lint-js`<br>`moodle-release.yml:ci`<br>`playwright.yml:playwright`<br>`coverage-measure.yml:php`<br>`coverage-measure.yml:js` |
| ELA-13 | #44 | Issue-Titel (Abruf 16.12.2026) | Media policy on every channel (URLs, providers, bytes, areas, pluginfile) | `tests/local/domain/media_policy_test.php`<br>`tests/local/domain/media_policy_stored_test.php`<br>`tests/local/domain/media_policy_inputs_test.php`<br>`tests/local/domain/media_policy_boundaries_test.php`<br>`tests/lib_callbacks_test.php`<br>`tests/playwright/tests/consent.spec.ts` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci`<br>`playwright.yml:playwright`<br>`coverage-measure.yml:php` |
| ELA-14 | #45 | Issue-Titel (Re-Audit 17.12.2026) | Cumulative content limits, strict numbers, regex budget | `tests/local/domain/content_channel_test.php`<br>`tests/local/domain/version_manager_content_test.php`<br>`tests/local/grading/regex_budget_test.php`<br>`tests/local/domain/content_validator_test.php` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci`<br>`coverage-measure.yml:php` |
| ELA-15 | #46 | Issue-Titel (Abruf 16.12.2026) | Internationalised runtime and language contract | `tests/lang_strings_test.php`<br>`tests/lang_contract_test.php`<br>`tools/test_i18n_scan.sh`<br>`tests/behat/i18n.feature`<br>`tests/playwright/tests/i18n.spec.ts`<br>`js/tests/format.test.ts` | `moodle-ci.yml:phpunit`<br>`moodle-ci.yml:lint-js`<br>`moodle-ci.yml:behat`<br>`playwright.yml:playwright` |
| ELA-16 | #47 | Issue-Titel | Authorization matrix, export and privacy acceptance | `tests/authorization_matrix_test.php`<br>`tests/external/security_contract_test.php`<br>`tests/external/attempt_access_test.php`<br>`tests/export_disclosure_test.php`<br>`tests/export_permissions_test.php`<br>`tests/privacy/provider_test.php`<br>`tests/privacy/provider_isolation_test.php` | `moodle-ci.yml:phpunit`<br>`moodle-release.yml:ci`<br>`coverage-measure.yml:php` |
| ELA-17 | #48 | Issue-Titel | Unproductive code removed systematically and verifiably | `tools/dead_code_scan.sh`<br>`tests/lib_test.php`<br>`tests/artefacts_test.php` | `moodle-ci.yml:lint-js`<br>`moodle-ci.yml:phpunit` |
| ELA-18 | #49 | Issue-Titel | Measurable coverage and mutation testing | `tests/coverage_scope_test.php`<br>`tests/coverage_instrumentation_test.php`<br>`tests/coverage/test_gate.sh`<br>`tests/coverage/security_mutants.py`<br>`tests/coverage/check_ela.py` | `coverage-measure.yml:php`<br>`coverage-measure.yml:js`<br>`coverage-measure.yml:gate`<br>`coverage.yml:gate` |
| ELA-19 | #50 | Issue-Titel | Supported Moodle versions tested honestly | `.github/scripts/check-support-matrix.py`<br>`.github/scripts/test-support-matrix.sh`<br>`.github/scripts/test-gate-tooling.sh` | `moodle-ci.yml:support-contract`<br>`moodle-ci.yml:phpunit`<br>`moodle-ci.yml:behat`<br>`moodle-release.yml:ci`<br>`playwright.yml:playwright` |
| ELA-20 | #51 | Issue-Titel | Required-check release gate and dependency security | `.github/scripts/test-release-gate.sh`<br>`.github/scripts/test-workflow-security.sh`<br>`.github/scripts/test-sca.sh`<br>`.github/scripts/test-secret-scan.sh`<br>`.github/scripts/test-release-signature.sh`<br>`.github/scripts/test-load-site.sh` | `supply-chain.yml:workflow-security`<br>`supply-chain.yml:sca`<br>`supply-chain.yml:build`<br>`supply-chain.yml:secrets`<br>`gate-core.yml:static` |
| ELA-21 | #52 | Issue-Titel | Deterministic load and failure evidence | `tests/load/test-bench-gate.sh`<br>`tests/load/selftest-plans.sh`<br>`tests/load/restart_test.php`<br>`tests/load/restart_task_test.php` | `moodle-ci.yml:phpunit`<br>`load-k6.yml:k6`<br>`load-jmeter.yml:jmeter` |
| ELA-22 | #53 | Issue-Titel | Critical user paths, accessibility and internationalised runtime | `tests/playwright/tests/journey.spec.ts`<br>`tests/playwright/tests/a11y.spec.ts`<br>`tests/playwright/tests/responsive.spec.ts`<br>`tests/playwright/tests/i18n.spec.ts`<br>`tests/navigation/secondary_test.php` | `playwright.yml:playwright`<br>`moodle-ci.yml:phpunit` |
| ELA-23 | #54 | Issue-Titel | Moodle-specific PHPStan, Psalm and Semgrep gates | `tools/sast/run.sh`<br>`tools/sast/fixtures`<br>`.github/scripts/test-release-gate-sast.sh` | `gate-core.yml:sast`<br>`gate-core.yml:static` |
| ELA-24 | #55 | Issue-Titel | Coveralls, OpenSSF Scorecard and Best Practices | `tests/coverage/test_gate.sh`<br>`tests/coverage/collect.py`<br>`tests/coverage/select_runs.py`<br>`tests/coverage/upload_outcome.sh` | `coverage-measure.yml:gate`<br>`coverage.yml:collect`<br>`coverage.yml:publish`<br>`scorecard.yml:analysis` |
<!-- ela-table:end -->

Keine Zuordnung beruht auf einer manuellen Dauerprüfung in einem
Live-System: jede genannte Prüfung ist ein Test oder ein Fixture-Skript des
Repositorys, das ein CI-Job ausführt. Die Last-Workflows (`load-k6.yml`,
`load-jmeter.yml`) laufen im Modus `selfcontained` gegen eine im Job aufgesetzte Testsite, nicht gegen
ein Produktivsystem.

## 10. Aktueller Stand (Messwerte)

### 10.00 Mutation 2026121700: Modul `v1_decommission` nach #37

Nur dieses Modul hat seit dem kanonischen Lauf geänderte Quellen
(`v1_decommissioner.php`, `v1_manifest.php`); die übrigen Module und der
JS-/AMD-Code sind unverändert (`git diff 5c6e590` über die Quellen von
`mutation.json`). Infection 0.29.14, ein Thread, lokale Testsite 4.5/PG16:

| Lauf | Commit | Mutanten | getötet | geprüft äquivalent | ungeprüft überlebt | nicht äquivalent |
|---|---|---|---|---|---|---|
| 1 | `5892998` | 386 | 341 | 29 | 16 | 95,52 % |
| 2 | `506d42c` | 382 | 342 | 31 | 9 | 97,44 % |
| 3 | `8d31f57` | 379 | 344 | 35 | 0 | **100,00 %** (alle 90,77 %) |

Behandlung: Lauf 1 zeigte, dass die neue Testklasse
`v1_decommission_residual_test` nicht in der Testliste des Moduls stand und
zwei geprüfte Äquivalente noch die alte Zeile nannten; Lauf 2, dass die
Inhaltshash-Prüfung bei Transkript-Änderungen vom Verifier verdeckt war und
der Fall „Cues der Aktivität fehlen“ keinen Test hatte. Beides durch Tests
getötet (Medienänderung nur über den Hash erkennbar; gelöschte Cues; Struktur
hinter dem Tabellencache angelegt; Listenform von `structures_back()`), die
Prüfung auf eine Abfrage umgestellt. Lauf 3: vier neue Einträge in
`mutation_equivalents.json` (zwei `typed`, ein `sametype`, ein `assertonly`),
kein Sicherheitsmutant äquivalent gesetzt. Ab 2026121700 misst die CI jedes
Modul regelmäßig (`docs/dev/quality-gate.md` §3).

### 10.0 Kanonischer Messlauf 2026120805 (Freeze `a764591`)

Gemessen ist der Produktionscode des Freeze-Commits
`a76459171d52f69bbee42b5582489aa9e39c6412` (Tree
`535009fec0da9234bb164a8812db03b1b9c6144e`). Die Tests stammen aus dem
Strang `meas` (Branch `wt5-meas`, Endstand siehe Nachweise
`evidence/meas/README.md`); `git diff a764591 <Endstand>` enthält nur
`tests/`, `docs/` und die Stryker-Konfiguration, keinen Produktionscode.
Private Testsite `moodle_cov2` (Moodle 4.5.17, PostgreSQL 16, PHP 8.3.6,
pcov 1.0.11), Browser-Suiten auf der 4.5-Behat-Site, Node 22/Jest 29.
Ausschlüsse: keine (`branch_exclusions.json`: 0 PHP-Ausgänge, 10
TypeScript-Hinweise wie in Abschnitt 2).

| Scope | Messung | Zeilen | Branches (Entscheidungen + Operanden) | Gate |
|---|---|---|---|---|
| `php` | PHPUnit, alle 1440 Tests (27876 Assertions, 1 übersprungen: `overview_test`, erst ab 5.0) | 98,94 % (6096/6161) | 95,95 % (2372/2472) | PASS |
| `php_entry` | PHPUnit + Behat 4.5 (13 Features, 119 Szenarien) + Playwright Chromium (88 Tests), serverseitig instrumentiert (Abschnitt 8) | 100,00 % (763/763) | 98,54 % (270/274) | PASS |
| `amd` | Jest (443 Tests) | 99,86 % (705/706) | 99,47 % (187/188) | PASS |
| `ts` | Jest (443 Tests) | 100,00 % (903/903) | 100,00 % (418/418) | PASS |
| alle Scopes zusammengeführt (wie `coverage.yml`) | alle Berichte | `php` 99,08 % (6114/6171) | 3247/3352 Ausgänge genommen | PASS |

Diff-Gate gegen `c8a15d2` (publizierte Basis): 99,22 % von 1026 neuen oder
geänderten ausführbaren Zeilen (`php`/`amd`/`ts`, wie
`coverage-measure.yml`), 99,37 % von 1116 mit `php_entry` (alle Berichte).
Rohbericht `branches.php report` des PHPUnit-Laufs: 2375 von 2746 Ausgängen
(86,49 %) = `php` 2372/2472 + `php_entry` 3/274; jeder Ausgang steht mit
Scope und Ausdruck in `outcomes.json`, keiner ist aus einem Nenner entfernt.

| Kritisches Modul | Zeilen | Branches |
|---|---|---|
| Bewertung | 99,46 % | 97,27 % |
| Versuchsregeln und -verwaltung | 100,00 % | 99,21 % |
| version_manager (Revisionsprüfungen) | 99,83 % | 99,37 % |
| V1-Rückbau und Manifest | 99,39 % | 99,44 % |
| Medienregeln | 99,19 % | 97,06 % |
| Privacy-Provider | 99,56 % | 97,37 % |
| Webservice-Zugriffsprüfung | 100,00 % | 100,00 % |
| Autosave/Webservice-Client (TS) | 100,00 % | 100,00 % |
| Player-Wiedergabeentscheidungen (AMD) | 100,00 % | 100,00 % |

Ungedeckt in `php_entry` bleiben nur die vier in Abschnitt 8 begründeten
Ausgänge (`media.php:105`, `report.php:213/214`, `settings.php:42`
`defined(...) || die()`); in `amd` die Zeile `if (!cue) return;` in
`advance` (Abschnitt 2). Die 100 ungedeckten `php`-Ausgänge stehen einzeln
in `gaps.txt`/`outcomes.json` der Nachweise.

**Befunde des Laufs und ihre Behandlung** (je eigener Test-Commit,
Produktionscode unverändert):

1. Erster PHPUnit-Lauf mit den Tests des Freeze: Gate **FAIL** im kritischen
   Modul V1-Rückbau und Manifest, 97,55 % Zeilen (319/327) / 90,50 %
   Branches (162/179); `php` gesamt 98,85 % / 95,27 %. Ursache: neue
   Entscheidungen aus #36/#37 (Journal, Format-1-Übernahme, Blocker während
   eines laufenden Abbaus), die kein Test traf. Neu
   `tests/local/migration/v1_decommission_guards_test.php` (seit dem Freeze
   aus PHPMD-Gründen geteilt in `…_guards_test` und `…_format1_test`) und
   `v1_decommission_contract_test.php`. Danach 99,39 % / 99,44 % (178/179);
   offen bleibt `v1_manifest.php:97` (`catch` in `activities_differ()`: nur
   bei einem Datenbank-Lesefehler in `activities_digest()` erreichbar).
2. Instrumentierter Behat-Lauf: fünf Szenarien rot, weil die Features noch
   den Stand vor #43 (Token ohne `publishedid`) bzw. #53 (Anbieter „YouTube“)
   erwarteten; korrigiert (Variante von `work-0805`, Platzhalter
   `{published}`). Danach 118/118. Der Refus eines Formulars ohne
   vollständiges Token (`media.php:100`) war von keinem Browser-Test
   erreicht: neues Szenario in `write_entry_points.feature`.
3. Infection brach für `v1_decommission` vor dem Mutieren ab
   (`@covers \xmldb_elang_upgrade` ungültig bei zufälliger Reihenfolge) und
   für `version_manager` (veralteter Klassen-Cache der Site kannte
   `revision_token` nicht); Test bzw. Site korrigiert. Ein Test, der die
   Lebenszyklus-Sperre als „anderer Prozess“ hält, nutzt Datenbankzeilen
   (`db_record_lock_factory`): Infections Include-Interceptor ersetzt den
   Datei-Stream-Wrapper, `flock()` sperrt darunter nicht, so dass drei
   tatsächlich getötete Mutanten zunächst als überlebend erschienen.

**Mutation** (Infection 0.29.14, ein Thread, Module laut `mutation.json`;
Stryker 8.7.1):

| Modul | Mutanten | getötet | äquivalent (gelistet) | MSI alle | MSI nicht äquivalent | `*_report.py` |
|---|---|---|---|---|---|---|
| Versuchsregeln/-verwaltung (`attempt`) | 326 | 292 | 34 | 89,57 % | 100,00 % | exit 0 |
| Medienregeln (`media_policy`) | 244 | 208 | 36 | 85,25 % | 100,00 % | exit 0 |
| `version_manager` (+ `revision_token`) | 212 | 188 | 24 | 88,68 % | 100,00 % | exit 0 |
| V1-Rückbau und Manifest (`v1_decommission`, mit Journal) | 357 | 326 | 31 | 91,32 % | 100,00 % | exit 0 |
| Editor (Stryker, `stryker.conf.json`) | 1055 gültig | 983 | 72 | 93,18 % | 100,00 % | exit 0 |
| Player (Stryker, `stryker-player.conf.json`) | 608 gültig | 574 | 34 | 94,41 % | 100,00 % | exit 0 |

Neue Überlebende und ihre Behandlung: `version_manager` 1
(`revision_token::from_request()` `< 0` → `<= 0`, getötet durch
`revision_token_test::test_zero_is_an_issued_token`); `v1_decommission` 48,
davon 24 durch `v1_decommission_contract_test` (und die Fehlermeldung in
`v1_unproven_signoff_test`) getötet und 24 mit Begründung gelistet
(Abschnitt 10.1); Player 8 aus #53, davon 3 getötet
(`player-controls.test.ts`: Abschluss mit Fokus auf der Seite) und 5 gelistet
(`player_consentid`, `player_overlayscroll`, `player_activenull` in
`stryker_equivalents.json`). Kein Sicherheitsmutant (Zugriff, Revision,
Token, Sperre, Manifest/Digest, Abbau-Journal) ist als äquivalent
eingestuft. `Timeline.tsx` und `resync.ts` (geändert durch #53 bzw. 0805)
stehen nicht in der Mutationsliste von `stryker.conf.json`; sie sind über
das Zeilen-/Branch-Gate (`ts` 100 %/100 %) abgedeckt, die Liste wurde nicht
erweitert. Die Zeilenbereiche in `stryker-player.conf.json` sind auf die
#53-Verschiebungen nachgezogen (302–436, 704–980, 1093–1609).

Die folgenden Unterabschnitte sind die Strangmessungen vor dem Freeze
(Historie, mit ihren damaligen Trees).


Lokale Messung auf einer privaten Testsite (Moodle 4.5.17, PostgreSQL 16, PHP
8.3.6, pcov), Tree `afd784cc758b977ea78ea30bb3f83790c47aa29e`; Rohberichte in
den Nachweisen. `php_entry` siehe unten (eigene Messung).

| Scope | Zeilen | Branches | Ziel | Ausgangswert (vor dieser Runde) |
|---|---|---|---|---|
| `php` (PHPUnit, Stand Abschnitt 11; mit Kurzschluss je Operand 0805: 95,47 % (2234/2340), §11.2) | 98,94 % (5891/5954) | 95,35 % (1825/1914) | 98 / 95 | 79,88 % / 72,80 % (vor #49); 85,08 % / 76,72 % (Basis 8bd033a) |
| `php_entry` (Behat + Playwright, siehe unten) | 100,00 % (749/749) | 98,58 % (209/212) | 98 / 95 | nicht gemessen |
| `amd` (siehe unten, eigene Messung) | 99,86 % (691/692) | 99,46 % (183/184) | 98 / 95 | 2,08 % / 6,40 % |
| `ts` (Jest, eigene Messung, siehe unten) | 100,00 % (900/900) | 100,00 % (416/416) | 98 / 95 | 69,13 % / 57,07 % |

**`php_entry`** — gemessen auf Tree `6ed63c1b9e3cd2e45ada62a12c98442d2c29889c`
(Commit `a88f67e`), Moodle 4.5.17, PostgreSQL 16, PHP 8.3.6, pcov, wie in
Abschnitt 8 instrumentiert: Behat 4.5 mit allen 13 Features (ohne und mit
JavaScript, 118 Szenarien, alle bestanden), Playwright Chromium (87 Tests,
alle bestanden), Nenner zusätzlich aus PHPUnits Clover-Bericht (Scope
`tests/coverage.php`), zusammengeführt wie im Collector:

| Suite | Zeilen | Branches |
|---|---|---|
| Behat allein | 99,87 % (748/749) | 98,11 % (208/212) |
| Playwright allein | 38,05 % (285/749) | 22,64 % (48/212) |
| zusammen (Gate `php_entry`: bestanden) | 100,00 % (749/749) | 98,58 % (209/212) |

| Datei | Zeilen | Branches |
|---|---|---|
| `admin_migrate_v1.php` | 156/156 | 43/43 |
| `cli/decommission_v1.php` | 53/53 | 28/28 |
| `cli/migrate_v1.php` | 56/56 | 18/18 |
| `edit.php` | 49/49 | 12/12 |
| `index.php` | 37/37 | 10/10 |
| `media.php` | 81/81 | 28/29 |
| `report.php` | 170/170 | 40/42 |
| `settings.php` | 26/26 | 2/2 |
| `transcript.php` | 83/83 | 20/20 |
| `view.php` | 38/38 | 8/8 |

Die drei ungedeckten Ausgänge sind die in Abschnitt 8 begründeten
unerreichbaren. Die Zahl in CI entsteht in `coverage.yml` aus den 5.3-Zellen.

| Kritisches Modul | Zeilen | Branches |
|---|---|---|
| Privacy-Provider | 99,56 % | 96,88 % |
| Versuchsregeln und -verwaltung | 98,94 % | 95,41 % |
| Autosave/Webservice-Client (TS) | 100 % | 100 % |
| Player-Wiedergabeentscheidungen (AMD) | 100 % | 100 % |
| Medienregeln | 99,19 % | 97,12 % |
| version_manager | 99,83 % | 99,28 % |
| Webservice-Zugriffsprüfung | 100 % | 100 % |
| Bewertung | 99,46 % | 96,74 % |
| V1-Rückbau und Manifest | 100 % | 100 % |

Die Schwellen sind für alle Scopes erreicht: `php` und die sieben PHP-Module
(Messung in Abschnitt 11), `amd` und `ts` (siehe unten), `php_entry`
(Abschnitt 8). Das Gate ist blockierend und meldet jede Unterschreitung.

**`ts`** — Jest 29 mit Istanbul (babel), Node 22, 429 Tests (mit den
AMD-Tests); Gate
`gate.py --scope ts --require-branches ts` bestanden, Diff-Gate gegen
`8bd033a` 100 %. Mit den 13 begründeten Hinweisen aus Abschnitt 2: 100,00 %
Zeilen / 100,00 % Branches; ohne sie (Hinweise entfernt, sonst gleich):
98,90 % (900/910) / 96,97 % (416/429). Kritisches Modul
Autosave/Webservice-Client: 100 % / 100 %. Die Komponententests fanden drei
Fehler, behoben in `js/src/studio/autosave.ts` und
`js/src/components/EditorApp.tsx` (#43): `flush()` meldete Erfolg, obwohl das
Speichern scheiterte (Speichern zeigte „Draft saved.“ nach einer Ablehnung,
Veröffentlichen veröffentlichte den älteren Serverstand und lud die Seite
neu); `flush()` während eines laufenden Speicherns kehrte sofort zurück, so
dass Veröffentlichen das Speichern überholte; „Alle Untertitel ersetzen“ beim
Import meldete die alten Untertitel nicht als gelöscht, der Teil-Speicher-
Endpunkt behielt sie daher neben dem Import.

Mutation (Stryker 8.7.1, neun Module, `tests/coverage/stryker.conf.json`),
Lauf auf Commit `7a2337f`: 1057 Mutanten, 970 getötet, 1 Timeout, 75
überlebt, 10 ungedeckt, 1 Laufzeitfehler (ungültig, nicht gezählt);
Mutation Score 91,95 % (971/1056). Danach wurden drei Überlebende durch
Tests getötet (`ImportModal.tsx` Z. 186 ×2: Fokus außerhalb bei leerem
Dialog; `EditorApp.tsx` Z. 468: keine Bildwarnung vor den Metadaten; je
von Hand nachmutiert: der Test scheitert am Mutanten). Alle übrigen 82
(72 überlebt, 10 ungedeckt) waren als äquivalent oder unerreichbar
eingestuft; **MSI über nicht äquivalente Mutanten: 100 % (974/974)**, über
alle: 92,23 % (974/1056).

Prüfung 0805: Die zehn `formatBytes`-Mutanten (Z. 73–78, davon 5 ungedeckt)
waren keine Äquivalente, sondern ungetesteter Code; `js/tests/format-bytes.test.ts`
tötet alle zehn (je von Hand nachmutiert, Protokoll in den Nachweisen). Die
übrigen **72** stehen maschinenlesbar in `tests/coverage/stryker_equivalents.json`
(Modul `editor`); der Abgleich mit dem Lauf ergibt genau die 13 danach durch
Tests getöteten Überlebenden als ungelistet. Die Zeilen der Tabelle beziehen
sich auf den Lauf.

| Modul | Zeile | Mutanten | Begründung |
|---|---|---|---|
| `amd/src/playback.js` | 80 | 2 | `nostop`-Vergleich in `shouldStopAtBoundary`, dessen Ergebnis der Rückgabeausdruck ohnehin liefert |
| `js/src/studio/autosave.ts` | 127, 141, 149 | 3 | `if (handle !== null)` → immer: `clearTimer(null)` hat keine Wirkung |
| `js/src/studio/cue-validation.ts` | 62, 132, 134 (5), 138, 143 (2) | 10 | `null`-Vergleiche, die in JavaScript ohnehin falsch sind; `playhead >= start` endet in der Schlussprüfung `endtime <= start` als `null`; der `else`-Zweig in `repairCue` wird von der Schlussprüfung abgedeckt; `endtime >= duration` setzt `endtime` auf denselben Wert |
| `js/src/studio/mask.ts` | 46, 47 | 2 | `.slice()` nach `.filter()` kopiert ein bereits neues Array; ein negativer Start liegt immer vor `cursor = 0` und wird von der Überlappungsprüfung übersprungen |
| `js/src/studio/time.ts` | 81 | 3 | leerer Text scheitert ohnehin am Zeitstempel-Muster (`null`) |
| `js/src/components/ImportModal.tsx` | 168, 268, 302 | 7 (3 ungedeckt) | unerreichbar (Abschnitt 2: Listener vor Unmount entfernt, Schaltflächen deaktiviert) |
| `js/src/components/ImportModal.tsx` | 135, 311 | 2 | Anfangs-/Rücksetzwert von `filename` wird nie angezeigt: geprüft werden kann nur Text, der per Einfügen (setzt `''`) oder Dateilesen (setzt den Namen) kam |
| `js/src/components/ImportModal.tsx` | 153, 165, 200, 211, 385 | 5 | optionale Verkettung auf Refs bzw. Werten, die zu diesem Zeitpunkt gesetzt sind (`input.files` ist bei `type=file` nie `null`) |
| `js/src/components/ImportModal.tsx` | 232 | 1 | `/^.*\./` ohne `^`: der gierige Treffer beginnt ohnehin bei Index 0 |
| `js/src/components/EditorApp.tsx` | 86, 99, 103, 106, 398, 456 | 6 | Anfangs-/Rücksetzwerte, die keiner Untertitelzeile entsprechen bzw. vor der ersten Verwendung überschrieben werden |
| `js/src/components/EditorApp.tsx` | 111 (2), 128, 133, 134 | 5 | Schutz gegen Updates nach Unmount: React 18 verwirft sie ohne Wirkung und ohne Warnung (Test „ignores a load that finishes after the editor was closed“) |
| `js/src/components/EditorApp.tsx` | 138, 190 | 2 | konstante Effekt-Abhängigkeit statt `[]`: Effekt läuft ebenfalls genau einmal |
| `js/src/components/EditorApp.tsx` | 163 (2) | 2 | Dauer 0 statt `null`: `findCueProblems` prüft die Dauer nur bei `> 0` |
| `js/src/components/EditorApp.tsx` | 201, 550, 553, 554, 572 | 5 | Ref bzw. `media` ist beim Aufruf gesetzt |
| `js/src/components/EditorApp.tsx` | 246 | 1 | Rückgabewert von `blockPublish` wird nicht verwendet |
| `js/src/components/EditorApp.tsx` | 300, 310, 415 (2), 425 | 5 | clientseitige `sortorder` wird nie angezeigt und von `toSavePayload` neu durchnummeriert (Test: gesendete `sortorder` 1…n) |
| `js/src/components/EditorApp.tsx` | 308 | 1 | `slice()` entfernt: verändert das vorige Zustandsarray, gibt aber ein neues zurück; ohne StrictMode nicht beobachtbar |
| `js/src/components/EditorApp.tsx` | 318, 336, 365 | 5 (2 ungedeckt) | unerreichbar: Index stammt aus der angezeigten Liste (Abschnitt 2) |
| `js/src/components/EditorApp.tsx` | 469, 470 (2) | 3 | `media === null` nur vor dem Laden, dann ohnehin keine Vorschau; nach dem Vertrag von `get_version_content` ist `mediaurl` nur bei `url`, `mediafileurl` nur bei `file` gesetzt |
| `js/src/components/EditorApp.tsx` | 491 (2) | 2 | Zustand `idle` mit Problemen ist unerreichbar: Probleme entstehen nur durch ein Speichern, das `idle` verlässt |

**`amd`** — gemessen mit `npx jest --coverage` und
`gate.py --scope amd --require-branches amd` (bestanden) auf dem Tree des
Commits, der diesen Absatz einführt (Nachweise `amd`): `editor.js` 40/40
Zeilen, 12/12 Branches; `playback.js` 14/14, 11/11; `player.js` 637/638,
160/161. Ungedeckt ist allein `if (!cue) return;` in `advance` (Z. 1147 f.):
der nächste offene Eintrag stammt aus den Cue-Elementen selbst, `closest()`
findet also immer eine Cue. Kein `istanbul ignore`.

Die AMD-Tests fanden vier Fehler in `player.js`, behoben im selben Commit
(`amd/build` mit dem 4.5-Grunt neu gebaut):

1. Verlassen eines Felds schickte eine unveränderte, bereits bewertete Antwort
   erneut; der Server zählte jedes Mal einen Versuch. Betroffen waren Enter
   (der Fokuswechsel zur nächsten Lücke löste nach dem Absenden ein zweites
   Absenden aus) und jedes Durchtabben, auch nach dem Fortsetzen eines
   Versuchs. Der Bericht zeigte dadurch Versuche, die niemand gemacht hatte.
2. Wechsel aus einer Lücke direkt auf Prüfen/Hinweis einer **anderen** Lücke
   schickte die Antwort nicht ab (die Ausnahme galt für alle solchen Knöpfe
   statt nur die eigenen).
3. Der Einwilligungstext füllte nur das erste `{$a}`; `player_consentdetail`
   nennt den Anbieter in allen 27 Sprachpaketen zweimal, das zweite stand
   wörtlich als `{$a}` auf der Seite.
4. Nach einem Stopp am Cue-Ende parkt der Player knapp innerhalb der Cue
   (`pauseLandingTime`). Der dadurch ausgelöste `seeked` und das `play`-Ereignis
   löschten die Stopp-Markierung, sodass Play sofort an derselben Grenze wieder
   anhielt: in den Modi `auto` (bearbeitete Cue) und `stop` kam man ohne Ausfüllen
   nicht weiter. Der eigene Landungs-Seek zählt jetzt nicht mehr als
   Positionswahl; ein Seek des Lernenden setzt den Stopp wie bisher zurück.

Mutation `player.js` (Stryker 8.7.1, `stryker-player.conf.json`, 585
Mutanten): erster Lauf 89,91 %; nach den daraus abgeleiteten Tests 94,70 %
(552 getötet, 2 Timeout, 30 überlebt, 1 ohne Abdeckung). Zwei der 31 wurden
danach durch Tests getötet und per Handmutation geprüft: Z. 1135 `trim()` bei
der Suche nach der nächsten offenen Lücke, und (Korrektur 0805) Z. 1204
`ms >= endOf(inside)` → `true`. Die frühere Angabe „`inside` → `true`, erkannt
über den Test auf ungefangene Fehler" ließ sich nicht nachvollziehen: diesen
Mutanten gibt es unter den Überlebenden nicht, und `ms >= endOf(inside)` →
`true` überlebte alle 156 AMD-Tests. Er ist nicht äquivalent (ein Browser
meldet beim Zurückspulen `timeupdate` vor `seeked`; der Mutant hielt dann an
einer Grenze an, die nie erreicht wurde) und wird jetzt von
`player-playback.test.ts` („stop: a seek back while playing crosses no
boundary, even before seeked arrives") getötet. Kein erneuter Volllauf. Die
29 übrigen stehen in `tests/coverage/stryker_equivalents.json` (Modul
`player`). Die übrigen 29 sind äquivalent: unerreichbare Schutzabfragen
(Z. 1135 `input !== null`, 1142, 1147 ×2, 1301 ×3, 1305 — Lücken haben immer
ein Feld und eine Cue, im Overlay-Modus liegt die aktive Cue immer im
Overlay, unterhalb gibt es keine Anker), Anfangswerte, die sofort
überschrieben oder nur mit `'1'` verglichen werden (Z. 866, 890, 1254),
`undefined` statt `null` für „keine Cue" (Z. 1103), ein nie erreichtes
Sentinel (Z. 1116), Rückgabewerte von `catch`-Handlern und Aufräumen ohne
beobachtbare Wirkung (Z. 751, 1162, 1478), ein `info.key`, der nur für den
Leerzustand fehlt, der vorher endet (Z. 686), die `typeof catch`-Prüfung bei
einem Promise (Z. 1160), die 5-ms-Toleranz der Landung (Z. 1189 ×2), die
`nostop`-Abkürzung, die `shouldStopAtBoundary` ohnehin liefert (Z. 1197 ×2),
`cue !== inside`, das bei gleicher Cue nie mit `ms >= Ende` zusammentrifft
(Z. 1204), die `passive`-Option des Scroll-Listeners (Z. 1263 ×2), das Warten
auf eine leere Menge laufender Absendungen (Z. 1376 ×2) und das Leeren eines
schon leeren Felds (Z. 1550 ×2). Nicht äquivalent: 100 %.

Mutation (Infection 0.29.14, ein Thread, `--only-covering-test-cases`):
Produktionscode unverändert seit dem Merge c938af6, Tests von Commit 35e0129
(Tree `40089eadb0dbc6082821942d9399f5259af9af89`; der V1-Rückbau mit dem im
Folgecommit wiederhergestellten Blocker-Test), private Testsite (Moodle
4.5.17, PostgreSQL 16, PHP 8.3.6, pcov). „Vorher" ist der Lauf auf dem Integrationsstand 8bd033a mit den
damaligen Tests (Bewertung bereits mit `content_validator_test`):

| Modul | vorher (alle Mutanten) | jetzt alle Mutanten | äquivalent | jetzt nicht äquivalente Mutanten |
|---|---|---|---|---|
| Privacy-Provider | 80,83 % (156/193) | 88,60 % (171/193) | 22 | 100,00 % (171/171) |
| Medienregeln | 81,56 % (199/244) | 85,25 % (208/244) | 36 | 100,00 % (208/208) |
| Versuchsregeln/-verwaltung | 69,42 % (227/327) | 88,96 % (290/326) | 36 (seit 0805: 34, zwei durch Tests getötet, §10.1) | 100,00 % (290/290) |
| version_manager (Revisionsprüfungen und Zugriffsentscheidungen) | 68,11 % (126/185) | 87,10 % (162/186) | 24 | 100,00 % (162/162) |
| Bewertung | 68,71 % (191/278) | 93,17 % (259/278) | 19 | 100,00 % (259/259) |
| V1-Rückbau und Manifest | 68,36 % (121/177) | 93,79 % (166/177) | 11 | 100,00 % (166/166) |

**Regulärer CI-Lauf 17.12.2026** ([50046989822](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/50046989822),
`167502a`, Tree identisch mit dem Freeze 2026121701): Infection attempt
326/292/34, media_policy 244/208/36, version_manager 212/188/24, grading
277/258/19, v1_decommission 315/289/26, Stryker editor 1057/985/72, player
608/574/34 (Mutanten/erkannt/geprüft äquivalent), je 100 % nicht äquivalent.
privacy: 192/170, ein ungeprüfter Überlebender (`provider.php:228`,
`UnwrapArrayMap`): Der geprüfte Eintrag trug noch den Quelltext vor
2026120804 (mit der entfernten `empty($attempts) ? [] :`-Abkürzung) und
deckte daher keinen Mutanten mehr. Der Mutant ist aus dem eingetragenen
Grund äquivalent (`array_keys()` über `get_records()` liefert bereits
Ganzzahlen); der Eintrag ist an den aktuellen Code gebunden (`63ab9b4`), lokal
nachgeprüft: 192/170/22, 0 ungeprüft, 100 % nicht äquivalent.

Jeder nicht äquivalente Überlebende ist getötet: die MSI über nicht
äquivalente Mutanten ist in allen sechs Modulen 100 % (Ziel ≥ 90 %), und
`mutation_report.py` meldet keinen ungeprüften Überlebenden. Kein
sicherheitsrelevanter Mutant (Zugriffs-, Isolations-, Löschungs-, Medien-,
Regex-Budget-, Sperr- und Revisionsprüfungen, Manifest-/Digest-Bindung des
V1-Rückbaus) ist als äquivalent eingestuft; die äquivalenten Stellen sind
Typumwandlungen, Vorgabewerte und unerreichbare Fallbacks mit konkretem
Grund. Die Bewertung läuft wieder mit `content_validator_test` (ohne die
Kostenmessung der Gruppe `mod_elang_budget`, siehe Abschnitt 5).

Neue Verhaltenstests aus den Überlebenden (eigene Testklassen, bestehende
Klassen nicht vergrößert): `tests/local/grading/regex_budget_test.php`,
`regex_matching_test.php`, `jaro_similarity_test.php`,
`script_discovery_test.php` (mit den Schein-Subplugins unter
`tests/fixtures/elangscript_*`); `tests/privacy/provider_requests_test.php`;
`tests/local/domain/media_policy_stored_test.php`,
`attempt_isolation_test.php`, `attempt_protocol_test.php`,
`attempt_policy_records_test.php` (Fixture `tests/fixtures/attempt_activity.php`),
`version_revision_test.php`; `tests/local/migration/v1_decommission_records_test.php`.
Die äquivalenten Stellen je Modul stehen in Abschnitt 10.1.

Sicherheits-Negativfixture: der erste Lauf fand drei entfernbare Prüfungen,
die kein Test bemerkte (`mod/elang:attempt` in den Versuchs-Webservices, die
Bindung eines Versuchs an Versionen seiner Aktivität,
`mod/elang:exporttranscript` beim Arbeitsblatt). Die neuen Tests
`tests/external/attempt_access_test.php` und
`tests/export_permissions_test.php` schließen sie; alle sechs Fälle werden
jetzt erkannt.

### 10.1 Äquivalente Mutanten je Modul

Maschinenlesbar mit Original- und mutierter Zeile in
`tests/coverage/mutation_equivalents.json` (von `mutation_report.py`
gelesen); hier nach Begründung gruppiert. Zeilennummern beziehen sich auf den
oben genannten Tree.

#### Bewertung (19 äquivalent)

| Stellen (Datei:Zeile Mutator) | Begründung |
|---|---|
| `answer_evaluator.php:164 CastString`, `answer_evaluator.php:165 CastString`, `answer_evaluator.php:170 CastString`, `answer_evaluator.php:171 CastString` | ini_set() nimmt seit PHP 8.1 auch int; der Wert ist derselbe. ini_get() liefert bereits einen String. |
| `answer_evaluator.php:166 UnwrapFinally` | @preg_match() wirft bei string-Argumenten keine Ausnahme: try/finally und die Folge ohne finally verhalten sich gleich. |
| `answer_evaluator.php:284 GreaterThanOrEqualTo` | Schwelle 1.0: Ähnlichkeit 1.0 heißt identische Zeichenketten, die vorher schon akzeptiert sind; die Abkürzung spart nur Rechenzeit. |
| `answer_evaluator.php:322 DecrementInteger` ×2, `answer_evaluator.php:322 LogicalOr`, `answer_evaluator.php:363 DecrementInteger` ×2, `answer_evaluator.php:363 LogicalOr` | Leere Zeichenketten: der Mutant läuft in die allgemeine Berechnung, die ohne gemeinsame Zeichen ebenfalls 0.0 liefert (zwei leere Zeichenketten sind vorher gleich und liefern 1.0). |
| `answer_evaluator.php:368 LessThan`, `answer_evaluator.php:369 DecrementInteger` | Der Suchradius 0 bzw. -1 tritt nur bei zwei verschiedenen einzelnen Zeichen auf; beide liefern 0 Treffer. |
| `answer_evaluator.php:454 CastInt` | Typumwandlung eines Arguments für einen typisierten Parameter: ohne strict_types wandelt PHP den numerischen String beim Aufruf gleich um. |
| `answer_evaluator.php:455 CastString` | Der Wert hat an dieser Stelle bereits den Zieltyp (Rückgabe von count_records_sql/array_keys/json_decode/ini_get, DB-Spalte NOT NULL). |
| `latin_script_handler.php:159 FalseValue` | strip_diacritics() erhält nur gültiges UTF-8 (vorher mb_strtolower), Normalizer::normalize() liefert dann nie false. |
| `script_handler_manager.php:93 FalseValue`, `script_handler_manager.php:93 UnwrapStrToLower` | strtok() liefert false nur für einen Code aus Bindestrichen; strtolower(false) ist wie strtolower('') leer. Der Code ist vorher kleingeschrieben. |

#### Privacy-Provider (22 äquivalent)

| Stellen (Datei:Zeile Mutator) | Begründung |
|---|---|
| `provider.php:221 CastInt`, `provider.php:289 CastInt` ×2, `provider.php:326 CastInt`, `provider.php:328 CastInt`, `provider.php:334 CastInt`, `provider.php:357 CastInt` ×2, `provider.php:363 CastInt`, `provider.php:432 CastInt` | Typumwandlung eines Arguments für einen typisierten Parameter: ohne strict_types wandelt PHP den numerischen String beim Aufruf gleich um. |
| `provider.php:225 FalseValue` | get_coursemodule_from_*($sectionnum = true) ergänzt nur das ungenutzte Feld sectionnum. |
| `provider.php:230 UnwrapArrayMap`, `provider.php:472 UnwrapArrayMap` | Der Wert hat an dieser Stelle bereits den Zieltyp (Rückgabe von count_records_sql/array_keys/json_decode/ini_get, DB-Spalte NOT NULL). |
| `provider.php:243 CastInt`, `provider.php:244 CastInt`, `provider.php:258 CastInt`, `provider.php:259 CastInt`, `provider.php:260 CastInt`, `provider.php:279 CastInt`, `provider.php:299 CastInt` | transform::datetime()/userdate() formatieren einen numerischen String identisch; die Exporttests vergleichen den formatierten Text. |
| `provider.php:521 FalseValue` | Unerreichbar: get_coursemodule_from_id() verknüpft die Instanztabelle; ohne elang-Satz wird kein Kursmodul gefunden, reset_grades() läuft dann nie. |
| `provider.php:524 CastInt` | Typumwandlung eines Wertes, der nur als SQL-Parameter, Spaltenwert oder Array-Schlüssel weiterverwendet wird: Datenbank bzw. PHP behandeln "5" und 5 gleich. |

#### Medienregeln (36 äquivalent)

| Stellen (Datei:Zeile Mutator) | Begründung |
|---|---|
| `media_policy.php:84 FalseValue` | parse_url() === false führt auch im Mutanten über empty($parts[...]) zum selben return false. |
| `media_policy.php:94 CastBool` | Rückgabe- bzw. Parametertyp (bool/string) wandelt den Wert ohnehin um. |
| `media_policy.php:130 CastInt`, `media_policy.php:336 CastInt` | Numerischer String in Vergleich oder Arithmetik (<, >, +1, -1, 1.0 - x, is_numeric/(int) in normalise()): PHP rechnet mit "2" wie mit 2. |
| `media_policy.php:131 DecrementInteger` | get_max_upload_file_size() berücksichtigt eine Seitengrenze nur, wenn sie > 0 ist; -1 und 0 wirken gleich. |
| `media_policy.php:131 CastInt` ×2, `media_policy.php:171 CastString`, `media_policy.php:175 CastString`, `media_policy.php:177 CastString`, `media_policy.php:214 CastInt` ×2, `media_policy.php:339 CastString`, `media_policy.php:363 CastInt` | Typumwandlung eines Arguments für einen typisierten Parameter: ohne strict_types wandelt PHP den numerischen String beim Aufruf gleich um. |
| `media_policy.php:146 CastString`, `media_policy.php:158 CastString`, `media_policy.php:164 CastString`, `media_policy.php:329 CastString`, `media_policy.php:332 CastString`, `media_policy.php:333 CastString`, `media_policy.php:334 CastString`, `media_policy.php:335 CastString`, `media_policy.php:338 CastString`, `media_policy.php:342 CastString` | Der Wert hat an dieser Stelle bereits den Zieltyp (Rückgabe von count_records_sql/array_keys/json_decode/ini_get, DB-Spalte NOT NULL). |
| `media_policy.php:285 DecrementInteger`, `media_policy.php:285 IncrementInteger`, `media_policy.php:285 CastString`, `media_policy.php:288 UnwrapStrToLower` | libmagic liefert MIME-Typen kleingeschrieben und erkennt alle zugelassenen Medien-/Bildtypen an Signaturen am Dateianfang; ±1 Byte im Lesefenster ändert keine Entscheidung, fread() auf einer offenen Datei mit Größe > 0 liefert nie false. |
| `media_policy.php:307 CastString` | Gespeicherte Dateien mit Inhalt haben immer einen Mimetype-String. |
| `media_policy.php:336 IncrementInteger` | Von normalise() werden hier nur URL, Anbieter und Referenz ausgewertet; eine fehlende Dauer als 0 oder 1 ändert nur das ungenutzte, in beiden Fällen gültige duration-Feld. |
| `media_policy.php:348 CastInt`, `media_policy.php:349 CastInt` | Typumwandlung eines Wertes, der nur als SQL-Parameter, Spaltenwert oder Array-Schlüssel weiterverwendet wird: Datenbank bzw. PHP behandeln "5" und 5 gleich. |
| `media_policy.php:362 FalseValue`, `media_policy.php:363 DecrementInteger`, `media_policy.php:363 IncrementInteger` | Unerreichbar: ein Modulkontext hat immer einen Kurskontext (get_course_context(true) wirft nie, das 0-Fallback wird nie genutzt). |
| `media_policy.php:386 GreaterThan` | Unerreichbar: max_bytes() ist immer > 0 (PHP-Uploadgrenze, mindestens 5M-Fallback), der Zweig für 0 tritt nicht auf. |

#### Versuchsregeln/-verwaltung (34 äquivalent; 2 frühere Einträge sind seit 0805 durch Tests getötet)

| Stellen (Datei:Zeile Mutator) | Begründung |
|---|---|
| `attempt_manager.php:163 CastInt`, `attempt_manager.php:197 CastInt`, `attempt_manager.php:287 CastString`, `attempt_manager.php:311 UnwrapArrayValues`, `attempt_policy.php:165 CastString` | Der Wert hat an dieser Stelle bereits den Zieltyp (Rückgabe von count_records_sql/array_keys/json_decode/ini_get, DB-Spalte NOT NULL). |
| `attempt_manager.php:181 CastInt` | Nur Platzhalter der Fehlermeldung: "3" und 3 ergeben denselben Text. |
| `attempt_manager.php:265 DecrementInteger`, `attempt_manager.php:380 DecrementInteger` | Vorgabewert eines Parameters, der nur mit ">= 0" geprüft wird: -1 und -2 bedeuten beide "nicht prüfen". |
| `attempt_manager.php:278 CastInt`, `attempt_manager.php:629 CastFloat`, `attempt_policy.php:112 CastInt` | Numerischer String in Vergleich oder Arithmetik (<, >, +1, -1, 1.0 - x, is_numeric/(int) in normalise()): PHP rechnet mit "2" wie mit 2. |
| `attempt_manager.php:290 CastBool` | Rückgabe- bzw. Parametertyp (bool/string) wandelt den Wert ohnehin um. |
| `attempt_manager.php:319 CastFloat`, `attempt_manager.php:698 CastInt` ×2, `attempt_manager.php:719 CastInt` ×2, `attempt_policy.php:101 CastInt`, `attempt_policy.php:114 CastInt` | Typumwandlung eines Arguments für einen typisierten Parameter: ohne strict_types wandelt PHP den numerischen String beim Aufruf gleich um. |
| `attempt_manager.php:322 CastInt`, `attempt_manager.php:617 CastInt`, `attempt_manager.php:617 TrueValue`, `attempt_policy.php:134 CastInt` | Typumwandlung eines Wertes, der nur als SQL-Parameter, Spaltenwert oder Array-Schlüssel weiterverwendet wird: Datenbank bzw. PHP behandeln "5" und 5 gleich. |
| `attempt_manager.php:337 DecrementInteger`, `attempt_manager.php:443 DecrementInteger` | recalculate_attempt_aggregates() setzt die Punktzahl jeder Antwort direkt danach auf den berechneten Wert, wenn sie abweicht. |
| `attempt_manager.php:579 GreaterThan`, `attempt_manager.php:616 GreaterThan` | Stufe 0 hat keinen Hinweis: der Schlüssel "gapid:0" fehlt, die Strafe ist in beiden Formen 0.0 bzw. es werden nur zusätzliche, ungenutzte Hinweise geladen. |
| `attempt_manager.php:599 GreaterThan`, `attempt_manager.php:599 IncrementInteger` (`: 0` → `: 1`), `attempt_manager.php:599 DecrementInteger` | Unerreichbar: Antworten und Hinweise setzen eine Lücke der Versuchsversion voraus, und nur veröffentlichbare Versionen (mindestens eine Lücke, `validate_nogaps`) werden versucht; der Zweig für `totalgaps = 0` (Division) tritt nicht auf. |

Getötet statt gelistet (0805, `tests/local/domain/attempt_aggregates_test.php`, je per Handmutation geprüft): `attempt_manager.php:599 IncrementInteger` `round(…, 5)` → `round(…, 6)` war **nicht** äquivalent (1/22 = 0,0454545…: einmal gerundet 0,04545, zweimal gerundet 0,04546 in der Spalte mit 5 Nachkommastellen); `attempt_manager.php:580 OneZeroFloat` `?? 0.0` → `?? 1.0` ist erreichbar (Restore akzeptiert eine Hinweisstufe ohne Hinweis-Datensatz und rechnet mit Strafe 0; ein fortgesetzter Versuch muss dasselbe rechnen).
| `attempt_policy.php:112 DecrementInteger`, `attempt_policy.php:112 IncrementInteger`, `attempt_policy.php:112 GreaterThan` | Bei Grenze 0 (oder fehlender Grenze) ist can_start() immer wahr, attempts_exhausted() bleibt in beiden Formen falsch. |
| `attempt_policy.php:133 ArrayItemRemoval` | Die Versions-ID gehört genau zu einer Aktivität (eindeutig, vorher gegen die Aktivität geprüft): die elangid-Bedingung ist redundant. |

#### version_manager (24 äquivalent; Zeilen nach dem Merge von #43 in 0805)

| Stellen (Datei:Zeile Mutator) | Begründung |
|---|---|
| `version_manager.php:211 CastInt` ×2, `version_manager.php:420 CastInt` | Typumwandlung eines Wertes, der nur als SQL-Parameter, Spaltenwert oder Array-Schlüssel weiterverwendet wird: Datenbank bzw. PHP behandeln "5" und 5 gleich. |
| `version_manager.php:263 ArrayItemRemoval` | Die Versions-ID gehört genau zu einer Aktivität (eindeutig, vorher gegen die Aktivität geprüft): die elangid-Bedingung ist redundant. |
| `version_manager.php:327 CastInt` ×2 | Die veröffentlichte Vorgängerversion ist nie der zu veröffentlichende Entwurf (Status vorher geprüft): der Vergleich ist in beiden Formen wahr. |
| `version_manager.php:391 DecrementInteger`, `version_manager.php:772 DecrementInteger` | Vorgabewert eines Parameters, der nur mit ">= 0" geprüft wird: -1 und -2 bedeuten beide "nicht prüfen". |
| `version_manager.php:397 CastInt`, `version_manager.php:778 CastInt`, `version_manager.php:849 CastInt`, `version_manager.php:862 CastInt` ×2, `version_manager.php:895 CastInt`, `version_manager.php:908 CastInt`, `version_manager.php:909 CastInt`, `version_manager.php:910 CastInt` | Typumwandlung eines Arguments für einen typisierten Parameter: ohne strict_types wandelt PHP den numerischen String beim Aufruf gleich um. |
| `version_manager.php:419 CastInt`, `version_manager.php:948 CastInt` | Numerischer String in Vergleich oder Arithmetik (<, >, +1, -1, 1.0 - x, is_numeric/(int) in normalise()): PHP rechnet mit "2" wie mit 2. |
| `version_manager.php:894 FalseValue` | get_coursemodule_from_*($sectionnum = true) ergänzt nur das ungenutzte Feld sectionnum. |
| `version_manager.php:909 DecrementInteger`, `version_manager.php:910 DecrementInteger` | Fehlende Entwurfs-ID: -1 und 0 bezeichnen beide einen leeren eigenen Entwurfsbereich; file_save_draft_area_files() leert den Versionsbereich in beiden Fällen. |
| `version_manager.php:930 FalseValue` | Verzeichniseinträge existieren nur, wenn der Bereich Dateien enthält; ist er leer, ist die Liste auch mit Verzeichnissen leer, und bei Dateien bestimmt $mediatype den Typ. |
| `version_manager.php:939 Coalesce` | check_draft_files() liefert content_type() derselben Bytes, die danach in den Bereich kopiert werden: beide Seiten von ?? sind gleich. |

#### V1-Rückbau und Manifest (31 äquivalent; Zeilen des Freeze `a764591`, neu geprüft im kanonischen Lauf 0805, vier Einträge zu inzwischen umgeschriebenem Code entfernt)

| Stellen (Datei:Zeile Mutator) | Begründung |
|---|---|
| `v1_decommission_blockers.php:75 UnwrapArrayValues`, `v1_decommission_journal.php:156 UnwrapArrayValues` | Schlüssel unerheblich: Das Ergebnis wird nur mit [] verglichen, gezählt oder an array_slice()/array_merge() übergeben, die numerische Schlüssel ohnehin neu nummerieren. |
| `v1_decommission_blockers.php:114 UnwrapArrayMap`, `v1_decommission_blockers.php:185 CastInt` | Array-Schlüssel: PHP wandelt numerische String-Schlüssel (Datensatz-IDs aus get_records*) selbst in int um; array_keys() liefert bereits int. |
| `v1_decommission_blockers.php:199 CastString` | Nur für Aktivitäten im Zustand approved aufgerufen (approved_digests()); v1_signoff::current_digest() liefert für jeden migrierten Zustand einen String, nie null. |
| `v1_decommission_journal.php:47 CastString` | get_field() liefert für eine fehlende Einstellung false; json_decode(false) und json_decode('') ergeben beide null, progress() dann []. |
| `v1_decommission_journal.php:86 CastString`, `v1_decommission_journal.php:87 CastString`, `v1_decommission_journal.php:181 CastString`, `v1_decommission_journal.php:182 CastString`, `v1_decommissioner.php:189 CastString`, `v1_decommissioner.php:210 CastInt`, `v1_decommissioner.php:217 CastInt`, `v1_decommissioner.php:218 CastString`, `v1_manifest.php:92 CastInt`, `v1_manifest.php:96 CastString`, `v1_manifest.php:227 CastString`, `v1_manifest.php:232 CastString`, `v1_manifest.php:260 CastString`, `v1_manifest.php:277 CastInt` | Der Wert hat an dieser Stelle bereits den Zieltyp (Rückgabe von count_records_sql/array_keys/json_decode/ini_get, DB-Spalte NOT NULL). |
| `v1_decommission_journal.php:103 UnwrapArrayValues` | progress() liest von der gespeicherten Liste nur die Werte (json_decode(..., true), array_intersect() mit STEPS); ob sie als JSON-Liste oder -Objekt gespeichert ist, ändert das Ergebnis nicht. |
| `v1_decommission_journal.php:204 CastBool` | && liefert bereits bool; der Cast des linken Operanden ändert das Ergebnis nicht. |
| `v1_decommissioner.php:191 InstanceOf_` | json_decode() liefert ein Objekt, ein Array oder einen Skalar; isset($x->digest, $x->manifest) ist für Nicht-Objekte immer falsch. |
| `v1_decommissioner.php:227 DecrementInteger`, `v1_decommissioner.php:227 IncrementInteger`, `v1_decommissioner.php:245 DecrementInteger`, `v1_decommissioner.php:245 IncrementInteger` | Wartezeit auf eine belegte Sperre (4, 5 oder 6 s): keine Entscheidung hängt davon ab, die Belegt-Antwort ist in allen Fällen dieselbe. |
| `v1_manifest.php:92 DecrementInteger` | Ein fehlendes Format heißt Format 1; jeder Vorgabewert außer dem aktuellen Format 2 entscheidet gleich (0 und 1 sind beide nicht das aktuelle Format). |
| `v1_manifest.php:187 UnwrapFinally`, `v1_manifest.php:192 MethodCallRemoval` | Das Recordset wird beim Verlassen der Funktion ohnehin freigegeben; close() ändert kein Ergebnis. |
| `v1_manifest.php:233 CastInt` | Typumwandlung eines Arguments für einen typisierten Parameter: ohne strict_types wandelt PHP den numerischen String beim Aufruf gleich um. |

## 11. Scope `php`: Messung, entfernte tote Pfade, verbleibende Lücken (#49 AK2)

Messung: private Testsite (Moodle 4.5.17, PostgreSQL 16, PHP 8.3.6, pcov,
Branches per `tests/coverage/branches.php`), vollständiger Lauf aller
PHPUnit-Tests des Plugins, Gate wie in Abschnitt 7 mit `--scope php
--require-branches php`. Gemessen auf Commit `f922fb6` (Tree
`e91f499456111ad31fd1286659cdbda97e80f7db`); dieser Abschnitt ändert nur
`docs/`. Die abschließende Messung mit Tree-SHA und Rohberichten (Clover,
Cobertura, LCOV, `gaps.txt`, `summary.md`) liegt in den Nachweisen.

| | Zeilen | Branches |
|---|---|---|
| Basis (8bd033a) | 85,08 % (5070/5959) | 76,72 % (1476/1924) |
| jetzt | 98,94 % (5891/5954) | 95,35 % (1825/1914) |

### 11.1 Auflösung „85,89 % roh gegen 95,35 % Gate" (Re-Audit 10.12.2026)

Die Rohzahl `1826 of 2126 branch outcomes taken (85.89%)` ist die Ausgabe von
`branches.php report` über die **ganze** Instrumentierungskarte des
PHPUnit-Laufs (cc2d29d), also über beide PHP-Scopes. Zerlegt nach
`gate.json` (nachgerechnet aus dem Rohbericht `phpbranches.lcov` jenes Laufs):

| Teil | Dateien | Ausgänge | genommen |
|---|---|---|---|
| Scope `php` (vom PHPUnit-Gate beurteilt) | 72 | 1914 | 1825 (95,35 %) |
| Scope `php_entry` (Seiten, `settings.php`, CLI; beurteilt in `coverage.yml`) | 10 | 212 | 1 |
| **Rohbericht** | 82 | **2126** | **1826 (85,89 %)** |

Die „212 ausgeschlossenen Outcomes" sind also genau alle Ausgänge der zehn
Einstiegspunkte (`admin_migrate_v1.php` 43, `cli/decommission_v1.php` 28,
`cli/migrate_v1.php` 18, `edit.php` 12, `index.php` 10, `media.php` 29,
`report.php` 42, `settings.php` 2, `transcript.php` 20, `view.php` 8), und
der „1 Treffer nicht im Gate" ist `settings.php:59` (`if ($ADMIN->fulltree)`,
wahr), den ein PHPUnit-Test beim Einbinden der Einstellungen nimmt. Kein
Ausgang war aus einem Nenner entfernt: `php_entry` wird mit denselben 212
Ausgängen über PHPUnit, Behat und Playwright beurteilt (Abschnitt 10:
209/212, die drei ungedeckten sind in Abschnitt 8 einzeln begründet). Seit
0805 schreibt das Gate diese Zerlegung in jede Zusammenfassung und jeden
Ausgang nach `outcomes.json`; eine Ausnahme einzelner Ausgänge ist nur über
`tests/coverage/branch_exclusions.json` möglich (Stand: keine, Abschnitt 2).

### 11.2 Messung 0805 mit Kurzschluss je Operand

Teilmessung zur Validierung (Strang cov, private Testsite, Moodle 4.5.17,
PostgreSQL 16, PHP 8.3.6, pcov; Produktionscode von `c6baea4`, alle 1246
PHPUnit-Tests bestanden, 1 übersprungen):
`2236 of 2602 branch outcomes taken (85.93%)`, davon

| Scope | Zeilen | Branches (Entscheidungen + Operanden) |
|---|---|---|
| `php` | 98,94 % (5894/5957) | **95,47 % (2234/2340)**, vorher ohne Operanden 1914 Ausgänge |
| `php_entry` (im PHPUnit-Bericht, nicht hier beurteilt) | — | 2/262 (vorher 212 Ausgänge) |

Kritische Module (Branches): Bewertung 97,27 %, Versuchsregeln/-verwaltung
97,64 %, version_manager 99,32 %, V1-Rückbau 97,65 %, Medienregeln 96,32 %,
Privacy 97,37 %, Webservice-Zugriff 100 %. Die neue Messung fand fünf
Operanden kritischer Module, die kein Test allein entschieden hatte; sie sind
jetzt getestet (`decision_operands_test`, `attempt_aggregates_test`).
`php_entry` mit den 50 neuen Operanden-Ausgängen misst erst der kanonische
Lauf (Behat/Playwright); nach Durchsicht der 26 Operatoren gegen die
vorhandenen Szenarien ist allein das `die()` hinter
`defined('MOODLE_INTERNAL') ||` in `settings.php` unerreichbar.

Jeder vom Gate nicht als gedeckt gezählte Ausgang dieser Messung steht mit
Kategorie in `docs/dev/coverage-branch-ledger.json` (368 Einträge: 262
`php_entry`, 106 ungedeckt in `php`, davon 5 seither getestet, 14 erreichbare
offene Lücken innerhalb der Schwelle, der Rest Abwehr-/Typzweige mit
Begründung). Die finalen Zahlen auf dem Freeze liefert der kanonische Lauf.

Die neuen Tests prüfen Entscheidungen und Fehlerpfade, keine bloße
Ausführung: Aktivitätsformular (Vorgaben, Sprachwahl, Validierung jeder
Policy-Eingabe, Bewertungswarnung nach `attempt_policy::grading_at_risk()`,
#39 AK3), Datei-Callback (Kontext, Dateibereich, fehlender Name,
Verzeichnis, fehlende Datei, als Video getarntes HTML), POST/Sesskey-Wächter,
Notenbuch (Punkte/Skala/keine, Reset), Ausgabeklassen und Formulare,
Ereignisse, Navigation, Restore unvollständiger Sicherungen (jedes fehlende
Pflichtfeld verwirft die Version bzw. lässt Lernendendaten aus), Upgrade
(Wiederaufnahme über vollständigem Schema, Selbstheilung, älteste
V1-Basis), V1-Migration/Verifikation/Freigabe/Rückbau an Teilbeständen,
Privacy der V1-Daten, Medienregeln, Inhaltsvalidierung beliebiger
Eingabeformen, Bewertung mit Fremd-Subplugins und feindlichen Eingaben.
Bestehende Tests, die Verhalten bereits prüften, aber eine Einheit nicht in
`@covers` nannten, haben methodengenaue `@covers` erhalten (`lib_test`,
`privacy/provider_test`, `external/set_draft_media_test`).

Keine `@codeCoverageIgnore` wurden eingeführt. Nachweislich tote Pfade wurden
entfernt statt ignoriert:

| Stelle | Warum tot |
|---|---|
| `latin_script_handler`: `class_exists('Normalizer')`-Abfragen | intl ist für jede unterstützte Moodle-Version Pflicht (`admin/environment.xml`, 4.5: `level="required"`) |
| `authoring_helper::require_useregex_if_needed()`: `?? []` bei `gaps`/`answers` | beide Aufrufer übergeben nur validierte Parameter; `validate_parameters()` setzt `VALUE_DEFAULT []` |
| `privacy\provider::export_user_data()`: eigene Leerprüfung vor `get_responses_by_attempt()` | die Funktion antwortet für eine leere Liste selbst `[]`; eine Prüfung statt zwei |

Verbleibende ungedeckte Stellen (innerhalb der Schwelle, je mit Grund):

| Stelle | Grund |
|---|---|
| `classes/courseformat/overview.php` (26 Zeilen) | Basisklasse gibt es erst ab Moodle 5.0; der Test läuft auf 5.3, die Messzelle ist 4.5 |
| `lib.php` 42, `mod_form.php` 31/33 | Dateiebene (`define`, `require_once`); `@covers` einer Funktion/Klasse rechnet sie nicht an |
| `lib.php` 665–668 (`header()`/`send_stored_file()`) | unter PHPUnit nicht ausführbar (`send_file()` beendet alle Ausgabepuffer); die Zugriffsentscheidungen davor sind getestet, das Ausliefern prüfen Behat/Playwright |
| `restore_elang_stepslib.php`: `?? ''`-Rückfälle bei Textfeldern, `is_scalar`/`is_string`/UTF-8-Prüfungen, `MAX_CUES` beim Lesen | XML-Parser liefert stets Strings in UTF-8; > 4000 Cues in einer Testsicherung zu teuer (die Grenze selbst prüft `version_manager_content_test`) |
| `latin_script_handler` 122/151/155, `backup_elang_activity_task` 65/69: `?? $text` nach `preg_replace()`/`Normalizer` | Fehlerrückgabe nur bei ungültigem UTF-8, das vorher (`mb_strtolower`) ersetzt wird; für PHPStan L8 nötige Typbehandlung |
| `attempt_manager` 651/656 (`onlock`) | Instrumentierung der Mehrprozess-Tests; deren Kindprozesse zählen keine Branches (Abschnitt 3) |

