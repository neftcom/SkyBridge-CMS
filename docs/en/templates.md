# Templates — SkyBridge CMS

## Select and create a theme

The neutral theme is `templates/base-minimal/`; it is not a module. The registry is `templates/themes.json` and the contract is `system/core/theme-contract.php`. To develop a theme, work in a separate clean checkout, copy the neutral theme under a distinct safe ID, register it in the theme catalogue and retain every required file/view/component from its `template.json`. The manifest's `files` maps relative file paths to label, directly rendered views, output fields and dependent views; `variants` and `variant_files` map supported block forms. Use current `presentation-functions.json`, not an independent list of permissions or fields. Verify contract and renderer before selection. Live theme switching/rollback is a qualification item, not an unrestricted code editor.

`common/chrome.php` owns the frame, head, header, menu and footer; `site/page.php` renders prepared page content; `site/search.php` search; `account/` contains login, profile, projects, content management and workspace screens; `style.css` and local JS control presentation only. `blocks/core-content.php` dispatches collections/detail; `blocks/common/` supplies row/card/table/detail/forms/filters/discussion parts; forum and gallery have specialized views. `blocks/selection.php` and its variants show authorized materials/replies/images from ordered sources, deduplicated by actual object ID; first permitted source controls the link. Modules own template files under `modules/<id>/` inside the theme, declared in the module's manifest. Core-owned theme components remain in the active theme's components directory. `templates/admin/` owns administration and shared trusted editor assets. Do not query arbitrary SQL or grant access from templates; escape text/attributes, use validated HTML and URL helpers, and preserve server action fields and CSRF. Core render plan supplies typed views, live permissions and local policies; hidden features do not leak through alternative UI or exports.

## Contextual editor and application

In the owner structure settings choose view, fields, layout, variant, order/pagination and effective function modes. Copy another structure's appearance only through the reviewed UID+revision token: no source/type/ACL/content overwrite. Use contextual theme editor, file tree, exact theme/file ID, private draft and revision/hash check; compare current vs proposed code with line numbers, independent/synchronized scroll and read-only review. Local preview and reviewed candidate are separate from active site. Locale edits cover the complete related positional bundle (ids.json and supported text files), stable IDs and exact language slots; add new IDs consistently, not reorder keys. The common browser code-view provides built-in highlighting/diff and optional trusted vendor adapter; output never executes user code. Export a reviewed draft, use `docs/tools/theme-review.php` and `theme-stage.py` (see commands), verify hashes, PHP/JS syntax, template contract, locale, all views, HTML/forms and real browser. Prepare verified reversal as a separate tree. Do not deploy the preview automatically or edit live source via an unvalidated draft.

## Required presentation

Support the four presets and their authorized collection/detail, full pages, field controls, search, login/account, module and unavailable states. Forum directory is unpaginated, topics and replies have their own pagination; gallery original and neighbor navigation follows selection. Responsive tables keep values associated with labels; consistent SVG icons, tab/navigation and keyboard/focus. Test 800×480, 1024×600, 1280×800 and 360×800, all six locales, active/disabled/absent modules and denied actions. No mandatory external assets or new data model in the theme. Planned: strict CSP/Trusted Types across all surfaces, complete visual composition/interactive layout, real vendor and full HTTPS qualification (see plan).

## Current component catalogue

| Component |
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

| Collection | Detail |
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

[Commands](commands.md) · [Presentation catalogue](../../system/core/presentation-functions.json) · [Theme manifest](../../templates/base-minimal/template.json) · [Development plan](../development-plan.md)

## Setup manifest and localization

The single `template.json` contains presentation and the format-2 setup recipe. The core validates exact thematic block pins, minimum module versions, activation, distinct routes and complete translations in all six core languages. Localized placement values must be explicitly permitted by the module's `setup_localized_fields`; they cannot change technical settings or keyed resource identifiers. Template file captions use the selected theme dictionary. Review and explicitly confirm setup changes before applying them to an existing site.
