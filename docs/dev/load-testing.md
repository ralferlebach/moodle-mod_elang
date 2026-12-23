# Last, Performance und Wiederanlauf (#52)

Dieses Dokument beschreibt, was gemessen wird, wogegen, mit welchen Budgets, und
wie Ausfälle mitten in einer Operation geprüft werden. Es ersetzt die Fassung
bis 2026120803; die bisherigen Messungen stehen gekürzt im Anhang.

Drei Ebenen, drei Werkzeuge:

| Ebene | Werkzeug | Läuft | Gate |
|---|---|---|---|
| Plugin-Code ohne HTTP: Budgets je Operation, N+1, Speicher, Nebenläufigkeit, Querypläne | `tests/load/bench.php` + `tests/load/budgets.json` | jede Push-CI in den Zellen 4.5/PostgreSQL 16, 4.5/MariaDB 10.11, 5.3/PostgreSQL 17 (`moodle-ci.yml` und seit 0805 `moodle-release.yml`, Schritt „Performance budgets and query plans") | **blockierend**, im Release-Gate Pflicht |
| Wiederanlauf nach Ausfall (DB, File API, Task, Locks, Gradebook) | `tests/load/restart_test.php`, `restart_task_test.php` | jede PHPUnit-Zelle der Matrix | **blockierend** |
| HTTP-Last einer Lernendensitzung (Inhalt + Medium) | k6 (`load-k6.yml`) und JMeter (`load-jmeter.yml`) | manuell, wegwerfbare Site auf dem Runner | Lauf scheitert bei Fehler/Abweichung; Latenz nur im Gate-Profil |

## 1. Leistungsbudgets (AK1, AK2, DoD1)

### Was `bench.php` misst

`bench.php` läuft auf der initialisierten PHPUnit-Site (nie auf einer echten
Site; der Kindprozess-Bootstrap `tests/fixtures/phpunit_child_bootstrap.php`
erzwingt das) und ruft die Einstiegspunkte des Plugins so auf, wie sie im
Betrieb aufgerufen werden: die Webservice-Funktionen über core
`external_api::call_external_function()` (Parameterprüfung, Kontext,
Capability, Rückgabebereinigung — nur ohne HTTP und Token-Lookup), Bericht und
Exporte über ihre Klassen, Backup/Restore über die Controller, die
V1-Migration über `v1_migrator`.

| Gruppe | Operationen |
|---|---|
| Lesen (Lernende) | `get_attempt_exercise`, `get_attempt_cues` (Seite à 50), `get_attempt_state` |
| Schreiben (Lernende) | `start_attempt`, `submit_response` (jede dritte Antwort zuerst falsch), `request_hint`, `finish_attempt` (inkl. Gradebook/Completion) |
| Authoring | `save_draft_version` (ganzer Entwurf), `save_draft_cues` (ein Untertitel), `get_version_content`, `set_draft_media`, `publish_version`, Entwurf aus veröffentlichter Version |
| Bericht | Übersichtsseite (50 Zeilen), Aggregat |
| Filter (seit 0805) | gefilterte Seite (Zustand + Zeitraum, wie `report.php`), deren Anzahl für die Seitennavigation, Personenfilter-Liste |
| Export | Bericht als CSV, XLSX und PDF (core dataformat, XLSX/PDF mit dem Formatter aus `report.php`; beide bauen das Dokument im Speicher), Transkript DOCX/ODT/TXT |
| Backup (seit 0805 getrennt) | Backup der Aktivität mit Nutzerdaten (`backup_controller`, Import-Modus) |
| Restore (seit 0805 getrennt) | Restore genau dieses Backups in einen neuen Kurs mit Nutzerdaten (`restore_controller`) |
| Migration | V1-Aktivität (Simulator) nach V2 |
| Nebenläufigkeit | acht Lernendenprozesse, gemeinsam freigegeben, je eine vollständige Sitzung |

Zwei Aktivitätsgrößen: **klein** = 50 Untertitel × 1 Lücke (reale Höraufgabe),
**groß** = 1000 Untertitel × 2 Lücken = 2000 Lücken (weit über jeder realen
Übung, ein Viertel der erlaubten 4000 Untertitel). Je Größe 30 Lernende
nacheinander (je 20 Antworten, Hinweis, Abschluss) — das füllt den Bericht —,
eine Sonde, die **jede** Lücke beantwortet, und die acht parallelen Prozesse.
Lese- und Berichtsoperationen werden 20-mal wiederholt.

Je Operation: Anzahl, p50/p95/p99/max (ms), Fehler, Datenbankabfragen
(Lesen/Schreiben, `perf_get_reads/writes`), Spitzenspeicher (PHP ≥ 8.2:
`memory_reset_peak_usage()` vor jeder Operation). Hardware, PHP, Moodle und
Datenbank stehen im Kopf jeder Ausgabe und im JSON.

### Zuordnung Szenario → Budget → Messung → Gate (Stand 2026120805)

Jedes Szenario aus #52 AK1 hat mindestens eine Operation in `bench.php`, je
Operation ein Budget in `tests/load/budgets.json` für **klein** und **groß**
(Abfragen, p95, Spitzenspeicher; Fehler immer 0), eine Messung auf **beiden
Datenbankfamilien** und einen blockierenden Gate-Schritt. Jede Messung enthält
je Operation und Größe `n`, p50/p95/p99/max, Fehler, Abfragen min/max mit
Lese-/Schreibanteil und Spitzenspeicher (JSON-Felder `p50`, `p95`, `p99`,
`errors`, `qmin`/`qmax`, `reads`/`writes`, `peakmb`).

| Szenario (AK1) | Operationen (`bench.php`) | Budget (`budgets.json`) | zusätzlicher Wächter | Messung |
|---|---|---|---|---|
| Lesen (Lernende) | `read.get_attempt_exercise`, `read.get_attempt_cues`, `read.get_attempt_state`, `full.read.get_attempt_state`, `concurrent.read.*` | je Operation × klein/groß | `flat_queries` (keine Zunahme klein → groß) | Tabelle unten, `bench_*` |
| Schreiben (Lernende) | `write.start_attempt`, `write.submit_response`, `concurrent.write.start_attempt`, `concurrent.write.submit_response` | dto. | `flat_queries`; N+1-Sonde: Antwort 1 = letzte Antwort (2000 bei „groß") | dto. |
| Hinweis | `write.request_hint`, `concurrent.write.request_hint` | dto. | `flat_queries` | dto. |
| Abschluss (inkl. Gradebook/Completion) | `write.finish_attempt`, `full.write.finish_attempt` (alle Lücken beantwortet), `concurrent.write.finish_attempt` | dto. | `flat_queries` | dto. |
| Bericht | `report.list_page`, `report.aggregate` | dto. | `flat_queries`; Queryplan | dto. |
| Filter | `report.list_filtered`, `report.count_filtered`, `report.filter_users` (**neu 0805**) | dto. (neu) | `flat_queries`; Queryplan (3 neue Anweisungen) | „Neue Szenarien 2026120805" |
| Export | `export.report_csv`, `export.report_xlsx`, `export.report_pdf` (**XLSX/PDF neu 0805**), `export.transcript_docx/odt/txt` | dto. | `flat_queries`; Speicherbudget (PDF 17 MB → Budget 39 MB) | Tabelle unten bzw. „Neue Szenarien" |
| Authoring | `authoring.get_version_content`, `save_draft_cues`, `save_draft_version`, `set_draft_media`, `publish_version`, `new_draft_from_published` | dto. | `flat_queries` für die inkrementellen Operationen; ganze Entwürfe linear, absolut budgetiert | Tabelle unten |
| Backup | `backup.activity` (**neu 0805**, vorher Teil von `restore.backup_and_restore`) | dto. (neu), linear | — | „Neue Szenarien 2026120805" |
| Restore | `restore.activity` (**neu 0805**, Restore genau dieses Backups) | dto. (neu), linear | — | dto. |
| Migration 1.x → 2.x | `migration.migrate_activity` | dto., linear | — | Tabelle unten |
| konkurrierende Nutzer | acht Lernendenprozesse, gemeinsam freigegeben (`concurrent.*`) | eigene Budgets (+10 Abfragen) | `failedprocesses = 0` | dto. |
| Querypläne (AK2) | `--explain`: heiße Pfade inkl. Filter, über den aufzeichnenden Treiber | jede Anweisung auf einer Plugin-Tabelle hat einen nutzbaren Index | — | Abschnitt 2 |

**Gate:** Schritt „Performance budgets and query plans" (`bench.php --explain`
gegen `budgets.json`, danach `tests/load/test-bench-gate.sh`) in den Zellen
4.5 / PHP 8.2 / PostgreSQL 16, 4.5 / PHP 8.3 / MariaDB 10.11 und 5.3 / PHP 8.3 /
PostgreSQL 17 — in `moodle-ci.yml` (Job `phpunit`, jeder Push/PR außer `main`;
`CI complete` wartet darauf) und **seit 2026120805 auch in `moodle-release.yml`**
(Job `ci`, dieselben drei Zellen). Damit liegt das Budget-Gate in den
Pflicht-Checks des Release-Gates (`CI / MOODLE_405_STABLE / PHP 8.2 / pgsql`,
`… / PHP 8.3 / mariadb`, `CI / MOODLE_503_STABLE / PHP 8.3 / pgsql` in
`.github/release-gate-required.tsv`) und wird auf genau dem veröffentlichten
Commit geprüft. Ein Budgetbruch, ein fehlender Messwert, ein Fehler, ein
gescheiterter Parallelprozess oder eine Anweisung ohne Index → Exit 1;
Werkzeugfehler → Exit 2 (nie PASS). Toleranz: Abfragezahlen +3 bzw. +2 %+5
(deterministisch), p95 5-fach mit Untergrenze 1000 ms, Speicher 2× + 4 MB —
stabil gegenüber Laufzeitrauschen geteilter Runner, scharf gegenüber
zusätzlichen Abfragen.

Die HTTP-Ebene (k6/JMeter, Abschnitt 4) misst die Lese-Endpunkte einer
Lernendensitzung mit Medium; sie ist manuell und kein Pflicht-Gate.

### Budgets und was sie bedeuten

`tests/load/budgets.json`, abgeleitet aus den Messungen unten (PostgreSQL 16
und MariaDB 10.11, Moodle 4.5, 2 vCPU):

| Größe | Regel | Warum |
|---|---|---|
| Abfragen je Operation | gemessenes Maximum + 3 (lineare Operationen: +2 % +5; parallele Prozesse: +13) | Abfragezahlen sind sequenziell deterministisch; +3 deckt Treiberunterschiede (Sperren, Sequenzen) ab. Unter Konkurrenz schwanken Sperrwarten und Kaltstart jedes Prozesses — der erste Lauf auf der gemeinsamen Testsite lag dort 2–3 Abfragen über dem Budget aus den Einzelmessungen; dafür +10. **Hauptgate.** |
| Keine Zunahme mit der Größe | 22 sequenzielle Operationen (seit 0805 inkl. Filter, XLSX, PDF) dürfen bei „groß" höchstens 3 Abfragen mehr kosten als bei „klein" (`flat_queries`) | N+1-Wächter: alles, was je Untertitel, Lücke oder Antwort eine Abfrage absetzt, fällt sofort auf |
| N+1-Sonde | die 2000. Antwort kostet nicht mehr Abfragen als die erste | Antworten dürfen nicht mit dem gefüllten Versuch teurer werden |
| p95 | 5 × langsamstes gemessenes p95, mindestens 1000 ms | Schutz gegen Verschlechterungen um ein Vielfaches; geteilte Rechner schwanken (der erste Lauf auf der gemeinsam genutzten Testsite bei Last 6 auf 2 vCPU riss die frühere 250-ms-Untergrenze bei vier Operationen ohne jede Codeänderung), eine engere Zeitgrenze wäre Rauschen |
| Spitzenspeicher | 2 × gemessen + 4 MB | „gebundener Speicher": große Aktivitäten dürfen nicht unkontrolliert wachsen |
| Fehler | 0 | in jeder Operation, auch in den parallelen Prozessen |
| Querypläne | jede heiße Anweisung auf einer Plugin-Tabelle hat einen nutzbaren Index | siehe Abschnitt 2 |

Lineare Operationen — `save_draft_version`, Entwurf aus Version, Migration,
Backup, Restore — lesen bzw. schreiben je gespeicherter Zeile eine Zeile; ihre Budgets sind
absolut je Größe. Das ist kein N+1 im Lesepfad, sondern die Art, wie Moodle
Datensätze einfügt (Restore: Mapping je Zeile). Der Editor speichert im Alltag
inkrementell (`save_draft_cues`, konstant 26–29 Abfragen).

**Negativfixtures des Gates:** `tests/load/test-bench-gate.sh` baut Messwerte
genau auf jedem Budget (bestanden) und bricht je ein Kriterium: eine Abfrage
mehr, p95 über Budget, Speicher über Budget, ein Fehler, Zunahme mit der
Größe, teurere 2000. Antwort, ein gescheiterter Parallelprozess, eine nicht
gemessene Operation, eine Anweisung ohne Index (je Exit 1) und eine fehlende
Budgetdatei (Exit 2, Werkzeugfehler ist nie PASS).

Lokal: `php mod/elang/tests/load/bench.php [--sizes=small,large] [--explain] [--json=…]`
(5.1+: `public/mod/elang/…`) im Moodle-Wurzelverzeichnis einer
initialisierten PHPUnit-Site. Exit 0 = alle Budgets eingehalten, 1 = Verstoß,
2 = Werkzeugfehler.

### Baseline und Messung (DoD1)

Gemessen auf den gemeinsamen PHPUnit-Testsites über `locked.sh`, getrennt nach
Größe (kurze Sperrzeiten) und anschließend gemeinsam gegen die Budgets geprüft
(`--checkonly` auf die zusammengeführten Messungen; so greift auch die
Größenvergleichsprüfung). Codestand identisch mit dem Abgabestand; Messungen 4.5
auf Baum `5a3e8fe1` bzw. `c942292d` (nur `budgets.json`/Doku verschieden),
5.3 und alle Budgetprüfungen auf `c942292d`. Ergebnis: **alle Budgets
eingehalten** auf 4.5/PostgreSQL 16, 4.5/MariaDB 10.11 und 5.3/PostgreSQL 17,
0 Fehler, N+1-Sonde flach (Antwort 1 und Antwort 2000 gleich teuer), keine
Anweisung ohne nutzbaren Index.

Ein erster Lauf der kleinen Aktivität auf 4.5/PostgreSQL bei Systemlast ~6 auf
2 vCPU (`bench_45_pg_small_firstrun_under_load.log`) riss die damals 250 ms
betragende p95-Untergrenze bei vier Operationen (Abfragezahlen unverändert);
daraus die Untergrenze 1000 ms. Die Wiederholung bei Last ~2,7 hält alle Budgets.

**4.5 / PostgreSQL 16 (Baseline)** — PHP 8.3.6, Moodle 4.5.17 (Build: 20261207), postgres 16.15 (Ubuntu 16.15-0ubuntu0.24.04.1), Intel(R) Xeon(R) Processor @ 2.30GHz, 2 vCPU, 7.8 GB RAM; 30 Lernende sequenziell, 8 parallel, Wiederholung 20.

| Operation | Größe | n | p50 ms | p95 ms | p99 ms | Fehler | Abfragen (L/S) | Peak MB | Budget Abfragen / p95 / MB |
|---|---|---|---|---|---|---|---|---|---|
| `authoring.get_version_content` | klein | 20 | 16,3 | 21,5 | 22,4 | 0 | 12 (12/0) | 0,5 | 15 / 1000 / 7 |
| `authoring.get_version_content` | groß | 20 | 203,6 | 292,0 | 308,3 | 0 | 12 (12/0) | 8,9 | 15 / 4000 / 22 |
| `authoring.new_draft_from_published` | klein | 1 | 89,6 | 89,6 | 89,6 | 0 | 171 (18/153) | 0,2 | 181 / 1000 / 5 |
| `authoring.new_draft_from_published` | groß | 1 | 599,4 | 599,4 | 599,4 | 0 | 5021 (18/5003) | 6,3 | 5128 / 13000 / 17 |
| `authoring.publish_version` | klein | 2 | 26,3 | 29,0 | 29,0 | 0 | 36–38 (35/3) | 0,4 | 42 / 1000 / 5 |
| `authoring.publish_version` | groß | 2 | 134,6 | 142,7 | 142,7 | 0 | 36–38 (35/3) | 9,9 | 42 / 3050 / 24 |
| `authoring.save_draft_cues` | klein | 20 | 9,2 | 14,8 | 15,0 | 0 | 26 (18/8) | 0,1 | 30 / 1000 / 5 |
| `authoring.save_draft_cues` | groß | 20 | 13,4 | 33,5 | 36,5 | 0 | 28 (18/10) | 0,1 | 32 / 1050 / 5 |
| `authoring.save_draft_version` | klein | 3 | 65,4 | 131,8 | 131,8 | 0 | 169–172 (21/155) | 0,8 | 182 / 1000 / 8 |
| `authoring.save_draft_version` | groß | 3 | 1182,0 | 1294,7 | 1294,7 | 0 | 5019–5021 (20/5005) | 8,2 | 5128 / 21350 / 21 |
| `authoring.set_draft_media` | klein | 1 | 29,9 | 29,9 | 29,9 | 0 | 31 (25/6) | 1,0 | 35 / 1000 / 7 |
| `authoring.set_draft_media` | groß | 1 | 32,1 | 32,1 | 32,1 | 0 | 31 (25/6) | 1,2 | 35 / 1000 / 7 |
| `concurrent.read.get_attempt_cues` | klein | 8 | 62,1 | 117,3 | 117,3 | 0 | 10 (10/0) | 0,3 | 23 / 1200 / 5 |
| `concurrent.read.get_attempt_cues` | groß | 8 | 97,8 | 140,6 | 140,6 | 0 | 10 (10/0) | 0,3 | 23 / 1550 / 5 |
| `concurrent.read.get_attempt_exercise` | klein | 8 | 48,1 | 115,0 | 115,0 | 0 | 13 (13/0) | 1,1 | 27 / 1000 / 7 |
| `concurrent.read.get_attempt_exercise` | groß | 8 | 55,0 | 78,2 | 78,2 | 0 | 13 (13/0) | 1,1 | 26 / 1050 / 7 |
| `concurrent.read.get_attempt_state` | klein | 8 | 15,1 | 29,9 | 29,9 | 0 | 8 (8/0) | 0,1 | 21 / 1000 / 5 |
| `concurrent.read.get_attempt_state` | groß | 8 | 15,8 | 28,8 | 28,8 | 0 | 8 (8/0) | 0,1 | 21 / 1000 / 5 |
| `concurrent.write.finish_attempt` | klein | 8 | 114,5 | 230,9 | 230,9 | 0 | 72 (63/9) | 1,6 | 90 / 1950 / 8 |
| `concurrent.write.finish_attempt` | groß | 8 | 890,5 | 1201,8 | 1201,8 | 0 | 72 (63/9) | 1,6 | 85 / 2600 / 8 |
| `concurrent.write.request_hint` | klein | 8 | 42,8 | 80,4 | 80,4 | 0 | 26 (23/3) | 1,1 | 41 / 1000 / 7 |
| `concurrent.write.request_hint` | groß | 8 | 237,0 | 616,6 | 616,6 | 0 | 26 (23/3) | 1,1 | 40 / 1000 / 7 |
| `concurrent.write.start_attempt` | klein | 8 | 193,5 | 337,0 | 337,0 | 0 | 27 (26/1) | 4,0 | 46 / 3300 / 14 |
| `concurrent.write.start_attempt` | groß | 8 | 171,2 | 279,1 | 279,1 | 0 | 27 (26/1) | 4,0 | 42 / 3950 / 13 |
| `concurrent.write.submit_response` | klein | 160 | 51,5 | 92,6 | 111,0 | 0 | 25–26 (23/3) | 1,1 | 42 / 1000 / 7 |
| `concurrent.write.submit_response` | groß | 160 | 133,7 | 804,4 | 980,7 | 0 | 25–26 (23/3) | 1,1 | 40 / 1150 / 7 |
| `export.report_csv` | klein | 3 | 10,8 | 12,2 | 12,2 | 0 | 3 (3/0) | 0,3 | 6 / 1000 / 5 |
| `export.report_csv` | groß | 3 | 21,2 | 32,2 | 32,2 | 0 | 3 (3/0) | 0,3 | 6 / 1000 / 5 |
| `export.transcript_docx` | klein | 3 | 1,2 | 1,6 | 1,6 | 0 | 2 (2/0) | 0,1 | 5 / 1000 / 5 |
| `export.transcript_docx` | groß | 3 | 40,4 | 58,3 | 58,3 | 0 | 2 (2/0) | 2,4 | 5 / 1000 / 9 |
| `export.transcript_odt` | klein | 3 | 1,0 | 1,2 | 1,2 | 0 | 2 (2/0) | 0,1 | 5 / 1000 / 5 |
| `export.transcript_odt` | groß | 3 | 35,9 | 84,4 | 84,4 | 0 | 2 (2/0) | 2,4 | 5 / 1000 / 9 |
| `export.transcript_txt` | klein | 3 | 0,8 | 0,9 | 0,9 | 0 | 2 (2/0) | 0,1 | 5 / 1000 / 5 |
| `export.transcript_txt` | groß | 3 | 20,9 | 36,9 | 36,9 | 0 | 2 (2/0) | 2,4 | 5 / 1000 / 9 |
| `migration.migrate_activity` | klein | 1 | 83,1 | 83,1 | 83,1 | 0 | 684 (43/641) | 0,6 | 704 / 3050 / 6 |
| `migration.migrate_activity` | groß | 1 | 2765,3 | 2765,3 | 2765,3 | 0 | 12469 (43/12426) | 9,6 | 12725 / 52300 / 24 |
| `read.get_attempt_cues` | klein | 30 | 9,5 | 16,9 | 17,7 | 0 | 10 (10/0) | 0,2 | 13 / 1000 / 5 |
| `read.get_attempt_cues` | groß | 30 | 14,7 | 28,6 | 32,2 | 0 | 10 (10/0) | 0,3 | 13 / 1000 / 5 |
| `read.get_attempt_exercise` | klein | 30 | 6,0 | 11,9 | 12,7 | 0 | 13 (13/0) | 1,1 | 16 / 1000 / 7 |
| `read.get_attempt_exercise` | groß | 30 | 9,9 | 18,2 | 23,5 | 0 | 13 (13/0) | 1,1 | 16 / 1000 / 7 |
| `read.get_attempt_state` | klein | 30 | 3,9 | 9,6 | 10,5 | 0 | 8 (8/0) | 0,1 | 11 / 1000 / 5 |
| `read.get_attempt_state` | groß | 30 | 4,2 | 8,6 | 10,8 | 0 | 8 (8/0) | 0,1 | 11 / 1000 / 5 |
| `report.aggregate` | klein | 20 | 0,4 | 0,5 | 0,5 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.aggregate` | groß | 20 | 0,4 | 3,4 | 4,9 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.list_page` | klein | 20 | 1,0 | 1,4 | 1,5 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `report.list_page` | groß | 20 | 1,0 | 2,0 | 3,5 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `restore.backup_and_restore` (bis 0804; seit 0805 `backup.activity` + `restore.activity`) | klein | 1 | 880,3 | 880,3 | 880,3 | 0 | 2963 (2243/720) | 6,3 | 3027 / 12750 / 17 |
| `restore.backup_and_restore` (bis 0804) | groß | 1 | 49346,3 | 49346,3 | 49346,3 | 0 | 63056 (46838/16218) | 16,4 | 64339 / 229950 / 37 |
| `write.finish_attempt` | klein | 30 | 29,1 | 44,0 | 53,5 | 0 | 71–74 (65/9) | 1,1 | 77 / 1000 / 7 |
| `write.finish_attempt` | groß | 30 | 30,1 | 93,7 | 94,2 | 0 | 71–74 (65/9) | 1,1 | 77 / 1000 / 7 |
| `write.request_hint` | klein | 30 | 8,7 | 18,8 | 20,2 | 0 | 26 (23/3) | 1,1 | 30 / 1000 / 7 |
| `write.request_hint` | groß | 30 | 9,1 | 18,8 | 55,8 | 0 | 26 (23/3) | 1,1 | 30 / 1000 / 7 |
| `write.start_attempt` | klein | 30 | 10,5 | 18,1 | 29,9 | 0 | 23–30 (29/1) | 1,3 | 33 / 1000 / 7 |
| `write.start_attempt` | groß | 30 | 13,7 | 24,6 | 34,2 | 0 | 23–27 (26/1) | 1,1 | 30 / 1000 / 7 |
| `write.submit_response` | klein | 600 | 8,5 | 16,3 | 19,4 | 0 | 25–27 (25/3) | 1,1 | 31 / 1000 / 7 |
| `write.submit_response` | groß | 600 | 9,5 | 28,7 | 77,2 | 0 | 25–27 (25/3) | 1,1 | 31 / 1000 / 7 |

Klein: N+1-Sonde Antwort 1 = 26 Abfragen, Antwort 50 = 26; 8 Prozesse parallel, Wandzeit 3,9 s, gescheiterte Prozesse 0.

Groß: N+1-Sonde Antwort 1 = 26 Abfragen, Antwort 2000 = 26; 8 Prozesse parallel, Wandzeit 9,1 s, gescheiterte Prozesse 0.

Vergleich der Datenbanken (große Aktivität):

| Operation (groß) | 4.5 / PostgreSQL 16 | 4.5 / MariaDB 10.11 | 5.3 / PostgreSQL 17 |
|---|---|---|---|
| `write.submit_response` | 27 Abfr., p95 28,7 ms | 28 Abfr., p95 13,6 ms | 27 Abfr., p95 26,1 ms |
| `write.finish_attempt` | 74 Abfr., p95 93,7 ms | 53 Abfr., p95 32,1 ms | 74 Abfr., p95 85,2 ms |
| `write.start_attempt` | 27 Abfr., p95 24,6 ms | 26 Abfr., p95 20,5 ms | 27 Abfr., p95 30,7 ms |
| `write.request_hint` | 26 Abfr., p95 18,8 ms | 27 Abfr., p95 13,5 ms | 26 Abfr., p95 37,9 ms |
| `read.get_attempt_exercise` | 13 Abfr., p95 18,2 ms | 13 Abfr., p95 13,1 ms | 13 Abfr., p95 19,9 ms |
| `read.get_attempt_cues` | 10 Abfr., p95 28,6 ms | 10 Abfr., p95 16,3 ms | 10 Abfr., p95 25,4 ms |
| `read.get_attempt_state` | 8 Abfr., p95 8,6 ms | 8 Abfr., p95 7,7 ms | 8 Abfr., p95 14,1 ms |
| `authoring.get_version_content` | 12 Abfr., p95 292,0 ms | 12 Abfr., p95 406,0 ms | 12 Abfr., p95 380,1 ms |
| `authoring.save_draft_cues` | 28 Abfr., p95 33,5 ms | 29 Abfr., p95 37,5 ms | 28 Abfr., p95 29,8 ms |
| `authoring.save_draft_version` | 5021 Abfr., p95 1294,7 ms | 5022 Abfr., p95 2063,8 ms | 5021 Abfr., p95 1697,3 ms |
| `authoring.publish_version` | 38 Abfr., p95 142,7 ms | 39 Abfr., p95 381,0 ms | 38 Abfr., p95 387,0 ms |
| `report.list_page` | 1 Abfr., p95 2,0 ms | 1 Abfr., p95 0,8 ms | 1 Abfr., p95 1,4 ms |
| `export.report_csv` | 3 Abfr., p95 32,2 ms | 1 Abfr., p95 18,0 ms | 3 Abfr., p95 11,0 ms |
| `restore.backup_and_restore` | 63056 Abfr., p95 49346,3 ms | 42700 Abfr., p95 15442,3 ms | 63030 Abfr., p95 19171,0 ms |
| `migration.migrate_activity` | 12469 Abfr., p95 2765,3 ms | 12470 Abfr., p95 2503,4 ms | 12469 Abfr., p95 3151,5 ms |
| `concurrent.write.submit_response` | 26 Abfr., p95 804,4 ms | 27 Abfr., p95 71,4 ms | 26 Abfr., p95 104,5 ms |


Lesart: Lese- und Schreibpfade der Lernenden sind in der Abfragezahl
**konstant** (8–13 Lesen, 26–28 je Antwort, 50–75 Abschluss inklusive
Gradebook/Completion) — unabhängig von 50 oder 2000 Lücken. Mit der Größe
wachsen nur die Operationen, die den ganzen Inhalt übertragen
(`get_version_content` 0,5 → 9 MB Spitzenspeicher, Abfragezahl gleich) oder
jede Zeile schreiben (`save_draft_version`, Entwurfskopie, Migration, Restore:
linear, rund eine Schreibabfrage je gespeicherter Zeile). Restore der großen
Aktivität mit 39 Versuchen und Nutzerdaten: 42 700–63 000 Abfragen, 15–50 s —
das ist Moodles zeilenweises Restore mit ID-Mapping, kein Plugin-N+1. Parallel:
acht Prozesse auf 2 vCPU, 0 Fehler; die p95-Werte dort messen vor allem die
CPU-Konkurrenz der Sandbox.

Rohdaten: `bench_45_pg_{small,large,merged}.json`, `bench_45_maria_*`,
`bench_53_pg_*` (je `.log` mit Befehl, Baum, Exitcode) und
`bench_*_merged_check.log`; Gate-Fixtures `bench_gate_fixtures_45.log`.


### Neue Szenarien 2026120805 (Strangmessung `ci`)

Gemessen für die in 0805 neuen bzw. getrennten Operationen auf den gemeinsamen
PHPUnit-Testsites (PHP 8.3.6, 2 vCPU, 7,8 GB; 30 Lernende sequenziell, 8
parallel, Wiederholung 20), Baum = Commit `98ef52a` + die Änderungen an
`tests/load/` dieses Strangs: klein ohne, groß mit `--explain`; die
zusammengeführten Messungen erfüllen mit `--checkonly` **alle** Budgets — auch
die unveränderten Budgets aller übrigen Operationen — auf 4.5/PostgreSQL 16,
4.5/MariaDB 10.11 und 5.3/PostgreSQL 17; Queryplan-Befunde 0. Die Budgets der
neuen Operationen sind nach den Regeln oben aus einem ersten Lauf derselben
Bäume abgeleitet (Rohdaten `bench_*_large.json`). Die verbindliche Messung aller
Operationen auf dem Freeze-Commit macht der Integrator.

| Operation | Größe | Site | n | p50 ms | p95 ms | p99 ms | Fehler | Abfragen (L/S) | Peak MB | Budget Abfragen / p95 / MB |
|---|---|---|---|---|---|---|---|---|---|---|
| `report.list_filtered` | klein | 4.5 / PG 16 | 20 | 1,0 | 2,1 | 2,2 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `report.list_filtered` | klein | 4.5 / MariaDB 10.11 | 20 | 0,9 | 1,0 | 1,1 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `report.list_filtered` | klein | 5.3 / PG 17 | 20 | 1,5 | 1,7 | 1,8 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `report.list_filtered` | groß | 4.5 / PG 16 | 20 | 1,1 | 1,2 | 1,3 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `report.list_filtered` | groß | 4.5 / MariaDB 10.11 | 20 | 0,9 | 1,3 | 1,5 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `report.list_filtered` | groß | 5.3 / PG 17 | 20 | 1,8 | 1,9 | 2,5 | 0 | 1 (1/0) | 0,1 | 4 / 1000 / 5 |
| `report.count_filtered` | klein | 4.5 / PG 16 | 20 | 0,4 | 1,1 | 1,1 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.count_filtered` | klein | 4.5 / MariaDB 10.11 | 20 | 0,2 | 0,3 | 0,4 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.count_filtered` | klein | 5.3 / PG 17 | 20 | 0,6 | 0,7 | 0,7 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.count_filtered` | groß | 4.5 / PG 16 | 20 | 0,3 | 0,5 | 0,5 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.count_filtered` | groß | 4.5 / MariaDB 10.11 | 20 | 0,3 | 0,7 | 0,9 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.count_filtered` | groß | 5.3 / PG 17 | 20 | 0,7 | 0,9 | 1,4 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.filter_users` | klein | 4.5 / PG 16 | 20 | 0,9 | 1,3 | 1,4 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.filter_users` | klein | 4.5 / MariaDB 10.11 | 20 | 0,8 | 0,9 | 1,0 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.filter_users` | klein | 5.3 / PG 17 | 20 | 1,2 | 1,4 | 1,5 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.filter_users` | groß | 4.5 / PG 16 | 20 | 0,9 | 1,1 | 1,9 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.filter_users` | groß | 4.5 / MariaDB 10.11 | 20 | 0,8 | 1,2 | 1,3 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `report.filter_users` | groß | 5.3 / PG 17 | 20 | 1,5 | 3,1 | 3,7 | 0 | 1 (1/0) | 0,0 | 4 / 1000 / 5 |
| `export.report_xlsx` | klein | 4.5 / PG 16 | 3 | 20,9 | 56,9 | 56,9 | 0 | 3 (3/0) | 0,6 | 6 / 1000 / 6 |
| `export.report_xlsx` | klein | 4.5 / MariaDB 10.11 | 3 | 31,7 | 40,0 | 40,0 | 0 | 1 (1/0) | 0,6 | 6 / 1000 / 6 |
| `export.report_xlsx` | klein | 5.3 / PG 17 | 3 | 27,4 | 27,8 | 27,8 | 0 | 3 (3/0) | 0,6 | 6 / 1000 / 6 |
| `export.report_xlsx` | groß | 4.5 / PG 16 | 3 | 15,1 | 15,5 | 15,5 | 0 | 3 (3/0) | 0,6 | 6 / 1000 / 6 |
| `export.report_xlsx` | groß | 4.5 / MariaDB 10.11 | 3 | 13,6 | 16,4 | 16,4 | 0 | 1 (1/0) | 0,6 | 6 / 1000 / 6 |
| `export.report_xlsx` | groß | 5.3 / PG 17 | 3 | 30,7 | 33,3 | 33,3 | 0 | 3 (3/0) | 0,6 | 6 / 1000 / 6 |
| `export.report_pdf` | klein | 4.5 / PG 16 | 3 | 1155,9 | 1592,6 | 1592,6 | 0 | 3 (3/0) | 17,4 | 6 / 8000 / 39 |
| `export.report_pdf` | klein | 4.5 / MariaDB 10.11 | 3 | 1400,8 | 1463,6 | 1463,6 | 0 | 1 (1/0) | 17,4 | 6 / 8000 / 39 |
| `export.report_pdf` | klein | 5.3 / PG 17 | 3 | 1178,5 | 1365,6 | 1365,6 | 0 | 3 (3/0) | 17,4 | 6 / 8000 / 39 |
| `export.report_pdf` | groß | 4.5 / PG 16 | 3 | 1171,6 | 1227,2 | 1227,2 | 0 | 3 (3/0) | 17,4 | 6 / 14600 / 39 |
| `export.report_pdf` | groß | 4.5 / MariaDB 10.11 | 3 | 925,9 | 1017,1 | 1017,1 | 0 | 1 (1/0) | 17,4 | 6 / 14600 / 39 |
| `export.report_pdf` | groß | 5.3 / PG 17 | 3 | 1747,2 | 1826,1 | 1826,1 | 0 | 3 (3/0) | 17,5 | 6 / 14600 / 39 |
| `backup.activity` | klein | 4.5 / PG 16 | 1 | 498,7 | 498,7 | 498,7 | 0 | 1315 (1229/86) | 3,9 | 1360 / 2650 / 12 |
| `backup.activity` | klein | 4.5 / MariaDB 10.11 | 1 | 495,8 | 495,8 | 495,8 | 0 | 570 (484/86) | 3,9 | 1360 / 2650 / 12 |
| `backup.activity` | klein | 5.3 / PG 17 | 1 | 527,4 | 527,4 | 527,4 | 0 | 1328 (1236/92) | 4,0 | 1360 / 2650 / 12 |
| `backup.activity` | groß | 4.5 / PG 16 | 1 | 3650,4 | 3650,4 | 3650,4 | 0 | 30415 (30329/86) | 4,9 | 31034 / 62500 / 14 |
| `backup.activity` | groß | 4.5 / MariaDB 10.11 | 1 | 2581,7 | 2581,7 | 2581,7 | 0 | 10270 (10184/86) | 3,9 | 31034 / 62500 / 14 |
| `backup.activity` | groß | 5.3 / PG 17 | 1 | 7027,3 | 7027,3 | 7027,3 | 0 | 30421 (30331/90) | 4,9 | 31034 / 62500 / 14 |
| `restore.activity` | klein | 4.5 / PG 16 | 1 | 2497,8 | 2497,8 | 2497,8 | 0 | 1647 (1013/634) | 3,4 | 1685 / 12500 / 15 |
| `restore.activity` | klein | 4.5 / MariaDB 10.11 | 1 | 798,7 | 798,7 | 798,7 | 0 | 1436 (802/634) | 3,4 | 1685 / 12500 / 15 |
| `restore.activity` | klein | 5.3 / PG 17 | 1 | 1107,2 | 1107,2 | 1107,2 | 0 | 1608 (974/634) | 5,5 | 1685 / 12500 / 15 |
| `restore.activity` | groß | 4.5 / PG 16 | 1 | 11164,6 | 11164,6 | 11164,6 | 0 | 32649 (16515/16134) | 12,7 | 33307 / 125700 / 30 |
| `restore.activity` | groß | 4.5 / MariaDB 10.11 | 1 | 9682,1 | 9682,1 | 9682,1 | 0 | 32438 (16304/16134) | 11,2 | 33307 / 125700 / 30 |
| `restore.activity` | groß | 5.3 / PG 17 | 1 | 16562,2 | 16562,2 | 16562,2 | 0 | 32609 (16475/16134) | 12,3 | 33307 / 125700 / 30 |

Lesart: Die Filter-Operationen sind eine einzige gebundene Abfrage über dieselbe
FROM/WHERE-Konstruktion wie die Übersicht (`build_list_query()`), unabhängig von
der Größe. XLSX und PDF lesen dieselben drei bzw. eine Abfrage wie CSV;
PDF baut das Dokument im Speicher (TCPDF) — 17,4 MB Spitze bei 30 Versuchen,
budgetiert mit 39 MB. Backup und Restore wachsen linear mit dem Inhalt: Moodles
Backup-API liest je übergeordnetem Element (Untertitel → Lücken → Antworten,
Hinweise; Versuch → Antworten) eine Abfrage, das Restore schreibt je Zeile mit
ID-Mapping; das ist der Mechanismus der Core-API, kein Plugin-N+1 in einem
Hotpath, und absolut je Größe budgetiert. Die Abfragezahl des Backups ist auf
MariaDB niedriger (10 270 statt 30 415 bei „groß"); das Budget folgt dem
höheren PostgreSQL-Wert.

Rohdaten (Nachweise `ci`): `bench_{45_pg,45_maria,53_pg}_{small,large}.{json,log}`,
`bench_*_large_explain.{json,log}`, `bench_*_merged.json`,
`bench_merged_check.log` (Budgetprüfung und Gate-Fixtures, je Exit 0).


## 2. Querypläne auf beiden Datenbanken (AK2)

Mit `--explain` läuft je ein Durchgang der heißen Pfade (Sitzung, Autorenlesen,
Bericht, Export) über eine aufzeichnende Variante des Datenbanktreibers
(`tests/load/recorder/`): sie hält SQL und Parameter jeder Anweisung genau so
fest, wie der Treiber sie sendet. Geplant werden also die Anweisungen, die das
Plugin tatsächlich ausführt, keine Abschriften. Vorher `ANALYZE` aller
Plugin-Tabellen, damit der Planer das erzeugte Volumen kennt.

| Datenbank | Prüfung | Befund ist |
|---|---|---|
| PostgreSQL | `EXPLAIN (FORMAT JSON)` natürlich, dann mit `enable_seqscan = off` | eine Plugin-Tabelle, die auch ohne erlaubten Seq Scan sequenziell gelesen wird — es gibt keinen nutzbaren Index |
| MariaDB/MySQL | `EXPLAIN FORMAT=JSON` | `access_type = ALL` ohne jeden möglichen Schlüssel |

Ein natürlicher Seq Scan auf einer kleinen Tabelle (etwa `elang_version`,
`elang_attempt` mit wenigen hundert Zeilen) ist die richtige Wahl des Planers
und kein Befund; entscheidend ist, dass ein Indexpfad existiert, sobald die
Tabelle wächst.

Ergebnis (große Aktivität, nach `ANALYZE`):

| Datenbank | Anweisungen auf Plugin-Tabellen | Zeilen (cue/gap/attempt/response) | ohne nutzbaren Index |
|---|---|---|---|
| 4.5 / PostgreSQL 16 | 31 | 10500/20600/197/24567 | 0 |
| 4.5 / MariaDB 10.11 | 32 | 5250/10300/98/12282 | 0 |
| 5.3 / PostgreSQL 17 | 31 | 5250/10300/98/12282 | 0 |
| 4.5 / PostgreSQL 16 (0805, mit Filter) | 34 | 5000/10000/49/11061 | 0 |
| 4.5 / MariaDB 10.11 (0805, mit Filter) | 35 | 5000/10000/49/11061 | 0 |
| 5.3 / PostgreSQL 17 (0805, mit Filter) | 34 | 10250/20300/147/23343 | 0 |

Seit 0805 enthalten die heißen Pfade auch die gefilterte Übersicht, ihre Anzahl
und die Personenfilter-Liste (drei zusätzliche Anweisungen).

Natürliche Pläne auf PostgreSQL 16 (4.5): Index Scans über
`elang_response(attemptid[, gapid])`, `elang_attempt(userid…)` und Primärschlüssel,
`elang_cue(versionid, sortorder)`, `elang_gap(cueid)`, `elang_gaphint(gapid)`;
Bitmap-Scans für `elang_cue WHERE versionid`. Seq Scans wählt der Planer nur für
`elang_version` (20 Zeilen), die leere `elang_gapanswer` und Abfragen
`… WHERE cueid IN (…)` mit Hunderten Werten auf `elang_gap`/`elang_gaphint`,
wo er den Tabellenscan günstiger schätzt — mit `enable_seqscan = off` nehmen
alle einen Index, auf MariaDB hat keine Anweisung einen Vollscan ohne möglichen
Schlüssel.
Rohdaten: Abschnitt „query plans" in `bench_*_large.log`, vollständig im JSON.


## 3. Wiederanlauf und Failure-Injection (AK3, DoD2)

Jeder Test bricht eine Schicht an einer definierten Stelle **innerhalb** einer
echten Plugin-Operation, prüft, dass nichts Halbes zurückbleibt und die Sperre
frei ist, wiederholt die Operation (sie gelingt genau einmal) und wiederholt
sie noch einmal (sie ändert nichts). Kein Produktionscode wird dafür
verändert oder gemockt.

| Schicht | Injektion | Test | Geprüft |
|---|---|---|---|
| DB | Trigger lässt die Datenbank die Antwortzeile im Plugin-Transaktionsblock ablehnen | `restart_test::test_a_database_failure_inside_an_answer_leaves_nothing_and_the_retry_counts_once` | keine Antwortzeile, Versuch unverändert, Webservice-Fehler ohne Antworttext, Sperre sofort frei (< 2 s), Wiederholung zählt genau einen Versuch, erneutes Senden ist Replay |
| DB | Trigger lehnt den dritten von vier Untertiteln ab — nach dem Löschen des alten Inhalts | `…draft_save_keeps_the_previous_draft` | alter Entwurf exakt wiederhergestellt, Revision unverändert, Wiederholung speichert einmal, veralteter Stand wird abgelehnt |
| File API | `alternative_file_system_class` = `tests/load/fixtures/failing_file_system.php`, Lesefehler beim Prüfen des Uploads | `…reading_an_upload_stores_nothing` | keine Datei im Versionsbereich, Entwurf unverändert; Wiederholung: genau ein Medium mit den richtigen Bytes |
| File API | Fehler beim Entfernen des alten Mediums (Wechsel Datei → URL) | `…removing_a_medium_keeps_the_old_medium` | Rollback: Medium und Bytes unverändert; Wiederholung wechselt, erneute Wiederholung bleibt URL ohne Dateien |
| Task + Locks + Gradebook | zweiter Prozess hält die Lernendensperre (`tests/fixtures/hold_learner_lock.php`), echter Cron-Runner `\core\cron::run_inner_adhoc_task()` | `restart_task_test::test_a_reconcile_task_blocked_by_the_learner_lock_is_retried_and_idempotent` | Task scheitert mit Fail-Delay und bleibt in der Queue, Bewertung unberührt; nach dem Delay läuft er, Note 100; erneuter Lauf ändert nichts; Custom Data nur IDs |
| Logs | alle obigen Fälle | `assert_no_secret()` | weder Antwort noch Lösung noch Injektionsmarker in Webservice-Fehler, PHP-Errorlog oder Cron-Ausgabe |

Auf PostgreSQL läuft jeder PHPUnit-Test sonst in einer äußeren Transaktion; ein
Rollback darin würde nichts zurückrollen, und Cron rollt beim Task-Fehler jede
offene Transaktion zurück. Beide Testklassen schalten das deshalb ab
(`preventResetByRollback()`), wie ein echter Lauf es nicht hätte.

**Referenziert statt dupliziert** (Mandat §7):

| Bereich | Bereits vorhanden |
|---|---|
| Core-Upgrade-Wiederanlauf, DDL-Failure-Injection der V1-Entfernung (#37) | `tests/local/migration/v1_decommission_upgrade_test.php` (u. a. `test_a_failed_step_keeps_the_version_and_the_same_upgrade_resumes`), `v1_lifecycle_lock_test.php` (Parallelität, Sperren) |
| Medien/Publish-Rennen (#43) | Revisionstoken-Tests und Playwright-Mehrkontext des #43-Strangs |
| Projektion nach Abschluss/Löschen, Mehrprozess-Interleavings der Lernendensperre (#42) | `tests/local/domain/attempt_lock_test.php` (`test_a_failed_projection_is_completed_by_retrying_the_finish`, `test_every_lifecycle_operation_waits_for_the_one_learner_lock`), `attempt_interleaving_test.php` (`test_a_failed_projection_after_delete_is_retried_by_the_task`) |

## 4. HTTP-Last: k6 und JMeter

### Profile — eine Tabelle für beide Werkzeuge

`load-site.sh resolve` legt Profil und Rolle für beide Werkzeuge fest; die
Dauer **ist** das Ankunftsfenster, k6 und JMeter lesen dieselbe Zahl.

| Szenario | Rolle | Lernende (= Sitzungen) | Fenster = Dauer | Ankünfte/min | JMeter Threads × Loops |
|---|---|---|---|---|---|
| `smoke` | **gate** | 25 | 90 s | 16,67 | 5 × 5 |
| `classroom` | diagnostic | 200 | 180 s | 66,67 | 10 × 20 |
| `lecturehall` | diagnostic | 2000 | 180 s | 666,67 | 10 × 200 |
| `custom` | diagnostic | Eingabe `learners` (1–10000) | Eingabe `window` (10–3600 s) | berechnet | größter Teiler ≤ 10 × Rest |

Bis 2026120803 widersprachen sich die Angaben: `smoke` stand auf 90 s, k6 lief
aber immer 180 s; JMeter rundete die Lernenden auf ein Vielfaches von zehn auf
(25 → 30 Sitzungen), und `custom` bedeutete bei k6 „VUs/Sekunden", bei JMeter
„Threads/Loops". Jetzt ergibt jedes Profil in beiden Werkzeugen genau eine
Sitzung je Lernendem; JMeter wird anschließend auf **genau** diese Zahl von
Inhalts- und Medienabrufen geprüft.

### Was eine Sitzung prüft

| | k6 | JMeter |
|---|---|---|
| Inhalt | HTTP 200, kein `exception`, die geseedete Versions-ID, `published`, genau `EXPECTED_CUES` Untertitel, jeder mit Lücke, Medium als Datei | dieselben Prüfungen (JSR223-Assertion, Meldung `ELANG_CONTENT`), `exception` getrennt (`ELANG_EXCEPTION`) |
| Medium | POST an `webservice/pluginfile.php`, `Range: bytes=0-65535`: **206**, `Content-Range` = `bytes 0-65535/<geseedete Größe>`, genau 65536 Bytes, Audio/Video | dieselben Prüfungen, tatsächlicher Medienabruf je Sitzung (bisher nur im Preflight) |
| Wiederholung | 50 % der Lernenden rufen das Medium nach einer Denkpause erneut ab | entfällt bewusst (eine Pause blockiert einen der wenigen Taktgeber-Threads) |
| Schwellen beide Rollen | HTTP-Fehler < 1 %, Exceptions = 0, falscher Inhalt = 0, `http_req_failed` < 1 %, **Medienfehler < 1 %**, **Medienabrufe ≥ Lernende**, **Sitzungen ≥ Lernende**, **`dropped_iterations` = 0** | `check_jtl.py`: Inhaltsabrufe = Sitzungen, Medienabrufe = Sitzungen, Exceptions = 0, falscher Inhalt = 0, Fehler ≤ 1 %, keine Query/kein Token in einer aufgezeichneten URL |
| nur Gate-Rolle | p95 Inhalt < 800 ms, p95 Medium < 800 ms, Inhaltsfehler < 1 % | 800 ms je Inhaltsabruf (DurationAssertion) |

Die 300 ms bleiben Zielgröße (Metrik `elang_content_within_target`), keine
Schwelle. Die vorher fehlende Medienfehler-Schwelle und die fehlenden
Sollwerte für Bytes, Range, Untertitel, Samples und verworfene Iterationen
(Befund 779ef14, `elang-read-endpoints.k6.js:107–121, 209–222, 254–259`) sind
damit geschlossen.

### Das Token (#51)

| Risiko (Befund 779ef14) | Jetzt |
|---|---|
| Token im Kommandozeilenargument (`-Jtoken=…`, `curl --data-urlencode wstoken=…`) | curl liest es mit `@datei`, k6 mit `open(TOKEN_FILE)` (auch nicht in der Umgebung), JMeter aus einer 0600-Property-Datei (`-q`), die danach gelöscht wird |
| Token in URLs, damit in JTL, HTML-Report, k6-Fehlermeldungen | jede Anfrage mit Token ist ein POST, das Token steht nur im Body |
| zurückgelieferte Medien-URL bestimmt das Ziel des Tokens | die Medien-URL muss exakt Ursprung und Pfad der Basis-URL haben (`/pluginfile.php/<ctx>/mod_elang/media/<id>/<datei>`), sonst kein Abruf; Weiterleitungen werden nie verfolgt (curl `--max-redirs 0`, k6 `maxRedirects: 0`, JMeter `follow_redirects=false`) |
| Klartext-HTTP / beliebiger Host | selbstenthaltenes Ziel nur `http://127.0.0.1:<Port>` ohne Proxy; externes Ziel nur `https://` ohne Zugangsdaten/Query |
| vertrauliche `seed.env` | unter `umask 077` geschrieben, sofort zerlegt: Token in `$LOAD_STATE/token` (0600), Rest in Einzeldateien, `seed.env` gelöscht — auch bei Ablehnung |
| Artefakte | `load-site.sh sanitize results` vor jedem Upload: ersetzt das Token und jedes `token=`/`wstoken=`-Muster mit 32 Zeichen, prüft danach, dass nichts übrig ist |
| externer Modus | gesperrt: nicht mehr im Dispatch-Formular, `resolve` lehnt ihn ab, das Repository-Secret wird nicht mehr referenziert. Der gehärtete Code bleibt getestet; Freigabe nur durch den Owner |

Belege mit Dummy-Token: `.github/scripts/test-load-site.sh` (Stub-Server
`tests/load/stub_moodle.py` für Ziel und fremden Ursprung, curl/k6/JMeter-Shims
protokollieren argv/Umgebung; Gate-Kern) und `tests/load/selftest-plans.sh
k6|jmeter` (echte Werkzeuge gegen die Stubs: ehrliches Ziel besteht; fremde
Medien-URL, Weiterleitung und falsche Untertitelzahl scheitern; der fremde
Ursprung erhält **keine** Anfrage). Beide Lastworkflows führen den Selbsttest
vor jedem echten Lauf aus; JMeter wird vor Gebrauch gegen die gepinnte
SHA-512 geprüft.

### Probeläufe gegen eine wegwerfbare Site (lokal, 09.12.2026)

Dieselben Skripte wie im Workflow (`load-site.sh install-seed/serve/preflight/run-k6/run-jmeter/sanitize`)
gegen eine frisch installierte Moodle-4.5.17-Site (`php -S`, 8 Worker, eigene
Scratch-Datenbank PostgreSQL 16.15, Sandbox mit 2 vCPU / 8 GB), Plan- und
Skriptstand 178224d. Kein Lauf auf GitHub, keine echte Site; die abgenommenen
Seed-/Smoke-Läufe werden nicht wiederholt.

| Werkzeug | Profil | Sitzungen | Inhalt p50 / p95 / p99 / max | Medium p50 / p95 / p99 / max | Fehler | weitere Soll-Werte |
|---|---|---|---|---|---|---|
| k6 | smoke (gate, 25 / 90 s) | 26, verworfen 0 | 74 / 96 / 101 / 102 ms | 42 / 68 / 78 / 83 ms (36 Abrufe) | 0 % HTTP, 0 Exceptions, 0 falscher Inhalt, 0 % Medium | alle Schwellen eingehalten, Exit 0 |
| JMeter | smoke (gate, 5 × 5) | 25 + 25 | 85 / 117 / 131 / 131 ms | 59 / 120 / 131 / 131 ms | 0 | Samples exakt, Exit 0 |
| k6 | classroom (200 / 180 s) | 201, verworfen 0 | 79 / 144 / 179 / 201 ms | 51 / 97 / 113 / 153 ms (306 Abrufe) | 0 | Exit 0 |
| JMeter | classroom (10 × 20) | 200 + 200 | 116 / 182 / 316 / 427 ms | 70 / 129 / 185 / 342 ms | 0 | erreichte Rate 1,14/s (Soll 1,11/s), Exit 0 |

In keinem Lauf stand das Token vor der Bereinigung in einem Ergebnis (0 Dateien),
`sanitize` änderte entsprechend nichts. Gegenprobe der Schwellen gegen dieselbe
Site: erwartete 49 statt 50 Untertitel → `elang_content_mismatch` 100 %, Exit 99;
falsche Mediengröße → `elang_media_errors` 100 %, Exit 99; p95-Grenze 1 ms im
Gate → Exit 99. k6 startet bei konstanter Ankunftsrate eine Sitzung mehr als
Lernende (Randwert des Fensters); die Schwelle lautet deshalb „≥ Lernende".

Rohlogs: `load_k6_smoke_local.log`, `load_jmeter_smoke_local.log`,
`load_k6_classroom_local.log`, `load_jmeter_classroom_local.log`, `load_k6_thresholds_negative_local.log`,
`selftest_plans_k6.log`, `selftest_plans_jmeter.log`, `load_site_fixtures.log`.


### Was ein selbstenthaltener Lauf aussagt — und was nicht

Der `selfcontained`-Modus misst PHPs eingebauten Server mit acht Workern auf
einem geteilten Runner. Er belegt, dass der Lese- und Medienpfad unter dem
Profil korrekt und ohne Fehler antwortet und wo die Latenz liegt; über PHP-FPM
mit produktiven Caches sagt er nichts. Eine belastbare Hörsaal-Messung braucht
eine echte Installation (nginx/Apache mit PHP-FPM, `pm.max_children` ≥
Gleichzeitigkeit, eigene Datenbank, produktive MUC-Caches, Lastgenerator auf
eigener Maschine); dafür ist der externe Modus gedacht, sobald der Owner ihn
freigibt.

## Anhang: frühere Messungen (nur Verlauf)

Mit dem bis RC1 falsch gebauten Modell (N VUs ohne Denkzeit) ergab
`lecturehall` gegen `php -S` p95 = 29 s — ein Befund über das Modell, nicht
über das Plugin. Mit Ankunftsraten (15.09.2026, JMeter, selbstenthalten):
`classroom` p95 36 ms, `lecturehall` p95 37 ms, 0 Fehler bei 2200 Abrufen;
damals nur der Inhaltsabruf, ohne Medium. Die Seed-/Smoke-Läufe 48163487993
(k6) und 48164136781 (JMeter) auf 779ef14 sind laut Mandat §8 abgenommen und
werden nicht wiederholt; Budgets werden aus ihnen nicht abgeleitet.
