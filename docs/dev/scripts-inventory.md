# Ausführbare Skripte im Repository

Inventar aller Skripte, die nicht über Moodles Klassen- und Seitenmechanismus
laufen (#41): wozu sie da sind, wie sie gegen Ausführung über das Web
geschützt sind, ob sie im Release-ZIP landen (`.gitattributes`,
`export-ignore`) und warum sie bleiben. Ein Git-Deployment enthält **alle**
Dateien; deshalb hat jedes PHP-Skript seinen eigenen Guard, unabhängig davon,
ob es im ZIP ist: Die Sperre `PHP_SAPI !== 'cli'` → 404 ist die erste
Anweisung, vor `config.php` (#60). `tools/web_exposure.php` prüft das für jede
PHP-Datei des Checkouts und des ZIPs (`security-review.md` Abschnitt 3b).
Seitenskripte im Plugin-Wurzelverzeichnis stehen in
`write-entry-points.md`.

| Datei | Zweck | Guard | Im Release-ZIP | Bleibt, weil |
|---|---|---|---|---|
| `cli/migrate_v1.php` | V1-Migration prüfen (`--dry-run`) oder einreihen (`--execute`) | SAPI-Sperre (404), `CLI_SCRIPT`; genau eine Option; Rückfrage außer `--yes` | ja | Teil des Produkts (Administration) |
| `cli/decommission_v1.php` | Abbau der V1-Altdaten prüfen (`--check`), freigeben (`--approve`) oder die Freigabe zurückziehen (`--revoke`); entfernt selbst nichts, das tut nur das nächste Plugin-Upgrade | SAPI-Sperre (404), `CLI_SCRIPT`; genau eine Option; Rückfrage bei `--approve` außer `--yes` | ja | Teil des Produkts (`v1-legacy-exit.md`) |
| `tests/playwright/` (Suite und `seed.php`) | Testdaten für Playwright anlegen, Browsertests | SAPI-Sperre (404), `CLI_SCRIPT` | **nein** (seit 2.1.0, Workflows nehmen den Checkout) | Pflichtlauf Playwright |
| `tests/load/` (`seed_large.php`, Szenarien) | Lasttest-Daten | SAPI-Sperre (404), `CLI_SCRIPT` | **nein** | k6/JMeter-Läufe |
| `tests/migration/seed_v1.php`, `tests/migration/assert_v2.php` | V1-Site befüllen, migriertes Ergebnis prüfen | SAPI-Sperre (404), `CLI_SCRIPT` | **nein** | Pflichtlauf Migration 1.3.5 → 2.x (kopiert aus dem Checkout) |
| `tests/fixtures/hold_learner_lock.php` | zweiter Prozess für den Nebenläufigkeitstest; schreibt nur Barrieredateien in ein übergebenes Verzeichnis | `CLI_SCRIPT`, `PHP_SAPI`, Argumentprüfung, nur PHPUnit-Site | nein — mit `attempt_lock_test` und `v1_lifecycle_lock_test`, die ihn starten, per `export-ignore` ausgeschlossen; CI läuft aus dem Checkout | `attempt_lock_test`, `v1_lifecycle_lock_test` (Ressource `v1_lifecycle`) |
| `tests/fixtures/learner_operation.php` | Kindprozess für `attempt_interleaving_test`: führt eine echte Versuchsoperation (Start, Antwort, Hinweis, Abschluss, Löschen) auf der PHPUnit-Site aus, synchronisiert über Barrieredateien | `CLI_SCRIPT`, `PHP_SAPI`, Argument-Allowlist, nur PHPUnit-Site (`phpunit_child_bootstrap.php`) | nein — mit `attempt_interleaving_test` ausgeschlossen | `attempt_interleaving_test` |
| `tests/fixtures/phpunit_child_bootstrap.php` | gemeinsamer Start der Kindprozesse: baut `$CFG` wie `lib/phpunit/bootstrap.php`, verbindet ausschließlich mit der PHPUnit-Site | `MOODLE_INTERNAL`, `PHP_SAPI`, `CLI_SCRIPT` | nein | beide Kindprozesse |
| übrige `tests/fixtures/*.php` | Testklassen | nur über PHPUnit geladen (Namespace-Klassen, kein Code auf Dateiebene) | ja | Tests |
| `tests/coverage/prepend.php`, `merge.php` | Coverage im CI-Webserver (und in den vom Behat-Schritt gestarteten CLI-Skripten) aufzeichnen, Berichte zusammenführen | `PHP_SAPI === 'cli-server'` oder `cli` mit `ELANG_COVERAGE_CLI=1`, dazu `pcov` und `ELANG_COVERAGE_DIR`; bzw. `CLI_SCRIPT` | **nein** | CI-Coverage |
| `tests/coverage/cli_launcher.php` | startet ein Skript aus `cli/` per `include`, damit dessen Branches im Coverage-Lauf gemessen werden (#49) | `PHP_SAPI === 'cli'`, nur Skripte unter `mod/elang/cli/` | **nein** | Behat-Coverage-Zelle (`tests/behat/behat_mod_elang_cli.php`) |
| `tests/coverage/keep.sh`, `plugindir.sh` | CI-Hilfen | Shell, nicht über das Web erreichbar | **nein** | CI-Coverage |
| `tools/mustache_check.php` | Mustache-Vorlagen prüfen | `PHP_SAPI !== 'cli'` → Abbruch | **nein** | lokale Prüfung |
| `tools/reference_inventory.py`, `tools/dead_code_scan.sh`, `tools/knip.json` | Referenzinventar und Tot-Code-Scan (#48, `dead-code-inventory.md`); knip gepinnt im Skript | Python/Shell, nicht über das Web erreichbar | **nein** | lokale und CI-fähige Prüfung |
| `tools/check_amd_builds.sh`, `tools/verify.sh` | Build-Artefakte bzw. statische Prüfungen lokal wie in der CI | Shell | **nein** | Entwicklung |
| `tools/web_exposure.php` | ruft jede PHP-Datei eines Checkouts oder entpackten ZIPs über einen eigenen Webserver auf 127.0.0.1 auf (#60) | SAPI-Sperre (404) | **nein** | Gate-Kern (`.github/scripts/test-web-exposure.sh`), lokale Prüfung |
| `tools/cleanup_stale.sh` | entfernt aus alten Kopien die in `db/removed_files.txt` gelisteten Dateien und die vor alpha.66 erzeugten Bundle-Reste (`release-policy.md`) | Shell | **nein** | wird für ältere Checkouts weiter gebraucht |
| `.github/scripts/*.sh` | Gate-Kern: Stale files, PHPMD, Release-Gate, Ref-Auflösung des Releases und deren Fixtures | Shell; in den Workflows immer über `bash` aufgerufen (unabhängig vom Dateimodus) | **nein** | CI |
| `.github/scripts/*.py`, `.github/scripts/{sbom,check-reproducible-build,verify-release-asset,test-*}.sh`, `.github/sbom/` | Supply chain (#51/#55): Release-Gate-Entscheidung und Spec-Check, Workflow-Sicherheitsprüfung, SBOM, reproduzierbarer Build, Signaturprüfung, SCA-/Secret-Scan-Fixtures (`docs/dev/ci-security-policy.md`) | Python 3 / Shell / Node, nur CI und lokal; über `python3`/`bash`/`node` aufgerufen | **nein** (`.github/` ist `export-ignore`) | CI |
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
