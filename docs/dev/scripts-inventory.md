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
| `cli/decommission_v1.php` | Abbau der V1-Altdaten prüfen (`--check`), freigeben (`--approve`) oder die Freigabe zurückziehen (`--revoke`); entfernt selbst nichts, das tut nur das nächste Plugin-Upgrade | `CLI_SCRIPT`; genau eine Option; Rückfrage bei `--approve` außer `--yes` | ja | Teil des Produkts (`v1-legacy-exit.md`) |
| `tests/playwright/` (Suite und `seed.php`) | Testdaten für Playwright anlegen, Browsertests | `CLI_SCRIPT` | **nein** (seit 2.1.0, Workflows nehmen den Checkout) | Pflichtlauf Playwright |
| `tests/load/` (`seed_large.php`, Szenarien) | Lasttest-Daten | `CLI_SCRIPT` | **nein** | k6/JMeter-Läufe |
| `tests/migration/seed_v1.php`, `tests/migration/assert_v2.php` | V1-Site befüllen, migriertes Ergebnis prüfen | `CLI_SCRIPT` | **nein** | Pflichtlauf Migration 1.3.5 → 2.x (kopiert aus dem Checkout) |
| `tests/fixtures/hold_learner_lock.php` | zweiter Prozess für den Nebenläufigkeitstest; schreibt nur Barrieredateien in ein übergebenes Verzeichnis | `CLI_SCRIPT`, `PHP_SAPI`, Argumentprüfung, nur PHPUnit-Site | nein — mit `attempt_lock_test` und `v1_lifecycle_lock_test`, die ihn starten, per `export-ignore` ausgeschlossen; CI läuft aus dem Checkout | `attempt_lock_test`, `v1_lifecycle_lock_test` (Ressource `v1_lifecycle`) |
| `tests/fixtures/learner_operation.php` | Kindprozess für `attempt_interleaving_test`: führt eine echte Versuchsoperation (Start, Antwort, Hinweis, Abschluss, Löschen) auf der PHPUnit-Site aus, synchronisiert über Barrieredateien | `CLI_SCRIPT`, `PHP_SAPI`, Argument-Allowlist, nur PHPUnit-Site (`phpunit_child_bootstrap.php`) | nein — mit `attempt_interleaving_test` ausgeschlossen | `attempt_interleaving_test` |
| `tests/fixtures/phpunit_child_bootstrap.php` | gemeinsamer Start der Kindprozesse: baut `$CFG` wie `lib/phpunit/bootstrap.php`, verbindet ausschließlich mit der PHPUnit-Site | `MOODLE_INTERNAL`, `PHP_SAPI`, `CLI_SCRIPT` | nein | beide Kindprozesse |
| übrige `tests/fixtures/*.php` | Testklassen | nur über PHPUnit geladen (Namespace-Klassen, kein Code auf Dateiebene) | ja | Tests |
| `tests/coverage/prepend.php`, `merge.php` | Coverage im CI-Webserver aufzeichnen, Berichte zusammenführen | `PHP_SAPI === 'cli-server'` und `pcov` bzw. `CLI_SCRIPT` | **nein** | CI-Coverage |
| `tests/coverage/keep.sh`, `plugindir.sh` | CI-Hilfen | Shell, nicht über das Web erreichbar | **nein** | CI-Coverage |
| `tools/mustache_check.php` | Mustache-Vorlagen prüfen | `PHP_SAPI !== 'cli'` → Abbruch | **nein** | lokale Prüfung |
| `tools/check_amd_builds.sh`, `tools/verify.sh` | Build-Artefakte bzw. statische Prüfungen lokal wie in der CI | Shell | **nein** | Entwicklung |
| `tools/cleanup_stale.sh` | entfernt in alten Arbeitskopien die vor alpha.66 erzeugten Bundle-Reste (`release-policy.md`) | Shell | **nein** | wird für ältere Checkouts weiter gebraucht |
| `.github/scripts/*.sh` | Gate-Kern: Stale files, PHPMD, Release-Gate, Ref-Auflösung des Releases und deren Fixtures | Shell; in den Workflows immer über `bash` aufgerufen (unabhängig vom Dateimodus) | **nein** | CI |
| `build.mjs` | baut das React-Bundle (`js/vendor/react/`) | Node, kein Web-Einstieg | ja (Quelle des ausgelieferten Bundles) | reproduzierbarer Build |
| `makefile` | lokale Sammelziele | make | **nein** | Entwicklung |

Entfernt: `tools/fix_phpdoc.php` (schrieb ungeschützt Dateien um; gelöscht im
Git-Index, in `db/removed_files.txt` eingetragen, der Stale-files-Check im
Gate-Kern schlägt an, falls es zurückkommt).

**Release- und Git-Deployment:** Das Release-ZIP enthält das Produkt samt
PHPUnit- und Behat-Tests (Moodle-Konvention), aber keine Werkzeuge, die eine
Testsite befüllen oder steuern. Ausnahme von der Konvention: die drei
Mehrprozess-Tests `attempt_lock_test`, `attempt_interleaving_test` und
`v1_lifecycle_lock_test` brauchen
CLI-Kindprozesse und fehlen deshalb mit diesen im ZIP; CI führt sie aus dem
Checkout aus, alle übrigen Tests bleiben im ZIP. Der Schritt „Refuse to publish a ZIP containing
build leftovers“ in `release-artefact.yml` lehnt ein Archiv ab, das sie enthält.
Ein Git-Deployment enthält alles; dort schützt jedes Skript sich selbst (Spalte
„Guard“). Wer von einem älteren ZIP aktualisiert, ersetzt das Verzeichnis
`mod/elang` vollständig, wie Moodle es für Plugin-Updates vorsieht; so
verschwinden auch die früher mitgelieferten Seed-Skripte.

Nachweise: `tests/write_entry_points_test.php` (jede Seite eingeordnet),
Behat `write_entry_points.feature`, CLI-Läufe der behaltenen Skripte gegen eine
Testsite (Release-Nachweis), Gate-Kern mit Negativ-Fixture.
