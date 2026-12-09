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
