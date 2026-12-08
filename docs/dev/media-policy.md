# Medienregel

Eine Regel für alle Kanäle — Formular (`media.php`), Webservice
`set_draft_media`, V1-Migration, Wiederherstellung und Veröffentlichung.
Umgesetzt in `classes/local/domain/media_policy.php`; die zentrale
Persistenzstelle ist `version_manager::set_draft_media()`.

## Erlaubte Kombinationen

| Art (`mediakind`) | Spalten | Dateien |
|---|---|---|
| keine (`NULL`) | keine URL, kein Anbieter | keine Medien-, keine Vorschaudatei |
| `file` | keine URL, kein Anbieter; `mediamime` aus dem Dateiinhalt | genau eine Mediendatei (Audio/Video), höchstens ein Vorschaubild (JPEG, PNG, GIF, WebP — kein SVG) |
| `url` | absolute `http(s)`-URL mit Host, ohne Zugangsdaten, ohne Leer-/Steuerzeichen oder Backslash, ≤ 2048 Zeichen | keine |
| `provider` | Anbieter aus der Allowlist (`provider_registry`), normalisierte Referenz | keine |

Eine Version ohne Medium ist ein dokumentierter, zulässiger Modus (reine
Textübung) und darf veröffentlicht werden. Jede andere Mischung wird beim
Veröffentlichen und Wiederherstellen abgelehnt (`error_mediacombination` u. a.).

## Dateien

* Der Typ wird aus den ersten Bytes bestimmt (`finfo`, Moodle setzt die
  Erweiterung `fileinfo` voraus) — nicht aus Dateiname, Dateiauswahl oder einem
  vom Client gesendeten MIME-Hinweis. Eine in `.mp4` umbenannte HTML-Seite und
  ein SVG als Vorschaubild werden abgelehnt.
* Höchstens eine Datei je Bereich, Größe höchstens das Kurs-/Website-Limit;
  geprüft, bevor irgendetwas kopiert wird. `file_save_draft_area_files()`
  bekommt an der zentralen Stelle dieselben Optionen wie der Dateimanager.
  Dasselbe Größenlimit gilt beim Veröffentlichen und beim Wiederherstellen
  (`assert_version_media()`): eine Kopie in einen Kurs mit kleinerem Limit
  oder ein Entwurf, dessen Datei das inzwischen gesenkte Limit übersteigt,
  wird nicht veröffentlicht bzw. die Version verworfen. Eine Ausnahme für
  Altbestände gibt es nicht; eine V1-Aktivität mit zu großer Datei bleibt mit
  Diagnose unmigriert, bis das Limit angehoben ist.
* Entwurfsbereiche werden immer im Benutzerkontext der handelnden Person
  gelesen; nichts Fremdes wird kopiert. Eine Draft-Item-ID, die nur im
  Benutzerkontext einer anderen Person existiert, wird mit
  `error_foreigndraftarea` abgelehnt, statt als „leer" das Medium zu löschen.
  Moodle speichert unbenutzte IDs nicht; eine ID, die nirgends existiert, ist
  von einem eigenen geleerten Bereich nicht zu unterscheiden und gilt als
  leer — das ist es, was das Formular schickt, wenn die Datei entfernt wurde.
* `pluginfile.php` liefert weiterhin objekt- und versionsgebunden aus
  (`user_can_access_version_file`) und zusätzlich nur, wenn sowohl der von
  Moodle gespeicherte Typ als auch der Inhalt der Datei (erste Bytes) erlaubt
  sind (`media_policy::is_servable()`). Eine Datei mit erlaubtem
  gespeichertem Typ, aber HTML-, SVG- oder Skript-Inhalt wird nie
  ausgeliefert; gesendet wird der gespeicherte Typ mit
  `X-Content-Type-Options: nosniff`.

## Externe Medien

Das Plugin ruft keine externe URL serverseitig ab (es gibt im Plugin keinen
HTTP-Client-Aufruf; ein Test sucht danach). URL-Medien und Anbieter-Einbettungen
lädt der Browser der Lernenden. Anbieter-Einbettungen erscheinen bei aktivierter
Einstellung `mod_elang/providerconsent` erst nach Zustimmung; vorher geht kein
Request an den Anbieter. Nach Zustimmung wird nur die datensparsame
Einbettungsadresse geladen (`youtube-nocookie.com`, `player.vimeo.com`) mit
`referrerpolicy="strict-origin"`. Nachweis: `tests/playwright/tests/consent.spec.ts`
mit lokalem Ersatz für jeden Anbieter-Host — kein Live-Test gegen Anbieter.
Details zu den Anbietern: `provider-embeds.md`.

Tests: `tests/local/domain/media_policy_test.php`.
