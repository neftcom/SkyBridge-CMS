# CORE-THEME-01 — шаблон единого конструктора

Шаблон не является модулем форума, галереи или публикаций. Запрос, права, состояние, тип, язык, ссылки и CSRF формируются ядром; представление получает только готовую модель. Один тип может размещаться в любых поддерживаемых видах и нескольких независимых блоках. Все встроенные файлы обязательны, проверяются при выборе шаблона; непредусмотренный или отсутствующий обработчик блока не загружает произвольный путь. Для доверенного развёрнутого расширения разрешена форма ext-<id> с каноническим локальным PHP-файлом в blocks/.

| Файл / каталог | Назначение |
|---|---|
| chrome.php, page.php, style.css | Общая рамка страницы, навигация, CSS |
| blocks/core-content.php | Оболочка контента, выбор режима, ссылки лент, статусы |
| blocks/content/list.php, feed.php | Список и лента |
| blocks/content/cards.php, gallery.php | Карточки и галерея |
| blocks/content/forum.php | Список тем, счетчики ответов |
| blocks/content/table.php | Таблица произвольных полей |
| blocks/content/detail.php | Подробное представление записи |
| blocks/content/collection.php, item.php | Общая разметка коллекций и объектов |
| blocks/content/submission.php, discussion.php | Формы и обсуждения с общей моделью прав |
| blocks/component.php, text.php | Составной компонент и текстовый блок |
| blocks/content-attributes.php, content-field-value.php | Типизированные поля, ссылки и изображения |
| blocks/action-fields.php, pagination.php | CSRF/revision, навигация коллекций |
| blocks/chat.php, sitemap.php, unavailable.php | Служебные представления |

Представления не исполняют запросов к БД и не добавляют прав. Для карточек/галерей используется общая адаптивная сетка; выбор ширины, числа колонок, прокрутки, положения картинки и полей остается настройкой размещения. Формы ввода и обсуждения не являются обязательным признаком предметного типа. Отдельный contact layout пока сохраняется как функциональное расширение, замена на типизированный компонент остается в плане.

Приемка: отдельный тест theme-render.php проверяет готовые модели; HTTP/SQL/браузерный gate выполняется отдельно. История веток main согласована: 142bf994 имеет дерево, идентичное общему основанию 95fe6027; merge 7d8dc0fc сохраняет текущий код, behind=0.


### Evidence: 2026-11-28, template and MIT transition pass

- PHP CLI 8.4.24: `tests/theme-render.php --models-only` — PASS (54 checks); `tests/runtime-utilities.php --pure` — PASS (11 checks). Actual template/utility source and test copies were checked against Git blob hashes. PHP lint: 26 files, all PASS.
- These are model-rendering and pure utility tests, not a deployed installation or database integration test. The local runtime has no PDO drivers and no DOM; a full checkout is unavailable. `tests/theme-scenarios.php`, full acceptance, HTTP/browser, load tests and actual ZIP: NOT_RUN.
- MIT-only status remains NOT_APPROVED: exact historical blob matches are absent, but changed or derived source needs manual provenance review or independent replacement. Original license notice retained. Main unchanged; work branch includes main ancestry without restoring historical modules.

CORE-COMPONENT-TREE-01: groups in a flat preorder composition (integer depth, group direction/align/gap; only groups can own children). Current authoring defaults unspecified depth to root, normalized persisted elements explicitly store depth. No nested serialized tree, arbitrary fixed visual depth limit or separate module. Projection emits only ancestors of authorized visible leaves, expands reference buttons in place, keeps root overrides separate from group settings. Editor supports creating groups, moving complete subtrees, nesting into the preceding group, moving out and deleting subtrees; depth display is compact independently of actual depth. Removed 4 MB application-specific input cap; transport/PHP/SQLite and host resources still apply. Integration and browser acceptance remain open until tested.
