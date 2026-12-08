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

`finish_attempt()` und `delete_attempt()` nehmen eine Projektion entgegen
(Bewertungsbuch, Aktivitätsabschluss) und führen sie innerhalb der Sperre aus,
nachdem der Zustand festgeschrieben ist. Gleichzeitige Abschlüsse und
Löschungen derselben Person projizieren daher in der Reihenfolge, in der sie
festgeschrieben wurden; ein veralteter Wert kann nicht zuletzt geschrieben
werden. Scheitert die Projektion (z. B. Bewertungsbuch nicht erreichbar), ist
der Abschluss trotzdem gespeichert, und ein erneuter Abschluss — idempotent —
führt die Projektion erneut aus.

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
