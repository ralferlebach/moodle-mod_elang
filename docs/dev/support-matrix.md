# Unterstützte Versionen — Abgleich (Stand 08.12.2026)

Abgleich der offiziellen Moodle-Anforderungen mit dem, was das Plugin
erklärt (`version.php`, README, Plugin-Verzeichnis) und was die CI tatsächlich
ausführt (#50, #31). Bei Abweichung gilt: erklärt wird nur, was getestet wird.

## Offizielle Anforderungen der Moodle-Releases

Quelle: Moodle-Entwicklerdokumentation (Release-Notes je Version) und
docs.moodle.org/en/PHP, gelesen am 08.12.2026.

| Moodle | PHP | PostgreSQL | MariaDB | MySQL |
|---|---|---|---|---|
| 4.5 LTS | 8.1–8.3 | 13 | 10.6.7 | 8.0 |
| 5.0 | 8.2–8.4 | 14 | 10.11.0 | 8.4 |
| 5.1 | 8.2–8.4 | 14 | 10.11.0 | 8.4 |
| 5.2 | 8.3–8.4 | 16 | 10.11.0 | 8.4 |
| 5.3 LTS (seit 05.10.2026) | 8.3–8.4 | 17 | 11.4.0 | 8.4 |

## Was das Plugin erklärt

| Ort | Angabe |
|---|---|
| `version.php` | `requires = 2024100700` (4.5), `supported = [405, 503]`, `MATURITY_STABLE`, Release `2.1.0` |
| `README.md` | Moodle 4.5 LTS bis 5.3 LTS, PHP 8.1–8.4 innerhalb der Grenzen jeder Moodle-Version, PostgreSQL und MariaDB/MySQL; 5.3 mit PHP ≥ 8.3, PostgreSQL ≥ 17, MariaDB ≥ 11.4; PHP 8.1 wird statisch, nicht zur Laufzeit geprüft |
| Plugin-Verzeichnis (moodle.org/plugins/mod_elang) | führt bisher nur die Version 1.x des ursprünglichen Autors (letzte `stable-1.3.5`, Moodle 3.4/3.5). Für 2.x gibt es dort noch keinen Eintrag. Beim Hochladen von 2.1.0 sind genau die Versionen aus `version.php` anzugeben: **Moodle 4.5, 5.0, 5.1, 5.2, 5.3** — nicht mehr. |

## Was die CI ausführt

| Moodle | PHPUnit (dev / main) | Behat | Playwright | Install + Backup/Restore mit dem ZIP | Upgrade |
|---|---|---|---|---|---|
| 4.5 | PHP 8.2 PostgreSQL, PHP 8.3 MariaDB | ja | ja (PostgreSQL 16, Chromium + Firefox) | ja | `upgrade_test` in jeder Zelle; 1.3.5 → 2.x mit dem ZIP (`migration-v1.yml`) |
| 5.0 | PHP 8.2 MariaDB | main-Pipeline | — | — | `upgrade_test` |
| 5.1 | PHP 8.3 PostgreSQL | ja | — | — | `upgrade_test` |
| 5.2 | PHP 8.3 PostgreSQL, PHP 8.4 MariaDB | ja | — | — | `upgrade_test` |
| 5.3 | PHP 8.3 PostgreSQL 17, PHP 8.4 MariaDB 11.4 | ja | ja (PostgreSQL 17, Chromium + Firefox) | ja | `upgrade_test` |

Begründung der Auswahl statt eines vollständigen kartesischen Produkts: jede
erklärte Moodle-Version läuft mit PHPUnit, jede mit der niedrigsten und der
höchsten PHP-Version, die sie zulässt (über die Versionen verteilt), und beide
Datenbankfamilien laufen auf den beiden LTS-Versionen. Behat läuft im
Entwicklungszweig ohne 5.0 (keine Oberflächenänderung zwischen 4.5 und 5.1, die
PHPUnit nicht abdeckt), in der `main`-Pipeline mit 5.0. Browserpfade
(Playwright) und das Installieren des echten ZIPs laufen auf der niedrigsten und
der höchsten Version. Moodle `main` läuft nur experimentell.

## PHP 8.1 (#31)

Moodle 4.5 erlaubt PHP 8.1, und das Plugin hebt diese Untergrenze nicht an: der
Laufzeitvertrag bleibt unverändert. Die CI führt PHP 8.1 jedoch nicht mehr aus;
statt dessen prüft PHPCompatibility (`testVersion 8.1-`) im Gate-Kern jede
Änderung statisch auf Syntax und Funktionen, die 8.1 fehlen. Das ist ein
statischer Nachweis, kein Laufzeittest, und wird nirgends als solcher
ausgegeben.

Die Matrizen in `moodle-ci.yml`, `moodle-release.yml`, `playwright.yml`,
`migration-v1.yml` und `release-artefact.yml` enthalten keine Zelle unter PHP 8.2.
