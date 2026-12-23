# Nutzungsinventar, tote Pfade und DRY (#48)

Vollständiges Referenzinventar des Plugins, die daraus abgeleitete Bereinigung
und ihre Messung (AK1–AK4, DoD1, DoD2). Abschnitte 1–6 beschreiben die
Bereinigung der Runde 0804 (Basis `bb917f6`, Tree
`68d1e6939ae27f122b2085378b3940319741ab23`); **Abschnitt 3b** ist das Inventar
und Delta `c8a15d2` → Endstand 2026120805 (TS-Module, Assets, Exportarten,
Registrierungen, Ownership, LOC und Bundles), **Abschnitt 7** die vollständige
Liste aller Unterdrückungen und Analyseausnahmen mit Einzelbegründung.
Rohdaten: `python3 -I tools/reference_inventory.py . --json …`,
`python3 -I tools/suppression_inventory.py . --json …`,
`python3 -I tools/loc_delta.py . c8a15d2 HEAD --json …` (Nachweisordner `ver/`).

## 1. Werkzeuge (AK4)

| Prüfung | Werkzeug, Version | Aufruf | Erfasst |
|---|---|---|---|
| Referenzinventar PHP/Templates/AMD/TS/Assets/Exporte/Strings/Tests/Werkzeuge | `tools/reference_inventory.py` (Python 3, stdlib + PHP-Tokenizer) | `python3 -I tools/reference_inventory.py . [--json out] [--fail-on-unreferenced]` | jede Klasse, Methode, Funktion, Konstante; Template nach Name; AMD-Modul nach Name; TS-Module mit Exporten und Importgraph ab dem esbuild-Einstieg aus `build.mjs`; Assets (`pix/`, `amd/build/`, `js/vendor/react/`, `styles.css`); Exportarten; Registrierungen (`db/services.php`, `db/access.php`, `db/tasks.php`, `db/hooks.php`, `db/events.php`, Ad-hoc-Aufgaben, Ereignisse, Subplugins); AMOS-Status; Ownership je Eintrag; jeder Sprachstring; Testhilfen; Skripte |
| Unterdrückungen und Ausnahmen | `tools/suppression_inventory.py` | `python3 -I tools/suppression_inventory.py . [--json out] [--check] [--rows]` | jede Inline-Unterdrückung (phpcs, PHPMD, Psalm, PHPStan, ESLint, TypeScript, Semgrep, Istanbul, Shellcheck, noqa) und jede Konfigurationsausnahme (PHPMD-Baseline je Eintrag, Psalm-Handler je Datei, PHPStan `ignoreErrors`/`excludePaths`, phpcs-Ausschlüsse, knip `ignore*`, Semgrep-Pfadausschlüsse, i18n-Ausnahmen, gitleaks, OSV, Dependabot); `--check` verlangt je Fall eine begründete Zeile in Abschnitt 7 und meldet veraltete Zeilen; Coverage-Ausschlüsse nur referenziert (`tests/coverage/gate.json`, [coverage.md](coverage.md)) |
| LOC- und Bundle-Delta | `tools/loc_delta.py` | `python3 -I tools/loc_delta.py . <von> <bis> [--json out]` | nicht-leere Zeilen je Kategorie und Größe/SHA-256 der Bundles, direkt aus Git gelesen |
| Tote Exporte/Dateien/Abhängigkeiten TS/React/AMD/Playwright | knip **6.54.0** (gepinnt im Skript) mit `tools/knip.json` | `npx --yes knip@6.54.0 --config tools/knip.json` | Einstiegspunkte: `js/src/mount.tsx` (esbuild), Jest-Tests, `amd/src/*.js`, `build.mjs`, Playwright-Workspace |
| Ungenutzte Locals/Parameter TS | `tsc --noEmit` (TypeScript aus `package-lock.json`), `noUnusedLocals`/`noUnusedParameters` in `tsconfig.json` | Editor und `tests/playwright` | |
| ESLint AMD | Moodle-Kernkonfiguration (`no-unused-vars: error`), in CI über `moodle-plugin-ci grunt` | lokal: Kern-`.eslintrc` auf `amd/src/*.js` | |
| PHPCS / PHPMD | Moodle-Standard bzw. moodle-plugin-ci-Regelsatz, **ohne neue Baseline-Einträge** | Gate-Kern | ungenutzte private Methoden/Variablen (PHPMD `UnusedPrivate*`, `UnusedLocalVariable`) |
| Kopien | phpcpd 6.0.3 (moodle-plugin-ci) | `phpcpd --min-lines 5 --min-tokens 50 classes lib.php *.php backup db cli` | DRY-Kandidaten |
| Gesamtscan | `tools/dead_code_scan.sh` (CI: `moodle-ci.yml`, Schritt „Dead-code scan“) | `bash tools/dead_code_scan.sh` | Inventar (bricht bei unreferenziertem Symbol ab), Unterdrückungsprüfung (`--check`), knip, beide `tsc`; erster Fehler beendet mit dessen Exitcode |

Keine pauschale Unterdrückung: knip ignoriert nur die Moodle-AMD-Namensräume
`core` und `mod_elang` (keine npm-Pakete, sondern Moodles Modullader); das
Inventar kennt nur benannte Moodle-Mechanismen (Liste unten) als Referenz.

## 2. Wie Moodle Code ohne wörtlichen Aufruf erreicht (AK1)

Das Inventar zählt diese Wege als Referenz, sonst wäre jeder Callback „tot":

| Mechanismus | Beispiele | Erkennung im Inventar |
|---|---|---|
| `lib.php`-Callbacks nach Namen | `elang_supports`, `elang_add_instance`, `elang_get_coursemodule_info`, `elang_update_grades`, `elang_reset_userdata`, `elang_get_file_areas`, `mod_elang_pluginfile`, `elang_extend_settings_navigation`, … | Suffixliste `CORE_CALLBACK_SUFFIXES` |
| Upgrade | `xmldb_elang_upgrade`, `xmldb_elang_install` | Präfix in `db/` |
| Webservices | `db/services.php` → `execute`, `execute_parameters`, `execute_returns` | Klassenname als String; Methoden als Framework-Methoden |
| Rechte | `db/access.php` → Strings `elang:*` | Capability-Strings |
| Ereignisse, Privacy, Abschluss, Kursformat-Übersicht, Navigation, Subplugin-Info, Aufgaben, Sicherung | Klassen unter `classes/event`, `classes/privacy`, `classes/completion`, `classes/courseformat`, `classes/navigation`, `classes/plugininfo`, `classes/task`, `backup/` | Pfadregel; Restore-Pfade `process_<pfad>` |
| Templates nach Name | `render_from_template('mod_elang/…')` | String `mod_elang/<name>` |
| AMD nach Name | `js_call_amd('mod_elang/player', …)` | String `mod_elang/<name>` |
| Sprachstrings, zusammengesetzt | `get_string('provider_' . $key)`, `'report_' . $column`, `'report_state_' . $state`, `'limitname_' . $what`, `'upgrade_v1notremoved_' . $reason` | Präfix **und** tatsächlich erzeugbare Suffixe, aus dem Code gelesen (`ASSEMBLY_SOURCES`); ein String unter einem Präfix, den der Code nicht erzeugen kann, gilt als unbenutzt |
| Formular-Hilfen | `addHelpButton('x', 'x')` → `x_help` | Paarregel |
| Kern-Pflichtstrings | `pluginname`, `modulename(_help/_link/plural)`, `pluginadministration`, `subplugintype_*` | feste Liste |
| Tests | PHPUnit `*_test.php`, Behat `*.feature` und `behat_*.php`, Jest `*.test.ts(x)`, Playwright `*.spec.ts` | Läuferkonvention; Hilfsdateien über `require` |
| TypeScript-Bundle | `build.mjs` → `entryPoints` (`js/src/mount.tsx`) → `js/vendor/react/editor.bundle.js`, geladen von `edit.php` | Importgraph (statisch, `export … from`, dynamisches `import()`) ab dem Einstieg; Typen, die eine exportierte Signatur nutzt, zählen als Teil der Signatur |
| Assets | `pix/monologo.*` (Kern sucht das Aktivitätsicon nach Dateiname), `styles.css` (vom Theme geladen), `amd/build/*` (aus `amd/src` erzeugt), Bundle und Herkunftsdateien in `js/vendor/react/` | Namensregel, Quellpaar `amd/src` ↔ `amd/build`, Referenzen in Code und Doku |
| AMOS | `lang/en/elang.php` ist Quelle; die übrigen 27 Pakete sind `export-ignore` und werden nach Veröffentlichung in AMOS gepflegt (`.gitattributes`) | `amos` im JSON; Strings zählen nur aus `lang/en` |

Grenzen der Heuristik, bewusst: öffentliche Instanzmethoden gleichen Namens
in zwei Klassen gelten beide als referenziert; statische Methoden werden über
`Klasse::`/`self::`/`$var::` zugeordnet, private nur in der eigenen Datei.

## 3. Inventar vorher/nachher (DoD1)

