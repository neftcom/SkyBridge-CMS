# Каманды — SkyBridge CMS

Выконвайце CLI-каманды з кораня сайта як упаўнаважаны аператар. Аргументы вялікімі літарамі трэба замяніць сапраўднымі значэннямі. Не перадавайце сакрэты ў аргументах, журналах або Git. Перад offline-аперацыямі спыніце вэб-службу і іншыя працэсы запісу. Спачатку праверце план, аднаўляйце ў новы закрыты каталог. Не запускайце выпрабаванні на рабочых даных.

Квадратныя дужкі — неабавязковыя аргументы; з варыянтаў праз слэш выбірайце адзін. Для plan/apply БД можна выбраць давераны каталог праз `--update-root DIRECTORY`. HTTPS і абароненыя абнаўленні — паводле асобных працэдур; унутраныя прывілеяваныя helper не звычайныя каманды сайта.

## Ядро: усталяванне і абслугоўванне

| Каманда | Выкарыстанне |
|---|---|
| `php system/cli/runtime-check.php [--full or --release]` | Мінімальнае, поўнае або рэлізнае асяроддзе. |
| `php system/cli/geodata-catalog.php plan-observer OBSERVER_JSON` | План пакрыцця рэльефу па пункце і радыусе, адсутныя адлікі; без спампоўвання і запісу БД. |
| `php system/cli/geodata-catalog.php plan-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256` | План атрымання адсутных адлікаў з правераных крыніц DEM. |
| `php system/cli/geodata-catalog.php stage-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 PLAN_SHA256 PRIVATE_DIRECTORY` | Пацверджаная загрузка і паўторная праверка файлаў у закрытым каталогу. |
| `python3 -B docs/tools/prepare-observer-dem.py --receipt STAGING_JSON --sha256 STAGING_SHA256 --rasters PRIVATE_DIRECTORY --output NEW_PRIVATE_DIRECTORY` | Падрыхтоўка правераных вокнаў DEM афлайн; патрабуе rasterio. |
| `php system/cli/geodata-catalog.php normalize-observer-dem PREPARED_JSON PREPARED_SHA256 GEOID_JSON GEOID_SHA256 PRIVATE_OUTPUT_JSON` | Прывядзенне вышынь да эліпсоіда па правераным геоідзе; толькі кандыдат. |
| `php system/cli/init-site.php NAME EMAIL HTTPS_ORIGIN [SECTIONS_JSON]` | Чыстае ўсталяванне; пароль праз stdin. |
| `php system/cli/admin-login-path.php` | Паказаць шлях уваходу ўладальніка. |
| `php system/cli/admin-password.php` | Лакальная змена пароля ўладальніка праз stdin. |
| `php system/cli/database-update.php check` | Схема, FK і цэласнасць БД. |
| `php system/cli/database-update.php optimize MAX_LOAD_1M` | Аптымізацыя пры дапушчальнай нагрузцы. |
| `php system/cli/database-update.php plan` | Чытаць план схемы. |
| `php system/cli/database-update.php apply PLAN_ID --offline` | Праверанае сумяшчальнае абнаўленне; спыніць запіс. |
| `php system/cli/database-update.php verify CHECKPOINT_ID` | Праверыць кантрольную кропку БД. |
| `php system/cli/database-update.php stage CHECKPOINT_ID NEW_DIRECTORY` | Падрыхтаваць толькі БД, без пераключэння. |
| `php system/cli/content-backup.php daily` | Копія паводле палітыкі. |
| `php system/cli/content-backup.php create [articles,images,files,trash]` | Копія катэгорый або паводле палітыкі. |
| `php system/cli/content-backup.php create-full --offline` | Поўны ўзгоднены архіў пры спыненым запісе. |
| `php system/cli/content-backup.php catalog` | Пералік абласцей выбарачнай копіі. |
| `php system/cli/content-backup.php select SCOPE [SCOPE ...]` | Выгрузіць выбраныя вобласці. |
| `php system/cli/content-backup.php preview ZIP` | Праверыць залежнасці выбарачнага архіва. |
| `php system/cli/content-backup.php verify ZIP` | Праверыць вопіс архіва. |
| `php system/cli/content-backup.php restore ZIP NEW_NAME` | Распакоўка ў новы закрыты каталог. |
| `php system/cli/content-backup.php restore-full ARCHIVE_ID NEW_NAME` | Падрыхтаваць поўнае адноўленае дрэва. |
| `php system/cli/content-backup.php merge-plan BASE_ID SELECTION_ID --same-site` | План insert-only зліцця таго ж сайта. |
| `php system/cli/content-backup.php merge-stage BASE_ID SELECTION_ID PLAN_ID NEW_NAME --same-site` | Падрыхтаваць праверанае зліццё асобна. |
| `php system/cli/content-backup.php verify-stage NEW_NAME` | Праверыць падрыхтаванае аднаўленне. |
| `php system/cli/recover-ownership.php list` | Пералік архіўных рэсурсаў для аднаўлення. |
| `php system/cli/recover-ownership.php project ID REVISION ACCOUNT_ID --confirm-retained-acl` | Аднавіць валоданне праектам з ACL. |
| `php system/cli/recover-ownership.php workspace ID REVISION ACCOUNT_ID --confirm-retained-acl` | Аднавіць валоданне файламі з ACL. |
| `php system/cli/scheduler.php run [SECONDS]` | Выканаць дазволеныя задачы ў бюджэце часу. |
| `php system/cli/scheduler.php system-list` | Пералік сістэмных раскладаў і рэвізій. |
| `php system/cli/scheduler.php system-set OP PERIOD REVISION` | Наладзіць сістэмны інтэрвал па рэвізіі. |
| `php system/cli/scheduler.php system-pause OP REVISION` | Прыпыніць расклад па рэвізіі. |
| `php system/cli/scheduler.php pending [AGE]` | Праверыць незавершаныя знешнія спробы. |
| `php system/cli/diagnostics.php` | Запісаць чарговы здымак ядра. |
| `php system/cli/diagnostics.php source-checks` | Сінтаксіс PHP/JS і дыягностыка кода. |
| `php system/cli/diagnostics.php source-baseline TRUSTED_MANIFEST` | Зарэгістраваць правераны давераны вопіс. |
| `php system/cli/image-cache.php [--status/--build/--clear/--prune]` | Варыянты выяў: стан/зборка/ачыстка; арыгіналы захоўваюцца. |
| `php system/cli/search-pdf.php [--status/--build/--clear/--prune]` | Стан/зборка/ачыстка PDF-індэкса. |

