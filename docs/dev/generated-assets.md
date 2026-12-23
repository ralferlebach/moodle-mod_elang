# Generierte und nicht direkt reviewbare Dateien im Repository

Nachweis zu #55 AK-BL2 (OSPS-QA-05.01/05.02: „keine generierten ausführbaren
bzw. nicht reviewbaren Binärartefakte in der Versionsverwaltung") und #51 AK2.
Grundsatz: **keine ungeprüfte Löschung von Runtime-Assets.** Was eingecheckt
ist, weil Moodle es so verlangt, bleibt eingecheckt – aber jede Datei ist aus
geprüften Quellen reproduzierbar, und die CI beweist das bei jedem Push.

## Inventar

| Datei(en) | Art | Quelle | Warum eingecheckt | Reproduzierbarkeit, Prüfung |
|---|---|---|---|---|
| `amd/build/editor.min.js`, `playback.min.js`, `player.min.js` | generiertes, minifiziertes JavaScript (ausführbar im Browser) | `amd/src/*.js` | **Moodle-Konvention (normativ):** Moodle lädt AMD-Module ausschließlich aus `amd/build/`; das Plugin-Verzeichnis und `moodle-plugin-ci` erwarten die Build-Dateien im Repository, und ein Plugin wird ohne sie auf einer Site nicht funktionsfähig, weil Sites kein Node/Grunt ausführen. | `moodle-plugin-ci grunt` in jeder CI-Zelle (`moodle-release.yml` Job `ci`, `moodle-ci.yml` Job `lint-js`) baut mit Moodles eigenem Grunt neu und scheitert bei jeder Abweichung („File is stale and needs to be rebuilt"); lokal `tools/check_amd_builds.sh` (Nachweis `amd_build_reproducible.log`). |
| `amd/build/*.min.js.map` | Source Maps (Text/JSON, enthalten die Originalquellen) | dieselben | von Moodles Grunt erzeugt und von `moodle-plugin-ci grunt` mitgeprüft; Moodle-Kern liefert sie ebenso aus | wie oben (eine reine Kommentaränderung ändert nur die Map – deshalb wird sie mitgeprüft) |
| `js/vendor/react/editor.bundle.js` | generiertes, minifiziertes JavaScript-Bundle: eigener Editor (`js/src`, TypeScript/React) plus React 18.3.1, ReactDOM 18.3.1, Scheduler 0.23.2 | `js/src/**`, `package-lock.json`, `build.mjs` | Moodle-Versionen vor 5.2 haben keine React-Laufzeit; Moodles Grunt kann React nicht bauen und würde ein Bundle unter `amd/build/` als „stale" verwerfen (`build.mjs`, Kopfkommentar). In `thirdpartylibs.xml` deklariert, Herkunft in `js/vendor/react/readme_moodle.txt`. | `npm ci` aus dem Lockfile (Integritäts-Hashes), zweimal bauen, beide Builds und die eingecheckte Datei byte-identisch, keine Source Map: `.github/scripts/check-reproducible-build.sh` in `supply-chain.yml` (Job *Reproducible build and SBOM*) und vor jedem Release in `release-artefact.yml`; zusätzlich in jeder CI-Zelle („Bundle"). SBOM der enthaltenen npm-Pakete: `sbom.sh`. |
| `tests/fixtures/media/*.mp4` (4 Dateien, je ca. 13–17 KB) | Binärdateien, nicht ausführbar | einmalig erzeugte Testclips in vier Seitenverhältnissen | Layout-Tests brauchen echte Videodimensionen | `export-ignore`: nicht im Release-ZIP; keine ausführbaren Inhalte |
| `pix/logo.png`, `pix/monologo.png` | Rastergrafik, nicht ausführbar | Vektorquelle `pix/*.svg` liegt daneben | Moodle-Icon-Konvention (PNG-Fallback) | Inhalt reviewbar über die SVG-Quelle |

Keine ausführbaren Binärdateien (`.exe`, `.so`, `.jar`, `.class`, `.pyc`,
`.phar`, `.wasm` …) im Repository – geprüft über `git ls-files` (Nachweis
`generated_assets.log`).

## Einordnung

- OSPS-QA-05.01 verlangt, dass generierte ausführbare Artefakte nicht in der
  Versionsverwaltung liegen. Für `amd/build/` ist das mit Moodle nicht
  vereinbar; die Abweichung ist **normativ begründet** (Moodle-Plugin-Konvention)
  und durch den Reproduzierbarkeitsnachweis bei jedem Push kompensiert: ein
  Reviewer prüft die Quelle, die CI beweist, dass die eingecheckte Datei genau
  daraus entsteht.
- Für `js/vendor/react/editor.bundle.js` gilt dasselbe, solange das Plugin
  Moodle < 5.2 unterstützt. Ausstieg ist an eine Bedingung geknüpft (Mindest-
  version 5.2, dann React aus dem Kern; `docs/dev/dependencies.md`) – dann
  entfällt das Bundle ganz.
- Änderungen an generierten Dateien werden nur zusammen mit der Quelländerung
  committet (`CONTRIBUTING.md`, Punkt 4); ein Commit, der nur das Bundle ändert,
  scheitert an der Reproduzierbarkeitsprüfung.
