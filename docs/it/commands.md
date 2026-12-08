# Comandi — SkyBridge CMS

Eseguire i comandi CLI dalla radice del sito come operatore autorizzato. Gli argomenti in maiuscolo sono segnaposto. Non inserire segreti negli argomenti, nei log o in Git. Prima delle operazioni offline fermare il servizio web e gli altri processi di scrittura. Verificare prima di applicare, ripristinare in una nuova directory privata e non eseguire test sui dati di produzione.

Le parentesi quadre indicano argomenti opzionali; scegliere una sola azione separata da slash. DB plan/apply può selezionare directory fidata tramite `--update-root DIRECTORY`. Per HTTPS e aggiornamenti protetti seguire procedure dedicate; gli helper privilegiati interni non sono comandi ordinari.

## Nucleo: installazione e manutenzione

| Comando | Utilizzo |
|---|---|
| `php system/cli/runtime-check.php [--full or --release]` | Ambiente nucleo/completo/release. |
| `php system/cli/geodata-catalog.php plan-observer OBSERVER_JSON` | Piano di copertura del terreno attorno all’osservatore, campioni mancanti; nessun download o scrittura nel database. |
| `php system/cli/geodata-catalog.php plan-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256` | Pianificare i campioni mancanti da fonti DEM verificate. |
| `php system/cli/geodata-catalog.php stage-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 PLAN_SHA256 PRIVATE_DIRECTORY` | Acquisire i file approvati in una directory privata e verificarli nuovamente. |
| `python3 -B docs/tools/prepare-observer-dem.py --receipt STAGING_JSON --sha256 STAGING_SHA256 --rasters PRIVATE_DIRECTORY --output NEW_PRIVATE_DIRECTORY` | Preparare offline le finestre DEM verificate; richiede rasterio. |
| `php system/cli/geodata-catalog.php normalize-observer-dem PREPARED_JSON PREPARED_SHA256 GEOID_JSON GEOID_SHA256 PRIVATE_OUTPUT_JSON` | Normalizzare le altezze con un geoide verificato compatibile; solo candidato. |
| `php system/cli/init-site.php NAME EMAIL HTTPS_ORIGIN [SECTIONS_JSON]` | Inizializzare sito pulito; password via stdin. |
| `php system/cli/admin-login-path.php` | Mostrare percorso accesso proprietario. |
| `php system/cli/admin-password.php` | Cambiare password proprietario via stdin. |
| `php system/cli/database-update.php check` | Schema, FK e integrità DB. |
| `php system/cli/database-update.php optimize MAX_LOAD_1M` | Ottimizzare entro carico consentito. |
| `php system/cli/database-update.php plan` | Leggere piano schema. |
| `php system/cli/database-update.php apply PLAN_ID --offline` | Aggiornamento compatibile verificato; fermare scritture. |
| `php system/cli/database-update.php verify CHECKPOINT_ID` | Verificare checkpoint DB. |
| `php system/cli/database-update.php stage CHECKPOINT_ID NEW_DIRECTORY` | Preparare solo DB, senza cambio live. |
| `php system/cli/content-backup.php daily` | Backup secondo politica. |
| `php system/cli/content-backup.php create [articles,images,files,trash]` | Backup categorie o politica. |
| `php system/cli/content-backup.php create-full --offline` | Archivio completo a scritture ferme. |
| `php system/cli/content-backup.php catalog` | Elencare ambiti selezionabili. |
| `php system/cli/content-backup.php select SCOPE [SCOPE ...]` | Esportare ambito esplicito. |
| `php system/cli/content-backup.php preview ZIP` | Esaminare dipendenze archivio parziale. |
| `php system/cli/content-backup.php verify ZIP` | Verificare inventario archivio. |
| `php system/cli/content-backup.php restore ZIP NEW_NAME` | Estrarre in nuova directory privata. |
| `php system/cli/content-backup.php restore-full ARCHIVE_ID NEW_NAME` | Preparare albero completo ripristinato. |
| `php system/cli/content-backup.php merge-plan BASE_ID SELECTION_ID --same-site` | Piano merge insert-only stesso sito. |
| `php system/cli/content-backup.php merge-stage BASE_ID SELECTION_ID PLAN_ID NEW_NAME --same-site` | Preparare merge verificato separatamente. |
| `php system/cli/content-backup.php verify-stage NEW_NAME` | Verificare ripristino preparato. |
| `php system/cli/recover-ownership.php list` | Elencare risorse archiviate recuperabili. |
| `php system/cli/recover-ownership.php project ID REVISION ACCOUNT_ID --confirm-retained-acl` | Ripristinare proprietà progetto mantenendo ACL. |
| `php system/cli/recover-ownership.php workspace ID REVISION ACCOUNT_ID --confirm-retained-acl` | Ripristinare proprietà workspace con ACL. |
| `php system/cli/scheduler.php run [SECONDS]` | Eseguire compiti autorizzati nel budget temporale. |
| `php system/cli/scheduler.php system-list` | Elencare pianificazioni di sistema e revisioni. |
| `php system/cli/scheduler.php system-set OP PERIOD REVISION` | Configurare intervallo di sistema verificato. |
| `php system/cli/scheduler.php system-pause OP REVISION` | Sospendere pianificazione con revisione. |
| `php system/cli/scheduler.php pending [AGE]` | Esaminare tentativi esterni irrisolti. |
| `php system/cli/diagnostics.php` | Registrare snapshot nucleo dovuto. |
| `php system/cli/diagnostics.php source-checks` | Sintassi PHP/JS e diagnosi sorgente. |
| `php system/cli/diagnostics.php source-baseline TRUSTED_MANIFEST` | Registrare inventario sorgente fidato. |
| `php system/cli/image-cache.php [--status/--build/--clear/--prune]` | Derivati immagine: stato/build/pulizia; originali conservati. |
| `php system/cli/search-pdf.php [--status/--build/--clear/--prune]` | Stato/build/pulizia indice PDF. |

