# Изолированный стенд приёмки CMS

Рабочая модель 0.2a.3-dev, схема 60. Нативная приёмка текущего исходника, HTTP/HTTPS, браузер и восстановление остаются открытыми. Состояние работ — [development-plan.md](development-plan.md). Не переносить результаты между SHA.

## Получение точного кандидата

Использовать отдельную непривилегированную учётную запись и новый checkout. Зафиксировать полный SHA кандидата из GitHub, не отключать TLS/SSH-проверки.

```sh
CANDIDATE_SHA=ПОЛНЫЙ_SHA_КАНДИДАТА
git init -q
git fetch --depth=1 https://github.com/neftcom/SkyBridge-CMS.git "$CANDIDATE_SHA"
git checkout --detach FETCH_HEAD
test "$(git rev-parse HEAD)" = "$CANDIDATE_SHA"
python3 -B system/cli/package-site.py . --tree
```

Повторно использовать установленный CLI, не пересобирать и не заменять PHP/SQLite без отрицательной диагностики. На стенде trunk-twin предусмотрен путь PHP: `/opt/skybridge-cms/php-8.4.28/bin/php`. Под испытательной учётной записью `cms-acceptance` использовать PATH с этим каталогом; при повторной проверке выполнить `command -v php`, `php --ini`, `php -v` и фактическую версию библиотеки PDO:

```sh
php -r 'echo PHP_BINARY,PHP_EOL,PHP_VERSION,PHP_EOL,(new PDO("sqlite::memory:"))->query("SELECT sqlite_version()")->fetchColumn(),PHP_EOL;'
php system/cli/runtime-check.php --release
```

Если системный PHP отличается от испытательного, использовать фактически установленный private prefix (`--prefix /путь/к/runtime`) либо настроенный оператором PATH. Проверка и запуск должны происходить в одном окружении. Не использовать вывод sqlite3 CLI как доказательство версии PDO.

## Единый запуск приёмки

При наличии целевой среды повторно использовать её после проверки. Node.js >=22, отдельная Python venv с Playwright и Chromium, параметр `CMS_TEST_CHROMIUM=managed` либо абсолютный путь к браузеру; не запускать браузер от root.

```sh
export PATH="/opt/skybridge-cms/php-8.4.28/bin:$PATH"
export CMS_TEST_CHROMIUM=managed
# Только если оператор подтвердил наличие этой библиотеки на стенде:
export CMS_TEST_SQLITE_LIB_DIR=/opt/skybridge-cms/sqlite-3.54.1/lib
python3 -B docs/tools/acceptance-runtime.py check
python3 -B tests/browser_runtime.py
python3 -B docs/tools/run-native-gate.py --sha "$(git rev-parse HEAD)" --output /private/new-result
```

Python должен использовать SQLite не ниже 3.54.1, независимо от версии PDO. На trunk-twin установлена частная библиотека по указанному пути; Python 3.12 из испытательной venv без выбора библиотеки использовал 3.45.1. `check` показывает фактический `python_sqlite`, а `run` передаёт `LD_LIBRARY_PATH` дочерним процессам при явном выборе `CMS_TEST_SQLITE_LIB_DIR`. Не заменять системные библиотеки. В командном блоке использовать Python из проверенной venv Playwright (на данном стенде `/opt/skybridge-cms/acceptance-tools/playwright-1.65.3/bin/python`); Node.js выбирается через PATH. При systemd-run передать те же переменные окружения, что и при проверке.

Последний аргумент — новый каталог вне исходников; родитель должен существовать и принадлежать испытательной учётной записи. Для systemd-run передавать Python и имя launcher напрямую, без оболочки с PIPESTATUS. В новом каталоге сохраняются gate.log, report.json (если gate успел его записать), receipt.json с source_sha/build/exit/log_sha256/report_sha256. Прежние отчёты не перезаписываются. Не принимать выход 0 при противоречивом/отсутствующем отчёте. Команда является gate разработки, HTTPS и живые интеграции остаются отдельными.

## Подготовка

Используйте отдельную Linux VM или непривилегированную тестовую учетную запись и чистый исходный комплект с проверяемой описью. Не запускайте сценарии на рабочем сайте. Системный PHP не заменяется; средство сборки устанавливает CLI и SQLite в новый каталог пользователя. Web-SAPI/Apache HTTPS проверяются отдельно.

Если подходящий PHP уже установлен, из корня исходного комплекта:

