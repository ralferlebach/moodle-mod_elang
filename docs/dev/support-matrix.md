# Unterstützte Versionen — Vertrag und Abgleich (Stand 10.12.2026, 2026120805)

Abgleich der offiziellen Moodle-Anforderungen mit dem, was das Plugin
erklärt (`version.php`, README, Plugin-Verzeichnis), und dem, was die CI
tatsächlich ausführt (#50, #31). Grundsatz: **erklärt wird nur, was getestet
wird — und was erklärt ist, wird vollständig getestet.** Seit 2026120804 ist
dieser Grundsatz kein Vorsatz mehr, sondern ein Gate.

## Maschinenlesbarer Vertrag und Gate

| Datei | Rolle |
|---|---|
| `.github/support-matrix.json` | der Vertrag: erklärter Bereich, offizielle PHP- und Datenbankgrenzen je Release, erklärte Datenbankfamilien, zu prüfende Workflows |
| `.github/scripts/check-support-matrix.py` | prüft `version.php`, README und alle Matrizen gegen den Vertrag; Exit 0 = konsistent, 1 = Befund, 2 = Eingabe nicht lesbar (Werkzeugfehler ist nie PASS) |
| `.github/scripts/test-support-matrix.sh` | 33 Positiv-/Negativfixtures, je eine isolierte Kopie mit genau einem Bruch, dazu die ausgeführten `CI complete`-Skripte mit simulierten Job-Ergebnissen |
| Job `support-contract` in `moodle-ci.yml` | führt beides bei jedem Push/PR aus; `phpunit` hängt davon ab, `CI complete` wartet darauf |

Die Prüfung verlangt:

1. `version.php`: `requires = 2024100700`, `supported = [405, 503]`, `MATURITY_STABLE`;
   der erklärte Bereich enthält nur Releases, deren offizielle Anforderungen im
   Vertrag stehen (ein `supported = [405, 504]` scheitert).
2. README, Abschnitt „Requirements": nennt jede erklärte Version, PHP 8.1 und
   8.4, PostgreSQL, MariaDB, MySQL und `supported = [405, 503]`.
3. PHPUnit (`moodle-ci.yml` Job `phpunit` **und** `moodle-release.yml` Job `ci`):
   jede erklärte Version mit ihrer **niedrigsten und höchsten** offiziellen
   PHP-Version und auf **jeder** erklärten Datenbankfamilie; keine Zelle
   außerhalb der offiziellen PHP-Grenzen, kein Image unter dem offiziellen
   Minimum, keine nicht erklärte Version, `main` nie in einer blockierenden
   Matrix; die Dienste nehmen ihr Image aus der Zelle.
4. Behat (`moodle-ci.yml` und `moodle-release.yml`): jede erklärte Version.
5. Playwright (`playwright.yml`) und Installation/Backup/Restore des echten
   Release-ZIPs (`release-artefact.yml`): niedrigste **und** höchste erklärte
   Version.
6. Migration 1.3.5 → 2.x (`migration-v1.yml`): nur erklärte Versionen wählbar,
   Vorgabe ist die niedrigste.
7. `CI complete` (Entwicklung) wartet auf `lint-php`, `lint-js`,
   `support-contract`, `phpunit`, `behat`; `CI complete` (Release) auf
   `gate-core` und `ci` — und liest von jedem dieser Jobs `needs.<job>.result`
   (Warten allein genügt nicht: `if: always()` startet das Gate auch nach einem
   roten Job).
8. Seit 2026120805: Die blockierenden Jobs (PHPUnit, Behat, Release-`ci`,
   Playwright, ZIP-Installation) tragen kein `continue-on-error` — weder auf
   Job-Ebene (auch kein Ausdruck wie `matrix.moodle == 'MOODLE_503_STABLE'`)
   noch auf einem Testschritt. Einzige Ausnahme ist der im Vertrag benannte
   informative Schritt „PHP Copy/Paste Detector" (`declared.informational_steps`,
   siehe [ci-gates.md](ci-gates.md): phpcpd meldet Duplikate nur).

### Negativfixtures (DoD)

