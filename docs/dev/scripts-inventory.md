# Ausführbare Skripte im Repository

Inventar aller Skripte, die nicht über Moodles Klassen- und Seitenmechanismus
laufen (#41): wozu sie da sind, wie sie gegen Ausführung über das Web
geschützt sind, ob sie im Release-ZIP landen (`.gitattributes`,
`export-ignore`) und warum sie bleiben. Ein Git-Deployment enthält **alle**
Dateien; deshalb hat jedes PHP-Skript seinen eigenen Guard, unabhängig davon,
ob es im ZIP ist. Seitenskripte im Plugin-Wurzelverzeichnis stehen in
`write-entry-points.md`.

| Datei | Zweck | Guard | Im Release-ZIP | Bleibt, weil |
|---|---|---|---|---|
| `cli/migrate_v1.php` | V1-Migration prüfen (`--dry-run`) oder einreihen (`--execute`) | `CLI_SCRIPT`; genau eine Option; Rückfrage außer `--yes` | ja | Teil des Produkts (Administration) |
| `cli/decommission_v1.php` | V1-Tabellen prüfen (`--check`) oder entfernen (`--execute`) | `CLI_SCRIPT`; genau eine Option; Rückfrage außer `--yes` | ja | Teil des Produkts (`v1-legacy-exit.md`) |
| `tests/playwright/seed.php` | Testdaten für Playwright anlegen | `CLI_SCRIPT` | ja (Moodle-Konvention: `tests/` wird ausgeliefert) | Pflichtlauf Playwright |
| `tests/load/seed_large.php` | Lasttest-Daten | `CLI_SCRIPT` | ja | k6/JMeter-Läufe |
| `tests/migration/seed_v1.php`, `tests/migration/assert_v2.php` | V1-Site befüllen, migriertes Ergebnis prüfen | `CLI_SCRIPT` | ja | Pflichtlauf Migration 1.3.5 → 2.x |
| `tests/fixtures/hold_learner_lock.php` | zweiter Prozess für den Nebenläufigkeitstest; schreibt nur Barrieredateien in ein übergebenes Verzeichnis | `CLI_SCRIPT`, `PHP_SAPI`, Argumentprüfung, nur PHPUnit-Site | ja | `attempt_lock_test` |
| übrige `tests/fixtures/*.php` | Testklassen | nur über PHPUnit geladen (Namespace-Klassen, kein Code auf Dateiebene) | ja | Tests |
| `tests/coverage/prepend.php`, `merge.php` | Coverage im CI-Webserver aufzeichnen, Berichte zusammenführen | `PHP_SAPI === 'cli-server'` und `pcov` bzw. `CLI_SCRIPT` | **nein** | CI-Coverage |
| `tests/coverage/keep.sh`, `plugindir.sh` | CI-Hilfen | Shell, nicht über das Web erreichbar | **nein** | CI-Coverage |
| `tools/mustache_check.php` | Mustache-Vorlagen prüfen | `PHP_SAPI !== 'cli'` → Abbruch | **nein** | lokale Prüfung |
| `tools/check_amd_builds.sh`, `tools/verify.sh` | Build-Artefakte bzw. statische Prüfungen lokal wie in der CI | Shell | **nein** | Entwicklung |
| `tools/cleanup_stale.sh` | entfernt in alten Arbeitskopien die vor alpha.66 erzeugten Bundle-Reste (`release-policy.md`) | Shell | **nein** | wird für ältere Checkouts weiter gebraucht |
| `.github/scripts/*.sh` | Gate-Kern: Stale files, PHPMD, Release-Gate und seine Fixtures | Shell | **nein** | CI |
| `build.mjs` | baut das React-Bundle (`js/vendor/react/`) | Node, kein Web-Einstieg | ja (Quelle des ausgelieferten Bundles) | reproduzierbarer Build |
| `makefile` | lokale Sammelziele | make | **nein** | Entwicklung |

Entfernt: `tools/fix_phpdoc.php` (schrieb ungeschützt Dateien um; gelöscht im
Git-Index, in `db/removed_files.txt` eingetragen, der Stale-files-Check im
Gate-Kern schlägt an, falls es zurückkommt).

Nachweise: `tests/write_entry_points_test.php` (jede Seite eingeordnet),
Behat `write_entry_points.feature`, CLI-Läufe der behaltenen Skripte gegen eine
Testsite (Release-Nachweis), Gate-Kern mit Negativ-Fixture.
