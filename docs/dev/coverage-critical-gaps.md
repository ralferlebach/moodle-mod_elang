# Coverage-Lücken in kritischen Bereichen: Zuordnung je Lücke (#49 AK2)

Diese Seite ordnet jeden nicht genommenen Zweig und jede nicht ausgeführte
Zeile der letzten kanonischen Messung in den kritischen Bereichen
(Sicherheit, Autorisierung, Restore, Migration, Bewertung,
Fehlerentscheidungen) einzeln zu. Grundlage ist die Lückenliste der
kanonischen Messung über alle Scopes (Produktionscode `a764591`,
`gaps_all_scopes.txt` und `outcomes.json` der Lieferung 2026120805; 105 nicht
genommene Zweig-Ausgänge, 40 Dateien).

**Abgleich am Freeze 2026121701 (Messgrenze offen benannt).** Lokal neu
gemessen ist nur der Scope `php` (PHPUnit mit pcov und Zweig-Instrumentierung,
Moodle 4.5/PostgreSQL 16, Nachweise 2026121701 `meas/`); die Scopes
`php_entry` (Behat, Playwright), `amd` und `ts` misst erst der reguläre
CI-Lauf auf dem Freeze-SHA, ebenso die Zusammenführung über alle Scopes. Seit
`a764591` hat sich im Produktionscode nur `classes/local/migration/`
(2026121700: Restfälle; 2026121701: Format-1-Überführung entfernt),
`db/upgrade.php`/`db/upgradelib.php` und
`backup/moodle2/restore_elang_stepslib.php` geändert. Gegenüber der alten
Liste neu im Scope `php`: `v1_manifest.php:111` (`catch` in
`structure_back()`, Code 2026121700) → neuer Test unten;
`restored_attempts.php:134` (`&&` kurzgeschlossen) → Test erweitert;
`report_filters.php:56` (Zeile; Berichtsfilter „Versuch“, in der alten
Messung über die Browser-Suiten genommen) → nicht kritisch, siehe unten. Die
übrigen Einträge entsprechen den Zeilen unten (Zeilennummern des Freeze).

Es gibt keine pauschale Ausnahme. `tests/coverage/branch_exclusions.json`
ist unverändert (`outcomes` leer): Auch die unten als unerreichbar begründeten
Ausgänge zählen weiter im Nenner.

**Zuordnung**

- **a**: Ein vorhandener, benannter Test erreicht den Zweig. Die Messung zählt
  ihn nur deshalb nicht, weil er in einer anderen Umgebung läuft (Grund
  angegeben).
- **b**: Der Zweig ist technisch unerreichbar. Die Begründung steht einzeln
  und ist gegen den Quellcode geprüft. Wo eine Annahme über Moodle-Core
  einging, wurde sie mit einem Probelauf geprüft (angegeben).
- **c**: Gezielte Entscheidung. Entweder gibt es einen **neuen Test** dieser
  Runde (Name angegeben, grün auf MariaDB 10.11 und PostgreSQL 16, Moodle
  4.5), oder es ist eine begründete **Lücke ohne Test**.

## Gefundener Mangel

Die Zuordnung der Restore-Lücken hat einen echten Fehler gezeigt (behoben,
`06cfc55`). Einer Sicherung fehlte bei Cue, Lücke, Antwort oder Lernantwort das
Pflichtfeld `transcript`, `solution`, `answer` bzw. `responsetext`. Die Prüfung
ließ den Datensatz dann als leeren Text durch (`?? ''`). Das Einfügen brach
anschließend den gesamten Kurs-Restore mit einem Datenbankfehler ab: Die
Spalten sind `NOT NULL` ohne Default (Probelauf MariaDB: `Field 'answer'
doesn't have a default value`). Fail closed war das nicht.

Jetzt prüft `is_required_text()` das Vorhandensein des Felds. Fehlt es bei
Inhalt, wird die Version abgewiesen (`restore_reason_structure`), wie bei den
übrigen Pflichtfeldern. Fehlt es bei einer Lernantwort, wird diese
ausgelassen und gezählt. Ein Hinweis ohne Text bleibt Inhalt, weil `hinttext`
nullable ist; das sichert ein Testfall ab. Eine Sicherheitslücke liegt nicht
vor: Es wird nichts falsch zugeordnet, aber die ganze Wiederherstellung
scheiterte statt nur der Datensatz.

