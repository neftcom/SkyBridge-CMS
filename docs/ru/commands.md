# Команды — SkyBridge CMS

Выполняйте CLI-команды из корня сайта с полномочиями оператора. Аргументы прописными буквами заменяйте действительными значениями. Не передавайте секреты в аргументах, журналах или Git. Перед offline-операциями остановите веб-службу и других писателей. Сначала проверяйте план, восстановление выполняйте в новый закрытый каталог. Испытания не запускайте на рабочем сайте.

Квадратные скобки обозначают необязательные аргументы; из разделённых слешем вариантов выбирайте один. Для plan/apply БД можно явно указать доверенный каталог через `--update-root DIRECTORY`. Реальный HTTPS и защищённое обновление — по отдельным процедурам ниже. Внутренние команды привилегированного агента и его DB-helper не предназначены для обычной эксплуатации.

## Ядро: установка и обслуживание

| Команда | Применение |
|---|---|
| `php system/cli/runtime-check.php [--full or --release]` | Минимальная, полная или релизная среда. |
| `php system/cli/geodata-catalog.php plan-observer OBSERVER_JSON` | План покрытия рельефа по точке и радиусу, недостающие отсчёты; без загрузки и записи БД. |
| `php system/cli/geodata-catalog.php plan-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256` | План получения недостающих отсчётов по проверенным источникам DEM. |
| `php system/cli/geodata-catalog.php stage-observer-dem OBSERVER_JSON REVIEW_JSON REVIEW_SHA256 PLAN_SHA256 PRIVATE_DIRECTORY` | Подтверждённая загрузка и повторная проверка исходных файлов в закрытом каталоге. |
| `python3 -B docs/tools/prepare-observer-dem.py --receipt STAGING_JSON --sha256 STAGING_SHA256 --rasters PRIVATE_DIRECTORY --output NEW_PRIVATE_DIRECTORY` | Офлайн-подготовка проверенных окон DEM; требует rasterio. |
| `php system/cli/geodata-catalog.php normalize-observer-dem PREPARED_JSON PREPARED_SHA256 GEOID_JSON GEOID_SHA256 PRIVATE_OUTPUT_JSON` | Приведение высот к эллипсоиду по согласованному геоиду; кандидат без установки. |
| `php system/cli/init-site.php NAME EMAIL HTTPS_ORIGIN [SECTIONS_JSON]` | Чистая установка; пароль через stdin. |
| `php system/cli/admin-login-path.php` | Узнать путь входа владельца. |
| `php system/cli/admin-password.php` | Локальная смена пароля владельца, stdin. |
| `php system/cli/database-update.php check` | Схема, FK и целостность БД. |
| `php system/cli/database-update.php optimize MAX_LOAD_1M` | Оптимизация при допустимой нагрузке. |
| `php system/cli/database-update.php plan` | Чтение плана без миграции. |
| `php system/cli/database-update.php apply PLAN_ID --offline` | Проверенное совместимое обновление; остановить писателей. |
| `php system/cli/database-update.php verify CHECKPOINT_ID` | Проверить контрольную точку БД. |
| `php system/cli/database-update.php stage CHECKPOINT_ID NEW_DIRECTORY` | Подготовить только БД, без переключения. |
| `php system/cli/content-backup.php daily` | Копия по действующей политике. |
| `php system/cli/content-backup.php create [articles,images,files,trash]` | Копия выбранных категорий или по политике. |
| `php system/cli/content-backup.php create-full --offline` | Полный согласованный архив при остановленных писателях. |
| `php system/cli/content-backup.php catalog` | Перечислить области выборочной копии. |
| `php system/cli/content-backup.php select SCOPE [SCOPE ...]` | Выгрузить явно выбранные области. |
| `php system/cli/content-backup.php preview ZIP` | Предпросмотр зависимостей выборочного архива. |
| `php system/cli/content-backup.php verify ZIP` | Сверить опись архива. |
| `php system/cli/content-backup.php restore ZIP NEW_NAME` | Распаковать в новый проверяемый закрытый каталог. |
| `php system/cli/content-backup.php restore-full ARCHIVE_ID NEW_NAME` | Подготовить полное восстановленное дерево. |
| `php system/cli/content-backup.php merge-plan BASE_ID SELECTION_ID --same-site` | План выборочного insert-only слияния того же сайта. |
| `php system/cli/content-backup.php merge-stage BASE_ID SELECTION_ID PLAN_ID NEW_NAME --same-site` | Подготовить согласованное слияние в новом дереве. |
| `php system/cli/content-backup.php verify-stage NEW_NAME` | Проверить подготовленное восстановление. |
| `php system/cli/recover-ownership.php list` | Список архивированных ресурсов для восстановления владения. |
| `php system/cli/recover-ownership.php project ID REVISION ACCOUNT_ID --confirm-retained-acl` | Восстановить владение проектом с сохранением ACL. |
| `php system/cli/recover-ownership.php workspace ID REVISION ACCOUNT_ID --confirm-retained-acl` | Восстановить владение файловым архивом с ACL. |
| `php system/cli/scheduler.php run [SECONDS]` | Выполнить разрешённые задачи в бюджете времени. |
| `php system/cli/scheduler.php system-list` | Список системных расписаний и ревизий. |
| `php system/cli/scheduler.php system-set OP PERIOD REVISION` | Настроить системный интервал по ревизии. |
| `php system/cli/scheduler.php system-pause OP REVISION` | Приостановить расписание по ревизии. |
| `php system/cli/scheduler.php pending [AGE]` | Сверить незавершённые внешние попытки. |
| `php system/cli/diagnostics.php` | Записать очередной снимок ядра. |
| `php system/cli/diagnostics.php source-checks` | Синтаксис PHP/JS и диагностика исходников. |
| `php system/cli/diagnostics.php source-baseline TRUSTED_MANIFEST` | Зарегистрировать проверенную доверенную опись. |
| `php system/cli/image-cache.php [--status/--build/--clear/--prune]` | Варианты изображений: статус/сборка/очистка; оригиналы сохраняются. |
| `php system/cli/search-pdf.php [--status/--build/--clear/--prune]` | Статус/сборка/очистка PDF-индекса. |

