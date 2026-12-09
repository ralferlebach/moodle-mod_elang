# Inhaltsregeln und Ressourcengrenzen

Ein Ort für alle harten Grenzen: was gespeichert werden darf, wie groß es
werden darf und was das Bewerten einer Antwort höchstens kostet. Maßgeblich ist
der Code; die Konstanten stehen in `classes/local/domain/content_validator.php`,
`classes/local/grading/answer_evaluator.php`, `classes/local/domain/media_policy.php`,
`classes/local/import/subtitle_parser.php` und `classes/external/submit_response.php`.

## Ein Validator, alle Eingänge

Jeder Weg, auf dem Übungsinhalt in die Datenbank gelangt, fragt denselben Kern:

| Eingang | Prüfung |
|---|---|
| Editor, ganzer Entwurf (`save_draft_content`, Webservice `save_draft_version`) | `content_validator::assert_storable()` vor dem Löschen des alten Inhalts |
| Editor, einzelne Untertitelblöcke (`save_draft_cues`, Webservice `save_draft_cues`) | dieselbe Prüfung für das Delta, danach Mengenprüfung für die ganze Version |
| Veröffentlichen (Webservice `publish_version`, V1-Migration, Testfixtures) | `version_manager::assert_publishable()`: speicherbar + veröffentlichbar (`version_validator`) + Medienregel (`media_policy`) — ohne Schalter, ohne Ausnahme |
| Wiederherstellung | Strukturprüfung je Datensatz beim Einlesen, danach dieselben drei Prüfungen je Version (siehe `restore.md`) |
| V1-Migration | baut den Inhalt aus Altzeilen und veröffentlicht über `publish()`; scheitert die Prüfung, wird die Aktivität vollständig zurückgerollt |

Zwei Stufen, bewusst getrennt: **speicherbar** (alles, was überhaupt in der
Datenbank stehen darf — auch ein halbfertiger Entwurf) und **veröffentlichbar**
(was Lernende bekommen dürfen: mindestens ein Untertitelblock und eine Lücke,
Zeiten in Ordnung, Lücken innerhalb ihres Textes, lückenlose Hinweisstufen).

Ein Verstoß liefert eine lokalisierte Fehlermeldung (`error_*` in allen 26
Sprachpaketen), schreibt nichts (Transaktion) und protokolliert keine Inhalte
von Lernenden.

## Grenzen

| Was | Grenze | Begründung |
|---|---|---|
| Importdatei (WebVTT/SRT) | 2 MiB, 4000 Untertitel, 5000 Zeichen je Zeile | `subtitle_parser` |
| Untertitelblöcke je Version | 4000 | wie der Import; eine 90-minütige Aufnahme hat einige hundert |
| Lücken je Untertitelblock | 100 | |
| Lücken je Version | 10 000 | |
| Akzeptierte Antworten je Lücke | 50 | |
| Hinweise je Lücke | 10; Stufen 1–10, eindeutig | |
| Text eines Untertitelblocks | 10 000 Zeichen | |
| Lösung, einfache Antwortvariante | 1000 Zeichen | auch ganze Diktatsätze passen |
| Regulärer Ausdruck | 500 Zeichen, siehe unten | |
| Hinweistext | 2000 Zeichen | |
| Schlüssel (`cuekey`, `gapkey`) | 1–40 Zeichen | Spaltenlänge |
| Lückenlink | 255 Zeichen, nur `http(s)://` mit Host | Spaltenlänge, `media_policy::is_http_url()` |
| Eingabelänge einer Lücke (`maxlength`) | 0–1000; wirksam höchstens 500 | `submit_response::MAX_RESPONSE_LENGTH` |
| Zeiten | ganze Millisekunden, 0 bis 24 h | |
| Lückenposition | `charstart`, `charlength` ≥ 0, Ende ≤ 10 000 | Zeichen, nicht Bytes |
| Punktabzug | endliche Zahl 0–1 | |
| Medien-URL | 2048 Zeichen | |
| Mediendauer | 0–86 400 s | |
| Mediendatei, Vorschaubild | je höchstens eine; Größe ≤ Kurs-/Website-Limit | `media_policy` |