## Restore (`backup/moodle2/restore_elang_stepslib.php`)

| Datei:Zeile | Ausdruck / Ausgang | Zuordnung | Beleg |
|---|---|---|---|
| :235, :293, :327 | `$data->transcript/solution/answer ?? ''` (Rückfall) im Budget | c Cleanup | Der Rückfall ist entfallen: Das Feld ist nach der Pflichtprüfung gesetzt. |
| :257, :282, :321 | Pflichttext fehlt (Rückfall `?? null`) | c neuer Test | `restore_malformed_test::test_a_record_without_required_field_rejects_its_version` (`cue without transcript`, `gap without solution`, `answer without text`) |
| :272, :275 (`!$versionid`) | Lücke ohne Version ihres Cue | b | Ein abgewiesener oder übersprungener Cue gibt `SKIP_ALL_CHILDREN` zurück, also verarbeitet Moodle seine Lücken nicht. `cueversion[]` wird mit derselben Einfügung gesetzt wie die Elternzuordnung. Der Ausgang `invalidversions` (rechter Operand) ist genommen. |
| :293 if wahr | Versionsbudget an einer Lücke überschritten | c neuer Test | `restore_integrity_test::test_invalid_content_is_refused` (`gap text beyond the version budget`) |
| :313/:316, :345/:348 | Antwort bzw. Hinweis ohne Version ihrer Lücke | b | Wie :272: Eine Lücke ohne Einfügung liefert `SKIP_ALL_CHILDREN`, `gapversion[]` wird mit der Zuordnung gesetzt. |
| :354, :363 (Rückfall) | Hinweis ohne Text | c neuer Test | `restore_malformed_test::test_informative_fields_are_repaired` (Hinweis ohne `hinttext` → Version veröffentlicht, Text leer) |
| :363 if wahr | Versionsbudget an einem Hinweis überschritten | c neuer Test | `restore_integrity_test::test_invalid_content_is_refused` (`hint text beyond the version budget`) |
| :401 (Rückfall, `\|\|` kurzgeschlossen) | Versuchszähler fehlt | c neuer Test | `restore_malformed_test::test_learner_records_without_required_fields_are_left_out` (`attemptnumber` entfernt) |
| :406 `\|\|` kurzgeschlossen | unbekannter Versuchszustand | c neuer Test | ebenda (`state` = `secret`) |
| :439 if wahr / `\|\|` | Antwort ohne eingefügten Versuch | b | Ein ausgelassener Versuch liefert `SKIP_ALL_CHILDREN`. Die Zuordnung `elang_attempt` entsteht nur zusammen mit `attemptversion[]`. |
| :442 `\|\|` kurzgeschlossen | Antwort auf unbekannte Lücke (`!$gapid`) | c neuer Test | `restore_integrity_test::test_unmappable_learner_records_are_left_out` (`response to an unknown gap`) |
| :442 `?? 0` | Lücke zugeordnet, aber ohne Version | b | `elang_gap`-Zuordnung und `gapversion[]` entstehen in derselben Anweisungsfolge (:297–:299). |
| :451, :452 (Rückfälle) | Antwort ohne `responsetext` bzw. `accepted` | c neuer Test | `restore_malformed_test::test_learner_records_without_required_fields_are_left_out` (`responsetext`, `accepted`) |
| :546–:550 (Zeilen) | zweiter Entwurf wird verworfen | c neuer Test | `restore_malformed_test::test_an_extra_draft_is_discarded` |
| :697 `is_scalar` falsch | nicht skalarer Text im Budget | b | Jeder belastete Wert hat vorher `is_text()`/`is_int_value()` bestanden oder ist ein `?? ''`-Rückfall. |
| :701 if wahr | mehr als `MAX_CUES` Cues | c neuer Test | `restore_integrity_test::test_invalid_content_is_refused` (`more cues than a version may have`, 4001 Cues) |
| :720 `??` linker Wert | Version zweimal abgewiesen | b | Jeder Aufruf von `reject_version()` (:230/233/288/291/323/356/360/706) steht hinter einer `isset($this->invalidversions[...])`-Prüfung derselben Version. Der erste Grund bleibt absichtlich. |
| :755 `is_int` wahr | Integer statt String | b | Werte aus dem Sicherungs-XML sind Strings. Ein verschachteltes Element ergibt `null`, kein Array und keinen Integer (Probelauf mit Kindelement in `cuekey`, Wert `NULL`, Version abgewiesen). |
| :782 if / `&&` | Wert weder String noch Integer | b | wie :755 (Probelauf) |
| :786 if wahr | ungültiges UTF-8 | b | XML kann ungültige Bytefolgen nicht tragen: Der Parser bricht die Datei ab, bevor ein Datensatz entsteht. Zeichenreferenzen ergeben nur gültige Codepunkte. |
| `backup_elang_activity_task.class.php:65, :69` | `preg_replace() ?? $content` | b | `null` nur bei einem PCRE-internen Fehler. Die Muster sind ohne Rückverfolgungsrisiko (feste Präfixe, `[0-9]+`). |
| `backup_…:25`, `restore_elang_activity_task.class.php:25` | `defined('MOODLE_INTERNAL') \|\| die()` | b | Moodle lädt die Datei nur intern. |

