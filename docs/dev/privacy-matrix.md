# Privacy-, Backup- und Aufbewahrungsmatrix (#47 AK3)

Jede Tabelle und jedes Feld von mod_elang mit Personenbezug, wie die
Privacy-API (`classes/privacy/provider.php`) es findet, exportiert und löscht,
was eine Sicherung mitnimmt, wie Noten und Abschluss nachziehen und wie lange
etwas bleibt. Grundlage: `db/install.xml`, die V1-Altschemata
(`v1_lifecycle::LEGACY_TABLES`), Plugin-Konfiguration, Ereignisse und
Ad-hoc-Aufgaben in Version 2026120805. Zuordnung von Rollen und Zugriffen:
[authorization-matrix.md](authorization-matrix.md).

## 1. Tabellen und Felder

Spalten: **Export** = `export_user_data`; **Einzeln** = `delete_data_for_user`;
**Liste** = `delete_data_for_users`; **Alle** = `delete_data_for_all_users_in_context`;
**Backup** = `backup/moodle2/backup_elang_stepslib.php`.

| Tabelle | Personenbezogene Felder | Kontext | Export | Einzeln / Liste | Alle | Backup |
|---|---|---|---|---|---|---|
| `elang_attempt` | `userid`, `attemptnumber`, `state`, Zähler, `score`, `timestart`, `timefinish`, `timemodified`, `versionid` | Modul | alle Felder je Versuch | Zeilen der Person löschen (mit Antworten, eine Transaktion) | alle Zeilen der Aktivität | nur mit `userinfo`; `userid` annotiert, Restore mappt oder verwirft |
| `elang_response` | `responsetext` (freie Eingabe), `resultstate`, `accepted`, `tries`, `hintlevel`, `score`, Zeiten | Modul (über Versuch) | alle Felder je Antwort | mit dem Versuch | mit dem Versuch | nur mit `userinfo` |
| `elang_version` | `usermodified` (Autor:in) | Modul | Versionsnummer, Status, Zeit der eigenen Versionen | auf `0` setzen, Inhalt bleibt (gehört dem Kurs) | alle Autor:innen auf `0` | immer; annotiert, Restore mappt oder setzt `0` (`restore_test`) |
| `elang` | `migrationapproveduserid` (+ `migrationapprovedtime`) | Modul | Zeitpunkt des eigenen Sign-offs | auf `0` setzen, Zeit und `v1state` bleiben | auf `0` | immer; annotiert wie oben |
| `elang_cue`, `elang_gap`, `elang_gapanswer`, `elang_gaphint` | keine (Übungsinhalt; Urheberschaft nur über `elang_version.usermodified`) | – | – | – | – | immer (Inhalt) |
| `elang_users` (V1, nur bis zur Stilllegung) | `id_user`, `json` (letzte V1-Eingabe je Cue) | Modul | `version1progress` (Cue, Rohwert) | Zeilen der Person unter der V1-Lebenszyklussperre löschen | alle Zeilen der Aktivität | nicht Teil der V2-Sicherung |
| `elang_check` (V1, nur bis zur Stilllegung) | `user` = eingegebener Text **ohne** Personenkennung | Modul | – (keiner Person zuordenbar) | – (keiner Person zuordenbar) | alle Zeilen der Aktivität | nicht Teil der V2-Sicherung |
| `elang_cues`, `elang_help` (V1) | keine | – | – | – | – | – |
| `config_plugins` `mod_elang/v1decommissionapproval` | `userid` und `time` der Freigabe zur Stilllegung (JSON mit Manifest-Digest) | System | Zeitpunkt der eigenen Freigabe | `userid` → `0`, Freigabe bleibt gültig (an das Manifest gebunden, nicht an die Person) | `userid` → `0` | – (Website-Einstellung) |
| `config_plugins` `v1decommissioned`, `v1decommissionprogress`, `v1decommissionintent`, `v1locktimeout` | keine (Zeitstempel, Schrittnamen, Schritt + Digests des Intent-Journals, Zahl) | – | – | – | – | – |
| Dateibereiche `media`, `poster` | Übungsmedien der Autor:innen; `files.userid`/`author` wie bei jeder Moodle-Moduldatei (Kern) | Modul | – (kein Lernendendatum) | – | – | immer, je Version |

