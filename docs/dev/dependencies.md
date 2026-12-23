# Abhängigkeiten: Stand, Prüfung, Entscheidungen

Nachweis zu RR-11, #51 AK3/AK4 und #55 AK-BL2-2 (OSPS-DO-06.01, DO-07.01).

## Wie Abhängigkeiten ausgewählt, bezogen und verfolgt werden

| Frage | Regel |
|---|---|
| Was ist eine Abhängigkeit? | Ausgeliefert: nur React, ReactDOM, Scheduler (ins Editor-Bundle kompiliert, `thirdpartylibs.xml`). Build/Test: npm-`devDependencies` (`package.json`), Playwright-Suite (`tests/playwright/package.json`), SBOM-Werkzeug (`.github/sbom/package.json`), Analyse- und Mutationswerkzeuge (`tools/sast/composer.lock`, `tools/sast/requirements-semgrep.txt` mit Semgrep und 66 Python-Paketen, `tools/mutation/composer.lock` mit Infection 0.29.14, `tools/mutation/stryker/package-lock.json` mit Stryker 8.7.1; alle `export-ignore`, nie im ZIP), Moodle und `moodle-plugin-ci` in der CI, GitHub Actions. Ausgeliefertes PHP: **keine** Drittbibliothek. |
| Auswahl | Neue Abhängigkeit nur mit Begründung im PR (`CONTRIBUTING.md` Punkt 7): gepflegt, FLOSS-Lizenz kompatibel zu GPL-3.0-or-later, kein Ersatz durch Moodle-Kern-API möglich. Laufzeit-Abhängigkeiten zusätzlich in `thirdpartylibs.xml` und `js/vendor/react/readme_moodle.txt`. |
| Bezug | ausschließlich über Standardwerkzeuge und Lockfiles: `npm ci` (prüft Integritäts-Hashes aus `package-lock.json`, scheitert bei Abweichung von `package.json`); Actions per Commit-SHA; heruntergeladene CI-Werkzeuge mit fester Version und SHA-256 (`docs/dev/ci-security-policy.md` §1). |
| Verfolgung | Dependabot schlägt Updates als PR vor (`.github/dependabot.yml`, kein Auto-Merge); SCA bei jedem Push/PR und wöchentlich (`supply-chain.yml`, Job *Dependency audit (SCA)*). Umfang beider: `.github/sca-lockfiles.tsv`, maschinell abgeglichen; SBOM je Release (`.github/scripts/sbom.sh`). |
| Befunde | Fix per Update, oder begründete, **ablaufende** Ausnahme in `.github/osv-scanner.toml` (Grund, Erreichbarkeit, `ignoreUntil`). Ausgeliefertes wird nie ausgenommen. |

## Build der Software und ihrer Abhängigkeiten

```bash
npm ci                    # exakt die gelockten Pakete (Integrität geprüft)
npm run build             # js/vendor/react/editor.bundle.js (Produktion, ohne Source Map)
bash .github/scripts/check-reproducible-build.sh .   # zweimal bauen, mit eingecheckter Datei vergleichen
git archive --format=zip --prefix=elang/ -o moodle-mod_elang.zip HEAD   # Release-ZIP (deterministisch)
```

AMD-Module (`amd/build/`) baut Moodles eigenes Grunt im Moodle-Baum
(`tools/check_amd_builds.sh`, `docs/dev/moodle-test-environment-setup.md`
Abschnitt 9). Was eingecheckt und warum: `docs/dev/generated-assets.md`.

## Umfang der SCA seit 23.12.2026 (2026122300, #51 AK3)

Bis 2026122201 nannte der CI-Aufruf sechs Lockfiles; die Python-Abhängigkeiten
von Semgrep (`tools/sast/requirements-semgrep.txt`) fehlten und wurden nur bei
lokalen Gesamtläufen gescannt. Der grüne CI-Job belegte sie also nicht. Jetzt
liest der Job seine Dateien aus `.github/sca-lockfiles.tsv` und vergleicht die
Paketzahl jeder Datei mit dem, was der Scanner gelesen hat:

| Datei | Pakete |
|---|---:|
| `package-lock.json` | 386 |
| `tests/playwright/package-lock.json` | 9 |
| `.github/sbom/package-lock.json` | 33 |
| `tools/mutation/stryker/package-lock.json` | 177 |
| `tools/mutation/composer.lock` | 31 |
| `tools/sast/composer.lock` | 3 |
| `tools/sast/requirements-semgrep.txt` | 67 |
| **Summe** | **706** |

Eine neue Lock- oder Requirements-Datei braucht eine Zeile dort und einen
Eintrag in `.github/dependabot.yml`; sonst ist der Job rot
(`.github/scripts/test-sca-lockfiles.sh`, 16 Fälle).

## SCA-Stand 09.12.2026 (2026120804)

| Ort | osv-scanner 2.7.1 | npm audit |
|---|---|---|
| `package-lock.json` (Editor) | vor dem Update 12 Befunde in 6 Dev-Paketen (u. a. handlebars kritisch, cross-spawn hoch, über Jest/ts-jest); nach `npm audit fix --package-lock-only` (nur Lockfile, keine Bereichsänderung in `package.json`): **0** außer der Ausnahme unten | Laufzeit (`--omit=dev`): **0**; voll: 19 moderate, alle dieselbe Kette (glob ≤ 14.0.5 über Jest 29) |
| `tests/playwright/package-lock.json` | 0 | 0 |
| `.github/sbom/package-lock.json` | 0 | 0 |

Aktualisierte Pakete: brace-expansion 1.1.18 → 1.1.22, cross-spawn 7.0.6 →
7.1.2, handlebars 4.7.9 → 4.7.10, js-yaml 3.15.1 → 3.15.3, ts-jest 29.4.12 →
29.4.15, ws 8.21.3 → 8.23.1. Danach: `npm ci`, zweimal gebaut, Bundle
byte-identisch zur eingecheckten Datei (`afec773c…`), `tsc --noEmit` grün, Jest
101/101 (Nachweis `sca.log`, `reproducible_build.log`).

**Ausnahme GHSA-c6wh-w8c3-cv3g (glob) entfernt (2026122200):** Das Advisory
betrifft nach seiner Korrektur nur noch glob 14.0.0 bis vor 14.0.6; das
Lockfile enthält glob 7.2.3, die Ausnahme war ungenutzt (osv-scanner:
„unused ignores“) und ist gestrichen.

**parse5 7.3.0 → 8.1.1 (GHSA-wp8c-jm64-5g84, hoch, 2026122200):**
Denial of Service durch zwei aufeinanderfolgende Low-Surrogates; betroffen
7.0.0 bis vor 8.1.1, kein 7.x-Fix. parse5 kommt nur als Entwicklungs-
abhängigkeit über `jest-environment-jsdom` → `jsdom` 20 und `@types/jsdom`,
wird nie ausgeliefert. Behoben statt ausgenommen: `overrides` in
`package.json` setzt parse5 8.1.1 (ESM; jsdom lädt es über `require()` von
Node 22). Danach: Lockfile-Änderung nur parse5 und dessen Abhängigkeit
entities 6.0.1 → 9.0.0, Jest 443/443 grün, Editor-Bundle unverändert
(parse5 ist nicht Teil davon), osv-scanner ohne Befund.

## Ergebnis (Stand `2.0.0-beta.30`, historisch)

Geprüft jeweils nach `npm ci` aus dem eingecheckten Lockfile — nicht
`npm install`, damit gemessen wird, was ausgeliefert wird, und nicht, was heute
zufällig aktuell ist.

| Ort | Befund |
|---|---|
| `package.json` (Editor) | `npm audit`: **0 vulnerabilities** |
| dieselbe, nur Laufzeit (`--omit=dev`) | **0 vulnerabilities** |
| `tests/playwright/package.json` | **0 vulnerabilities** |

Zwei Befunde zu `esbuild` sind nacheinander geschlossen worden:

- `^0.23` fiel unter GHSA-67mh-4wv8-2f99 (Dev-Server nimmt Anfragen beliebiger
  Seiten entgegen). Angehoben auf `^0.25` in `2.0.0-beta.7`.
- `< 0.28.1` fällt unter GHSA-gv7w-rqvm-qjhr (fehlende Integritätsprüfung der
  heruntergeladenen Binärdatei). Angehoben auf `^0.28` in `2.0.0-beta.30`,
  installiert ist 0.28.2.

Beide betrafen ausschließlich das Bauwerkzeug, nie die ausgelieferte Laufzeit.
Bemerkenswert: **`npm audit` meldete den zweiten nicht** — weder vor noch nach
dem Anheben. Ein Audit ist eine Abfrage gegen eine Datenbank zu einem Zeitpunkt,
kein Beweis der Abwesenheit. Deshalb steht hier, was geprüft **und** was von wem
gemeldet wurde, statt nur „0 vulnerabilities".

Nach dem Anheben baut `js/vendor/react/editor.bundle.js` weiterhin
reproduzierbar: zwei aufeinanderfolgende Läufe liefern denselben Hash
(`868e209c…`), und es entsteht keine Sourcemap.

## Mutationswerkzeuge (2026121700, #49 AK4)

`tools/mutation/` pinnt die Werkzeuge der regelmäßigen Mutation in CI
(`docs/dev/quality-gate.md` §3): Infection 0.29.14 mit 31 Composer-Paketen,
Stryker 8.7.1 mit Jest-Runner und 177 npm-Paketen. Beide Lockfiles prüft der
SCA-Job (osv-scanner, blockierend). Infection: 0 Befunde. Stryker-Baum: 7
Advisories in transitiven Werkzeugpaketen (@babel/core GHSA-4x5r-pxfx-6jf8,
ajv GHSA-2g4f-4pwh-qvx6, minimatch GHSA-c859-jr93-m5j4 und
GHSA-g3hv-75wg-m249, semver GHSA-rfgr-cjwv-66j6, tmp GHSA-52f5-9888-hmc6 und
GHSA-ph9p-34f9-6g65). Bewertung: Der Baum läuft nur im Mutationsjob ohne
Secret mit Lesetoken auf eigenem Code und eigener Konfiguration; die in den
Advisories vorausgesetzte angreiferkontrollierte Eingabe (Pfade, Globs,
Versionsbereiche, Quellkommentare, Temp-Präfixe) gibt es dort nicht; nichts
davon wird ausgeliefert. Befristete Ausnahmen bis 2027-03-31 in
`.github/osv-scanner.toml`; dann neu bewerten, bevorzugt mit einem
Stryker-Update (das die Äquivalenzliste neu prüfen lässt).

**SAST-Werkzeuge (Semgrep, seit 2026121701).** `tools/sast/requirements-semgrep.txt`
pinnt Semgrep 1.188.0 mit allen Abhängigkeiten per Hash. Der SCA-Lauf vom
17.12.2026 meldet sechs neue Advisories in zwei dieser Pakete: mcp 1.29.0
(GHSA-5h93-6whr-6q8j, GHSA-84m7-p3x7-pcfv, GHSA-qx49-fqc8-xw99,
GHSA-rwrf-2pqf-9j8j, GHSA-w4fh-qvv9-3v23; behoben in 1.30.0) und wcmatch 8.5.2
(GHSA-53pm-wgxf-c6qf; behoben in 11.2). Semgrep selbst verlangt `mcp==1.29.0`
und `wcmatch~=8.3`, auch in der neuesten Version 1.189.0 (Metadaten der Wheels
geprüft); eine behobene Version ist mit Semgrep nicht installierbar. Bewertung:
CI ruft nur `semgrep scan --metrics=off` mit eigenen Regeln über eigene Dateien
auf, in einem Job ohne Secret mit Lesetoken; der MCP-Server wird nie gestartet,
die Globs stammen aus der eigenen Konfiguration; nichts davon wird
ausgeliefert. Befristete Ausnahmen bis 2027-03-31; neu bewerten, sobald eine
Semgrep-Version den Pin anhebt. Laufzeit von mod_elang: nicht betroffen.