## Autorisierung und Web-Dienste

| Datei:Zeile | Ausdruck / Ausgang | Zuordnung | Beleg |
|---|---|---|---|
| `classes/courseformat/overview.php:46, :73, :84` | Capability `viewreports`, Versuche `null` | a | `overview_test::test_overview_items_depend_on_capability` (Lehrkraft: Aktion und Versuche; Lernende: `null`). Die Klasse existiert erst ab Moodle 5.0; die kanonische Messung läuft auf 4.5, wo der Test übersprungen wird. Er läuft in den 5.x-Zellen der regulären CI. |
| `classes/external/finish_attempt.php:64` wahr (Zeile 68) | abgebrochener Versuch | c neuer Test | `finish_attempt_test::test_rejects_finishing_an_abandoned_attempt` (`error_attemptnotinprogress`, Zustand bleibt) |
| `lib.php:658` falsch | Datei darf ausgeliefert werden | a (HTTP-Test) | Hinter dem Zweig steht `send_stored_file()`, das Header sendet und den Prozess beendet; PHPUnit erreicht ihn nur bis zur Dateiauflösung (`lib_test::test_pluginfile_serves_media_for_a_viewer`). Die Auslieferung selbst prüft seit 2026121701 `tests/playwright/tests/pluginfile.spec.ts` über echte HTTP-Anfragen mit der Browser-Sitzung gegen hochgeladene Medien (Seed: veröffentlichte Version und unveröffentlichter Entwurf): Lernende erhalten die veröffentlichte Datei (200, `video/mp4`, `nosniff`, SHA-256 gleich der Datei), den Entwurf nicht; ein Konto außerhalb des Kurses und eine Anfrage ohne Sitzung erhalten keine von beiden; die Autorin beide. Messgrenze: Im Scope `php` (PHPUnit) bleibt der Ausgang ungezählt. Der instrumentierte Playwright-Lauf (`tests/coverage/prepend.php` schreibt Treffer per Shutdown-Funktion, die auch nach dem `exit` in `send_stored_file()` läuft; Artefakt `coverage-playwright`, in die Messung über alle Scopes zusammengeführt) kann ihn zählen; belegt ist das erst mit dem regulären CI-Lauf auf dem Freeze-SHA, nicht mit der lokalen Messung dieser Runde (lokal nur Scope `php`). Die Entscheidung davor ist beidseitig getestet: `media_policy::is_servable()` (`media_policy_boundaries_test`, `media_policy_inputs_test`), `version_manager::user_can_access_version_file()` und die Verweigerung `lib_test::test_pluginfile_refuses_a_foreign_versions_media`. |
| `lib.php:758` `&&` kurzgeschlossen | Aktivitätsdatensatz fehlt in der Navigation | b | Der Navigationsknoten entsteht für ein vorhandenes `cm`, dessen Instanz in derselben Anfrage geladen wurde. |
| `lib.php:848` `?? 'never'` | Datensatz ohne Freigabefeld | b | Alle Aufrufer übergeben vollständige `elang`-Datensätze; die Spalte ist `NOT NULL DEFAULT 'never'`. |
| `classes/local/report/attempt_report.php:168, :178` | `?? 0` | b | `COUNT()` ist nie `NULL`. Die Summe wird nur bei `finished > 0` gelesen, dann ist sie nicht `NULL`. |
| `…/attempt_report.php:374` | Datensatz kein `stdClass` | b | Jeder DML-Treiber liefert `stdClass`; die Prüfung dient der Typisierung (PHPStan). |
| `classes/privacy/provider.php:519` | Kurs der Aktivität fehlt | b | `reset_grades()` wird nur für Aktivitäten aufgerufen, deren Kontext gerade bearbeitet wird; ihr Datensatz besteht. |
| `classes/privacy/version1_data.php:88` `&&` kurzgeschlossen | `userid <= 0` | b | Die Privacy-API ruft nur mit echten Benutzer-IDs auf. |
| `media.php:105`, `report.php:213–214` | `?? ''` / `?? 0` an Formulardaten | b | `moodleform::get_data()` liefert die Felder, die das Formular unbedingt definiert (`media_form`: `mediaurl`). Optionale Datumsfelder liefert es deaktiviert als `0` (`MoodleQuickForm_date_selector::exportValue()`). |