## Модулі: пакеты і каманды

| Каманда | Выкарыстанне |
|---|---|
| `php system/cli/module-package.php review ZIP` | Праверыць модуль без выканання кода. |
| `php system/cli/module-package.php apply ZIP SHA256 [--offline]` | Прымяніць правераны замацаваны пакет, актываваць асобна. |
| `php system/cli/module-package.php pending` | Пералік перарваных аперацый пакетаў. |
| `php system/cli/module-package.php recover ID` | Аднавіць транзакцыю пакета. |
| `php system/cli/vendor-package.php review ZIP` | Толькі праверка vendor, не ўсталяванне. |
| `php system/cli/news-digest.php` | Яўны збор/адбор/чарнавік агульным worker, без аўтапублікацыі. |
| `php system/cli/telegram-digest.php [status/connect/disconnect/remove/disable-local]` | Дзеянне падключэння бота дайджэста; спачатку стан. |

## Шаблоны: праверка і падрыхтоўка

| Каманда | Выкарыстанне |
|---|---|
| `php docs/tools/theme-review.php < REVIEW_JSON` | Праверыць review тэмы па давераным кодзе. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON` | Прагляд кандыдата тэмы і digest пацвярджэння. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON --stage NEW_DIRECTORY --confirm SHA256` | Падрыхтаваць правераны кандыдат асобна. |
| `python3 -B docs/tools/theme-stage.py --rollback REVIEW_DIRECTORY` | Прагляд зваротнага кандыдата; staging з пацвярджэннем. |

## Зыходнікі і прыёмка

| Каманда | Выкарыстанне |
|---|---|
| `python3 -B system/cli/package-site.py . --tree` | Праверыць дакладны вопіс кода. |
| `python3 -B system/cli/package-site.py SOURCE_ZIP --install --development --output INSTALL_ZIP` | Сабраць правераны ZIP распрацоўкі, не рэліз. |
| `python3 -B docs/tools/production-build.py NEW_PRIVATE_DIRECTORY` | Сабраць асобны кампактны кандыдат без усталявання. |
| `python3 -B docs/tools/check-source-version.py --previous PREVIOUS_BUILD_SHA --current CANDIDATE_SHA` | Зверыць версіі і зборкі пакетаў. |
| `python3 -B docs/tools/acceptance-runtime.py check` | Праверыць фактычнае выпрабавальнае асяроддзе. |
| `python3 -B docs/tools/run-native-gate.py --sha CANDIDATE_SHA --output NEW_DIRECTORY` | Натыўны development/browser gate па-за кодам. |
| `python3 -B tests/index-plans.py --load` | Ізаляваныя SQL-планы і канкурэнтная нагрузка. |
| `python3 -B tests/content-locations.py --native` | Натыўная праверка размяшчэнняў, ACL і SQL. |
| `python3 -B tests/content-source-union.py --native` | Натыўнае аб’яднанне крыніц і бюджэты SQL. |

[Acceptance stand](../acceptance-stand.md) · [Protected updates](../update-agent.md) · [Versioning](../versioning.md) · [Ядро](core.md) · [Модулі](modules.md) · [Шаблоны](templates.md)
