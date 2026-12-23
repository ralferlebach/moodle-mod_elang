# Musterlösung, Versuche und Bewertung (#39)

Zuständig ist `classes/local/domain/attempt_policy.php`. Die Durchsetzung
passiert an zwei Stellen: `attempt_manager::start_attempt()` (unter der
Learner-Sperre) und `elang_can_export_solution()` in `lib.php`, das
`transcript.php` vor jeder Ausgabe aufruft.

## Einstellungen

| Feld | Werte | Standard |
|---|---|---|
| `solutionavailability` | `never`, `aftersubmission`, `always` | `never` |
| `solutionrelease` | `finished` (nach jedem abgeschlossenen Versuch), `final` (nach dem letzten erlaubten Versuch) | `finished` |
| `attemptlimit` | 0 (unbegrenzt) oder 1–10 | 0 |

Bewertet wird immer der beste abgeschlossene Versuch. Für Personen mit
`mod/elang:exportsolution` gilt keine dieser Einschränkungen. Der Hinweis, der
die Lösung einer einzelnen Lücke zeigt (mit Abzug), ist eine eigene,
beabsichtigte Funktion und bleibt davon unberührt.

## Regeln

- **An die exportierte Version gebunden.** Lernende erhalten nur die Lösung der
  veröffentlichten Version, und `aftersubmission` verlangt einen eigenen
  abgeschlossenen Versuch an genau dieser Version. Ein Versuch an einer
  früheren Version gibt nichts von einer neueren frei. Frühere Versionen
  exportiert nur, wer `mod/elang:exportsolution` hat.
- **`always`:** Die Lösung der veröffentlichten Version gibt es auch ganz ohne
  Versuch. `solutionrelease` spielt dann keine Rolle. Die Aussage „erst nach
  eigenem abgeschlossenen Versuch" gilt nur für `aftersubmission`.
- **Was das Limit zählt.** `attemptlimit` zählt **alle begonnenen Versuche**
  einer Aktivität, **versionsübergreifend** und **einschließlich
  abgebrochener** — nicht nur bewertete oder abgeschlossene. Eine neue
  Veröffentlichung setzt das Limit **nicht** zurück: Wer sein Limit an Version
  1 ausgeschöpft hat, kann an Version 2 keinen Versuch mehr beginnen. Das ist
  die gewählte Semantik; eine andere (etwa je Version) wäre eine didaktische
  Entscheidung, die ausdrücklich getroffen werden müsste.
- **`final`:** Die Lösung gibt es erst, wenn alle erlaubten Versuche
  verbraucht sind (jeder begonnene Versuch zählt, auch ein abgebrochener) und
  keiner mehr läuft. `final` setzt deshalb ein Limit voraus; das Formular
  verlangt es (`error_solutionreleasenolimit`).
- **Limit serverseitig.** `start_attempt()` lehnt einen neuen Versuch jenseits
  des Limits ab (`error_attemptlimitreached`). Die Prüfung liegt unter
  derselben Learner-Sperre wie alle anderen Versuchsoperationen (#42), sodass
  zwei parallele Starts nicht beide den letzten Versuch belegen können. Einen
  offenen Versuch wieder aufzunehmen zählt nicht als neuer Versuch.
  `view.php` zeigt nach Ausschöpfung statt des Players einen Hinweis.
- **Keine Umgehung durch Parallelität.** Unter `final` ist die Freigabe erst
  möglich, wenn kein Versuch mehr beginnen kann; also kann auch nach der
  Freigabe keiner mehr beginnen. `transcript.php` ermittelt die Version einmal
  und prüft und exportiert genau diese, sodass eine zwischendurch
  veröffentlichte neue Version nicht freigeschaltet wird.

## Warnung an Lehrende

`attempt_policy::grading_at_risk()` erkennt eine bewertete Aktivität, die die
Lösung erreichbar macht, solange noch weitere Versuche möglich sind:

- `always`, oder
- `aftersubmission` mit `finished` und einem Limit ungleich 1, oder
- `final` ohne Limit.

Die Aktivitätsseite zeigt Lehrenden (`moodle/course:manageactivities`) dann
`gradingriskwarning`. Das Einstellungsformular wendet **dieselbe** Funktion auf
die gerade eingegebenen Werte an (`mod_form::definition_after_data()`): Es
warnt genau dann, wenn die Aktivitätsseite nach dem Speichern warnen würde —
auch bei `always` mit noch eingestelltem `final`, wo `final` keine Rolle
spielt, bei numerischer Bewertung wie bei einer Skala. Früher blendete das
Formular die Warnung allein wegen `final` aus (#39 AK3). Die Kombination bleibt
erlaubt, denn beim Üben ist sie gewollt.

## Upgrade

Schritt 2026120803 legt `attemptlimit` (0) und `solutionrelease`
(`finished`) an. Bestehende Aktivitäten behalten dadurch unbegrenzte Versuche
und die Lösung nach abgeschlossenem Versuch. Keine Bewertung wird neu
berechnet. Geändert hat sich nur, was vorher eine Lücke war: Ein
abgeschlossener Versuch an einer alten Version gibt die Lösung einer neuen
Version nicht mehr frei.

## Tests

| Test | Deckt ab |
|---|---|
| `tests/local/domain/attempt_policy_test.php::test_solution_release_matrix` | 42 Fälle: alle Freigaberegeln × Version A/B × eigener, fremder oder kein Versuch × laufend, abgebrochen oder abgeschlossen × Limit offen oder erschöpft × Bewertung 0, Punkte oder Skala; Lehrende immer |
| `…::test_the_limit_is_enforced_on_start_and_closes_the_release` | Limit beim Start, Wiederaufnahme, Freigabe erst nach dem letzten Versuch, danach kein Start mehr |
| `…::test_grading_risk` | Warnregel |
| `tests/behat/solution_policy.feature` | Üben (Lösung nach Abschluss, erneuter Versuch möglich); alte Version öffnet nichts, in PDF, TXT, DOCX und ODT; bewertet mit `final` und Limit; Warnung nur für Lehrende; Formularprüfung; Wechsel `aftersubmission`/`final` → `always`: Formular und Seite warnen gleich, zurück → keine Warnung; formativ (Bewertung 0) → keine |
| `tests/local/domain/attempt_interleaving_test.php::test_attempt_limit_and_solution_release_under_concurrency` | echte Mehrprozess-Wettläufe mit Barriere (#42-Infrastruktur): zwei Starts am letzten Platz → derselbe offene Versuch, kein dritter; Abschluss gegen Start → Start abgewiesen, Lösung nicht vor dem Commit des Abschlusses; Start gegen Abschluss; neue Version wird nicht freigegeben |
| `tests/navigation_test.php` | Navigation und `always`/`aftersubmission` mit veröffentlichter Version |
