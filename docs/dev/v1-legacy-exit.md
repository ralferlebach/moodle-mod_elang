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

Seit 2026120804 hält `elang.v1versionid` die Version, die die Migration angelegt
hat. Sie ist der Gegenstand der Prüfung und der Freigabe — nicht die jeweils
veröffentlichte Version (siehe „Was eine Freigabe abdeckt").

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

Die Upgrade-Schritte 2026120802 und 2026120804 rufen
`v1_classifier::classify()` auf. V1-Herkunft ist das `options`-Feld **oder**
irgendeine Zeile in einer der **vier** Alttabellen, die auf die Aktivität
verweist (#36 AK5): Eine Aktivität ohne `options`, auf die noch Altzeilen
verweisen, ist nicht nativ, sondern mehrdeutig. „Inhalt" heißt: Zeilen in
irgendeiner der vier Tabellen, nicht nur in `elang_cues`. Für jede solche Zeile
noch ohne Zustand gilt:

- Altzeilen vorhanden, nicht migriert → `pending` (auch wenn nur
  `elang_users`, `elang_help` oder `elang_check` Zeilen haben).
- Keine Altzeilen, nicht migriert → `nocontent`.
- Migriert, nie freigegeben → `migrated`.
- Altzeilen vorhanden, migriert und früher freigegeben → frische
  Verifikation. Nur wenn sie **ohne Abweichung** ist **und** die frühere Person
  noch existiert und nicht gelöscht ist, wird die Freigabe als `approved` **mit
  dem Digest dieser Verifikation** übernommen. Sonst bleibt die Aktivität
  `verified` und braucht eine neue Freigabe — keine pauschale Übernahme.
- Keine Altzeilen mehr, migriert, früher freigegeben → `migrated`, immer.
  Ohne Quelle beweist die alte Freigabe nichts (seit 2026120805; vorher genügte
  ein aufgezeichneter Abbau, siehe unten). Eine Zeile, die noch zu
  klassifizieren ist, hat stets noch eine Altstruktur (`options` oder eine
  Altzeile) — ein nachweislich abgeschlossener Abbau liegt dann nie vor.

Zeilen, die schon einen Zustand haben, bleiben unberührt; ein erneuter Lauf
ändert nichts. Was danach noch ohne Zustand ist und von Altzeilen referenziert
wird **oder nur `options` trägt** (options-only), blockiert den Abbau
(`decommission_blocker_unclassified`, `v1_decommission_blockers::unclassified_ids()`).

#### Altfreigaben ohne Digest (Schritt 2026120805, #36 AK5)

2026120802/2026120803 konnten Zeilen als `approved` **ohne**
`v1approveddigest` hinterlassen (fehlende Cue-Zeilen plus alter Freigeber).
Der Schritt 2026120805 ruft `elang_upgrade_review_v1_signoffs()` →
`v1_classifier::review_unproven_signoffs()` auf und setzt jede solche Zeile auf
`migrated` (prüfpflichtig). Ausnahmen:

- **Abbau nachweislich abgeschlossen** (`v1_decommission_journal::completed()`:
  `v1decommissioned` gesetzt **und** keine Altstruktur mehr vorhanden): Die
  Freigabe ist historisch, es gibt nichts mehr zu prüfen; sie bleibt.
- **Abbau begonnen, nicht beendet** (`v1_decommission_journal::in_progress()`):
  Die Abbau-Freigabe deckt genau diese Entscheidungen ab (Manifest
  `activities`), und weder Widerruf noch neue Freigabe sind dann möglich. Eine
  Rückstufung würde das Manifest verändern und den Abbau dauerhaft
  festsetzen. Die Zeilen bleiben, der Abbau wird wie freigegeben beendet.

Die Historie geht nicht verloren: `migrationapproveduserid` und
`migrationapprovedtime` bleiben stehen (wie bei jeder erneuten Prüfung), bis
eine neue Freigabe sie ersetzt; das Upgrade nennt Anzahl und IDs
(`upgrade_v1signoffsreview`). Die Rückstufung ist eine einzige
UPDATE-Anweisung mit wiederholter Bedingung — eine zwischenzeitlich mit Digest
erteilte Freigabe wird nicht angefasst. Ein erneuter Lauf ändert nichts.

Auch ohne diesen Schritt ist eine solche Zeile nie freigabefähig: Sie blockiert
als „nicht geprüfte Freigabe" (`decommission_blocker_unreviewedsignoff`, siehe
unten).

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

### Was eine Freigabe abdeckt (#36 AK3)

Der Digest (`v1_lifecycle::digest()`, SHA-256) deckt ab:

- die Version, die die Migration angelegt hat (`v1versionid`), mit ihrem
  Inhaltshash und ihrer gepinnten Antwortschwelle,
- das rohe `options`,
- **alle** Zeilen der Aktivität in **allen vier** Alttabellen
  (`elang_cues`, `elang_users`, `elang_help`, `elang_check`),
- die Befunde der Prüfung.

Spätere V2-Versionen gehen **nicht** ein: Wer nach der Migration normal
weiterarbeitet und neu veröffentlicht, entwertet die Freigabe nicht — sie
betraf die Migration, nicht die Weiterarbeit. Jede Änderung an der migrierten
Version oder an der V1-Quelle dagegen schon:

- `v1_decommission_blockers::stale_signoff_ids()` meldet solche Aktivitäten;
  sie blockieren den Abbau (`decommission_blocker_stalesignoff`). Es wird
  **nichts übersprungen** (#36 AK3): Fehlt `elang_cues` oder eine andere
  Alttabelle, geht das in den neu berechneten Digest ein (er weicht dann ab);
  eine Freigabe **ohne** Digest gilt als nie geprüft und blockiert gesondert
  (`unreviewed_signoff_ids()`, `decommission_blocker_unreviewedsignoff`);
  lässt sich der Digest nicht kanonisch berechnen, gilt die Freigabe als
  veraltet. Nur während eines begonnenen Abbaus übernimmt das Manifest diese
  Prüfung (die Quelle ist dann planmäßig unvollständig, siehe
  „Zustandsmodell").
- Eine erneute Verifikation setzt die Aktivität dann auf `verified` zurück;
  ergibt sie denselben Digest wie freigegeben, bleibt sie `approved`.
- Die frühere Entscheidung (`v1approveddigest`, Person, Zeit, Ereignis) bleibt
  bis zur neuen Freigabe stehen; die neue Freigabe braucht den neuen Digest und
  ersetzt sie. Das Ereignisprotokoll behält beide.

Zwei gleichzeitige Freigaben serialisiert die Lifecycle-Sperre (siehe
„Sperrreihenfolge").

#### Kanonische Form, fail closed (#36 AK3)

Jede Zeile, jedes `options` und jede Befundliste wird mit
`json_encode(..., JSON_THROW_ON_ERROR)` kodiert (`v1_manifest::encode()` /
`encode_line()`, genutzt von `v1_lifecycle::digest()`,
`v1_manifest::structure_digest()` und `activities_digest()`). Lässt sich ein
Wert nicht kodieren (z. B. ungültiges UTF-8), geht **kein** leerer String in den
Hash ein, sondern es entsteht `error_v1digestencoding` mit der Fundstelle
(Tabelle und Zeilen-ID). Folgen:

- Verifikation und Freigabe der Aktivität scheitern mit dieser Meldung; der
  Zustand bleibt unverändert.
- Eine bestehende Freigabe gilt als veraltet (Blocker).
- Die Abbau-Freigabe wird verweigert (Manifest nicht berechenbar).
- Ein Abbaulauf wertet die Struktur als abweichend (`stale`) und löscht nichts.

Für gültige Daten sind die Digests byte-identisch zu 2026120804 (gleiche
Kodierung, nur mit Fehlerabbruch); bestehende Freigaben bleiben gültig. Es wird
nicht behauptet, reale Daten seien betroffen — die Prüfung schließt lediglich
den stillen Fall aus.

## Gemeinsame Koordination

Migration, Verifikation, Freigabe und Abbau laufen unter einer gemeinsamen
Sperre (Reihenfolge zu weiteren Sperren: siehe „Sperrreihenfolge"):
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

Eine Freigabe ist nur möglich, wenn kein Abbau begonnen ist und
`v1_decommission_blockers::all()` leer ist: keine `pending`-Aktivität, keine
`migrated`/`verified`-Aktivität ohne Freigabe, keine von Altzeilen referenzierte
oder nur `options` tragende Aktivität ohne Zustand, keine Freigabe ohne Digest,
keine Freigabe, die ihre Quelle nicht mehr abdeckt oder deren Daten nicht
kanonisch kodierbar sind, keine eingereihte oder laufende Migrationsaufgabe.
Gespeichert wird in der Plugin-Einstellung `v1decommissionapproval`: Person,
Zeit, Manifest-Format, **Manifest**, dessen SHA-256 und die Zahl verwaister
Zeilen; protokolliert wird `\mod_elang\event\v1_decommission_approved`.

#### Das Manifest (#37 AK3/AK4)

`v1_manifest::current()` hält je Struktur einen SHA-256:

- `elang_check`, `elang_help`, `elang_users`, `elang_cues`: jede Zeile in
  id-Reihenfolge mit allen Feldern, **verwaiste Zeilen eingeschlossen**;
- `elang.options`: (id, options) jeder Aktivität mit `options`;
- `activities` (Format 2, seit 2026120805): je V1-Aktivität id, Zustand,
  `v1versionid`, `v1approveddigest` **und die Migrationsversion selbst**:
  `versionnumber`, `revision`, der gespeicherte `contenthash` und der **neu
  berechnete** Inhaltshash (`version_manager::compute_content_hash()`: Cues,
  Lücken, Antworten, Hinweise, Medienfelder und Datei-Hashes).

Freigegeben ist damit genau dieser Datenbestand, nicht eine Zahl. Die Freigabe
speichert ihr Format (`format`); eine Freigabe in einem anderen Format gilt beim
Vergleich als abweichend (`activities`).

**Kann die Migrationsversion selbst geändert werden? (#37 AK3)** Über das
Plugin nicht: Jede Inhaltsänderung (`set_cues`, Medien, Gap-Regeln) und jede
Veröffentlichung verlangt einen Entwurf (`version_manager`: `status !== draft`
→ `error_versionnotadraft`); eine veröffentlichte oder archivierte Version ist
unveränderlich. Eine spätere V2-Veröffentlichung legt eine **neue** Version an
und setzt die Migrationsversion nur auf `archived` — der Status geht deshalb
bewusst **nicht** ins Manifest, normale Weiterarbeit bleibt erlaubt.
`discard_version()` gibt es nur im Restore-Pfad einer anderen (wiederhergestellten)
Aktivität. Am Plugin vorbei (direkte DB-Änderung an `elang_cue`/`elang_gap`/…,
Dateien) wäre eine Änderung möglich; genau dafür bindet der neu berechnete
Inhaltshash den tatsächlichen Inhalt — auch nach einem Teilabbau, wenn die
V1-Quelle schon fehlt. Ein Löschen der Aktivität ändert `activities` ebenfalls
(fail closed).

**Format 1 → 2 (seit 2026121701: nie übernommen).** Eine unter 2026120804
aufgezeichnete Freigabe (Format 1) wird nicht weiterverwendet und nicht in
Format 2 überführt. Ist der Abbau noch **nicht** begonnen, gilt sie als
veraltet (`stale`, Hinweis `upgrade_v1notremoved_stale`, nichts wird gelöscht)
und muss nach Prüfung neu erteilt werden — dann in Format 2. Ist er
**begonnen**, scheitert jedes Upgrade mit `error_v1removalinterrupted_stale`
(`activities`): kein weiterer DROP, keine neue Baseline, kein Savepoint;
Person, Zeit und Digest der Entscheidung bleiben.

Warum keine Überführung: Format 1 band die Version, die Medien (Dateien) und
die Einstellungen der Migrationsversion nicht, und der Vergleich mit den
verbliebenen V1-Cues prüft Cue-Zeiten, Hinweise, Links, Zusatzantworten und
Medien nicht. Ein am Plugin vorbei geänderter Inhalt mit nachgeführtem
Inhaltshash ist deshalb gegen den Format-1-Stand **historisch nicht
nachweisbar** unverändert; eine aktuelle Hash-Konsistenz ist kein solcher
Nachweis. Die bis 2026121700 vorhandene Überführung
(`adopt_format1_approval()`, `format1_migrations_proven()`,
`v1_verifier::verify_content()`) ist entfernt (#37 AK3/AK4, Re-Audit
2026121700). Der einzige Weg zurück ist die Datenbanksicherung von vor dem
Upgrade, das den Abbau begonnen hat (siehe „Backup und Wiederherstellung“).
Ob es Sites mit einem unter 2026120804 begonnenen Abbau gibt, ist nicht
bekannt; der Pfad ist vorsorglich geschlossen.

**Freigabe gebunden an ihren Entscheidungsdigest (seit 2026121702).** Eine
Freigabe zählt nur, wenn ihr aufgezeichneter Digest der SHA-256 genau des
gespeicherten Manifests ist, so wie `approve()` ihn berechnet hat
(`v1_manifest::approval_bound()`); sonst meldet `differences()` „approval“.
Das schließt den Zwischenstand, den der unveröffentlichte Entwicklungsstand
2026121700 (`f410bd3`) hinterlassen konnte: Er schrieb bei begonnenem Abbau
eine Format-1-Freigabe auf Format 2 um (aktueller Activities-Digest, Format 2)
und behielt den alten Entscheidungsdigest. Eine solche Freigabe passt zu den
aktuellen Aktivitäten, ist aber nie so entschieden worden. Jedes Upgrade
stoppt dann mit `error_v1removalinterrupted_stale` („approval“): kein weiterer
DROP, kein Savepoint, die Freigabe bleibt unverändert (ihr Digest wird nicht
neu berechnet). Weg zurück wie bei Format 1: die Sicherung von vor dem Upgrade,
das den Abbau begonnen hat; dort gilt die Format-1-Freigabe als veraltet und
wird neu (Format 2) erteilt. Ein unter 2026121700 nach der Umschreibung
**bereits vollständig** beendeter Abbau ist nicht betroffen: Er ist
abgeschlossen (Journal „completed“), es gibt nichts mehr zu entfernen, und
keine Freigabe wird erneut geprüft; die Diagnose liefert das Journal
(`v1_decommission_journal`). Tests:
`v1_decommission_residual_test::test_an_approval_rewritten_by_2026121700_stops_every_upgrade`
(Core-Upgrade von 2026121700 und 2026121701) und die Positivkontrolle
`test_a_genuine_approval_under_way_still_resumes`.

**2. Ausführung (nur im Upgrade, versioniert).** Der Abbau läuft **innerhalb**
des neuesten Upgrade-Schritts **vor** dessen Savepoint
(`elang_upgrade_retire_v1_legacy_data()` in `db/upgradelib.php`, aufgerufen im
Block 2026122300; die Blöcke 2026120804 und 2026120805 rufen ihn nicht mehr auf, die Blöcke 2026121700 bis 2026122201 existieren nicht mehr). Jeder künftige
Versionsschritt muss genauso enden; `tests/upgrade_test.php` prüft, dass der
neueste Block zur Version aus `version.php` gehört, den Abbau vor seinem
Savepoint aufruft und dass der Aufruf im ganzen Skript genau einmal vorkommt
(siehe „Verpflichtung für künftige Upgrade-Schritte"). Damit gilt:

- Eine Site, die nach ihrem letzten Upgrade freigibt, erreicht den Abbau mit
  dem nächsten regulären Upgrade.
- Scheitert der Abbau mitten drin, wirft das Upgrade; Core speichert die
  Plugin-Version nicht, der Savepoint wird nicht gesetzt, und ein erneuter Lauf
  von `admin/cli/upgrade.php` führt **dieselbe** Zielversion erneut aus.
- Eine Site, die nie freigibt, behält ihre Daten.

Kein Web-Aufruf und kein CLI-Skript führt zur Laufzeit DDL aus.

`v1_decommissioner::run_from_upgrade()`:

1. nimmt die Lifecycle-Sperre (5 s); ist sie belegt, Ergebnis `busy`.
   Freigabe, Journal und Blocker werden **unter** der Sperre aus der Datenbank
   gelesen (nicht aus dem Konfigurations-Cache des Prozesses);
2. tut nichts ohne Freigabe (`noapproval`) — außer der Abbau ist begonnen:
   dann `stale` (`approval`), denn ohne Freigabe lässt sich der Rest nicht
   prüfen;
3. prüft vor dem ersten Schritt die Blocker (`blocked`);
4. entscheidet über einen offenen Intent (siehe „Journal");
5. vergleicht **vor jedem einzelnen DROP** alle noch nicht entfernten
   Strukturen und die Aktivitäten-Entscheidung mit dem Manifest. Weicht etwas
   ab — geänderte, gelöschte oder neue Zeile, neue verwaiste Zeile, geändertes
   `options`, geänderte Freigabe oder Migrationsversion, nicht kodierbare
   Daten —, stoppt der Lauf vor dem nächsten DROP (`stale`, mit den
   betroffenen Strukturen). Das gilt auch nach einem Teilabbau;
6. schreibt **vor** dem DROP den Intent, entfernt in fester Reihenfolge
   `elang_check`, `elang_help`, `elang_users`, `elang_cues`, `elang.options`
   und schreibt **danach** Fortschritt und Intent-Löschung in einer
   Transaktion;
7. setzt am Ende `v1decommissioned` und löscht Freigabe, Fortschritt und
   Intent — ebenfalls in einer Transaktion.

`elang_upgrade_retire_v1_legacy_data()` wertet das Ergebnis aus:

| Ergebnis | Abbau nicht begonnen | Abbau begonnen (Intent oder Fortschritt) |
|---|---|---|
| `done` | Ausgabe „removed" | Ausgabe „removed" |
| `noapproval` | still | — (dann `stale`) |
| `blocked` | Hinweis, Savepoint | — (Blocker werden nur vor dem ersten Schritt geprüft) |
| `busy` | Hinweis, Savepoint; das nächste Upgrade versucht es erneut | **Upgrade-Fehler** `error_v1removalinterrupted_busy`: kein Savepoint, Version bleibt, derselbe Lauf wird wiederholt |
| `stale` | Hinweis, Savepoint; Freigabe zurückziehen und neu erteilen | **Upgrade-Fehler** `error_v1removalinterrupted_stale` mit den abweichenden Strukturen; nichts weiter gelöscht |

Ein begonnener, nicht beendeter Abbau endet damit nie still im endgültigen
Savepoint (#37 AK2).

Sobald der Abbau begonnen hat (`v1_decommission_journal::in_progress()`:
Intent oder Fortschritt), sind gesperrt (#37 AK4):

- neue Abbau-Freigabe (`error_v1removalinprogress`) — eine Freigabe setzt den
  Fortschritt **nicht** mehr zurück;
- Widerruf (`revoke()` liefert `false`);
- Verifikation und Freigabe einzelner Migrationen
  (`v1_signoff::record_verification()`/`approve()`,
  `error_v1removalinprogress`) — sie würden das Manifest ändern;
- Einreihen und Ausführen von Migrationen (`error_v1removalstarted` bzw.
  `coding_exception`; `v1_lifecycle::removal_started()` berücksichtigt auch den
  Intent).

Die Upgrade-Ausgabe nennt das Ergebnis („version 1 legacy data removed (…)"
bzw. „approved removal … not carried out" mit Grund).

### Zustandsmodell des Abbaus

```
            approve()                 upgrade: intent S1        DROP S1
 [keine] ─────────────▶ [freigegeben] ─────────────────▶ [Intent S1] ─────▶ [Intent S1, S1 fehlt]
    ▲        revoke()        │                                │                     │
    └────────────────────────┘                                │ Fortschritt+Intent  │
                                                              │ löschen (1 Tx)      │
                                                              ▼                     │
                                          [Fortschritt {S1}] ◀──────────────────────┘
                                                  │  … je Schritt dasselbe …
                                                  ▼
                       [Fortschritt {S1..S5}] ──(1 Tx)──▶ [abgeschlossen: v1decommissioned]
```

| Zustand | Einstellungen (`config_plugins`, `mod_elang`) | Erlaubt |
|---|---|---|
| keine Freigabe | — | Migration, Verifikation, Freigaben, Abbau-Freigabe (wenn keine Blocker) |
| freigegeben | `v1decommissionapproval` | wie oben, zusätzlich Widerruf; Abbau im nächsten Upgrade |
| begonnen | zusätzlich `v1decommissionintent` und/oder `v1decommissionprogress` | **nur** der Abbau im Upgrade; alles andere verweigert |
| abgeschlossen | `v1decommissioned` (Zeit); Freigabe, Intent, Fortschritt gelöscht | nichts mehr zu tun; `completed()` = zusätzlich keine Altstruktur übrig |

### Journal (#37 AK4)

`v1_decommission_journal` hält den Abbau dauerhaft fest:

- `open()`: **vor** jedem DROP `v1decommissionintent` =
  `{step, digest (der Abbau-Freigabe), structure (Manifesteintrag des Schritts)}`.
- `close()`: **nach** dem DROP in **einer** Transaktion (ohne DDL)
  `v1decommissionprogress` um den Schritt ergänzen und den Intent löschen.
- `finish()`: am Ende in **einer** Transaktion `v1decommissioned` setzen und
  Freigabe, Fortschritt, Intent löschen.
- `resolve()`: Wiederanlauf mit offenem Intent für Schritt S:
  1. S steht schon im Fortschritt → nur das Löschen des Intents ging verloren;
     Intent schließen, weiter.
  2. Der Intent gehört nicht zu dieser Freigabe (Digest), nennt nicht exakt
     den **nächsten** Schritt oder dessen Manifesteintrag, oder ist nicht lesbar
     → `stale` (`intent`), nichts wird gelöscht.
  3. S ist noch vorhanden → der DROP fand nicht statt; der Lauf prüft wie
     immer gegen das Manifest und wiederholt den DROP.
  4. S fehlt **und alle übrigen Manifesteinträge (Strukturen und Aktivitäten)
     sind unverändert** → S gilt als erledigt, wird im Fortschritt
     nachgetragen, der Lauf geht weiter.
  5. S fehlt und irgendetwas anderes weicht ab → `stale`, nichts wird gelöscht.

### Crash-Analyse: weder unberechtigte Löschung noch unrecoverbarer Zustand

Ein Absturz (Prozessende, DB-Verbindungsabbruch, Exception) kann an jeder Stelle
eintreten. Die Schreibvorgänge eines Schritts sind: (a) Intent schreiben,
(b) DROP, (c) Fortschritt + Intent-Löschung (eine Transaktion). Auf PostgreSQL
ist der DROP selbst transaktional, auf MySQL/MariaDB bestätigt er sofort; in
beiden Fällen ist er für sich atomar.

| Absturz … | Zustand danach | Wiederanlauf (derselbe Upgrade-Schritt, Version unverändert) |
|---|---|---|
| vor (a) | Fortschritt bis S−1, kein Intent | normaler Lauf ab S, mit Manifestprüfung |
| nach (a), vor/während (b) ohne Wirkung | Intent S, S vorhanden | Fall 3: Prüfung, DROP wird wiederholt |
| nach (b), vor (c) | Intent S, S fehlt | Fall 4: S nachgetragen, wenn alles andere unverändert; sonst Fall 5 (Stopp) |
| während (c) | Transaktion: entweder (c) ganz oder gar nicht | wie die Zeile davor bzw. danach |
| nach (c) | Fortschritt bis S, kein Intent | normaler Lauf ab S+1 |
| während `finish()` | Transaktion: ganz oder gar nicht | ohne Wirkung: alle Schritte im Fortschritt → nur `finish()` erneut |

**Keine unberechtigte Löschung.** Gelöscht wird nur in Schritt (b), und nur
nachdem unmittelbar davor *alle* noch vorhandenen Strukturen und die
Aktivitäten-Entscheidung (inkl. Migrationsversion) unter der Lifecycle-Sperre
mit dem Manifest der Freigabe übereinstimmten. Der Wiederanlauf löscht nie
etwas, was nicht ohnehin der nächste freigegebene Schritt wäre; ein fehlender
Gegenstand wird nur dann als erledigt verbucht, wenn genau sein Intent offen
ist und sonst nichts abweicht — eine fremde oder zusätzliche Abweichung kann
damit nicht „übersehen" werden. Während des Abbaus sind alle Wege gesperrt, die
das Manifest ändern könnten (neue Freigabe, Widerruf, Verifikation, Freigabe,
Migration), und Moodle selbst hält die Site bis zum Abschluss des Upgrades im
Upgrade-Modus (kein Cron, keine regulären Seitenaufrufe).

**Kein unrecoverbarer Zustand.** Jeder Zustand, den ein Absturz hinterlassen
kann, ist in der Tabelle einem Wiederanlauf zugeordnet, der ihn ohne
manuellen Eingriff fortsetzt: Das Upgrade wirft, die Plugin-Version bleibt
(kein Savepoint), und `php admin/cli/upgrade.php` führt denselben Block erneut
aus. Der einzige Stopp ohne Fortsetzung ist eine **echte** Abweichung vom
freigegebenen Stand (Fall 2/5, `stale`): Sie entsteht nicht durch den Absturz,
sondern durch eine Änderung an den Daten oder am Journal. Dann wird nichts
weiter gelöscht; die Wiederherstellung ist dokumentiert (Datenbanksicherung
oder Rückführung auf den freigegebenen Stand, danach derselbe Upgrade-Lauf —
`v1_decommission_journal_test::test_an_open_intent_with_another_change_drops_nothing`
zeigt genau diesen Weg).

### Sperrreihenfolge

- `v1_lifecycle` (Ressource `v1_lifecycle`, Plugin-Lock-Factory) ist die
  gemeinsame Sperre von Migration, Verifikation, Freigabe, Abbau-Freigabe,
  Widerruf, Einreihen von Migrationen und Abbaulauf (sowie der
  Format-Überführung im Schritt 2026120805).
- Innerhalb der Migration nimmt `version_manager::publish()` die
  Aktivitätssperre `version_lifecycle_<id>`. Reihenfolge daher immer:
  **Lifecycle-Sperre → Aktivitätssperre**; kein Code nimmt die Lifecycle-Sperre
  unter einer Aktivitätssperre, also kein Deadlock.
- Der Abbaulauf nimmt nur die Lifecycle-Sperre (Wartezeit 5 s); die
  Inhaltshashes der Migrationsversionen werden ohne weitere Sperre gelesen
  (veröffentlichte Versionen sind unveränderlich).
- Die Rückstufung unbelegter Freigaben im Schritt 2026120805 braucht keine
  Sperre (eine atomare UPDATE-Anweisung mit wiederholter Bedingung), damit ein
  anderswo laufender Lifecycle-Schritt diesen Teil des Upgrades nicht scheitern
  lässt.

### Verpflichtung für künftige Upgrade-Schritte

Jeder künftige Versionsschritt in `db/upgrade.php` muss:

1. den Aufruf `elang_upgrade_retire_v1_legacy_data();` aus dem bisher neuesten
   Block **in den neuen Block verschieben** (genau ein Aufruf im ganzen Skript),
2. ihn **vor** `upgrade_mod_savepoint(true, <neue Version>, 'elang')` platzieren,
3. ihn **vor** jeder Änderung an Daten platzieren, die das Manifest bindet
   (`elang.v1state`/`v1versionid`/`v1approveddigest`, Inhalte und Dateien von
   Migrationsversionen, Alttabellen, `elang.options`),
4. bei einer Änderung an `version_manager::compute_content_hash()` oder an der
   Kodierung der Manifest-Einträge `v1_manifest::FORMAT` erhöhen. Eine
   Überführung alter Freigaben für einen begonnenen Abbau ist nur zulässig,
   wenn der alte Stand **historisch vollständig** nachweisbar ist (alle
   gebundenen Inhalte, Dateien und Einstellungen); sonst fail closed wie bei
   Format 1 (Abbau stoppt, Weg zurück über die Sicherung).

Punkte 1 und 2 erzwingt `tests/upgrade_test.php`
(`test_the_newest_upgrade_step_retires_the_legacy_data_before_its_savepoint`):
Der neueste Block muss zur Version aus `version.php` gehören und den Aufruf vor
seinem Savepoint enthalten; der Test scheitert, bis der neue Block das tut.
Damit erreicht jede Site, die nach ihrem letzten Upgrade freigibt, den Abbau mit
dem **nächsten** regulären Upgrade, gleich von welcher installierten Version
aus — denn jede Version unterhalb der neuesten führt den neuesten Block aus.

**Was die Tests dafür belegen.** `v1_decommission_upgrade_test::test_a_later_approval_is_carried_out_by_the_next_core_upgrade`
läuft über zwei verschiedene reale Wege: von 2026120803 aus (Blöcke 0804 und
0805, ohne Freigabe: Daten bleiben) und nach der Freigabe von 2026120804 aus
(nur Block 0805: Abbau). Der Code auf der Platte ist ein Release; die
installierte Version wird deshalb so gesetzt, wie sie auf einer solchen Site
stünde. Es wird kein Block zweimal unter derselben Nummer ausgeführt. Mit
2026121701 ist der Aufruf in den Block 2026121701 gewandert (der Block
2026121700 ist entfernt; er enthielt nur den Abbau und die Format-1-Überführung);
derselbe Test läuft von 2026120803 aus (Blöcke 0804, 0805, 1701, ohne
Freigabe: Daten bleiben) und nach der Freigabe von 2026121700 aus (nur Block
2026121701: Abbau) — der echte Folgeversionspfad über zwei verschiedene
Zielversionen. Mit 2026121702 ist der Aufruf in den Block 2026121702
gewandert (der Block 2026121701 enthielt nur den Abbau); der Test läuft von
2026120803 aus (Blöcke 0804, 0805, 1702) und nach der Freigabe von 2026121701
aus (nur Block 2026121702). Mit 2026121703 (Typkorrektur im Bericht, ohne
Schemaänderung) wandert der Aufruf in den Block 2026121703, damit eine
nach 2026121702 erteilte Freigabe beim nächsten Upgrade wirksam wird; der
Test läuft nach der Freigabe von 2026121702 aus. Eine Site auf 2026121700 bis
2026121702 führt nur den Block 2026121703 aus. Mit 2026122100 (CI-Korrekturen
ohne Schemaänderung) gilt dasselbe für den Block 2026122100; der Test läuft
nach der Freigabe von 2026121703 aus. Mit 2026122200 (CI-Korrekturen) wandert
der Aufruf in den Block 2026122200; der Test läuft nach der Freigabe von
2026122100 aus. Mit 2026122201 (nur Dokumentation) wandert er in den Block
2026122201; der Test läuft nach der Freigabe von 2026122200 aus. Mit 2026122300
(#51, #60, #61) wandert er in den Block 2026122300; der Test läuft nach der
Freigabe von 2026122201 aus.

### Schema-Konvergenz

Nach dem letzten Schritt entspricht das Schema genau `db/install.xml`
(Schema-Diff im Test). Verwaiste Altzeilen sind Teil des Manifests; ihre Zahl
steht in der Freigabe.

### Backup und Wiederherstellung

- **Vor** dem Upgrade, das eine Freigabe ausführt, eine vollständige
  Datenbanksicherung anlegen. Nach dem Abbau ist die Migration nicht mehr
  umkehrbar; die Sicherung ist dann der einzige Weg zurück.
- Wer den Abbau doch nicht will: Freigabe vor dem nächsten Upgrade
  zurückziehen (Admin-Seite oder `--revoke`).
- Ist ein Lauf abgebrochen (Absturz, Datenbankfehler mitten im Abbau, auch
  zwischen DROP und Fortschritt): Ursache beheben und das Upgrade erneut
  starten (`php admin/cli/upgrade.php`); das Journal setzt fort (siehe
  „Crash-Analyse"). Die Admin-Seite und `cli/decommission_v1.php --check`
  zeigen, was schon entfernt ist.
- Meldet das Upgrade vor dem ersten Schritt `stale` (Hinweis), hat sich seit
  der Freigabe etwas geändert: Freigabe zurückziehen, prüfen, neu freigeben.
- Scheitert das Upgrade mit `error_v1removalinterrupted_stale`, ist der Abbau
  begonnen und etwas weicht vom freigegebenen Stand ab (die Meldung nennt die
  Strukturen; `intent` = Journal passt nicht zur Freigabe). Widerruf und neue
  Freigabe sind gesperrt. Die Abweichung klären und entweder die Daten auf den
  freigegebenen Stand zurückbringen oder die Datenbanksicherung von vor dem
  Upgrade einspielen; danach das Upgrade erneut starten. Das Journal nie von
  Hand löschen: Ohne Intent wäre ein fehlender Schritt nicht mehr zuordenbar.
- **Wieder aufgetauchte Struktur.** Ist eine bereits entfernte Alttabelle oder
  `elang.options` wieder da (Teilwiederherstellung, manuelle Anlage), zählt sie
  als Abweichung: Der Lauf stoppt vor dem nächsten DROP, und unmittelbar vor
  dem Abschluss prüft er, dass **alle fünf** Strukturen fehlen
  (`v1_manifest::structures_back()`). Solange eine da ist, wird der Abbau nicht
  als erledigt gespeichert, und der Savepoint wird nicht erreicht. Der Lauf
  löscht die Struktur **nicht** selbst: Ihr Inhalt ist unbekannt. Prüfen, was
  sie enthält; dann entweder die Sicherung von vor dem Upgrade einspielen oder,
  wenn sie nachweislich nichts Benötigtes enthält, sie selbst entfernen und das
  Upgrade erneut starten.
- **Format-1-Freigabe bei begonnenem Abbau** (`error_v1removalinterrupted_stale`
  mit `activities`, Format 1, Abbau begonnen): Es gibt keinen Weg nach vorn,
  auch nicht nach einer Rückführung des Inhalts, weil Format 1 den Stand nicht
  vollständig bindet. Einziger Weg ist die Datenbanksicherung (und die
  `moodledata`-Dateien) von vor dem Upgrade, das den Abbau begonnen hat. Dort
  ist der Abbau nicht begonnen; die Format-1-Freigabe gilt beim nächsten
  Upgrade als veraltet (Hinweis, nichts wird gelöscht) und wird nach Prüfung
  neu erteilt — dann in Format 2; das folgende Upgrade baut ab. Eine pauschale
  Entsperrung, das Löschen des Journals oder das Nachtragen einer
  Format-2-Freigabe von Hand sind kein zulässiger Weg. Diesen Weg prüft
  `v1_decommission_residual_test::test_the_backup_from_before_the_removal_is_the_way_back`.
- Scheitert es mit `error_v1removalinterrupted_busy`, hielt ein anderer
  Lifecycle-Schritt die Sperre: das Upgrade einfach erneut starten.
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
| `tests/local/migration/v1_lifecycle_test.php` | Klassifizierung: nativ, `pending`, `nocontent`, `migrated`; mehrdeutige Teildaten (nur `elang_users`/`elang_help`/`elang_check`, ohne `options`) nie `nocontent`; belastbare und ambivalente frühere Freigaben; fehlende Quelle nie `approved` (auch mit aufgezeichnetem Abbau, solange `options` da ist); erneuter Lauf ändert nichts |
| `tests/local/migration/v1_unproven_signoff_test.php` | **echtes Core-Upgrade**: Altfreigabe ohne Digest mit Teilbeständen (ohne `elang_cues`) → `migrated`, Freigeber bleibt, Abbau blockiert; bleibt nur bei nachweislich abgeschlossenem Abbau; Stale-Prüfung ohne Cue-Tabelle und ohne Digest; options-only ohne Zustand blockiert, nach Klassifizierung im Manifest; mehrdeutige Altprovenienz über zwei Blöcke (0803 → 0805) nicht übernommen; ungültiges UTF-8 → `error_v1digestencoding`, Freigabe veraltet, Lauf löscht nichts |
| `tests/local/migration/v1_decommission_journal_test.php` | **echtes Core-Upgrade**: Absturz zwischen DROP und Fortschritt bei **jedem** Schritt inkl. erstem → Version bleibt, Intent offen, Lifecycle gesperrt (neue Freigabe, Widerruf, Verifikation, Freigabe, Einreihen), derselbe Lauf schließt ab, V2-Daten identisch, Schema-Diff leer; offener Intent + weitere Änderung → Upgrade-Fehler, nichts gelöscht, nach Rückführung fortsetzbar; fremder/unlesbarer Intent → nichts gelöscht; Intent mit vorhandener Struktur → DROP wiederholt; Änderung nach Teilabbau → Upgrade-Fehler statt Savepoint; Format-1-Freigabe im Abbau → gestoppt, Entscheidungen bleiben |
| `tests/local/migration/v1_decommission_residual_test.php` | **echtes Core-Upgrade**, #37 AK3/AK4: Format-1-Freigabe im begonnenen Abbau → bei **jedem** Versuch (von 2026120804 und von 2026121700 aus) Upgrade-Fehler `activities`, kein weiterer DROP, Fortschritt unverändert, Freigabe unverändert, kein Savepoint — unverändert und mit am Plugin vorbei geänderter Cue-Zeit, zusätzlichem Hinweis, Transkript bzw. Medium **samt nachgeführtem Inhaltshash**; ebenso ohne `elang_cues`. Weg zurück: Sicherung von vor dem Abbau → Hinweis „veraltet“, alles bleibt, neue Freigabe (Format 2), nächstes Core-Upgrade baut vollständig ab. Bereits entfernte Struktur wieder da → Stopp vor dem nächsten DROP bzw. vor dem Abschluss, Struktur bleibt, `completed()` falsch, kein Savepoint; nach Entfernen durch den Admin Abschluss |
| `tests/local/migration/v1_signoff_test.php` | native V2 nie gelistet/freigebbar; gleiche ID-Mengen und Zahlen; Ausnahmefreigabe nur mit genau der gefundenen Zahl; veralteter/fremder Digest; Rollback bei Fehler; V2-Neuveröffentlichung lässt die Freigabe stehen; jede Änderung an Quelle (alle vier Tabellen, `options`) oder migrierter Version → `verified`, alte Entscheidung bleibt bis zur neuen Freigabe |
| `tests/local/migration/v1_decommissioner_test.php` | nichts freizugeben ohne Altdaten; Blocker; veraltete Freigabe verschiebt, Widerruf und erneute Freigabe |
| `tests/local/migration/v1_decommission_upgrade_test.php` | **echtes Core-Upgrade** (`upgrade_plugins()`): spätere Freigabe über zwei reale Wege (0803 → 0805 ohne Freigabe, 0804 → 0805 mit Freigabe); Abbruch nach dem Fortschritt **jedes** Schritts → Version bleibt, Fortschritt steht, kein Widerruf, derselbe Lauf setzt fort; Änderung jeder Struktur bzw. neue verwaiste Zeile nach der Freigabe → nichts entfernt; Änderung nach Teilabbau stoppt vor dem nächsten DROP; veraltete Freigabe blockiert; V2-Daten je Primärschlüssel und Feld-Hash identisch; Schema-Diff gegen `install.xml` |
| `tests/local/migration/v1_decommission_restore_test.php` | echt migrierte Aktivität mit Versuch, Antworten, Bewertung und Abschluss: nach dem Abbau per Core-Upgrade gesichert und wiederhergestellt; Inhalte, Versuche, Antworten, Bewertung, Abschluss gleich; Kopie ohne V1-Herkunft |
| `tests/local/migration/v1_lifecycle_lock_test.php` | echter zweiter Prozess hält die Sperre: Migration, Verifikation und Freigabe werden abgewiesen, der Abbau verschoben — bei begonnenem Abbau scheitert stattdessen das echte Core-Upgrade (`error_v1removalinterrupted_busy`), die Version bleibt. Wettläufe mit zwei echten Prozessen und Barriere (`tests/fixtures/v1_operation.php`): zwei gleichzeitige Freigaben → genau eine; Widerruf ↔ Abbau; Einreihen ↔ Abbau — nie überlappend (Sperrprotokoll), Ergebnis jeweils konsistent (nicht im Release-ZIP) |
| `tests/upgrade_test.php` | echtes Upgrade von V1 (PostgreSQL und MariaDB) mit Zuständen; Vertragstest: der neueste Upgrade-Block gehört zu `version.php` und ruft den Abbau vor seinem Savepoint auf, genau einmal im Skript |
| `tests/backup/restore_test.php`, `tests/privacy/provider_test.php` | Restore ohne Herkunft und ohne Person; Freigabe überlebt die Anonymisierung |
| `tests/behat/write_entry_points.feature` | Verifizieren, Freigeben, Abbau freigeben und zurückziehen: GET/HEAD, POST ohne/mit falschem `sesskey`, falscher Digest, Lehrkraft, native V2, gültiger POST und die Schaltflächen der Seite |
