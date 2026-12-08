# Commands — SkyBridge CMS

Run CLI commands from the site root as the authorized site operator, not the web request user with elevated privileges. Uppercase arguments are placeholders. Keep credentials out of arguments, logs and Git. Offline operations require stopping the web service and other writers. Review before apply, restore into a new private directory, and never run acceptance fixtures against live data.

Square brackets denote optional arguments; choose only one slash-separated action. For database plan/apply, an explicitly trusted migration directory can be selected with `--update-root DIRECTORY`. For real HTTPS and protected update commands use the dedicated stand and operator procedures linked below. The updater DB helper and privileged agent internals are not ordinary site commands.

## Core installation and maintenance

| Command | Application |
|---|---|
| `php system/cli/runtime-check.php [--full or --release]` | Core/full/qualification environment. |
| `php system/cli/geodata-catalog.php plan-observer OBSERVER_JSON` | Read-only observer terrain coverage and missing-sample plan; no download or database write. |
| `php system/cli/geodata-catalog.php plan-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256` | Plan acquisition of missing terrain samples from reviewed DEM sources. |
| `php system/cli/geodata-catalog.php stage-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 PLAN_SHA256 PRIVATE_DIRECTORY` | Stage exact approved source files in a private directory; verify reused bytes. |
| `python3 -B docs/tools/prepare-observer-dem.py --receipt STAGING_JSON --sha256 STAGING_SHA256 --rasters PRIVATE_DIRECTORY --output NEW_PRIVATE_DIRECTORY` | Prepare reviewed DEM windows offline; requires rasterio. |
| `php system/cli/geodata-catalog.php normalize-observer-dem PREPARED_JSON PREPARED_SHA256 GEOID_JSON GEOID_SHA256 PRIVATE_OUTPUT_JSON` | Normalize heights with a matching reviewed geoid; candidate only. |
| `php system/cli/init-site.php NAME EMAIL HTTPS_ORIGIN [SECTIONS_JSON]` | Initialize clean site; password on stdin. |
| `php system/cli/admin-login-path.php` | Show configured owner login path. |
| `php system/cli/admin-password.php` | Local owner credential reset; new password on stdin. |
| `php system/cli/database-update.php check` | Database schema, FK and integrity. |
| `php system/cli/database-update.php optimize MAX_LOAD_1M` | Optimize only within permitted load. |
| `php system/cli/database-update.php plan` | Read schema update plan, no migration. |
| `php system/cli/database-update.php apply PLAN_ID --offline` | Reviewed compatible update; stop writers first. |
| `php system/cli/database-update.php verify CHECKPOINT_ID` | Verify private database checkpoint. |
| `php system/cli/database-update.php stage CHECKPOINT_ID NEW_DIRECTORY` | Stage DB only, no live switch. |
| `php system/cli/content-backup.php daily` | Scheduled policy-based backup. |
| `php system/cli/content-backup.php create [articles,images,files,trash]` | Create backup from selected categories or policy. |
| `php system/cli/content-backup.php create-full --offline` | Full coherent archive with writers stopped. |
| `php system/cli/content-backup.php catalog` | List selectable backup scopes. |
| `php system/cli/content-backup.php select SCOPE [SCOPE ...]` | Export explicit logical scope. |
| `php system/cli/content-backup.php preview ZIP` | Review scoped archive dependencies. |
| `php system/cli/content-backup.php verify ZIP` | Verify archive inventory. |
| `php system/cli/content-backup.php restore ZIP NEW_NAME` | Unpack verified archive into new private directory. |
| `php system/cli/content-backup.php restore-full ARCHIVE_ID NEW_NAME` | Prepare full restored tree. |
| `php system/cli/content-backup.php merge-plan BASE_ID SELECTION_ID --same-site` | Preview same-site insert-only scoped merge. |
| `php system/cli/content-backup.php merge-stage BASE_ID SELECTION_ID PLAN_ID NEW_NAME --same-site` | Stage reviewed scoped merge in new tree. |
| `php system/cli/content-backup.php verify-stage NEW_NAME` | Verify staged restoration. |
| `php system/cli/recover-ownership.php list` | List recoverable archived resources. |
| `php system/cli/recover-ownership.php project ID REVISION ACCOUNT_ID --confirm-retained-acl` | Recover project ownership, retain ACL. |
| `php system/cli/recover-ownership.php workspace ID REVISION ACCOUNT_ID --confirm-retained-acl` | Recover workspace ownership, retain ACL. |
| `php system/cli/scheduler.php run [SECONDS]` | Execute due authorized jobs for a time budget. |
| `php system/cli/scheduler.php system-list` | List system schedules and revisions. |
| `php system/cli/scheduler.php system-set OP PERIOD REVISION` | Configure reviewed system interval. |
| `php system/cli/scheduler.php system-pause OP REVISION` | Pause system schedule at expected revision. |
| `php system/cli/scheduler.php pending [AGE]` | Review unresolved external attempts. |
| `php system/cli/diagnostics.php` | Record due core health snapshot. |
| `php system/cli/diagnostics.php source-checks` | PHP/JS syntax and source diagnostics. |
| `php system/cli/diagnostics.php source-baseline TRUSTED_MANIFEST` | Register verified trusted source inventory. |
| `php system/cli/image-cache.php [--status/--build/--clear/--prune]` | Image derivative status/build/clear/prune; originals retained. |
| `php system/cli/search-pdf.php [--status/--build/--clear/--prune]` | PDF index status/build/clear/prune. |