```sh
python3 -B docs/tools/acceptance-runtime.py check
```

Контроль использует действующую политику CMS `runtime-check.php --release`, реальный PDO, требуемые расширения, GD/WebP, SQLite3::backup для восстановления миграций, PCNTL для испытаний, Node.js, pdftotext и непривилегированную учетную запись. Отсутствие готовности сохраняет ненулевой код выхода.

Если целевого CLI нет, администратор **отдельной испытательной машины** должен заранее подготовить компилятор, make, pkg-config, bison, re2c и development-пакеты библиотек libxml2, zlib, cURL с TLS, libzip, oniguruma, PNG, JPEG, WebP; также Python с tarfile.data_filter, Node.js и pdftotext. Для Debian/Ubuntu перечень пакетов обычно: build-essential pkg-config bison re2c libxml2-dev zlib1g-dev libcurl4-openssl-dev libzip-dev libonig-dev libpng-dev libjpeg-dev libwebp-dev nodejs poppler-utils. Установка пакетов ОС выполняется вне этого инструмента и только на стенде.

Из официальных источников [PHP](https://www.php.net/releases/8_4_28.php) и [SQLite](https://sqlite.org/download.html) получите два файла:

| Архив | Контроль |
|---|---|
| php-8.4.28.tar.xz | SHA-256 `0c8ec360e5dd8154f270b2fd50cd44ecc824e6ee39c85f911312b80d4daecd72` |
| sqlite-autoconf-3540100.tar.gz | SHA3-256 `b6ced585c750916b1052667239a12c25a7ff34e7f06e1e6e01ecb0427657d9c4` |

Скопируйте их в `$HOME/cms-source-archives`. Сборка (не root, новый каталог, без sudo):

```sh
python3 -B docs/tools/acceptance-runtime.py build \
  --archives "$HOME/cms-source-archives" \
  --work "$HOME/cms-acceptance-build"
python3 -B docs/tools/acceptance-runtime.py check \
  --prefix "$HOME/cms-acceptance-build/runtime"
```

Проверяются фактические версии PHP, SQLite в PDO и SQLite в испытательном интерпретаторе Python. Ошибка компиляции, хеша, версии или предпосылки останавливает сборку. Не подменяйте системный SQLite и не ослабляйте минимум версии. Безопасные границы инструмента и фактическую серверную среду проверять перед запуском. Приведённые пути сборки — воспроизводимый пример, а не утверждение о фактическом пути на trunk-twin.

## Повторное испытание

На готовом стенде, из чистого исходного комплекта, с новым путем отчета вне дерева:

```sh
python3 -B docs/tools/acceptance-runtime.py run \
  --prefix "$HOME/cms-acceptance-build/runtime" \
  --development --browser \
  --report "$HOME/cms-acceptance-result.json" \
  > "$HOME/cms-acceptance-result.log" 2>&1
```

Если системный PHP уже прошел check, опустите `--prefix`. Данный запуск проверяет функциональность, нативные PDO-операции, конкурентную нагрузку, установщик и браузерные фикстуры. `--development` не является полной приёмкой выпуска. Для итоговой приемки нужен отдельный инициализированный HTTPS-стенд: убрать `--development`, указать `--https-origin` с адресом тестового сайта и выполнить отдельные авторизованные сценарии. Не считать CLI-приемку доказательством работы Apache, сертификата или браузерных интеграций.

Новый JSON содержит только статусы и имена этапов; полный журнал сохранен отдельно. FAIL и BLOCKED остаются ненулевым результатом. Перед повтором выбирайте новые имена файлов отчета и журнала. Полная приемка не закрывается только по успешной подготовке среды.


## Обязательные сценарии

Чистая установка из полной DDL, отказы несовместимых схем, независимые модули/vendor, профиль среды, права и отзыв, авторизация, четыре профиля конструктора, многократное размещение, редакторы, локали, медиа, история и версии, архив/restore, задания и подписки, публичные адреса, полный HTTP-профиль, подписанное обновление и откат. Использовать текущие `tests/acceptance-generic.py`, `tests/deployment-http.py`, `docs/tools/run-native-gate.py`; сверять фактический состав gate и условия запуска, а не старые отчёты. Выборочная диагностика не заменяет полную приёмку.

Результаты хранить вне репозитория в отчёте с полным SHA, SHA-256 испытанного комплекта, версиями среды и именами сценариев. FAIL, BLOCKED и NOT_RUN обязательного сценария не закрывают приёмку.
