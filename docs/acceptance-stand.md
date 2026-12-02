# Изолированный стенд приемки CMS

## Состояние приёмки

Первоначальный общий gate: 39 FAIL и 6 BLOCKED; повторный запуск тех же 45 этапов: 32 FAIL и 13 BLOCKED. Причины: недоступные PDO_SQLITE и функциональные расширения, требования к тестовой учётной записи и среде. Все 45 этапов остаются непринятыми. Доказательства относятся к [1367b00](https://github.com/neftcom/SkyBridge-CMS/commit/1367b007b0f16a9a12c66e428f97c8510e8d12d0). Актуальный статус — [реестр](development-plan.md).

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

Проверяются фактические версии PHP и SQLite, с которой связан PDO. Ошибка компиляции, хеша, версии или предпосылки останавливает сборку. Не подменяйте системный SQLite и не ослабляйте минимум версии. Локально проверены безопасные границы инструмента, но сборка указанных архивов еще не выполнена.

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

### Профили среды после RUNTIME-DEPS-01

Скрипт подготовки стенда по-прежнему требует полный `--release`. В штатной сборке PHP SimpleXML и отдельное расширение OpenSSL выключены; библиотека TLS для libcurl остается. Минимальный запуск распакованного ядра проверяется без параметра, все функции — `--full`. См. [реестр зависимостей](runtime-dependencies.md).
