# Presentation blocks and template reference

The core constructs authorized typed view models; the active theme renders them. A displayed block is not a technical computation block. Each placement has independent identity, settings, visibility and actions. Templates do not authorize actions or run arbitrary SQL. The [presentation catalogue](../system/core/presentation-functions.json) and each theme's `template.json` are authoritative.

## Collection and detail views

| Collection | Detail | Data features | Default order |
|---|---|---|---|
| `list` | `article-detail` | `thumbnail` | configured |
| `cards` | `catalog-detail` | `visual`, `thumbnail`, `fields` | configured |
| `table` | `record-detail` | `fields`, `table_columns` | configured |
| `feed` | `article-detail` | `visual`, `thumbnail`, `fields` | configured |
| `forum` | `forum-topic` | `nested_groups`, `discussion_stats`, `local_detail`, `section_instances` | activity |
| `gallery` | `gallery-photo` | `visual`, `thumbnail`, `local_detail`, `ordinal` | position |
| `blog` | `article-detail` | `visual`, `thumbnail`, `discussion_count` | configured |
| `directory` | `catalog-detail` | `visual`, `thumbnail`, `fields` | configured |
| `documents` | `record-detail` | `fields` | configured |
| `catalog` | `catalog-detail` | `visual`, `thumbnail`, `fields` | configured |
| `agenda` | `event-detail` | `fields`, `event_date`, `local_detail` | configured |

## Output functions

| Function | Scope | Template member | Condition / capability |
|---|---|---|---|
| `filters` | both | `blocks/common/filters.php` | context policy |
| `feed_links` | collection | `blocks/common/feed-links.php` | context policy; `feed` |
| `submission` | collection | `blocks/common/submission.php` | context policy; `submit` |
| `discussion` | detail | `blocks/common/discussion.php` | context policy; `comments` |
| `neighbors` | detail | `blocks/common/neighbors.php` | `gallery` |
| `pagination` | collection | `blocks/pagination.php` | context policy |

## Displayed data fields

| Field | Label key | Control | Context |
|---|---|---|---|
| `title` | `title` | — | any |
| `summary` | `description` | `show_summary` | any |
| `type` | `content_types` | `show_type` | `table` |
| `date` | `material_date` | `show_date` | `feed`, `blog`, `forum`, `documents` |
| `author` | `content_author` | `show_author` | `feed`, `blog`, `forum`, `documents` |
| `image` | `content_image_field` | — | image |
| `body` | `body` | — | detail |
| `event_date` | `content_event_date` | — | agenda |
| `replies` | `content_replies` | — | forum_discussion |
| `fields` | `material_fields` | — | attributes |

## Core block variants

| Block | Variants | Purpose |
|---|---|---|
| `navigation` | `list`, `nav_tree`, `nav_dropdown`, `levels`, `children` | Site navigation and hierarchy. |
| `text` | `normal`, `compact`, `aside` | Authored text and callouts. |
| `core-content` | `normal`, `compact` | Authorized collection and detail content. |
| `chat` | `normal`, `compact` | Messages, search and composition. |
| `pagination` | `numbers`, `compact` | Page controls. |
| `header-search` | `menu`, `field`, `disclosure` | Site search entry. |
| `section-directory` | `cards`, `list`, `table` | Authorized section directory. |
| `page-tabs` | `tabs`, `disclosure`, `vertical` | Navigation between page tabs. |
| `breadcrumbs` | `full`, `compact`, `off` | Current hierarchy path. |
| `selection` | `list`, `text`, `images`, `cards` | Ordered authorized source selection. |

## Built-in block function catalogue

| Block | View | Output functions |
|---|---|---|
| `ai-chat` | `chat` | `title`, `notice`, `history`, `pagination`, `compose` |
| `content-blocks` | `text` | `title`, `body` |

The independent module placement functions and account/admin surfaces are listed in the [module reference](modules-reference.md). A module with a public placement can still require an account or a specific permission.

## Template requirements

Each theme is registered in [themes.json](../templates/themes.json) and supplies `template.json` with `schema: sps.theme`, file declarations, named variants, variant-file mappings and the setup recipe. Own localized labels in the theme's positional dictionaries; provide all six languages and the required neutral avatar. The standard view surface includes page chrome, search, login/account, projects, workspaces, collection/detail, input forms, navigation and disabled/unavailable states. Use authorized models, escaped text/attributes, validated HTML and fixed CSRF/action fields. Module-owned views belong under the theme's `modules/<id>/` directory and follow the module manifest.

Setup format 2 declares `core_api`, `core_blocks`, `modules`, `profiles`, `module_pages`, `component_settings`, `product_name`, `home` and `default_locale`. The core validates exact block versions, minimum module versions, activation flags, unique routes and localized setup values. Application is explicit and reviewed; an absent module or dependency must not be bypassed.

| Theme | Setup format | Default locale | Required blocks | Module placements |
|---|---:|---|---|---|
| [base-minimal](../templates/base-minimal/template.json) | 2 | ru | — | none |
| [veda](../templates/veda/template.json) | 2 | ru | `geometry`, `position`, `astronomy`, `astrology` | `/library`, `/astrology` |

The four preset directions (news, forum, gallery, blog) are shared structures. Theme configuration never creates a second core or a new access mechanism.
