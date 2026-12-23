# Nebenläufigkeit von Versuchen

Umgesetzt in `classes/local/domain/attempt_manager.php`, geprüft in
`tests/local/domain/attempt_lock_test.php`.

## Eine Sperre je lernender Person und Aktivität

Start und Re-Pinning, Antwort, Hinweis, Abschluss und Löschen nehmen alle
dieselbe Sperre: `attempt_learner_{elangid}_{userid}` (Moodle-Lock-Factory der
Website). Jede Operation hält genau diese eine Sperre und nimmt keine weitere,
solange sie sie hält. Damit gibt es keine Sperrreihenfolge, die zu einem
Deadlock führen könnte. Die Autorensperre `version_lifecycle_{elangid}` des
`version_manager` wird nie innerhalb der Lernendensperre genommen und
umgekehrt.

Frühere Stände nutzten `attempt_start_…` für Start/Re-Pin und
`attempt_write_{attemptid}` für alles andere. Dazwischen konnte eine Antwort
in einen Versuch geschrieben werden, der gerade auf eine andere Version
umgehängt wurde. Weil jetzt beides unter derselben Sperre läuft, ist das
ausgeschlossen.

## Nach dem Sperren erneut prüfen

Alles, wovon eine Schreiboperation abhängt — Zustand des Versuchs, gepinnte
Version, „unberührt"-Prüfung, vorhandene Antwort, aktuelle Hinweisstufe — wird
nach dem Erwerb der Sperre in der folgenden Transaktion gelesen. Vor der Sperre
wird nur gelesen, was sich nie ändert (Aktivität und Person eines Versuchs, um
den Sperrnamen zu bilden). Eine Antwort für eine Lücke, die nicht zur aktuell
gepinnten Version gehört, wird abgelehnt.

## Bewertungsbuch und Abschluss

