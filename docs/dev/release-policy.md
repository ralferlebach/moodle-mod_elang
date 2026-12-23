# Was ein Release enthält

**`.gitattributes` ist die maßgebliche Quelle dafür.** Dieses Dokument erklärt
sie; wo beide auseinandergehen, gilt die Datei.

Ein Release ist das **installierbare Plugin**, nicht das Repository: was eine
Site braucht, um mod_elang zu betreiben, und nichts, was nur in einem Checkout
Sinn ergibt.

## Was nicht mitgeliefert wird

| Ausgeschlossen | Grund |
|---|---|
| `docs/` | Entwicklungsdokumentation; gehört ins Repository, nicht auf jede Site |
| `tools/` | Werkzeuge für Entwicklung und CI |
| `makefile` | dasselbe |
| `.github/` | Pipelines |
| `lang/` außer `lang/en/` | Übersetzungen sind Sache von AMOS, sobald das Plugin im Verzeichnis ist — eine Kopie im Archiv liefe unbemerkt auseinander |
| `.gitattributes`, `.gitignore`, `.phpcsignore`, `.phpmd-baseline.xml`, `.gitleaks.toml`, `.gitleaksignore` | bedeutungslos außerhalb eines Checkouts |
| `CONTRIBUTING.md`, `GOVERNANCE.md` | richten sich an Beitragende, nicht an eine Site |

`tests/` bleibt drin: `moodle-plugin-ci` erwartet die Tests im Plugin, die
Prüfung durch das Plugin-Verzeichnis führt sie aus, und eine Administration kann
`vendor/bin/phpunit -c mod/elang` aufrufen, um zu sehen, ob das Plugin auf ihrer
Moodle-Version läuft.

## Was daraus folgt

Die Dokumentation darf **keine** Pfade versprechen, die im ausgelieferten
Zustand fehlen. Konkret:

- `make`-Kommandos sind Entwicklungskommandos und stehen nur in `docs/`, das
  ohnehin nicht ausgeliefert wird — sie richten sich an Leute mit einem
  Checkout.
- `tools/cleanup_stale.sh` liegt **nicht** auf der Zielsite. Wer eine
  Installation von einem älteren Stand aufräumen muss, holt es aus dem
  Repository; es entfernt genau die Pfade aus `db/removed_files.txt`. `db/removed_files.txt` liegt bei, damit die Liste der zu
  entfernenden Pfade auf der Site verfügbar ist, auch wenn das Werkzeug selbst
  es nicht ist.
- README, `SECURITY.md` (Meldeweg, unterstützte Versionen, Prüfung der
  Signatur) und die Strings sind die einzige Dokumentation, die mitgeht. Was
  dort steht, muss ohne `docs/` verständlich sein.

## Ein Format, nicht zwei

