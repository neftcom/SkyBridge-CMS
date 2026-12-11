# Module reference

The module manager discovers deployment-trusted packages under `modules/<id>/module.json`. This reference describes the installed source catalogue; discovery does not activate a module or grant access. See [module package requirements](module-package-layout.md) and [unified API](core-api-reference.md). The linked manifests are authoritative for complete nested argument and result types.

## Module catalogue

| ID | Version | Storage | Schema | Group | Presentation | Description |
|---|---|---|---:|---|---|---|
| [`ai-chat`](../modules/ai-chat/module.json) | 0.2.0-dev.13 | sql | 6 | ai | Placement, AI, Account | Private AI conversations and account analytics. |
| [`astro-calculations`](../modules/astro-calculations/module.json) | 0.1.0-dev.49 | sql | 1 | services | Admin, Placement, Account | Independent calculation and private chart archive for owner qualification; not a public astrology service. |
| [`astro-calendar`](../modules/astro-calendar/module.json) | 0.1.0-dev.6 | none | 1 | services | Admin | Independent local-time calendar presentation of typed lunar boundary windows; no ephemeris duplication. |
| [`astro-horary`](../modules/astro-horary/module.json) | 0.1.0-dev.12 | none | 1 | services | Placement, AI | Western horary wheel and topic-based reading. |
| [`astro-interpretation`](../modules/astro-interpretation/module.json) | 0.1.0-dev.10 | sql | 1 | ai | Admin | Independent versioned rule evaluation and reviewed AI explanation; no astronomical computation or foreign module reads. |
| [`astro-jyotish`](../modules/astro-jyotish/module.json) | 0.1.0-dev.6 | sql | 1 | services | Placement, AI, Account | Divisional birth charts, dashas, partial Shadbala and private history. |
| [`astro-natal`](../modules/astro-natal/module.json) | 0.1.0-dev.10 | sql | 1 | services | Placement, AI, Account | Western birth chart, private inputs, history and comparison. |
| [`astro-prashna`](../modules/astro-prashna/module.json) | 0.1.0-dev.6 | none | 1 | services | Placement, AI, Account | Indian question chart, D9 and panchang boundaries. |
| [`avatars`](../modules/avatars/module.json) | 0.1.0-dev.6 | records | 1 | community | Admin | Automatic grayscale account avatars. |
| [`contact-inbox`](../modules/contact-inbox/module.json) | 0.1.0-dev.7 | records | 1 | services | Service |  |
| [`feeds`](../modules/feeds/module.json) | 0.2.0-dev.6 | none | 1 | materials | Service | RSS and JSON Feed from a shared public content projection. |
| [`max`](../modules/max/module.json) | 0.2.0-dev.3 | records | 1 | services | Service |  |
| [`news-digest`](../modules/news-digest/module.json) | 0.1.0-dev.10 | records | 1 | materials | Service |  |
| [`payments`](../modules/payments/module.json) | 0.1.0-dev.2 | sql | 1 | services | Admin, Placement, Account | Versioned service tariffs and local unpaid orders. |
| [`site-diagnostics`](../modules/site-diagnostics/module.json) | 0.2.0-dev.10 | none | 1 | analytics | Admin | Extended site diagnostics and export from the common health observation store. |
| [`sitemap`](../modules/sitemap/module.json) | 0.2.0-dev.11 | sql | 1 | indexing | Admin, Placement | HTML/XML sitemap, search engine delivery, IndexNow notifications and operational history. |
| [`telegram`](../modules/telegram/module.json) | 0.2.0-dev.5 | records | 1 | services | Service |  |
| [`text-library`](../modules/text-library/module.json) | 0.1.0-dev.16 | sql | 6 | materials | Admin, Placement | Work catalogue, editions, manuscript witnesses, nested sections and parallel reading of common CMS materials. |
| [`veda`](../modules/veda/module.json) | 0.1.0-dev.51 | none | 1 | services | Admin | Observer-centred spatial presentation and thematic composition; no independent numerical engine. |

## Module requirements and exposed functions

A module owns its domain behavior, data, locales and declared template files. It must use shared authorization, storage, typed operations and event services. No module calls or imports another module directly. Template rendering uses prepared views; administration, account and public placement access are distinct.

### ai-chat