`finish_attempt()` und `delete_attempt()` nehmen eine Projektion entgegen und
führen sie innerhalb der Sperre aus, nachdem der Zustand festgeschrieben ist.
Web-Service, Bericht und Task verwenden dieselbe:
`learner_projection` berechnet Bewertung **und** Abschluss aus der Aktivität
und der Person — aus den Versuchen, die gerade existieren, nie aus dem einen
Versuchsdatensatz. Dadurch ist sie idempotent und reihenfolgeunabhängig; nach
einem Löschen wird der Abschluss neu bewertet und kann auch entzogen werden
(`COMPLETION_UNKNOWN`, nicht nur ein Hinweis auf „erledigt").

Gleichzeitige Abschlüsse und Löschungen derselben Person projizieren in der
Reihenfolge, in der sie festgeschrieben wurden; ein veralteter Wert kann nicht
zuletzt geschrieben werden. Scheitert die Projektion (z. B. Bewertungsbuch
nicht erreichbar), ist die Änderung am Versuch trotzdem gespeichert, und
`attempt_manager` reiht vor dem Weiterreichen des Fehlers einen
`reconcile_learner_task` ein (je Aktivität und Person, keine Duplikate). Er
führt dieselbe Projektion unter derselben Sperre erneut aus; schlägt sie
wieder fehl, wiederholt Moodle den Task mit Backoff. So bleibt eine Bewertung
auch dann nicht veraltet, wenn der gelöschte Versuch selbst nicht mehr
existiert.

## Wiederholungen und abweichende Anfragen

* `submit_response(…, $expectedtries)`: Eine Wiederholung derselben Antwort
  mit dem zuletzt gesehenen Zähler liefert das gespeicherte Ergebnis, ohne
  einen Versuch zu zählen. Eine **andere** Antwort mit veraltetem Zähler ist
  keine Wiederholung und wird mit `error_staleattemptstate` abgelehnt — sie
  bekommt nie das Ergebnis einer anderen Antwort zurück.
* `request_hint(…, $expectedlevel)`: genau eine Stufe dahinter ist eine
  Wiederholung (der bereits gezeigte Hinweis wird ohne erneuten Abzug
  geliefert), alles andere ist veraltet.
* Vertrag für ältere Clients: `-1` (Standard) schickt ohne Prüfung; dann gilt
  jede Anfrage als neue Antwort bzw. nächste Stufe.

## Nachweis

`attempt_interleaving_test` lässt zwei echte Kindprozesse
(`tests/fixtures/learner_operation.php`) gegen die PHPUnit-Site laufen, die
tatsächliche Operationen ausführen. Der erste wird über den Sperr-Beobachter
von `attempt_manager` **innerhalb** der Sperre angehalten, bis der zweite seine
Operation begonnen hat; erst dann geht es weiter. Synchronisiert wird nur über
Barrieredateien. Geprüft werden die Protokollreihenfolge (der zweite erhält
die Sperre erst, nachdem der erste sie freigegeben hat; „freigegeben" wird
noch unter der Sperre protokolliert, sonst könnte der zweite Prozess — auf
MariaDB beobachtet — sein „gesperrt" vor dem „fertig" des ersten schreiben,
ohne dass die Sperre versagt hätte), Version, Antwort-Lücke,
Zähler, Bewertungsbuch und Abschluss — für Re-Pin gegen Antwort, Hinweis,
Abschluss und Löschen in beiden Reihenfolgen, Start gegen Abschluss und
Abschluss gegen Löschen in beiden Reihenfolgen sowie eine fehlgeschlagene
Projektion nach dem Löschen, die der Task nachholt.

Jede Re-Pin-Kombination ist ein eigener Testfall (`test_repin_then_write`,
`test_write_then_repin`, je mit `submit`, `hint`, `finish`, `delete`). Die
Kindprozesse werden nacheinander gestartet (zwei gleichzeitige Starts auf einer
frisch zurückgesetzten Test-Site schreiben sonst um die Wette die
Cache-Konfiguration), und ein Prozess, der nach einer verfehlten Barriere
übrig bliebe, wird beendet, bevor er in den nächsten Test schreiben kann. Weil
die Kindprozesse über eigene Verbindungen schreiben, sieht der PHPUnit-Reset
ihre Zeilen nicht (er setzt nur Tabellen zurück, die der Testprozess selbst
geändert hat); `tearDown()` markiert deshalb alle Tabellen als geändert.

`attempt_lock_test` startet einen echten zweiten Prozess
(`tests/fixtures/hold_learner_lock.php`), der die Sperre zwischen zwei
Barrieredateien hält — keine `sleep`-Synchronisierung. Solange er sie hält,
werden Start, Antwort, Hinweis, Abschluss und Löschen derselben Person ohne
Schreibzugriff abgewiesen; danach gelingen sie. Die gefährlichen Abfolgen
(Re-Pin vor Antwort/Hinweis, Antwort vor Re-Pin, Abschluss vor/nach Löschen,
fehlgeschlagene Projektion mit Wiederholung, Wiederholung mit gleicher und
anderer Antwort) werden deterministisch durchgespielt; geprüft werden
gepinnte Version, Antwort-Lücke, Zähler, Bewertungsbuch und Abschluss. Weil
alle Operationen dieselbe Sperre nehmen, entspricht jede nebenläufige
Ausführung einer dieser Abfolgen. Läuft in der CI auf PostgreSQL und MariaDB.

Derselbe Helfer hält auch die Sperre `v1_lifecycle`, die Migration,
Verifikation, Freigabe und Abbau der Version-1-Altdaten teilen
(`tests/local/migration/v1_lifecycle_lock_test.php`,
`docs/dev/v1-legacy-exit.md`).

## Entwürfe, Medien und Veröffentlichen (#43)

Für das Authoring gilt eine Sperre je Aktivität (`version_lifecycle_<id>`,
`version_manager::with_activity_lock()`) und **ein** Revisionszähler je
Entwurf (`elang_version.revision`). Jede Änderung am Entwurf erhöht ihn:
Untertitel und Lücken (`save_draft_content()`, `save_draft_cues()`) **und**
das Medium (`set_draft_media()`). Unter der Sperre wird die gespeicherte
Revision mit der des Aufrufers verglichen; weicht sie ab, wird abgelehnt
(`error_draftrevisionmismatch`) und nichts geschrieben.

- **Medienseite (`media.php`).** Das Formular trägt als Token den **ganzen**
  gezeigten Stand der Aktivität in drei verborgenen Feldern: `versionid`
  (gezeigter Entwurf, 0 = keiner), `revision` (dessen Revision, 0 ohne
  Entwurf) und `publishedid` (gezeigte veröffentlichte Version, 0 = keine;
  seit 2026120805). `version_manager::set_activity_media()` prüft unter
  **einer** Sperre — derselben, die jede Entwurfsänderung und jedes
  Veröffentlichen nimmt —, ob Entwurf **und** veröffentlichte Version noch
  die gezeigten sind und die Revision stimmt; ohne Entwurf ist nur Revision 0
  gültig. Ein Formular ohne Entwurf legt nur dann einen an, wenn es weiterhin
  keinen gibt **und** dieselbe Version veröffentlicht ist. Sonst
  `error_draftchanged` bzw. `error_draftrevisionmismatch`; die Seite zeigt
  `error_mediaformstale` und den aktuellen Stand. Es wird nie auf einen
  anderen Entwurf umgeschaltet, kein Entwurf angelegt, und die
  Datei-Entwurfsbereiche des Formulars werden nicht übernommen.
  - *Warum die veröffentlichte Version dazugehört:* A öffnet die Seite ohne
    Entwurf (veröffentlicht P1). B legt einen Entwurf an, ändert das Medium
    und veröffentlicht ihn als P2 — danach gibt es wieder keinen Entwurf.
    Mit Entwurf-ID und Revision allein (0/0) passte A's Formular weiterhin
    und hätte aus P2 einen Entwurf mit A's altem Formularinhalt angelegt.
    Veröffentlichte Versionen ändern sich nie, und jedes Veröffentlichen
    veröffentlicht einen neueren Entwurf; die ID der veröffentlichten Version
    steht daher ohne Entwurf für alles, was das Formular gezeigt hat (ein
    eigener Aktivitätszähler und damit ein DB-Feld sind nicht nötig). Wurde
    ein Entwurf nur angelegt und wieder verworfen, ist der gezeigte Stand
    unverändert, und das Formular gilt zu Recht weiter.
  - *Strenges Lesen:* `media_form::submitted_token()` liest die drei Felder
    so, wie sie gesendet wurden. Fehlt eines, ist es negativ oder keine
    reine Ziffernfolge, wird abgewiesen wie ein veraltetes Formular. Die
    PARAM_INT-Bereinigung allein reicht nicht: Sie behält `-1` und macht aus
    Unsinn `0` (= „kein Entwurf“); ein fehlendes Feld fiele auf den Vorgabewert
    zurück, den die Seite bei jedem Aufruf aus dem *aktuellen* Stand setzt.
- **Webservices.** `mod_elang_save_draft_cues`, `mod_elang_save_draft_version`,
  `mod_elang_set_draft_media` und `mod_elang_publish_version` verlangen
  `expectedrevision` (Pflichtparameter). Ihr Token ist (`versionid`,
  `expectedrevision`): die `versionid` benennt den Entwurf selbst; ist er
  inzwischen veröffentlicht oder ersetzt, gilt `error_versionnotadraft`. Einen
  Entwurf aus der veröffentlichten Version legt nur die Medienseite an, daher
  braucht nur ihr Token die veröffentlichte Version. `set_draft_media` gibt
  die neue Revision zurück.
- **Negative Token (seit 2026120805).** Intern bedeutet `-1` „Revision nicht
  prüfen“ — nur für vertrauenswürdige interne Aufrufer, die die einzige
  Referenz auf ihren Entwurf halten (V1-Migration, Wiederherstellung, Test-
  und Last-Fixtures). Ein Token aus einer Anfrage ist entweder einer, den der
  Server ausgegeben hat (0 oder mehr), oder er wird abgewiesen:
  in allen vier Webservices wirft `revision_token::from_request()`
  `invalid_parameter_exception` (`invalidparameter`), bevor irgendetwas
  gelesen oder geschrieben wird. Im Formularpfad weist schon
  `media_form::submitted_token()` ab (Meldung `error_mediaformstale`), und
  `set_activity_media()` selbst lehnt negative Werte vor der Sperre mit
  `error_draftrevisionmismatch` ab. Kein `max(0, …)` mehr, das einen nie
  ausgegebenen Token in eine gültige Revision umdeutet.
- **Veröffentlichen** bestätigt genau die Revision, die die veröffentlichende
  Person gesehen hat. Der Editor sendet nach dem Leeren des Autosaves seine
  aktuelle Revision; hat ein anderer Tab oder die Medienseite inzwischen
  etwas geändert, wird abgelehnt, und ein Neuladen zeigt den aktuellen Stand.
  Inhaltshash und Medium werden in derselben Transaktion unter derselben
  Sperre festgeschrieben.
- **Atomar.** Medienspalten und Dateibereiche des Entwurfs werden in einer
  Transaktion geschrieben, nach allen Prüfungen. Eine abgelehnte Datei
  (zwei Medien, falscher Typ, zu groß) ändert weder Dateien noch Spalten.

| Test | Deckt ab |
|---|---|
| `tests/local/domain/media_revision_test.php` | veraltetes Medienformular nach Veröffentlichen bzw. nach neuem Entwurf; Formular ohne Entwurf vs. inzwischen angelegter Entwurf; Speichern vs. Medienwechsel in beide Richtungen; Veröffentlichen vs. Autosave und Medienwechsel; fremde Entwurfs-ID; abgelehnte Datei — jeweils ohne jede Änderung (Versionszeilen, Cues, Dateien verglichen; Helfer `tests/fixtures/media_revision_fixture.php`) |
| `tests/local/domain/media_revision_nodraft_test.php` | **kein Entwurf → fremder Entwurf + Medium + Veröffentlichen → kein Entwurf** (mit Datei-Upload, der nicht übernommen wird und im eigenen Entwurfsbereich bleibt; Neuladen klappt); nichts veröffentlicht → erstes Veröffentlichen; fremde bzw. ältere veröffentlichte ID; Revision ohne Entwurf; negative Token in jeder Position — jeweils ohne jede Änderung |
| `tests/local/domain/media_revision_race_test.php` | echte Mehrprozess-Wettläufe mit Barriere (`tests/fixtures/barrier_race.php`, `authoring_operation.php`, dieselben Helfer wie die V1-Wettläufe): zwei Medienwechsel auf derselben Revision, Veröffentlichen ↔ Medienwechsel in beiden Reihenfolgen, Autosave vor Veröffentlichen, **Formular ohne Entwurf wartet auf die Sperre, während B seinen Entwurf als P2 veröffentlicht** (abgewiesen, kein Entwurf aus P2), zwei Formulare ohne Entwurf gleichzeitig (genau ein Entwurf); Wiederaufnahme nach Neuladen (nicht im Release-ZIP) |
| `tests/form/media_form_test.php` | Formular trägt `versionid`, `revision`, `publishedid`; `submitted_token()` weist fehlende, negative und nicht-numerische Felder ab |
| `tests/external/revision_token_test.php` | negative Token (`-1`, `-2`, `-1000000`) in allen vier Webservices als `invalidparameter` abgelehnt, ohne Änderung; der ausgegebene Token wird angenommen |
| `tests/external/set_draft_media_test.php`, `publish_version_test.php` | alte Revision über die Webservices abgelehnt, ohne Änderung |
| `tests/playwright/tests/media-revision.spec.ts` | zwei getrennte Browser-Kontexte: veraltete Medienseite wird abgelehnt, Neuladen klappt; Editor kann eine anderswo geänderte Revision nicht veröffentlichen, Neuladen zeigt das neue Medium (Traces immer an) |
| `js/tests/service.test.ts` | der Editor sendet die Revision beim Veröffentlichen und beim Medienwechsel |