`bash .github/scripts/test-support-matrix.sh` — jede Zeile ein eigener Fall,
erwarteter Exitcode und erwartete Meldung werden geprüft:

| Fall | erwartet |
|---|---|
| unveränderter Stand | Exit 0 |
| **Moodle 5.3 fehlt** in PHPUnit (Entwicklung), PHPUnit/Behat (Release), Behat, Playwright, ZIP-Installation | je Exit 1 mit „declared release MOODLE_503_STABLE …" bzw. „highest declared release … not covered" |
| 5.3 auf PostgreSQL 16 | Exit 1, „below the official minimum pgsql 17" |
| Zelle PHP 8.1 entfernt (#31) | Exit 1, „not executed with PHP 8.1" |
| PHP 8.4 auf Moodle 4.5 | Exit 1, „outside the official 8.1–8.3" |
| MySQL für 5.3 entfernt | Exit 1, „not executed on mysql" |
| Dienst-Image fest verdrahtet statt aus der Zelle | Exit 1 |
| `main` in blockierender Matrix, nicht erklärte 4.4 in einer Matrix | je Exit 1 |
| `version.php` nur bis 5.2 bzw. bis 5.4 | je Exit 1 |
| README nennt 5.3 nicht | Exit 1 |
| `CI complete` wartet nicht auf `support-contract` | Exit 1 |
| Migration bietet nicht erklärte Version an | Exit 1 |
| **5.3 nicht blockierend gemacht**: Job-`continue-on-error: ${{ matrix.moodle == 'MOODLE_503_STABLE' }}` (PHPUnit), Testschritt-`continue-on-error` (Behat), `continue-on-error: true` im Release-`ci` bzw. in Playwright | je Exit 1, „makes a failing cell non-blocking" bzw. „a failure there would not block" |
| `CI complete` wartet auf `phpunit`, wertet aber dessen Ergebnis nicht aus | Exit 1, „never reads needs.phpunit.result" |
| **ausgeführtes `CI complete`-Skript** (Entwicklung) mit `phpunit=failure` (rote 5.3-Zelle), `cancelled`, `skipped`, `behat=failure` | je Exit ≠ 0; Positivkontrolle alle `success` → Exit 0 |
| **ausgeführtes `CI complete`-Skript** (Release) mit `ci=failure` (rote 5.3-Zelle) bzw. `gate-core=failure` (Qualitätsgate) | je Exit ≠ 0; Positivkontrolle → Exit 0 |
| fehlender Workflow, kaputter Vertrag | Exit 2 („cannot check"), nie PASS |

Damit belegt die Fixture-Reihe DoD2 („Negative CI-Fixture demonstriert
blockierende Fehler auf Stable 5.3 und Qualitätsgate") in beiden Richtungen:
Eine Matrix ohne 5.3, eine 5.3-Zelle unter dem offiziellen Minimum und eine
nicht blockierende 5.3-Zelle werden vom Vertrags-Check abgelehnt; eine rote
5.3-Zelle oder ein rotes Qualitätsgate macht das tatsächliche Gate-Skript rot.
GitHub wertet eine Matrix-Job-Gesamtheit als `failure`, sobald eine Zelle ohne
`continue-on-error` scheitert — genau diese Voraussetzung prüft Punkt 8.
Die Fixtures laufen im Job `support-contract` (`moodle-ci.yml`), von dem
`phpunit` und `CI complete` abhängen.

Rohlog: `support_matrix_fixtures.log` im Nachweispaket.

## Offizielle Anforderungen der Moodle-Releases

Quellen, gelesen am 09.12.2026 und erneut am 10.12.2026 geprüft (unverändert):
Release-Notes unter
[moodledev.io/general/releases/4.5](https://moodledev.io/general/releases/4.5),
[…/5.0](https://moodledev.io/general/releases/5.0),
[…/5.1](https://moodledev.io/general/releases/5.1),
[…/5.2](https://moodledev.io/general/releases/5.2),
[…/5.3](https://moodledev.io/general/releases/5.3) sowie die
PHP-Tabelle unter [docs.moodle.org/en/PHP](https://docs.moodle.org/en/PHP) („Moodle 4.5 (LTS) requires PHP 8.1
to 8.3", „Moodle 5.0 requires PHP 8.2 to 8.4", „Moodle 5.1 requires PHP 8.2 to
8.4", „Moodle 5.2 requires PHP 8.3 to 8.4", „Moodle 5.3 (LTS) … requires PHP 8.3
to 8.4"). PHP 8.5 nennt keine dieser Quellen.

| Moodle | Release | PHP | PostgreSQL | MariaDB | MySQL | Upgrade ab |
|---|---|---|---|---|---|---|
| 4.5 LTS | 07.10.2024 | 8.1–8.3 | 13 | 10.6.7 | 8.0 | 4.1.2 |
| 5.0 | 14.04.2025 | 8.2–8.4 | 14 | 10.11.0 | 8.4 | 4.2.3 |
| 5.1 | 06.10.2025 | 8.2–8.4 | **15** | 10.11.0 | 8.4 | 4.2.3 |
| 5.2 | 20.04.2026 | 8.3–8.4 | 16 | 10.11.0 | 8.4 | 4.4 |
| 5.3 LTS | 05.10.2026 | 8.3–8.4 | 17 | 11.4.0 | 8.4 | 4.4 |

Korrektur gegenüber dem Stand 08.12.: PostgreSQL-Minimum von 5.1 ist 15, nicht
14. Die CI nutzt dort PostgreSQL 16; am Ergebnis ändert das nichts.

Die Release-Notes nennen jeweils nur das PHP-Minimum und „PHP 8.x is supported
too"; das Maximum stammt aus der PHP-Tabelle von docs.moodle.org. Wörtlich
(10.12.2026): 4.5 „minimum PHP version 8.1.0", 5.0/5.1 „minimum PHP 8.2.0",
5.2 „minimum PHP 8.3.0 (increased in this Moodle version)", 5.3 „minimum PHP
8.3.0. PHP 8.4.x is supported too."

Nicht erklärt: Microsoft SQL Server (4.5–5.1: 2017, 5.2/5.3: 2019) und Aurora
MySQL 8.0 (5.0–5.3) — von Moodle unterstützt, hier nie getestet; Oracle 19c
(nur 4.5; „Oracle Database is no longer supported from Moodle LMS 5.0").

## Delta-Abgleich: offizielle Anforderungen, `version.php`, README, CI, Plugin-Verzeichnis

Stand 2026120805. „=" heißt deckungsgleich; jede Abweichung ist benannt und
begründet. Spalte „Nachweis" unterscheidet **L** (Laufzeit: Test tatsächlich
ausgeführt), **S** (statisch: Code-/Konfigurationsprüfung ohne Ausführung) und
**A** (ausstehend: definiert, aber auf dem Freeze-SHA noch nicht gelaufen).

| Gegenstand | Offiziell (Moodle) | `version.php` | README | CI-Matrix (blockierend) | Plugin-Verzeichnis (Owner trägt ein) | Delta / Nachweis |
|---|---|---|---|---|---|---|
| Moodle-Bereich | 4.5 LTS, 5.0, 5.1, 5.2, 5.3 LTS sind aktuelle Releases | `requires = 2024100700`, `supported = [405, 503]` | 4.5–5.3, Tabelle | PHPUnit 15 Zellen + Behat 5 Zellen (alle fünf), Playwright und ZIP-Install/Restore 4.5 + 5.3 | „Supported Moodle versions": **4.5, 5.0, 5.1, 5.2, 5.3** (nicht mehr, nicht weniger) | = ; Gate: `check-support-matrix.py` (S), 15 PHPUnit-/5 Behat-Zellen grün auf `5c6e590` (L, [48670602018](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48670602018)) |
| Moodle `main` | Entwicklungszweig | nicht erklärt | „not a support claim" | nur `*-experimental`, nicht blockierend | nicht eintragen | = |
| PHP 4.5 | 8.1–8.3 | — (keine Plugin-eigene Grenze) | 8.1–8.3 | 8.1 (MySQL 8.0), 8.2, 8.3 | entfällt (Formular kennt keine PHP-Angabe; nur Beschreibungstext) | = ; 8.1: S (PHPCompatibility im Gate-Kern) + L (Zelle 4.5/8.1/MySQL 8.0, grün in [48670602018](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48670602018/job/149596797018) auf `5c6e590`: 1440 Tests, 1 Skip) |
| PHP 5.0 / 5.1 | 8.2–8.4 | — | 8.2–8.4 | 8.2, 8.3, 8.4 | Beschreibungstext | = ; 8.2/8.3/8.4: L (48670602018) |
| PHP 5.2 / 5.3 | 8.3–8.4 | — | 8.3–8.4 | 8.3, 8.4 | Beschreibungstext | = ; L (5.2/8.3+8.4, 5.3/8.3+8.4 bisherige Zellen) |
| PHP 8.5 | in keiner Quelle genannt | — | nicht genannt | nicht getestet | nicht angeben | = |
| PostgreSQL | 13 / 14 / 15 / 16 / 17 | — | 13+ … 17+ | 16 (4.5–5.2), 17 (5.3) | Beschreibungstext | = ; über Minimum, je Zelle geprüft (S), L |
| MariaDB | 10.6.7 / 10.11 / 10.11 / 10.11 / 11.4 | — | 10.6.7+ … 11.4+ | 10.11 (4.5–5.2), 11.4 (5.3) | Beschreibungstext | = ; L |
| MySQL | 8.0 / 8.4 / 8.4 / 8.4 / 8.4 | — | 8.0+ / 8.4+ | 8.0 (4.5), 8.4 (5.0–5.3) | Beschreibungstext | = ; A (alle MySQL-Zellen neu seit 2026120804) |
| SQL Server, Aurora | unterstützt | — | „not tested and therefore not declared" | keine | nicht als unterstützt angeben | bewusste Einschränkung, dokumentiert |
| Oracle | nur 4.5 (19c) | — | nicht genannt | keine | nicht angeben | bewusste Einschränkung |
| Upgrade-Pfad Moodle | 4.5: ab 4.1.2; 5.0/5.1: ab 4.2.3; 5.2/5.3: ab 4.4 | — | — | — | — | betrifft den Core, nicht das Plugin |
| Upgrade-Pfad Plugin | — | 1.3.5 → 2.1.0 | Abschnitte „Scheduled Tasks"/„Provenance" (Migration aus 1.x) | `migration-v1.yml` 4.5 (L, grün 48481969809) | Release-Notes-Text | 5.3 nur über `upgrade_test.php` + V1-Restore (L in jeder Zelle) — Grenze siehe unten |
| Wartungspolitik | — | — | „Moodle release support": gepflegt wird nur „the most recent major release … as well as the most recent LTS release" (heute beides 5.3) | — | Beschreibungstext | **Delta (Owner):** Ein Zweig deckt 4.5–5.3 ab und wird auf allen fünf getestet; der Boilerplate-Text sagt nur, welche Releases Bugfix-Pflege erhalten, nicht welche unterstützt sind. Kein Widerspruch zum Vertrag, aber missverständlich — Formulierung ist eine Owner-Entscheidung, hier nicht geändert |
| Reifegrad / Release | — | `MATURITY_STABLE`, `2.1.0` | — | `release-artefact.yml` verweigert Tag ≠ Reifegrad | „Maturity: Stable", „Version name: 2.1.0" | = |

**Plugin-Verzeichnis (moodle.org/plugins/mod_elang), Ist am 10.12.2026:** Es
führt nur die 1.x-Reihe des ursprünglichen Autors; neueste Version
`stable-1.3.5` vom 10.09.2018 mit „Supported software: Moodle 3.4, Moodle 3.5".
Einen 2.x-Eintrag gibt es nicht. Delta zum Repository daher vollständig: Beim
Hochladen von 2.1.0 trägt der Owner die Werte der Spalte „Plugin-Verzeichnis"
ein. Das Formular ist kein Repository-Inhalt und wird vom Gate nicht erfasst
(Owner-Schritt bei Veröffentlichung); die Werte stehen hier, damit der Eintrag
gegen `version.php` geprüft werden kann. Das Verzeichnis liest Bereich und
Reifegrad selbst aus `version.php` des hochgeladenen ZIPs; abweichende
Handeingaben wären der einzige mögliche Fehler.

## Was das Plugin erklärt

| Ort | Angabe |
|---|---|
| `version.php` | `requires = 2024100700` (4.5), `supported = [405, 503]`, `MATURITY_STABLE`, Release `2.1.0` — unverändert, die Entscheidung verlangt keine Änderung |
| `README.md` | Tabelle oben: Moodle 4.5–5.3, PHP 8.1–8.4 innerhalb der Grenzen jeder Version, PostgreSQL, MariaDB und MySQL ab dem jeweiligen offiziellen Minimum; SQL Server/Aurora ausdrücklich nicht |
| Plugin-Verzeichnis (moodle.org/plugins/mod_elang) | führt nur Version 1.x des ursprünglichen Autors (zuletzt `stable-1.3.5`, Moodle 3.4/3.5); ein 2.x-Eintrag existiert nicht. Beim Hochladen von 2.1.0 sind genau die Versionen aus `version.php` anzugeben: **Moodle 4.5, 5.0, 5.1, 5.2, 5.3** — nicht mehr. Das Formular ist kein Repository-Inhalt und daher nicht vom Gate erfasst; es ist ein Owner-Schritt bei der Veröffentlichung. |

## Was die CI ausführt

PHPUnit-Zellen, identisch in `moodle-ci.yml` (Push/PR außer `main`) und
`moodle-release.yml` (Push/PR auf `main`, dort zusätzlich Behat in jeder Zelle):

| Moodle | PHP (min / … / max) | PostgreSQL | MariaDB | MySQL |
|---|---|---|---|---|
| 4.5 | 8.1, 8.2, 8.3 | 16 (PHP 8.2) | 10.11 (PHP 8.3) | **8.0 (PHP 8.1)** |
| 5.0 | 8.2, 8.3, 8.4 | 16 (PHP 8.4) | 10.11 (PHP 8.2) | 8.4 (PHP 8.3) |
| 5.1 | 8.2, 8.3, 8.4 | 16 (PHP 8.3) | 10.11 (PHP 8.2) | 8.4 (PHP 8.4) |
| 5.2 | 8.3, 8.4 | 16 (PHP 8.3) | 10.11 (PHP 8.4) | 8.4 (PHP 8.4) |
| 5.3 | 8.3, 8.4 | 17 (PHP 8.3, Coverage) | 11.4 (PHP 8.4) | 8.4 (PHP 8.3) |

Fünfzehn Zellen statt acht. **Keine bisherige Zelle wurde entfernt**; neu sind
4.5/8.1/MySQL 8.0, 5.0/8.3/MySQL, 5.0/8.4/PostgreSQL, 5.1/8.2/MariaDB,
5.1/8.4/MySQL, 5.2/8.4/MySQL und 5.3/8.3/MySQL. Jede Zelle startet nur ihre
eigene Datenbank (Dienst mit leerem Image wird nicht angelegt).

Weitere Pfade:

| Pfad | Wo | Versionen |
|---|---|---|
| Installation | jede PHPUnit-/Behat-Zelle (`moodle-plugin-ci install`) | alle |
| Upgrade (Plugin-Versionen, V1-Schema aus Fixtures) | `tests/upgrade_test.php` in jeder PHPUnit-Zelle | alle × alle DB |
| Upgrade 1.3.5 → 2.x mit V1-Originalschema | `migration-v1.yml` (Push auf `development`/`main`, manuell wählbar 4.5–5.2) | 4.5 automatisch |
| Backup/Restore (Code) | `tests/backup/*`, V1-Restore-Tests in jeder PHPUnit-Zelle | alle × alle DB |
| Installation, Nutzung, Backup und Restore **des Release-ZIPs** | `release-artefact.yml` | 4.5 und 5.3 (PostgreSQL 16/17) |
| Browser (Behat, Chrome) | `moodle-ci.yml` Job `behat` | alle (MariaDB 10.11 bzw. 11.4) |
| Browser (Playwright, Chromium + Firefox) | `playwright.yml` | 4.5 und 5.3 |
| `main` | `phpunit-experimental`, `behat-experimental` | nur informativ |

Begründete Grenze: Die echte 1.3.5-Migration ist auf 5.3 nicht wählbar, weil
`migration-v1.yml` PostgreSQL 16 und das Verzeichnislayout vor `public/`
voraussetzt. Der Upgradepfad selbst ist auf 5.3 durch `upgrade_test.php` und die
V1-Restore-Tests in allen drei 5.3-Zellen abgedeckt; die Prüfung verlangt, dass
nur erklärte Versionen wählbar sind und 4.5 die Vorgabe bleibt.

## PHP-Untergrenze (#31) — bewusste Entscheidung

Moodle 4.5 erlaubt PHP 8.1, und das Plugin erklärt 8.1 (README, keine
Plugin-eigene Anhebung über `environment.xml`). Bis 2026120803 führte die CI
8.1 nicht mehr aus und prüfte nur statisch (PHPCompatibility `testVersion 8.1-`).
Das war eine erklärte, aber nicht ausgeführte Kombination.

Entscheidung 2026120804: Die Untergrenze bleibt **PHP 8.1** und soll wieder
**zur Laufzeit** belegt werden — Zelle Moodle 4.5 / PHP 8.1 / MySQL 8.0 in beiden
blockierenden Matrizen.

**Nachtrag 2026121700:** Der Laufzeitnachweis liegt vor. Die Zelle Moodle 4.5 /
PHP 8.1 / MySQL 8.0 lief auf `5c6e590` grün
([Job 149596797018](https://github.com/ralferlebach/moodle-mod_elang/actions/runs/48670602018/job/149596797018):
1440 Tests, 27875 Assertions, 1 Skip, keine Fehler), ebenso die übrigen 14
PHPUnit- und 5 Behat-Zellen (CI-Nachabnahme 11.12.2026, #50 geschlossen). Der
folgende Absatz ist der historische Stand vor diesem Lauf.

Ehrliche Einordnung des Nachweisstands (2026120805): Für PHP 8.1 liegt heute
**nur ein statischer Nachweis** vor (PHPCompatibility `testVersion 8.1-`, auf
GitHub grün u. a. auf 3b09138). Der Laufzeitnachweis ist **ausstehend**: Die
8.1-Zelle ist definiert und vom Gate erzwungen, wurde aber noch nie ausgeführt —
lokal gibt es kein PHP 8.1 (nur 8.3), und auf GitHub lief seit 2026120804 kein
Stand mit diesen Workflows (b4be2bc enthielt die Workflow-Änderungen nicht).
Bis zum grünen Lauf auf dem Freeze-SHA ist „PHP 8.1 unterstützt" eine
statisch gestützte Erklärung, kein Laufzeitergebnis. Scheitert die Zelle, ist
das ein echter Befund (Code anpassen oder Untergrenze per Owner-Entscheidung
anheben und Upgrade-Pfad dokumentieren); der Vertrag wird nicht eigenmächtig
geändert. PHPCompatibility bleibt als schneller statischer Wächter
im Gate-Kern. Die Alternative — 8.1 nicht mehr zu erklären — hätte den
Laufzeitvertrag gegenüber Moodle 4.5 eingeschränkt, ohne dass ein technischer
Grund dafür vorliegt (PHPCompatibility meldet keinen 8.2+-Gebrauch).
Das Gate verhindert, dass die Zelle wieder stillschweigend verschwindet.

## Offener externer Schritt

Die neuen Zellen sind lokal nicht ausführbar (kein MySQL, kein PHP 8.1 in der
Sandbox); ihr erster Lauf geschieht auf GitHub nach dem Push des Owners. Erst
danach werden die mit **A** markierten Zeilen der Delta-Tabelle zu **L**. Lokal
belegt sind die Konsistenz des Vertrags (Exit 0), alle Negativfixtures und
`actionlint` der geänderten Workflows.
