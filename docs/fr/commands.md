# Commandes — SkyBridge CMS

Exécuter les commandes CLI depuis la racine du site avec le compte opérateur autorisé. Les arguments en majuscules sont des paramètres à remplacer. Ne pas mettre les secrets dans les arguments, journaux ou Git. Avant une opération hors ligne, arrêter le service web et les autres processus d’écriture. Vérifier avant d’appliquer, restaurer dans un nouveau répertoire privé et ne jamais tester sur les données de production.

Les crochets signalent les arguments facultatifs ; choisir une seule action séparée par slash. DB plan/apply peut sélectionner un dossier vérifié via `--update-root DIRECTORY`. Pour HTTPS et mise à jour protégée, suivre les procédures dédiées ; les outils internes privilégiés ne sont pas des commandes ordinaires.

## Noyau : installation et maintenance

| Commande | Utilisation |
|---|---|
| `php system/cli/runtime-check.php [--full or --release]` | Environnement noyau/complet/release. |
| `php system/cli/geodata-catalog.php plan-observer OBSERVER_JSON` | Plan de couverture du relief autour de l’observateur, points manquants ; sans téléchargement ni écriture en base. |
| `php system/cli/geodata-catalog.php plan-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256` | Planifier les données de relief manquantes à partir de MNT vérifiés. |
| `php system/cli/geodata-catalog.php stage-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 PLAN_SHA256 PRIVATE_DIRECTORY` | Préparer les fichiers sources approuvés dans un dossier privé et vérifier leur intégrité. |
| `python3 -B docs/tools/prepare-observer-dem.py --receipt STAGING_JSON --sha256 STAGING_SHA256 --rasters PRIVATE_DIRECTORY --output NEW_PRIVATE_DIRECTORY` | Préparer hors ligne les fenêtres MNT vérifiées ; nécessite rasterio. |
| `php system/cli/geodata-catalog.php normalize-observer-dem PREPARED_JSON PREPARED_SHA256 GEOID_JSON GEOID_SHA256 PRIVATE_OUTPUT_JSON` | Normaliser les hauteurs avec un géoïde vérifié compatible ; candidat uniquement. |
| `php system/cli/init-site.php NAME EMAIL HTTPS_ORIGIN [SECTIONS_JSON]` | Initialiser site propre ; mot de passe via stdin. |
| `php system/cli/admin-login-path.php` | Afficher la route de connexion propriétaire. |
| `php system/cli/admin-password.php` | Changer mot de passe propriétaire localement via stdin. |
| `php system/cli/database-update.php check` | Schéma, FK et intégrité DB. |
| `php system/cli/database-update.php optimize MAX_LOAD_1M` | Optimiser sous charge autorisée. |
| `php system/cli/database-update.php plan` | Lire plan de schéma. |
| `php system/cli/database-update.php apply PLAN_ID --offline` | Mise à jour compatible vérifiée ; arrêter les écritures. |
| `php system/cli/database-update.php verify CHECKPOINT_ID` | Vérifier point de contrôle DB. |
| `php system/cli/database-update.php stage CHECKPOINT_ID NEW_DIRECTORY` | Préparer DB seule, sans bascule. |
| `php system/cli/content-backup.php daily` | Sauvegarde selon politique. |
| `php system/cli/content-backup.php create [articles,images,files,trash]` | Sauvegarde des catégories ou politique. |
| `php system/cli/content-backup.php create-full --offline` | Archive complète, écritures arrêtées. |
| `php system/cli/content-backup.php catalog` | Lister périmètres sélectionnables. |
| `php system/cli/content-backup.php select SCOPE [SCOPE ...]` | Exporter périmètre explicite. |
| `php system/cli/content-backup.php preview ZIP` | Examiner dépendances de l’archive partielle. |
| `php system/cli/content-backup.php verify ZIP` | Vérifier inventaire archive. |
| `php system/cli/content-backup.php restore ZIP NEW_NAME` | Extraire dans nouveau dossier privé. |
| `php system/cli/content-backup.php restore-full ARCHIVE_ID NEW_NAME` | Préparer arborescence restaurée complète. |
| `php system/cli/content-backup.php merge-plan BASE_ID SELECTION_ID --same-site` | Plan fusion insert-only du même site. |
| `php system/cli/content-backup.php merge-stage BASE_ID SELECTION_ID PLAN_ID NEW_NAME --same-site` | Préparer fusion vérifiée séparément. |
| `php system/cli/content-backup.php verify-stage NEW_NAME` | Vérifier restauration préparée. |
| `php system/cli/recover-ownership.php list` | Lister ressources archivées récupérables. |
| `php system/cli/recover-ownership.php project ID REVISION ACCOUNT_ID --confirm-retained-acl` | Restaurer propriété projet et conserver ACL. |
| `php system/cli/recover-ownership.php workspace ID REVISION ACCOUNT_ID --confirm-retained-acl` | Restaurer propriété espace fichiers avec ACL. |
| `php system/cli/scheduler.php run [SECONDS]` | Exécuter tâches autorisées dans budget de temps. |
| `php system/cli/scheduler.php system-list` | Lister planifications système et révisions. |
| `php system/cli/scheduler.php system-set OP PERIOD REVISION` | Configurer intervalle système révisé. |
| `php system/cli/scheduler.php system-pause OP REVISION` | Mettre planification en pause par révision. |
| `php system/cli/scheduler.php pending [AGE]` | Examiner tentatives externes non résolues. |
| `php system/cli/diagnostics.php` | Enregistrer observation noyau due. |
| `php system/cli/diagnostics.php source-checks` | Syntaxe PHP/JS et diagnostic source. |
| `php system/cli/diagnostics.php source-baseline TRUSTED_MANIFEST` | Enregistrer inventaire source vérifié. |
| `php system/cli/image-cache.php [--status/--build/--clear/--prune]` | Dérivés image : état/construction/nettoyage ; originaux conservés. |
| `php system/cli/search-pdf.php [--status/--build/--clear/--prune]` | État/construction/nettoyage index PDF. |