| Kategorie | vorher (`bb917f6`) | nachher | Bemerkung |
|---|---|---|---|
| PHP-Symbole (Klassen, Methoden, Funktionen, Konstanten) | 598 | 606 | −2 tote Methoden, +3 DRY-Helfer, +7 durch #47 (Privacy-Provider) |
| davon nur von Tests erreicht | 4 | 2 | `get_best_score`, `is_valid_regex` entfernt; verbleibend siehe 5. |
| Templates | 6 | 6 | alle nach Namen gerendert |
| AMD-Module | 3 | 3 | `player`, `editor` über `js_call_amd`; `playback` von `player` importiert |
| Sprachstrings (`lang/en`) | 537 | 538 | −6 unbenutzt, +7 neue Privacy-Metadaten (#47) |
| Testdateien | 126 | 128 | +2 (#47) |
| Werkzeugskripte | 17 | 20 | +3 dieses Inventars |
| **unreferenziert** | **6** | **0** | |
| knip: ungenutzte Exporte / Typen | 5 / 7 | 0 / 0 | |

Zeilen (nur die #48-Änderungen, `git diff --numstat`):

| Bereich | hinzugefügt | entfernt | netto |
|---|---|---|---|
| Produktions-PHP | 67 | 83 | −16 (inkl. drei neuer dokumentierter Helfer) |
| TS/React-Quellen | 9 | 22 | −13 |
| Sprachpakete (alle 28) | 0 | 157 | −157 (6 Schlüssel) |
| Tests | 61 | 50 | +11 (Regel auf den Produktionspfad verlegt) |

Bundle: `js/vendor/react/editor.bundle.js` vorher und nachher **201 007 Byte,
SHA-256 `afec773c…1ab2`, bytegleich** (esbuild entfernte die toten Exporte
schon per Tree-Shaking; der Quellcode ist jetzt ehrlich). Keine Source-Map im
Bundle (`build.mjs`, nur `--dev`). AMD-Builds unverändert (keine Änderung an
`amd/src`).

## 3b. Inventar und Delta `c8a15d2` → Endstand 2026120805 (AK1, DoD1)

Gemessen mit den Werkzeugen aus Abschnitt 1 auf `c8a15d2` (aus Git extrahiert)
und auf dem Code-Endstand dieses Strangs (Merge mit `work-0805`, Commit im
Bericht; die anschließenden Dokumentcommits ändern keine gezählte Datei).
Ownership: Bereich je Pfad (`OWNERSHIP` im Werkzeug), Maintainer laut
`.github/CODEOWNERS` (ein Maintainer für alles, [GOVERNANCE.md](../../GOVERNANCE.md)).

### Zählung

| Kategorie | c8a15d2 | Endstand | Bemerkung |
|---|---|---|---|
| PHP-Symbole | 576 | 674 | |
| davon nur von Tests erreicht | 4 | 2 | |
| Templates | 6 | 6 | |
| AMD-Module | 3 | 3 | |
| TS-Module (js/src) | 25 | 26 | |
| TS-Exporte | 66 | 58 | |
| davon nur von Jest importiert (im Modul selbst genutzt) | 6 | 6 | |
| Assets (pix, amd/build, js/vendor/react, styles.css) | 15 | 15 | |
| Exportarten | 16 | 16 | |
| Registrierungen (Services, Rechte, Aufgaben, Hooks, Ereignisse, Subplugins) | 36 | 36 | |
| Sprachstrings (lang/en) | 527 | 567 | |
| Testdateien | 124 | 255 | |
| Werkzeugskripte | 14 | 41 | |
| ohne Ownership | 0 | 0 | |
| unreferenziert (Kandidaten) | 9 | 1 | |

| TS-Modul | Status | importiert von (Produktion) | Exporte (Nutzung) | Ownership |
|---|---|---|---|---|
| `js/src/keys.ts` | reachable | `components/CueRow.tsx`, `components/EditorApp.tsx`, `components/RuleGapControl.tsx` | newKey | Editor (TypeScript/React) |
| `js/src/mount.tsx` | entry | – (Einstieg von build.mjs) | default, mount | Editor (TypeScript/React) |
| `js/src/types.ts` | reachable | `api/service.ts`, `components/CueList.tsx`, `components/CueRow.tsx` … | Answer, Cue, FORMAT_PLAIN, Gap, GapRule, Hint, ImportResult, Media, MountConfig, RuleGapSpan, ServiceTransport, Translator, VersionContent | Editor (TypeScript/React) |
| `js/src/api/service.ts` | reachable | `components/EditorApp.tsx`, `mount.tsx` | ApiClient, toSavePayload (Jest; im Modul genutzt) | Editor (TypeScript/React) |
| `js/src/components/CueList.tsx` | reachable | `components/EditorApp.tsx` | CueList | Editor (TypeScript/React) |
| `js/src/components/CueRow.tsx` | reachable | `components/EditorApp.tsx` | CueRow | Editor (TypeScript/React) |
| `js/src/components/EditorApp.tsx` | reachable | `mount.tsx` | EditorApp | Editor (TypeScript/React) |
| `js/src/components/GapRow.tsx` | reachable | `components/CueRow.tsx` | GapRow | Editor (TypeScript/React) |
| `js/src/components/ImportModal.tsx` | reachable | `components/EditorApp.tsx` | ImportModal | Editor (TypeScript/React) |
| `js/src/components/InlineGaps.tsx` | reachable | `components/CueRow.tsx` | InlineGaps | Editor (TypeScript/React) |
| `js/src/components/Onboarding.tsx` | reachable | `components/EditorApp.tsx` | Onboarding | Editor (TypeScript/React) |
| `js/src/components/RuleGapControl.tsx` | reachable | `components/CueRow.tsx` | RuleGapControl, spansToGaps (Jest; im Modul genutzt) | Editor (TypeScript/React) |
| `js/src/components/TimeField.tsx` | reachable | `components/CueRow.tsx` | TimeField | Editor (TypeScript/React) |
| `js/src/components/Timeline.tsx` | reachable | `components/EditorApp.tsx` | Timeline | Editor (TypeScript/React) |
| `js/src/components/Waveform.tsx` | reachable | `components/Timeline.tsx` | Waveform | Editor (TypeScript/React) |
| `js/src/studio/autosave.ts` | reachable | `components/EditorApp.tsx` | AutosaveController, AutosaveOptions (Signatur), AutosaveState, createAutosave | Editor (TypeScript/React) |
| `js/src/studio/cue-validation.ts` | reachable | `components/CueRow.tsx`, `components/EditorApp.tsx` | CueProblem, findCueProblems (Jest; im Modul genutzt), partitionCues, repairCue | Editor (TypeScript/React) |
| `js/src/studio/format.ts` | reachable | `components/CueList.tsx`, `components/EditorApp.tsx`, `components/GapRow.tsx` … | fillString, formatNumber | Editor (TypeScript/React) |
| `js/src/studio/inline-gaps.ts` | reachable | `components/InlineGaps.tsx` | Segment (Signatur), segmentTranscript | Editor (TypeScript/React) |
| `js/src/studio/mask.ts` | reachable | `components/CueRow.tsx` | GAP_PLACEHOLDER (Jest; im Modul genutzt), maskTranscript | Editor (TypeScript/React) |
| `js/src/studio/mediacheck.ts` | reachable | `components/EditorApp.tsx` | looksLikeAudioFile (Jest; im Modul genutzt), videoTrackUndecodable | Editor (TypeScript/React) |
| `js/src/studio/resync.ts` | reachable | `components/CueRow.tsx` | Span (Signatur), resyncGaps, resyncSpan (Jest; im Modul genutzt) | Editor (TypeScript/React) |
| `js/src/studio/snapping.ts` | reachable | `components/Timeline.tsx`, `components/Waveform.tsx` | msToPercent, pxToMs, snapMs | Editor (TypeScript/React) |
| `js/src/studio/text.ts` | reachable | `components/CueRow.tsx`, `studio/inline-gaps.ts`, `studio/mask.ts` … | codepoints, utf16ToCodepoint | Editor (TypeScript/React) |
| `js/src/studio/time.ts` | reachable | `components/CueList.tsx`, `components/TimeField.tsx` | formatTime, parseTime | Editor (TypeScript/React) |
| `js/src/studio/waveform.ts` | reachable | `components/Waveform.tsx` | extractPeaks, peaksToPolyline | Editor (TypeScript/React) |

| Asset | Erreicht durch | Ownership |
|---|---|---|
| `pix/logo.png` | referenced | Icons |
| `pix/logo.svg` | referenced | Icons |
| `pix/monologo.png` | core: activity icon by file name (pix/monologo.*, pix/icon.*); referenced | Icons |
| `pix/monologo.svg` | core: activity icon by file name (pix/monologo.*, pix/icon.*); referenced | Icons |
| `amd/build/editor.min.js` | generated from amd/src/editor.js (grunt; tools/check_amd_builds.sh); referenced | Player/Editor-Lader (AMD) |
| `amd/build/editor.min.js.map` | generated from amd/src/editor.js (grunt; tools/check_amd_builds.sh) | Player/Editor-Lader (AMD) |
| `amd/build/playback.min.js` | generated from amd/src/playback.js (grunt; tools/check_amd_builds.sh) | Player/Editor-Lader (AMD) |
| `amd/build/playback.min.js.map` | generated from amd/src/playback.js (grunt; tools/check_amd_builds.sh) | Player/Editor-Lader (AMD) |
| `amd/build/player.min.js` | generated from amd/src/player.js (grunt; tools/check_amd_builds.sh); referenced | Player/Editor-Lader (AMD) |
| `amd/build/player.min.js.map` | generated from amd/src/player.js (grunt; tools/check_amd_builds.sh); referenced | Player/Editor-Lader (AMD) |
| `js/vendor/react/LICENSE-react.txt` | referenced | Editor-Bundle (generiert) |
| `js/vendor/react/README.md` | referenced | Editor-Bundle (generiert) |
| `js/vendor/react/editor.bundle.js` | referenced; generated from js/src by build.mjs; loaded by edit.php | Editor-Bundle (generiert) |
| `js/vendor/react/readme_moodle.txt` | referenced | Editor-Bundle (generiert) |
| `styles.css` | core: plugin styles.css is loaded by the theme; referenced | Styles |

| Exportart | Einstieg | erzeugt durch | Schutz |
|---|---|---|---|
| transcript docx (worksheet) | `transcript.php format=docx` | docx_writer::build() | elang_can_export_worksheet() |
| transcript docx (solution) | `transcript.php format=docx solution=1` | docx_writer::build() | elang_can_export_solution() |
| transcript odt (worksheet) | `transcript.php format=odt` | odt_writer::build() | elang_can_export_worksheet() |
| transcript odt (solution) | `transcript.php format=odt solution=1` | odt_writer::build() | elang_can_export_solution() |
| transcript pdf (worksheet) | `transcript.php format=pdf` | core pdf (TCPDF) from transcript_exporter::plain_text() | elang_can_export_worksheet() |
| transcript pdf (solution) | `transcript.php format=pdf solution=1` | core pdf (TCPDF) from transcript_exporter::plain_text() | elang_can_export_solution() |
| transcript txt (worksheet) | `transcript.php format=txt` | transcript_exporter::plain_text() | elang_can_export_worksheet() |
| transcript txt (solution) | `transcript.php format=txt solution=1` | transcript_exporter::plain_text() | elang_can_export_solution() |
| report csv | `report.php dataformat=csv` | core dataformat_csv via attempt_report::export_rows()/export_formatter() | mod/elang:exportreports + report_scope |
| report excel | `report.php dataformat=excel` | core dataformat_excel via attempt_report::export_rows()/export_formatter() | mod/elang:exportreports + report_scope |
| report html | `report.php dataformat=html` | core dataformat_html via attempt_report::export_rows()/export_formatter() | mod/elang:exportreports + report_scope |
| report json | `report.php dataformat=json` | core dataformat_json via attempt_report::export_rows()/export_formatter() | mod/elang:exportreports + report_scope |
| report ods | `report.php dataformat=ods` | core dataformat_ods via attempt_report::export_rows()/export_formatter() | mod/elang:exportreports + report_scope |
| report pdf | `report.php dataformat=pdf` | core dataformat_pdf via attempt_report::export_rows()/export_formatter() | mod/elang:exportreports + report_scope |
| privacy export | `core privacy API` | privacy\provider::export_user_data() | core (tool_dataprivacy) |
| backup (.mbz) | `core backup` | backup/moodle2/backup_elang_stepslib.php | core (moodle/backup:*, userinfo) |

| Mechanismus | Anzahl | Beispiele |
|---|---|---|
| `db/services.php` | 14 | `mod_elang_get_attempt_exercise`, `mod_elang_get_attempt_cues`, `mod_elang_get_attempt_state`, `mod_elang_start_attempt` … |
| `db/access.php` | 10 | `mod/elang:addinstance`, `mod/elang:attempt`, `mod/elang:deleteattempts`, `mod/elang:exportreports` … |
| `db/tasks.php` | 0 | `(file absent: nothing registered)` |
| `db/hooks.php` | 0 | `(file absent: nothing registered)` |
| `db/events.php` | 0 | `(file absent: nothing registered)` |
| `db/messages.php` | 0 | `(file absent: nothing registered)` |
| `db/caches.php` | 0 | `(file absent: nothing registered)` |
| `event (triggered by class)` | 4 | `course_module_instance_list_viewed`, `course_module_viewed`, `v1_decommission_approved`, `v1_migration_approved` |
| `ad-hoc task (queued by class)` | 2 | `migrate_v1_activities_task`, `reconcile_learner_task` |
| `db/subplugins.json` | 1 | `elangscript -> script` |

| Bereich (Ownership) | Einträge |
|---|---|
| Abschluss | 5 |
| Aufgaben | 8 |
| Ausgabe | 24 |
| Autorenwerkzeuge | 8 |
| Bericht | 31 |
| Bewertung | 44 |
| Domäne (Versuche, Versionen, Inhalte) | 134 |
| Editor (TypeScript/React) | 26 |
| Editor-Bundle (generiert) | 4 |
| Einstellungen | 3 |
| Entwicklerwerkzeuge | 55 |
| Ereignisse | 18 |
| Formulare | 8 |
| Icons | 4 |
| Kursübersicht | 4 |
| Medien/Anbieter | 9 |
| Navigation | 4 |
| Player-Einstellungen | 17 |
| Player/Editor-Lader (AMD) | 9 |
| Privacy | 24 |
| Schema/Upgrade/Registrierung | 3 |
| Seiten/Kern-Callbacks | 30 |
| Sicherung/Wiederherstellung | 35 |
| Styles | 1 |
| Subplugins | 2 |
| Templates | 6 |
| Transkript-Export | 22 |
| Untertitel-Import | 10 |
| V1-Migration/-Stilllegung | 96 |
| Webservices | 80 |


### LOC und Bundles

| Kategorie | c8a15d2 | 1092d1e | Delta |
|---|---|---|---|
| PHP (Produktion) (Zeilen ohne Leerzeilen; Dateien 91 → 98) | 16656 | 17929 | +1273 |
| PHP (Tests) (Zeilen ohne Leerzeilen; Dateien 95 → 199) | 20836 | 38498 | +17662 |
| AMD-Quellen (amd/src) (Zeilen ohne Leerzeilen; Dateien 3 → 3) | 1717 | 1830 | +113 |
| TypeScript/React (js/src) (Zeilen ohne Leerzeilen; Dateien 25 → 26) | 3857 | 4005 | +148 |
| TypeScript-Tests (js/tests, Playwright) (Zeilen ohne Leerzeilen; Dateien 21 → 49) | 2922 | 9379 | +6457 |
| Templates (templates/) (Zeilen ohne Leerzeilen; Dateien 6 → 6) | 566 | 576 | +10 |
| Sprachstrings Englisch (lang/en) (Zeilen ohne Leerzeilen; Dateien 1 → 1) | 579 | 626 | +47 |
| Sprachpakete übrige (lang/xx) (Zeilen ohne Leerzeilen; Dateien 27 → 27) | 15239 | 16413 | +1174 |
| Behat-Features (Zeilen ohne Leerzeilen; Dateien 9 → 13) | 991 | 1425 | +434 |
| Englische Strings (Anzahl) | 527 | 567 | +40 |

| Bundle | Bytes c8a15d2 | Bytes 1092d1e | Delta | SHA-256 gleich |
|---|---|---|---|---|
| `amd/build/editor.min.js` | 5483 | 5509 | +26 | nein |
| `amd/build/editor.min.js.map` | 11110 | 11755 | +645 | nein |
| `amd/build/playback.min.js` | 927 | 927 | +0 | ja |
| `amd/build/playback.min.js.map` | 6149 | 6149 | +0 | ja |
| `amd/build/player.min.js` | 24270 | 24860 | +590 | nein |
| `amd/build/player.min.js.map` | 82259 | 87799 | +5540 | nein |
| `js/vendor/react/editor.bundle.js` | 200957 | 202273 | +1316 | nein |

Die Zuwächse sind fachlich (Runden 0804/0805: #36/#37/#43/#47/#52 u. a.), keine
Bereinigung; es gibt keine Löschquote. Bundles: `editor.bundle.js` und die
AMD-Builds sind neu gebaut, weil sich ihre Quellen geändert haben
(#43/#53); Reproduzierbarkeit prüft `.github/scripts/check-reproducible-build.sh`
bzw. `tools/check_amd_builds.sh`. Keine Source-Map im React-Bundle; die
AMD-`.map`-Dateien gehören zu Moodles Grunt-Ausgabe.

### Entfernt zwischen `c8a15d2` und Endstand, je mit Regressionstest

Aus dem Vergleich beider Inventare (keine gelöschten Dateien):

| Entfernt | Wohin / warum | Regressionstest |
|---|---|---|
| `attempt_manager::get_best_score()` | tot (Abschnitt 4) | `lib_test::test_update_grades_takes_the_best_finished_attempt_only` |
| `answer_evaluator::is_valid_regex()` | tot (Abschnitt 4) | `answer_evaluator_test::test_matching_regex_variant_is_treated_as_exact`, `regex_matching_test::test_patterns_match_characters` |
| `v1_decommissioner::blockers()`, `examples()`, `orphan_rows()`, `snapshot_digest()`, `BLOCKER_EXAMPLES` | nach `v1_decommission_blockers` bzw. `v1_manifest` verschoben (#37, eine Autorität für Blocker und Manifest) | `v1_decommission_blockers_test::test_unclassified_legacy_rows_block`, `test_orphan_legacy_rows_are_not_unclassified_activities`, `v1_decommissioner_test::test_a_stale_approval_postpones_the_run` |
| `v1_lifecycle::classify()`, `initial_state()`, `take_over_signoff()` | nach `v1_classifier` verschoben (#36) | `v1_lifecycle_test::test_native_and_pending_rows`, `test_a_migration_without_sign_off_waits_for_review` |
| `attempt_report::STATES`, `attempt_report::clean_filters()` | nach `report_filters::clean()` (eine Filterprüfung für Seite und Export) | `attempt_report_test::test_unknown_filter_values_are_discarded`, `attempt_report_filters_test::test_date_and_number_filters` |
| `report.php`: Konstanten `ELANG_FILTER_PARAMS`, `ELANG_REPORT_PERPAGE` | als Variablen (`$filterparams`, `$perpage`; Coverage-Grund im Kommentar der Seite) | `page_access_matrix_test::test_page#report.php teacher`, Behat `report.feature` |
| TS-Exporte `cueWarning`, `CueProblemCode`, `GapSegment`, `InvalidGapSegment`, `TextSegment`, `codepointLength`, `codepointSlice`, `ImportedCue`, `ImportedGap`, `ProviderOption` | Sichtbarkeit verengt bzw. tot (Abschnitt 4) | Jest (`npm test`), knip, `tsc` |
| Strings `editcontent`, `export_pdf`, `exporttranscript`, `report_result`, `report_result_none`, `report_transcript` | unbenutzt (Abschnitt 4) | `lang_strings_test` |

Verbleibende „nur von Tests erreichte“ Symbole: `v1_signoff::is_approved()`,
`count_pending_approval()` (Begründung Abschnitt 4).

## 4. Entfernt (AK2), mit Begründung

| Was | Wo | Beleg „tot" | Ersatz / Test |
|---|---|---|---|
| `attempt_manager::get_best_score()` | `classes/local/domain/attempt_manager.php` | nur von drei Tests aufgerufen; der Docblock behauptete, `elang_update_grades()` nutze sie — tatsächlich rechnet `lib.php` mit einer gruppierten Abfrage je Block | Regel (bester **beendeter** Versuch, nicht der letzte; offener Versuch zählt nicht) jetzt am echten Pfad: `lib_test::test_update_grades_takes_the_best_finished_attempt_only`; veralteter Kommentar in `lib.php` korrigiert |
| `answer_evaluator::is_valid_regex()` | `classes/local/grading/answer_evaluator.php` | nur von einem Test aufgerufen; der Docblock nannte die Autorenschicht als Aufrufer — `content_validator` ruft direkt `regex_problem()` | Test prüft `regex_problem()` (`REGEX_OK`/`REGEX_INVALID`) |
| `codepointSlice()` | `js/src/studio/text.ts` | knip: kein Import, auch nicht aus Tests | – |
| `export` von `codepointLength`, `cueWarning`, `CueProblemCode`, `TextSegment`, `GapSegment`, `InvalidGapSegment`, `ImportedGap`, `ImportedCue`, `ProviderOption`, Playwright `USER`/`PASS` | `js/src/…`, `tests/playwright/tests/helpers.ts` | knip: nur dateiintern genutzt | Sichtbarkeit verengt, Verhalten gleich |
| Strings `editcontent`, `export_pdf`, `exporttranscript`, `report_result`, `report_result_none`, `report_transcript` | `lang/*/elang.php` (alle Pakete, Ausnahme vom Sprachpaketverbot laut Auftrag) | weder wörtlich noch zusammengesetzt erreichbar; `mod_elang_editcontent`/`mod_elang_exporttranscript` sind Navigationsschlüssel, keine String-IDs; `report_` erzeugt nur die sieben sortierbaren Spalten | `lang_strings_test` (Pakete gleich Englisch) |

Nicht entfernt, begründet:

| Kandidat | Grund |
|---|---|
| `v1_signoff::is_approved()`, `v1_signoff::count_pending_approval()` (nur von Tests erreicht) | Test-Orakel der abgenommenen #36-Sign-off-Nachweise; Entfernen hieße abgenommene Belege umschreiben, ohne Laufzeitgewinn |
| `tools/cleanup_stale.sh` mit Pfaden längst gelöschter Dateien | Zweck des Skripts: alte Arbeitskopien aufräumen ([scripts-inventory.md](scripts-inventory.md)) |
| React-Kompatibilitätspfade (`window.mod_elang_editor`-Global, `mount`-Default-Export) | Ladeweg von `edit.php`/`amd/src/editor.js`; kein Kompatibilitätsumbau ohne Anlass |
| Historische Pfade in `docs/materials`, `docs/sessions`, `CHANGELOG.md` | Historie, kein Code |

## 5. DRY nur bei identischer Invariante (AK3)

| Invariante | vorher | nachher |
|---|---|---|
| Produktions-Verdrahtung des Versuchsmanagers (Auswerter mit allen installierten `elangscript`-Subplugins, Standard-Sperrzeit, kein Beobachter) | dreimal ausgeschrieben: `attempt_helper`, `report.php`, `reconcile_learner_task` | `attempt_manager::create()` |
| Medienfelder einer Version in der Webservice-Antwort (`null` → `''`/`0`) | zweimal: `get_version_content`, `set_draft_media` (phpcpd-Fund) | `authoring_helper::media_fields()` |
| Löschreihenfolge eines Cue-Teilbaums (Varianten, Hinweise, Lücken, Cues) | zweimal: `delete_cues_by_key`, `delete_version_content` (phpcpd-Fund) | `version_manager::delete_cues()` |

Serverautorität bleibt unverändert (Prüfungen weiterhin in den Helfern der
Webservices); keine Zusammenlegung von Prüfungen, die nur ähnlich aussehen.
phpcpd danach: `No clones found`.

## 6. Regression (DoD2)

Fokussiert über den Sperr-Wrapper (die Gesamtmatrix läuft zentral beim
Freeze); Rohlogs im Nachweisordner `sec/`:

| Lauf | Umfang | Log |
|---|---|---|
| PHPUnit 4.5/PG und 5.3/PG | betroffene Klassen und Webservices, Sicherheitsvertrag, Privacy, Bericht/Export, Versuchs- und Versionsmanager, Nebenläufigkeit, Wiederherstellung, V1-Migration/-Stilllegung, Sprachpakete, Navigation (529 Tests) | `phpunit45_final.log`, `phpunit53_final.log` |
| Behat 4.5 | Bericht und Gruppen-Export (`report.feature`, `report_groups.feature`) | `behat45_report_groups.log` |
| Jest, Bundle, ESLint, phpcpd, PHPMD, PHPCS, PHPCompatibility | 101 Jest-Tests; Bundle-Neubau bytegleich; Kern-ESLint auf `amd/src`; keine Kopien; PHPMD ohne neue Baseline | `static_checks_sec.log` |
| Tot-Code-Scan | `tools/dead_code_scan.sh` | `dead_code_scan_after.log` |

Erwartete Abweichungen auf diesem Zweig, bis integriert wird: siehe
Rücklieferung (neue englische Strings vor der zentralen Übersetzung;
`set_draft_media` noch ohne gebündeltes `files` aus dem Integrationszweig).

## 7. Ausnahmen und Unterdrückungen (AK4)

Erzeugt mit `python3 -I tools/suppression_inventory.py . --rows` und von
`tools/dead_code_scan.sh` (CI) mit `--check` geprüft: jede Unterdrückung und
jede Analyseausnahme im Repository hat genau eine Zeile mit eigener
Begründung; eine neue ohne Zeile, eine Zeile ohne Begründung und eine
veraltete Zeile lassen den Scan scheitern. „(im Code)“ übernimmt die
Begründung, die direkt an der Ausnahme steht. Die ID enthält keine
Zeilennummer (`#n` zählt Wiederholungen derselben Regel in einer Datei).
Coverage-Ausschlüsse stehen mit Grund in `tests/coverage/gate.json` und
[coverage.md](coverage.md) und werden nur referenziert.

Behoben statt begründet (diese Runde): unbenutzte Variablen/`global $DB` in
fünf Testdateien, zu lange Variablennamen in `version_manager_test` und
`provider_test`, der Kurzname `report_scope_test::cm()` (jetzt
`course_module()`), und ein veralteter Baseline-Eintrag
(`LongVariable` in `v1_decommissioner.php`) — neun Baseline-Einträge weniger
(111 → 102).

| ID | Art | Begründung |
|---|---|---|
| `python:.github/scripts/check-support-matrix.py:nocover` | python | (im Code) reported, never silently passed. |
| `shellcheck:.github/scripts/test-load-site.sh:SC2015` | shellcheck | (im Code) good() and bad() always return 0: "A && good // bad" is a safe if/else here |
| `shellcheck:.github/scripts/test-load-site.sh:SC2086` | shellcheck | (im Code) $sub is the subcommand with its arguments ("ingest-seed FILE"): split on purpose. |
| `shellcheck:.github/scripts/test-support-matrix.sh:SC2016,SC2001` | shellcheck | (im Code) the sed expressions are literal PHP source (single quotes on purpose); sed prefixes multi-line output |
| `shellcheck:.github/scripts/test-support-matrix.sh:SC2086` | shellcheck | (im Code) $ok ist absichtlich eine Liste von NEED=RESULT-Wörtern und wird wortgetrennt an simulate übergeben; Wert ist im Skript fest definiert. |
| `shellcheck:.github/scripts/test-plugin-layout.sh:SC2016,SC2001` | shellcheck | (im Code) PHP-/sed-Text steht absichtlich in einfachen Anführungszeichen (keine Expansion gewünscht); sed rückt mehrzeilige Ausgaben ein. |
| `shellcheck:.github/scripts/test-release-zip.sh:SC2016,SC2001` | shellcheck | (im Code) wie test-plugin-layout.sh: wörtlicher Text in einfachen Anführungszeichen, sed rückt Ausgaben ein. |
| `shellcheck:.github/scripts/test-web-exposure.sh:SC2016,SC2001` | shellcheck | (im Code) wie test-release-zip.sh: PHP-Text in einfachen Anführungszeichen, sed rückt Ausgaben ein. |
| `shellcheck:.github/workflows/migration-v1.yml:SC2086` | shellcheck | $PHP_LEGACY_FLAGS enthält absichtlich mehrere -d-Optionen und muss wortgetrennt werden; Wert ist im Workflow fest definiert, keine Eingabe. |
| `shellcheck:.github/workflows/migration-v1.yml:SC2086#2` | shellcheck | wie oben (zweiter php-Aufruf mit $PHP_LEGACY_FLAGS). |
| `coverage-inline:js/src/components/CueRow.tsx:if` | coverage-inline | (im Code) Unreachable: the button is rendered together with the textarea, so the ref is attached whenever it can be pressed (docs/dev/coverage.md). |
| `eslint:js/src/components/EditorApp.tsx:react-hooks/exhaustive-deps` | eslint | (im Code) The api client is fixed for the lifetime of the mount. |
| `eslint:js/src/components/EditorApp.tsx:react-hooks/exhaustive-deps#2` | eslint | Autosave-Controller wird einmal je Mount erzeugt (Kommentar darüber); save liest den aktuellen Zustand über Refs, eine Neuanlage bei jeder Änderung würde ausstehende Speicherungen verwerfen. |
| `coverage-inline:js/src/components/EditorApp.tsx:next` | coverage-inline | (im Code) The fallback is unreachable: the controller is created by an effect that runs before any button can be pressed (docs/dev/coverage.md). |
| `coverage-inline:js/src/components/EditorApp.tsx:next#2` | coverage-inline | (im Code) The fallback is unreachable: the controller is created by an effect that runs before any button can be pressed (docs/dev/coverage.md). |
| `coverage-inline:js/src/components/EditorApp.tsx:if` | coverage-inline | (im Code) Unreachable: only called for the open cue, taken from the same render's list that cuesRef holds (docs/dev/coverage.md). |
| `coverage-inline:js/src/components/EditorApp.tsx:if#2` | coverage-inline | (im Code) Unreachable from the UI: the repair button belongs to the open cue, and no event can remove it in the same batch (docs/dev/coverage.md). |
| `coverage-inline:js/src/components/ImportModal.tsx:next` | coverage-inline | (im Code) listener removed before unmount (docs/dev/coverage.md) |
| `coverage-inline:js/src/components/ImportModal.tsx:if` | coverage-inline | (im Code) Unreachable: the check button is disabled for empty text (docs/dev/coverage.md). |
| `coverage-inline:js/src/components/ImportModal.tsx:if#2` | coverage-inline | (im Code) Unreachable: both apply buttons are disabled until a check succeeded (docs/dev/coverage.md). |
| `coverage-inline:js/src/components/RuleGapControl.tsx:if` | coverage-inline | (im Code) Unreachable: the apply button is only rendered while a result is pending (docs/dev/coverage.md). |
| `coverage-inline:js/src/components/Timeline.tsx:if` | coverage-inline | (im Code) Unreachable: the handles are children of the strip, so its ref is attached while they receive events (docs/dev/coverage.md). |
| `eslint:js/tests/support/amd.ts:@typescript-eslint/no-var-requires` | eslint | Jest-Hilfe lädt AMD-Quellen über literale require()-Pfade, damit Jests Abhängigkeitsgraph (und Strykers findRelatedTests) die Tests zuordnet (Kommentar darüber). |
| `eslint:js/tests/support/amd.ts:@typescript-eslint/no-var-requires#2` | eslint | wie oben, innerhalb jest.isolateModules() (frische Moodle-Doubles je Laden). |
| `eslint:js/tests/support/core/str.ts:camelcase` | eslint | (im Code) Moodle exports the legacy snake_case name as well; editor.js uses it. A function of its own, not an alias: an alias is the same export twice. |
| `phpcs:tests/coverage/branch_include.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) Runs before Moodle: no config.php, no MOODLE_INTERNAL. |
| `phpcs:tests/coverage/branch_include.php:moodle.NamingConventions.ValidFunctionName.LowercaseMethod` | phpcs | (im Code) Runs before Moodle: no config.php, no MOODLE_INTERNAL. |
| `phpcs:tests/coverage/branch_probe.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) Loaded before Moodle by instrumented files: no config.php, no MOODLE_INTERNAL. |
| `phpcs:tests/coverage/branches.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) Runs on its own, without Moodle: there is no config.php to include. |
| `phpcs:tests/coverage/branches.php:moodle.NamingConventions.ValidFunctionName.LowercaseMethod` | phpcs | (im Code) Runs on its own, without Moodle: there is no config.php to include. phpcs:disable moodle.Files.MoodleInternal.MoodleInternalGlobalState The visitor methods enterNode()/leaveNode() are named by nikic/php-parser. |
| `phpcs:tests/coverage/cli_launcher.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) Runs before Moodle: the script it starts includes config.php itself. |
| `python:tests/coverage/collect.py:E402` | python | (im Code) (same directory; data-only helpers) |
| `phpcs:tests/coverage/infection_bootstrap.php:moodle.Files.RequireLogin.Missing` | phpcs | Bootstrap des Infection-Prozesses (nur Klassenlader, ABORT_AFTER_CONFIG), keine Webseite; nicht im Release (Dateikopf). |
| `phpcs:tests/coverage/infection_bootstrap.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | wie oben: lädt config.php selbst, MOODLE_INTERNAL gibt es vorher nicht. |
| `phpcs:tests/coverage/merge.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) Runs on its own, without Moodle: there is no config.php to include. |
| `phpcs:tests/coverage/prepend.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) No MOODLE_INTERNAL check: this runs before Moodle is loaded, and it is not reachable as a page — it is only ever named in a php.ini setting. |
| `phpcs:tests/load/bench.php:PHPCompatibility.FunctionUse.NewFunctions.memory_reset_peak_usageFound` | phpcs | (im Code) guarded above. |
| `python:tests/load/stub_moodle.py:N802` | python | (im Code) - http.server API |
| `python:tests/load/stub_moodle.py:N802#2` | python | (im Code) - http.server API |
| `phpcs:tools/i18n_scan.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | Eigenständiges Entwicklerwerkzeug ohne Moodle-Bootstrap; nicht im Release (export-ignore), weist einen Webaufruf ab (Kopf der Datei). |
| `phpcs:tools/mustache_check.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | wie i18n_scan.php: eigenständiges CLI-Werkzeug, nicht im Release, Webaufruf abgewiesen. |
| `phpcs:cli/migrate_v1.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Produkt-CLI. |
| `phpcs:cli/decommission_v1.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Produkt-CLI. |
| `phpcs:tests/fixtures/authoring_operation.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Kindprozess eines Nebenläufigkeitstests. |
| `phpcs:tests/fixtures/hold_learner_lock.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Kindprozess eines Nebenläufigkeitstests. |
| `phpcs:tests/fixtures/learner_operation.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Kindprozess eines Nebenläufigkeitstests. |
| `phpcs:tests/fixtures/v1_operation.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Kindprozess eines Nebenläufigkeitstests. |
| `phpcs:tests/load/bench.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Leistungsmessung, nur Checkout. |
| `phpcs:tests/load/seed_large.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Lasttest-Daten, nur Checkout. |
| `phpcs:tests/migration/assert_v2.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Migrationslauf, nur Checkout. |
| `phpcs:tests/migration/seed_v1.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Migrationslauf, nur Checkout. |
| `phpcs:tests/playwright/seed.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | (im Code) SAPI-Sperre als erste Anweisung, vor `config.php` (#60); die Regel erwartet dort `config.php`. Playwright-Daten, nur Checkout. |
| `phpcs:tools/web_exposure.php:moodle.Files.MoodleInternal.MoodleInternalGlobalState` | phpcs | wie i18n_scan.php: eigenständiges CLI-Werkzeug, nicht im Release, Webaufruf abgewiesen. |
| `phpcs:tools/web_exposure.php:moodle.NamingConventions.ValidVariableName.VariableNameUnderscore` | phpcs | (im Code) `$http_response_header` ist der von PHP vorgegebene Name. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:WeightedMethodCount` | phpmd-baseline | Wiederherstellungsschritt: je Tabelle ein process_*-Pfad (Kern-API restore_activity_structure_step) plus Validierung jeder Version; die Summe der Komplexität folgt der Zahl der Tabellen. Getestet: restore_test, restore_integrity_test, restore_malformed_test, restore_scale_test. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:CyclomaticComplexity:process_elang_version` | phpmd-baseline | Version: Statusabbildung, ID-Mapping, Inhalts-/Medienprüfung (content_validator, media_policy) vor dem Einfügen; jede Verzweigung ist eine Abweisungsregel aus TB9. restore_integrity_test, restore_malformed_test. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:CyclomaticComplexity:process_elang_gap` | phpmd-baseline | Lücke: Mapping auf Cue, Offsets/Algorithmus prüfen, ungültige verwerfen; Regeln aus TB9, je Regel ein Fall in restore_malformed_test. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:CyclomaticComplexity:process_elang_gaphint` | phpmd-baseline | Hinweis: Mapping auf Lücke, Typ/Stufe prüfen, verwaiste verwerfen; restore_malformed_test. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:CyclomaticComplexity:process_elang_attempt` | phpmd-baseline | Versuch: nur mit userinfo, Person und Version gemappt, Version derselben Aktivität, sonst verworfen (#45); restore_test::test_restore_does_not_reassign_an_unmapped_user_id, restore_integrity_test. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:CyclomaticComplexity:process_elang_response` | phpmd-baseline | Antwort: Versuch und Lücke gemappt und konsistent, sonst verworfen; restore_integrity_test. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:CyclomaticComplexity:after_execute` | phpmd-baseline | Nach dem Restore: Zeiger (currentversionid), Dateien, Noten in einer Reihenfolge, die der Kern vorgibt (Dateien erst nach Struktur); restore_test, backup_links_test. |
| `phpmd-baseline:backup/moodle2/restore_elang_stepslib.php:NpathComplexity:after_execute` | phpmd-baseline | wie CyclomaticComplexity after_execute: unabhängige Nachbearbeitungen hintereinander (Pfadzahl multipliziert sich), jede einzeln getestet. |
| `phpmd-baseline:classes/external/preview_import.php:BooleanArgumentFlag` | phpmd-baseline | Webservice-Parameter parsegaps ist Teil des öffentlichen Vertrags (external-interfaces.md, #56); ein zweiter Webservice nur für den Schalter wäre eine Schnittstellenänderung ohne Nutzen. |
| `phpmd-baseline:classes/local/domain/attempt_manager.php:WeightedMethodCount` | phpmd-baseline | Domänenfassade der Versuche (Start, Antwort, Hinweis, Ende, Löschen, Abgleich) unter einer Lernendensperre; die Methoden teilen Sperr- und Projektionslogik (#42). Aufteilen würde die Sperrdisziplin über Klassen verteilen. attempt_manager_test, attempt_lock_test, attempt_interleaving_test. |
| `phpmd-baseline:classes/local/domain/attempt_manager.php:CyclomaticComplexity:submit_response` | phpmd-baseline | Antwort speichern: Eigentum, Zustand, Lücke der Versuchsversion, expectedtries, Länge, Bewertung — jede Bedingung ist eine Sicherheits- oder Konsistenzregel (TB1). submit_response_test, security_contract_test. |
| `phpmd-baseline:classes/local/domain/attempt_manager.php:CyclomaticComplexity:request_hint` | phpmd-baseline | Hinweis: dieselben Wächter wie submit_response plus expectedlevel/Stufenfolge; request_hint_test. |
| `phpmd-baseline:classes/local/domain/attempt_manager.php:CyclomaticComplexity:recalculate_attempt_aggregates` | phpmd-baseline | Zähler eines Versuchs aus den Antworten (beantwortet, korrekt, exakt, mit Hinweis, Punkte) in einem Durchlauf; je Zähler eine Bedingung. attempt_manager_test. |
| `phpmd-baseline:classes/local/domain/attempt_manager.php:NpathComplexity:recalculate_attempt_aggregates` | phpmd-baseline | wie Cyclomatic recalculate_attempt_aggregates: unabhängige Zähler je Antwort multiplizieren die Pfade, die Logik ist linear. |
| `phpmd-baseline:classes/local/domain/content_validator.php:WeightedMethodCount` | phpmd-baseline | Ein Validator für alle Schreibwege (Webservices, Restore, Migration): eine Regel je Feld/Grenze (content-limits.md); Bündelung ist gewollt, damit kein Weg eine Regel auslässt. content_validator_test, content_validator_shapes_test. |
| `phpmd-baseline:classes/local/domain/content_validator.php:CyclomaticComplexity:assert_storable` | phpmd-baseline | assert_storable prüft jedes Inhaltsfeld nacheinander (UTF-8, Länge, Offsets, Enums, Zählgrenzen); lineare Kette unabhängiger Prüfungen. content_validator_test, validator_masker_edges_test. |
| `phpmd-baseline:classes/local/domain/content_validator.php:NpathComplexity:assert_storable` | phpmd-baseline | wie Cyclomatic assert_storable; NPath entsteht durch die Multiplikation unabhängiger if-Prüfungen, nicht durch verschachtelte Logik. |
| `phpmd-baseline:classes/local/domain/content_validator.php:LongMethod:assert_storable` | phpmd-baseline | wie oben: die Liste der Feldregeln an einer Stelle ist lesbarer als über Hilfsmethoden verteilt; jede Regel hat einen eigenen Testfall. |
| `phpmd-baseline:classes/local/domain/media_policy.php:WeightedMethodCount` | phpmd-baseline | Medienrichtlinie (URL, Anbieter, Datei, Auslieferung) als eine Autorität für Speichern und Ausliefern (media-policy.md); media_policy_test, media_policy_boundaries_test, media_policy_inputs_test, media_policy_stored_test. |
| `phpmd-baseline:classes/local/domain/media_policy.php:CyclomaticComplexity:is_http_url` | phpmd-baseline | URL-Prüfung: Schema, Host, Zugangsdaten, Steuerzeichen, Länge — je Ablehnungsgrund eine Bedingung (TB2). media_policy_inputs_test. |
| `phpmd-baseline:classes/local/domain/media_policy.php:CyclomaticComplexity:normalise` | phpmd-baseline | Normalisierung je Medienart (Datei, URL, Anbieter, keins) mit Typprüfung; media_policy_test. |
| `phpmd-baseline:classes/local/domain/media_policy.php:NpathComplexity:normalise` | phpmd-baseline | wie Cyclomatic normalise. |
| `phpmd-baseline:classes/local/domain/media_policy.php:CyclomaticComplexity:assert_version_media` | phpmd-baseline | Prüft die gespeicherten Medienfelder einer Version vor Veröffentlichung/Restore auf alle Medienarten; media_policy_stored_test. |
| `phpmd-baseline:classes/local/domain/media_policy.php:NpathComplexity:assert_version_media` | phpmd-baseline | wie Cyclomatic assert_version_media. |
| `phpmd-baseline:classes/local/domain/version_manager.php:LongClass` | phpmd-baseline | Versionsverwaltung (Entwurf, Revision, Veröffentlichung, Medien, Kopie, Löschen) unter dem Aktivitäts-Lock (#43); Lock- und Revisionsregeln an einer Stelle. Aufteilen ist für eine eigene Runde vorgemerkt, nicht im Release-Stand. version_manager_test, version_revision_test, media_revision_test. |
| `phpmd-baseline:classes/local/domain/version_manager.php:WeightedMethodCount` | phpmd-baseline | wie LongClass version_manager. |
| `phpmd-baseline:classes/local/domain/version_manager.php:CyclomaticComplexity:compute_content_hash` | phpmd-baseline | Kanonisches JSON aller Inhaltsfelder (Cues, Lücken, Varianten, Hinweise, Medien) für den Inhaltsdigest; jedes optionale Feld eine Bedingung. version_manager_content_test. |
| `phpmd-baseline:classes/local/domain/version_manager.php:NpathComplexity:compute_content_hash` | phpmd-baseline | wie Cyclomatic compute_content_hash. |
| `phpmd-baseline:classes/local/domain/version_manager.php:LongMethod:compute_content_hash` | phpmd-baseline | wie Cyclomatic compute_content_hash: die vollständige Feldliste an einer Stelle hält den Digest prüfbar. |
| `phpmd-baseline:classes/local/domain/version_manager.php:CyclomaticComplexity:copy_version_content` | phpmd-baseline | Kopie einer Version (Cues, Lücken, Varianten, Hinweise, Dateien) mit ID-Abbildung; version_manager_test. |
| `phpmd-baseline:classes/local/domain/version_validator.php:CyclomaticComplexity:validate` | phpmd-baseline | Veröffentlichbarkeit: alle Regeln (Medium, Cues, Lücken, Zeiten, Überlappung) als eine Prüfliste mit Befunden; version_validator_test. |
| `phpmd-baseline:classes/local/domain/version_validator.php:NpathComplexity:validate` | phpmd-baseline | wie Cyclomatic validate. |
| `phpmd-baseline:classes/local/domain/version_validator.php:LongMethod:validate` | phpmd-baseline | wie Cyclomatic validate. |
| `phpmd-baseline:classes/local/export/transcript_exporter.php:BooleanArgumentFlag` | phpmd-baseline | $masked unterscheidet Arbeitsblatt und Lösung bei identischem Aufbau; zwei Methoden würden denselben Text doppelt erzeugen. transcript_exporter_test, export_disclosure_test. |
| `phpmd-baseline:classes/local/grading/answer_evaluator.php:WeightedMethodCount` | phpmd-baseline | Bewertung (exakt, Jaro, Wort, Regex mit Budget, Skript-Subplugins); answer_evaluator_test, grading_budget_test, regex_budget_test. |
| `phpmd-baseline:classes/local/grading/answer_evaluator.php:CyclomaticComplexity:jaro_similarity` | phpmd-baseline | Standardalgorithmus Jaro (Matching-Fenster, Transpositionen); jaro_similarity_test. |
| `phpmd-baseline:classes/local/grading/answer_evaluator.php:NpathComplexity:jaro_similarity` | phpmd-baseline | wie Cyclomatic jaro_similarity. |
| `phpmd-baseline:classes/local/import/subtitle_parser.php:CyclomaticComplexity:parse` | phpmd-baseline | Untertitel-Parser (WebVTT/SRT) als Zustandsautomat mit Grenzen (2 MiB, 4000 Cues, 5000 Zeichen); subtitle_parser_test, subtitle_timing_test. |
| `phpmd-baseline:classes/local/import/subtitle_parser.php:NpathComplexity:parse` | phpmd-baseline | wie Cyclomatic parse. |
| `phpmd-baseline:classes/local/import/subtitle_parser.php:LongMethod:parse` | phpmd-baseline | wie Cyclomatic parse. |
| `phpmd-baseline:classes/local/migration/v1_migrator.php:CyclomaticComplexity:migrate_learners` | phpmd-baseline | V1-Lernendenstand je Cue/Lücke übernehmen mit Fallunterscheidung kaputter Altdaten; abgenommener Migrationspfad (#36), Änderungen nur im Strang mig. v1_migrator_test, v1_migrator_edges_test, Golden Master. |
| `phpmd-baseline:classes/local/migration/v1_migrator.php:NpathComplexity:migrate_learners` | phpmd-baseline | wie Cyclomatic migrate_learners. |
| `phpmd-baseline:classes/local/migration/v1_migrator.php:LongMethod:migrate_learners` | phpmd-baseline | wie Cyclomatic migrate_learners. |
| `phpmd-baseline:classes/local/migration/v1_verifier.php:LongVariable` | phpmd-baseline | $expectedjarothreshold, $expectedresponsesperuser: sprechende Namen der Verifikationsbefunde; V1-Verifikation ist abgenommen (#36) und wird nur im Strang mig geändert. |
| `phpmd-baseline:classes/local/migration/v1_verifier.php:CyclomaticComplexity:verify_cues_and_gaps` | phpmd-baseline | Vergleich V1 ↔ V2 je Cue und Lücke mit einem Befund je Abweichungsart; v1_verifier_test, v1_verifier_findings_test. |
| `phpmd-baseline:classes/local/migration/v1_verifier.php:NpathComplexity:verify_cues_and_gaps` | phpmd-baseline | wie Cyclomatic verify_cues_and_gaps. |
| `phpmd-baseline:classes/local/migration/v1_verifier.php:LongMethod:verify_cues_and_gaps` | phpmd-baseline | wie Cyclomatic verify_cues_and_gaps. |
| `phpmd-baseline:classes/local/migration/v1_verifier.php:UnusedFormalParameter` | phpmd-baseline | $elangid in verify_cues_and_gaps(): einheitliche Signatur aller verify_*-Schritte, die der Verifier in einer Liste aufruft. |
| `phpmd-baseline:classes/local/migration/v1_verifier.php:CyclomaticComplexity:verify_learners` | phpmd-baseline | Lernendenstand V1 ↔ V2 (Anzahl, Antworten je Person) mit je einem Befund; v1_verifier_test. |
| `phpmd-baseline:classes/local/report/attempt_report.php:CyclomaticComplexity:detail` | phpmd-baseline | Versuchsdetail: Cues, Lücken, Antworten, Hinweise, Zustände zusammenführen (gelöschte Person, fehlende Antwort); attempt_report_test, attempt_detail_test. |
| `phpmd-baseline:classes/local/report/attempt_report.php:NpathComplexity:detail` | phpmd-baseline | wie Cyclomatic detail. |
| `phpmd-baseline:classes/output/attempt_detail.php:UnusedFormalParameter` | phpmd-baseline | $output in export_for_template(renderer_base $output): von Moodles templatable-Schnittstelle vorgegeben. |
| `phpmd-baseline:classes/output/media_page.php:UnusedFormalParameter` | phpmd-baseline | $output in export_for_template(): templatable-Schnittstelle. |
| `phpmd-baseline:classes/output/transcript_page.php:UnusedFormalParameter` | phpmd-baseline | $output in export_for_template(): templatable-Schnittstelle. |
| `phpmd-baseline:classes/privacy/provider.php:CyclomaticComplexity:export_user_data` | phpmd-baseline | Export je Kontext: Versuche, Antworten, Autorenschaft, Sign-off, V1-Fortschritt, Stilllegungsfreigabe — je Datenart eine Bedingung (privacy-matrix.md); provider_test, personal_data_inventory_test. |
| `phpmd-baseline:classes/privacy/provider.php:NpathComplexity:export_user_data` | phpmd-baseline | wie Cyclomatic export_user_data. |
| `phpmd-baseline:db/upgrade.php:CyclomaticComplexity` | phpmd-baseline | xmldb_elang_upgrade(): ein if-Block je Upgrade-Savepoint ist Moodles vorgeschriebene Form; die Zahl wächst mit jeder Version. upgrade_test, upgrade_resume_test, schema_convergence_test (Strang mig). |
| `phpmd-baseline:db/upgrade.php:NpathComplexity` | phpmd-baseline | wie Cyclomatic xmldb_elang_upgrade (unabhängige Savepoint-Blöcke). |
| `phpmd-baseline:db/upgrade.php:LongMethod` | phpmd-baseline | wie Cyclomatic xmldb_elang_upgrade. |
| `phpmd-baseline:lib.php:CyclomaticComplexity` | phpmd-baseline | elang_supports() (ein case je FEATURE_*-Konstante, Kernvertrag) und elang_update_grades() (alle/eine Person, Skala/Punkte/keine); lib_test::test_declared_features, test_update_grades_*. |
| `phpmd-baseline:lib.php:UnusedFormalParameter` | phpmd-baseline | Kern-Callbacks mit festen Signaturen: elang_reset_course_form_definition($mform)/…_defaults, elang_get_coursemodule_info, elang_get_file_areas($course, $cm, $context); der Kern ruft sie mit diesen Argumenten. |
| `phpmd-baseline:lib.php:NpathComplexity` | phpmd-baseline | elang_update_grades(): Kombination aus Person/alle und Bewertungsart; lib_test::test_bulk_grade_rebuild_covers_every_learner_across_chunks u. a. |
| `phpmd-baseline:lib.php:BooleanArgumentFlag` | phpmd-baseline | elang_update_grades($elang, $userid, $nullifnone): Signatur vom Kern vorgegeben (grade_update_mod_grades). |
| `phpmd-baseline:mod_form.php:CyclomaticComplexity:validation` | phpmd-baseline | Formularvalidierung: eine Regel je Einstellung (Versuche, Lösungsfreigabe, Abschluss, Sprache); mod_form_test::test_validation_refuses_values_the_activity_could_not_use. |
| `phpmd-baseline:tests/backup/restore_integrity_test.php:CouplingBetweenObjects` | phpmd-baseline | Kopplung 27: Vertrags-/Integrationstest über viele Kernklassen (Dispatcher, Restore, Privacy-API) — gerade das ist sein Zweck. |
| `phpmd-baseline:tests/backup/restore_test.php:BooleanArgumentFlag` | phpmd-baseline | Helfer backup_and_restore($userinfo): genau der Schalter der Sicherung, um beide Varianten identisch zu bauen. |
| `phpmd-baseline:tests/behat/behat_mod_elang.php:TooManyPublicMethods` | phpmd-baseline | 21 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/behat/behat_mod_elang.php:WeightedMethodCount` | phpmd-baseline | Behat-Kontext: 21 Schrittdefinitionen (öffentlich, von Behat nach Annotation gefunden) samt Prüflogik der Exporte. |
| `phpmd-baseline:tests/behat/behat_mod_elang.php:CyclomaticComplexity:the_elang_report_spreadsheet_should_contain` | phpmd-baseline | Behat-Schritt liest XLSX/ODS/CSV aus der Antwort und vergleicht Zellen (je Format ein Zweig). |
| `phpmd-baseline:tests/behat/behat_mod_elang.php:NpathComplexity:the_elang_report_spreadsheet_should_contain` | phpmd-baseline | Behat-Schritt liest XLSX/ODS/CSV aus der Antwort und vergleicht Zellen (je Format ein Zweig). |
| `phpmd-baseline:tests/coverage_scope_test.php:CyclomaticComplexity:test_every_production_file_is_in_scope` | phpmd-baseline | Abgleich Dateibaum ↔ Coverage-Scopes mit Ausschlussgründen (#49); je Scope-Art ein Zweig. |
| `phpmd-baseline:tests/coverage_scope_test.php:NpathComplexity:test_every_production_file_is_in_scope` | phpmd-baseline | Abgleich Dateibaum ↔ Coverage-Scopes mit Ausschlussgründen (#49); je Scope-Art ein Zweig. |
| `phpmd-baseline:tests/external/get_attempt_exercise_test.php:TooManyPublicMethods` | phpmd-baseline | 15 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/external/save_draft_version_security_test.php:TooManyPublicMethods` | phpmd-baseline | 13 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/external/security_contract_test.php:CouplingBetweenObjects` | phpmd-baseline | Kopplung 19: Vertrags-/Integrationstest über viele Kernklassen (Dispatcher, Restore, Privacy-API) — gerade das ist sein Zweck. |
| `phpmd-baseline:tests/external/submit_response_test.php:TooManyPublicMethods` | phpmd-baseline | 11 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/fixtures/fake_script_handler.php:BooleanArgumentFlag` | phpmd-baseline | Test-Double eines elangscript-Subplugins; der Schalter wählt das zu simulierende Verhalten. |
| `phpmd-baseline:tests/fixtures/restore_warning_capture.php:UnusedFormalParameter` | phpmd-baseline | Signatur der überschriebenen Kernmethode (restore-Warnungserfassung), Parameter vom Kern vorgegeben. |
| `phpmd-baseline:tests/fixtures/v1_data_simulator.php:CyclomaticComplexity:build_cue_from_template` | phpmd-baseline | Testdaten-Simulator für V1-Altdaten (Golden Master #36): erzeugt bewusst alle Randfälle. |
| `phpmd-baseline:tests/fixtures/v1_data_simulator.php:CyclomaticComplexity:simulate_learner` | phpmd-baseline | Testdaten-Simulator: erzeugt bewusst alle Lernenden-Randfälle der V1-Daten. |
| `phpmd-baseline:tests/lang_strings_test.php:WeightedMethodCount` | phpmd-baseline | Sprachpaketprüfungen (Platzhalter, HTML, Pakete gleich Englisch, Browser-Labels) in einer Klasse, damit lang_strings_test eine einzige Abnahmestelle bleibt (#46). |
| `phpmd-baseline:tests/lang_strings_test.php:CyclomaticComplexity:test_browser_test_labels_exist_in_english` | phpmd-baseline | Liest Behat-/Playwright-Quellen und prüft jedes UI-Label gegen lang/en (#46); je Quelltyp ein Zweig. |
| `phpmd-baseline:tests/lang_strings_test.php:NpathComplexity:test_browser_test_labels_exist_in_english` | phpmd-baseline | Liest Behat-/Playwright-Quellen und prüft jedes UI-Label gegen lang/en (#46); je Quelltyp ein Zweig. |
| `phpmd-baseline:tests/lib_test.php:TooManyPublicMethods` | phpmd-baseline | 22 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/domain/attempt_lock_test.php:CouplingBetweenObjects` | phpmd-baseline | Kopplung 13: Vertrags-/Integrationstest über viele Kernklassen (Dispatcher, Restore, Privacy-API) — gerade das ist sein Zweck. |
| `phpmd-baseline:tests/local/domain/attempt_manager_test.php:TooManyMethods` | phpmd-baseline | 35 Methoden: Testmethoden plus Fixture-Helfer einer Domänenklasse; Aufteilung nach Verhalten ist für eine eigene Runde vorgemerkt, nicht abnahmerelevant. |
| `phpmd-baseline:tests/local/domain/attempt_manager_test.php:TooManyPublicMethods` | phpmd-baseline | 35 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/domain/version_manager_test.php:LongClass` | phpmd-baseline | Testklasse zum längsten Domänenobjekt (version_manager); Länge folgt der Zahl der Fälle. |
| `phpmd-baseline:tests/local/domain/version_manager_test.php:TooManyMethods` | phpmd-baseline | 46 Methoden: Testmethoden plus Fixture-Helfer einer Domänenklasse; Aufteilung nach Verhalten ist für eine eigene Runde vorgemerkt, nicht abnahmerelevant. |
| `phpmd-baseline:tests/local/domain/version_manager_test.php:TooManyPublicMethods` | phpmd-baseline | 43 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/domain/version_manager_test.php:WeightedMethodCount` | phpmd-baseline | Summe vieler einfacher Testfälle. |
| `phpmd-baseline:tests/local/domain/version_validator_test.php:TooManyPublicMethods` | phpmd-baseline | 16 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/grading/answer_evaluator_test.php:TooManyPublicMethods` | phpmd-baseline | 16 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/grading/latin_script_handler_test.php:TooManyPublicMethods` | phpmd-baseline | 12 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/import/subtitle_parser_test.php:TooManyPublicMethods` | phpmd-baseline | 15 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/player/playback_settings_test.php:TooManyPublicMethods` | phpmd-baseline | 11 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/report/attempt_report_test.php:TooManyPublicMethods` | phpmd-baseline | 18 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/report/report_scope_test.php:TooManyPublicMethods` | phpmd-baseline | 12 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/local/report/report_scope_test.php:BooleanArgumentFlag` | phpmd-baseline | Fixture-Builder build($grouping): mit/ohne Gruppierung, sonst identisch. |
| `phpmd-baseline:tests/navigation_test.php:TooManyPublicMethods` | phpmd-baseline | 11 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/privacy/provider_test.php:TooManyPublicMethods` | phpmd-baseline | 21 öffentliche Testmethoden, je Verhalten eine (PHPUnit verlangt public test_*); Aufteilen würde die gemeinsame Fixture duplizieren. |
| `phpmd-baseline:tests/privacy/provider_test.php:CouplingBetweenObjects` | phpmd-baseline | Kopplung 20: Vertrags-/Integrationstest über viele Kernklassen (Dispatcher, Restore, Privacy-API) — gerade das ist sein Zweck. |
| `psalm-config:tools/sast/psalm.xml:ignoreFiles:../../classes/courseformat/overview.php` | psalm-config | (im Code) Extends core_courseformat\activityoverviewbase, which exists from Moodle 5.0 on (core loads the class only there). PHPStan analyses it against Moodle 5.3 (phpstan-53.neon); Semgrep covers it too. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../admin_migrate_v1.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../backup/moodle2/backup_elang_activity_task.class.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../backup/moodle2/restore_elang_activity_task.class.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../backup/moodle2/restore_elang_stepslib.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../classes/local/domain/learner_projection.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../classes/privacy/provider.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../cli/decommission_v1.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../cli/migrate_v1.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../db/upgrade.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../lib.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../media.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../mod_form.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../report.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../transcript.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UnresolvableInclude:../../view.php` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../admin_migrate_v1.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../cli/decommission_v1.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../cli/migrate_v1.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../edit.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../index.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../media.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../report.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../transcript.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:MissingFile:../../view.php` | psalm-config | (im Code) Moodle entry points include config.php from the site root, and library files through $CFG->dirroot / $CFG->libdir; neither path exists relative to a plugin checkout. Not a code finding. |
| `psalm-config:tools/sast/psalm.xml:UndefinedGlobalVariable:../../settings.php` | psalm-config | (im Code) Variables the including core file provides: $plugin (version.php), $ADMIN and $settings (settings.php, included by core\plugininfo\mod::load_settings()), $string (language file). |
| `psalm-config:tools/sast/psalm.xml:UndefinedGlobalVariable:../../version.php` | psalm-config | (im Code) Variables the including core file provides: $plugin (version.php), $ADMIN and $settings (settings.php, included by core\plugininfo\mod::load_settings()), $string (language file). |
| `psalm-config:tools/sast/psalm.xml:PossiblyUndefinedGlobalVariable:../../lang/en/elang.php` | psalm-config | (im Code) Variables the including core file provides: $plugin (version.php), $ADMIN and $settings (settings.php, included by core\plugininfo\mod::load_settings()), $string (language file). |
| `psalm-config:tools/sast/psalm.xml:PropertyNotSetInConstructor:../../classes/event/course_module_instance_list_viewed.php` | psalm-config | (im Code) Core initialises these inherited properties outside the constructor: events through \core\event\base::create(), the secondary navigation through initialise(), moodleform_mod through its own constructor chain. The plugin classes add no uninitialised property of their own. |
| `psalm-config:tools/sast/psalm.xml:PropertyNotSetInConstructor:../../classes/event/course_module_viewed.php` | psalm-config | (im Code) Core initialises these inherited properties outside the constructor: events through \core\event\base::create(), the secondary navigation through initialise(), moodleform_mod through its own constructor chain. The plugin classes add no uninitialised property of their own. |
| `psalm-config:tools/sast/psalm.xml:PropertyNotSetInConstructor:../../classes/event/v1_decommission_approved.php` | psalm-config | (im Code) Core initialises these inherited properties outside the constructor: events through \core\event\base::create(), the secondary navigation through initialise(), moodleform_mod through its own constructor chain. The plugin classes add no uninitialised property of their own. |
| `psalm-config:tools/sast/psalm.xml:PropertyNotSetInConstructor:../../classes/event/v1_migration_approved.php` | psalm-config | (im Code) Core initialises these inherited properties outside the constructor: events through \core\event\base::create(), the secondary navigation through initialise(), moodleform_mod through its own constructor chain. The plugin classes add no uninitialised property of their own. |
| `psalm-config:tools/sast/psalm.xml:PropertyNotSetInConstructor:../../classes/navigation/views/secondary.php` | psalm-config | (im Code) Core initialises these inherited properties outside the constructor: events through \core\event\base::create(), the secondary navigation through initialise(), moodleform_mod through its own constructor chain. The plugin classes add no uninitialised property of their own. |
| `psalm-config:tools/sast/psalm.xml:PropertyNotSetInConstructor:../../mod_form.php` | psalm-config | (im Code) Core initialises these inherited properties outside the constructor: events through \core\event\base::create(), the secondary navigation through initialise(), moodleform_mod through its own constructor chain. The plugin classes add no uninitialised property of their own. |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../backup/moodle2/restore_elang_stepslib.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../classes/local/migration/v1_classifier.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../classes/local/migration/v1_decommissioner.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../classes/local/migration/v1_migrator.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../classes/local/migration/v1_signoff.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../classes/privacy/provider.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../media.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:ArgumentTypeCoercion:../../mod_form.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:MoreSpecificReturnType:../../classes/local/import/subtitle_parser.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:MoreSpecificReturnType:../../classes/local/migration/v1_decommission_blockers.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:MoreSpecificReturnType:../../classes/local/migration/v1_detector.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:MoreSpecificReturnType:../../classes/local/migration/v1_manifest.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:MoreSpecificReturnType:../../classes/local/migration/v1_media_migrator.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:MoreSpecificReturnType:../../classes/local/migration/v1_migrator.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:LessSpecificReturnStatement:../../classes/local/import/subtitle_parser.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:LessSpecificReturnStatement:../../classes/local/migration/v1_decommission_blockers.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:LessSpecificReturnStatement:../../classes/local/migration/v1_detector.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:LessSpecificReturnStatement:../../classes/local/migration/v1_manifest.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:LessSpecificReturnStatement:../../classes/local/migration/v1_media_migrator.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:LessSpecificReturnStatement:../../classes/local/migration/v1_migrator.php` | psalm-config | (im Code) Psalm 6.4 types (object) [...] as an object shape, which it does not treat as stdClass; in PHP the cast always yields stdClass. Every occurrence in these files is such a cast passed or returned as stdClass (checked one by one, see docs/dev/sast.md). |
| `psalm-config:tools/sast/psalm.xml:TypeDoesNotContainType:../../edit.php` | psalm-config | (im Code) edit.php: $draft is either a version record or (object) ['mediakind' => null]; the shape limitation above makes Psalm drop the null case. |
| `psalm-config:tools/sast/psalm.xml:RiskyTruthyFalsyComparison:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:UndefinedMethod:core\output\renderer_base::footer` | psalm-config | (im Code) $OUTPUT is \core\output\core_renderer at run time. After an impure core call (require_login()) Psalm widens the global and loses the method; only these two core_renderer methods are affected. |
| `psalm-config:tools/sast/psalm.xml:UndefinedMethod:core\output\renderer_base::paging_bar` | psalm-config | (im Code) $OUTPUT is \core\output\core_renderer at run time. After an impure core call (require_login()) Psalm widens the global and loses the method; only these two core_renderer methods are affected. |
| `psalm-config:tools/sast/psalm.xml:InvalidArgument:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:MissingConstructor:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:MissingParamType:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:NullableReturnStatement:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:PossiblyFalseArgument:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:PossiblyNullArgument:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `psalm-config:tools/sast/psalm.xml:PossiblyNullPropertyAssignmentValue:build/moodle` | psalm-config | (im Code) Moodle core code (build/moodle), analysed only through inheritance; not ours to change. |
| `phpstan-config:tools/sast/phpstan.neon:excludePaths:../../classes/courseformat/overview.php` | phpstan-config | (im Code) see file header |
| `phpstan-config:tools/sast/phpstan.neon:ignoreErrors:missingType.iterableValue` | phpstan-config | (im Code) transcript_masker::mask(iterable $gaps): Moodle's PHPDoc check (moodle-plugin-ci phpdoc) requires the documented type to equal the native "iterable"; the element type (stdClass or array with charstart, charlength, gapkey) is written in the description. |
| `phpcs-config:phpcs.xml:exclude:*/tools/*` | phpcs-config | Entwicklerwerkzeuge, nicht im Release (.gitattributes export-ignore); eigene Prüfungen (tools/test_i18n_scan.sh, SAST-Fixtures). |
| `phpcs-config:phpcs.xml:exclude:*/vendor/*` | phpcs-config | Fremdcode (Composer), nicht Teil des Plugins. |
| `phpcs-config:phpcs.xml:exclude:*/node_modules/*` | phpcs-config | Fremdcode (npm), nicht Teil des Plugins. |
| `phpcs-config:phpcs.xml:exclude:*/js/*` | phpcs-config | TypeScript/React-Quellen und Bundle: geprüft von tsc, ESLint, Jest und knip; PHPCS kennt die Sprache nicht. |
| `phpcs-config:.phpcsignore:/tools/` | phpcs-config | (im Code) Exclude developer tools from PHP CodeSniffer. These scripts are not shipped with the plugin (see .gitattributes export-ignore) and are not required to comply with the Moodle coding standard. |
| `phpcs-config:.phpcsignore:js/` | phpcs-config | (im Code) Exclude developer tools from PHP CodeSniffer. These scripts are not shipped with the plugin (see .gitattributes export-ignore) and are not required to comply with the Moodle coding standard. |
| `phpcs-config:.phpcsignore:node_modules/` | phpcs-config | (im Code) Exclude developer tools from PHP CodeSniffer. These scripts are not shipped with the plugin (see .gitattributes export-ignore) and are not required to comply with the Moodle coding standard. |
| `knip:tools/knip.json:.:ignoreDependencies:core` | knip | „core/…“ sind Moodles AMD-Module (Laufzeit-Lader), keine npm-Pakete. |
| `knip:tools/knip.json:.:ignoreDependencies:mod_elang` | knip | „mod_elang/…“ sind die eigenen AMD-Module unter amd/src, vom Moodle-Lader aufgelöst. |
| `semgrep-config:tools/sast/semgrep/url-schemes.yml:elang-javascript-url-literal:exclude:*.min.js` | semgrep-config | generierte Builds; geprüft wird amd/src (sast.md, Umfang). |
| `semgrep-config:tools/sast/semgrep/url-schemes.yml:elang-javascript-url-literal:exclude:js/vendor/` | semgrep-config | generiertes React-Bundle; geprüft wird js/src. |
| `semgrep-config:tools/sast/semgrep/url-schemes.yml:elang-javascript-url-literal:exclude:amd/build/` | semgrep-config | generierte AMD-Builds; geprüft wird amd/src. |
| `i18n:db/services.php:*` | i18n | (im Code) Web service descriptions are API documentation for client developers; Moodle core leaves them untranslated. |
| `i18n:classes/event/v1_decommission_approved.php:The user with id '` | i18n | (im Code) Event get_description() is non-localised by Moodle API contract; the visible name comes from get_name(). |
| `i18n:classes/event/v1_migration_approved.php:The user with id '` | i18n | (im Code) Event get_description() is non-localised by Moodle API contract; the visible name comes from get_name(). |
| `i18n:classes/event/v1_migration_approved.php:' approved the version 1 migration` | i18n | (im Code) Event get_description() is non-localised by Moodle API contract; the visible name comes from get_name(). |
| `i18n:index.php:: ` | i18n | (im Code) Core index.php title convention (course short name, colon, plural module name) shared by all core activity modules. |
| `gitleaks:CHANGELOG.md:generic-api-key:f40d6eac7f:2168` | gitleaks | (im Code) Reviewed gitleaks findings in the history (#51 AK-PASS). Each is a false positive of the generic-api-key rule; the values are not credentials. Classification and review: docs/dev/ci-security-policy.md, "Secret-Scan". CHANGELOG: a backquoted API function name after "API:". |
| `gitleaks:CHANGELOG.md:generic-api-key:26d576b38b:1329` | gitleaks | (im Code) Reviewed gitleaks findings in the history (#51 AK-PASS). Each is a false positive of the generic-api-key rule; the values are not credentials. Classification and review: docs/dev/ci-security-policy.md, "Secret-Scan". CHANGELOG: a backquoted API function name after "API:". |
| `gitleaks:CHANGELOG.md:generic-api-key:de50b98257:44` | gitleaks | (im Code) Falsch-Positiv der generic-api-key-Regel in einem alten Commit (2.0.0-alpha.38, CHANGELOG Zeile 44): backquoted API-Funktionsnamen (`get_attempt_exercise` / `get_attempt_cues`), keine Zugangsdaten. Erst im vollständigen GitHub-Verlauf sichtbar (CI-Lauf 131402410174). |
| `gitleaks:build/enyo.js:generic-api-key:da84824927:168` | gitleaks | (im Code) Version 1 (2013): minified third-party enyo framework source, a property name. |
| `osv:.github/osv-scanner.toml:GHSA-4x5r-pxfx-6jf8` | osv | (im Code) @babel/core 7.25.9 im Stryker-Werkzeugbaum `tools/mutation/stryker/package-lock.json` (#49 AK4, seit 2026121700): nur Mutationsjob ohne Secret mit Lesetoken, eigene Pfade/Globs/Konfiguration, nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (Mutationswerkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-2g4f-4pwh-qvx6` | osv | (im Code) ajv 8.17.1 im Stryker-Werkzeugbaum `tools/mutation/stryker/package-lock.json` (#49 AK4, seit 2026121700): nur Mutationsjob ohne Secret mit Lesetoken, eigene Pfade/Globs/Konfiguration, nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (Mutationswerkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-c859-jr93-m5j4` | osv | (im Code) minimatch 9.0.9 im Stryker-Werkzeugbaum `tools/mutation/stryker/package-lock.json` (#49 AK4, seit 2026121700): nur Mutationsjob ohne Secret mit Lesetoken, eigene Pfade/Globs/Konfiguration, nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (Mutationswerkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-g3hv-75wg-m249` | osv | (im Code) minimatch 9.0.9 im Stryker-Werkzeugbaum `tools/mutation/stryker/package-lock.json` (#49 AK4, seit 2026121700): nur Mutationsjob ohne Secret mit Lesetoken, eigene Pfade/Globs/Konfiguration, nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (Mutationswerkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-rfgr-cjwv-66j6` | osv | (im Code) semver 7.6.3 im Stryker-Werkzeugbaum `tools/mutation/stryker/package-lock.json` (#49 AK4, seit 2026121700): nur Mutationsjob ohne Secret mit Lesetoken, eigene Pfade/Globs/Konfiguration, nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (Mutationswerkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-52f5-9888-hmc6` | osv | (im Code) tmp 0.0.33 im Stryker-Werkzeugbaum `tools/mutation/stryker/package-lock.json` (#49 AK4, seit 2026121700): nur Mutationsjob ohne Secret mit Lesetoken, eigene Pfade/Globs/Konfiguration, nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (Mutationswerkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-ph9p-34f9-6g65` | osv | (im Code) tmp 0.0.33 im Stryker-Werkzeugbaum `tools/mutation/stryker/package-lock.json` (#49 AK4, seit 2026121700): nur Mutationsjob ohne Secret mit Lesetoken, eigene Pfade/Globs/Konfiguration, nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (Mutationswerkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-5h93-6whr-6q8j` | osv | (im Code) mcp 1.29.0 im SAST-Werkzeug `tools/sast/requirements-semgrep.txt` (Semgrep 1.188.0, #54; seit 2026121701): Semgrep pinnt die Version exakt (auch 1.189.0), CI nutzt nur `semgrep scan` mit eigenen Regeln auf eigenem Code, ohne Secret, MCP-Server nie gestartet; nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (SAST-Werkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-84m7-p3x7-pcfv` | osv | (im Code) mcp 1.29.0 im SAST-Werkzeug `tools/sast/requirements-semgrep.txt` (Semgrep 1.188.0, #54; seit 2026121701): Semgrep pinnt die Version exakt (auch 1.189.0), CI nutzt nur `semgrep scan` mit eigenen Regeln auf eigenem Code, ohne Secret, MCP-Server nie gestartet; nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (SAST-Werkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-qx49-fqc8-xw99` | osv | (im Code) mcp 1.29.0 im SAST-Werkzeug `tools/sast/requirements-semgrep.txt` (Semgrep 1.188.0, #54; seit 2026121701): Semgrep pinnt die Version exakt (auch 1.189.0), CI nutzt nur `semgrep scan` mit eigenen Regeln auf eigenem Code, ohne Secret, MCP-Server nie gestartet; nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (SAST-Werkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-rwrf-2pqf-9j8j` | osv | (im Code) mcp 1.29.0 im SAST-Werkzeug `tools/sast/requirements-semgrep.txt` (Semgrep 1.188.0, #54; seit 2026121701): Semgrep pinnt die Version exakt (auch 1.189.0), CI nutzt nur `semgrep scan` mit eigenen Regeln auf eigenem Code, ohne Secret, MCP-Server nie gestartet; nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (SAST-Werkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-w4fh-qvv9-3v23` | osv | (im Code) mcp 1.29.0 im SAST-Werkzeug `tools/sast/requirements-semgrep.txt` (Semgrep 1.188.0, #54; seit 2026121701): Semgrep pinnt die Version exakt (auch 1.189.0), CI nutzt nur `semgrep scan` mit eigenen Regeln auf eigenem Code, ohne Secret, MCP-Server nie gestartet; nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (SAST-Werkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-53pm-wgxf-c6qf` | osv | (im Code) wcmatch 8.5.2 im SAST-Werkzeug `tools/sast/requirements-semgrep.txt` (Semgrep 1.188.0, #54; seit 2026121701): Semgrep pinnt die Version exakt (auch 1.189.0), CI nutzt nur `semgrep scan` mit eigenen Regeln auf eigenem Code, ohne Secret, MCP-Server nie gestartet; nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (SAST-Werkzeuge). |
| `osv:.github/osv-scanner.toml:GHSA-5fhc-4v76-7q52` | osv | (im Code) wcmatch 8.5.2 im SAST-Werkzeug `tools/sast/requirements-semgrep.txt` (Semgrep 1.188.0, #54; seit 2026122201): Restfall von GHSA-53pm für Muster mit mehreren `**`, veröffentlicht am 22.12.2026, behoben in 13.0.0; Semgrep pinnt `wcmatch~=8.3` (auch 1.190.0). CI nutzt nur `semgrep scan` mit eigenen Regeln auf eigenem Code, ohne Secret; keine eigene Glob-Angabe hat mehrere `**`; nie ausgeliefert (`tools/` export-ignore). Befristet bis 2027-03-31; Bewertung in `docs/dev/dependencies.md` (SAST-Werkzeuge). |
| `dependabot:.github/dependabot.yml:ignore:react` | dependabot | (im Code) React stays on 18 until the plugin's minimum Moodle is 5.2 (dependencies.md). |
| `dependabot:.github/dependabot.yml:ignore:react-dom` | dependabot | (im Code) React stays on 18 until the plugin's minimum Moodle is 5.2 (dependencies.md). |
| `dependabot:.github/dependabot.yml:ignore:"@types/react*"` | dependabot | (im Code) React stays on 18 until the plugin's minimum Moodle is 5.2 (dependencies.md). |
| `dependabot:.github/dependabot.yml:ignore:"jest*"` | dependabot | (im Code) Jest 30 is a separate decision (dependencies.md, "esbuild und Jest"). |
| `dependabot:.github/dependabot.yml:ignore:ts-jest` | dependabot | (im Code) Jest 30 is a separate decision (dependencies.md, "esbuild und Jest"). |
| `dependabot:.github/dependabot.yml:allow:semgrep` | dependabot | (im Code) Semgrep pinnt seine Abhängigkeiten selbst; der PR ist das Signal, die ganze Datei neu zu erzeugen (sast.md). Schwachstellen aller 67 Pakete meldet die SCA. |
