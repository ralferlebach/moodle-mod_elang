# Barrierefreiheit: was geprüft ist und was nicht

Orientierung: **WCAG 2.2 Stufe AA** (#53). Wo eine Einrichtung mehr verlangt —
etwa BITV 2.0 oder EN 301 549 —, ist AA die Untergrenze, nicht das Ziel. Das ist
eine Orientierung, **keine Zertifizierung**: eine Konformitätsaussage setzt eine
Prüfung durch Menschen mit Hilfstechnologie voraus (siehe „Manuell zu prüfen“),
und Teile der Oberfläche gehören Moodle oder einem Videoanbieter, nicht dem
Plugin.

Dieses Dokument beantwortet zwei Fragen getrennt: was **automatisch** geprüft
wird und was jemand **tatsächlich mit einer Hilfstechnologie** bedient hat. Die
zweite Frage kann kein Test beantworten, und ein Dokument, das das verwischt,
ist schlimmer als keines.

## Automatisch geprüft

Alle Prüfungen laufen in Playwright gegen eine echte Moodle-Installation
(`.github/workflows/playwright.yml`), nicht gegen eine Vorschau, in **Chromium
und Firefox**.

### axe-core, Schweregrad „serious“ und „critical“

Regelsatz: die axe-Tags `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa` und
`wcag22aa`. axe ordnet jede Regel der WCAG-Version zu, die das Kriterium
eingeführt hat; nur `wcag2a`/`wcag2aa` zu nennen hätte alles seit 2.0
ausgelassen, darunter die Zielgröße (2.5.8).

Umfang: die ganze Seite **außer** Moodles Kursindex-Schublade
(`#theme_boost-drawers-courseindex`). Sie wird in Firefox zu einer scrollbaren
Region ohne fokussierbares Element, sobald der Kurs mehr Aktivitäten listet als
hineinpassen — ein Befund gegen Core-Markup auf jeder Seite, nicht gegen das
Plugin (`tests/playwright/tests/helpers.ts`).

| Geprüfte Ansicht | Spec | Warum sie eigens geprüft wird |
|---|---|---|
| `view.php` — der Player | `a11y.spec.ts` | die Ansicht, in der Lernende arbeiten |
| `report.php` — Versuchsübersicht | `a11y.spec.ts` | Tabelle, Filterformular, Aktionsmenüs |
| `edit.php` — Untertitel-Studio | `a11y.spec.ts` | die komplexeste Oberfläche des Plugins |
| `media.php`, `transcript.php` | `a11y.spec.ts` | Formular mit Dateiauswahl; Exportauswahl |
| Import-Dialog, offen und mit Fehler | `a11y.spec.ts`, `journey.spec.ts` | ein Dialog wird in dem Zustand geprüft, in dem er benutzt wird |
| leerer Entwurf im Studio | `journey.spec.ts` | der erste Zustand, den eine Autorin sieht |
| Player mit falscher Antwort, nach Abschluss | `journey.spec.ts` | Fehler- und Endzustand entstehen erst zur Laufzeit |
| Bericht mit Versuch | `journey.spec.ts` | Tabelle mit Daten statt leerer Hinweis |
| Player in Arabisch, Persisch, Japanisch, Chinesisch | `scripts.spec.ts` | RTL-Spiegelung und CJK-Schrift bei 390 px bzw. 200 % |

**Jeder Scan weist zuerst nach, was er scannt (#61, seit 2026122300).** Eine
leere Seite, ein Anmeldeformular oder eine Fehlermeldung kann barrierefrei sein;
ein grünes axe-Ergebnis darauf sagt nichts. `expectNoSeriousA11yViolations`
verlangt deshalb eine Seitenidentität und prüft vor axe: HTTP-Status 200 des
Dokuments, die Adresse nach allen Weiterleitungen samt Aktivität, kein
Anmeldeformular und keine Fehlerseite, sichtbarer Inhalt genau dieses Zustands.
`a11y.spec.ts` belegt die Ablehnung an echten falschen Seiten (404, Weiterleitung
zur Anmeldung, andere Aktivität, Player im Fehlerzustand) und an nachgestellten
Antworten (500, leer, Bericht ohne Kennzahlen, Fehlerseite mit 200), mit
Positivkontrolle.

Dabei hat sich gezeigt: Der frühere Einzelscan von `view.php` lief mit der
Lehrkraft, die keinen Versuch starten darf, und damit auf der Fehlermeldung des
Players. Der arbeitende Player war nur in `journey.spec.ts` und
`scripts.spec.ts` gescannt. Jetzt scannt `a11y.spec.ts` ihn als Lernende:r und
den Zustand ohne Versuchsrecht ausdrücklich als solchen.

### Kernablauf von Anfang bis Ende (#53 DoD1)

`journey.spec.ts`, je Browser auf einer eigenen Aktivität, die als Entwurf mit
lokalem Medium und sonst nichts beginnt:

1. **Autorin**: leerer Entwurf (axe), Import-Dialog per Tastatur geöffnet —
   `role="dialog"`, `aria-modal`, zugänglicher Name, Fokus im Dialog —,
   **Fehlerpfad** „keine Untertiteldatei“ als `role="alert"` (axe), dann die
   echte WebVTT-Datei mit Lückenmarkierung, Übernahme, Fokus zurück auf der
   auslösenden Schaltfläche, Speichern, Veröffentlichen.
2. **Lernende, nur Tastatur**: Tab bis zur Lücke (Name „Lücke 1“ aus dem
   Sprachpaket), **Fehlerpfad** falsche Antwort — angesagt in der Live-Region der
   Lücke (`role="status"`, `aria-live="polite"`), axe —, Hinweis per Enter auf
   der benannten Schaltfläche, der Hinweistext erscheint in der Live-Region und
   der Fokus kehrt in die Lücke zurück, richtige Antwort, Abschluss per Enter,
   Endstand angesagt (axe).
3. **Bericht**: Versuch in der Tabelle, Spaltenköpfe mit `scope`, Fortschritt
   als `progressbar` mit Wert (axe); **Export** als CSV per Tastatur geöffnetem
   Menü, Datei enthält den Versuch.
4. **Sicherung und Wiederherstellung** über Moodles Oberfläche (Sicherung im
   Schritt „Jump to final step“, Wiederherstellung in den bestehenden Kurs);
   die wiederhergestellte Aktivität spielt ihren veröffentlichten Inhalt, ohne
   Nutzerdaten. Der Seed schaltet asynchrone Sicherungen auf der Testsite ab,
   weil ein Browsertest keinen Cron laufen lassen kann.

### Tastatur

- **Vollständiger Lernendenfluss ohne Maus** (`player.spec.ts`,
  `journey.spec.ts`): Tab bis zur Lücke, tippen, Enter; Hinweis und Abschluss
  per Enter. Tab mit Obergrenze, damit eine kaputte Reihenfolge sichtbar
  scheitert statt den Lauf hängen zu lassen.
- **Sichtbarer Fokus** (2.4.7) an Lücke, Speichern, Import und Veröffentlichen,
  auch bei 200 % und in RTL (`scripts.spec.ts`).
- **Import-Dialog**: Fokus wandert hinein, Tab/Shift+Tab laufen im Dialog um,
  Escape schließt, der Fokus kehrt zurück (Jest `mount.test.tsx`,
  `journey.spec.ts`).
- **Zeitleiste**: Kanten sind `role="slider"` mit `aria-valuenow` und per
  Tastatur fokussierbar (`studio.spec.ts`). Ziehen ist nie der einzige Weg
  (2.5.7): Start- und Endzeit haben eigene Eingabefelder im Inspektor.

### Vergrößerung, Reflow, Seitenverhältnisse

200 % und 400 % (simuliert über 640 × 512 bzw. 320 × 256) im Player, 200 % im
Studio: kein seitliches Scrollen, Lücke sichtbar und breiter als 20 px,
Werkzeugleiste erreichbar. 390 × 844: Medium und Transkript passen gemeinsam.
Vier Seitenverhältnisse (16:9, 4:3, 9:16, 21:9) mit echten lokalen Clips
(`canvas-ratio.spec.ts`, `responsive.spec.ts`).

### Sprache, Richtung, Schrift (#53 AK2/DoD2)

- **Oberflächensprachen** Arabisch und Persisch (RTL), Japanisch und
  vereinfachtes Chinesisch: echte Moodle-Sprachen auf der Testsite
  (`tests/fixtures/language_stub.php` schreibt deren `langconfig`), also mit
  dem `lang`- und `dir`-Attribut, das Moodle setzt, und den Strings des Plugins
  aus `lang/<code>/`. Geprüft: richtiges Paket (Text aus der Sprachdatei, nicht
  aus einer Kopie im Test), Richtung, kein seitliches Scrollen, Fokus sichtbar,
  axe.
- **Inhalt in mehreren Schriften** in einer Aktivität: zerlegt getipptes „é“
  (NFD gegen gespeichertes NFC), Japanisch, Arabisch in einer LTR-Seite, ein
  Emoji außerhalb der BMP vor der Lücke (UTF-16 gegen Codepunkte), Obersorbisch.
  Jede Lücke wird bewertet; jede Untertitelzeile trägt `dir="auto"` und die
  Sprache der Übung (3.1.2 Sprache von Teilen), Eingaben `dir="auto"`.
- **Plural und Zählformen**: Zählangaben stehen nach dem Muster „Label: Zahl“
  (siehe `terminology.md`); `lang_contract_test` weist englische Quellstrings mit
  „(s)“-Pluralen oder einer Zahl direkt vor dem Substantiv zurück — der Fall, den
  Polnisch, Tschechisch, Ukrainisch und Sorbisch (Dual) nicht übersetzen können.

### Nicht farbabhängig

Bewertungszustände sind Symbol **und** zugänglicher Name, nicht nur Farbe. Der
Auswahlrand der Cue-Liste ist Kante **und** `aria-current`. Der Fortschritt bei
„beantwortet“ ist Zahl **und** Balken.

### Einwilligung, Fehlermeldungen, Medien (#53 AK3)

- Ein Anbieter-Iframe entsteht erst nach Zustimmung; bis dahin geht keine
  Anfrage an YouTube/Vimeo, danach genau die datenschutzfreundliche Einbettung
  (`consent.spec.ts`, `docs/dev/provider-embeds.md`). Eine direkte URL lädt nur
  die gespeicherte Adresse, sonst nichts von außerhalb.
- **Keine sensiblen Fehlermeldungen**: Player und Editor zeigen eine
  Servermeldung nur, wenn sie eine Moodle-Exception ist (in der Sprache der
  Person, ohne Debug-Details außer bei eingeschaltetem Debugging). Netzwerk- und
  Skriptfehler werden geloggt; angezeigt wird die eigene Meldung des Plugins.
  Scheitert das Laden der Strings selbst, steht die vom Server gerenderte,
  lokalisierte Meldung da (`i18n.spec.ts`).
- **Lokale Medien**: Tests spielen Clips aus `tests/fixtures/media/` von der
  Testsite; Anbieterhosts werden im Test beantwortet, nichts verlässt die
  Maschine.

## Kriterien von WCAG 2.2 AA, auf die das Plugin Einfluss hat

| Kriterium | Stand | Beleg / Einschränkung |
|---|---|---|
| 1.1.1 Nicht-Text-Inhalt | erfüllt | Symbolschaltflächen mit `aria-label`, Symbole `aria-hidden` |
| 1.2.x Untertitel/Audiodeskription | Inhalt der Autorin | das Plugin erzeugt Untertitel; ob ein Medium Audiodeskription braucht, entscheidet die Lehrperson |
| 1.3.1 Info und Beziehungen | erfüllt | Tabellen mit `scope`, Dialog-Rollen, Tabs mit `aria-selected` |
| 1.4.3 Kontrast | automatisch | axe; Theme-Farben gehören Moodle. Gefunden und behoben: der erledigte Schritt der Einführung war `text-muted` auf `alert-info` (3,69:1), jetzt durchgestrichen in voller Farbe |
| 1.4.4 / 1.4.10 Zoom, Reflow | automatisch | 200 %, 400 %, 320 px; die Studio-Arbeitsfläche ragte bei 640 px um 4 px heraus (Bootstrap-Zeile), behoben in `styles.css` |
| 1.4.13 Inhalt bei Hover/Fokus | erfüllt | Tooltips nur als `title`, keine eigenen Hover-Ebenen |
| 2.1.1 Tastatur | automatisch | Lernendenfluss, Dialog, Zeitleiste, Export-Menü |
| 2.4.3 / 2.4.7 Fokusreihenfolge, sichtbarer Fokus | automatisch | Fokusrückgabe nach Dialog, Fokusindikator |
| 2.4.11 Fokus nicht verdeckt | teilweise | Overlay-Untertitel liegen über dem Bild, nicht über fokussierten Bedienelementen; Moodles fixierte Kopfzeile ist Theme |
| 2.5.7 Ziehbewegungen | erfüllt | Zeitleiste hat Eingabefelder als Alternative |
| 2.5.8 Zielgröße (Minimum) | automatisch, eine begründete Ausnahme | axe-Regel `target-size`; ausgenommen nur die 6 px breiten Kanten der Zeitleiste nach der Ausnahme „gleichwertiges Steuerelement“ des Kriteriums — Start- und Endzeit haben volle Eingabefelder im Inspektor (`EQUIVALENT_CONTROLS` in `helpers.ts`, nur diese Regel, nur diese Elemente) |
| 3.1.1 / 3.1.2 Sprache der Seite / von Teilen | erfüllt | Moodle setzt `lang`; Untertitel tragen die Übungssprache |
| 3.2.6 Konsistente Hilfe | Moodle | Hilfe-Links kommen aus Moodles Formularen |
| 3.3.1 Fehlererkennung | automatisch | Import-Fehler `role="alert"`, Lückenstatus als Live-Region |
| 3.3.7 / 3.3.8 Redundante Eingabe, Authentifizierung | Moodle | keine eigenen Formulare dieser Art |
| 4.1.2 Name, Rolle, Wert | automatisch | Rollen und Namen werden in den Tests gegen das Sprachpaket geprüft. Gefunden und behoben: der Fortschrittsbalken im Bericht hatte keinen Namen (`aria-progressbar-name`) |
| 4.1.3 Statusmeldungen | automatisch | `role="status"`/`aria-live` an Editor-Status, Lückenstatus, Ladefehler |

## Manuell zu prüfen — Stand und Grenzen

Automatische Prüfungen finden, was sich im DOM erkennen lässt. Ob eine
Statusänderung **verständlich angesagt** wird, ob die Reihenfolge der Ansagen
einen Sinn ergibt, ob ein Vollbild auf iOS noch bedienbar ist — das entscheidet
nur ein Mensch mit der Hilfstechnologie in Betrieb. Ebenso die muttersprachliche
Abnahme der Übersetzungen (siehe `terminology.md`).

**Owner-Entscheidung vom 22.12.2026** ([#53](https://github.com/ralferlebach/moodle-mod_elang/issues/53),
abgeschlossen): Für 2.1.0 genügt die automatisierte technische Abnahme
(axe, Playwright-Tastaturpfade und der automatisierte Orca-Lauf unten). Die
einmalige menschliche Abnahme ist **abbestellt**, keine Freigabevoraussetzung.
Die übrigen Zeilen der Tabelle sind **nicht geprüft** und bleiben als Grenze
dokumentiert; sie sind keine Pflicht. Es gibt **keine
WCAG-Konformitätsaussage** und keine Zertifizierung.

| Prüfung | Umgebung | Ablauf | Ergebnis | Datum |
|---|---|---|---|---|
| Lernenden- und Autorenfluss, Bericht/Export | Orca 46.1 + Firefox 153 (Linux, Testumgebung) | siehe „Automatisierter Screenreader-Lauf (Orca)“ unten | **automatisiert** ausgeführt (Skript steuert echte Tasten, Orca spricht); Mängel behoben bzw. als Grenze eingetragen; ausgewertet durch den Entwicklungsagenten. **Keine manuelle Abnahme** im Sinn von #53 DoD1 | 10.12.2026 |
| Einmalige menschliche Abnahme der Kernaufgaben (#53 DoD1) | frei wählbar | „Menschliche Abnahme (#53 DoD1) — vom Owner abbestellt“ unten | **abbestellt** (Owner-Entscheidung, #53 abgeschlossen); nicht durchgeführt | 22.12.2026 |
| Lernendenfluss | NVDA + Firefox | Übung öffnen, Cue anhören, Lücke füllen, prüfen, Hinweis anfordern, mit Enter weiter, abschließen | nicht geprüft | — |
| Lernendenfluss | VoiceOver + Safari | wie oben | nicht geprüft | — |
| Autorenfluss | NVDA + Chrome | Medium setzen, importieren, Cue wählen, Lücke bearbeiten, veröffentlichen | nicht geprüft | — |
| Vollbild mit Einblendung | iOS + Safari | Anbieter- und Dateimedium im Vollbild | nicht geprüft | — |
| RTL-Lernendenfluss | NVDA + Firefox, Oberfläche Arabisch | wie Lernendenfluss | nicht geprüft | — |
| WebKit/Safari Desktop | Safari aktuell | Player und Studio bedienen | nicht geprüft | — |

**Worauf dabei zu achten ist**, über „liest es vor“ hinaus:

- Wird die Bewertung einer Lücke angesagt, ohne dass man sie suchen muss? Die
  Statusanzeige ist eine Live-Region; ob sie im richtigen Moment und nicht
  dauernd spricht, zeigt erst der Betrieb.
- Ist nach dem Schließen des Import-Modals klar, wo man ist? (Orca 46 sagt den
  korrekt zurückgegebenen Fokus nicht an, siehe unten; mit NVDA/VoiceOver prüfen.)
- Ist bei „am Untertitel angehalten“ hörbar, dass etwas zu tun ist?
- Wird ein französischer Untertitel auf einer deutschen Seite mit französischer
  Aussprache gelesen (Sprache von Teilen)?

## Automatisierter Screenreader-Lauf (Orca) — keine manuelle Abnahme (#53 DoD1)

**Einordnung vorab.** Der folgende Lauf ist **keine** manuelle Abnahme: ein
Skript hat echte Tasten gedrückt, ein echter Screenreader hat gesprochen, und
der Entwicklungsagent hat das Sprachprotokoll ausgewertet. Kein Mensch hat die
Oberfläche bedient oder die Ansagen gehört. Der Lauf ist als automatisierte
Evidenz abgenommen. Nach der Owner-Entscheidung vom 22.12.2026 genügt diese
automatisierte technische Abnahme für #53; die menschliche Abnahme ist
abbestellt (Abschnitt „Menschliche Abnahme (#53 DoD1) — vom Owner
abbestellt“). Die frühere Überschrift „Manuelle Tastatur- und
Screenreader-Abnahme“ war missverständlich.


**Datum:** 10.12.2026. **Commits:** Erstlauf auf `c6baea4` (Ausgangsstand),
Nachlauf nach den Korrekturen auf `b248d16` und Schlusslauf auf `e259aa8`
(nach Merge von `work-0805`). Die Rohprotokolle (Sprachprotokoll, Fokus je
Taste, gefiltertes Orca-Debug-Log, Umgebungsdatei) liegen im Nachweispaket
unter `evidence/a11y/sr-<commit>/`, das Steuerwerkzeug unter
`evidence/a11y/harness/`.

### Was hier geprüft wurde — und was nicht

Ein **echter Screenreader** lief gegen die lokale Moodle-Testsite: Orca liest
über AT-SPI den Barrierefreiheitsbaum des Browsers und spricht über
Speech-Dispatcher. Die Tasten sind **echte X-Tastaturereignisse** (xdotool
über XTEST), die Orca wie eine Tastatur sieht und selbst auswertet (Lese- und
Fokusmodus, Orca-Befehle wie `t` für „nächste Tabelle“). Kein Klick, keine
Maus, kein DOM-Zugriff im Ablauf. Protokolliert wird je Taste: was Orca
**gesagt** hat (jede Äußerung, die Speech-Dispatcher erhielt, mit Zeitstempel)
und welches Objekt laut AT-SPI den Fokus hat (Rolle, Name, Zustände).

Gesteuert hat den Ablauf ein Skript, nicht eine Person; **bewertet** wurden die
Ansagen anhand des Sprachprotokolls durch den Entwicklungsagenten. Das ist ein
tatsächlicher Screenreader-Lauf in der Testumgebung, aber **keine Prüfung durch
einen Menschen mit eigener Hilfstechnologie-Erfahrung** und keine
Konformitätsaussage. NVDA, VoiceOver und iOS aus der Tabelle oben sind nicht
geprüft (Prüfprotokoll-Vorlage unten, optional). **WebKit wurde nicht
getestet.**

### Umgebung und Werkzeugversionen

| Komponente | Version / Einstellung |
|---|---|
| Moodle | 4.5.17 (Build 20261207), PostgreSQL 16, `php -S localhost:8001`, Seed `tests/playwright/seed.php` |
| Betriebssystem | Ubuntu 24.04.5 LTS, Xvfb 21.1.12, Fenstermanager Openbox 3.6.1 |
| Screenreader | Orca 46.1 (Ubuntu-Paket), Standardeinstellungen, Desktop-Tastaturbelegung |
| Barrierefreiheits-Schnittstelle | at-spi2-core 2.52.0, libatk-adaptor |
| Sprachausgabe | Speech-Dispatcher 0.12.0-rc2, Ausgabemodul `sd_generic` → Protokolldatei + espeak-ng 1.51 (Audio auf ALSA-Null-Gerät) |
| Browser | Firefox 153.0 (Playwright-Build `firefox-1538`), frisches Profil, `GNOME_ACCESSIBILITY=1`, Fremdhosts über einen toten Proxy gesperrt (nur `localhost` erreichbar) |
| Tastatur | xdotool 3.20160805 (XTEST) |

Alle Pakete stammen aus den offiziellen Ubuntu-Quellen (`apt-get` über den
Proxy der Umgebung). Abweichungen von einem Desktop: kein GNOME, nur Openbox
(ohne Fenstermanager bekam Firefox keinen Tastaturfokus); Moodle-Einführungstouren
für die beiden Testkonten als gesehen markiert, damit Core-Popups den Ablauf
nicht unterbrechen. Chromium wurde verworfen: ohne Desktop-Shell meldet Chrome
for Testing seinem Fenster keine `EMBEDS`-Relation, Orca hält deshalb jede
Live-Region für „nicht im aktiven Tab“ und schweigt; das hätte eine von der
Voreinstellung abweichende Orca-Einstellung gebraucht.

Navigation: Adressen werden in die Adresszeile getippt (das ist nicht
Prüfgegenstand), danach `Strg+Pos1`, Tab auf „Skip to main content“, Enter —
wie ein Screenreader-Nutzer eine neue Seite beginnt. Ab dort nur Tab,
Umschalt+Tab, Enter, Leertaste, Pfeiltasten, Escape und Orca-Befehle.

### Ergebnis je Schritt

Ansagen wörtlich aus dem Sprachprotokoll (gekürzt; „?“ steht dort für
Zeichen wie „–“ oder „·“, die das Protokollmodul nicht als UTF-8 erhielt).
„Mangel → behoben“ heißt: im Erstlauf gefunden, korrigiert, im Nachlauf
bestätigt.

**Lernende** (Konto mit Rolle Student, Aktivität mit lokalem Medium):

| Schritt | Tasten | Orca sagt (Auszug) | Bewertung |
|---|---|---|---|
| Aktivität öffnen | Seite laden | „Page has 8 landmarks, 1 heading … Exercise ready. … Score: 0%“ | ok. Hinweis: der Punktestand wird beim Laden angesagt (Live-Region wird mit dem gespeicherten Stand gefüllt) — informativ, nicht geändert |
| Player abspielen | Tab bis „Play push button“, Leertaste | „Pause“ (Name wechselt), danach „leaving main content … document web“ | Abspielen ok. **Grenze (Browser):** Firefox blendet seine nativen Videobedienelemente beim Abspielen aus, der Fokus fällt laut AT-SPI auf das Dokument; ein zweites Leertaste-Drücken war im 2-s-Testclip nicht mehr als Pause nachweisbar. Das Plugin verwendet die nativen Bedienelemente (`controls`), es setzt hier keinen Fokus |
| Lücke ausfüllen | Tab bis Lücke, tippen | „region Transcript, List with 1 item, Gap 1 entry. Focus mode“, Tippen → „Gaps answered: 1 of 1“ | ok (Name aus dem Sprachpaket, Rolle, Fortschritt als Live-Region) |
| Prüfen (Schaltfläche) | Tab „Check answer push button“, Enter | „Score: 0% · Incorrect“ | ok |
| Hinweis | Tab „Show a hint push button“, Enter | „Gap 1 entry chien. Focus mode · Incorrect Hint used: animal“ | ok — Fokus zurück in der Lücke, Hinweistext in der Live-Region |
| Richtige Antwort | Strg+A, tippen, Enter | „Score: 90% · Correct ? Hint used“ | ok |
| Abschließen | Tab „Finish attempt push button“, Enter | Erstlauf: „Attempt finished. Score: 90%“, dann „leaving main content … document web“, nächster Tab → „Show footer“ | **Mangel → behoben:** der fokussierte Knopf wurde deaktiviert, der Fokus fiel aufs Dokument. Jetzt: „statusbar … Attempt finished. Score: 90%“, der Fokus steht auf dem Ergebnis |
| Nach dem Abschluss | Tab | Nachlauf: „Check answer push button“; Schlusslauf: „leaving main content … Show footer push button“ | **Mangel → behoben** (`4453721`): die Prüfen-Knöpfe eines abgeschlossenen Versuchs blieben aktiv; sie werden jetzt mit den Lücken gesperrt, im Player ist danach nichts mehr zu bedienen |
| Abschließen mit offenen Lücken (Dialog) | Enter auf „Finish attempt“, Pfeil runter, Escape | „dialog“; Pfeil runter: „Finish attempt. Close push button“, „Empty gaps remaining: 5. Finish the attempt anyway?“, „Cancel push button. Finish attempt push button“; Escape: Fokus zurück auf „Finish attempt“ | **eingeschränkt (Moodle-Core):** Moodles Bestätigungsdialog setzt den Fokus auf einen namenlosen Container und verknüpft den Fragetext nicht (`aria-describedby`); Orca nennt den Dialognamen nicht, weil er dem Auslöser „Finish attempt“ gleicht. Die Frage ist im Lesemodus mit Pfeiltasten erreichbar. Fokusrückgabe korrekt (AT-SPI), Ansage bei Escape nicht in jedem Lauf (siehe Import-Dialog) |
| Einwilligung (Anbietervideo) | Tab auf den Knopf, Enter | Erstlauf: „Load the video from youtube push button.“ — kein Wort zum Datenfluss; nach Enter „leaving main content … document web“ | **Mängel → behoben:** der Knopf trägt jetzt Überschrift und Erläuterung als Beschreibung („Load the video from YouTube push button. This video is provided by YouTube Playing it connects your browser to YouTube. YouTube receives your IP address …“); der Anbieter heißt wie im Sprachpaket („YouTube“ statt „youtube“, auch im Rahmentitel); nach Zustimmung geht der Fokus in den Rahmen statt aufs Dokument. **Grenze der Testumgebung:** der Rahmen kann offline nicht laden (Fehlerseite), Orca sagte beim Wechsel in ihn nichts; mit echtem Anbieter nicht prüfbar (keine externen Dienste) |

**Lehrende** (Konto mit Rolle Editing Teacher):

| Schritt | Tasten | Orca sagt (Auszug) | Bewertung |
|---|---|---|---|
| Medium ändern (`media.php`) | Tab bis „Expand Other source collapsed push button“, Enter, Tab „Source address entry … selected“, Adresse tippen, Tab „Save changes push button“, Enter | „expanded · Collapse Other source“, Hilfetext vollständig, Seite lädt neu | ok (Erstlauf). Die Erfolgsmeldung ist Moodles Redirect-Hinweis im Hauptinhalt; beim Laden nicht automatisch angesagt (Core-Verhalten). Im Nachlauf brach das Tippen ab, weil Orca nicht in den Fokusmodus wechselte und die Buchstaben als Lesemodus-Befehle nahm — Ablaufproblem des Skripts; im Schlusslauf (Orca meldete „Focus mode“) gelang die Änderung wieder, das anschließende Vorlesen der Meldung scheiterte am Skript (Sprunglink nicht getroffen) |
| Studio öffnen | Seite laden, Tab | „Save draft push button“, „Import subtitles push button“, „Publish push button“, Videobedienelemente | ok |
| Zeitleiste | Tab auf Kanten und Segment | Erstlauf: „Start time horizontal slider 0“, „End time horizontal slider 2000“, Segment „Le chat dort ici mai push button“ | **Mängel → behoben:** Wert jetzt als Zeit („End time horizontal slider 00:02.000“, Pfeil rechts → „00:02.100 · Unsaved changes“); das Segment heißt nach dem ganzen Untertitel („Le chat dort ici maintenant push button“), sichtbar bleiben die ersten 20 Zeichen |
| Zeitleiste über das Medienende hinaus | Pfeil rechts auf „End time“ (Medium 2 s) | „00:02.100 · Unsaved changes · Not saved.“, zurück: „Saved what could be saved; some subtitles need attention.“, dann „All changes saved.“ | ok — Validierung und Speicherstatus werden angesagt |
| Cue bearbeiten | Enter auf Segment, Tab bis „Transcript entry Le chat dort ici“, Strg+Ende, tippen | „Saving… · All changes saved.“ | ok (Autosave als Live-Region) |
| Cue-Liste | Tab | „00:00.000 ? 00:02.000 Le chat dort ici Gaps: 1 push button“, „Subtitle actions collapsed push button. opens menu“, „Start time entry 00:00.000 selected“ | ok |
| Dialog „Untertitel importieren“ | Enter auf „Import subtitles“, Tab, Escape | „dialog · Cancel push button“, „Upload file page tab“; nach Escape kein Wort | Dialog ok: Orca lässt den Namen nur weg, weil er dem gerade angesagten Knopf gleicht (Debug-Log: „has same name as priorObj“). **Grenze (Orca 46):** der Fokus kehrt laut AT-SPI korrekt auf „Import subtitles“ zurück, Orca sagt ihn nicht an. Firefox meldet das Entfernen des Dialogs vor dem Fokuswechsel; Orca setzt beim Entfernen seinen Ort still auf den Auslöser und nimmt den folgenden Fokus als „keine Bewegung“. Eine Fokusrückgabe vor dem Entfernen (Layout-Effekt) änderte daran nichts und wurde zurückgenommen. Mit NVDA/VoiceOver zu prüfen |
| Veröffentlichen | Tab „Publish push button“, Enter | „Saving… · All changes saved. · Version published.“, danach lädt die Seite neu | ok — die Bestätigung wird vor dem Neuladen gesprochen |
| Bericht | Seite laden, Orca `t`, Pfeil runter | „table with 2 rows 10 columns“, Zeile: „Participant column header Elang Learner link. Attempt column header 1. Finished. Score column header 0.90. 1 / 1. Answered 100 percent. Correct column header 1 …“ | ok: Tabelle, Spaltenköpfe, Fortschritt mit Namen und Wert. Für die Zellen „Status“ und „Beantwortet“ nannte Orca den Spaltenkopf nicht — eingeordnet im Abschnitt „Zwei Spaltenköpfe im Bericht“ unten |
| Export | Tab „Export collapsed push button. opens menu“, Enter, Pfeil runter, Enter | „expanded“, „XLSX link“, „CSV link“, Download „…-attempts.csv Completed“ | Erstlauf: Name „Export “ (das Pfeilsymbol des Themes steckt als Icon-Font-Zeichen in `::after`). **Mangel → behoben:** `aria-label` am Knopf |

### Gefundene Mängel und ihre Regressionstests

| Befund (Orca-Ansage vorher) | Korrektur | Regressionstest |
|---|---|---|
| Zeitleistenkante „slider 2000“ | `js/src/components/Timeline.tsx` — `aria-valuetext={formatTime(value)}` | Jest `cue-list-timeline.test.tsx` („lays cues out …“), Playwright `a11y.spec.ts#names and values a screen reader reads out are the real ones` |
| Segmentname auf 20 Zeichen gekürzt | `Timeline.tsx` — sichtbarer Anfang `aria-hidden`, voller Text `sr-only` | dieselben |
| Fokusverlust nach „Abschließen“ | `amd/src/player.js` `finishAttempt()` — Fokus auf die Ergebniszeile (`tabindex="-1"`), wenn er auf einem gesperrten Element lag | Jest `player-controls.test.ts` („the focus on the finish button moves to the result …“, „a focus outside the player is left where it is“) |
| Prüfen-Knöpfe nach Abschluss aktiv | `finishAttempt()` sperrt `.mod_elang-gapsubmit` mit | Jest `player-controls.test.ts` („a complete attempt finishes without asking …“) |
| Einwilligung ohne Datenschutzhinweis am Knopf, „youtube“, Fokusverlust | `player.js` `buildProviderEmbed()` — `aria-describedby`, Anbietername aus `provider_<key>`, `frame.focus()` | Jest `player-media.test.ts` (consent) |
| Export-Knopf „Export “ | `templates/report_overview.mustache` — `aria-label` | Playwright `a11y.spec.ts#names and values a screen reader reads out are the real ones` |

axe hatte keinen dieser Befunde gemeldet. Keine neuen Sprachstrings (die
Anbieternamen `provider_youtube`/`provider_vimeo` gibt es in allen Paketen).

### Zwei Spaltenköpfe im Bericht (Status, Beantwortet) — Einordnung

**Beobachtung** (Schlusslauf `e259aa8`, `spoken.tsv` 10:51:03): Beim Lesen der
Berichtszeile mit Pfeil runter (Lesemodus) sagt Orca für acht Zellen
„<Spaltenkopf> column header <Inhalt>“, für „Status“ nur „Finished.“ und für
„Beantwortet“ nur „1 / 1.“ gefolgt von „Answered 100 percent.“.

**Markup des Plugins** (`templates/report_overview.mustache`): eine einzige
Kopfzeile, jede Spalte `th scope="col"`, keine verbundenen Zellen. Die beiden
betroffenen Zellen sind die einzigen, deren Inhalt nicht direkt im `td` steht:
„Status“ ist `<td><span class="badge …">Finished</span></td>`, „Beantwortet“ ist
`<td><div class="d-flex …"><span>1 / 1</span><div class="progress"><div
role="progressbar" aria-label="Answered" …></div></div></div></td>`.

**Was der Barrierefreiheitsbaum zeigt** (gefiltertes Orca-Debug-Log desselben
Laufs, `orca-debug.filtered.log.gz`): Die acht angesagten Zellen erscheinen als
`[table cell: '…']` mit dem Text direkt in der Zelle. Für die zwei anderen
liefert Firefox ein eigenes Objekt `[section]` mit dem Text („Finished“,
„1 / 1“) — das Bootstrap-Badge (`display: inline-block`) und der
Flex-Container werden zu eigenen generischen Objekten unterhalb der Zelle.
Orcas Zeilendarstellung im Lesemodus spricht dann dieses innere Objekt und
nennt den Kopf der umgebenden Zelle nicht.

**Einordnung.** Die Spaltenzuordnung ist programmatisch vorhanden (`th
scope="col"`, die `[section]` liegt in der richtigen Zelle); WCAG 2.2 SC 1.3.1
verlangt, dass die Beziehung bestimmbar ist, nicht, wie ein Screenreader sie
beim zeilenweisen Lesen ausgibt. Es ist daher **kein Verstoß gegen 1.3.1** und
kein Fehler in Moodles Tabellen-Code (die Tabelle ist plugin-eigenes Markup),
sondern das Zusammenspiel von **zulässigem Plugin-Markup** (generische
Wrapper-Elemente in der Zelle), **Firefox** (macht sie zu eigenen Objekten)
und **Orca 46** (Ausgabe im Lesemodus). In der Tabellennavigation von Orca
(Zelle zu Zelle) wurde nicht geprüft; ob NVDA/JAWS/VoiceOver den Kopf nennen,
ist offen. Beim „Beantwortet“-Wert trägt der Fortschrittsbalken selbst den
Namen „Answered“, der Kontext ist also hörbar; bei „Status“ fehlt er.

**Mögliche kleine Plugin-Änderung (nicht umgesetzt, Entscheidung offen):** den
Wrapper-Elementen ihre eigene Objektrolle nehmen, damit der Text Teil der
Zelle wird — `role="none"` am Badge-`span` und am Flex-`div` (der
`progressbar` bleibt erhalten), oder den Statustext ohne inneres
inline-block-Element ausgeben. Wirkung erst nach einem erneuten Lauf belegbar;
ohne Nachweis wird keine Verbesserung behauptet. Die Grenze bleibt
dokumentiert: Orca 46 nennt im Lesemodus den Kopf der Spalten „Status“ und
„Beantwortet“ nicht; andere Screenreader und die Zellnavigation sind nicht
geprüft. Prüfpunkt 14 der Vorlage unten, falls später jemand prüft. Kein neuer Sprachstring nötig.

### Menschliche Abnahme (#53 DoD1) — vom Owner abbestellt

**Owner-Entscheidung vom 22.12.2026** ([#53](https://github.com/ralferlebach/moodle-mod_elang/issues/53),
abgeschlossen): Die automatisierte technische Abnahme genügt; die einmalige
menschliche Tastatur- und Screenreader-Abnahme wird für 2.1.0 nicht
durchgeführt. Das ändert nichts daran, was geprüft ist:

- **automatisiert geprüft:** axe in Playwright, Tastaturpfade des Kernablaufs
  (oben), der automatisierte Orca-Lauf vom 10.12.2026 (Orca 46.1 + Firefox 153,
  Linux) mit den dort behobenen Befunden;
- **nicht geprüft:** NVDA, JAWS, VoiceOver, iOS/Safari, WebKit, die
  Zellnavigation in Tabellen; kein Mensch hat die Ansagen gehört;
- **bekannte Grenze:** Spalten „Status“ und „Beantwortet“ im Bericht (siehe
  „Zwei Spaltenköpfe im Bericht“);
- **keine WCAG-Konformitätsaussage**, keine Zertifizierung.

Die folgende Vorlage bleibt für eine spätere, freiwillige menschliche Prüfung
erhalten (Seed `tests/playwright/seed.php`, Konten daraus; keine neue
Browser-/Betriebssystem-Matrix, kein Live-System).

| Feld | Eintrag |
|---|---|
| Prüfende Person (Name/Rolle) | |
| Datum | |
| Commit / Pluginversion | |
| Umgebung (Betriebssystem, Browser + Version, Screenreader + Version) | |

| # | Kernaufgabe | Wer | Erledigt mit Tastatur + Screenreader? (ja / nein / mit Mühe) | Bemerkung (tatsächliche Ansage, Problem) |
|---|---|---|---|---|
| 1 | Übung öffnen, Medium starten, Lücke finden und ausfüllen | Lernende | | |
| 2 | Antwort prüfen, Bewertung hören, Hinweis anfordern | Lernende | | |
| 3 | Versuch abschließen (auch mit leeren Lücken: Dialog) | Lernende | | |
| 4 | Anbietermedium: Einwilligung verstehen und erteilen | Lernende | | |
| 5 | Studio: Untertitel wählen, Zeit an der Zeitleiste ändern, Text ändern | Lehrende | | |
| 6 | Untertitel importieren (Dialog öffnen, schließen) | Lehrende | | |
| 7 | Veröffentlichen, Bestätigung hören | Lehrende | | |
| 8 | Bericht lesen (Spaltenzuordnung inkl. Status/Beantwortet), exportieren | Lehrende | | |

Für die Spalten „Status“ und „Beantwortet“ (Kernaufgabe 8) festhalten: Kopf
angesagt oder nicht, im Lesemodus und in der Zellnavigation (NVDA:
Strg+Alt+Pfeil; Orca: Alt+Umschalt+Pfeil), mit der tatsächlichen Ansage. Die
ARIA-Änderung aus „Zwei Spaltenköpfe im Bericht“ (`role="none"` an den
Wrappern) ist **nicht umgesetzt**; ohne einen Lauf, der ihre Wirkung belegt,
wird sie nicht umgesetzt, weil sie die Ansage des Fortschrittsbalkens
verschlechtern könnte. Ein Befund wird nach „Wie ein Befund behandelt wird“
behandelt; ein Befund im Moodle-Core oder im Screenreader wird als Grenze
eingetragen.

### Prüfprotokoll-Vorlage für weitere menschliche Läufe (NVDA, VoiceOver, WebKit)

Ausführlich, für die nicht geprüften Zeilen der Tabelle „Manuell zu prüfen“
(optional, keine Freigabevoraussetzung). Testsite wie oben
(Seed, Konten aus `seed.php`); je Zeile Ergebnis **ok / Mangel** mit der
tatsächlichen Ansage eintragen. Erwartet ist sinngemäß (Wortlaut je
Screenreader verschieden):

| # | Schritt | Erwartete Ansage | Ergebnis / tatsächliche Ansage |
|---|---|---|---|
| 1 | Aktivität öffnen | Seitentitel, „Exercise ready.“ | |
| 2 | Tab bis Lücke | „Gap 1, Eingabe/Bearbeiten“ (Rolle Textfeld), im Bereich „Transcript“ | |
| 3 | Falsch tippen, Enter | „Incorrect“ (ohne Suchen, einmal) | |
| 4 | Tab „Show a hint“, Enter | Fokus in der Lücke, „Hint used: animal“ | |
| 5 | Richtig tippen, Enter | „Correct, Hint used“, Punktestand | |
| 6 | Tab „Finish attempt“, Enter | „Attempt finished. Score: …“, Fokus auf dieser Zeile | |
| 7 | Mit leeren Lücken abschließen | Dialog „Finish attempt“; ist die Frage „Empty gaps remaining …“ hörbar, ohne zu suchen? Escape → zurück auf „Finish attempt“ | |
| 8 | Anbietervideo: Tab auf „Load the video from YouTube“ | Name und Beschreibung mit dem Datenschutzhinweis | |
| 9 | Enter | Fokus im Videorahmen „YouTube“ | |
| 10 | Studio: Zeitleistenkante | „Start time, Schieberegler, 00:00.000“; Pfeil rechts → neue Zeit | |
| 11 | Segment der Zeitleiste | ganzer Untertiteltext | |
| 12 | „Import subtitles“, Escape | Dialogname; nach Escape: „Import subtitles, Schalter“ | |
| 13 | „Publish“ | „Version published.“ | |
| 14 | Bericht: Tabelle | Spaltenköpfe je Zelle, „Answered 100 %“ | |
| 15 | Export | „Export, Menüschalter, reduziert“; Menü per Pfeiltasten | |
| 16 | RTL (Oberfläche Arabisch) | Schritte 1–6, Lesereihenfolge rechts nach links | |
| 17 | Französischer Untertitel auf deutscher Seite | französische Aussprache (Sprache von Teilen) | |

Datum, Prüfende, Screenreader- und Browserversion sowie Commit sind je Lauf
anzugeben. WebKit/Safari erst dann als geprüft ausweisen, wenn diese Tabelle
dafür ausgefüllt ist.

## Zuordnung #53 AK1–AK3: Kriterium → Code → Test

| Kriterium | Code | Test / Beleg |
|---|---|---|
| AK1 Tastatur, Fokus | `amd/src/player.js` (Lücken, Hinweis, Abschluss mit Fokusführung), `js/src/components/ImportModal.tsx` (Fokusfalle, Escape, Rückgabe), `Timeline.tsx` (Kanten als `role="slider"`) | `journey.spec.ts`, `player.spec.ts`, Jest `mount.test.tsx`, `import-modal.test.tsx`, `player-controls.test.ts`; Orca-Lauf oben |
| AK1 sichtbare Labels, Status, Screenreader-Feedback | Live-Regionen `templates/player.mustache` (`status`, `score`), Lückenstatus `player.js` `buildGap()`, Editor-Status `EditorApp.tsx` | `journey.spec.ts`, `a11y.spec.ts`; Orca-Lauf (Ansagen wörtlich) |
| AK1 Dialoge | `ImportModal.tsx` (`role="dialog"`, `aria-modal`, Name), Moodle-Bestätigungsdialog beim Abschluss | `journey.spec.ts`, `a11y.spec.ts` (Dialog offen und mit Fehler); Orca-Lauf: Core-Einschränkung oben |
| AK1 Player, Timeline | `player.js`, `playback.js`, `Timeline.tsx` | `player.spec.ts`, `studio.spec.ts`, `a11y.spec.ts#names and values …` |
| AK1 begründete Einschränkungen | dieses Dokument, Abschnitte oben und „Bekannte Grenzen“ | — |
| AK2 RTL/Bidi, CJK, Sorbisch, Platzhalter, Zoom, Seitenverhältnisse, Browser | `player.js` (`dir="auto"`, `lang`), `styles.css` (logische Eigenschaften), `lang/*/elang.php` | DoD2 abgenommen (Playwright-Volllog `64dee97`): `scripts.spec.ts`, `responsive.spec.ts`, `canvas-ratio.spec.ts`, `i18n.spec.ts`; Browser: Chromium und Firefox, WebKit nicht |
| AK3 keine externen Requests im Consent-Zustand | `player.js` `buildProviderEmbed()` (Rahmen erst nach Zustimmung, `referrerpolicy`) | `consent.spec.ts` („nothing is requested from the provider before consent …“, „a direct media URL is loaded only from the address the author stored“, Prüffunktion mit Positiv-/Negativfällen), Jest `player-media.test.ts` (consent) |
| AK3 keine sicherheitsrelevanten Infos in Client-Fehlern | `player.js` `errorText()`, `EditorApp.tsx` (nur Moodle-Exceptions mit `errorcode`+`message`), Ladefehler aus `data-loaderror` | Jest `player-gaps.test.ts` („what a learner reads when a request fails“, u. a. `Internal: SELECT * FROM mdl_elang` wird ersetzt), `editor-app.test.tsx` („replaces … with the generic load error“), `i18n.spec.ts` |
| AK3 lokale Medienfixtures | `tests/fixtures/media/ratio-*.mp4`, Seed mit Site-URLs | `canvas-ratio.spec.ts`, `journey.spec.ts`, `media-revision.spec.ts`; Anbieterhosts im Test beantwortet, im Orca-Lauf per totem Proxy gesperrt |

## Bekannte Grenzen, begründet

**Moodle-Core.** Der Bestätigungsdialog beim Abschluss mit offenen Lücken
(Moodles Modal) setzt den Fokus auf einen namenlosen Container und verknüpft
den Fragetext nicht per `aria-describedby`; Erfolgsmeldungen nach einem
Redirect werden beim Laden nicht automatisch angesagt; der Kursindex-Drawer
ist aus dem axe-Scope ausgenommen. Alle drei gehören Moodle, nicht dem Plugin.

**Orca 46 / Firefox.** Fokusrückgabe nach dem Schließen eines Dialogs wird
nicht angesagt, obwohl sie laut AT-SPI korrekt ist (Import-Dialog, siehe oben);
Firefox blendet beim Abspielen seine nativen Videobedienelemente aus;
Spaltenköpfe werden für Zellen mit generischen Wrapper-Objekten im Lesemodus
nicht genannt (Abschnitt „Zwei Spaltenköpfe im Bericht“); Chromium ohne
Desktop-Shell meldet Orca keine Live-Regionen (deshalb Firefox).

**Browser.** Automatisiert: Chromium und Firefox; Screenreader-Lauf: Firefox
mit Orca. WebKit läuft in der lokalen Testumgebung nicht (kein Browser-Build im
Image) und ist deshalb ein manueller Prüfpunkt oben, kein stillschweigend
ausgelassener.

**iOS-Vollbild.** Safari auf iOS spielt Video in einem Systemplayer ab, der
keinen HTML-Inhalt aufnehmen kann. Untertitel-Einblendungen mit Lücken sind dort
im Vollbild nicht darstellbar; das Medium läuft ohne sie, und beim Verlassen ist
alles wieder da. Auf anderen Plattformen hebt der Player die
Vollbildanforderung auf die Bühne, die Bild und Einblendung gemeinsam enthält.

**Anbietereinbettungen.** Ein YouTube- oder Vimeo-Rahmen ist fremdes HTML in
einem Iframe. Seine Barrierefreiheit liegt nicht in unserer Hand, und axe kann
über eine Iframe-Grenze hinweg nichts prüfen. Wer darauf angewiesen ist, sollte
Datei oder direkte URL verwenden — siehe `docs/dev/provider-embeds.md`.

**Core-Strings in Testsprachen.** Die Testsite schreibt für ar/fa/ja/zh_cn/de nur
die `langconfig`; Moodles eigene Strings bleiben dort Englisch. Geprüft wird das
Plugin, nicht Moodles Sprachpakete.

## Wie ein Befund behandelt wird

Ein „serious“- oder „critical“-Befund von axe lässt den Playwright-Lauf
scheitern und ist zu beheben. Befunde geringeren Schweregrads werden nicht
automatisch durchgesetzt: sie enthalten genug Fälle, die im Moodle-Theme statt
im Plugin liegen, dass eine Durchsetzung hier zu Ausnahmen führen würde statt zu
Korrekturen — und eine Prüfung mit Ausnahmeliste prüft bald nichts mehr.
