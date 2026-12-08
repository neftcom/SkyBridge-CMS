# Befehle — SkyBridge CMS

CLI-Befehle im Stammverzeichnis der Website als berechtigter Betreiber ausführen. Großgeschriebene Argumente sind Platzhalter. Keine Geheimnisse in Argumenten, Protokollen oder Git. Vor Offline-Arbeiten Webdienst und andere Schreiber stoppen. Erst prüfen, dann anwenden; Wiederherstellung nur in ein neues privates Verzeichnis. Keine Tests auf produktiven Daten.

Eckige Klammern markieren optionale Argumente; nur eine mit Schrägstrich getrennte Aktion wählen. DB plan/apply kann ein geprüftes Update-Verzeichnis über `--update-root DIRECTORY` wählen. HTTPS und geschützte Updates nach den verlinkten Betreiberverfahren; privilegierte interne Helfer sind keine normalen Site-Befehle.

## Kern: Installation und Wartung

| Befehl | Anwendung |
|---|---|
| `php system/cli/runtime-check.php [--full or --release]` | Kern-/Voll-/Release-Umgebung. |
| `php system/cli/geodata-catalog.php plan-observer OBSERVER_JSON` | Nur lesender Geländedeckungsplan am Beobachter mit fehlenden Abtastpunkten; kein Download oder DB-Schreibzugriff. |
| `php system/cli/geodata-catalog.php plan-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256` | Beschaffung fehlender Geländepunkte aus geprüften DEM-Quellen planen. |
| `php system/cli/geodata-catalog.php stage-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 PLAN_SHA256 PRIVATE_DIRECTORY` | Bestätigte Quelldateien im privaten Verzeichnis bereitstellen und erneut prüfen. |
| `python3 -B docs/tools/prepare-observer-dem.py --receipt STAGING_JSON --sha256 STAGING_SHA256 --rasters PRIVATE_DIRECTORY --output NEW_PRIVATE_DIRECTORY` | Geprüfte DEM-Fenster offline vorbereiten; benötigt rasterio. |
| `php system/cli/geodata-catalog.php normalize-observer-dem PREPARED_JSON PREPARED_SHA256 GEOID_JSON GEOID_SHA256 PRIVATE_OUTPUT_JSON` | Höhen mit passendem geprüftem Geoid normalisieren; nur Kandidat. |
| `php system/cli/init-site.php NAME EMAIL HTTPS_ORIGIN [SECTIONS_JSON]` | Neue Site; Passwort über stdin. |
| `php system/cli/admin-login-path.php` | Anmeldepfad des Eigentümers anzeigen. |
| `php system/cli/admin-password.php` | Lokales Betreiberpasswort über stdin ändern. |
| `php system/cli/database-update.php check` | DB-Schema, FK und Integrität. |
| `php system/cli/database-update.php optimize MAX_LOAD_1M` | Optimierung bei zulässiger Last. |
| `php system/cli/database-update.php plan` | Schema-Plan lesen. |
| `php system/cli/database-update.php apply PLAN_ID --offline` | Geprüftes kompatibles Update; Schreiber stoppen. |
| `php system/cli/database-update.php verify CHECKPOINT_ID` | Privaten DB-Checkpoint prüfen. |
| `php system/cli/database-update.php stage CHECKPOINT_ID NEW_DIRECTORY` | Nur DB bereitstellen, kein Live-Wechsel. |
| `php system/cli/content-backup.php daily` | Sicherung nach Richtlinie. |
| `php system/cli/content-backup.php create [articles,images,files,trash]` | Kategorien oder Richtlinie sichern. |
| `php system/cli/content-backup.php create-full --offline` | Vollsicherung bei gestoppten Schreibern. |
| `php system/cli/content-backup.php catalog` | Auswählbare Bereiche anzeigen. |
| `php system/cli/content-backup.php select SCOPE [SCOPE ...]` | Expliziten Bereich exportieren. |
| `php system/cli/content-backup.php preview ZIP` | Abhängigkeiten der Teilsicherung prüfen. |
| `php system/cli/content-backup.php verify ZIP` | Archiv-Inventar prüfen. |
| `php system/cli/content-backup.php restore ZIP NEW_NAME` | In neues privates Verzeichnis entpacken. |
| `php system/cli/content-backup.php restore-full ARCHIVE_ID NEW_NAME` | Vollständigen Wiederherstellungsbaum vorbereiten. |
| `php system/cli/content-backup.php merge-plan BASE_ID SELECTION_ID --same-site` | Insert-only-Teilmerge derselben Site planen. |
| `php system/cli/content-backup.php merge-stage BASE_ID SELECTION_ID PLAN_ID NEW_NAME --same-site` | Geprüften Merge separat bereitstellen. |
| `php system/cli/content-backup.php verify-stage NEW_NAME` | Bereitgestellte Wiederherstellung prüfen. |
| `php system/cli/recover-ownership.php list` | Wiederherstellbare Ressourcen anzeigen. |
| `php system/cli/recover-ownership.php project ID REVISION ACCOUNT_ID --confirm-retained-acl` | Projektbesitz bei erhaltenen ACL wiederherstellen. |
| `php system/cli/recover-ownership.php workspace ID REVISION ACCOUNT_ID --confirm-retained-acl` | Workspace-Besitz mit ACL wiederherstellen. |
| `php system/cli/scheduler.php run [SECONDS]` | Fällige erlaubte Aufgaben im Zeitbudget ausführen. |
| `php system/cli/scheduler.php system-list` | Systemzeitpläne und Revisionen anzeigen. |
| `php system/cli/scheduler.php system-set OP PERIOD REVISION` | Geprüftes Systemintervall einstellen. |
| `php system/cli/scheduler.php system-pause OP REVISION` | Systemzeitplan per Revision pausieren. |
| `php system/cli/scheduler.php pending [AGE]` | Offene externe Versuche prüfen. |
| `php system/cli/diagnostics.php` | Fälligen Kernzustand erfassen. |
| `php system/cli/diagnostics.php source-checks` | PHP/JS-Syntax und Quellprüfung. |
| `php system/cli/diagnostics.php source-baseline TRUSTED_MANIFEST` | Vertrauenswürdiges Inventar registrieren. |
| `php system/cli/image-cache.php [--status/--build/--clear/--prune]` | Bildderivate prüfen/erzeugen/löschen/bereinigen; Originale bleiben. |
| `php system/cli/search-pdf.php [--status/--build/--clear/--prune]` | PDF-Index Status/Build/Bereinigung. |

