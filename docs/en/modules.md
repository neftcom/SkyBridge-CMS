# Modules — SkyBridge CMS

| ID | Version | Storage | Schema | Group | Use |
|---|---|---|---|---|---|
| `ai-chat` | `0.2.0-dev.6` | `sql` | 6 | `ai` | Guest/account chat, quotes, history, operator/AI modes; explicit model grants. |
| `avatars` | `0.1.0-dev.4` | `records` | 1 | `community` | Optional grayscale avatars; own upload takes precedence; neutral fallback. |
| `contact-inbox` | `0.1.0-dev.4` | `records` | 1 | `services` | Receive form inquiries and manage delivery attempts; explicit recipients, versioned settings and uncertainty resolution. Changed or disabled recipients block delivery without rerouting or deleting inquiries. |
| `feeds` | `0.2.0-dev.4` | `none` | 1 | `materials` | RSS and JSON Feed for public placements, independent format settings. |
| `max` | `0.2.0-dev.2` | `records` | 1 | `services` | MAX publication and public discussion synchronization via common services; live acceptance remains open. |
| `news-digest` | `0.1.0-dev.8` | `records` | 1 | `materials` | Collect sources, filter, prepare reviewed drafts and publish explicitly. |
| `site-diagnostics` | `0.2.0-dev.8` | `none` | 1 | `analytics` | Resumable diagnostics, scheduled PageSpeed, imported Chromium/Lighthouse evidence, AI translation, alerts, filtered reports and history. |
| `sitemap` | `0.2.0-dev.8` | `sql` | 1 | `indexing` | HTML/XML map, provider submission/monitoring, URL observations and IndexNow; no aggregate reports. |
| `telegram` | `0.2.0-dev.3` | `records` | 1 | `services` | Telegram delivery and assistant using common connections and receipts. |
| `text-library` | `0.1.0-dev.8` | `sql` | 5 | `materials` | Works, manuscript witnesses, nested sections, linked editions and parallel reading. |

## Installation, configuration and use

Open the owner module catalogue, grouped by exactly one functional group from `system/core/module-groups.json`. Install or update only a reviewed independent ZIP; review its digest, trust pin, version, files, compatibility and own schema before applying. Disable an existing package before replacing or removing its code; enable separately after review. Deactivation and package removal retain data and permissions. Missing optional modules must leave ordinary core features functional. The independent public package catalogue is under `downloads/modules/`, distinct from vendor and core releases.

Use the module's overview, work tabs and settings. For Sitemap select a registered origin, inspect current map and configure verified provider connections, then submit to selected/all connected providers. Submission is not proof of indexing. URL inspection, IndexNow and stored observations are per origin; keep unavailable metrics explicit. Site Diagnostics uses its own Overview/Crawl/Sources/History/Settings, starts or resumes authorized public crawl through the core scheduler, and exports selected snapshots in JSON/CSV without calling providers again. The diagnostic module receives typed stored observations through core; it never reads another module's credentials or tables. Owner CLI import supports independently produced Lighthouse and PageSpeed Insights lab and field observations; the granted core AI task `diagnostics/translate-import` translates standard metric and audit descriptions once per locale/revision; opt-in PageSpeed collection uses the common CLI scheduler; a separate egress-isolated Chromium collector supplies runtime CSP and Trusted Types probes and WebMCP API availability. The full WebMCP adapter and native/live qualification remain open. For messaging configure common connection and authorized target; choose provider separately for each delivery. Unknown delivery requires explicit resolution. News Digest processes one source per durable scheduled step, retains typed last-check observations, rejects stale settings and candidate generations, including source changes that return to their previous text, preserves editorial provenance when an enabled source takes over and prepares drafts from approved sources; its operational queue reads bounded SQLite row windows, selects a page of full candidates, and writes only changed rows without a fixed candidate-count cap; publish only through the reviewed editor. For AI Chat select a permitted placement and AI/operator mode, set the central model task grants; account-scoped reads are opt-in per request. Avatars fallback to the single neutral core image if disabled or unavailable. The module selects a logical collection and key; the artwork is owned by the active registered theme. The base distribution supplies 41 separate SVGs and the dynamic decade renderer in `templates/base-minimal/modules/avatars/`, declared in the module's `template_files`. An alternate theme can supply `modules/avatars/render.php` returning a closure `(string $collection, string $key): ?string`; the module passes only the selected logical keys, not account data. Missing or unusable artwork returns to the core neutral image, not artwork from another theme. Template code and assets are trusted deployment files, not user uploads. The optional birthday-weekday planet mode adds seven original grayscale glyphs based on traditional weekday rulers (Monday Moon, Tuesday Mars, Wednesday Mercury, Thursday Jupiter, Friday Venus, Saturday Saturn, Sunday Sun). It is symbolic artwork, not natal or horary calculation. A custom upload takes priority; invalid/missing birthdays use the neutral image. The mode uses only the existing Gregorian birthday, does not embed it in SVG or store derived profile data, and reveals the weekday category only. Feeds follow the current public placement and independent RSS/JSON settings. Both streaming formats preserve the same projected item ID, address, text and attachments; RSS also carries the projected modification time and item language. An empty full-text field falls back to the available summary; its language is not asserted from the empty body's locale. The core stages complete documents before responding.