## Module packages and application commands

| Command | Application |
|---|---|
| `php system/cli/module-package.php review ZIP` | Review independent module without executing code. |
| `php system/cli/module-package.php apply ZIP SHA256 [--offline]` | Apply reviewed pinned module; activate separately. |
| `php system/cli/module-package.php pending` | List interrupted module operations. |
| `php system/cli/module-package.php recover ID` | Recover recorded module transaction. |
| `php system/cli/vendor-package.php review ZIP` | Read-only vendor review, not install. |
| `php system/cli/news-digest.php` | Explicit scan/selection/draft through shared worker; no automatic publication. |
| `php system/cli/telegram-digest.php [status/connect/disconnect/remove/disable-local]` | Saved digest bot connection action; status first. |

## Theme review and staging

| Command | Application |
|---|---|
| `php docs/tools/theme-review.php < REVIEW_JSON` | Validate reviewed theme draft against trusted source. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON` | Inspect reviewed theme candidate and confirmation digest. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON --stage NEW_DIRECTORY --confirm SHA256` | Stage verified theme candidate separately. |
| `python3 -B docs/tools/theme-stage.py --rollback REVIEW_DIRECTORY` | Review verified reverse candidate; stage only with confirmation. |

## Source qualification

| Command | Application |
|---|---|
| `python3 -B system/cli/package-site.py . --tree` | Verify exact source inventory. |
| `python3 -B system/cli/package-site.py SOURCE_ZIP --install --development --output INSTALL_ZIP` | Build verified dev installation archive, not release. |
| `python3 -B docs/tools/production-build.py NEW_PRIVATE_DIRECTORY` | Build independent compact candidate; no deployment. |
| `python3 -B docs/tools/check-source-version.py --previous PREVIOUS_BUILD_SHA --current CANDIDATE_SHA` | Compare completed package version/build. |
| `python3 -B docs/tools/acceptance-runtime.py check` | Verify actual test environment. |
| `python3 -B docs/tools/run-native-gate.py --sha CANDIDATE_SHA --output NEW_DIRECTORY` | Full native development/browser gate, outside source. |
| `python3 -B tests/index-plans.py --load` | Isolated SQLite plans and concurrent load. |
| `python3 -B tests/content-locations.py --native` | Native placement/ACL/query regression. |
| `python3 -B tests/content-source-union.py --native` | Native source-union results and query budgets. |

[Acceptance stand](../acceptance-stand.md) · [Protected updates](../update-agent.md) · [Versioning](../versioning.md) · [Core](core.md) · [Modules](modules.md) · [Templates](templates.md)
