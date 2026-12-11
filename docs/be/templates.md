# Шаблоны — SkyBridge CMS

## Выбар і распрацоўка шаблону

`templates/base-minimal/` — нейтральная тэма, не модуль. Рэестр `templates/themes.json`, кантракт `system/core/theme-contract.php`. Капіруйце ў асобным checkout пад новым ID, зарэгіструйце і захавайце абавязковыя файлы, віды і кампаненты `template.json`. `files` звязвае шляхі, віды і палі; `variants`, `variant_files` — формы; `presentation-functions.json` — агульны каталог. `common/chrome.php` рамка, `site/page.php` старонка, `site/search.php` пошук, `account/` кабінет, `blocks/` віды, `components/` палі/медыя, `style.css` афармленне. Файлы модуля ў `templates/<theme>/modules/<id>/`. Без уласных SQL і выдачы правоў у шаблоне; дазволеныя мадэлі, бяспечны HTML/URL/атрыбуты, CSRF.

## Рэдактар і прымяненне

У структуры выберыце від, палі, кампаноўку, варыянт, парадак, пагінацыю і рэжымы. Капіруйце афармленне па правераных UID/токене без змены даных і ACL. Рэдактар тэмы: закрыты чарнавік, рэвізія/хэш, параўнанне і перадпрагляд асобна ад сайта. Захоўвайце поўны набор locales і сталыя пазіцыі ids.json. Экспарт review, праверка theme-review.php і theme-stage.py, асобны кандыдат і шлях вяртання. Без аўтаматычнай замены рабочай тэмы. Правярайце ўсе віды, формы, профілі, мовы, станы модуляў і памеры 800×480, 1024×600, 1280×800, 360×800. Строгая CSP/Trusted Types, поўны візуальны рэдактар і HTTPS-прыёмка запланаваныя. Гл. [англійскі даведнік](../en/templates.md).

## Актуальныя кампаненты

| Кампанент |
|---|
| components/astrology-aspect-picker.php |
| components/birth-chart-form.php |
| components/birth-chart-history.php |
| components/field-control.php |
| components/file-upload.php |
| components/media-picker.php |
| components/photo-dialog.php |
| components/typed-form-fields.php |
| components/wysiwyg.php |
| components/icons/avatar-neutral.svg |
| components/icons/channels.svg |
| components/icons/play.svg |
| components/icons/site.svg |

| Калекцыя | Падрабязны выгляд |
|---|---|
| `list` | `article-detail` |
| `cards` | `catalog-detail` |
| `table` | `record-detail` |
| `feed` | `article-detail` |
| `forum` | `forum-topic` |
| `gallery` | `gallery-photo` |
| `blog` | `article-detail` |
| `directory` | `catalog-detail` |
| `documents` | `record-detail` |
| `catalog` | `catalog-detail` |
| `agenda` | `event-detail` |

[Каманды](commands.md) · [Presentation catalogue](../../system/core/presentation-functions.json) · [Theme manifest](../../templates/base-minimal/template.json) · [Development plan](../development-plan.md)

## Маніфест усталявання і лакалізацыя

Адзіны `template.json` змяшчае афармленне і профіль усталявання фармату 2. Ядро правярае дакладныя версіі тэматычных блокаў, мінімальныя версіі модуляў, уключэнне, унікальнасць адрасоў і поўныя пераклады на шэсць моў. Лакалізаваныя палі размяшчэння яўна дазваляюцца модулем у `setup_localized_fields`; тэхнічныя налады і ідэнтыфікатары рэсурсаў не змяняюцца. Подпісы файлаў выкарыстоўваюць слоўнік абранага шаблона. Змены дзейнага сайта патрабуюць праверкі і яўнага пацвярджэння.