Erzeugt wird das Archiv mit `git archive --format=zip`, nicht mit einer eigenen
Ausschlussliste. Damit enthält unser ZIP genau dasselbe wie das Archiv, das
GitHub für einen Tag erzeugt — zwei Archive mit unterschiedlichem Inhalt wären
die Sorte Unterschied, die bei jedem Fehlerbericht zuerst geklärt werden müsste.
`git archive` schreibt die Einträge in Baumreihenfolge mit dem Zeitstempel des
Commits: derselbe Commit ergibt auf jeder Maschine, an jedem Tag dasselbe ZIP,
Byte für Byte (#51 AK2; der Release-Workflow baut es zweimal und vergleicht).

## Was ein Release zusätzlich trägt (#51)

| Asset | Zweck |
|---|---|
| `moodle-mod_elang-<release>-<version>.zip` | das Plugin |
| `….zip.sha256`, `SHA256SUMS` | Unversehrtheit |
| `….zip.cdx.json` | SBOM (CycloneDX 1.6): die ins Editor-Bundle kompilierten npm-Pakete mit Registry-Hashes; Wurzelkomponente trägt Commit und SHA-256 des ZIP |
| `….zip.sigstore.json`, `….cdx.json.sigstore.json` | Sigstore-Signatur (keyless, Identität = Release-Workflow am Tag) |
| GitHub-Attestierungen | Build-Provenienz (ZIP, SBOM) und SBOM-Attestierung, prüfbar mit `gh attestation verify` |

Die SHA-256 wird **einmal** im Build-Job festgehalten; Install-, Upgrade-,
Release- und Offer-Job prüfen die empfangene Datei gegen diesen Wert. Prüfung
durch Dritte: `SECURITY.md`, „Verifying a release". Regeln und Isolation:
`docs/dev/ci-security-policy.md`; Tag-/Commit-Zuordnung: `docs/dev/release-tags.md`.

## Wie ein Release entsteht

1. Der Stand ist ein grüner CI-Lauf. Welche Prüfungen das einschließt und welche
   **nicht**, steht in `docs/dev/ci-gates.md`. Maschinell erzwungen: jeder Job
   aus `.github/release-gate-required.tsv` muss in einem Push-Lauf auf genau
   dem getaggten Commit `completed/success` sein, sonst veröffentlicht
   `release-artefact.yml` nicht.
2. Playwright/Axe und der Migrationslauf 1.3.5 → 2.0 sind eigene Workflows,
   aber Teil des Release-Gates: ohne ihren grünen Push-Lauf auf demselben SHA
   gibt es kein Release. k6 und JMeter laufen manuell und sind **nicht** Teil
   des Gates (#52); auch sie müssen denselben SHA betreffen — sonst vergleichen
   sie nichts.
3. Das ZIP wird aus **genau diesem** Commit erzeugt, ohne die oben genannten
   erzeugten Verzeichnisse.
4. `tools/check_amd_builds.sh` läuft vorher: die eingecheckten Build-Artefakte
   müssen zu ihren Quellen passen. Sie werden auf dem Weg ins Release nicht neu
   gebaut, also ist das die letzte Gelegenheit, es zu bemerken.
5. Die Freigabe-Notiz hält fest, worauf sie beruht:

   | Nachweis | Festzuhalten |
   |---|---|
   | SHA | der eine Commit, auf den sich alles bezieht |
   | Moodle-CI | Matrix (4.5 – 5.3 × PHP 8.1 – 8.4 × PostgreSQL/MariaDB/MySQL, `docs/dev/support-matrix.md`), Laufnummer |
   | PHPUnit, Behat, Jest | Anzahl Tests, Ergebnis |
   | Bundle | Reproduzierbarkeit bestätigt |
   | Playwright/Axe | Anzahl Tests, Ergebnis |
   | k6 | Szenario, p95, Anteil unter dem Ziel, Fehlerrate |
   | JMeter | Szenario, Threads/Loops, Grenze, Fehlerrate |
   | Migration 1.3.5 → 2.0 | Moodle-Branch, Ergebnis der 32 Prüfungen |
   | Dependency-Audit | Lauf von `Supply chain` (osv-scanner, npm audit), Befunde und Ausnahmen aus `.github/osv-scanner.toml`, oder „keine" |
   | SBOM, Signatur, Attestierung | Asset-Namen, `cosign verify-blob` und `gh attestation verify` erfolgreich (im Release-Job geprüft) |
   | A11y-Smoke | welche Assistenztechnik, welcher Ablauf, Datum |

   Eine Freigabe-Notiz ohne diese Zeilen sagt „es lief", nicht „es wurde
   geprüft".

## Freigabe-Reihenfolge (#51 AK-BL2-2, DoD2, DoD-BL2; #55)

Die öffentlichen Nachweise (main-CI, Scorecard, Coveralls auf `main`,
signiertes Release) entstehen erst nach der technischen Abnahme. Die
Reihenfolge ist verbindlich; kein Schritt wird vorgezogen, nur um einen Beleg
oder ein Badge zu erzeugen.

| # | Schritt | Wer | Ergebnis / Beleg |
|---|---|---|---|
| 1 | **Technische Kandidatenabnahme** auf `development`: vollständige CI grün auf dem exakten Kandidaten-Commit, inklusive des internen Pflicht-Gates für Coverage und Mutation („Quality gate“, siehe `docs/dev/quality-gate.md`) | Entwicklung, Auditor | Run-IDs je Pflicht-Workflow auf dem Kandidaten-SHA |
| 2 | **Pull Request `development` → `main`** öffnen. Die PR-Workflows (`moodle-release.yml`, `playwright.yml`, `migration-v1.yml`, `supply-chain.yml` und die übrigen Pflicht-Workflows der Spec) laufen auf dem **exakten Merge-Kandidaten** (`refs/pull/<n>/merge`) | Owner | Check-Runs am PR; ihre Namen müssen exakt den Zeilen von `.github/release-gate-required.tsv` entsprechen |
| 3 | **Check-Namen prüfen**: jeder Pflicht-Check der Spec erscheint am PR mit genau diesem Namen und ist grün; optionale/experimentelle Jobs (`!`-Zeilen) sind nicht darunter. Erst dann ist eine Required-Check-Liste belastbar — ein Check, der nur bei `push` entsteht, darf nicht Pflicht werden, weil er am PR nie erscheint | Owner (Entwicklung liefert die Liste) | Liste der Check-Namen am PR, Abgleich mit `docs/dev/rulesets/main-branch.json` |
| 4 | **Ruleset aktivieren bzw. aktualisieren** (`docs/dev/rulesets/main-branch.json` importieren; das bestehende „Protect main“ ergänzen): Required Checks = Pflichtliste, strikt, keine Bypass-Akteure. Danach Wirksamkeit prüfen (Ruleset-Ansicht/API: Required Checks gelistet, Enforcement aktiv; PR zeigt die Checks als „Required“) | Owner | Ruleset-Export bzw. API-Antwort; PR-Ansicht mit „Required“ |
| 5 | **Merge** des PR erst, wenn alle Required Checks auf dem Merge-Kandidaten grün sind — nie ungeschützt mergen, um danach erstmals zu prüfen | Owner | Merge-Commit auf `main` |
| 6 | **main-CI** läuft auf dem Merge-Commit; danach `scorecard.yml` (Publikation) und `coverage.yml` (Coveralls für `main`, getrennt vom internen Gate). Ein Ausfall externer Dienste wird als solcher gemeldet, nie als Erfolg | automatisch | Run-IDs auf `main`, Scorecard-Ergebnis, Coveralls-Build für den exakten SHA |
| 7 | **Fachliche Freigabe** von 2.1.0 | Owner | Entscheidung im Issue |
| 8 | **Tag `v2.1.0`** auf genau den geprüften `main`-Commit — erst nach Schritt 7, nie nur als Nachweis | Owner | Tag → SHA |
| 9 | **Release-Workflow** (`release-artefact.yml`): Release-Gate (jeder Pflicht-Job grün im Push-Lauf auf genau diesem SHA), ZIP aus dem Commit, Install-/Upgrade-/Restore-Test des **tatsächlichen** ZIP, Inhalts- und Hash-Prüfung, SBOM, Sigstore-Signatur, Attestierungen, Gegenprobe mit manipulierter Kopie, Veröffentlichung | automatisch | Run-ID, Release-URL, SHA-256 |
| 10 | **Unabhängige Verifikation** des veröffentlichten Assets durch Dritte bzw. den Auditor (Befehle unten) | Auditor | Ausgabe beider Befehle |
| 11 | Moodle-Plugin-Verzeichnis: nur das freigegebene ZIP aus Schritt 9 mit den abgeglichenen Supportangaben | Owner | Eintrag mit SHA-256 |

Unabhängige Verifikation (Schritt 10), mit den Dateien der Release-Seite:

```sh
sha256sum -c SHA256SUMS
cosign verify-blob --bundle moodle-mod_elang-2.1.0-<version>.zip.sigstore.json \
  --certificate-identity https://github.com/ralferlebach/moodle-mod_elang/.github/workflows/release-artefact.yml@refs/tags/v2.1.0 \
  --certificate-oidc-issuer https://token.actions.githubusercontent.com \
  moodle-mod_elang-2.1.0-<version>.zip
gh attestation verify moodle-mod_elang-2.1.0-<version>.zip --repo ralferlebach/moodle-mod_elang \
  --signer-workflow ralferlebach/moodle-mod_elang/.github/workflows/release-artefact.yml
```

Der neue Pflicht-Check für Coverage und Mutation („Quality gate“) gehört in
Schritt 1 bis 4 wie jeder andere Pflicht-Check: siehe `docs/dev/quality-gate.md`.

## Beim Einspielen

`php admin/cli/purge_caches.php` nach jedem Update. Der Versionssprung erledigt
das normalerweise selbst; bei neu hinzugekommenen Klassendateien ist es der
Unterschied zwischen „läuft" und einem Fatal Error, weil Moodles Klassenkarte
die neue Datei sonst nicht kennt.