## Medien, Versionen, Bewertung

| Datei:Zeile | Ausdruck / Ausgang | Zuordnung | Beleg |
|---|---|---|---|
| `classes/local/domain/media_policy.php:282` | Datei-Handle fehlt | b | `stored_file::get_content_file_handle()` liefert für vorhandene Dateien (Größe > 0 geprüft, :278) einen Handle oder wirft. |
| `…/media_policy.php:288` | `finfo` liefert keinen String | b | `finfo::buffer()` liefert `false` nur bei einem Fehler der libmagic-Instanz. |
| `…/media_policy.php:363`, `:386` (`maxbytes > 0` falsch) | kein Kurskontext bzw. kein Limit | b | `assert_version_media()` wird nur mit dem Modulkontext aufgerufen (Veröffentlichung, Restore), der immer einen Kurskontext hat. `get_max_upload_file_size()` ist durch die PHP-Limits nie 0. Den Größen-Abweis prüft `restore_integrity_test::test_a_medium_over_the_size_limit_is_refused`. |
| `classes/local/domain/version_manager.php:939` | Typ nicht aus dem Entwurf | b | Ist der Entwurf leer (`mediadraftitemid` 0 oder ohne Datei), leert `file_save_draft_area_files()` den Bereich, und der Zweig :931 greift. Eine Datei im Bereich heißt also, dass der Entwurf eine hatte und `check_draft_files()` deren Typ geliefert hat. |
| `classes/local/domain/version_validator.php:180` | keine Cue-IDs | b | `validate()` kehrt bei leerer Cue-Liste vorher zurück (:64–:66). |
| `classes/local/domain/attempt_manager.php:599` falsch | Versuch ohne Lücken | b | Veröffentlichte Versionen haben mindestens eine Lücke (`validate_nogaps`), und `totalgaps` stammt aus der Version. Migration (#38) und Restore laufen durch denselben Validator. |
| `classes/local/grading/latin_script_handler.php:122, :151, :155` | Normalizer/PCRE scheitert | b | Vor diesen Aufrufen steht `mb_strtolower()`, das ungültige Bytes durch `?` ersetzt. Danach ist der Text gültiges UTF-8, für das NFKD und `preg_replace(…/u)` nicht scheitern (Probe: `"\xff\xfe ab\xc3"` → gültig, beide Schritte liefern Ergebnisse). Der Pfad für exakte Übereinstimmung mit ungültigem UTF-8 ist genommen. |
| `classes/local/domain/restored_attempts.php:134` `&&` kurzgeschlossen | zweite abweichende Antwort nach einer ersten | c Test erweitert | `restored_attempts_test::test_derive_and_match` (zwei abweichende Antworten; jede allein abweichend: Versuch bleibt abgewiesen) |
| `classes/local/domain/transaction_trait.php:61` | `throw` nach `rollback()` | b | `rollback($e)` wirft selbst (Moodle-DML). Die Zeile ist im Code als unerreichbar kommentiert. |
| `classes/local/media/provider_registry.php:110` | Anbieter ohne Kurzdomain-Eintrag | b | Aufrufer übergeben nur Schlüssel aus `PROVIDERS`; beide haben einen Eintrag. |

## Migration (V1)

| Datei:Zeile | Ausdruck / Ausgang | Zuordnung | Beleg |
|---|---|---|---|
| `classes/local/migration/v1_classifier.php:90` wahr | als V2 installierte Site | c neuer Test | `v1_lifecycle_edges_test::test_a_site_installed_as_v2_classifies_nothing` |
| `…/v1_classifier.php:121` | Spalte `v1versionid` fehlt | b | Aufrufer: Block 2026120804 nach dem Anlegen der Spalte, Migrator und Klassifizierer auf dem aktuellen Schema. |
| `…/v1_cue_parser.php:79, :80` | Segment ohne `type`/`content` | c neuer Test | `v1_cue_parser_test::test_segments_without_type_or_content` |
| `…/v1_detector.php:146, :147` | Aktivität zwischen zwei Abfragen gelöscht | b | Wettlauf ohne Sperre. Der Fall ist im Code als Überspringen behandelt; ein Test bräuchte einen zweiten Prozess zwischen zwei Abfragen derselben Methode. |
| `…/v1_detector.php:156` `?? []` | Optionen kein JSON | c neuer Test | `v1_migrator_edges_test::test_options_and_learner_state_that_do_not_decode_count_as_empty` (Trockenlauf) |
| `…/v1_detector.php:156` `?? ''` | Optionen `null` | b | Ausgeschlossen durch :147. |
| `…/v1_migrator.php:147, :396` | Optionen bzw. Lernstand kein JSON | c neuer Test | `v1_migrator_edges_test::test_options_and_learner_state_that_do_not_decode_count_as_empty` |
| `…/v1_migrator.php:467` falsch, `…/v1_verifier.php` `!empty($v2gaps)` falsch | Version ohne Lücken | b | Die Migration veröffentlicht nur über den Validator (`validate_nogaps`, #38); eine migrierte Version hat also Lücken. |
| `…/v1_manifest.php:129` `catch` in `activities_differ()` | Kodierfehler im Aktivitäts-Digest | b | Der Aktivitäts-Digest liest nur Zahl- und Zeichenspalten (`v1state`, `v1approveddigest`, `contenthash`, IDs, Nummern). Ungültige Bytes können beide Datenbanken nur in Binärspalten speichern (so auch `v1_unproven_signoff_test::test_data_without_canonical_form_fails_closed`, das den Fall für die Strukturdigests mit einer Binärspalte prüft); `json_encode()` scheitert hier also nicht. |
| `…/v1_manifest.php:111` `catch` in `structure_back()` | wieder angelegte Struktur ohne kanonische Form | c neuer Test | `v1_decommission_residual_test::test_a_structure_back_without_canonical_form_counts_as_back` (Binärspalte mit ungültigem UTF-8 in der wieder angelegten `elang_check`: zählt als „zurück“, Lauf stoppt vor dem nächsten DROP, nichts entfernt, kein Savepoint; PG 16 und MariaDB 10.11) |
| `classes/task/migrate_v1_activities_task.php:95` | `get_name()` | – | Anzeige des Tasknamens, keine Entscheidung. |
| `db/upgrade.php:306` falsch | `contenthash` fehlt | b | Die Spalte gibt es seit 2026072401; jede Site, die diesen Block erreicht, hat sie. |

## Nicht kritisch (keine Entscheidung im Sinne von AK2)

Diese Lücken liegen in Darstellung, Import-Komfort, Export-Dateierzeugung,
Formular-Voreinstellungen oder Boilerplate. Sie zählen im Gate weiter mit, sind
aber keine Sicherheits-, Autorisierungs-, Restore-, Migrations-, Bewertungs-
oder Fehlerentscheidung:

- `amd/src/player.js:1171`, `classes/output/attempt_detail.php:180`,
  `classes/output/report_overview.php:243`, `classes/output/media_page.php:123, :126`
- `classes/external/get_attempt_cues.php:119, :135, :144` und
  `get_attempt_exercise.php:137–138` formen die Nutzlast; Zugriff und Bindung
  sind in `attempt_helper` geprüft, kritisches Modul 100 %/100 %
- `classes/local/report/report_filters.php:56` (Filter „Versuch“ übernehmen;
  Eingabebereinigung, keine Zugriffsentscheidung — der Berichts-Scope ist in
  `report_scope` geprüft)
- `classes/external/set_draft_media.php:145–146`,
  `classes/local/import/subtitle_parser.php:102`
- `classes/local/export/docx_writer.php:63`, `odt_writer.php:50, :65`: Das
  Temp-Verzeichnis oder ZIP ist nicht schreibbar. Das ist eine
  Umgebungsstörung; die Fehlermeldung ist vorhanden, aber nicht testbar ohne
  manipuliertes Dateisystem.
- `mod_form.php:31, :74, :249, :256–259, :265, :294`, `settings.php:42`,
  `db/install.php:31`, `classes/plugininfo/elangscript.php:43`

## Grenzen der PHP-Zweigmessung (`tests/coverage/branches.php`)

Die Messung ist eine Zweig-Messung, keine Pfad-Messung, und wird nicht als
Pfadabdeckung ausgegeben:

- **Je Entscheidung, nicht je Pfad.** `if`/`elseif`/`while`/`for`/Ternär
  zählen wahr und falsch; Kombinationen mehrerer Entscheidungen einer Funktion
  (Pfade) werden nicht gezählt.
- **Kurzschluss je Operand, nur links.** `&&`/`||` zählen, ob der rechte
  Operand ausgewertet oder übersprungen wurde (Wert des linken Operanden). Der
  Wert des rechten Operanden selbst zählt nur, wenn der Ausdruck als Ganzes in
  einer Bedingung steht (dann über deren wahr/falsch). Bei `a && b && c` sind
  das zwei Entscheidungen, nicht die acht Kombinationen.
- **`??`** zählt „links verwendet" als Differenz aus allen Auswertungen und den
  Rückfällen (`report`, Zeilen 243–246).
- **`switch`-Fälle** zählen das Betreten der ersten Anweisung. Ein Fall, der
  durch Durchfallen aus dem vorherigen erreicht wird, zählt genauso wie ein
  Treffer seines Labels. **`match`-Arme** und **`catch`-Blöcke** haben nur den
  Ausgang „genommen"; „kein Arm passt" (`UnhandledMatchError`) und „kein
  Fehler" sind keine Ausgänge.
- **Nicht instrumentiert:** `??=`, Null-sicherer Zugriff `?->`, frühe
  `return`/`throw` innerhalb eines Ausdrucks, konstante Kontexte (Defaults,
  Konstanten, Attribute). Wirft der rechte Operand, ist der Ausgang trotzdem
  gezählt.
- Die Instrumentierung fügt Proben nur innerhalb vorhandener Zeilen ein, also
  bleiben Zeilennummern und die pcov-Zeilenmessung unverändert.
  `tests/coverage_instrumentation_test.php` prüft Karte und Ausschlussliste bei
  jedem PHPUnit-Lauf.

Daraus folgt: Eine Zweigquote von 100 % heißt nicht, dass jede Kombination
geprüft ist. Für Sicherheitsentscheidungen tragen deshalb benannte Tests und
Mutanten den Nachweis, nicht die Quote:

| Invariante | Nachweis |
|---|---|
| Versuch braucht `mod/elang:attempt`; Bearbeiten braucht `mod/elang:manage`; Regex braucht `mod/elang:useregex`; Arbeitsblatt-Export braucht `mod/elang:exporttranscript`; Versuch nur auf Versionen der eigenen Aktivität; keine Zugangsdaten in Medien-Links | `tests/coverage/security_mutants.py`: Jede Prüfung wird entfernt, und ihre benannten Tests müssen scheitern (CI `coverage-measure.yml:php`) |
| Bewertung, Versuchsregeln, Revisionsprüfung, Medienregeln, V1-Abbau/Manifest, Privacy | Infection-Module in `tests/coverage/mutation.json`; 100 % der nicht äquivalenten Mutanten getötet, jeder überlebende Sicherheitsmutant blockiert (`docs/dev/coverage.md` §10) |
| Restore: fremde Zeiger, Versionen, Lücken, Nutzer; Budget; Pflichtfelder | `restore_integrity_test`, `restore_malformed_test` (je Fall benannt, siehe oben); kein Mutationsmodul |
| Editor-Autosave/-Konflikt, Abspiellogik | Stryker (`stryker.conf.json`, `stryker-player.conf.json`) |

## Neue Tests dieser Runde (Übersicht)

Alle Tests liefen grün auf Moodle 4.5.17 mit MariaDB 10.11 und PostgreSQL 16.

- `restore_malformed_test`: 3 neue Pflichtfeld-Fälle; Hinweis ohne Text;
  Versuchszähler und -zustand; `responsetext`/`accepted`;
  `test_an_extra_draft_is_discarded`.
- `restore_integrity_test`: Budget an Lücke und Hinweis, mehr als
  `MAX_CUES` Cues, Antwort auf unbekannte Lücke.
- `finish_attempt_test::test_rejects_finishing_an_abandoned_attempt`.
- `v1_lifecycle_edges_test::test_a_site_installed_as_v2_classifies_nothing`.
- `v1_cue_parser_test::test_segments_without_type_or_content`.
- `v1_migrator_edges_test::test_options_and_learner_state_that_do_not_decode_count_as_empty`.

## ELA-Zuordnung: Delta (#49 DoD3)

Abgleich von `tests/coverage/ela_regressions.json` mit den Issues.
Issue-Seiten am 16.12.2026 gelesen: #34, #35, #39, #41, #44, #46. Für #33,
#38, #40, #42 und #45 griff das Abruflimit; für #38 gilt der Titel aus der
CI-Nachabnahme vom 11.12.2026. Die Titel von #36–#55 stehen im Issue-Export.

| ELA | Issue | vorher | nachher | Begründung |
|---|---|---|---|---|
| ELA-03 | #34 | „Restore integrity of attempts, responses and totals“; Tests inkl. `restore_scale_test` | Restore-Referenzen und Published-Pointer fail closed; benannte Tests aus `restore_integrity_test` (Zeigermanipulation, inkonsistenter Zeiger, fremde Version, nicht zuordenbare Lerndaten, echte Kopie, Summen), `restored_attempts_test`, `restore_test::test_restore_does_not_reassign_an_unmapped_user_id` | Titel #34: „[ELA-03] Restore-Referenzen und Published-Pointer fail closed“; AK1–AK4/DoD1–3 entsprechen genau diesen Tests. Skalen gehören zu #35. |
| ELA-04 | #35 | „Restore: current-version pointer …“; `restore_test`, `restore_malformed_test` | Bewertungs-Skalen sichern/remappen; die vier Tests aus `restore_scale_test` (Site-Skala, Kurs-Skala auf Kopie, fehlende Skala → ohne Bewertung, Punkte/keine Bewertung) | Titel #35: „[ELA-04] Bewertungs-Skalen vollständig sichern und remappen“; DoD1/DoD2 = diese vier Fälle. |
| ELA-06 | #37 | ohne Journal-/Restfall-/Sperrtests | zusätzlich `v1_decommission_journal_test`, `v1_decommission_residual_test`, `v1_lifecycle_lock_test` | Die Kriterien zu Crashfenstern, Restfällen und Wettläufen werden dort geprüft. |
| ELA-07 | #38 | ohne Migration | `v1_validation_test` (Migration durch denselben Validator) zuerst, dazu Kanal-, Validator- und WS-Tests | Titel laut Nachabnahme: gemeinsamer verbindlicher Validierungskern Migration/Publikation. |
| ELA-08, -10, -13, -15 | #39, #41, #44, #46 | „abgeleitet“ bzw. „Repository“ | „Issue-Titel (Abruf 16.12.2026)“ | Titel bestätigt; Tests und CI unverändert passend. |
| ELA-02, -09, -11, -14 | #33, #40, #42, #45 | abgeleitet | „Issue-Titel (Re-Audit 17.12.2026)“ | Vom Re-Audit 2026121700 (#49 DoD1) gegen die Issue-Titel bestätigt; Tests und CI unverändert passend. |
| alle übrigen | #32, #36–#55 | – | unverändert | Gegenstand und Tests stimmen mit Titel bzw. Export überein; CI-Jobs existieren (`check_ela.py`). |

`check_ela.py` kennt dafür zwei neue Zuordnungsarten (`fetched`, `audit`); die
Tabelle in `docs/dev/coverage.md` §9 ist neu erzeugt.
