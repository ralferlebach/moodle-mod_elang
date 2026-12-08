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
* Entwurfsbereiche werden immer im Benutzerkontext der handelnden Person
  gelesen. Eine fremde Draft-Item-ID ist dort leer: es wird nichts Fremdes
  kopiert.
* `pluginfile.php` liefert weiterhin objekt- und versionsgebunden aus
  (`user_can_access_version_file`) und zusätzlich nur erlaubte Typen
  (`media_policy::is_servable()`); HTML, SVG oder Skript werden aus den
  Medien- und Vorschaubereichen nie ausgeliefert.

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
