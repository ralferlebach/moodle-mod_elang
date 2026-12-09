# Sicherung und Wiederherstellung

Eine Sicherung ist Eingabe von außen: von einer anderen Website, aus einer
älteren Version oder von Hand bearbeitet. Wohlgeformtes XML macht sie nicht
vertrauenswürdig. Umgesetzt in `backup/moodle2/restore_elang_stepslib.php`,
geprüft in `tests/backup/restore_integrity_test.php`,
`tests/backup/restore_scale_test.php` und `tests/local/domain/content_channel_test.php`.

## Regeln

1. **Alte IDs sind nur Mapping-Eingabe.** `elang.currentversionid` wird beim
   Einlesen leer gespeichert und erst am Ende gesetzt — ausschließlich auf eine
   Version, die diese Wiederherstellung für genau diese Aktivität angelegt und
   geprüft hat und die veröffentlicht ist. Fehlt das Mapping, bleibt die
   Aktivität unveröffentlicht; eine fremde numerische ID wird nie übernommen.
   `version_manager::get_published()` prüft zusätzlich zur Laufzeit Aktivität
   und Status und behandelt jeden anderen Zeiger als „nichts veröffentlicht"
   (mit Entwickler-Diagnose), damit auch Altbestände nie fremde Inhalte zeigen.
   Ebenso liest kein Lernenden-Webservice und kein Bericht einen Versuch, dessen
   gepinnte Version nicht zu seiner eigenen Aktivität gehört
   (`version_manager::attempt_version_is_own()`); der Bericht zeigt dann nichts,
   die Dienste antworten mit `error_noaccesstoattempt`. Nachweis über HTTP:
   `tests/behat/damaged_references.feature` (Seite, Transkript in allen vier
   Formaten, Berichtsdetail und Export).
2. **Dieselben Prüfungen wie beim Bearbeiten.** Jede Version muss
   speicherbar sein (`content_validator`), die Medienregel erfüllen
   (`media_policy`), und Regex-Antworten verlangen `mod/elang:useregex` der
   wiederherstellenden Person im Zielkontext. Die aktuelle Version muss
   außerdem veröffentlichbar sein (`version_validator`). Datensätze, die schon
   strukturell nicht passen (keine ganze Zahl, ungültiges UTF-8, doppelter
   Schlüssel oder doppelte Hinweisstufe), werden beim Einlesen gar nicht erst
   geschrieben.
3. **Keine Teilveröffentlichung, keine stille Umdeutung.** Eine Version, die
   eine Prüfung nicht besteht, wird mitsamt Dateien und den darauf gepinnten
   Versuchen entfernt; das Wiederherstellungsprotokoll nennt Versionsnummer
   und Grund in der Sprache der Person. Eine Regex-Antwort wird nie in eine
   wörtliche umgewandelt, wiederhergestellte Punktzahlen werden nie neu
   berechnet. Die übrige Kurswiederherstellung läuft weiter (Moodle-Konvention:
   Warnung statt Abbruch des ganzen Kurses).
4. **Versuche nur mit eindeutiger Zuordnung.** Ein Versuch bleibt nur, wenn
   die lernende Person und die Version gemappt sind, die Version zu dieser
   Aktivität gehört und veröffentlicht oder archiviert ist (nie ein Entwurf)
   und die Zähler zur Version passen. Eine Antwort bleibt nur, wenn ihre Lücke
   zur Version ihres Versuchs gehört und ihre Werte zulässig sind (Versuche
   und Hinweisstufe ganzzahlig und nicht negativ, Hinweisstufe höchstens 10,
   `accepted` 0 oder 1, bekannter Ergebnisstatus, „akzeptiert" nur bei
   Treffer). Die gespeicherten Summen eines Versuchs müssen **genau** aus den
   mitwiederhergestellten Antworten folgen — beantwortet, exakt, korrekt, mit
   Hinweis, die Punktzahl jeder Antwort und des Versuchs (mit den Abzügen der
   wiederhergestellten Version, wie `attempt_manager` rechnet). Neu bewertet
   wird dabei nichts: jede Antwort behält ihr historisches Ergebnis. Fehlt
   eine Antwort (fremde Lücke, fehlerhafte Zeile) oder passt eine Summe nicht,
   wird der ganze Versuch mit `restore_reason_inconsistentattempt` ausgelassen
   statt mit falschen Summen behalten oder stillschweigend umgezählt. Die
   Regeln stehen in `classes/local/domain/restored_attempts.php`. Nicht
   zugeordnete Lernende werden
   dokumentiert ausgelassen — ein Versuch ohne Person ergibt keinen Sinn, und
   eine fremde Benutzer-ID wird nie übernommen. Gleiches gilt für den Autor
   (`usermodified`): ungemappt heißt 0. Die V1-Herkunft wird dagegen nie
   übernommen: Eine Wiederherstellung ist eine Kopie, keine lokale Migration.
   `options`, `v1state`, `v1digest`, `v1discrepancies`, `v1approveddigest`,
   `migrationapproveduserid` und `migrationapprovedtime` bleiben leer
   (`docs/dev/v1-legacy-exit.md`).
5. **Status-Invarianten.** Höchstens eine veröffentlichte Version (die, auf
   die der Zeiger zeigt; andere als „veröffentlicht" markierte werden
   archiviert) und höchstens ein Entwurf.
6. **Inhalts-Hash.** Für veröffentlichte und archivierte Versionen wird der
   Hash aus dem tatsächlich wiederhergestellten Inhalt und den Dateien neu
   berechnet. Bei einer echten Kopie ist er identisch mit der Quelle (Test).

## Bewertungsskalen

Eine negative `grade` ist nach Moodle-Konvention minus eine Skalen-ID. Die
Sicherung annotiert sie (`annotate_ids('scale', 'grade')`), so dass die Skala
mitreist; die Wiederherstellung setzt `grade` auf minus die ID der Zielkopie
(gleiche Website-Skala → dieselbe ID; Kursskala → neue Kopie im Zielkurs).
Fehlt die Skala in der Sicherung (z. B. vorher gelöscht), wird die Aktivität
**ohne Bewertung** wiederhergestellt, das Bewertungselement entsprechend
angepasst und eine Warnung protokolliert — nie eine zufällige Ziel-ID, nie
stillschweigend. Punktbewertung, „keine Bewertung" und vorhandene Versuche
behalten ihre Bedeutung.

## Was nicht geprüft wird

Die Wiederherstellung ruft keine externen URLs ab. Medien-URLs und
Anbieter-Referenzen werden nur auf Form und Allowlist geprüft.