## Moduli: pacchetti e comandi

| Comando | Utilizzo |
|---|---|
| `php system/cli/module-package.php review ZIP` | Verificare modulo senza eseguire codice. |
| `php system/cli/module-package.php apply ZIP SHA256 [--offline]` | Applicare pacchetto verificato e fissato; attivare a parte. |
| `php system/cli/module-package.php pending` | Elencare operazioni modulo interrotte. |
| `php system/cli/module-package.php recover ID` | Recuperare transazione modulo. |
| `php system/cli/vendor-package.php review ZIP` | Solo verifica vendor, non installazione. |
| `php system/cli/news-digest.php` | Raccolta/selezione/bozza via worker, nessuna pubblicazione automatica. |
| `php system/cli/telegram-digest.php [status/connect/disconnect/remove/disable-local]` | Azione connessione bot digest, prima stato. |

## Temi: verifica e preparazione

| Comando | Utilizzo |
|---|---|
| `php docs/tools/theme-review.php < REVIEW_JSON` | Verificare review tema rispetto al sorgente fidato. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON` | Esaminare candidato tema e digest di conferma. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON --stage NEW_DIRECTORY --confirm SHA256` | Preparare candidato tema verificato separatamente. |
| `python3 -B docs/tools/theme-stage.py --rollback REVIEW_DIRECTORY` | Esaminare candidato inverso; staging con conferma. |

## Sorgenti e collaudo

| Comando | Utilizzo |
|---|---|
| `python3 -B system/cli/package-site.py . --tree` | Verificare inventario sorgente esatto. |
| `python3 -B system/cli/package-site.py SOURCE_ZIP --install --development --output INSTALL_ZIP` | Creare ZIP dev verificato, non release. |
| `python3 -B docs/tools/production-build.py NEW_PRIVATE_DIRECTORY` | Creare candidato compatto separato senza deploy. |
| `python3 -B docs/tools/check-source-version.py --previous PREVIOUS_BUILD_SHA --current CANDIDATE_SHA` | Confrontare versione/build dei pacchetti. |
| `python3 -B docs/tools/acceptance-runtime.py check` | Verificare ambiente di test effettivo. |
| `python3 -B docs/tools/run-native-gate.py --sha CANDIDATE_SHA --output NEW_DIRECTORY` | Gate sviluppo nativo/browser fuori sorgente. |
| `python3 -B tests/index-plans.py --load` | Piani SQLite e carico concorrente isolato. |
| `python3 -B tests/content-locations.py --native` | Regressione nativa posizionamenti/ACL/SQL. |
| `python3 -B tests/content-source-union.py --native` | Unione sorgenti nativa e budget SQL. |

[Acceptance stand](../acceptance-stand.md) · [Protected updates](../update-agent.md) · [Versioning](../versioning.md) · [Nucleo](core.md) · [Moduli](modules.md) · [Temi](templates.md)
