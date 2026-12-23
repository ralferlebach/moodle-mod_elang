# Autorisierungsmatrix (#47 AK1)

Wer darf was, an welchem Objekt, in welchem Zustand — für **jeden** Einstiegspunkt
von mod_elang: 14 Webservices, sieben Seitenskripte, zwei eigene Dateibereiche,
vier Transkriptformate, den Berichtsexport, zwei Ad-hoc-Aufgaben, zwei
Kommandozeilenskripte und die privilegierten Aktionen. Abgeleitet aus dem Code
der Version 2026120805 (Abgleich gegen den Code: Abschnitt 7); bei Abweichung
gilt der Code, und die unten genannten Tests schlagen an.

Verwandte Dokumente, nicht dupliziert:
[capabilities.md](capabilities.md) (Rechte und ihre Gründe),
[write-entry-points.md](write-entry-points.md) (POST/Sitzungsschlüssel je Seite),
[external-interfaces.md](external-interfaces.md) (Parameter und Rückgaben, #56),
[solution-policy.md](solution-policy.md) (Lösungsfreigabe, #39),
[privacy-matrix.md](privacy-matrix.md) (Personenbezug, Löschung, Aufbewahrung),
[security-review.md](security-review.md) (Vertrauensgrenzen und Bedrohungsmodell).

## Prüfdimensionen

| Kürzel | Dimension | Wo durchgesetzt |
|---|---|---|
| **R** | Rolle → Recht (`require_capability`) | jede Seite, jeder Webservice, `mod_elang_pluginfile` |
| **K** | Kontext: Anmeldung, Kurszugang, Aktivität sichtbar (`require_login` mit `$cm` bzw. `validate_context`), Objekt gehört zu **dieser** Aktivität | `attempt_helper::require_attempt_ownership`, `authoring_helper::require_manage_version`, `version_manager::user_can_access_version_file`, `attempt_report::require_attempt_access` |
| **O** | Eigentum: der Versuch gehört der aufrufenden Person; die Lücke gehört zur Version des Versuchs | `attempt_helper::require_owned_attempt`, `require_gap_in_attempt_version` |
| **V** | Version: Status (`draft`/`published`/`archived`), Versuch an eine Version der eigenen Aktivität gebunden, Entwurfsrevision (`expectedrevision`) | `version_manager::require_revision`, `version_manager::attempt_version_is_own`, `user_can_access_version_file` |
| **G** | Gruppe: getrennte Gruppen begrenzen, wessen Versuche eine Lehrkraft sieht, exportiert, öffnet und löscht | `report_scope::for_activity` / `authorised_for_activity` (ein gemeinsames WHERE) |
| **Z** | Zustand: Versuch `inprogress`/`finished`, Versuchslimit, Lösungsfreigabe, V1-Lebenszyklus | `attempt_helper::require_inprogress_attempt`, `attempt_policy`, `v1_lifecycle` |

Dass dieses Dokument jeden Einstiegspunkt nennt (Webservices, Seitenskripte,
Kommandozeile, Aufgaben, Dateibereiche, Exportformate), prüft
`tests/documentation_contract_test.php`.

Zur Kontextregel gehört stets: eine Person ohne Kurszugang (`outsider`) wird von
`require_login`/`validate_context` abgewiesen, bevor eine Plugin-Prüfung läuft.
Eine abgewiesene Anfrage ändert nichts und nennt keine fremden Daten; das ist für
die Webservices zeilenweise getestet (unten).

## Rollen

Standardbelegung aus `db/access.php`, Begründungen in
[capabilities.md](capabilities.md). Getestet: `authorization_matrix_test::test_role_defaults`
(jede Zeile × Rolle, plus „außerhalb des Kurses: nichts") und
`test_role_defaults_match_access_php` (Matrix = `db/access.php`).

| Recht | student | teacher | editingteacher | manager |
|---|---|---|---|---|
| `mod/elang:view` | ja | ja | ja | ja |
| `mod/elang:attempt` | ja | – | – | – |
| `mod/elang:manage` | – | – | ja | ja |
| `mod/elang:useregex` | – | – | – | ja |
| `mod/elang:viewreports` | – | ja | ja | ja |
| `mod/elang:exportreports` | – | ja | ja | ja |
| `mod/elang:deleteattempts` | – | – | ja | ja |
| `mod/elang:exporttranscript` | ja | ja | ja | ja |
| `mod/elang:exportsolution` | – | ja | ja | ja |
| `mod/elang:addinstance` (Kurskontext, Kern) | – | – | ja | ja |

## 1. Webservices (14, `db/services.php`)

Alle sind AJAX-fähig (Kern prüft den Sitzungsschlüssel) bzw. per Token aufrufbar
(Kern prüft das Token); die sieben Lernenden-Funktionen stehen zusätzlich im
Dienst der Moodle-App. „erlaubt" = Rolle, für die die Matrix einen
erfolgreichen Aufruf festhält.

| Funktion | Typ | R | K | O | V | G | Z | erlaubt | abgewiesen (getestet) |
|---|---|---|---|---|---|---|---|---|---|
| `mod_elang_get_attempt_exercise` | read | `attempt` | Aktivität des Versuchs | eigener Versuch | Version der eigenen Aktivität, nie Entwurf | – | – | Eigentümer | fremde Lernende, teacher, editingteacher, outsider, fremder Versuch |
| `mod_elang_get_attempt_cues` | read | `attempt` | dto. | eigener Versuch | gepinnte Version; Transkript lösungsmaskiert | – | – | Eigentümer | dto. |
| `mod_elang_get_attempt_state` | read | `attempt` | dto. | eigener Versuch | dto. | – | – | Eigentümer | dto. |
| `mod_elang_start_attempt` | write | `attempt` | `cmid` der Aktivität | legt nur eigene Versuche an | nur veröffentlichte Version | – | Versuchslimit unter Lernendensperre | student | teacher, outsider, Aktivität eines fremden Kurses |
| `mod_elang_submit_response` | write | `attempt` | Aktivität des Versuchs | eigener Versuch, Lücke der Versuchsversion | – | – | `inprogress`; `expectedtries` | Eigentümer | fremde Lernende, teacher, Lücke einer anderen Übung, beendeter Versuch |
| `mod_elang_request_hint` | write | `attempt` | dto. | dto. | – | – | `inprogress`; `expectedlevel` | Eigentümer | dto. |
| `mod_elang_finish_attempt` | write | `attempt` | dto. | eigener Versuch | – | – | `inprogress` | Eigentümer | fremde Lernende, teacher, beendeter Versuch |
| `mod_elang_get_version_content` | read | `manage` | Aktivität der Version | – | jede Version der Aktivität (Autorensicht mit Lösungen) | – | – | editingteacher | teacher, student, outsider, Version eines fremden Kurses |
| `mod_elang_preview_import` | read | `manage` | dto. | – | – (liest nur die übergebene Datei) | – | – | editingteacher | dto. |
| `mod_elang_generate_rule_gaps` | read | `manage` | dto. | – | – | – | – | editingteacher | dto. |
| `mod_elang_save_draft_cues` | write | `manage`; `useregex` bei Regex-Variante | dto. | – | nur `draft`, `expectedrevision` | – | Inhaltsgrenzen | editingteacher; manager mit Regex | wie oben + veröffentlichte Version, veraltete Revision, Regex ohne `useregex` |
| `mod_elang_save_draft_version` | write | dto. | dto. | – | dto. | – | dto. | dto. | dto. |
| `mod_elang_publish_version` | write | `manage` | dto. | – | nur `draft`, `expectedrevision` (Pflicht seit 2026120804, #43; negativ → `invalidparameter`, seit 2026120805) | – | Veröffentlichbarkeit, Medienrichtlinie | editingteacher | wie oben + veröffentlichte Version, veraltete Revision |
| `mod_elang_set_draft_media` | write | `manage` | dto. | – | nur `draft`, `expectedrevision` (Pflicht seit 2026120804, #43; negativ → `invalidparameter`, seit 2026120805; Upload-IDs gebündelt in `files`) | – | Medienrichtlinie, Anbieterliste | editingteacher | dto. |

**Vertragstest:** `tests/external/security_contract_test.php::test_authorization_matrix`
(Datenprovider `authorization_matrix_provider`, 84 Zeilen). Jede Zeile läuft durch
den echten Dispatcher (`external_api::call_external_function`, mit
Sitzungsschlüssel) als die genannte Person. Erlaubt: Erfolg, bei Lernenden ohne
Lösung und ohne fremde Antwort in der Antwort, Lesefunktionen ändern nichts.
Abgewiesen: Moodle-Fehler mit `errorcode`, **Fingerabdruck aller Plugin-Tabellen,
der Plugin-Dateien und der Noten unverändert**, und weder die Lösung noch die
Antwort der anderen lernenden Person im Fehler (inkl. `debuginfo`).
`test_the_matrix_covers_every_service` erzwingt für jede deklarierte Funktion
mindestens eine erlaubte und eine abgewiesene Zeile. Weiter in derselben Datei:
Vollständigkeit/Registrierung/Dispatcher je Funktion; `tests/write_entry_points_test.php`
klassifiziert jede Funktion als read/write. **Revisions-Token (#43, ab 2026120805):**
alle vier Entwurfs-Schreibfunktionen (`set_draft_media`, `publish_version`,
`save_draft_cues`, `save_draft_version`) weisen ein negatives `expectedrevision`
an der externen Grenze mit `invalidparameter` ab, ohne etwas zu ändern (der
interne Wert −1 ist nur intern erreichbar):
`tests/external/revision_token_test.php::test_a_negative_token_is_refused_without_change`
(je Funktion ein Datensatz), Gegenprobe `test_the_issued_token_is_accepted`.

## 2. Seiten

| Skript | Aktion | R | K | O/V/G/Z | Methode | Test |
|---|---|---|---|---|---|---|
| `view.php` | Übung anzeigen; Player nur mit veröffentlichter Version und freiem Versuch | `view` (Player zusätzlich `attempt` über die Webservices) | `require_login($course, true, $cm)` | Z: Versuchslimit | GET, nur Standardereignis/Abschluss „angesehen" | `write_entry_points_test` (keine Mutation), Behat `player.feature` |
| `index.php` | Liste der Aktivitäten im Kurs | Kurszugang | `require_course_login` | Sichtbarkeit über `get_all_instances_in_course` | GET | `write_entry_points_test` |
| `transcript.php` | Auswahlseite; Download Arbeitsblatt/Lösung | `exporttranscript`; Lösung `exportsolution` **oder** Aktivitätsregel | `require_login` mit `$cm` | V: nur veröffentlichte Version; Z: `solutionavailability`/`solutionrelease`, `allowtranscriptdownload` | GET | Abschnitt 4 |
| `report.php` | Übersicht, Filter, Detail (`attemptid`) | `viewreports` | `require_login` mit `$cm` | G: `report_scope`; Detail: `require_attempt_access` (Aktivität + Gruppe) | GET | `report_scope_test` (12 Fälle), `attempt_report_test` |
| `report.php` | Export (`dataformat`) | `viewreports` + `exportreports` | dto. | G: derselbe Scope; ohne sichtbare Gruppe keine Datei | GET (liest nur) | `export_disclosure_test::test_report_export_bytes` |
| `report.php` | Versuch löschen (`action=delete`, `confirm=1`) | `deleteattempts` | dto. | G + Aktivität: `require_attempt_access`; Noten/Abschluss in der Lernendensperre neu berechnet | POST + `sesskey` (`elang_require_post`) | Behat `write_entry_points.feature` (4 Szenarien), `report_scope_test::test_detail_and_delete_*` |
| `edit.php` | Editor öffnen; Entwurf anlegen (`createdraft=1`) | `manage` | `require_login` mit `$cm` | V: Entwurf wird nur per POST angelegt | GET / POST + `sesskey` | Behat (3 Szenarien) |
| `media.php` | Medium setzen | `manage` | dto. | V: Formular trägt das Token `versionid`/`revision`/`publishedid` (`media_form::submitted_token()`, strikt gelesen, negative Werte abgewiesen; seit 2026120805 auch ohne Entwurf an die angezeigte veröffentlichte Version gebunden), geprüft in `version_manager::set_activity_media()` unter der Aktivitätssperre (#43; veraltet → `error_draftchanged`/`error_draftrevisionmismatch`, Seite meldet `error_mediaformstale`); Medienrichtlinie | `moodleform` (POST + `sesskey`) | Behat (2 Szenarien), `media_form_test`, `media_revision_test`, `media_revision_nodraft_test` |
| `admin_migrate_v1.php` | Übersicht; `migrate`, `verify`, `approve`, `decommission`, `revokedecommission` | `moodle/site:config` (`admin_externalpage_setup('elangmigratev1')`) | System | Z: V1-Lebenszyklus, geprüfter Digest, Blocker | jede Aktion POST + `sesskey` | `authorization_matrix_test::test_the_migration_page_is_site_administration`, Behat (8 Szenarien) |
| `mod_form.php` | Aktivitätseinstellungen | Kern: `moodle/course:manageactivities`, beim Anlegen `mod/elang:addinstance` | Kern | – | Kern-Formular | Kern |
| `settings.php` | Plugin-Einstellungen | Kern: `moodle/site:config` | System | – | Kern | Kern |
| `lib.php`, `version.php` | kein Einstieg (Bibliothek) | – | – | – | – | `write_entry_points_test::test_every_page_is_classified` |

Zusätzlich führt `tests/page_access_matrix_test.php::test_page` jede Seite
(und jede Aktion, jeden Schalter, jedes Transkript- und Berichtsformat) als
echtes Seitenskript mit erlaubter und abgewiesener Person aus (Abschnitt 7),
`test_admin_page` prüft `settings.php` und die Migrationsseite im
Administrationsbaum, `test_library_script_outside_moodle` den direkten Abruf
von `lib.php`, `version.php`, `settings.php` und `mod_form.php`.

## 3. Ausgelieferte Dateien

| Bereich | Ausgeliefert durch | R | K | V | Weitere Prüfung |
|---|---|---|---|---|---|
| `media` | `mod_elang_pluginfile` | `view` | Modulkontext, `require_login` mit `$cm`; Version muss zur Aktivität gehören | veröffentlicht: alle mit `view`; archiviert: nur wer einen Versuch daran hat; Entwurf: nur `manage`; `manage`: jede Version der Aktivität | `media_policy::is_servable` (nur Audio/Video, Inhalt passt zum MIME-Typ), `X-Content-Type-Options: nosniff` |
| `poster` | dto. | dto. | dto. | dto. | nur Rasterbilder |
| `intro` | Kern (`file_pluginfile`) | Kern | Kern | – | Kern; der Plugin-Callback weist `intro` ab |

Getestet: `authorization_matrix_test::test_served_files` (5 Versionszustände × 5
Personen; abgewiesene Zeilen am echten Callback, der vor dem Senden `false`
liefert bzw. die Anmeldung verweigert), `test_unknown_areas_and_unservable_files_are_refused`
(fremder Bereich, HTML im Medienbereich — auch für `manager`), `lib_test`,
`version_manager_test`, `media_policy_test`. Das Senden selbst endet die Anfrage
und läuft daher im Browser (Playwright `player.spec.ts`).

## 4. Exportarten

| Export | Inhalt | Wer | Bedingung | Test |
|---|---|---|---|---|
| `transcript.php` `format=txt` / `format=pdf` / `format=docx` / `format=odt`, ohne `solution` | Arbeitsblatt (alle Lücken maskiert) | `exporttranscript` | Staff (`exportsolution`) immer; Lernende nur mit `allowtranscriptdownload` | `authorization_matrix_test::test_transcript_exports`; Bytes: `export_disclosure_test::test_worksheet_bytes_never_carry_the_solution` |
| dto. mit `solution=1` | Musterlösung | `exportsolution` **oder** `exporttranscript` + Aktivitätsregel | Lernende: nur veröffentlichte Version; `always` / `aftersubmission` (beendeter Versuch genau dieser Version; mit `final` erst ohne Restversuch) | `test_transcript_exports` (never/always je Rolle), `attempt_policy_test::test_solution_release_matrix` (#39) |
| `report.php` `dataformat` (alle aktivierten Kern-Dataformats: CSV, Excel, ODS, JSON, HTML, PDF) | Versuchsliste: Name, Nummer, Zustand, Punkte, Zähler, Endzeit — keine Antworten, keine Lösungen; für HTML/PDF escaped (`attempt_report::export_formatter()`) | `viewreports` + `exportreports` | Gruppen-Scope wie Übersicht; Filter wie Übersicht | `export_disclosure_test::test_report_export_bytes` (echte Kern-Writer) |
| Privacy-Export | eigene Versuche/Antworten, verfasste Versionen, Sign-off, V1-Fortschritt, Stilllegungsfreigabe | Kern (Datenschutzbeauftragte, Betroffene) | Kern | `tests/privacy/provider_test.php` |
| Sicherung | Inhalt immer; Versuche/Antworten nur mit `userinfo` | Kern (`moodle/backup:*`, `moodle/backup:userinfo`) | Kern | `tests/backup/restore_test.php` |
| Kurs zurücksetzen | löscht Versuche, setzt Noten zurück | Kern (`moodle/course:reset`) | Kern | `tests/reset_test.php` |

## 5. Aufgaben und Kommandozeile

| Einstieg | Ausgelöst durch | Läuft als | Daten in der Warteschlange | Schutz |
|---|---|---|---|---|
| `migrate_v1_activities_task` | `admin_migrate_v1.php` (`migrate`) oder `cli/migrate_v1.php --execute` | Cron, ohne Sitzung | keine personenbezogenen | Einreihen nur durch Administration/Shell; V1-Lebenszyklussperre |
| `reconcile_learner_task` | `attempt_manager`, wenn die Noten-/Abschlussprojektion nach Beenden/Löschen scheitert (#42) | Cron, ohne Sitzung | nur `elangid` und `userid` | keine Wirkung für gelöschte Aktivität oder gelöschte Person (`reconcile_learner_task_test`) |
| `cli/migrate_v1.php` | Shell | SAPI-Sperre als erste Anweisung (404 über HTTP), `CLI_SCRIPT` | – | Shell-Zugang zum Server = Administration; `--dry-run` liest nur, `--execute` fragt nach |
| `cli/decommission_v1.php` | Shell | SAPI-Sperre als erste Anweisung (404 über HTTP), `CLI_SCRIPT`, Freigabe auf `get_admin()` | – | wie oben; entfernt nichts selbst, nur das nächste Upgrade |

## 6. Privilegierte Aktionen

| Aktion | Zusätzlich zu `manage` bzw. zur Seite | Test |
|---|---|---|
| Regex-Antwortvariante speichern | `mod/elang:useregex` (nur manager), je Variante | Matrixzeilen `save_draft_* editor regexdraft refused` / `regexauthor … allowed` |
| Versuch löschen | `deleteattempts`, Gruppen-Scope, POST | Abschnitt 2 |
| Version veröffentlichen | `manage`, Entwurf, aktuelle Revision, Validierung | Matrixzeilen `publish_version` |
| V1 verifizieren / freigeben | `moodle/site:config`, Zustand `verified`, geprüfter Digest, Befunde ausdrücklich angenommen | Behat, `v1_signoff_test` |
| V1-Altdaten zur Entfernung freigeben / zurückziehen | `moodle/site:config` oder Shell; keine Blocker; Manifest gebunden | Behat, `v1_decommissioner_test` |
| Migration einreihen | `moodle/site:config` oder Shell | Behat |
| Noten überschreiben | Kern-Bewertungsbuch | Kern |

## 7. Testzuordnung je Matrixzeile (maschinell geprüft)

Eine Zeile je Einstiegspunkt, den der Code deklariert, und je Ausgabeart aus
#47 AK2; jede Zeile nennt mindestens einen **positiven** Fall (erlaubter Weg
funktioniert bzw. Ausgabe entsteht korrekt) und einen **negativen** Fall
(abgewiesen, nichts offengelegt, nichts verändert). Die Liste der
Einstiegspunkte liest `tests/entry_point_matrix_test.php` aus dem Code
(`db/services.php`, alle `*.php` im Wurzelverzeichnis samt `$action`-Werten und
`PARAM_BOOL`-Schaltern, Formate in `transcript.php`, Kern-Dataformats für
`report.php`, `elang_get_file_areas()`, `db/tasks.php` und `classes/task/`,
`cli/`, `db/access.php`). Der Test schlägt an, wenn eine Zeile fehlt, eine
Zeile für einen nicht mehr vorhandenen Einstieg stehen bleibt, eine Zeile keinen
positiven oder negativen Fall nennt oder ein genannter Fall nicht existiert
(PHPUnit-Methode, Datensatz des Datenproviders, Behat-Szenario,
Playwright-Titel).

Referenzform: `tests/<datei>.php::<methode>` bzw. `…::<methode>#<Datensatz>`,
`tests/behat/<datei>.feature#<Szenario>`, `tests/playwright/tests/<datei>.spec.ts#<Titel>`.

Die Seitenzeilen (`tests/page_access_matrix_test.php::test_page`) führen das
echte Seitenskript als die genannte Person aus (nur die Bootstrap-Zeile und ein
abschließendes `exit` werden für den Testlauf ersetzt). Abgewiesen heißt dort:
erwarteter Moodle-Fehlercode, **Fingerabdruck aus Plugin-Tabellen, Dateien,
Noten, Plugin-Einstellungen und eingereihten Aufgaben unverändert**, weder
Lösung noch fremde Antwort in Ausgabe, Fehlermeldung oder `debuginfo`. Erlaubt
heißt: Seite rendert, für Lernende ohne Lösung (auch nicht in versteckten
Feldern oder ARIA-Text des Server-HTML), ohne Zustandsänderung.

| Matrixzeile | Art | positiv | negativ |
|---|---|---|---|
| `mod_elang_get_attempt_exercise` | Webservice (lesen) | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_exercise owner ownattempt allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_exercise other ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_exercise teacher ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_exercise outsider ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_exercise owner otherattempt refused` |
| `mod_elang_get_attempt_cues` | Webservice (lesen) | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues owner ownattempt allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues other ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues teacher ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues outsider ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues owner otherattempt refused` |
| `mod_elang_get_attempt_state` | Webservice (lesen) | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_state owner ownattempt allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_state other ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_state teacher ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_state outsider ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_state owner otherattempt refused` |
| `mod_elang_start_attempt` | Webservice (schreiben) | `tests/external/security_contract_test.php::test_authorization_matrix#start_attempt owner cm allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#start_attempt teacher cm refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#start_attempt outsider cm refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#start_attempt owner foreigncm refused` |
| `mod_elang_submit_response` | Webservice (schreiben) | `tests/external/security_contract_test.php::test_authorization_matrix#submit_response owner ownattempt allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#submit_response other ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#submit_response teacher ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#submit_response owner foreigngap refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#submit_response owner finishedattempt refused` |
| `mod_elang_request_hint` | Webservice (schreiben) | `tests/external/security_contract_test.php::test_authorization_matrix#request_hint owner ownattempt allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#request_hint other ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#request_hint teacher ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#request_hint owner foreigngap refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#request_hint owner finishedattempt refused` |
| `mod_elang_finish_attempt` | Webservice (schreiben) | `tests/external/security_contract_test.php::test_authorization_matrix#finish_attempt owner ownattempt allowed`<br>`tests/external/security_contract_test.php::test_authorization_matrix#finish_attempt owner finishedattempt allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#finish_attempt other ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#finish_attempt teacher ownattempt refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#finish_attempt other finishedattempt refused` |
| `mod_elang_get_version_content` | Webservice (lesen, Autor:in) | `tests/external/security_contract_test.php::test_authorization_matrix#get_version_content editor draft allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#get_version_content teacher draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_version_content owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_version_content outsider draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_version_content editor foreigndraft refused` |
| `mod_elang_preview_import` | Webservice (lesen, Autor:in) | `tests/external/security_contract_test.php::test_authorization_matrix#preview_import editor draft allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#preview_import teacher draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#preview_import owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#preview_import outsider draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#preview_import editor foreigndraft refused` |
| `mod_elang_generate_rule_gaps` | Webservice (lesen, Autor:in) | `tests/external/security_contract_test.php::test_authorization_matrix#generate_rule_gaps editor draft allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#generate_rule_gaps teacher draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#generate_rule_gaps owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#generate_rule_gaps outsider draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#generate_rule_gaps editor foreigndraft refused` |
| `mod_elang_save_draft_cues` | Webservice (schreiben, Autor:in) | `tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues editor draft allowed`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues regexauthor regexdraft allowed`<br>`tests/external/revision_token_test.php::test_the_issued_token_is_accepted#save_draft_cues` | `tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues teacher draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues editor foreigndraft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues editor published refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues editor staledraft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues editor regexdraft refused`<br>`tests/external/revision_token_test.php::test_a_negative_token_is_refused_without_change#save_draft_cues` |
| `mod_elang_save_draft_version` | Webservice (schreiben, Autor:in) | `tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version editor draft allowed`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version regexauthor regexdraft allowed`<br>`tests/external/revision_token_test.php::test_the_issued_token_is_accepted#save_draft_version` | `tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version teacher draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version editor foreigndraft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version editor published refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version editor staledraft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_version editor regexdraft refused`<br>`tests/external/revision_token_test.php::test_a_negative_token_is_refused_without_change#save_draft_version` |
| `mod_elang_publish_version` | Webservice (schreiben, Autor:in) | `tests/external/security_contract_test.php::test_authorization_matrix#publish_version editor draft allowed`<br>`tests/external/revision_token_test.php::test_the_issued_token_is_accepted#publish_version` | `tests/external/security_contract_test.php::test_authorization_matrix#publish_version teacher draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#publish_version owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#publish_version editor foreigndraft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#publish_version editor published refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#publish_version editor staledraft refused`<br>`tests/external/revision_token_test.php::test_a_negative_token_is_refused_without_change#publish_version` |
| `mod_elang_set_draft_media` | Webservice (schreiben, Autor:in) | `tests/external/security_contract_test.php::test_authorization_matrix#set_draft_media editor draft allowed`<br>`tests/external/revision_token_test.php::test_the_issued_token_is_accepted#set_draft_media` | `tests/external/security_contract_test.php::test_authorization_matrix#set_draft_media teacher draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#set_draft_media owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#set_draft_media editor foreigndraft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#set_draft_media editor published refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#set_draft_media editor staledraft refused`<br>`tests/external/revision_token_test.php::test_a_negative_token_is_refused_without_change#set_draft_media` |
| `view.php` | Seite | `tests/page_access_matrix_test.php::test_page#view.php owner` | `tests/page_access_matrix_test.php::test_page#view.php outsider`<br>`tests/page_access_matrix_test.php::test_page#view.php owner foreigncm` |
| `index.php` | Seite | `tests/page_access_matrix_test.php::test_page#index.php owner` | `tests/page_access_matrix_test.php::test_page#index.php outsider` |
| `transcript.php` | Seite | `tests/page_access_matrix_test.php::test_page#transcript.php teacher` | `tests/page_access_matrix_test.php::test_page#transcript.php owner closed`<br>`tests/page_access_matrix_test.php::test_page#transcript.php outsider` |
| `report.php` | Seite | `tests/page_access_matrix_test.php::test_page#report.php teacher`<br>`tests/page_access_matrix_test.php::test_page#report.php teacher detail` | `tests/page_access_matrix_test.php::test_page#report.php owner`<br>`tests/page_access_matrix_test.php::test_page#report.php outsider`<br>`tests/page_access_matrix_test.php::test_page#report.php teacher foreigncm`<br>`tests/page_access_matrix_test.php::test_page#report.php teacher foreign detail` |
| `edit.php` | Seite | `tests/page_access_matrix_test.php::test_page#edit.php editingteacher` | `tests/page_access_matrix_test.php::test_page#edit.php teacher`<br>`tests/page_access_matrix_test.php::test_page#edit.php owner` |
| `media.php` | Seite | `tests/page_access_matrix_test.php::test_page#media.php editingteacher`<br>`tests/behat/write_entry_points.feature#Saving the medium needs a POST with a valid session key and the authoring capability`<br>`tests/form/media_form_test.php::test_the_form_carries_the_draft_and_revision` | `tests/page_access_matrix_test.php::test_page#media.php teacher`<br>`tests/page_access_matrix_test.php::test_page#media.php owner`<br>`tests/behat/write_entry_points.feature#Saving the medium is refused without the authoring capability`<br>`tests/local/domain/media_revision_nodraft_test.php::test_a_form_without_draft_is_stale_after_another_publish`<br>`tests/local/domain/media_revision_nodraft_test.php::test_negative_tokens_are_refused`<br>`tests/form/media_form_test.php::test_the_submitted_token_is_read_strictly` |
| `admin_migrate_v1.php` | Seite (Administration) | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php admin`<br>`tests/page_access_matrix_test.php::test_admin_page#elangmigratev1 admin` | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php manager`<br>`tests/page_access_matrix_test.php::test_admin_page#elangmigratev1 manager`<br>`tests/behat/write_entry_points.feature#The version 1 migration page is for administrators only` |
| `settings.php` | Bibliothek (Einstellungen) | `tests/page_access_matrix_test.php::test_admin_page#modsettingelang admin` | `tests/page_access_matrix_test.php::test_admin_page#modsettingelang manager`<br>`tests/page_access_matrix_test.php::test_library_script_outside_moodle#settings.php` |
| `lib.php` | Bibliothek | `tests/page_access_matrix_test.php::test_library_script_inside_moodle#lib.php`<br>`tests/lib_test.php::test_pluginfile_serves_media_for_a_viewer` | `tests/page_access_matrix_test.php::test_library_script_outside_moodle#lib.php`<br>`tests/lib_test.php::test_pluginfile_refuses_a_foreign_versions_media` |
| `version.php` | Bibliothek | `tests/page_access_matrix_test.php::test_library_script_inside_moodle#version.php` | `tests/page_access_matrix_test.php::test_library_script_outside_moodle#version.php` |
| `mod_form.php` | Bibliothek (Kernformular) | `tests/page_access_matrix_test.php::test_library_script_inside_moodle#mod_form.php`<br>`tests/mod_form_test.php::test_validation_accepts_every_offered_value` | `tests/page_access_matrix_test.php::test_library_script_outside_moodle#mod_form.php`<br>`tests/mod_form_test.php::test_validation_refuses_values_the_activity_could_not_use` |
| `report.php action=delete` | Aktion | `tests/page_access_matrix_test.php::test_page#report.php action=delete editingteacher confirmation`<br>`tests/behat/write_entry_points.feature#The confirmation page only shows, and its button deletes`<br>`tests/local/report/report_scope_test.php::test_detail_and_delete_reach_exactly_what_the_list_can_show` | `tests/page_access_matrix_test.php::test_page#report.php action=delete teacher`<br>`tests/page_access_matrix_test.php::test_page#report.php action=delete editingteacher foreign attempt`<br>`tests/behat/write_entry_points.feature#Deleting an attempt needs the capability even with a valid POST`<br>`tests/behat/report_groups.feature#A teacher in no group cannot delete an attempt by its id` |
| `report.php confirm=1` | Schalter (Löschen bestätigen) | `tests/behat/write_entry_points.feature#The confirmation page only shows, and its button deletes` | `tests/page_access_matrix_test.php::test_page#report.php action=delete editingteacher by GET`<br>`tests/behat/write_entry_points.feature#Deleting an attempt by GET is refused even with a valid session key`<br>`tests/behat/write_entry_points.feature#Deleting an attempt by POST without or with a wrong session key is refused` |
| `edit.php createdraft=1` | Schalter (Entwurf anlegen) | `tests/behat/write_entry_points.feature#The editor offers a button that creates the draft` | `tests/page_access_matrix_test.php::test_page#edit.php createdraft editingteacher by GET`<br>`tests/page_access_matrix_test.php::test_page#edit.php createdraft teacher`<br>`tests/behat/write_entry_points.feature#A teacher without the authoring capability cannot create a draft`<br>`tests/behat/write_entry_points.feature#Opening the editor and the media page never creates a draft` |
| `transcript.php solution=1` | Schalter (Lösung) | `tests/authorization_matrix_test.php::test_transcript_exports#teacher download=0 solution=never`<br>`tests/authorization_matrix_test.php::test_transcript_exports#student download=0 solution=always`<br>`tests/behat/solution_policy.feature#Practice — the solution after a finished attempt, and trying again stays possible` | `tests/page_access_matrix_test.php::test_page#transcript.php format=txt solution=1 owner closed`<br>`tests/authorization_matrix_test.php::test_transcript_exports#student download=1 solution=never`<br>`tests/behat/solution_policy.feature#A finished attempt at an earlier version opens nothing of the new one, in every format` |
| `admin_migrate_v1.php action=migrate` | Aktion (Administration) | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=migrate admin confirmation`<br>`tests/behat/write_entry_points.feature#The version 1 migration starts only from its POST button` | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=migrate admin by GET`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=migrate manager` |
| `admin_migrate_v1.php action=verify` | Aktion (Administration) | `tests/behat/write_entry_points.feature#An administrator verifies, approves and approves the removal with the buttons on the page`<br>`tests/local/migration/v1_signoff_test.php::test_states_and_sets_agree_through_the_lifecycle` | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=verify admin by GET`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=verify manager`<br>`tests/behat/write_entry_points.feature#Verifying and approving a version 1 migration is for administrators only` |
| `admin_migrate_v1.php action=approve` | Aktion (Administration) | `tests/behat/write_entry_points.feature#An administrator verifies, approves and approves the removal with the buttons on the page`<br>`tests/local/migration/v1_signoff_test.php::test_states_and_sets_agree_through_the_lifecycle` | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=approve admin by GET`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=approve manager`<br>`tests/local/migration/v1_signoff_test.php::test_a_stale_or_foreign_digest_is_refused`<br>`tests/behat/write_entry_points.feature#A native version 2 activity cannot be verified or approved as a version 1 migration` |
| `admin_migrate_v1.php action=decommission` | Aktion (Administration) | `tests/behat/migration_page.feature#Removing the legacy data is approved after confirmation and can be withdrawn on the page` | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=decommission admin by GET`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=decommission manager`<br>`tests/local/migration/v1_decommissioner_test.php::test_pending_unapproved_and_queued_work_blocks_the_approval`<br>`tests/behat/write_entry_points.feature#Approving the removal of the version 1 legacy data needs a POST, a valid session key and nothing blocking, and removes nothing itself` |
| `admin_migrate_v1.php action=revokedecommission` | Aktion (Administration) | `tests/behat/migration_page.feature#Removing the legacy data is approved after confirmation and can be withdrawn on the page` | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=revokedecommission admin by GET`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=revokedecommission manager`<br>`tests/behat/migration_page.feature#An approval for a changed legacy data set is shown as stale, and a removal under way cannot be withdrawn` |
| `admin_migrate_v1.php confirm=1` | Schalter (Administration) | `tests/behat/migration_page.feature#A pending activity is listed with its parse problems and migrated only after confirmation` | `tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=migrate admin by GET`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=decommission admin by GET` |
| `transcript.php format=txt` | Export (Transkript) | `tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#txt`<br>`tests/behat/damaged_references.feature#The same exports work when the pointer is intact` | `tests/page_access_matrix_test.php::test_page#transcript.php format=txt owner closed`<br>`tests/page_access_matrix_test.php::test_page#transcript.php format=txt outsider`<br>`tests/behat/solution_policy.feature#A finished attempt at an earlier version opens nothing of the new one, in every format` |
| `transcript.php format=pdf` | Export (Transkript) | `tests/local/export/transcript_exporter_test.php::test_worksheet_export_never_contains_the_solution`<br>`tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#txt` | `tests/page_access_matrix_test.php::test_page#transcript.php format=pdf owner closed`<br>`tests/page_access_matrix_test.php::test_page#transcript.php format=pdf outsider`<br>`tests/behat/solution_policy.feature#A finished attempt at an earlier version opens nothing of the new one, in every format` |
| `transcript.php format=docx` | Export (Transkript) | `tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#docx` | `tests/page_access_matrix_test.php::test_page#transcript.php format=docx owner closed`<br>`tests/page_access_matrix_test.php::test_page#transcript.php format=docx outsider`<br>`tests/behat/solution_policy.feature#A finished attempt at an earlier version opens nothing of the new one, in every format` |
| `transcript.php format=odt` | Export (Transkript) | `tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#odt` | `tests/page_access_matrix_test.php::test_page#transcript.php format=odt owner closed`<br>`tests/page_access_matrix_test.php::test_page#transcript.php format=odt outsider`<br>`tests/behat/solution_policy.feature#A finished attempt at an earlier version opens nothing of the new one, in every format` |
| `report.php dataformat=csv` | Export (Bericht) | `tests/export_disclosure_test.php::test_report_export_bytes#csv`<br>`tests/behat/report_groups.feature#A grouped teacher's export holds their own group only` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=csv owner`<br>`tests/page_access_matrix_test.php::test_page#report.php dataformat=csv outsider`<br>`tests/behat/report_groups.feature#A teacher in no group gets no export` |
| `report.php dataformat=excel` | Export (Bericht) | `tests/export_disclosure_test.php::test_report_export_bytes#excel`<br>`tests/behat/report_groups.feature#A grouped teacher's spreadsheet export holds their own group only` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=excel owner`<br>`tests/page_access_matrix_test.php::test_page#report.php dataformat=excel outsider`<br>`tests/behat/report_groups.feature#A teacher in no group gets no export` |
| `report.php dataformat=html` | Export (Bericht) | `tests/export_disclosure_test.php::test_report_export_bytes#html` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=html owner`<br>`tests/page_access_matrix_test.php::test_page#report.php dataformat=html outsider` |
| `report.php dataformat=json` | Export (Bericht) | `tests/export_disclosure_test.php::test_report_export_bytes#json`<br>`tests/behat/report_groups.feature#A grouped teacher's export holds their own group only` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=json owner`<br>`tests/page_access_matrix_test.php::test_page#report.php dataformat=json outsider`<br>`tests/behat/report_groups.feature#A teacher in no group gets no export` |
| `report.php dataformat=ods` | Export (Bericht) | `tests/export_disclosure_test.php::test_report_export_bytes#ods`<br>`tests/behat/report_groups.feature#A grouped teacher's spreadsheet export holds their own group only` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=ods owner`<br>`tests/page_access_matrix_test.php::test_page#report.php dataformat=ods outsider`<br>`tests/behat/report_groups.feature#A teacher in no group gets no export` |
| `report.php dataformat=pdf` | Export (Bericht) | `tests/export_disclosure_test.php::test_report_pdf_export_is_written_from_scoped_escaped_rows` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=pdf owner`<br>`tests/page_access_matrix_test.php::test_page#report.php dataformat=pdf outsider` |
| `pluginfile:media` | Dateibereich | `tests/authorization_matrix_test.php::test_served_files#student published`<br>`tests/authorization_matrix_test.php::test_served_files#editingteacher draft`<br>`tests/authorization_matrix_test.php::test_served_files#student archivedpinned` | `tests/authorization_matrix_test.php::test_served_files#student draft`<br>`tests/authorization_matrix_test.php::test_served_files#outsider published`<br>`tests/authorization_matrix_test.php::test_served_files#manager foreign`<br>`tests/authorization_matrix_test.php::test_unknown_areas_and_unservable_files_are_refused` |
| `pluginfile:poster` | Dateibereich | `tests/authorization_matrix_test.php::test_served_files#student published`<br>`tests/authorization_matrix_test.php::test_served_files#editingteacher draft`<br>`tests/authorization_matrix_test.php::test_served_files#student archivedpinned` | `tests/authorization_matrix_test.php::test_served_files#student draft`<br>`tests/authorization_matrix_test.php::test_served_files#outsider published`<br>`tests/authorization_matrix_test.php::test_served_files#manager foreign`<br>`tests/authorization_matrix_test.php::test_unknown_areas_and_unservable_files_are_refused` |
| `migrate_v1_activities_task` | Ad-hoc-Aufgabe | `tests/task/migrate_v1_activities_task_test.php::test_migrates_the_only_pending_activity_in_one_block` | `tests/task/migrate_v1_activities_task_test.php::test_does_nothing_when_no_v1_tables_present`<br>`tests/task/task_inputs_test.php::test_no_migration_is_queued_during_removal` |
| `reconcile_learner_task` | Ad-hoc-Aufgabe | `tests/local/domain/attempt_interleaving_test.php::test_a_failed_projection_after_delete_is_retried_by_the_task`<br>`tests/load/restart_task_test.php::test_a_reconcile_task_blocked_by_the_learner_lock_is_retried_and_idempotent` | `tests/task/reconcile_learner_task_test.php::test_the_task_leaves_deleted_learners_alone`<br>`tests/task/reconcile_learner_task_test.php::test_the_task_leaves_deleted_activities_alone`<br>`tests/task/task_inputs_test.php::test_reconcile_without_activity_or_learner_does_nothing`<br>`tests/privacy/personal_data_inventory_test.php::test_a_queued_reconcile_after_erasure_restores_nothing` |
| `cli/migrate_v1.php` | Kommandozeile | `tests/behat/cli_v1.feature#Executing the migration asks first and queues it only after yes`<br>`tests/behat/cli_v1.feature#A dry run lists the pending activities with their parse problems and writes nothing` | `tests/playwright/tests/web-exposure.spec.ts#command-line and development scripts answer 404 and nothing else`<br>`tests/behat/cli_v1.feature#Both scripts explain their options and refuse unknown or conflicting ones`<br>`tests/behat/cli_v1.feature#Without version 1 data there is nothing to migrate, retire or withdraw` |
| `cli/decommission_v1.php` | Kommandozeile | `tests/behat/cli_v1.feature#Retiring is approved only after confirmation and can be withdrawn while nothing is removed` | `tests/playwright/tests/web-exposure.spec.ts#command-line and development scripts answer 404 and nothing else`<br>`tests/behat/cli_v1.feature#Both scripts explain their options and refuse unknown or conflicting ones`<br>`tests/behat/cli_v1.feature#Approving needs a site administrator to record the decision against`<br>`tests/behat/cli_v1.feature#Migrated activities leave nothing to migrate, and retiring stays blocked until they are approved` |
| `mod/elang:view` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:view student` | `tests/page_access_matrix_test.php::test_page#view.php outsider` |
| `mod/elang:attempt` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:attempt student` | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:attempt teacher`<br>`tests/external/security_contract_test.php::test_authorization_matrix#start_attempt teacher cm refused` |
| `mod/elang:manage` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:manage editingteacher` | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:manage teacher` |
| `mod/elang:useregex` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:useregex manager` | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:useregex editingteacher`<br>`tests/external/security_contract_test.php::test_authorization_matrix#save_draft_cues editor regexdraft refused` |
| `mod/elang:viewreports` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:viewreports teacher` | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:viewreports student` |
| `mod/elang:exportreports` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:exportreports teacher` | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:exportreports student` |
| `mod/elang:deleteattempts` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:deleteattempts editingteacher` | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:deleteattempts teacher` |
| `mod/elang:exporttranscript` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:exporttranscript student` | `tests/export_permissions_test.php::test_prohibited_exporttranscript_beats_activity_settings`<br>`tests/page_access_matrix_test.php::test_page#transcript.php outsider` |
| `mod/elang:exportsolution` | Recht | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:exportsolution teacher` | `tests/authorization_matrix_test.php::test_role_defaults#mod/elang:exportsolution student` |
| `mod/elang:addinstance` | Recht (Kurskontext, Kern) | `tests/page_access_matrix_test.php::test_adding_an_activity#editingteacher`<br>`tests/behat/add_activity.feature#A teacher adds a language exercise to a course` | `tests/page_access_matrix_test.php::test_adding_an_activity#teacher`<br>`tests/page_access_matrix_test.php::test_adding_an_activity#owner` |
| `output:masked-transcript` | Ausgabe: maskiertes Transkript (Player) | `tests/external/get_attempt_cues_test.php::test_transcript_is_masked_and_never_contains_the_solution`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues owner ownattempt allowed` | `tests/local/domain/transcript_masker_test.php::test_single_gap_is_replaced_and_solution_is_not_present`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues other ownattempt refused` |
| `output:worksheet` | Ausgabe: Arbeitsblatt (alle Formate) | `tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#docx` | `tests/local/export/transcript_exporter_test.php::test_worksheet_export_never_contains_the_solution`<br>`tests/page_access_matrix_test.php::test_page#transcript.php owner closed` |
| `output:json` | Ausgabe: JSON der Webservices | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_state owner ownattempt allowed`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_version_content editor draft allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#get_version_content owner draft refused`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_exercise owner otherattempt refused` |
| `output:html` | Ausgabe: HTML der Seiten | `tests/page_access_matrix_test.php::test_page#view.php owner`<br>`tests/page_access_matrix_test.php::test_page#report.php teacher`<br>`tests/export_disclosure_test.php::test_rendered_report_escapes_learner_input` | `tests/page_access_matrix_test.php::test_page#report.php owner`<br>`tests/page_access_matrix_test.php::test_page#edit.php owner` |
| `output:preview` | Ausgabe: Vorschau (Import, Lernendenvorschau) | `tests/external/preview_import_test.php::test_manager_previews_parsed_cues`<br>`tests/behat/authoring_studio.feature#The learner preview hides a gap solution` | `tests/external/preview_import_test.php::test_preview_requires_the_manage_capability`<br>`tests/external/security_contract_test.php::test_authorization_matrix#preview_import owner draft refused` |
| `output:a11y-text` | Ausgabe: Barrierefreiheitstext (ARIA, Titel) | `tests/page_access_matrix_test.php::test_page#view.php owner`<br>`tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues owner ownattempt allowed`<br>`tests/playwright/tests/a11y.spec.ts#the player a learner works with is accessible` | `tests/external/security_contract_test.php::test_authorization_matrix#get_attempt_cues other ownattempt refused`<br>`tests/page_access_matrix_test.php::test_page#view.php outsider` |
| `output:hidden-fields` | Ausgabe: versteckte Formularfelder | `tests/page_access_matrix_test.php::test_page#report.php action=delete editingteacher confirmation`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=migrate admin confirmation` | `tests/page_access_matrix_test.php::test_page#report.php action=delete teacher`<br>`tests/page_access_matrix_test.php::test_page#admin_migrate_v1.php action=migrate manager` |
| `output:error-message` | Ausgabe: Fehlermeldungen (inkl. debuginfo); freigegebene Hinweise ausgenommen | `tests/external/security_contract_test.php::test_authorization_matrix#request_hint owner ownattempt allowed` | `tests/external/security_contract_test.php::test_authorization_matrix#request_hint other ownattempt refused`<br>`tests/page_access_matrix_test.php::test_page#report.php teacher foreign detail`<br>`tests/page_access_matrix_test.php::test_page#transcript.php owner closed` |
| `output:csv` | Ausgabe: Bericht CSV | `tests/export_disclosure_test.php::test_report_export_bytes#csv` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=csv owner`<br>`tests/behat/report_groups.feature#A teacher in no group gets no export` |
| `output:xlsx` | Ausgabe: Bericht Excel (XLSX) | `tests/export_disclosure_test.php::test_report_export_bytes#excel` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=excel owner`<br>`tests/behat/report_groups.feature#A teacher in no group gets no export` |
| `output:ods` | Ausgabe: Bericht ODS | `tests/export_disclosure_test.php::test_report_export_bytes#ods` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=ods owner`<br>`tests/behat/report_groups.feature#A teacher in no group gets no export` |
| `output:json-export` | Ausgabe: Bericht JSON | `tests/export_disclosure_test.php::test_report_export_bytes#json` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=json owner` |
| `output:html-export` | Ausgabe: Bericht HTML | `tests/export_disclosure_test.php::test_report_export_bytes#html` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=html owner` |
| `output:pdf-export` | Ausgabe: Bericht PDF | `tests/export_disclosure_test.php::test_report_pdf_export_is_written_from_scoped_escaped_rows` | `tests/page_access_matrix_test.php::test_page#report.php dataformat=pdf owner` |
| `output:txt` | Ausgabe: Transkript TXT | `tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#txt` | `tests/page_access_matrix_test.php::test_page#transcript.php format=txt owner closed` |
| `output:pdf` | Ausgabe: Transkript PDF (aus dem TXT-Text, s() in writeHTML) | `tests/local/export/transcript_exporter_test.php::test_solution_export_contains_the_solution`<br>`tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#txt` | `tests/page_access_matrix_test.php::test_page#transcript.php format=pdf owner closed`<br>`tests/local/export/transcript_exporter_test.php::test_worksheet_export_never_contains_the_solution` |
| `output:docx` | Ausgabe: Transkript DOCX | `tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#docx`<br>`tests/local/export/docx_writer_test.php::test_document_carries_title_and_escaped_paragraphs` | `tests/page_access_matrix_test.php::test_page#transcript.php format=docx owner closed` |
| `output:odt` | Ausgabe: Transkript ODT | `tests/export_disclosure_test.php::test_worksheet_bytes_never_carry_the_solution#odt` | `tests/page_access_matrix_test.php::test_page#transcript.php format=odt owner closed` |
| `output:formula` | Ausgabe: Formel-Injection in Tabellen (=, +, -, @) | `tests/export_formula_test.php::test_spreadsheet_cell#csv equals`<br>`tests/export_formula_test.php::test_spreadsheet_cell#excel tab equals`<br>`tests/export_formula_test.php::test_spreadsheet_cell#ods at`<br>`tests/export_formula_test.php::test_the_formatter_leaves_spreadsheet_cells_to_core` | `tests/export_formula_test.php::test_spreadsheet_cell#csv plain`<br>`tests/export_formula_test.php::test_spreadsheet_cell#excel dash placeholder`<br>`tests/export_formula_test.php::test_spreadsheet_cell#ods plain` |
| `output:privacy-export` | Ausgabe: Privacy-Export | `tests/privacy/provider_test.php::test_export_user_data_includes_the_attempt_and_response`<br>`tests/privacy/personal_data_inventory_test.php::test_personal_field#elang_attempt.userid user` | `tests/privacy/provider_boundaries_test.php::test_export_writes_nothing_for_a_user_without_data`<br>`tests/privacy/provider_isolation_test.php::test_export_holds_this_activity_only_with_exact_types` |
| `output:backup` | Ausgabe: Sicherung (.mbz) | `tests/backup/restore_test.php::test_backup_restore_preserves_content_and_user_data` | `tests/backup/restore_test.php::test_backup_restore_without_userinfo_drops_attempts`<br>`tests/backup/restore_test.php::test_restore_does_not_reassign_an_unmapped_user_id` |

Zur Ausgabeart `output:a11y-text`: Der Player erzeugt seine ARIA-Beschriftungen
im Browser ausschließlich aus der Webservice-Antwort (`amd/src/player.js`,
`player_gaplinkfor` u. a.); da diese für Lernende keine Lösung enthält
(Vertragszeilen oben), kann auch kein daraus abgeleiteter Text sie enthalten.
Das serverseitig gerenderte HTML prüft `test_page` direkt.

Zur Ausgabeart `output:pdf-export`: Der Kern-PDF-Writer bettet Schriftteilmengen
ein, Namen sind aus den Bytes nicht lesbar. Der Test zeichnet deshalb auf, was
der echte Writer über den Callback von `report.php` erhält (Gruppenscope,
escaped), und prüft, dass ein PDF entsteht.

## Bekannte Grenzen

- Eine Lehrkraft (`teacher`, `editingteacher`) hat standardmäßig kein `attempt`
  und kann keine Versuche anlegen (gewollt, siehe capabilities.md).
- Das Senden einer erlaubten Datei ist in PHPUnit nicht prüfbar (es beendet
  die Anfrage); die erlaubten Zeilen prüfen die Entscheidung, die Auslieferung
  prüft der Browsertest.
- Rollenüberschreibungen auf Kurs-/Aktivitätsebene verändern die Spalte R; die
  Spalten K, O, V, G und Z gelten unabhängig davon.
