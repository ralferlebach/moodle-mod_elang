# Statische Sicherheitsanalyse (SAST, #54)

Dieses Dokument beschreibt die statische Analyse von mod_elang: welche Werkzeuge
in welcher Version was prüfen, was bewusst nicht geprüft wird und warum, welche
Ausnahmen es gibt, wie die Berichte aussehen und welche Befunde behoben wurden.
Alles hier ist im Repository versioniert und läuft bei **jedem Push und jedem
Pull Request** im gemeinsamen Gate-Kern (`.github/workflows/gate-core.yml`,
Job **`SAST`**), lokal mit denselben Befehlen (Abschnitt „Lokal ausführen“).

Kurzfassung: PHPStan Stufe 8 und Psalm Stufe 2 gegen den gepinnten Moodle-Kern,
eine Psalm-Taint-Analyse mit Moodle-Quellen und -Senken, Semgrep mit eigenen,
versionierten Regeln für PHP (Moodle-DML), JavaScript/TypeScript/React,
Mustache und die Workflow-Konfiguration, dazu Positiv-/Negativ-Fixtures für
jede Regel. Ein Werkzeugfehler, ein fehlender oder unlesbarer Bericht und jeder
Befund lassen den Job scheitern.

## Werkzeuge und Versionen

| Werkzeug | Version | Pinning | Zweck |
|---|---|---|---|
| PHPStan | 2.4.0 | `tools/sast/composer.lock` (Commit `ea68c21b…`) | Typ- und Fehleranalyse, Stufe 8 (AK1) |
| micaherne/phpstan-moodle | 1.1.0 | `composer.lock` (`95df7a32…`) | lädt den Moodle-Klassenlader des analysierten Kerns, damit Moodles Klassen-Aliase (`moodle_url` → `core\url`, `context_module` …) wie zur Laufzeit aufgelöst werden |
| Psalm | 6.4.1 (Phar) | `composer.lock` (`cf7dd047…`) | Typanalyse Stufe 2 und Taint-Analyse (AK2) |
| Semgrep CLI | 1.188.0 | `tools/sast/requirements-semgrep.txt`: Semgrep und alle 66 Abhängigkeiten mit Version **und** SHA-256 (`pip install --require-hashes`), Python 3.13 | Mustersuche mit eigenen Regeln (AK3–AK5) |
| Moodle-Kern 4.5 | Tag `v4.5.17`, Commit `9bf85a81cca25af2547355ad8950c40118567833` | im Workflow; ein verschobener Tag lässt den Job scheitern | Analysegrundlage (unterstützte Untergrenze) |
| Moodle-Kern 5.3 | Tag `v5.3.2`, Commit `07e0b772dd712500fb508b6c0515da33f323b1f6` | ebenso | nur für Code, den es erst ab Moodle 5.0 gibt |
| PHP / Python (CI) | 8.4 / 3.13 | `shivammathur/setup-php`, `actions/setup-python` per Commit-SHA | Laufzeit der Werkzeuge |

**Warum Psalm 6.4.1 und nicht die neueste Version:** Ab Psalm 6.5 verweigert
das Phar den Start auf PHP 8.3 unterhalb 8.3.16 („Psalm requires a PHP version
>= 8.3.16“). Die lokale Referenzumgebung (Ubuntu 24.04) hat PHP 8.3.6; die
Distribution liefert keine neuere 8.3. Damit lokal und in CI **dieselbe**
Version mit denselben Befunden läuft, ist 6.4.1 gepinnt, die neueste Version,
die in beiden Umgebungen startet. Sie unterstützt die Syntax des Plugins (PHP
8.1–8.4) und die Taint-Analyse vollständig. Ein Upgrade ist eine bewusste
Änderung von `composer.json`/`composer.lock` (siehe „Werkzeuge aktualisieren“).

Keine SaaS-Pflicht: alle Werkzeuge laufen offline gegen das Repository; Semgrep
mit `--metrics=off`, ohne Registry-Regeln.

## Umfang

Analysiert werden alle produktiven PHP-Pfade, also alles, was das Release-ZIP
ausliefert: die Einstiegsseiten im Wurzelverzeichnis (`admin_migrate_v1.php`,
`edit.php`, `index.php`, `lib.php`, `media.php`, `mod_form.php`, `report.php`,
`settings.php`, `transcript.php`, `version.php`, `view.php`), `backup/`,
`classes/`, `cli/`, `db/` und `lang/en/`. Semgrep prüft zusätzlich
`amd/src/`, `js/src/` (TypeScript/React), `templates/` (Mustache) und
`.github/workflows/`.

Nicht analysiert, jeweils mit Grund:

