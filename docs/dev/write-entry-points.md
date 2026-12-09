# Schreibende Einstiegspunkte

Inventar aller Seiten und Dienste des Plugins, die Zustand ändern können, und
wie sie geschützt sind. Grundsatz: **GET und HEAD ändern nie fachlichen
Zustand.** Seitenaktionen, die anlegen, löschen, freigeben oder migrieren,
sind POST-only, verlangen den Sitzungsschlüssel im Formular-Body und prüfen
Recht und Objekt. Abgesichert durch `tests/write_entry_points_test.php`
(statisch, jede Datei und jeder Dienst muss hier eingeordnet sein) und
`tests/behat/write_entry_points.feature` (HTTP: GET mit/ohne gültigen
Schlüssel, POST ohne/mit falschem/mit richtigem Schlüssel, falsche Rolle,
Datenbankzustand vorher/nachher, legitime Oberfläche).

## Seiten

| Datei | GET | Schreibende Aktion | Schutz |
|---|---|---|---|
| `view.php` | Übung anzeigen | — (nur Moodle-Standard: Ereignis „angesehen", Abschlussstatus „angesehen") | technisch, Moodle-Konvention |
| `index.php` | Liste im Kurs | — | — |
| `report.php` | Liste, Detail, Export, Bestätigungsseite fürs Löschen | Versuch löschen (`action=delete&confirm=1`) | `elang_require_post()` (POST + `require_sesskey()`), `mod/elang:deleteattempts`, `require_attempt_access()` (Aktivität + Gruppen), Bewertungsbuch in der Lernendensperre |
| `edit.php` | Editor; ohne Entwurf ein Hinweis mit Schaltfläche | Entwurf anlegen (`createdraft=1`) | `elang_require_post()`, `mod/elang:manage` |
| `media.php` | Formular; ohne Entwurf mit dem veröffentlichten Medium | Medium speichern (legt bei Bedarf den Entwurf an) | Moodle-Formular (POST, Sitzungsschlüssel wird von `moodleform` geprüft), `mod/elang:manage`, `media_policy`; HTTP-Regression: Behat „Saving the medium needs a POST …“ / „… without the authoring capability“ |
| `transcript.php` | Export herunterladen | — | Lesezugriff, Freigaberegeln in `lib.php` |
| `admin_migrate_v1.php` | Übersicht, Bestätigungsseiten, Prüfergebnis (nur lesend berechnet) | Migration einreihen, Verifikation aufzeichnen, V1-Aktivität gegen den geprüften Digest freigeben, Entfernen der V1-Altdaten freigeben oder zurückziehen (das Entfernen selbst geschieht nur im Upgrade, #37) | `admin_externalpage_setup()` (nur Administration), `elang_require_post()` für jede Aktion; Freigabe zusätzlich: Zustand `verified`, aktueller Digest, Ausnahme für Befunde ausdrücklich |
| `mod_form.php` | Moodle-Kern (`course/modedit.php`) | Aktivitätseinstellungen | Kern |
| `settings.php` | Moodle-Kern (Website-Administration) | Einstellungen | Kern |
| `lib.php` (`mod_elang_pluginfile`) | Datei ausliefern | — | Version gebunden, nur erlaubte Typen |

Technische Ausnahme, begründet: `media.php` bereitet beim GET einen
Dateimanager-Bereich vor (`file_prepare_draft_area`). Das kopiert die Dateien
der angezeigten Version in den **eigenen temporären Entwurfsbereich** der
Person, den Moodle selbst aufräumt; fachliche Daten der Aktivität ändern sich
nicht.

Kein Link enthält einen Sitzungsschlüssel für eine fachliche Änderung: die
Bestätigungsschaltflächen sind `single_button`-Formulare mit POST, der
Schlüssel steht im Body.

## Webservices

Alle 14 Funktionen sind AJAX-fähig; Moodle prüft bei AJAX-Aufrufen den
Sitzungsschlüssel, bei Token-Aufrufen das Token (Kern). Jede Funktion prüft
zusätzlich Kontext, Recht und das konkrete Objekt (`attempt_helper`,
`authoring_helper`; siehe `security_contract_test`).

| Funktion | Typ | Recht |
|---|---|---|
| `mod_elang_get_attempt_exercise` | read | `mod/elang:attempt` |
| `mod_elang_get_attempt_cues` | read | `mod/elang:attempt` |
| `mod_elang_get_attempt_state` | read | `mod/elang:attempt` |
| `mod_elang_start_attempt` | write | `mod/elang:attempt` |
| `mod_elang_submit_response` | write | `mod/elang:attempt` |
| `mod_elang_request_hint` | write | `mod/elang:attempt` |
| `mod_elang_finish_attempt` | write | `mod/elang:attempt` |
| `mod_elang_save_draft_cues` | write | `mod/elang:manage` |
| `mod_elang_save_draft_version` | write | `mod/elang:manage` |
| `mod_elang_publish_version` | write | `mod/elang:manage` |
| `mod_elang_set_draft_media` | write | `mod/elang:manage` |
| `mod_elang_get_version_content` | read | `mod/elang:manage` |
| `mod_elang_preview_import` | read | `mod/elang:manage` |
| `mod_elang_generate_rule_gaps` | read | `mod/elang:manage` |

## Aufgaben und Kommandozeile

| Skript | Schreibt | Schutz |
|---|---|---|
| `cli/migrate_v1.php` | `--execute` reiht die V1-Migration ein; `--dry-run` liest nur | `CLI_SCRIPT`, genau eine der beiden Optionen, Rückfrage außer mit `--yes` |
| `cli/decommission_v1.php` | `--approve` zeichnet die Freigabe zum Entfernen der V1-Altdaten auf (kein DDL), `--revoke` zieht sie zurück, `--check` liest nur | `CLI_SCRIPT`, genau eine Option, Rückfrage außer mit `--yes`; das Entfernen führt nur das nächste Plugin-Upgrade aus |

`migrate_v1_activities_task` (Ad-hoc, eingereiht über die Administrationsseite
oder `cli/migrate_v1.php`), Privacy-API (Kern), Sicherung/Wiederherstellung (Kern-UI, siehe
`restore.md`). Kommandozeilen- und Testwerkzeuge sind nicht über das Web ausführbar
(`CLI_SCRIPT`, bei `mustache_check.php` ein `PHP_SAPI`-Guard) (`tools/mustache_check.php`,
`tests/playwright/seed.php`, `tests/load/seed_large.php`,
`tests/migration/seed_v1.php`, `tests/fixtures/hold_learner_lock.php`).