## Module: Pakete und Befehle

| Befehl | Anwendung |
|---|---|
| `php system/cli/module-package.php review ZIP` | Modul ohne Codeausführung prüfen. |
| `php system/cli/module-package.php apply ZIP SHA256 [--offline]` | Geprüftes gepinntes Modul anwenden; getrennt aktivieren. |
| `php system/cli/module-package.php pending` | Unterbrochene Modulvorgänge anzeigen. |
| `php system/cli/module-package.php recover ID` | Modultransaktion wiederherstellen. |
| `php system/cli/vendor-package.php review ZIP` | Nur Vendor-Prüfung, keine Installation. |
| `php system/cli/news-digest.php` | Quellen/Auswahl/Entwurf per Worker, keine Autopublikation. |
| `php system/cli/telegram-digest.php [status/connect/disconnect/remove/disable-local]` | Digest-Bot-Verbindung, zuerst Status. |

## Themes: Prüfung und Bereitstellung

| Befehl | Anwendung |
|---|---|
| `php docs/tools/theme-review.php < REVIEW_JSON` | Theme-Review gegen vertrauenswürdigen Quellstand prüfen. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON` | Theme-Kandidat und Bestätigungsdigest prüfen. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON --stage NEW_DIRECTORY --confirm SHA256` | Verifizierten Theme-Kandidaten separat bereitstellen. |
| `python3 -B docs/tools/theme-stage.py --rollback REVIEW_DIRECTORY` | Rückkehrkandidaten prüfen; Staging nur bestätigt. |

## Quellcode und Abnahme

| Befehl | Anwendung |
|---|---|
| `python3 -B system/cli/package-site.py . --tree` | Quellinventar prüfen. |
| `python3 -B system/cli/package-site.py SOURCE_ZIP --install --development --output INSTALL_ZIP` | Geprüftes Dev-Installations-ZIP, kein Release. |
| `python3 -B docs/tools/production-build.py NEW_PRIVATE_DIRECTORY` | Kompakten Kandidaten separat erstellen. |
| `python3 -B docs/tools/check-source-version.py --previous PREVIOUS_BUILD_SHA --current CANDIDATE_SHA` | Version/Build abgeschlossener Pakete prüfen. |
| `python3 -B docs/tools/acceptance-runtime.py check` | Tatsächliche Testumgebung prüfen. |
| `python3 -B docs/tools/run-native-gate.py --sha CANDIDATE_SHA --output NEW_DIRECTORY` | Natives Development-/Browser-Gate außerhalb Quellbaum. |
| `python3 -B tests/index-plans.py --load` | SQLite-Pläne und parallele Last isoliert. |
| `python3 -B tests/content-locations.py --native` | Native Platzierungs-/ACL-/SQL-Tests. |
| `python3 -B tests/content-source-union.py --native` | Native Quellvereinigung und SQL-Budgets. |

[Acceptance stand](../acceptance-stand.md) · [Protected updates](../update-agent.md) · [Versioning](../versioning.md) · [Kern](core.md) · [Module](modules.md) · [Vorlagen](templates.md)