## Developing independent packages

Use one `modules/<id>/module.json` (UTF-8 strict JSON), lowercase ID matching directory; `.`, `_`, `-` separators allowed between nonempty alphanumeric segments. `api=1`, `schema_version` positive, `storage` one of records/sql/none (core reserved), `requires=[]`, one group, title/description, admin/block entry point or declared supported provider. `purpose` is a technical kind, not group or permission. Declare `version` for delivery; `uses` only names of core services. Example of a minimal admin package; provide the actual `admin.php` before registration:

```json
{"id":"example-notes","api":1,"version":"0.1.0-dev.1","schema_version":1,"storage":"records","requires":[],"title":"Notes","description":"Review notes","group":"materials","admin":true,"views":["index"],"writes":["save"],"uses":["users","backups"]}
```

The authoritative validators are `module-catalog.php`, `module-api.php`, `module-lifecycle.php`, `services.php`, `presentation-functions.php` and `system/ai/policy-format.php` under system. Reject unknown manifest fields, peer dependencies, automatic grants, arbitrary paths/SQL/PHP hooks and role definitions. `permissions` declares operation names (`module.<id>.<name>`); actual grants belong to core. `package_files` and `template_files` declare ownership, `admin.php` and `block.php` are fixed entrypoints. `views` and `writes` declare protected routes; use server validation, origin, CSRF, live actor and revision. `storage=records` uses logical owned records, `sql` owns prefixed tables (`mod_<normalized_id>__`, prefix collision rejected), `none` creates no application tables. `schema_base`/`schema_steps` follow the [ZIP contract](../module-package-layout.md). For new dev modules install full current DDL, not discarded migrations.

| Capability | Contract |
|---|---|
| search | `api:1`, source block, deduplicate placement/scope, typed public fields and optional files; live access and discovery policy. |
| public_addresses | `api:1`, subset of declared search types, uses public_addresses, only public canonical URLs. |
| media | `api:1`, scope or owned-record catalogue, uses files and compatible storage; current authorized references. |
| backup | `api:1`, declared shared imports/delivery and owned SQL groups (root/key/label/tables), core backup service; no unrelated records. |
| ai | `api:1`, declared tasks, purpose/data class, approved task profiles and operations; uses ai required. |
| presentation | `api:1`, block provider, typed text/links/partial functions, declared partials/variants and optional bundled fallback; never arbitrary HTML, SQL or callback path. |

`api_operations` maps required operation names to versions, `data_requests` declares page.render read dependencies. `provides_operations` declares own typed operations only; `profile_sections` and `ui_surfaces` use typed own read exports with core placement/order/access. `public_routes` declares fixed typed routes, `delivery_provider:1` uses core scheduler/delivery, `event_subscriptions` declares core event versions. `intake_provider:1` uses forms/messaging and owned records (`intake.php`). `diagnostic_exports` lists own owner/read observation operations with origin or origin/number/size and diagnostics service. `admin_download:1` uses security and admin with fixed `download.php`; authorization/method/content disposition are core-owned. See installed manifests for complete concrete schemas, not copied partial substitutes.

### Common API application

`cms_core_api_call`, `cms_core_api_read_many`, `cms_core_api_read_plan` and the read-graph dispatcher use the same validated definitions and coherent snapshot. Context is constructed by trusted PHP (`CmsCoreApiContext::anonymous`, `session($db)`, `owner($db)`); never supply an actor from client or AI. Example public typed read from a trusted PHP controller:

```php
$result = cms_core_api_call('public_addresses.page', ['number'=>1,'size'=>20], CmsCoreApiContext::anonymous(), 1);
```

Do not invoke another module's export directly; core orchestrates declared providers. Source reads use current ACL, correct origin, compatible operation version and strict input/output shape. Browser writes use HTTPS POST, verified session, CSRF and expected revision; write handler and private receipt use the domain transaction. Scheduler uses common jobs and external attempt receipts; do not hold DB transaction during network/AI. Read-only review never executes module PHP; PHP installed by the operator is trusted deployment code. Module tests include absent/disabled, denial/revocation, wrong scope, malformed manifests, native ZIP/PDO, recovery, locales and responsive browser. Actual external API results require live qualification. No direct peer data or `require` of peer code in modules or their templates.

## Planned work

Planned modules and remaining work: independent code, github, proposed code-runner, captcha, analytics and further provider/security/browser coverage. Only the single [development plan](../development-plan.md) defines acceptance state.

[Commands](commands.md) · [Module package contract](../module-package-layout.md) · [Vendor contract](../vendor-package-contract.md)