Am 22.12.2026 kam für wcmatch 8.5.2 GHSA-5fhc-4v76-7q52 hinzu (mittlere
Schwere; Restfall von GHSA-53pm für Muster mit mehreren `**`, behoben in
13.0.0). Auch Semgrep 1.190.0 verlangt `wcmatch~=8.3`; dieselbe Bewertung und
Frist. Keine eigene Glob-Angabe der Semgrep-Konfiguration hat mehrere `**`;
im ungünstigsten Fall hält ein Pfad in einem Pull Request nur dessen eigenen
Job bis zum Timeout auf.

## Was tatsächlich ausgeliefert wird

Nur **React und ReactDOM**, und auch die nicht als Dateien: sie sind in
`js/vendor/react/editor.bundle.js` einkompiliert. Alles andere — esbuild,
TypeScript, Jest, ts-jest, jsdom, Playwright, die Typdefinitionen — ist
`devDependencies` und existiert in einer Installation überhaupt nicht.

`thirdpartylibs.xml` deklariert React 18.3.1, ReactDOM 18.3.1 und Scheduler;
`node_modules/react/package.json` meldet 18.3.1. Synchron.

## React bleibt auf 18

Eine bewusste Entscheidung, kein Versäumnis.

Moodle bringt ab **5.2** eine eigene React-Laufzeit mit. Das Plugin liefert
sein Bundle aus, weil es ab **4.5** unterstützt wird, wo es keine gibt. Auf 19
zu wechseln hieße, ein zweites React neben das des Kerns zu stellen, sobald
5.2 die Mindestversion wird — zwei Laufzeiten in einer Seite, mit den bekannten
Folgen für Hooks und Kontext.

Der Ausstieg ist an eine Bedingung geknüpft, nicht an ein Datum: sobald die
Mindestversion dieses Plugins auf 5.2 steht (nach dem Support-Ende von 5.1,
voraussichtlich Oktober 2026), entfällt das eigene Bundle **ganz**, und die
Frage nach React 19 stellt sich nicht mehr — dann gilt, was der Kern mitbringt.
Bis dahin folgt 18.3.x den Patchständen.

Notiert in `docs/dev/roadmap.md` unter „React über Moodle Core beziehen"; die
Ladestelle ist in `edit.php` kommentiert.

## esbuild und Jest

- **esbuild ^0.28** — aktueller Hauptstand, Bundle baut reproduzierbar
  (byte-identisch über wiederholte Läufe, geprüft in jedem Inkrement).
- **Jest 29** — Jest 30 verlangt Node ≥ 18 und ändert das Standardverhalten von
  `testEnvironment`. Kein Nutzen für diese Suite, den Jest 29 nicht schon
  liefert; ein Wechsel würde 71 Tests anfassen, um dasselbe Ergebnis zu
  erhalten. Bleibt bei 29, bis ein konkreter Grund auftritt.
- **TypeScript ^5.9** — folgt den Minor-Ständen; `tsc --noEmit` ist ein
  blockierendes CI-Gate, ein Bruch fiele sofort auf.

## Wie der Nachweis wiederholt wird

```bash
cd mod/elang           && npm ci && npm audit && npm audit --omit=dev
cd tests/playwright    && npm ci && npm audit
python3 .github/scripts/sca-lockfiles.py scan --osv osv-scanner   # jede gelistete Datei
```

In der CI: `supply-chain.yml`, mit Fixtures, die belegen, dass der Scanner bei
einem verwundbaren Lockfile und bei einer abgelaufenen Ausnahme scheitert
(`.github/scripts/test-sca.sh`), und dass eine ausgelassene oder nicht gelesene
Datei auffällt (`.github/scripts/test-sca-lockfiles.sh`).

`npm ci` schlägt fehl, wenn `package.json` und `package-lock.json`
auseinanderlaufen — das ist der eigentliche Wert des Kommandos hier, nicht die
Installationsgeschwindigkeit.
