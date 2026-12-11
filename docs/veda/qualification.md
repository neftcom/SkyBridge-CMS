# Проверка поставки Veda

На чистой копии конкретного commit CMS, без checkout Veda и доступа к
его репозиторию, выполните:

```sh
python3 -B system/cli/package-site.py . --tree --check-install
python3 -B tests/common-edition-contract.py
python3 -B tests/veda-vendor-offline.py
python3 -B tests/veda-renderer-staging.py
node tests/vendor-localization.mjs
node tests/visualizer-vendor-links.mjs
php tests/veda-setup-contract.php
php tests/veda-module-astrology.php
python3 -B tests/veda-install-matrix.py
```

Матрица создаёт пустую установку для каждого сценария. `--case components` проверяет выбор и зависимости компонентов. Языковые сценарии `ru`, `en`, `de`, `fr`, `it`, `be` и `sa` проверяют применение шаблона и итоговой конфигурации. Один сценарий можно повторить, например, с `--case sa`. [Перечень сценариев](../../tests/veda-install-matrix.py).

Тест подготовки рендереров использует временную копию, проверяет
отсутствие допуска до подготовки, отказ при неверном build, отсутствие
частично опубликованных ресурсов при ошибке, повторный отказ при попытке
перезаписать готовые ресурсы, контроль SHA-256 и отклонение повреждённого
или отсутствующего файла. Он не заменяет браузерную проверку WebGL,
CSP, переключения языка и доступности реальных контролов.

При наличии квалифицированного Chromium и Playwright выполняйте также:

```sh
python3 -B tests/veda-renderer-browser.py
```

Браузерный сценарий подготавливает локальные ресурсы и проверяет рабочую область. Проверку физической точности провайдера и испытания на выделенном HTTPS-сайте выполняют отдельно. [Сценарий визуализатора](../../tests/veda-renderer-browser.py).

Для реальных расчётов отдельно подготовьте зафиксированную в
`system/core/service-blocks/astronomy/provider-pin.json` библиотеку
эфемерид из её собственного разрешённого источника:

```sh
python3 -B docs/tools/prepare-astro-provider.py /path/to/pinned-upstream /path/to/reviewed-provider
php tests/astro-calculations-provider.php /path/to/reviewed-provider
```

Это испытание кандидата, а не разрешение на распространение или
промышленное использование. Канонический путь провайдера на отдельном
квалификационном стенде дополнительно проверяет типизированные операции
Astronomy и их взаимодействие с самостоятельным тематическим блоком Astrology.
Независимые эталонные сравнения выполняются по
[протоколу](astro-reference-protocol.md). Отсутствие проверенного
провайдера или эталона оставляет соответствующую квалификацию незавершённой.

## Проверка полного установочного ZIP

Для повторной проверки готового полного ZIP укажите его путь и SHA-256 из отдельной записи о сборке. Четыре изолированные установки проверяют публичную карту, локальный справочник, краткую и расширенную трактовки ИИ. Для этого тест поднимает совместимый HTTP-провайдер на интерфейсе обратной связи и использует PHP с расширением cURL. Проверяются доступ гостя, неизвестная ссылка в ответе и отзыв разрешения во время запроса. Серверный набор использует визуализаторы и эфемериды самого ZIP; для браузерной проверки нужен Chromium из конфигурации тестов.

```sh
for method in horary natal prashna jyotish; do
    python3 -B tests/astro-horary-standalone.py "$archive" "$method" --sha256 "$digest" || exit 1
done
python3 -B tests/postgresql-clean-install.py --clean-zip "$archive" --sha256 "$digest" \
    --php "$pg_php" --bindir "$pg_bindir" --sqlite-php "$sqlite_php" --browser
```
Задайте `archive` и `digest` по проверяемому пакету, `pg_php` и `sqlite_php` — пути к PHP с соответствующими драйверами, `pg_bindir` — каталог программ PostgreSQL. Для серверной квалификации и переключения виртуального хоста следуйте [инструкции тестовой установки](test-installation.md). Общий порядок приёмки описан в [руководстве стенда CMS](../acceptance-stand.md).
