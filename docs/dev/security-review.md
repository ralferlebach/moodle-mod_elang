# Sicherheitsreview: Vertrauensgrenzen, Bedrohungsmodell, Kryptografie (#47)

Review aller Vertrauensgrenzen von mod_elang (AK4, DoD3), das gegen die
tatsächlichen Schnittstellen geprüfte Bedrohungsmodell (AK-BL2-1, DoD-BL2) und
die Inventur sicherheitsrelevanter Kryptografie (AK-PASS, DoD-PASS).
Stand: Version 2026120805, abgeglichen gegen den Integrationsstand `c6baea4`
(Freeze 0804) und die Entrypoint-Prüfung `tests/entry_point_matrix_test.php`;
der geprüfte Commit und Tree stehen in der Rücklieferung. Die Abschnitte 3a
(Senken), 4a (ausgeschlossene Bedrohungen) und 6 (Kryptografie) sind durch
`tests/security_review_contract_test.php` an den Code gebunden: eine neue
Senke einer ausgeschlossenen Art oder ein neues Krypto-Primitiv ohne Zeile hier
lässt den Test scheitern.

Bezugsdokumente, nicht dupliziert:

- Schnittstellen (#56, öffentliche Referenz): [external-interfaces.md](external-interfaces.md).
  Seine Webservice-Tabellen werden von
  `documentation_contract_test::test_the_interface_reference_matches_the_services`
  gegen `execute_parameters()`/`execute_returns()` jeder Funktion geprüft.
- Zugriffe je Einstiegspunkt: [authorization-matrix.md](authorization-matrix.md).
- Personenbezug, Löschung, Aufbewahrung: [privacy-matrix.md](privacy-matrix.md).
- Maschinelle Analyse (PHPStan, Psalm-Taint, Semgrep; #54): [sast.md](sast.md).
  Dieses Review ist die manuelle Seite; Befunde der Werkzeuge werden dort
  bewertet und hier nicht wiederholt.
- Schreibschutz der Seiten: [write-entry-points.md](write-entry-points.md);
  Inhaltsgrenzen: [content-limits.md](content-limits.md); Medien:
  [media-policy.md](media-policy.md); Einbettungen: [provider-embeds.md](provider-embeds.md);
  Lösungsfreigabe: [solution-policy.md](solution-policy.md); Nebenläufigkeit:
  [concurrency.md](concurrency.md).

## 1. Akteure

| Akteur | Vertrauen | Erreicht |
|---|---|---|
| Lernende (`student`) | authentifiziert, nicht vertrauenswürdig | 7 Lernenden-Webservices, `view.php`, `transcript.php`, Medien |
| Lehrkraft ohne Bearbeitung (`teacher`) | authentifiziert, sieht Personendaten | `report.php` (lesen, exportieren), Lösungsexport |
| Autor:in (`editingteacher`) | authentifiziert, Recht `RISK_XSS` laut `db/access.php` | 7 Autoren-Webservices, `edit.php`, `media.php`, Löschen im Bericht |
| Manager:in | wie Autor:in, zusätzlich Regex-Antworten | dto. + `useregex` |
| Administration | vollständig vertrauenswürdig | `admin_migrate_v1.php`, Einstellungen, CLI |
| Außenstehende, Gäste | nicht angemeldet bzw. ohne Kurszugang | nichts außer Kern-Anmeldeseiten |
| Videoanbieter (YouTube, Vimeo) | Dritte | erhält IP/Browserdaten nur nach Einwilligung (Einstellung `providerconsent`) |
| Cron | Systemprozess | zwei Ad-hoc-Aufgaben |

## 2. Datenflüsse

```
Browser (Player, AMD)  --AJAX+sesskey-->  lib/ajax/service.php --> external_api --> classes/external/* --> domain --> DB
Browser (Editor, React) --AJAX+sesskey--> dto. (Autorenfunktionen)
Moodle-App             --Token-------->  webservice/rest --> dto. (nur Lernendenfunktionen)
Browser                --GET/POST----->  view|index|transcript|report|edit|media|admin_migrate_v1.php --> domain --> DB
Browser                --GET---------->  pluginfile.php --> mod_elang_pluginfile --> file storage (media, poster)
Browser                --iframe------->  youtube-nocookie.com / player.vimeo.com  (nur nach Einwilligung)
Sicherung (.mbz)       --Restore------>  restore_elang_stepslib --> content_validator/media_policy --> DB, Dateien
V1-Altdaten (DB)       --Cron/CLI----->  v1_migrator --> DB (V2)
Bericht/Transkript     --Download----->  core\dataformat (CSV/XLSX/ODS/JSON/HTML/PDF), docx_writer, odt_writer, TCPDF
```

## 3. Vertrauensgrenzen

| # | Grenze | Eingang (nicht vertrauenswürdig) | Kontrolle | Senke | Test |
|---|---|---|---|---|---|
| TB1 | Lernende → Lernenden-API | `attemptid`, `gapid`, `cmid`, `responsetext`, `expectedtries`, `expectedlevel` | `validate_parameters` (`PARAM_INT`, `PARAM_RAW`), Kontext/Recht/Eigentum/Version/Zustand (`attempt_helper`), Antwortlänge (`maxlength`, Standardgrenze), Lernendensperre | DB über Platzhalter; Antworttext wird nur als Text ausgegeben | `security_contract_test::test_authorization_matrix` (Lernendenzeilen), `submit_response_test`, `attempt_lock_test` |
| TB2 | Autor:in → Autoren-API, `media.php` | Transkripte, Lösungen, Varianten, Hinweise, Schlüssel, Zeiten, `linkurl`, Regex, Medien-URL, Anbieterreferenz, Dateien, Untertiteldateien, Revisions-Token | Recht `manage` + Version der Aktivität + Entwurf + `expectedrevision` (≥ 0, sonst `invalidparameter`; Formular-Token `versionid`/`revision`/`publishedid` unter der Aktivitätssperre geprüft); `content_validator` (UTF-8, Längen, Offsets, Enums, Zählgrenzen), Regex nur mit `useregex`, `answer_evaluator::regex_problem` (Kompilieren, Backtracking-/Rekursionsbudget, Probeläufe), `media_policy::is_http_url` (nur http/https, keine Zugangsdaten, keine Steuerzeichen), `provider_registry::normalise_reference`, `subtitle_parser` (2 MiB, 4000 Cues, 5000 Zeichen/Zeile) | DB über Platzhalter; Dateien in den Versionsbereich nach Typprüfung | Matrix (Autorenzeilen), `revision_token_test`, `media_revision_nodraft_test`, `content_validator_test`, `grading_budget_test`, `media_policy_test`, `subtitle_parser_test`, `save_draft_version_security_test` |
| TB3 | Server → Browser (HTML) | gespeicherte Namen, Transkripte, Antworten, Medien-URLs, Aktivitätsname | Mustache mit `{{ }}` (escaped); die zwei `{{{ }}}` sind Kern-HTML (`moodleform::render()` in `media_page`, `action_menu` in `report_overview`); `format_string()`/`s()` in PHP-HTML; Player setzt nur `textContent`/`createTextNode`, Links nur `http(s)` mit `rel="noopener noreferrer"`; React ohne `dangerouslySetInnerHTML` | DOM | `export_disclosure_test::test_rendered_report_escapes_learner_input`, Playwright |
| TB4 | Server → Browser (JSON) | Versionsinhalt | Lernende erhalten nur das maskierte Transkript (`transcript_masker`), keine Lösungen/Varianten; Rückgaben durch `clean_returnvalue` (Dispatcher) | Player | Matrix (positive Lernendenzeilen ohne Lösung), `get_attempt_cues_test`, `transcript_masker_test` |
| TB5 | Dateiauslieferung | Pfad aus der URL (`versionid`, Dateiname) | Modulkontext, `require_login` mit `$cm`, `view`, Version gehört zur Aktivität und ist für diese Person zugänglich, nur Bereiche `media`/`poster`, `media_policy::is_servable` (Inhalt passt zum erlaubten Typ), `nosniff` | HTTP-Antwort | `authorization_matrix_test::test_served_files`, `test_unknown_areas_and_unservable_files_are_refused`, `lib_test` |
| TB6 | Drittanbieter-Einbettung | Anbieterreferenz | serverseitig normalisiert; clientseitig `encodeURIComponent` in festen Basis-URLs (`youtube-nocookie.com`, `player.vimeo.com`); Einbettung erst nach Einwilligung | iframe | `provider_registry_test`, Playwright `consent.spec.ts` |
| TB7 | SQL | alle obigen Werte | ausschließlich Moodle-DML mit Platzhaltern; dynamische Teile nur aus Konstanten (Tabellennamen), `get_in_or_equal`, Sortierschlüssel-Whitelist (`attempt_report::SORT_COLUMNS`), `report_filters::clean()` | DB | [sast.md](sast.md) (SQL-Regeln, #54), `attempt_report_test` (unbekannte Filter/Sortierung) |
| TB8 | Exporte | Transkript, Namen, Zähler | Arbeitsblatt maskiert; DOCX/ODT XML-escaped; PDF über `s()` in `writeHTML`; Bericht nur über `core\dataformat`, dessen CSV/Excel/ODS-Writer Formeln (`= + - @`) mit `'` neutralisieren; für die HTML-fähigen Writer (HTML, PDF), die Zellen unverändert ausgeben, escaped `attempt_report::export_formatter()` jeden Text; Gruppen-Scope wie Übersicht | Datei | `export_disclosure_test` (echte Bytes, Formel-/Script-/Maskierungsfixtures) |
| TB9 | Wiederherstellung | Inhalt einer fremden `.mbz` | jede Version gegen `content_validator`/`media_policy`; Versuche nur an gemappte Versionen derselben Aktivität; unbekannte Personen nicht übernommen | DB, Dateien | `restore_integrity_test`, `restore_test` |
| TB10 | V1-Altdaten | JSON in `elang_cues`/`elang_users` | `v1_cue_parser`, ungültige Links verworfen, Lebenszyklussperre, Digest-gebundene Freigabe | DB | `v1_*_test` (#36/#37) |
| TB11 | Administration, CLI | Aktionen, Digest | `moodle/site:config`, POST + `sesskey`; CLI nur Shell | DB, Konfiguration | Behat `write_entry_points.feature`, `authorization_matrix_test::test_the_migration_page_is_site_administration` |
| TB13 | Web → übrige Dateien eines Git-Checkouts | direkter Aufruf jeder PHP-Datei unter dem Webroot, auch `tools/`, `tests/`, `cli/` | nur die sieben Seiten laden Moodle; jede andere PHP-Datei beginnt mit `MOODLE_INTERNAL`- oder SAPI-Sperre oder deklariert nur; unsichere Analyse-Beispiele liegen als `.txt` vor (Abschnitt 3b) | keine Ausgabe, kein `config.php` | `tools/web_exposure.php` mit `.github/scripts/test-web-exposure.sh`, Playwright `web-exposure.spec.ts` |
| TB12 | Cron | Warteschlangendaten | nur IDs; gelöschte Aktivität/Person → keine Wirkung | Noten, Abschluss | `reconcile_learner_task_test`, `attempt_interleaving_test` |

## 3a. Senken → Schutz → Test/Regel (AK4, DoD3)

Jede Senkenart, die der Produktionscode enthält, mit der Schutzmaßnahme
(Kern-API bevorzugt) und dem Test bzw. der SAST-Regel, die die Maßnahme
festhält. SAST-Regeln: [sast.md](sast.md) (Semgrep-Regel-IDs, Psalm-Taint mit
Moodle-Quellen/-Senken aus `tools/sast/psalm-prepare.php`); jede Regel hat
positive und negative Fixtures unter `tools/sast/fixtures/` (PHP-Beispiele
liegen dort als `.txt`, Abschnitt 3b).

| Senke | Fundstellen (Code) | Schutz | Test | SAST-Regel |
|---|---|---|---|---|
| HTML-Ausgabe PHP (`echo`, `html_writer::*`, `$OUTPUT->*`) | Seitenskripte, `classes/output/*`, `v1_review_view` | `format_string()`/`s()`, Kern-Renderer; keine Rohausgabe von Eingaben | `page_access_matrix_test::test_page` (Server-HTML ohne Lösung/fremde Antwort), `export_disclosure_test::test_rendered_report_escapes_learner_input` | Psalm-Taint `html` (Senken `html_writer::tag/div/span/link`, `core_renderer::*`), `TaintedHtml`; Semgrep `elang-javascript-url-literal` |
| Mustache | `templates/*.mustache`; die einzigen `{{{ }}}`: `media_page.mustache` (`formhtml` = `moodleform::render()`), `report_overview.mustache` (`actions` = Kern-`action_menu`) | `{{ }}` escaped; dreifache Klammern nur für Kern-HTML | `export_disclosure_test::test_rendered_report_escapes_learner_input`, `tests/output/*` | Semgrep `elang-mustache-unescaped` (erlaubt genau diese zwei) |
| DOM (Player, AMD) | `amd/src/player.js` (`textContent`, `createTextNode`, `iframe.src`, `link.href`, `source.src`) | keine HTML-Senken; Links nur `http(s)` mit `rel="noopener noreferrer"`; Anbieter-URL aus fester Basis + `encodeURIComponent` | Jest `js/tests/amd/player-lifecycle.test.ts` (Markup im Transkript bleibt Text), `player-gaps.test.ts` (Links), Playwright `consent.spec.ts` | Semgrep `elang-dom-html-sink`, `elang-dom-url-sink` |
| React (Editor) | `js/src/components/*` | JSX-Escaping, kein `dangerouslySetInnerHTML` | Jest `js/tests/*` | Semgrep `elang-react-dangerously-set-inner-html` |
| URL/Weiterleitung | `redirect()` in `edit.php`, `report.php`, `admin_migrate_v1.php`, `media.php` | Ziel stets `moodle_url` einer eigenen Seite bzw. `$PAGE->url`; kein Ziel aus Parametern | `page_access_matrix_test` (abgewiesene Zeilen ohne Weiterleitung nach außen), Behat `write_entry_points.feature` | Psalm-Taint `header` (Senke `redirect`) |
| Gespeicherte URLs (Medium, `linkurl`) | `media_policy::is_http_url`, `content_validator` | nur `http`/`https`, keine Zugangsdaten, keine Steuerzeichen; Ausgabe `PARAM_URL`-bereinigt | `media_policy_test`, `media_policy_inputs_test`, `get_attempt_cues_test::test_unsafe_link_urls_are_dropped` | Semgrep `elang-javascript-url-literal` |
| Dateiauslieferung | `lib.php` `mod_elang_pluginfile` → `send_stored_file` | Kontext, Login, Recht, Versionszugriff, Bereichsliste, `media_policy::is_servable`, `nosniff` | `authorization_matrix_test::test_served_files`, `test_unknown_areas_and_unservable_files_are_refused` | – (Kern-API) |
| Downloads | `transcript.php` (`send_file`, `pdf::Output`), `report.php` (`\core\dataformat::download_data`) | Recht + Aktivitätsregel vor dem Bau; Dateiname `clean_filename(format_string())`; DOCX/ODT XML-escaped, PDF `s()`; Bericht über Kern-Writer + `export_formatter()` | `page_access_matrix_test` (Formatzeilen abgewiesen), `export_disclosure_test` (Bytes), `export_formula_test` (Formeln) | – |
| SQL | Moodle-DML in `classes/**` | Platzhalter; Bezeichner nur aus Konstanten, `get_in_or_equal`, Sortier-Whitelist `attempt_report::SORT_COLUMNS`, `report_filters::clean()` | `attempt_report_test::test_unknown_sort_key_falls_back_to_the_default_order`, `test_unknown_filter_values_are_discarded` | Semgrep `elang-moodle-dml-sql-injection`, Psalm-Taint `sql` (alle `moodle_database::*_sql/_select`) |
| Regulärer Ausdruck von Autor:innen | `answer_evaluator` (`@preg_match` mit Budget) | nur mit `useregex`; Kompilierprüfung, Backtracking-/Rekursionsgrenzen, Probeläufe | `regex_budget_test`, `regex_matching_test`, Matrixzeile `save_draft_cues editor regexdraft refused` | – |
| Temporäre Dateien | `docx_writer`, `odt_writer` | `make_request_directory()` (Kern, je Anfrage), fester Dateiname | `docx_writer_test`, `odt_writer_test` | – |
| Workflows (CI) | `.github/workflows/*` | gepinnte Actions, minimale Rechte, keine Ausdrücke in `run` | `.github/scripts/check-workflow-security.py` | Semgrep `elang-gha-*` (4 Regeln) |

## 3b. Dateien außerhalb der Seiten (#60)

`export-ignore` schützt das Release-ZIP, nicht einen Git-Checkout unter dem
Webroot. Der Prüfumfang ist deshalb der ganze Checkout. `tools/web_exposure.php`
ordnet jede PHP-Datei ein und ruft sie zusätzlich über einen eigenen Webserver
auf 127.0.0.1 auf (GET, POST, Optionen in der Query; Attrappe statt
`config.php`, kein Moodle, keine Datenbank):

| Art | Regel | Erwartung über HTTP |
|---|---|---|
| Seite | die sieben Dateien in `ELANG_EXPOSURE_PAGES` | erreicht `config.php` (Positivkontrolle) |
| Kommandozeile | erste Anweisung ist die Sperre `PHP_SAPI !== 'cli'` → 404, `exit` | 404, leer, `config.php` nicht geladen; auf der Kommandozeile erreicht das Skript `config.php` |
| intern | erste Anweisung ist `defined('MOODLE_INTERNAL') \|\| die()` | leer |
| deklarativ | nur Klassen, Funktionen, Konstanten | leer |
| vorgeschaltet | drei Dateien der CI-Coverage-Messung (`auto_prepend_file`), ohne ihre Umgebungsvariablen wirkungslos | leer |

Alles andere ist ein Befund, ebenso weitere Endungen, die Webserver als PHP
ausführen können (`.phtml`, `.phar`, `x.php.txt`), und jede geänderte Datei.
`.github/scripts/test-web-exposure.sh` prüft damit Checkout **und** Release-ZIP
und muss elf eingepflanzte Defekte und vier untaugliche Aufbauten ablehnen; der
Lauf ist Teil von „Static gates – PHP 8.4“. `web-exposure.spec.ts` ruft
dieselben Skripte auf echten Moodle-Installationen (4.5 und 5.3) auf.

Die Kommandozeilenskripte waren schon vorher durch den Kern geschützt
(`CLI_SCRIPT` mit `REMOTE_ADDR` bricht in `lib/setup.php` ab, auch bei
`ABORT_AFTER_CONFIG`); die eigene Sperre wirkt jetzt, bevor `config.php`
geladen wird.

Nicht abgedeckt sind Verzeichnisse, die Entwickelnde selbst in einem Checkout
anlegen (`node_modules/`, `tools/*/vendor/`): Analysewerkzeuge nicht in einer
erreichbaren Site installieren.

## 4. Bedrohungsmodell (STRIDE je Grenze)

| Bedrohung | Grenze | Maßnahme | Restrisiko |
|---|---|---|---|
| **S**poofing: fremden Versuch als eigenen ausgeben | TB1 | Eigentumsprüfung zusätzlich zum Recht | keins bekannt |
| **S**poofing: Anfrage aus fremder Seite (CSRF) | TB1–TB2, TB11 | AJAX mit `sesskey` (Kern), Seiten POST + `sesskey`, keine Schlüssel in Links | keins bekannt |
| **T**ampering: Lösung/Varianten über Regex aufweichen | TB2 | `useregex` je Variante, serverseitig | Manager:innen sind vertrauenswürdig |
| **T**ampering: verlorene Änderung zwischen Tabs (last write wins) | TB2 | `expectedrevision` auf allen Schreibwegen des Entwurfs (#43); negative Token an der externen Grenze → `invalidparameter` (`revision_token_test`, je WS); `media.php` bindet das Formular an `versionid`/`revision`/`publishedid`, auch ohne Entwurf (`media_form::submitted_token()`, `media_revision_nodraft_test`, `media_form_test`) | – |
| **T**ampering: manipulierte Sicherung | TB9 | Validierung beim Restore, Verwerfen ungültiger Versionen | – |
| **R**epudiation: Freigaben ohne Spur | TB11 | Ereignisse `v1_migration_approved`, `v1_decommission_approved` mit Digest | Log-Aufbewahrung nach Site-Einstellung |
| **I**nformation disclosure: Lösung an Lernende | TB4, TB8 | Maskierung, Lösungsfreigabe nur über `elang_can_export_solution`, nur veröffentlichte Version | – |
| **I**nformation disclosure: fremde Gruppen im Bericht/Export | TB3, TB8 | ein gemeinsamer Scope für Liste, Zählung, Filter, Detail, Löschen, Export | – |
| **I**nformation disclosure: Entwurfsmedien über geratene URL | TB5 | Versionsregel im einzigen Datei-Callback | – |
| **I**nformation disclosure: Formel-Injection in Tabellenexport | TB8 | Kern-Escaping, durch Bytes-Test festgehalten | JSON/HTML werden nicht als Tabellen interpretiert |
| **E**levation of privilege: Script im HTML-/PDF-Export | TB8 | `attempt_report::export_formatter()` | – |
| **I**nformation disclosure: IP an Videoanbieter | TB6 | Einwilligung, `youtube-nocookie` | nach Einwilligung gewollt |
| **D**enial of service: teure Regex, große Inhalte, große Importe | TB2 | Budget-/Längen-/Zählgrenzen | Autor:innen sind authentifiziert |
| **D**enial of service: Sperrenstau | TB1 | eine Sperre je Person und Aktivität mit Timeout | [concurrency.md](concurrency.md) |
| **E**levation of privilege: Autorenfunktionen als Lernende | TB2 | `manage` in jedem Autorenaufruf | – |
| **E**levation of privilege: HTML/SVG/Script als Medium ausgeliefert | TB5 | Typprüfung beim Speichern und beim Ausliefern, `nosniff` | – |
| **E**levation of privilege: stored XSS über Namen/Antworten/Transkripte | TB3 | Escaping in Mustache/PHP/DOM; `RISK_XSS` an `manage`/`addinstance`/`useregex` | Aktivitätsbeschreibung (`intro`) gibt der Moodle-Kern im Aktivitätskopf aus |

## 4a. Ausgeschlossene Bedrohungen mit Codebegründung (DoD3)

Nicht einschlägig, weil der Produktionscode (`*.php` im Wurzelverzeichnis,
`classes/`, `db/`, `backup/`, `cli/`) die nötige Senke nicht enthält. Das prüft
`security_review_contract_test::test_excluded_sinks_are_absent` bei jedem Lauf;
taucht eine solche Senke auf, ist die Bedrohung neu zu bewerten.

| Bedrohung | Warum ausgeschlossen | geprüftes Muster |
|---|---|---|
| Kommandoinjektion | kein Prozessstart | `exec`, `shell_exec`, `system`, `passthru`, `proc_open`, `popen`, Backtick-Operator |
| Unsichere Deserialisierung | keine Deserialisierung; JSON nur mit `json_decode` | `unserialize(` |
| Code-Injektion | kein `eval`, keine dynamischen Includes | `eval(`, `create_function(`, `include`/`require` mit Variable |
| XXE / XML-Parser | das Plugin erzeugt XML (DOCX/ODT) nur; Wiederherstellung parst der Kern | `simplexml_`, `DOMDocument`, `XMLReader`, `xml_parser_create` |
| SSRF | keine ausgehenden Server-Anfragen; Videoanbieter lädt der Browser nach Einwilligung | `curl`, `download_file_content(`, `fsockopen(`, `file_get_contents('http` |
| Pfadmanipulation | Dateien nur über die Kern-Dateiablage bzw. `make_request_directory()` mit festem Namen | `fopen(`, `file_put_contents(`, `unlink(` außerhalb der zwei Writer |
| Offene Weiterleitung | `redirect()` nur auf eigene `moodle_url` (Abschnitt 3a) | Ziel aus `optional_param`/`required_param` |
| Timing-Angriff auf Digests | Vergleich mit `hash_equals` | `==`/`===` auf Digest-Werte (Review) |

## 5. Ergebnis dieser Prüfung

| Befund | Bewertung | Behebung |
|---|---|---|
| V1-Tabelle `elang_users` (Lernenden-ID und letzte Eingabe) wurde von der Privacy-API nicht erfasst, solange sie auf einem aktualisierten System existiert | Datenschutzlücke bis zur Stilllegung | Provider erfasst, exportiert und löscht sie (unter der V1-Sperre); `elang_check` (ohne Personenkennung) wird mit der Aktivität gelöscht |
| Freigabe zur V1-Stilllegung speichert eine Administrations-ID in der Website-Konfiguration | Prüfhinweis, kein Verstoß | im Systemkontext erfasst, exportiert, auf `0` anonymisierbar ohne Entwertung; Aufbewahrung nur bis zur Ausführung ([privacy-matrix.md](privacy-matrix.md)) |
| Wiederholungsaufgabe hätte für eine inzwischen gelöschte Person eine Note neu angelegt | Aufbewahrung | Aufgabe prüft, ob die Person noch existiert |
| Löschen aller Personendaten einer Aktivität ließ abgeleitete Noten stehen (Kern löscht nur im Kurskontext) | Konsistenz | Noten des Bewertungsaspekts werden zurückgesetzt (wie `mod_workshop`) |
| Berichtsexport als HTML/PDF gab den Namen einer lernenden Person unescaped aus (Kern-Writer mit `supports_html()` erwarten sicheres HTML; ein Name mit Markup kann aus einer externen Nutzerquelle stammen) | Stored XSS in der heruntergeladenen Datei (gefunden durch `export_disclosure_test`, HTML-Zeile) | `attempt_report::export_formatter()` escaped für HTML-fähige Formate, `report.php` übergibt ihn; Bytes-Test und Verdrahtungstest |
| PHP-Beispiele der SAST-Regeltests waren in einem Git-Checkout unter dem Webroot ausführbar; dieses Review hatte nur den Produktionscode betrachtet (#60, Audit 23.12.2026) | nur Checkouts des Entwicklungsstands; in keinem Release enthalten | Beispiele als `.txt`, Prüfumfang auf den ganzen Checkout erweitert (Abschnitt 3b) |
| XSS (übrige Senken), SQL-Injection, offene Weiterleitung, Pfadmanipulation, Formel-Injection | in dieser Prüfung kein Befund | durch die genannten Tests festgehalten; Werkzeugbefunde in [sast.md](sast.md) |

## 6. Kryptografie (AK-PASS)

mod_elang implementiert **keine eigene Kryptografie**: keine Verschlüsselung,
keine Signatur, keine eigenen Schlüssel, Token, Nonces oder Passwörter. Es
nutzt die Hash-Funktion der PHP-Standardbibliothek zur Integritätsbindung und
delegiert Sitzung, CSRF-Schutz, Token, Passwörter und Transport an Moodle bzw.
den Webserver. `security_review_contract_test::test_every_crypto_use_is_inventoried`
sucht in allen Produktionsquellen (PHP, `amd/src`, `js/src`) nach
Krypto-Primitiven und Zufallsquellen und verlangt für jede Fundstelle eine Zeile
unten (Datei in der Spalte Code), und umgekehrt (keine veraltete Zeile).

### 6.1 Im Plugin-Code

| Zweck | Algorithmus / Primitiv | Code (Datei, Symbol) | Schlüssel, Nonce, Zufall | Einordnung |
|---|---|---|---|---|
| Inhaltsdigest einer Version (Änderungserkennung, Cache) | SHA-256, `hash('sha256', json_encode(…, JSON_THROW_ON_ERROR))` | `classes/local/domain/version_manager.php` `compute_content_hash()` | keine | Integrität, kein Geheimnis |
| V1-Verifikationsdigest (Freigabe bindet den geprüften Zustand, #36) | SHA-256 | `classes/local/migration/v1_lifecycle.php` `digest()` | keine | Integrität |
| Manifest der V1-Stilllegung (#37) | SHA-256 | `classes/local/migration/v1_manifest.php` `activities_digest()` (Format 2: inkl. Migrationsversion), `structure_digest()`; `classes/local/migration/v1_decommissioner.php` `approve()` | keine | Integrität; Kodierung fail closed (`JSON_THROW_ON_ERROR` → `error_v1digestencoding`) |
| Vergleich Freigabe ↔ aktueller Digest | `hash_equals` (zeitkonstant) | `classes/local/migration/v1_signoff.php` `approve()`, `reviewed_findings()`; `classes/local/migration/v1_decommission_blockers.php` `stale_signoff_ids()`; `classes/local/migration/v1_manifest.php` `differences()`; `classes/local/migration/v1_decommission_journal.php` `names_next_step()` (offener Intent ↔ Freigabe) | keine | Integrität |
| CSRF-Schutz Seiten | Moodle `sesskey` (Kern erzeugt ihn mit `random_string()` aus `random_bytes`) | `lib.php` `elang_require_post()` → `require_sesskey()`; `classes/local/migration/v1_review_view.php` (verstecktes Feld `sesskey()`) | Kern | Kern |
| Schlüssel neuer Cues/Lücken im Editor | `Math.random()` + Zeit | `js/src/keys.ts` `newKey()` | **nicht-kryptografisch** | nur eindeutige Bezeichner innerhalb eines Entwurfs; serverseitig `PARAM_ALPHANUMEXT`-geprüft, kein Geheimnis, kein Zugriffsschutz |

### 6.2 Delegiert (Moodle-Kern, Betrieb, Release)

| Zweck | Verfahren | Zuständig | Beleg |
|---|---|---|---|
| CSRF-Schutz AJAX | `sesskey` | Kern `lib/ajax/service.php`; alle 14 Funktionen `ajax => true` | `write_entry_points_test::test_every_service_is_classified` |
| Sitzungen, Cookies | Moodle-Sitzungsverwaltung (`random_bytes`) | Kern | – (kein Plugin-Code) |
| Web-Service-Token (Moodle-App) | Kern-Token (`random_string`/`random_bytes`) | Kern `webservice/` | Dienst `MOODLE_OFFICIAL_MOBILE_SERVICE` in `db/services.php` |
| Passwörter | Moodle-Authentifizierung (`password_hash`, bcrypt bzw. Kern-Standard) | Kern | das Plugin speichert keine Passwörter |
| Transport | TLS (Forward Secrecy nach Webserver-Konfiguration) | Webserver/Betrieb | kein eigenes Netzwerkprotokoll |
| Datei-Inhaltskennung | SHA-1 des Dateispeichers (`stored_file::get_contenthash`) | Kern; Deduplizierung, kein Sicherheitsmerkmal | gelesen in `version_manager::hash_area_files()` |
| Release-Signatur | Sigstore keyless (`cosign sign-blob`, Fulcio-Zertifikat, ECDSA P-256, Rekor-Eintrag) + GitHub-Attestierungen (Build-Provenienz, SBOM) | `.github/workflows/release-artefact.yml` (Job „Sign, attest and publish the release“) | Verifikation im selben Job (`cosign verify-blob`), #51 |
| Prüfsummen der Release-Artefakte | SHA-256 (`sha256sum`) | `.github/workflows/release-artefact.yml` | #51 |

### 6.3 Nicht-kryptografische Kennungen (getrennt)

Moodle-Datensatz-IDs, `cuekey`/`gapkey` (6.1, letzte Zeile), Versionsnummern
und `revision` sind **Bezeichner, keine Geheimnisse**: Zugriff entscheidet
allein die Autorisierung (Abschnitt 3, [authorization-matrix.md](authorization-matrix.md)),
nie das Erraten einer ID. Die Versionsdigests sind keine Geheimnisse und
schützen nicht gegen eine Person mit Schreibzugriff auf die Datenbank; sie
binden eine Freigabe an genau den geprüften Inhalt, sodass eine spätere
Änderung die Freigabe entwertet. Kein MD5, SHA-1, DES, RC4 o. ä. für einen
Sicherheitszweck. Die gepinnte Werkzeugkette, Lockfiles und Release-Signaturen
sind #51.