The account tab provides conversations and private AI usage counts over seven days, thirty days and all time. See the [account manifest contract](module-package-layout.md#personal-account-tab).

- Purpose: `standalone`; services: `ai`, `users`, `backups`, `modules`, `search`, `public_addresses`, `site_builder`, `scheduler`, `content_queries`, `events`, `calculations`; required packages: —.
- Permission names: `interact`, `support`; declared write actions: —.
- Capabilities: `ai`, `backup`.
- Consumed operations: `search.evidence` v1, `public_addresses.page` v1, `structures.catalog` v1, `scheduler.metadata` v1, `content.placements.catalog` v1, `content.placement.read` v1, `calculation.evidence` v1, `evidence.read` v1.

### astro-calculations

Independent calculation and private chart archive for owner qualification; not a public astrology service.

- Purpose: `standalone`; services: `database`, `modules`, `security`, `locale`, `backups`, `users`, `pages`, `content_views`, `access`, `geometry`, `position`, `astronomy`, `visualizer`, `astrology`; required packages: —.
- Permission names: `interact`, `candidate_calculate`; declared write actions: `calculate`, `rename`, `delete`, `transit_search`, `lunar_search`, `panchang_search`, `month_search`.
- Capabilities: `presentation`.
- Thematic requirements: `geometry` API 1, minimum 0.1.2; `position` API 1, minimum 0.1.2; `astronomy` API 1, minimum 0.1.14; `astrology` API 1, minimum 0.1.17.
- Consumed operations: `block.position.instant` v1, `block.position.coordinate` v1, `block.position.civil_day` v1, `block.astronomy.identity` v1, `block.astronomy.ephemeris_sample` v1, `block.astronomy.angular_sample` v1, `block.astronomy.solar_altitude` v1, `block.position.utc` v1, `block.astronomy.solar_window` v1, `block.geometry.circular_partition` v1, `block.astronomy.solar_period` v1, `block.geometry.normalize_exact` v1, `block.position.coordinate_exact` v1, `block.astrology.divisions` v1, `block.astrology.longitude_units` v1, `block.astrology.varga_sign` v1, `block.astrology.varga_table` v1, `block.astrology.vimshottari` v1, `block.astrology.yogini` v1, `block.astrology.classical_rules` v1, `block.astrology.compound_relation` v1, `block.astrology.varga_dignities` v1, `block.astrology.mutual_domicile` v1, `block.astrology.bala_position` v1, `block.astrology.bala_saptavarga` v1, `block.astrology.sphuta_drishti` v1, `block.astrology.bala_nathonatha` v1, `block.astrology.bala_paksha` v1, `block.astrology.cheshta_kendra` v1, `block.astrology.bala_tribhaga` v1, `block.astrology.shadbala_partial` v1, `block.astrology.ashtakavarga_raw` v1, `block.astrology.ashtakavarga_reduce_row` v1, `block.astrology.ashtakavarga_reductions` v1, `block.astrology.yoga_conditions` v1, `block.astrology.graha_drishti` v1, `block.astrology.ashtakuta` v1, `block.astrology.longitude_aspect_pairs` v1, `block.astrology.bala_tribhaga_bracketed` v1, `block.astrology.shadbala_solar` v1, `block.astrology.bala_ayana` v1, `block.astrology.bala_kala_lords` v1, `block.astrology.shadbala_evidence` v1, `block.astrology.yoga_qualification` v1, `block.astrology.bala_calendar` v1, `block.astrology.bala_yuddha` v1, `block.astrology.shadbala_kala` v1, `block.astrology.neecha_bhanga` v1, `block.astrology.house_frame` v1, `block.astrology.domicile_positions` v1, `block.astrology.aspect_directions` v1, `block.astrology.western_natal_indicators` v1.
- Account sections: `charts`.
- Placement data requests: `page.render`: `module.placement.render`.

| Output function | Label key | Kind | View / value |
|---|---|---|---|
| `title` | `title` | `text` | `title` |
| `workspace` | `my_charts` | `partial` | `workspace` |
| `charts` | `result` | `partial` | `visualizations` |
| `pagination` | `pages` | `partial` | `pagination` |
| `comparison` | `comparison_title` | `partial` | `comparison` |

Settings: `candidate_mode` → `workspace`; `profile_mode` → `workspace`; `size` → `workspace`, `pagination`.

| API operation | Version | Access | Permission | Required inputs | Other inputs | Result fields | Description |
|---|---:|---|---|---|---|---|---|
| `module.astro-calculations.calculate` | 1 | owner | — | `profile`, `local_time`, `zone`, `offset`, `latitude`, `longitude`, `ayanamsa`, `houses`, `nodes` | — | `schema`, `input`, `profile`, `engine`, `ayanamsa_degrees`, `ascendant`, `midheaven`, `cusps`, `positions`, `lunar`, `warnings`, `sha256` | Calculate a chart for owner qualification; no storage or external transmission. |
| `module.astro-calculations.profile_archive` | 1 | account | interact | — | — | `items` | Read only the current authenticated account's saved chart count. |
| `module.astro-calculations.interpretation_facts` | 1 | account | interact | `chart_id`, `revision` | — | `facts`, `snapshot_sha256` | Read minimized interpretation facts from a selected own chart at its revision. No birth details or full chart; not an AI grant. |
| `module.astro-calculations.solar_strength` | 1 | account | candidate_calculate | `chart_id`, `revision`, `sunrise_convention` | — | `snapshot_sha256`, `sunrise_convention`, `solar_period`, `strength`, `tropical_evidence` | Compute expanded candidate Shadbala using verified tropical resampling and explicit solar convention for an own immutable natal chart revision; also requires interact. |
| `module.astro-calculations.transit_window` | 1 | owner | — | `chart_id`, `revision`, `start_utc`, `end_utc`, `body`, `natal_body`, `aspect` | — | `schema`, `snapshot_sha256`, `start_utc`, `end_utc`, `body`, `natal_body`, `aspect`, `engine`, `profile`, `ayanamsa`, `scan` | Search observed exact-angle crossings against an owned natal snapshot, with one-second brackets and explicit sampling limits. |
| `module.astro-calculations.lunar_window` | 1 | owner | — | `start_utc`, `end_utc`, `ayanamsa` | — | `window` | Compute sampled lunar boundary crossings from a single local ephemeris; owner qualification, no location or personal input. |
| `module.astro-calculations.panchang_window` | 1 | owner | — | `date`, `zone`, `latitude`, `longitude`, `ayanamsa`, `sunrise_convention` | — | `window` | Two adjacent civil-date solar scans, lunar boundaries and four limb samples at the unique sunrise; local owner qualification. |
| `module.astro-calculations.month_window` | 1 | owner | — | `anchor_utc`, `ayanamsa` | — | `window` | Sample neighboring new and full moons and sidereal solar ingresses for lunar month classification; owner qualification. |
| `module.astro-calculations.chart_evidence` | 1 | account | interact | `chart_id`, `revision` | — | `facts` | Read minimized facts from an exact selected own chart; eligible for explicit selected AI evidence, never birth details, identifiers or raw chart. |
| `module.astro-calculations.chart_visual_evidence` | 1 | account | interact | `chart_id`, `revision`, `kind` | — | `quality`, `profile`, `zodiac`, `ayanamsa`, `houses`, `nodes`, `kind`, `dataset`, `dataset_sha256` | Read the selected minimized chart data table as a neutral visualizer dataset, bound to an owned chart revision. No original birth details, raw chart or other tables. |

### astro-calendar

Independent local-time calendar presentation of typed lunar boundary windows; no ephemeris duplication.

- Purpose: `standalone`; services: `database`, `modules`, `security`, `locale`, `position`; required packages: —.
- Permission names: —; declared write actions: `render`, `render_panchang`, `render_month`.
- Capabilities: —.
- Thematic requirements: `position` API 1, minimum 0.1.1.
- Consumed operations: `block.position.utc` v1, `block.position.zone` v1, `block.position.local` v1.

| API operation | Version | Access | Permission | Required inputs | Other inputs | Result fields | Description |
|---|---:|---|---|---|---|---|---|
| `module.astro-calendar.render_window` | 1 | owner | — | `window`, `zone` | — | `schema`, `convention`, `quality`, `coverage`, `zone`, `tzdb`, `ayanamsa`, `start_utc`, `end_utc`, `start_local`, `end_local`, `engine`, `initial`, `events`, `sunrise_available` | Validate a typed lunar window and attach traditional names, local civil timestamps, offsets and weekday. No sunrise claim. |
| `module.astro-calendar.render_panchang` | 1 | owner | — | `window` | — | `schema`, `convention`, `quality`, `coverage`, `date`, `zone`, `tzdb`, `latitude`, `longitude`, `sunrise_convention`, `threshold_degrees`, `ayanamsa`, `engine`, `day`, `next_day`, `traditional_day`, `vara`, `limbs`, `transitions`, `daylight_eighths`, `daylight_fifteenths`, `rahu_kala` | Validate a two-civil-day astronomical window, name the sunrise limbs and weekday, and derive bounded traditional daylight slots without predictions. |
| `module.astro-calendar.render_month` | 1 | owner | — | `window`, `zone` | — | `schema`, `convention`, `quality`, `coverage`, `anchor_utc`, `anchor_local`, `zone`, `tzdb`, `ayanamsa`, `engine`, `amanta`, `purnimanta` | Name ordinary and intercalary Amanta lunations, flag possible omitted months and convert ordinary Purnimanta periods. No festival or civil-day assignment. |

### astro-horary

Independent public chart placement. The method uses tropical Regiomontanus houses, seven classical planets and sign rulership. Rule and AI readings require separate grants. The [module reference](../modules/astro-horary/README.md) lists the topic houses and shared operations.

### astro-interpretation

Independent versioned rule evaluation and reviewed AI explanation; no astronomical computation or foreign module reads.

- Purpose: `standalone`; services: `database`, `modules`, `security`, `locale`, `backups`, `ai`, `access`; required packages: —.
- Permission names: `evaluate`, `profile_jyotish-natal`, `profile_prashna`, `profile_western-horary`, `topic_general`, `topic_work`, `topic_study`, `topic_relationships`, `topic_travel`, `topic_property`, `topic_personal-development`; declared write actions: `create`, `approve`, `withdraw`, `evaluate`, `explain`.
- Capabilities: `ai`.

| API operation | Version | Access | Permission | Required inputs | Other inputs | Result fields | Description |
|---|---:|---|---|---|---|---|---|
| `module.astro-interpretation.evaluate` | 1 | account | evaluate | `set_key`, `version`, `facts` | — | `set_key`, `version`, `review_revision`, `profile`, `facts_sha256`, `rules_sha256`, `counts`, `rules`, `sources`, `question_topic`, `context_sha256`, `conflicts` | Evaluate supplied minimized typed chart facts using an approved immutable rule-set version. No storage or AI call. Source provenance belongs to the calling core graph. |
| `module.astro-interpretation.catalog` | 1 | account | evaluate | `profile`, `page` | — | `items`, `total`, `number`, `pages`, `question_topics` | List approved versions for a selected calculation profile and allowed non-free-text question topics; no source payload, draft or withdrawn metadata. |
| `module.astro-interpretation.evaluate_context` | 1 | account | evaluate | `set_key`, `version`, `facts`, `question_topic` | — | `set_key`, `version`, `review_revision`, `profile`, `facts_sha256`, `rules_sha256`, `counts`, `rules`, `sources`, `question_topic`, `context_sha256`, `conflicts` | Evaluate an approved rule set using minimized typed chart facts and an explicit enumerated question focus; no free-text or AI call. |

Account interpretation additionally requires the exact profile and topic grants; no-focus requests require general access. The catalogue filters available question topics and hides unavailable profiles. No public or AI account interpretation is enabled by these grants.

### astro-jyotish

Independent sidereal natal method with private records and comparison. See the [module guide](../modules/astro-jyotish/README.md).

### astro-natal

Independent Placidus birth chart, matrix and private account workspace. See the [module guide](../modules/astro-natal/README.md).

### astro-prashna

Independent Indian question chart, Navamsa and lunar timeline. See the [module guide](../modules/astro-prashna/README.md).

### avatars

Automatic grayscale account avatars.

- Purpose: `component`; services: `users`, `database`, `locale`, `backups`, `modules`; required packages: —.
- Permission names: —; declared write actions: `index`.
- Capabilities: —.

| API operation | Version | Access | Permission | Required inputs | Other inputs | Result fields | Description |
|---|---:|---|---|---|---|---|---|
| `module.avatars.image` | 1 | public | — | `gender`, `birthday` | — | `svg` | Render the configured automatic avatar from supplied characteristics, without reading any account profile. |

### contact-inbox



- Purpose: `standalone`; services: `content`, `database`, `backups`, `forms`, `messaging`, `events`, `delivery`, `scheduler`, `locale`, `security`, `modules`; required packages: —.
- Permission names: —; declared write actions: —.
- Capabilities: —.

### feeds

RSS and JSON Feed from a shared public content projection.

- Purpose: `output`; services: `modules`, `content_queries`, `content`, `files`, `locale`, `output_format`; required packages: —.
- Permission names: —; declared write actions: —.
- Capabilities: —.
- Declared public routes: `/feeds/block-{id}/rss.xml`, `/feeds/block-{id}/feed.json`.

### max



- Purpose: `standalone`; services: `messaging`, `delivery`, `scheduler`, `discussions`, `content_queries`, `content`, `access`, `users`, `locale`, `security`, `backups`, `events`, `hosts`, `network`; required packages: —.
- Permission names: —; declared write actions: —.
- Capabilities: `backup`.

### news-digest



- Purpose: `standalone`; services: `ai`, `wysiwyg`, `files`, `messaging`, `scheduler`, `events`, `network`; required packages: —.
- Permission names: —; declared write actions: —.
- Capabilities: `backup`, `ai`.

### payments

Versioned service tariffs and local unpaid orders. The account tab lists the active site catalogue and the current account’s order history.

- Purpose: `standalone`; services: `database`, `modules`, `paid_access`, `security`, `locale`, `backups`, `users`, `pages`, `content_views`, `access`; required packages: —.
- Permission names: `interact`; declared write actions: `save_tariff`, `publish_tariff`, `withdraw_tariff`.
- Capabilities: `presentation`.
- Placement data requests: `page.render`: `module.placement.render`.

| Output function | Label key | Kind | View / value |
|---|---|---|---|
| `title` | `title` | `text` | `title` |
| `workspace` | `catalog` | `partial` | `workspace` |
| `pagination` | `pages` | `partial` | `pagination` |

Settings: `payment_view` → `workspace`; `size` → `workspace`, `pagination`.

### site-diagnostics

Extended site diagnostics and export from the common health observation store.

- Purpose: `standalone`; services: `modules`, `diagnostics`, `locale`, `hosts`, `public_addresses`, `scheduler`, `security`; required packages: —.
- Permission names: —; declared write actions: `start`, `pause`, `resume`, `cancel`, `step`, `save_profile`, `run_kernel`, `translate_import`.
- Capabilities: —.

### sitemap

HTML/XML sitemap, search engine delivery, IndexNow notifications and operational history.

- Purpose: `output`; services: `modules`, `public_addresses`, `output_format`, `hosts`, `security`, `events`, `delivery`, `scheduler`, `database`, `locale`, `diagnostics`; required packages: —.
- Permission names: —; declared write actions: `save_connection`, `enqueue`, `run`, `cancel`, `clear_notifications`.
- Capabilities: `presentation`.
- Consumed operations: `public_addresses.page` v1.
- Declared public routes: `/sitemap.xml`, `/{key}.txt`.
- Placement data requests: `page.render`: `public_addresses.page`.

| Output function | Label key | Kind | View / value |
|---|---|---|---|
| `title` | `heading` | `text` | `title` |
| `links` | `links` | `links` | `items` |
| `pagination` | `pages` | `partial` | `pagination` |

Settings: `size` → `links`, `pagination`.

| API operation | Version | Access | Permission | Required inputs | Other inputs | Result fields | Description |
|---|---:|---|---|---|---|---|---|
| `module.sitemap.xml` | 1 | public | — | — | `part` | `status`, `body` | Generate a Sitemap XML document or numbered part from public addresses. |
| `module.sitemap.links` | 1 | public | — | — | — | `items` | Read current-host sitemap navigation links without configuration or credentials. |
| `module.sitemap.observations` | 1 | owner | — | `origin`, `number`, `size` | — | `origin`, `items`, `number`, `pages`, `total` | Read paginated stored search-engine observations, without secrets or network calls. |
| `module.sitemap.summary` | 1 | owner | — | `origin` | — | `origin`, `total`, `children`, `parts`, `bytes`, `xml`, `fingerprint` | Read operational sitemap summary for a registered site origin. |

### telegram



- Purpose: `standalone`; services: `ai`, `search`, `messaging`, `delivery`, `scheduler`, `forms`, `discussions`, `content_queries`, `content`, `access`, `users`, `locale`, `security`, `backups`, `events`, `hosts`; required packages: —.
- Permission names: —; declared write actions: —.
- Capabilities: `backup`, `ai`.
- Consumed operations: `search.evidence` v1.

### text-library

Work catalogue, editions, manuscript witnesses, nested sections and parallel reading of common CMS materials.

- Purpose: `output`; services: `database`, `modules`, `locale`, `security`, `backups`, `pages`, `content_views`, `content`, `content_queries`, `files`, `output_format`, `search`, `history`, `users`, `ai`, `public_addresses`, `events`; required packages: —.
- Permission names: `interact`; declared write actions: `save_work`, `save_edition`, `save_section`, `publish`, `withdraw`, `align`, `import_sections`, `reindex`, `ai_grant`.
- Capabilities: `presentation`, `ai`, `search`, `public_addresses`.
- Consumed operations: `module.text-library.browse` v1, `module.text-library.research_search` v1, `module.text-library.research_sections` v1, `module.text-library.research_read` v1, `module.text-library.research_catalog` v1.
- Placement data requests: `page.render`: `module.text-library.browse`, `module.placement.render`.

| Output function | Label key | Kind | View / value |
|---|---|---|---|
| `title` | `title` | `text` | `title` |
| `reader` | `reader` | `partial` | `reader` |
| `pagination` | `pages` | `partial` | `pagination` |

Settings: `size` → `reader`, `pagination`; `collection` → `reader`; `collection_labels` → `reader`.

| API operation | Version | Access | Permission | Required inputs | Other inputs | Result fields | Description |
|---|---:|---|---|---|---|---|---|
| `module.text-library.browse` | 1 | public | — | `collection`, `work`, `edition`, `section`, `number`, `size`, `comparison`, `q` | — | `mode`, `collection`, `q`, `number`, `pages`, `comparison`, `comparison_pages`, `work`, `edition`, `section`, `works`, `editions`, `sections`, `readings`, `hits`, `breadcrumbs` | Read current released library works, editions, aligned sections and authorized text and file references. |
| `module.text-library.research_search` | 1 | account | interact | `study`, `query`, `page` | — | `items`, `number`, `pages` | Find approved sources across the selected study scope. Exact words or substrings, all terms required; page through results. |
| `module.text-library.research_sections` | 1 | account | interact | `study`, `edition`, `parent`, `page` | — | `items`, `number`, `pages` | List authorized root sections or children of a section in one approved edition; use parent=0 for root. |
| `module.text-library.research_read` | 1 | account | interact | `study`, `section`, `source_token`, `page` | — | `source`, `page`, `start`, `end`, `text` | Read one exact text window of a discovered section. Use its source_token and page within the indicated pages. |
| `module.text-library.research_catalog` | 1 | account | interact | `study`, `page` | — | `items`, `number`, `pages` | List approved editions across the selected study scope without search terms. Page through the catalog, then traverse an edition's root sections. |

### veda

Observer-centred spatial presentation and thematic composition; no independent numerical engine.

- Purpose: `standalone`; services: `database`, `modules`, `security`, `locale`, `geometry`, `position`, `astronomy`, `astrology`, `visualizer`, `access`; required packages: —.
- Permission names: `view_3d`, `calculate_sky`, `calculate_astrology`; eligible for public feature policy, not granted by installation. Declared write actions: `preview`.
- Capabilities: —.
- Thematic requirements: `geometry` API 1, minimum 0.1.13; `position` API 1, minimum 0.1.31; `astronomy` API 1, minimum 0.1.27; `astrology` API 1, minimum 0.1.13.
- Consumed operations: `block.astronomy.observer_track` v1, `block.astronomy.angular_sample` v1, `block.astronomy.ephemeris_sample` v1, `block.position.terrain_region_surface_metrics` v1, `block.astronomy.terrain_region_solar_shadows` v1, `block.astronomy.terrain_region_solar_duration` v1, `block.astrology.scene_frame` v1, `block.astrology.scene_houses` v1, `block.position.relief_overview` v1, `block.astronomy.sky_overview` v1, `block.astronomy.ecliptic_bases` v1.

All exported module operations are typed reads. Owner, account and public access are checked by the core; account permissions and module activation are checked against the live snapshot. AI evidence, public address discovery, search, backup, media and presentation require their own declared capabilities. Exported read operations do not create an HTTP route.
