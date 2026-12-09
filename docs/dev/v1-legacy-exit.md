# Version 1: Herkunft, Freigabe und Abbau der Altdaten

Das Plugin trägt noch Spuren seines Vorgängers: die vier V1-Tabellen
`elang_cues`, `elang_users`, `elang_help`, `elang_check` und die Spalte
`elang.options`. Dieses Dokument beschreibt den Lebenszyklus einer
V1-Aktivität von der Erkennung bis zum Abbau der Altdaten, wer an welcher Stelle
entscheidet, und wie ein abgebrochener Lauf wieder aufgenommen wird
(#36, #37, #40).

## Herkunft und Zustand

Ob eine Aktivität aus Version 1 stammt, steht seit 2.1.0 (2026120802) in einer
eigenen Spalte und wird nicht mehr aus anderen Feldern erraten:

| `elang.v1state` | Bedeutung |
|---|---|
| `NULL` | Keine V1-Herkunft: eine native Version-2-Aktivität. Wird nie gelistet, geprüft oder freigegeben, auch nicht unveröffentlicht. |
| `pending` | V1-Inhalt vorhanden, noch nicht migriert. |
| `nocontent` | V1-Zeile ohne Inhalt in den Alttabellen; es gibt nichts zu migrieren. |
| `migrated` | Migriert, noch nicht (oder nicht mehr gültig) verifiziert. |
| `verified` | Verifiziert; `v1digest` hält den geprüften Stand, `v1discrepancies` die Zahl der Abweichungen. |
| `approved` | Freigegeben; `v1approveddigest` hält genau den Stand, der freigegeben wurde. |

`v1_lifecycle` ist die einzige Stelle, die diese Zustände liest. Listen,
Zählungen, `v1_signoff::get_status()`, `approve()`, der Verifier und die
Abbau-Blocker fragen alle `v1_lifecycle::ids_in_states()` bzw.
`count_in_states()` mit denselben Zustandsmengen (`v1_signoff::AWAITING`,
`v1_signoff::MIGRATED`), sodass Liste, Zahl und Blocker nicht auseinanderlaufen
können.

### Die Freigabe ist keine Personen-ID

`migrationapproveduserid` und `migrationapprovedtime` sagen nur noch, **wer**
wann freigegeben hat; **ob** freigegeben ist, sagt allein `v1state`.

| `migrationapproveduserid` | Bedeutung |
|---|---|
| `NULL` | Niemand hat freigegeben. |
| `0` | Freigegeben, die Person ist aber nicht mehr zuzuordnen (Privacy-Löschung). |
| `> 0` | Freigegeben von dieser Person. |

Die Privacy-API setzt bei einer Löschung nur die Person auf `0`; `v1state`,
`v1approveddigest`, die Zahl der akzeptierten Abweichungen und der Zeitpunkt
bleiben, denn ohne Person sind sie nicht personenbezogen. Eine wiederhergestellte Sicherung
ist eine Kopie, keine lokale Migration: Restore schreibt `options`, `v1state`,
`v1digest`, `v1discrepancies`, `v1approveddigest`, die Person und die Zeit
leer.

### Übernahme bestehender Freigaben beim Upgrade

Der Upgrade-Schritt 2026120802 legt die Spalten an und ruft
`v1_lifecycle::classify()` auf. Für jede Zeile mit V1-Herkunft und noch ohne
Zustand gilt:

- Alttabellen mit Inhalt, nicht migriert → `pending`.
- Alttabellen mit Inhalt, migriert, nie freigegeben → `migrated`.
- Alttabellen mit Inhalt, migriert und früher freigegeben → frische
  Verifikation. Nur wenn sie **ohne Abweichung** ist **und** die frühere Person
  noch existiert und nicht gelöscht ist, wird die Freigabe als `approved` mit
  dem aktuellen Digest übernommen. Sonst bleibt die Aktivität `verified` und
  braucht eine neue Freigabe — keine pauschale Übernahme.
- Kein V1-Inhalt mehr und nicht migriert → `nocontent`.
- Kein V1-Inhalt mehr, migriert → `approved`, wenn früher freigegeben (die
  Quelle ist schon weg, es gibt nichts mehr zu prüfen), sonst `migrated`.

Zeilen, die schon einen Zustand haben, bleiben unberührt; ein erneuter Lauf
ändert nichts.

## Verifizieren und freigeben

1. **Migrieren** — `admin_migrate_v1.php` (POST), `cli/migrate_v1.php` oder
   `mod_elang\task\migrate_v1_activities_task`. Nur `pending` wird migriert;
   der Zustand `migrated` wird in derselben Transaktion geschrieben wie die
   migrierten Inhalte.
2. **Verifizieren** — Schaltfläche „Verify" (POST). `v1_verifier` vergleicht
   mit der Quelle; `v1_signoff::record_verification()` speichert den Digest und
   die Zahl der Abweichungen und setzt `verified`. Fehlt die Quelle, ist das ein
   eigener Befund (`verify_nosource`), kein stilles „passt".
3. **Freigeben** — Schaltfläche „Approve this migration" (POST). Das Formular
   trägt den angezeigten Digest mit. `v1_signoff::approve()` gibt nur frei,
   wenn
   - die Aktivität `verified` ist (nicht `migrated`, nicht schon `approved`),
   - der mitgeschickte Digest dem gespeicherten entspricht **und** eine
     Neuberechnung im selben Moment denselben Wert ergibt
     (`error_v1stalereview` sonst — eine veraltete oder nie gesehene Prüfung
     kann nicht freigegeben werden),
   - Abweichungen ausdrücklich als Ausnahme akzeptiert wurden: Das
     Kontrollkästchen trägt die Zahl der angezeigten Abweichungen, und nur
     genau diese Zahl gilt als Annahme (`error_v1findingsnotaccepted` sonst).
     Die Zahl der akzeptierten Abweichungen bleibt in `v1discrepancies`
     stehen.

   Zustand, freigegebener Digest, Person und Zeit werden in einer Transaktion
   geschrieben; das Ereignis `\mod_elang\event\v1_migration_approved` wird erst
   nach dem Commit zugestellt. Scheitert etwas vor dem Commit, bleibt alles wie
   vorher.

Der Digest (`v1_lifecycle::digest()`, SHA-256) deckt Aktivitäts-ID, Version,
Inhaltshash, Antwortschwelle, das rohe `options`, die V1-Quellzeilen aus
`elang_cues` und `elang_users` und die Zahl der Abweichungen ab. Jede
Änderung an Migration oder Quelle nach der Prüfung macht ihn ungültig.

## Gemeinsame Koordination

Migration, Verifikation, Freigabe und Abbau laufen unter einer Sperre:
`\core\lock\lock_config::get_lock_factory('mod_elang')`, Ressource
`v1_lifecycle`, Wartezeit 30 s (für Tests über die Plugin-Einstellung
`v1locktimeout` veränderbar). Wer die Sperre nicht bekommt, erhält
`error_v1lifecyclebusy` und ändert nichts. Zwei gleichzeitige Freigaben derselben
Aktivität enden deshalb mit genau einer Freigabe und einem
`error_v1alreadyapproved`.

## Abbau der Altdaten

Der Abbau ist zweigeteilt, und das ist Absicht:

**1. Freigabe (Admin-Seite oder CLI).** Sie zeichnet nur eine Entscheidung
auf, sie löscht nichts.

- `admin_migrate_v1.php`: „Approve removing the version 1 legacy data" →
  Bestätigungsseite (zeigt die Zahl verwaister Altzeilen) → POST mit
  `sesskey`. „Withdraw the approval" zieht sie per POST zurück.
- `php mod/elang/cli/decommission_v1.php --check` zeigt, was übrig ist und was
  blockiert; `--approve [--yes]` zeichnet die Freigabe auf; `--revoke` zieht sie
  zurück.

Eine Freigabe ist nur möglich, wenn `v1_decommissioner::blockers()` leer ist:
keine `pending`-Aktivität, keine `migrated`/`verified`-Aktivität ohne Freigabe,
keine eingereihte oder laufende Migrationsaufgabe. Gespeichert wird in der
Plugin-Einstellung `v1decommissionapproval` (Person, Zeit, Digest der
freigegebenen Menge, Zahl verwaister Zeilen); protokolliert wird
`\mod_elang\event\v1_decommission_approved`.

**2. Ausführung (nur im Upgrade).** `db/upgrade.php` ruft am Ende **jedes**
Plugin-Upgrades — unabhängig davon, von welcher Version eine Site kommt —
`v1_decommissioner::run_from_upgrade()` auf. Eine Site, die nach ihrem letzten
Upgrade freigibt, erreicht den Abbau also mit dem nächsten; eine Site, die nie
freigibt, behält ihre Daten. Kein Web-Aufruf und kein CLI-Skript führt zur
Laufzeit DDL aus.

`run_from_upgrade()`:

1. tut nichts ohne Freigabe (`noapproval`);
2. nimmt die Lifecycle-Sperre (5 s); ist sie belegt, verschiebt es auf das
   nächste Upgrade (`busy`), statt das Upgrade scheitern zu lassen;
3. prüft unmittelbar vor dem ersten DDL-Befehl erneut die Blocker (`blocked`)
   und vergleicht die freigegebene Menge mit der aktuellen (`stale`): hat sich
   seit der Freigabe eine V1-Aktivität geändert, wird nichts entfernt;
4. entfernt in fester Reihenfolge `elang_check`, `elang_help`, `elang_users`,
   `elang_cues`, `elang.options` — jeweils nur, was noch existiert;
5. setzt `v1decommissioned` (Zeitpunkt) und löscht die Freigabe.

Die Upgrade-Ausgabe nennt das Ergebnis („version 1 legacy data removed (…)"
bzw. „approved removal … not carried out (blocked|stale|busy)").

### Wiederanlauf und Schema-Konvergenz

DDL ist nicht auf jeder Datenbank transaktional (MySQL/MariaDB bestätigen jede
Anweisung sofort). Deshalb ist jeder Schritt einzeln idempotent statt in eine
Transaktion gewickelt: Bricht ein Lauf nach einem beliebigen Schritt ab, bleibt
die Freigabe stehen, und das nächste Upgrade setzt beim nächsten noch
vorhandenen Element fort. Nach dem letzten Schritt entspricht das Schema genau
`db/install.xml`. Altzeilen von Aktivitäten, die es nicht mehr gibt, haben keine
Migration, die zu schützen wäre; ihre Zahl steht in der Freigabe, und sie gehen
mit ihren Tabellen.

### Backup und Wiederherstellung

- **Vor** dem Upgrade, das eine Freigabe ausführt, eine vollständige
  Datenbanksicherung anlegen. Nach dem Abbau ist die Migration nicht mehr
  umkehrbar; die Sicherung ist dann der einzige Weg zurück.
- Wer den Abbau doch nicht will: Freigabe vor dem nächsten Upgrade
  zurückziehen (Admin-Seite oder `--revoke`).
- Ist ein Lauf abgebrochen (z. B. Datenbankfehler mitten im Abbau): Ursache
  beheben und das Upgrade erneut starten (`php admin/cli/upgrade.php`); bereits
  entfernte Elemente werden übersprungen.
- Kursicherungen von Aktivitäten sind nicht betroffen: Sie enthalten keine
  V1-Altdaten, und ihre Wiederherstellung funktioniert vor und nach dem Abbau
  gleich.

## Ab wann der Code selbst verschwinden kann

Die Migrationsklassen (`classes/local/migration/`), `admin_migrate_v1.php` und
die CLI-Skripte bleiben, solange irgendeine unterstützte Site noch von V1 kommen
könnte. Ohne V1-Herkunft tun sie nichts (`v1_lifecycle::legacy_present()`).
Mit der ersten Hauptversion, deren Mindest-Moodle-Version über der letzten
liegt, die V1 je unterstützt hat (Moodle 3.4), entfällt der Migrationspfad;
dann gehören die Dateien in `db/removed_files.txt`. Die Spalten `v1state`,
`v1approveddigest` und die Freigabefelder bleiben als Nachweis.

## Was geprüft ist

| Test | Deckt ab |
|---|---|
| `tests/local/migration/v1_lifecycle_test.php` | Klassifizierung: nativ, `pending`, `nocontent`, `migrated`; belastbare und ambivalente (gelöschte bzw. auf 0 anonymisierte Person, Abweichungen) frühere Freigaben; erneuter Lauf ändert nichts |
| `tests/local/migration/v1_signoff_test.php` | native V2 nie gelistet/freigebbar; gleiche ID-Mengen und Zahlen über Status, Liste und Blocker; `pending` nicht freigebbar; Ausnahmefreigabe nur mit genau der gefundenen Zahl; veralteter/fremder Digest; wiederholte Freigabe; Rollback bei Fehler |
| `tests/local/migration/v1_decommissioner_test.php` | nichts freizugeben ohne Altdaten; Blocker (`pending`, nicht freigegeben, eingereihte Aufgabe); veraltete Freigabe verschiebt, Widerruf und erneute Freigabe |
| `tests/local/migration/v1_decommission_upgrade_test.php` | Ausführung nur im Upgrade, V2-Daten und Freigabezustand bleiben; Schema-Diff gegen `install.xml`; Abbruch nach jedem Schritt und Wiederanlauf; spätere Freigabe erreicht das nächste Upgrade; Sicherung/Wiederherstellung nach dem Abbau |
| `tests/local/migration/v1_lifecycle_lock_test.php` | echter zweiter Prozess hält die Sperre: Migration, Verifikation und Freigabe werden ohne Schreiben abgewiesen, der Abbau verschoben; danach geht jeder Schritt genau einmal durch (nicht im Release-ZIP, wie `attempt_lock_test`) |
| `tests/upgrade_test.php` | echtes Upgrade von V1 (PostgreSQL und MariaDB) mit Zuständen |
| `tests/backup/restore_test.php`, `tests/privacy/provider_test.php` | Restore ohne Herkunft und ohne Person; Freigabe überlebt die Anonymisierung |
| `tests/behat/write_entry_points.feature` | Verifizieren, Freigeben, Abbau freigeben und zurückziehen: GET/HEAD, POST ohne/mit falschem `sesskey`, falscher Digest, Lehrkraft, native V2, gültiger POST und die Schaltflächen der Seite |