Getestet in `tests/privacy/provider_test.php`: Metadaten je Feld
(`test_metadata_describes_every_personal_field`), jede Tabelle mit Personenbezug
in `install.xml` deklariert (`test_every_table_naming_a_person_is_declared`),
Export, Einzel-/Listen-/Gesamtlöschung, Autor- und Sign-off-Anonymisierung, eine
Aktivität löschen lässt die andere unberührt, Aktivität löschen entfernt
personenbezogene Daten, **V1-Fortschritt** (`test_version1_progress_is_covered_until_retired`:
gefunden, gelistet, exportiert, einzeln/Liste/alle gelöscht, andere Person und
andere Aktivität unberührt), **Stilllegungsfreigabe** im Systemkontext
(`test_the_decommission_approval_is_covered_in_the_system_context`: gefunden,
exportiert, fremde Löschung ändert nichts, eigene setzt `0`, Digest und Zeit
bleiben) und **Notenrücksetzung** (`test_erasing_an_activity_resets_its_grades`).
Sicherung mit/ohne `userinfo`: `tests/backup/restore_test.php`.

**Abgleich Schema ↔ Provider als Test** (`tests/privacy/personal_data_inventory_test.php`,
#47 AK3): Die Zeilen werden aus `db/install.xml` gelesen, nicht von Hand
gepflegt — jedes Feld, das eine Person bezeichnet (`userid`, `*userid`,
`usermodified`, `*approver*`, `*by`, `author*`), derzeit
`elang_attempt.userid`, `elang_version.usermodified`,
`elang.migrationapproveduserid`. Je Feld und Löschweg (Einzeln, Liste, Alle):
in `get_metadata()` samt Feld deklariert, Kontext gefunden, exportiert, gelöscht
**und danach in keinem personenbezogenen Feld irgendeiner Plugin-Tabelle mehr
vorhanden**; eine zweite Person in einer anderen Aktivität behält ihre Daten.
Ein neues personenbezogenes Feld schlägt an, bis Provider und Test es kennen.
`test_every_plugin_setting_is_classified` liest jede Plugin-Einstellung, die der
Code schreibt, liest oder anbietet (`set_config`/`get_config` mit `mod_elang`,
Konstanten wie `v1_decommissioner::APPROVAL_CONFIG`, `admin_setting_*` in
`settings.php`), und verlangt ihre Einordnung (Tabelle oben); einzige
personenbezogene ist `v1decommissionapproval`. Der Schlüssel des
Intent-Journals (`v1decommissionintent`, #37: Schritt, Digest der Freigabe und
Manifesteintrag des Schritts, ohne Person) ist als `none` eingetragen.

## 2. Prüfhinweis: Freigabe-ID in der Website-Konfiguration und Ereignis

Kein behaupteter Verstoß, sondern eingeordnet (Auftrag 09.12.2026, #47):

- **Speicher.** `v1_decommissioner::approve()` legt `{userid, time, manifest,
  digest, orphanrows}` als `mod_elang/v1decommissionapproval` ab
  (`classes/local/migration/v1_decommissioner.php`, `approve()`). Die ID ist ein
  Personenbezug im **Systemkontext**; der Provider meldet ihn dort, exportiert
  den Zeitpunkt und setzt die ID bei Löschung auf `0`, ohne die Freigabe zu
  entwerten.
- **Aufbewahrung.** Die Einstellung wird beim erfolgreichen Upgrade-Lauf
  entfernt (`v1_decommission_journal::finish()` → `unset_config`, zusammen mit
  Fortschritt und Intent in einer Transaktion) oder beim Zurückziehen (`revoke()`);
  sie lebt also nur zwischen Freigabe und Ausführung. Danach bleibt nur
  `v1decommissioned` (Zeitstempel ohne Person).
- **Ereignis.** `\mod_elang\event\v1_decommission_approved` (Systemkontext,
  `userid`, `other` = Digest und Zahl der verwaisten Zeilen, keine Inhalte) und
  `\mod_elang\event\v1_migration_approved` (Modulkontext, `other` = Digest,
  Zahl der Befunde) liegen im Standard-Log. Export, Löschung und Aufbewahrung
  übernimmt der Log-Speicher (`logstore_standard`-Provider, `loglifetime`).
- **Kontolöschung im Kern.** `delete_user()` ruft keine Privacy-Provider
  auf; wie bei jedem Moodle-Modul bleiben Plugin-Daten einer gelöschten Person
  bis zu einer Datenschutzlöschung (Anfrage oder abgelaufene Kontexte über
  `tool_dataprivacy`) stehen. Für die Freigabe-ID heißt das: sie verweist dann
  auf einen anonymisierten Kern-Datensatz (`deleted = 1`, Name/E-Mail entfernt)
  und wird mit der nächsten Ausführung oder dem Zurückziehen ohnehin entfernt;
  eine Datenschutzlöschung im Systemkontext setzt sie sofort auf `0`. Eine
  eigene Bereinigung beim Ereignis `user_deleted` wäre ein zweiter, nicht
  kernkonformer Löschweg und ist deshalb bewusst nicht eingebaut.
- **Intent-Journal (#37, ab 2026120805).** Falls eingeführt: Schritt und
  Manifest-Digest, keine Person — kein Privacy-Pfad nötig.
- **Kern-Konfigurationsprotokoll.** `set_config()` schreibt zusätzlich einen
  Eintrag in `config_log` (Kern, `core_admin`-Verantwortung) mit dem alten und
  neuen Wert. Das betrifft jede Moodle-Einstellung und ist kein Plugin-Speicher.

## 3. Noten und Abschluss

| Anlass | Was nachzieht | Wo |
|---|---|---|
| Versuch beenden, Versuch löschen (Bericht) | Note und Abschluss der Person, in der Lernendensperre, nach dem Commit; bei Fehler Ad-hoc-Wiederholung | `attempt_manager`, `learner_projection` (#42) |
| Kurs zurücksetzen | Versuche gelöscht, Noten zurückgesetzt | `elang_reset_userdata`, `elang_reset_gradebook` (`reset_test`) |
| Privacy: ganze Aktivität (Modulkontext) | **Noten des Bewertungsaspekts zurückgesetzt** (`grade_update(..., ['reset' => true])`, wie `mod_workshop`); Abschlussdaten löscht `core_completion` im Kurskontext | `provider::reset_grades()` |
| Privacy: eine Person / Liste | Noten (`grade_grades`, Historie) löscht `core_grades` im **Kurskontext**, Abschluss `core_completion`; mod_elang schreibt bewusst **keine** neue Note (eine Neuberechnung würde für eine zu löschende Person wieder eine Zeile anlegen) | Kern |
| Ad-hoc-Wiederholung für gelöschte Person oder Aktivität | keine Wirkung | `reconcile_learner_task::execute()` |

## 4. Protokolle, Warteschlange, Aufbewahrung

| Ort | Inhalt | Aufbewahrung |
|---|---|---|
| Standard-Log (`course_module_viewed`, `course_module_instance_list_viewed`, `v1_migration_approved`, `v1_decommission_approved`) | Kern-Felder; `other` nur Digest/Zähler | `logstore_standard` (`loglifetime`) |
| `task_adhoc` für `reconcile_learner_task` | `customdata` nur `{elangid, userid}`; die Spalte `task_adhoc.userid` bleibt leer (keine „läuft als“-Person) | nach Erfolg gelöscht; fehlschlagend mit Backoff wiederholt, nach `task_adhoc_failed_retention` (Kern, Standard 4 Wochen) entfernt. Läuft die Aufgabe nach einer Privacy-Löschung der Person, schreibt sie nichts zurück (`personal_data_inventory_test::test_a_queued_reconcile_after_erasure_restores_nothing`); nach Kern-Löschung des Kontos tut sie nichts (`reconcile_learner_task_test::test_the_task_leaves_deleted_learners_alone`). Der Warteschlangeneintrag selbst ist eine Kern-Tabelle ohne Privacy-Export; er enthält nur IDs und lebt bis zum nächsten Cron-Lauf |
| `task_adhoc` für `migrate_v1_activities_task` | keine Personendaten | nach Lauf gelöscht |
| `mtrace` der Migrationsaufgabe | Aktivitäts-IDs, Zähler, Fehlermeldung | Cron-Ausgabe (Betrieb) |
| `debugging()` | IDs von Aktivität/Version/Versuch, nie Antworten oder Namen | nur Entwicklermodus |

Kein Plugin-Code schreibt Antworttexte, Namen oder Lösungen in Logs,
Ereignisse oder Warteschlangen; die Ereignisklassen und `mtrace`-Aufrufe sind
in [security-review.md](security-review.md) inventarisiert.

## 5. Bekannte Grenzen

- Die V1-Tabellen kennen nur `id_user`; `elang_check` ist personenfrei
  gespeichert und kann nur mit der ganzen Aktivität gelöscht werden.
- Eine Privacy-Löschung im V1-Bestand ändert die geprüfte Quelle: eine
  bestehende V1-Freigabe (Digest) wird veraltet und muss nach erneuter
  Verifikation wiederholt werden; eine Stilllegungsfreigabe, deren Manifest sich
  geändert hat, wird bis zur erneuten Freigabe abgewiesen. Die Löschung hat
  Vorrang vor einer Prüfung von Daten, die es nicht mehr gibt.
- Übungsmedien sind Inhalte der Autor:innen und keine Lernendendaten; die
  Datei-Metadaten (`files.userid`, `author`) verwaltet Moodle wie für jedes
  Modul.