## Модули: пакеты и прикладные команды

| Команда | Применение |
|---|---|
| `php system/cli/module-package.php review ZIP` | Проверить модуль без исполнения кода. |
| `php system/cli/module-package.php apply ZIP SHA256 [--offline]` | Применить проверенный закреплённый пакет, включить отдельно. |
| `php system/cli/module-package.php pending` | Незавершённые операции пакетов. |
| `php system/cli/module-package.php recover ID` | Восстановить транзакцию пакета. |
| `php system/cli/vendor-package.php review ZIP` | Только проверка vendor, не установка. |
| `php system/cli/news-digest.php` | Явный сбор/отбор/черновик общим worker, без автопубликации. |
| `php system/cli/telegram-digest.php [status/connect/disconnect/remove/disable-local]` | Действие подключения бота дайджеста; сначала статус. |

## Шаблоны: проверка и подготовка

| Команда | Применение |
|---|---|
| `php docs/tools/theme-review.php < REVIEW_JSON` | Проверить review черновика темы по доверенным исходникам. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON` | Просмотреть кандидат темы и digest подтверждения. |
| `python3 -B docs/tools/theme-stage.py REVIEW_JSON --stage NEW_DIRECTORY --confirm SHA256` | Подготовить подтверждённый кандидат отдельно. |
| `python3 -B docs/tools/theme-stage.py --rollback REVIEW_DIRECTORY` | Просмотреть обратный кандидат; staging только с подтверждением. |

## Проверка исходников и приёмка

| Команда | Применение |
|---|---|
| `python3 -B system/cli/package-site.py . --tree` | Проверить точную опись исходников. |
| `python3 -B system/cli/package-site.py SOURCE_ZIP --install --development --output INSTALL_ZIP` | Собрать проверенный ZIP разработки, не релиз. |
| `python3 -B docs/tools/production-build.py NEW_PRIVATE_DIRECTORY` | Собрать отдельный компактный кандидат без установки. |
| `python3 -B docs/tools/check-source-version.py --previous PREVIOUS_BUILD_SHA --current CANDIDATE_SHA` | Сверить версии и сборки пакетов. |
| `python3 -B docs/tools/acceptance-runtime.py check` | Проверить фактическую испытательную среду. |
| `python3 -B docs/tools/run-native-gate.py --sha CANDIDATE_SHA --output NEW_DIRECTORY` | Полный нативный development/browser gate вне исходников. |
| `python3 -B tests/index-plans.py --load` | Изолированные планы SQL и конкурентная нагрузка. |
| `python3 -B tests/content-locations.py --native` | Нативная проверка размещений, ACL и SQL. |
| `python3 -B tests/content-source-union.py --native` | Нативное объединение источников и бюджеты SQL. |

[Acceptance stand](../acceptance-stand.md) · [Protected updates](../update-agent.md) · [Versioning](../versioning.md) · [Ядро](core.md) · [Модули](modules.md) · [Шаблоны](templates.md)
