# Установочные комплекты SkyBridge CMS

## Текущая сборка разработки — 0.1b.24-dev / 2026120310

[Скачать ZIP](SkyBridge-CMS-0.1b.24-dev.2026120310-folder.zip) для ручной установки (распаковать в каталог `install/`).

- Размер: 1 203 876 байт.
- SHA-256: `833945b6ca9a35898ba80abe3e8bc15ef38013358a98edf6e06baa8ca6bdd174`.
- Исходный кандидат: `ebc58c2389bf8e5a00c2cfb65bb992127eb80787`.
- Предыдущие исправления проверены серверным gate и целевым Chromium-тестом; полный gate этой редакции и HTTPS/внешняя приёмка открыты.
- Схема ядра SQLite 40, AI Chat 3.

## Подписанный канал автоматического обновления

`channel.json` и его подпись относятся к текущей сборке 0.1b.24-dev / 2026120310. Подпись выпуска и независимый подписанный sidecar агента проверены прежними открытыми ключами (поколение 0). Сквозная приёмка автоматического обновления и полный gate текущей редакции ещё открыты.

[Контрольные суммы](SHA256SUMS) · [Инструкция](../docs/settings.md)


## Independent packages (0.2a)

The root retains the published core installer and its existing channel/signature files. `modules/manifest.json` and `vendor/manifest.json` are independent catalogues of published ZIP packages. Each catalog uses format 1, its directory as `kind`, and a `packages` list (empty until real archives are reviewed). Each entry has `id`, `title`, `description`, `purpose`, `version`, `core_api`, `file`, `bytes`, `sha256` and, for vendor packages, `upstream_version` and `license`. Archive names are `<id>-<version>.zip`; the vendor archive includes the original library and its CMS adapter. Publishing an entry requires the exact archive and license review. The catalog is discovery metadata, not installation authorization; keep the independent package digest pin/review. Do not modify the signed core channel when publishing a package.
