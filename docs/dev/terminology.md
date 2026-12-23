# Verbindliche Terminologie

Dieses Dokument legt fest, wie die zentralen Begriffe von mod_elang heißen — auf
Englisch als Referenzsprache und auf Deutsch. Für alle weiteren Sprachen
beschreibt es die Prinzipien, nicht die Wörter: die gehören der
AMOS-Übersetzungsgemeinschaft.

Es steht hier, weil die Terminologie bisher nur implizit in den Sprachdateien
definiert war. Vier Review-Runden haben dieselben Begriffe wiederholt
korrigieren müssen, und ohne festgehaltene Entscheidung passiert das wieder,
sobald jemand Neues übersetzt.

## Die Begriffe

| Englisch (sichtbar) | Deutsch | Nicht verwenden |
|---|---|---|
| subtitle | Untertitel | cue, Cue, Block, Segment |
| transcript | Transkript | Abschrift, Mitschrift |
| gap | Lücke | Leerstelle, Auslassung |
| hint | Hinweis | Hilfe, Tipp |
| full transcript with answers | Musterlösung | Lösungstranskript |
| worksheet | Arbeitsblatt | — |
| attempt | Versuch | Durchgang |
| participant (Moodle-Teilnehmerliste, Abschluss, Berichtsfilter) | Teilnehmer/in | Person, Nutzer/in |
| learner (wer eine Übung bearbeitet) | Lernende/r | Schüler/in, Student/in |
| user (Konto, nur in Admin- und Prüfmeldungen) | Nutzer/in | — |
| embedded player | eingebetteter Player | Rahmen, Frame, iframe |
| video dictation | Video-Diktat | Sprachübung, Hör-Garten |

Die vier Ergebniszustände heißen durchgehend gleich — in der Oberfläche, im
Bericht und in den Datenschutzbeschreibungen:

| Englisch | Deutsch |
|---|---|
| exact | exakt |
| recognised | erkannt |
| incorrect | falsch |
| empty | leer |

## cue gegen subtitle

`cue` ist der korrekte Terminus der WebVTT-Spezifikation und bleibt dort, wo
tatsächlich das Datenobjekt gemeint ist:

- in Bezeichnern (`editor_addcue`, `cuekey`, `validate_cuewhere`),
- in der Datenbank,
- in `error_*`, `validate_*`, `verify_*` und `import_*` — also in Meldungen, die
  sich an Administration und Fehlersuche richten.

In allem, was eine lehrende Person beim Erstellen einer Übung sieht, heißt es
**subtitle** beziehungsweise **Untertitel**. Die W3C-Spezifikation selbst nennt
den typischen Fall eines cue „one subtitle", und für eine Autorenoberfläche ist
das die verständlichere Bezeichnung.

Ein Bezeichner wird deshalb **nicht** umbenannt, wenn sich seine Beschriftung
ändert. `editor_addcue` heißt weiterhin so und trägt den Text „Add subtitle".
Das sieht auf den ersten Blick inkonsistent aus, ist aber richtig: eine
Umbenennung von String-IDs verwirft in AMOS jede bestehende Übersetzung.

## Prinzipien für weitere Sprachen

**Ein Begriff, ein Wort.** Wenn eine Sprache für „Untertitel" zwei mögliche
Wörter hat, wird eines gewählt und überall verwendet — auch dort, wo das andere
im Einzelfall schöner klänge.

**Der Produktname wird nicht übersetzt, sondern entschieden.** „Video-Diktat"
ist keine Übersetzung von „Video dictation", sondern die deutsche Benennung
derselben Sache. Andere Sprachen setzen den Namen ebenfalls nicht mechanisch aus
„Video" und „Diktat" zusammen, sondern wählen, was in dieser Sprache eine solche
Übung heißt. Wo das ohne muttersprachliche Entscheidung geschah, steht es im
Kopf der jeweiligen Sprachdatei.

**Rollen werden nicht benannt, Berechtigungen schon.** „Nur für Lehrende" ist
falsch, weil eine Site diese Rolle vielleicht nicht hat; „nur für berechtigte
Lehrende" beschreibt, was tatsächlich zählt — eine Capability.

**Zählangaben brauchen keine Kongruenz.** Statt „{$a} Untertitel" wird
„Untertitel: {$a}" geschrieben. Im Deutschen ist das eine Stilfrage, im
Polnischen, Tschechischen, Ukrainischen, Sorbischen, Finnischen, Ungarischen
und Türkischen ist es der Unterschied zwischen richtig und falsch: dort hängt
die Form des Substantivs von der Zahl ab, und Sorbisch hat zusätzlich einen
Dual. Die Regel gilt deshalb für alle Sprachen, damit der englische Quellstring
überall dieselbe Form hat.

**Keine mechanische Ableitung zwischen verwandten Sprachen.** `zh_tw` wurde
nicht aus `zh_cn` konvertiert, `dsb` nicht aus `hsb`, `ca` nicht aus `es`. Der
teuerste Fehler dieses Projekts entstand genau so: eine Ersetzungsregel machte
im brasilianischen Paket aus „Pontuação média" — dem Durchschnitt — das
sinnlose „Pontuação mídia". Wortersetzung ist nur dort zulässig, wo die
Bedeutung eindeutig ist, und muss auf Wortgrenzen laufen.

**Regionalpakete überschreiben nur, was sich unterscheidet.** `es_mx` und
`pt_br` erben von `es` und `pt`. Was dort gleich liest, bleibt im Elternpaket,
damit es nicht zweimal gepflegt werden muss.

Im Deutschen ist „Untertitelblock“ die Wiedergabe von „cue“ und gilt
deshalb wie dieses nur in Administrations- und Prüfmeldungen.