| Pfad | Grund |
|---|---|
| `tests/` | Testcode, wird von PHPUnit/Behat/Playwright selbst ausgeführt; die Mehrprozess-Fixtures sind export-ignored CLI-Treiber. |
| `tools/` | Entwicklerwerkzeuge, export-ignored. Die SAST-Fixtures darin sind absichtlich unsicher und werden vom Fixture-Test einzeln geprüft. |
| `lang/xx/` (außer `en`) | export-ignored (AMOS ist zuständig); reine String-Arrays derselben Form wie `lang/en`. |
| `amd/build/`, `js/vendor/`, `node_modules/` | generiert bzw. Fremdcode; geprüft werden die Quellen (`amd/src/`, `js/src/`). Die Reproduzierbarkeit der Builds prüft `lint-js` (#51). |
| `classes/courseformat/overview.php` in Psalm und im 4.5-Lauf von PHPStan | erweitert `core_courseformat\activityoverviewbase`, das es erst ab Moodle 5.0 gibt; der Kern lädt die Klasse nur dort. PHPStan analysiert sie gegen Moodle 5.3 (`tools/sast/phpstan-53.neon`), Semgrep wie alle anderen Dateien. |

## Konfiguration

Alles liegt unter `tools/sast/` (export-ignored, nie im Release-ZIP; das
prüft `.github/scripts/check-release-zip.py` am veröffentlichten Archiv in
`release-artefact.yml` und — mit gepflanzten Gegenbeispielen — bei jedem Push
im Gate-Kern, siehe „Abgleich mit #49–#51"):

| Datei | Inhalt |
|---|---|
| `composer.json`, `composer.lock` | PHPStan, phpstan-moodle, Psalm (Composer-Plugins aus) |
| `requirements-semgrep.txt` | Semgrep mit Hashes |
| `phpstan.neon`, `phpstan-53.neon` | Stufe 8, Pfade, Ausschlüsse, Kernkorrekturen |
| `stubs/moodle-core.phpstub` | Kernkorrekturen für PHPStan (siehe unten) |
| `psalm.xml` | Stufe 2, Moodle-Globale, Kernsicht, bewertete Befundklassen |
| `psalm-prepare.php` | erzeugt die Psalm-Sicht auf den Kern in `tools/sast/build/` |
| `semgrep/*.yml` | die Regeln |
| `fixtures/` | Positiv-/Negativ-Fixtures je Regel |
| `run.sh` | einziger Einstieg für CI und lokal |

### Scan-Scope je Werkzeug (AK1/AK3, DoD1)

| Werkzeug | Konfiguration | gescannte Pfade | ausgenommen |
|---|---|---|---|
| PHPStan Stufe 8, Kern 4.5 | `tools/sast/phpstan.neon` | `admin_migrate_v1.php`, `edit.php`, `index.php`, `lib.php`, `media.php`, `mod_form.php`, `report.php`, `settings.php`, `transcript.php`, `version.php`, `view.php`, `backup/`, `classes/`, `cli/`, `db/`, `lang/en/` | `classes/courseformat/overview.php` (nur ab 5.0, siehe nächste Zeile) |
| PHPStan Stufe 8, Kern 5.3 | `tools/sast/phpstan-53.neon` | `classes/courseformat/overview.php` | — |
| Psalm Stufe 2 | `tools/sast/psalm.xml` | wie PHPStan 4.5 (dieselben Dateien und Verzeichnisse) | `classes/courseformat/overview.php`; Kernsicht `build/moodle` nur als Typreferenz |
| Psalm Taint | `psalm.xml` + `--taint-analysis` | wie Psalm Stufe 2 | wie Psalm |
| Semgrep | `tools/sast/semgrep/*.yml`, Aufruf in `run.sh` | das ganze Repository, je Regel gefiltert: PHP (`*.php`), JS/TS/TSX (`amd/src/`, `js/src/`), Mustache (`templates/`), Workflows (`.github/workflows/*.yml`) | `tests/`, `tools/sast/fixtures/`, `tools/sast/vendor/`, `tools/sast/build/`, `amd/build/`, `js/vendor/`, `node_modules/`, `*.min.js` |
| Regel-Fixtures | `run.sh fixtures` | `tools/sast/fixtures/semgrep/<Regel>/`, `tools/sast/fixtures/psalm-taint/` | — |

Der Scope deckt alle Laufzeitdateien des Release-ZIPs ab (die Liste in
`check-release-zip.py`, Muster `RUNTIME`): PHP über PHPStan/Psalm/Taint/Semgrep,
JavaScript/TypeScript-Quellen und Templates über Semgrep. Die gebauten Bundles
(`amd/build/`, `js/vendor/react/`) werden nicht doppelt bewertet; ihre
Übereinstimmung mit den Quellen prüft `lint-js` (#51).

### PHPStan (AK1)

Stufe 8, `phpVersion` 8.1–8.4. Moodle-bewusst über phpstan-moodle: Es scannt den
angegebenen Kern und führt dessen Klassenlader aus (gegen einen schreibgeschützten
Checkout, nie gegen eine laufende Site).

**Kernkorrekturen** (`stubs/moodle-core.phpstub`): Wo ein Docblock des Kerns
breiter ist als die Implementierung, wird er auf die Implementierung verengt –
nie für Plugin-Code. Jede Korrektur nennt die Kernzeilen (v4.5.17):

| Korrektur | Grund |
|---|---|
| `context\module|course|user::instance()`, `context::instance_by_id()` | mit `MUST_EXIST` wird bei fehlendem Datensatz geworfen, `false` gibt es nur bei `IGNORE_MISSING` (bedingter Rückgabetyp) |
| `get_file_storage()` | `null` nur beim Aufruf `get_file_storage(true)` |
| `file_prepare_draft_area()` `$itemid` | der Kern dokumentiert selbst „Can be null“ und prüft `is_null()` |
| `get_coursemodule_from_id()` | wie `instance()`: `false` nur ohne `MUST_EXIST` |
| `cli_error()` | beendet den Prozess (`@return never`) |
| `moodleform_mod::get_course()` | dokumentiert `int`, liefert den Kursdatensatz |
| `moodle_recordset` | jede Zeile ist `stdClass` |
| `xmldb_table::add_index()`, `xmldb_index::__construct()` `$type` | die Konstanten sind boolesch (`XMLDB_INDEX_UNIQUE = true`) |

**Ignorierter Befund (genau einer, `count: 1`):**
`transcript_masker::mask(iterable $gaps)`: „no value type specified in
iterable type iterable“. Moodles PHPDoc-Prüfung (`moodle-plugin-ci phpdoc`)
verlangt, dass der dokumentierte Typ dem nativen `iterable` entspricht; der
Elementtyp steht in der Beschreibung. (Der frühere zweite Eintrag,
`$hassiteconfig` in `settings.php`, entfiel mit der Prüfung selbst: der Kern
bindet die `settings.php` eines Aktivitätsmoduls nur für Inhaber von
`moodle/site:config` ein, die Bedingung war nie falsch; #49, docs/dev/coverage.md.)

`reportUnmatchedIgnoredErrors: true`: wird ein Befund behoben, scheitert der
Lauf, bis der Eintrag entfernt ist. Keine Baseline-Datei.

**Zusammenspiel mit der Moodle-PHPDoc-Prüfung:** `moodle-plugin-ci phpdoc`
akzeptiert für einen Parameter mit nativem Typ `array` nur `array` oder eine
Form mit `[]`. Array-Parameter sind deshalb als `T[]` dokumentiert (`mixed[]`,
`string[]`, `array<string,mixed>[]`); genauere Formen (`array<…>`, Shapes)
stehen nur an Rückgabewerten, Eigenschaften und untypisierten Parametern.

**Grenze:** PHPStan kennt den Typ globaler Variablen nicht; `$DB` ist dort
`mixed`, Aufrufe darauf werden ab Stufe 8 nicht typgeprüft. Diese Lücke schließt
Psalm, das `$DB`, `$CFG`, `$USER`, `$PAGE`, `$OUTPUT` … über `<globals>` typisiert
und alle DML-Aufrufe prüft.

### Psalm Stufe 2 und Taint-Analyse (AK2)

`psalm-prepare.php` liest den gepinnten Kern (ohne Kerncode auszuführen) und
erzeugt in `tools/sast/build/`:

1. `moodle-aliases.phpstub`: ein `class_alias()` je alter Klassenname (185 für
   v4.5.17) aus den `class_alias()`-Aufrufen des Kerns und allen
   `db/renamedclasses.php`.
2. `moodle/`: die Kerndateien, die Psalm liest, mit genau zwei deterministischen
   Änderungen: Klassenköpfe, die einen Alias als Elternklasse oder Interface
   nennen, nennen die aktuelle Klasse (Psalm 6.4 bricht sonst ab: „Could not get
   class storage for renderable“), und die Docblock-Ergänzungen für Taint und die
   Kernkorrekturen (dieselben wie oben, plus `get_lock()` → `lock|false`,
   `file_storage::get_file()` → `stored_file|false`, `event\base::get_*_mapping()`
   wie im eigenen Text des Kerns, `core_user_data_provider` `\context`,
   `xmldb_table::add_field()` mit Tippfehler `xmlddb_field`, `moodle_database::get_records*()`
   → `array<stdClass>`).

Fehlt eine Annotationsstelle im Kern (z. B. nach einem Kern-Upgrade), bricht das
Skript mit Exit 1 ab – eine Senke kann nicht still verschwinden.

**Taint-Quellen:** `required_param()`, `optional_param()`, `required_param_array()`,
`optional_param_array()` sowie Psalms eingebaute Quellen (`$_GET`, `$_POST`,
`$_COOKIE`, `$_REQUEST`, `$_SERVER` …).
**Senken:** SQL-Text, WHERE-Fragment, Sortierung und Feldliste aller
Raw-SQL-Methoden von `moodle_database` (`execute`, `get_records_sql`,
`get_record_sql`, `get_recordset_sql`, `get_field_sql`, `get_fieldset_sql`,
`count_records_sql`, `record_exists_sql`, `get_records_sql_menu`, alle
`*_select`-Methoden, `set_field_select`, `$sort`/`$fields` von `get_records`,
`get_recordset`, `get_records_list`, `get_recordset_list`, `get_records_menu`);
HTML: `echo`/`print` (eingebaut), `html_writer::tag|nonempty_tag|div|span|link`
(Inhalt), `core_renderer::notification|heading|box|container`; Header:
`redirect()` (URL).
**Escapes:** `s()`, `format_string()`, `format_text()` (HTML und Anführungszeichen).
Der Parameter-Array der DML-Methoden ist nie eine Senke: Binden ist die Lösung.

Die Plugin-Bibliotheken `lib.php` und `db/upgradelib.php` stehen zusätzlich als
Stub in der Konfiguration: Moodle lädt sie über `$CFG->dirroot`-Pfade, die
Psalm nicht auflöst; so sind ihre Funktionen überall bekannt.

**Bewertete Befundklassen** (`<issueHandlers>` in `psalm.xml`, jeweils mit
Begründung im Kommentar und – wo möglich – auf die betroffenen Dateien
begrenzt, nie projektweit):

| Klasse | Behandlung | Grund |
|---|---|---|
| `UnresolvableInclude`, `MissingFile` | unterdrückt, Dateiliste | `config.php` und `$CFG->dirroot`/`libdir`-Pfade liegen außerhalb eines Plugin-Checkouts; kein Code-Befund |
| `UndefinedGlobalVariable`, `PossiblyUndefinedGlobalVariable` | unterdrückt, `settings.php`, `version.php`, `lang/en/elang.php` | `$plugin`, `$settings`, `$ADMIN`, `$string` stellt die einbindende Kerndatei bereit |
| `PropertyNotSetInConstructor` | unterdrückt, Event-, Navigations- und Formularklassen | der Kern setzt diese geerbten Eigenschaften außerhalb des Konstruktors (`event\base::create()`, `initialise()`, Formular-Konstruktorkette) |
| `ArgumentTypeCoercion`, `MoreSpecificReturnType`, `LessSpecificReturnStatement`, `TypeDoesNotContainType` (nur `edit.php`) | unterdrückt, Dateiliste | Psalm 6.4 typisiert `(object) [...]` als Objekt-Shape statt `stdClass`; in PHP ergibt der Cast immer `stdClass`. Jede Fundstelle wurde einzeln geprüft (`update_record()`-Daten, Migrationsberichte, Exportdaten) |
| `UndefinedMethod` | unterdrückt, nur `renderer_base::footer` und `::paging_bar` | `$OUTPUT` ist zur Laufzeit `core_renderer`; nach unreinen Kernaufrufen (`require_login()`) verliert Psalm den Typ der Globalen |
| Befunde in `build/moodle` (Kerncode) | unterdrückt | Kerncode, nur über Vererbung analysiert; nicht unserer |
| `RedundantCastGivenDocblockType`, `RedundantCast`, `DocblockTypeContradiction`, `RedundantConditionGivenDocblockType`, `RedundantCondition` | **info** (bleiben im Bericht sichtbar), Dateiliste | defensive Casts gegen Kern-Docblocks: Datenbanktreiber liefern Zahlen als Strings, die Docblocks sagen `int`; die Casts sind zur Laufzeit nötig |
| `RiskyTruthyFalsyComparison`, `MissingClosureReturnType` | **info**, Dateiliste | Stilbefunde ohne Typ- oder Sicherheitsfehler; Aufräumen gehört zu #48 |

`findUnusedIssueHandlerSuppression` ist aus: Psalm 6.4 meldet Handler der Stufe
`info` fälschlich als „nicht ausgelöst“, obwohl die Befunde im Bericht stehen.

### Semgrep (AK3–AK5)

Regeln in `tools/sast/semgrep/`, jede mit CWE und Issue-Bezug:

| Regel | Datei | Sprache | Findet |
|---|---|---|---|
| `elang-moodle-dml-sql-injection` | `moodle-dml.yml` | PHP (Taint-Modus) | dynamische Werte im SQL-Text, WHERE-Fragment, Sortierung oder Feldliste der Raw-SQL-Methoden – direkt, interpoliert und **indirekt** über mehrere Zuweisungen (`$sql .= …`). Quellen: Request-Parameter, Superglobale, Funktionsparameter, Eigenschaften geladener Datensätze/Objekte, `json_decode()`, Dateien, `get_config()`. **Allowlist** (Sanitizer): `get_in_or_equal()`, alle `$DB->sql_*()`-Helfer, Integer-/Float-Casts, `intval()`, `count()`, Platzhalterlisten, `core_user\fields`-SQL. Konstanten (Tabellen-/Spaltennamen aus Klassenkonstanten) sind keine Quellen. |
| `elang-mustache-unescaped` | `output-xss.yml` | Mustache | `{{{…}}}` und `{{&…}}` |
| `elang-react-dangerously-set-inner-html` | `output-xss.yml` | TS/JS/React | `dangerouslySetInnerHTML` |
| `elang-dom-html-sink` | `output-xss.yml` | TS/JS | nicht konstante Strings in `innerHTML`, `outerHTML`, `insertAdjacentHTML`, `document.write`, `createContextualFragment`, `DOMParser`, jQuery `.html()` |
| `elang-javascript-url-literal` | `url-schemes.yml` | PHP/JS/TS/Mustache | `javascript:`-/`vbscript:`-URLs, `data:text/html` |
| `elang-dom-url-sink` | `url-schemes.yml` | TS/JS/React | nicht konstante URLs in `href`, `src`, `action`, `formAction`, `location`, `window.open`, `setAttribute('href'…)`, React `href={…}`/`src={…}` |
| `elang-gha-untrusted-expression-in-run` | `workflows.yml` | Workflows | `${{ github.event.* }}`, `github.head_ref`, `github.ref(_name)`, `inputs.*` direkt in `run:` |
| `elang-gha-action-not-pinned` | `workflows.yml` | Workflows | Actions ohne vollständigen Commit-SHA |
| `elang-gha-write-all-permissions` | `workflows.yml` | Workflows | `permissions: write-all` |
| `elang-gha-pull-request-target-checkout` | `workflows.yml` | Workflows | Checkout des PR-Heads unter `pull_request_target` |

**Ausnahmen** – jede steht als eng formulierter Ausdruck in der Regel selbst,
mit Begründung im Kommentar; keine Pfad-Pauschalausnahme, kein `nosemgrep`:

| ID | Stelle | Begründung |
|---|---|---|
| E-DML-1 | `privacy\provider::anonymise_authoring_where()`, `delete_attempts_and_responses_where()` (WHERE-Fragment als Parameter) | alle Aufrufer übergeben Literale oder `get_in_or_equal()`-Fragmente, die Werte stehen in `$params`; bei neuem Aufrufer erneut prüfen |
| E-DML-2 | `attempt_report::order_by()`, `::build_list_query()` | `order_by()` bildet die Sortierung über die Allowlist `SORT_COLUMNS` ab und fixiert ASC/DESC; `build_list_query()` bindet jeden Filterwert. Beide werden von der Regel selbst geprüft (ihre Parameter sind dort Quellen). |
| E-XSS-1 | `report_overview.mustache` `{{{actions}}}` | `$output->render(action_menu)`, aus `moodle_url` und `get_string()` gebaut |
| E-XSS-2 | `media_page.mustache` `{{{formhtml}}}` | `moodleform::render()` des Medienformulars; das Formular escaped seine Werte |
| E-URL-1 | `amd/src/player.js` `gap.linkurl` | serverseitig nur http(s) gespeichert (`content_validator::link()` → `media_policy::is_http_url()`) und ausgeliefert (`get_attempt_cues::safe_linkurl()`, `PARAM_URL`) |
| E-URL-2 | `amd/src/player.js` `media.url`, `file.url` | Pluginfile-URLs aus `moodle_url` bzw. nur als http(s) angenommene Medien-URL (`media_policy::normalise()`) |
| E-URL-3 | `amd/src/player.js` `builder(media.providerref)` | feste Provider-Vorlagen (`PROVIDER_EMBEDS`, https) mit `encodeURIComponent()` und serverseitig gegen das ID-Muster geprüfter Referenz (`provider_registry`) |
| E-URL-4 | `js/src/components/EditorApp.tsx` `<video src={mediasrc}>` | ein Medienelement führt keine `javascript:`-URL aus; Quelle wie E-URL-2 |

## Fixtures (DoD2)

`tools/sast/fixtures/semgrep/<Regel-ID>/` enthält je Regel mindestens eine
`bad*`-Datei (muss von genau dieser Regel gemeldet werden) und eine `good*`-Datei
(darf von keiner Regel gemeldet werden): SQL direkt, indirekt über mehrere
Zuweisungen, interpoliert, als Sortierung; Mustache `{{{ }}}`/`{{& }}`;
`dangerouslySetInnerHTML`; `innerHTML`/`insertAdjacentHTML`; `javascript:` in
JS, Mustache und PHP; ungeprüfte URL in `href` (DOM und React); die vier
Workflow-Regeln. Die `good`-Dateien enthalten die erlaubten Formen
(gebundene Parameter, `get_in_or_equal()`, `sql_like()`, Konstanten, Casts,
`textContent`, `https:`-Literale, `env:`-Übergabe, SHA-Pins) und die
Ausnahmen E-XSS-1/2 und E-URL-1.
`tools/sast/fixtures/psalm-taint/` prüft die Taint-Konfiguration: SQL-, HTML-,
Superglobal- und Redirect-Fluss müssen `TaintedSql`, `TaintedHtml` bzw.
`TaintedHeader` auslösen, gebundene Parameter, `s()`/`format_string()` und eine
feste `moodle_url` nicht.
PHP-Beispiele liegen im Repository als `.txt`: Ein Checkout kann unter einem
Webroot liegen, und absichtlich unsicheres PHP darf dort nicht laufen (#60).
`run.sh` kopiert die Beispiele für die Prüfung in ein temporäres Verzeichnis
außerhalb des Checkouts, gibt den PHP-Beispielen dort ihre Endung zurück und
löscht es danach; eine eingecheckte `.php`-Datei unter `fixtures/` lässt den
Lauf scheitern. In dieser Beschreibung heißen die Dateien wie dort, z. B.
`bad-echo.php`.
`bash tools/sast/run.sh fixtures` prüft alles; der Schritt „SAST rule fixtures“
im Gate-Kern führt ihn bei jedem Push aus.

## Schweregrad-Policy (AK8)

Verbindlich ab 2026120805. Jede Diagnose hat genau eine der drei Behandlungen;
„unbewertet" gibt es nicht.

| Stufe | Was | Behandlung im Gate |
|---|---|---|
| **error** | jeder Befund von PHPStan (Stufe 8), jede Psalm-Diagnose der Stufe `error` (Stufe 2), jeder Taint-Befund (`Tainted*`), jeder Semgrep-Treffer (alle Regeln `severity: ERROR`), jeder Werkzeugfehler (Absturz, fehlender/kaputter Bericht, Regel-Timeout, nicht parsbare Datei) | **blockiert** (`run.sh`, Exit 1). Beheben; nur ein nachgewiesener False Positive darf als eng begrenzte, begründete Ausnahme (Datei/Regel-Ausdruck, nie projektweit) eingetragen werden |
| **info, sicherheitsrelevant** | eine Info-Diagnose, die eine Sicherheitsprüfung schwächt — z. B. ein Senkenaufruf, den die Taint-Analyse wegen unbekannten Typs nicht als Senke erkennt, ein möglicher `null`/`false`-Wert, der eine Berechtigungs- oder Ausgabeentscheidung erreicht | **einzeln** in der Tabelle unten bewertet (Fundstelle, Grund, Kompensation); jede neue Fundstelle dieser Art ist vor dem Merge zu bewerten |
| **info, nicht sicherheitsrelevant** | Psalm-`Mixed*`-Familie (Stufe 2 meldet sie als info), defensive Casts/Prüfungen gegen Kern-Docblocks, Stilbefunde | **Policy**: sichtbar im Bericht (`psalm.json`/`psalm.sarif`), nicht blockierend, Aufräumen gehört zu #48; die Anzahl je Typ wird bei jedem Freeze neu erhoben (Tabelle unten) |

Psalm meldet `Possibly*Null`/`Possibly*False`/`PossiblyInvalid*` auf Stufe 2
als `error` — sie blockieren also immer. Einzige Ausnahme laut Psalm-Doku
(„Error levels": auf Stufe 2 sind `Mixed*` und `PossiblyNullOperand` info):
`PossiblyNullOperand`; im Bericht steht davon keine einzige.

### Einstufung der Psalm-Info-Diagnosen (Stand 2026120805)

Lauf: `run.sh prepare psalm taint` auf Commit `efc8b97` (Produktionscode
identisch mit `c6baea4`), Kern v4.5.17, Psalm 6.4.1; `psalm.json` mit
**1353 Diagnosen, alle `info`, 0 `error`**; Taint-Lauf **0 Befunde**.

| Typ | Anzahl | sicherheitsrelevant | Behandlung |
|---|---:|---|---|
| `MixedArgument` | 340 | nein (Teilmenge geprüft, s. u.) | Policy. Die Argumente an Senken sind einzeln geprüft: `echo` (35×, ausschließlich Rückgaben von `$OUTPUT->…`/`groups_print_activity_menu()`), DML `*_select`/`get_records` nur an den Positionen `$params`, `$limitfrom`, `$limitnum` (gebunden bzw. ganzzahlig, nie SQL-Text); `required_param()`/`optional_param()` Argument 2/3: Moodle 4.5 definiert `PARAM_*` als `\core\param::…->value`, das Psalm 6.4 nicht auswertet |
| `MixedAssignment` | 240 | nein | Policy (Datensätze aus `$DB`, Rückgaben von `required_param()`) |
| `MixedPropertyFetch` | 231 | nein | Policy (Eigenschaften von Datensätzen) |
| `MixedArrayAccess` | 164 | nein | Policy |
| `MixedMethodCall` | 100 | **ja, 15 Fundstellen** | **einzeln begründet** (Tabelle unten); die übrigen 85 sind `$PAGE`-Setter, `$OUTPUT->header()/footer()/render_from_template()`, Formularelemente |
| `MixedOperand` | 56 | nein | Policy |
| `MixedPropertyAssignment` | 45 | nein | Policy |
| `RedundantCastGivenDocblockType` | 31 | nein | Policy, als `info` konfiguriert (defensive Casts: Treiber liefern Zahlen als Strings) |
| `MixedArrayOffset` | 26 | nein | Policy |
| `MixedReturnTypeCoercion` | 26 | nein | Policy |
| `MixedReturnStatement` | 22 | nein | Policy |
| `RiskyTruthyFalsyComparison` | 14 | nein (geprüft) | Policy, als `info` konfiguriert. Alle 14 Stellen geprüft: jede Verzweigung ist fail-closed (`media_policy.php:84` lehnt eine URL mit Schema/Host `"0"` ab, `v1_decommissioner.php:161` behandelt Konfigurationswert `"0"` als „keine Freigabe"), keine trifft eine Berechtigungsentscheidung |
| `MixedArrayAssignment` | 14 | nein | Policy |
| `DocblockTypeContradiction` | 11 | nein (geprüft) | Policy, als `info` konfiguriert: defensive Prüfungen gegen zu enge Kern-Docblocks (`get_coursemodule_from_instance()` mit `IGNORE_MISSING`, `fopen()`, `lib.php:716` im `pluginfile`-Pfad) — Entfernen schwächte die Absicherung |
| `MissingClosureReturnType` | 10 | nein | Policy (Stil, #48) |
| `RedundantCast` | 7 | nein | Policy, als `info` konfiguriert |
| `MixedArgumentTypeCoercion` | 6 | nein | Policy |
| `MixedPropertyTypeCoercion` | 5 | nein | Policy |
| `RedundantConditionGivenDocblockType` | 3 | nein | Policy, als `info` konfiguriert |
| `RedundantCondition` | 2 | nein | Policy, als `info` konfiguriert |
| **Summe** | **1353** | 15 sicherheitsrelevant | 15 einzeln begründet, 0 offen |

**Ursache der sicherheitsrelevanten `MixedMethodCall`:** Psalm wendet die
`<globals>`-Typen nur auf `global $DB;` in Funktionen an, nicht im Dateiscope
der Einstiegsseiten, und es setzt eine Globale nach jedem Aufruf einer Funktion,
die selbst `global $DB;` deklariert (z. B. `get_course_and_cm_from_cmid()`,
`get_coursemodule_from_instance()`), auf `mixed` zurück (lokal nachgestellt mit
Minimalbeispielen). Ein Methodenaufruf auf `mixed` ist für die Taint-Analyse
keine Senke. Davon betroffen sind genau diese Senkenaufrufe:

| Fundstelle | Aufruf | Bewertung |
|---|---|---|
| `classes/local/domain/version_manager.php:1067` | `$DB->get_records('elang_cue', [...], 'sortorder ASC, id ASC')` | Sortierung Literal, Bedingung als Array (gebunden) |
| `version_manager.php:1074`, `:1086`, `:1096` | `$DB->get_records_select('elang_gap'/'elang_gapanswer'/'elang_gaphint', "cueid $cueinsql"…)` | Fragment aus `get_in_or_equal()` über Datensatz-IDs, Werte in `$params`, Sortierung Literal |
| `classes/privacy/provider.php:227`, `:266` | `$DB->get_records('elang_attempt'/'elang_version', [...])` | Bedingungen als Array, Sortierung/Felder Literal |
| `provider.php:440`, `:447` | `$DB->set_field_select(...,"elangid = ? AND usermodified $insql"…)` | Literal + `get_in_or_equal()`-Fragment, Werte gebunden |
| `edit.php:66`, `:88`; `view.php:82`, `:85`, `:87`; `report.php:226`, `:250` | `$OUTPUT->notification()`/`heading()` | Argument ausschließlich `get_string()` mit festem Schlüssel (in `view.php:87` mit `(int)`-Parameter) |

Kompensation: Die Semgrep-Regel `elang-moodle-dml-sql-injection` arbeitet
typunabhängig und prüft jeden dieser DML-Aufrufe (die Fragmente aus
`get_in_or_equal()` sind dort ausdrücklich Sanitizer); sie meldet 0 Treffer.
Ausgaben über Mustache prüft `elang-mustache-unescaped`. Die
`$OUTPUT`-Senken haben keine dynamische Eingabe. Eine Behebung im Code
(`global $DB;` erneut nach jedem solchen Kernaufruf bzw. Kapselung der
Einstiegsseiten in Funktionen) würde 9 Einstiegsdateien und zwei zentrale
Klassen ändern, die andere Stränge dieser Runde bearbeiten; sie ist als
Folgeaufgabe für #48 vorgemerkt. Bis dahin gilt: Jede **neue** Fundstelle
`MixedMethodCall` auf `$DB`/`$OUTPUT` mit einer Senkenmethode wird hier
nachgetragen und bewertet.

## Gate, Berichte und Fehlersemantik (AK7, AK8)

Job `SAST` in `gate-core.yml`, aufgerufen von `moodle-ci.yml` (Entwicklung) und
`moodle-release.yml` (main); er läuft im vollen Gate-Lauf (PHP 8.4,
`phpcompat: true`), im PHP-8.2-Aufruf wird er übersprungen. Rechte:
`contents: read` (Workflow und Job). Alle Actions per Commit-SHA,
`persist-credentials: false`, kein Cache, keine Secrets. Werkzeuge nur aus
Lock-Dateien, Composer-Plugins und -Skripte aus.

Jeder Schritt läuft über `.github/scripts/run-check.sh` (Exitstatus des
Werkzeugs, nicht von `tee`) und `tools/sast/run.sh`, das zusätzlich scheitert,
wenn

- das Werkzeug mit einem anderen Code als „sauber“/„Befunde“ endet (Absturz),
- der Bericht fehlt, leer oder nicht lesbar ist,
- der Bericht Werkzeugfehler enthält (Semgrep: Timeout einer Regel,
  nicht parsbare Datei – `--timeout-threshold 0`),
- ein Exitcode „Befunde“ ohne Befunde im Bericht vorliegt,
- ein einziger Befund der Stufe `error` vorliegt.

Berichte (Artefakt **`sast-reports`**, 30 Tage, `if-no-files-found: error`):
`phpstan.json`, `phpstan-53.json`, `psalm.json` + `psalm.sarif`,
`psalm-taint.json` + `psalm-taint.sarif`, `semgrep.json` + `semgrep.sarif`,
dazu `ci-logs/sast.log` mit der Prüfmatrix von `run-check.sh`.

**Release-Gate (DoD3, #51):** Der Job erscheint im Release-Lauf als
`Gate core – PHP 8.4 / SAST`; sein übersprungenes Gegenstück
`Gate core – PHP 8.2 / SAST` ist ausdrücklich ausgenommen. Zeilen für
`.github/release-gate-required.tsv`:

```
.github/workflows/moodle-release.yml	Gate core – PHP 8.4 / SAST
.github/workflows/moodle-release.yml	!Gate core – PHP 8.2 / SAST
```

`.github/scripts/test-release-gate-sast.sh` belegt, dass das Gate bei grünem
SAST-Job besteht und bei fehlendem, fehlgeschlagenem, übersprungenem,
abgebrochenem, neutralem, abgelaufenem, laufendem oder wartendem SAST-Job, bei
Rot im aktuellen Versuch und bei Grün nur im Pull-Request-Lauf ablehnt, und dass
die echte Liste beide Zeilen enthält.

## Abgleich mit #49–#51 (DoD4)

- **#49 Coverage/Mutation:** keine Überschneidung. SAST führt keinen Test aus
  und misst keine Abdeckung; es gibt keine zweite Testmatrix.
- **#50 Gate-Kern:** SAST ist ein weiterer Job desselben gemeinsamen Gate-Kerns
  mit derselben Fehlersemantik (`run-check.sh`, pipefail-Prüfung,
  actionlint). Die beiden Frontend-Typprüfungen (`npm run typecheck` im
  Plugin und in `tests/playwright`) laufen bereits im Job `lint-js` und werden
  nicht dupliziert. XMLDB: `moodle-plugin-ci validate` und `savepoints` in
  `lint-js`; echte Datenbank-Integrationstests (Install, Upgrade, PHPUnit auf
  PostgreSQL und MariaDB) laufen in den PHPUnit-/Behat-Matrizen von
  `moodle-ci.yml`/`moodle-release.yml`, nicht in SAST (AK6).
- **Release-Artefakt (DoD4, AK7):** `.github/scripts/check-release-zip.py`
  prüft das Installations-ZIP gegen eine eigene Liste (nicht gegen
  `.gitattributes`): kein `tools/` (SAST-Werkzeugkette mit `composer.json`/
  `.lock`, `vendor/`, Konfiguration, Stubs, Regeln, Regel-Fixtures), keine
  PHPStan-/Psalm-/Semgrep-/Mutationskonfiguration an anderer Stelle, kein
  `vendor/`/`node_modules/`, kein `tests/coverage/`, keine CI-/Lasttest-Werkzeuge;
  dafür jede getrackte Laufzeitdatei. `release-artefact.yml` ruft es am
  veröffentlichten Archiv auf; `test-release-zip.sh` (Gate-Kern, jeder Push)
  baut das Archiv wie der Release-Workflow und beweist mit 28 gepflanzten
  Gegenbeispielen (u. a. `tools/sast/vendor/autoload.php`, eine Regel-Fixture,
  `tests/coverage/gate.json`, eine `.gitattributes`-Regression, die `tools/`
  freigibt), dass jede Abweichung den Lauf scheitern lässt.
- **#51 Supply Chain:** SCA, SBOM, Secret-Scan und die Workflow-Sicherheitsprüfung
  (`check-workflow-security.py`) bleiben in `supply-chain.yml`. Die
  Semgrep-Workflowregeln prüfen dieselbe Konfiguration als Code
  (AK3 verlangt Workflow-Abdeckung); bei SHA-Pins überschneiden sie sich mit
  der Policy-Prüfung bewusst – zwei unabhängige Werkzeuge, ein Lauf je Push.
  Pflicht-Check-Identität siehe Release-Gate oben.

## Abgedeckte Schwachstellenklassen

SQL-Injection (CWE-89; Semgrep-DML-Regel und Psalm `TaintedSql`),
Cross-Site-Scripting (CWE-79; Mustache-, React-, DOM-Regeln, Psalm
`TaintedHtml`), gefährliche URL-Schemata und offene Weiterleitung (CWE-79/601;
URL-Regeln, Psalm `TaintedHeader` auf `redirect()`), Befehlsinjektion in
Workflows (CWE-78), ungepinnte bzw. fremde Actions und
`pull_request_target`-Checkout (CWE-829), überbreite Workflow-Rechte, sowie die
Typfehlerklassen, die zu Laufzeitfehlern oder falschen Sicherheitsentscheidungen
führen (Null-/False-Dereferenzen, falsche Argumenttypen, unerreichbare
Prüfungen; PHPStan 8, Psalm 2).

## Behobene Befunde (Remediation)

Grundlage: die ersten vollständigen Läufe nach Einrichtung der Konfiguration –
PHPStan 386 Befunde, Psalm 248 (Rohlogs in den Nachweisen des Strangs `sast`).
Behoben im Code, Verhalten erhalten, mit fokussierten PHPUnit-Läufen geprüft:

| Nr. | Datei | Befund | Behebung |
|---|---|---|---|
| F-1 | `classes/local/grading/answer_evaluator.php` (`jaro_similarity()`) | `preg_split('//u')` liefert bei ungültigem UTF-8 `false`; `count(false)` warf einen TypeError | `mb_str_split()`, liefert immer eine Liste |
| F-2 | `classes/local/domain/version_manager.php` (Inhalts-Hash), `classes/local/migration/v1_decommissioner.php` (Freigabe-Digest), `v1_manifest.php`, `v1_lifecycle.php` (Digest) | `hash('sha256', json_encode(…))`: bei nicht kodierbaren Daten `hash('')` – ein konstanter Digest für verschiedene Inhalte | `JSON_THROW_ON_ERROR`; für gültige Daten identischer Digest |
| F-3 | `backup/moodle2/backup_elang_activity_task.class.php` (`encode_content_links()`) | `preg_replace()` → `null` bei PCRE-Fehler, der Inhalt wäre leer gesichert worden | Inhalt bleibt unverändert |
| F-4 | `backup/moodle2/restore_elang_stepslib.php` | Aktivitätsmethoden auf `base_task|null` | typisierter Zugriff `activity_task()` |
| F-5 | `lib.php` (`mod_elang_pluginfile()`) | `get_file()` `stored_file|false`, Dateiname `null` bei leerem Pfad | `instanceof stored_file`, früher Abbruch |
| F-6 | `attempt_manager.php`, `version_manager.php`, `v1_lifecycle.php` | `get_lock()` `lock|bool` | `instanceof \core\lock\lock` |
| F-7 | `cli/decommission_v1.php` | `get_admin()->id` auf möglichem `false` | Abbruch mit Meldung (`cli_decommission_noadmin`) |
| F-8 | `classes/local/migration/v1_decommissioner.php` (`approval()`) | `is_object()` statt Datensatzprüfung | `instanceof stdClass` |
| F-9 | `report.php` | Filterformular auf möglichem `null` | Guard |
| F-10 | `mod_form.php` | `getElement()` liefert bei unbekanntem Namen `PEAR_Error` | `instanceof HTML_QuickForm_element` |
| F-11 | `settings.php` | Checkbox-Default `int`, `admin_externalpage` erwartet String-URL | `'1'`, `->out(false)` |
| F-12 | `v1_lifecycle.php`, `v1_manifest.php` (zeilenweise Digests) | eine nicht kodierbare Legacy-Zeile trägt nur das Trennzeichen bei | **Verhalten bewusst erhalten** (gespeicherte Freigabe-Digests bleiben gültig), explizit gemacht; als Hinweis an #36/#37 (Provenienz) weitergegeben |
| F-13 | `classes/local/import/subtitle_parser.php` | `foreach` über `false`, toter `??`-Zweig | explizit `?: []`, Zweig entfernt |
| F-14 | `privacy/provider.php`, `transcript_exporter.php`, `version_validator.php` | Schlüssel `int|string` an `int[]`-Parameter | `array_map('intval', …)` |
| F-15 | `version_manager.php` | `array_filter(…, 'strlen')` (int statt bool) | Closure |
| F-16 | `lib.php` (`elang_get_scale_item_count()`) | `grade_scale::fetch()` `object|false` | `instanceof grade_scale` |
| F-17 | `classes/local/grading/script_handler_manager.php` | `strtolower(strtok())` mit `false` | explizit |
| F-18 | `classes/output/*` | Alias-Namen `renderable`, `templatable`, `renderer_base` | aktuelle Namen `core\output\…` (seit 4.5) |
| F-19 | rund 55 Dateien | Docblocks: ~160 Arrays ohne Werttyp, `object` statt `stdClass`, Klammern in `@return`, Event-Mapping-Typen | präzise Typen |
| F-20 | `v1_manifest::differences()`, `v1_decommissioner::execute()`, `v1_migrator::migrate_cues()`, `::validate_link()`, `::migrate_learners()` | Parameter nativ `object`, gelesen und beschrieben als Datensatz (Eigenschaftszugriff auf `object`) | nativer Typ `\stdClass`; alle Aufrufer übergeben `stdClass` (`json_decode()`, `(object)`-Casts) |

Begleitänderung ohne Befund: `restore_elang_stepslib.php` verwendet
`mb_strlen($x, 'UTF-8')` statt `core_text::strlen()` (identische Implementierung),
damit die neue Typisierung die PHPMD-Kopplungsgrenze nicht überschreitet.

## Lokal ausführen

```sh
composer install --no-plugins --working-dir=tools/sast
python3 -m venv /tmp/semgrep && /tmp/semgrep/bin/pip install --require-hashes --no-deps -r tools/sast/requirements-semgrep.txt
export ELANG_MOODLE_DIR=/pfad/zu/moodle-v4.5.17 ELANG_MOODLE53_DIR=/pfad/zu/moodle-v5.3.2
export SEMGREP=/tmp/semgrep/bin/semgrep SAST_REPORT_DIR=/tmp/sast-reports
bash tools/sast/run.sh prepare phpstan phpstan53 psalm taint semgrep fixtures
```

Die Kern-Checkouts brauchen ein `vendor/` (`composer install` im Kern) und werden
nur gelesen; nie eine laufende Test-Site verwenden.

## Werkzeuge aktualisieren

Dependabot schlägt PHPStan, Psalm und Semgrep monatlich vor
(`.github/dependabot.yml`); bei Semgrep ist der PR nur das Signal, die ganze
hash-gepinnte Datei neu zu erzeugen, `pip check` im SAST-Job verlangt
zusammenpassende Pins.

Ein Upgrade ist eine eigene, geprüfte Änderung: Version in
`tools/sast/composer.json` bzw. `requirements-semgrep.txt` setzen,
`composer update --no-plugins` bzw. die Hashes neu erzeugen, alle Läufe und
`run.sh fixtures` ausführen, neue Befunde beheben oder einzeln bewerten. Bei
einem neuen Moodle-Kern Tag **und** Commit in `gate-core.yml` anpassen; meldet
`psalm-prepare.php` eine fehlende Annotationsstelle, die Senke am neuen Ort
annotieren, nicht entfernen.