## Modules : paquets et commandes

| Commande | Utilisation |
|---|---|
| `php system/cli/module-package.php review ZIP` | Vérifier module sans exécuter code. |
| `php system/cli/module-package.php apply ZIP SHA256 [--offline]` | Appliquer paquet vérifié et épinglé, activer séparément. |
| `php system/cli/module-package.php pending` | Lister opérations modules interrompues. |
| `php system/cli/module-package.php recover ID` | Récupérer transaction module. |
| `php system/cli/vendor-package.php review ZIP` | Vérification vendor seule, pas installation. |
| `php system/cli/news-digest.php` | Collecte/sélection/brouillon via worker, pas de publication automatique. |
| `php system/cli/telegram-digest.php [status/connect/disconnect/remove/disable-local]` | Action connexion bot digest, état d’abord. |

## Thèmes : vérification et préparation

| Commande | Utilisation |
|---|---|
| `php docs/tools/theme-review.php < REVIEW_JSON` | Vérifier review thème contre source fiable. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON` | Examiner candidat thème et digest de confirmation. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON --stage NEW_DIRECTORY --confirm SHA256` | Préparer candidat thème vérifié séparément. |
| `python3 -B docs/tools/theme-stage.py --rollback REVIEW_DIRECTORY` | Examiner candidat inverse ; préparation avec confirmation. |

## Sources et qualification

| Commande | Utilisation |
|---|---|
| `python3 -B system/cli/package-site.py . --tree` | Vérifier inventaire source exact. |
| `python3 -B system/cli/package-site.py SOURCE_ZIP --install --development --output INSTALL_ZIP` | Créer ZIP dev vérifié, pas release. |
| `python3 -B docs/tools/production-build.py NEW_PRIVATE_DIRECTORY` | Créer candidat compact séparé sans déployer. |
| `python3 -B docs/tools/check-source-version.py --previous PREVIOUS_BUILD_SHA --current CANDIDATE_SHA` | Comparer version/build des paquets. |
| `python3 -B docs/tools/acceptance-runtime.py check` | Vérifier environnement de test réel. |
| `python3 -B docs/tools/run-native-gate.py --sha CANDIDATE_SHA --output NEW_DIRECTORY` | Gate développement natif/navigateur hors source. |
| `python3 -B tests/index-plans.py --load` | Plans SQLite et charge concurrente isolée. |
| `python3 -B tests/content-locations.py --native` | Régression native emplacements/ACL/SQL. |
| `python3 -B tests/content-source-union.py --native` | Union des sources native et budgets SQL. |

[Acceptance stand](../acceptance-stand.md) · [Protected updates](../update-agent.md) · [Versioning](../versioning.md) · [Noyau](core.md) · [Modules](modules.md) · [Thèmes](templates.md)