## Volle und partielle Pakete, AMOS

- **Volle Pakete** deklarieren genau die Schlüssel des Englischen. Jedes Paket,
  das nicht ausdrücklich als regional benannt ist, muss voll sein.
- **Partielle Pakete** sind genau `es_mx` und `pt_br` (`REGIONAL_PACKS` in
  `tests/lang_strings_test.php`). Sie erben von `es` bzw. `pt` und deklarieren
  nur, was sich unterscheidet — nie einen Schlüssel, den Englisch nicht hat.
- **Ausgeliefert wird nur Englisch.** `.gitattributes` schließt `lang/*` aus dem
  Archiv aus und nimmt `lang/en/` wieder auf; nach der Aufnahme ins
  Plugin-Verzeichnis ist AMOS die Quelle aller anderen Sprachen. Die Pakete
  bleiben im Repository, damit sie nach AMOS hochgeladen werden können.
- Neue englische Strings werden zentral übersetzt; bis dahin schlägt die
  Paritätsprüfung für die vollen Pakete fehl — gewollt, damit keine Sprache
  stillschweigend zurückbleibt.

## Der Sprachvertrag (#46)

Was ein Mensch auf dem Bildschirm, in der Kommandozeile oder im Aufgabenlog
liest, kommt aus der Language API — mit strukturierten Platzhaltern
(`{$a->name}`), nicht aus Text, der im Code zusammengesetzt wird:

- **Kein Kleben.** Nicht `get_string('x') . ': ' . $wert`, nicht
  `` `${strings.x}: ${wert}` ``, nicht `{t('x')}: {wert}` — Wortstellung und
  Satzzeichen gehören der Sprache (französisch mit Leerzeichen vor dem
  Doppelpunkt, rechts-nach-links in umgekehrter Reihenfolge).
- **Listen** werden mit `get_string('listsep', 'langconfig')` verbunden, nicht
  mit einem festen Komma.
- **Einheiten und Zahlen** kommen aus dem Paket (`editor_sizekb`) bzw. aus
  `Intl.NumberFormat` mit der Seitensprache (1,5 MB im Deutschen).
- **Fehlermeldungen**: angezeigt wird eine Servermeldung nur, wenn sie eine
  Moodle-Exception ist; alles andere bekommt die eigene Meldung des Plugins.
  Kann core/str selbst nicht laden, zeigen Editor und Player die vom Server in
  der Seitensprache gerenderte Meldung (`data-loaderror`).
- **Entscheidungsdaten sind sprachneutral.** Befunde der V1-Prüfung gehen als
  Bezeichner und Argumente in den Freigabe-Digest ein, nicht als übersetzter
  Text; sonst wäre eine auf Deutsch geprüfte Migration auf Englisch nicht
  freizugeben.

### Was die Prüfungen absichern

| Prüfung | Was sie absichert |
|---|---|
| `tests/lang_strings_test.php` | Schlüsselgleichheit voller Pakete, partielle Pakete nur mit bekannten Schlüsseln, Platzhalterparität, keine doppelten IDs, PHP lädt, was deklariert scheint, Browser-Tests prüfen existierende Labels, Doppelpunkt nur in Capability-IDs, zusammengesetzte IDs haben Strings |
| `tests/lang_contract_test.php` | jede im Code wörtlich genannte ID ist deklariert (PHP, Mustache, AMD, TS); jeder vom Editor benutzte Schlüssel steht in `STRING_KEYS`, jeder vom Player gelesene wird geladen; englische Zählangaben ohne Pluralform; abgelehnte Begriffe dieser Tabelle stehen nicht in sichtbarem Text; nur Englisch wird ausgeliefert, partielle Pakete haben Eltern |
| `tools/i18n_scan.php` (+ `tools/test_i18n_scan.sh`) | kein sichtbarer Text an der Language API vorbei in PHP (Tokenizer), AMD, TS/TSX, Mustache; Ausnahmen nur begründet in `tools/i18n_scan_exceptions.txt`, verwaiste Ausnahmen scheitern |
| `tests/behat/i18n.feature` | Admin-Überschrift, Aktivitätsbezeichnung und Stilllegungs-Blocker in EN und DE, jeweils mit dem Text aus dem Paket, nie dem der anderen Sprache |
| `tests/playwright/tests/i18n.spec.ts` | provozierter String-Ladefehler in Editor und Player, EN und DE |

Terminologie prüft der Vertrag nur, wo ein Wort eindeutig falsch ist. Was ein
Begriff in einer Sprache sein soll, entscheidet dieses Dokument, und danach die
muttersprachliche Abnahme.

## Offene Punkte für die muttersprachliche Abnahme

Gefunden bei der Umsetzung von #46; die Entscheidung liegt beim Owner bzw. den
Übersetzenden, nicht bei der Entwicklung. Die Prüfung in
`lang_contract_test::test_terminology_rules_out_rejected_words` führt sie
namentlich, damit die Liste nur kürzer werden kann.

| String | Sprache | Befund |
|---|---|---|
| `modulename_help` | de | „Segment“ für eine Untertitelzeile |
| `cuepausemode_help` | de | „Durchgang“ — hier im Sinn von „Durchlauf“, nicht „Versuch“; ggf. umformulieren |
| `error_importtoomanycues` | es_mx, pt_br | Regionalpakete überschreiben den String noch in der alten Form „{$a->count} subtítulos/legendas“ (Zahl vor dem Substantiv); bei der nächsten Pflege der Regionalpakete auf „Label: Zahl“ umstellen oder die Überschreibung entfernen |