Gesamtgrenzen je Version (alle Lücken und Felder zusammen, #45) — die
Einzelgrenzen allein ließen zehntausendfache Mengen zu:

| Was | Grenze | Begründung |
|---|---|---|
| Akzeptierte Antworten | 20 000 | 10 000 Lücken × 50 wären 500 000; ein reales Diktat hat wenige je Lücke |
| Hinweise | 20 000 | |
| Antwortvarianten als regulärer Ausdruck | 1000 | jede wird beim Speichern kompiliert und gegen Proben geprüft |
| Zeichen Text (Transkripte, Lösungen, Antworten, Hinweise, Schlüssel, Links) | 4 000 000 | eine 90-minütige Vorlesung hat ca. 100 000; begrenzt, was eine Anfrage, ein Import oder eine Sicherung den Server halten und speichern lässt |

Geprüft wird zuerst nur gezählt (`content_validator::assert_budget()`), bevor
irgendeine Einzelprüfung (UTF-8, Regex-Proben) läuft — ein übergroßer Inhalt
wird abgelehnt, ohne dass Arbeit in ihn fließt. Nach einer Delta-Speicherung
werden dieselben Summen gegen die gespeicherte Version geprüft
(`assert_version_size()`, in derselben Transaktion: bei Überschreitung bleibt
der Entwurf unverändert). Beim Wiederherstellen werden die Summen während des
Einlesens mitgezählt; sobald eine Version eine Grenze überschreitet, wird sie
verworfen und der Rest ihrer Zeilen nicht mehr geschrieben.

Zahlen werden streng gelesen: `1.5`, `1e3`, `NaN`, `INF` oder ein Array sind
keine ganze Zahl und werden abgelehnt, nicht stillschweigend gerundet.

## Unicode

Alle Texte müssen gültiges UTF-8 sein (`mb_check_encoding`). Positionen und
Längen zählen Unicode-Codepoints — in PHP (`core_text`) wie im Editor
(`js/src/studio/text.ts`, `Array.from()`), so dass ein Emoji aus der Supplementary Plane,
ein kombinierendes Zeichen, CJK oder Rechts-nach-links-Text dieselben
Positionen hat. Eine Antwort mit ungültigem UTF-8 gilt als nicht passend, statt
einen Fehler auszulösen. Die sprachdidaktische Normalisierung der
Bewertung ist unverändert.

## Reguläre Ausdrücke

* Beim Speichern: kompilierbar, höchstens 500 Zeichen, und ein Durchlauf gegen
  vier kurze adversariale Probetexte innerhalb des Budgets. Muster wie `(a+)+`
  oder `(a|a)*` werden mit `error_regextoocostly` abgelehnt.
* Beim Bewerten: jede Ausführung läuft mit `pcre.backtrack_limit` = 100 000
  und `pcre.recursion_limit` = 10 000. Die Werte werden nur für diesen einen
  Aufruf gesetzt und im `finally` wiederhergestellt; der Rest der Anfrage —
  auch Moodle selbst — läuft mit den PHP-Werten. Ein erschöpftes Budget zählt
  als „passt nicht" für diese Variante; protokolliert wird nur der PCRE-Code,
  nicht der Text der Lernenden.
* Regex-Antworten brauchen `mod/elang:useregex` — beim Speichern wie bei der
  Wiederherstellung im Zielkontext.

## Bewertungskosten

Eine Antwort (höchstens 500 Zeichen) wird gegen Lösung und höchstens 50
Varianten (je höchstens 1000 Zeichen) geprüft. Die Jaro-Ähnlichkeit läuft nur,
wenn eine in linearer Zeit berechnete obere Schranke den Schwellenwert
überhaupt erreichen kann; die Schranke ist exakt eine obere Grenze und ändert
kein Ergebnis (Eigenschaftstest mit festem Seed).

## Budget in der CI

Gemessen und als Test festgeschrieben (PHPUnit, Moodle 4.5 und 5.3, PHP 8.3):

| Fall | Budget | gemessen lokal |
|---|---|---|
| Validieren einer Version an **allen** Gesamtgrenzen zugleich (4000 Blöcke, 10 000 Lücken, 20 000 Antworten davon 1000 verschiedene reguläre Ausdrücke, 20 000 Hinweise, genau 4 000 000 Zeichen) | < 20 s, < 64 MB über der Nutzlast (auf PHP 8.1 nur die Zeit: dort lässt sich der Spitzenspeicher nicht zurücksetzen) | 0,19 s (4.5, PostgreSQL 16), 0,20 s (4.5, MariaDB 10.11), 0,24 s (5.3, PostgreSQL 17); Nutzlast im Speicher 32,8–33,2 MB, Spitzenspeicher der Prüfung 0,4 MB darüber |
| Ablehnung von je einem Block, einer Lücke, einer Antwort, einer Regex-Antwort, einem Hinweis oder einem Zeichen über der Grenze | < 2 s | 0,001–0,10 s, durch Zählen, vor den Einzelprüfungen |
| Delta-Speicherung, die die gespeicherte Version über das Zeichenbudget hebt | abgelehnt, Entwurf unverändert | `content_channel_test` |
| Wiederherstellung einer Version über dem Zeichen- bzw. Regex-Budget | Version verworfen, Grund im Protokoll | `restore_integrity_test` |
| Bewerten an den Grenzen, Varianten ohne gemeinsame Zeichen | < 0,5 s | < 0,05 s |
| Bewerten an den Grenzen, Varianten mit gleichen Zeichen | < 5 s | ca. 1,5 s |

Tests: `tests/local/domain/content_validator_test.php` (Grenzen, Unicode,
Fuzzing mit festem Seed, Budget), `tests/local/grading/grading_budget_test.php`,
`tests/local/domain/content_channel_test.php` (dieselben ungültigen Fixtures
gegen alle Eingänge). Es werden keine produktiven Systeme belastet.
