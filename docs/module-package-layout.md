# Independent module package contract

A ZIP is rooted at the CMS root, with exactly one `modules/<id>/module.json`. Code, locale and resources belong under that ID; owned theme files under `templates/<theme>/modules/<id>/`, including admin where declared. `template_files` lists all delivered template paths. No empty directory ownership, sibling package/core/site-data replacement or path escape. `bundled` permits an authorized base-theme fallback; templates otherwise use the active theme. `system/core/package-archive.php` shares streaming hash, case/path collision, archive membership and private staging with the vendor reviewer.

Manifest `storage: sql` declares `schema_base`, `schema_version`, `schema_steps` with SHA-256 of each supported step. `schema.sql` is full base DDL and `schema-current.sql` full target DDL when target is higher. ZIP upgrade migration inputs are `modules/<id>/migrations/NNNNNN.sql`; the reviewed installer stages them, not permanent module paths or `package_files`. The temporary distribution update area is `install/update/modules/`. Fresh development packages install only current DDL, with no cancelled dev migration. Module-only supported published updates use reviewed steps. Core-table writes use core services; owned SQL namespace is the validated module prefix. All schema and receipt comparisons, FK and boundary checks stay enabled.

## Database backend contract

A site has one authoritative database backend. Module code uses the existing core PDO/SQL, typed parameter, transaction, identity, record and operation-journal services; it must not select or open a separate database, directly mutate core tables outside an approved core service, or use another module's storage. Modules declaring `storage: sql` own their logical schema and data under their validated prefix. Future support for both backends requires separately reviewed physical DDL and migration receipts for each backend, equivalent identifiers, FK/unique/check constraints, indexes and transaction behavior. Schema files and receipt verification cannot be bypassed by claiming that a query runs on PostgreSQL. `records` uses the common generated schema; `none` still participates in common service writes and must be qualified. The current lifecycle is SQLite-only and rejects a PostgreSQL connection before applying module DDL. A reviewed development-only PostgreSQL DDL candidate is declared in the module's existing manifest as `database_candidates.postgresql` with exactly `schema_version` (current logical version), `logical_git_blob_sha1` (current logical DDL identity) and `tables` (nonempty, unique, owned PostgreSQL identifiers up to 63 bytes). The fixed `schema-postgresql.sql` member must be declared in `package_files`; the current lifecycle does not select or execute it. The source audit verifies the exact logical DDL hash, declared table names and package member; the native candidate fixture requires a candidate for every selected SQL module, checks actual physical object coverage against the logical baseline, constraints and selected writes. The trusted baseline plan binds the selected module schema and physical source to a composition SHA-256. A native reference receipt also binds the actual owned catalogue objects, including functions and identity sequences. The signed baseline receipt also binds the selected module scopes and deployment/role context; working connections cannot modify installed schema receipt tables. A module manifest cannot certify installation readiness. Record-storage candidates reuse the common validated record namespace expansion, preserving current SQLite migration bytes and receipts. Backend selection must remain disabled until every selected module and core service is qualified for the exact composition. The module source inventory in [database-scaling.md](database-scaling.md) is a review aid, not an install permit.

Review is read-only and does not execute PHP. Attach requires independent archive SHA-256 trust pin, verified review, unchanged bytes and current state. Activate separately; updates require disabled package and verified checkpoint for existing SQL. The shared lifecycle verifies resulting objects against the current DDL. Rebuild requiring disabled FK needs offline maintenance. Lock order: schema, backup, module state. Stage all owned files privately, journal roots before switch, templates before code on install and code first on removal. Atomic SQLite `module.package.committed` is the authoritative attach/update commit marker. Removal uses a file marker without deleting data. Before commit recover prior directories and rollback schema; after commit recover receipt. Reject inconsistent journals; preserve checkpoint and no automatic rollback of subsequently modified DB. Disabled/removed packages retain records and permissions. Invalid pending packages block schema maintenance. Use the [commands guide](en/commands.md) for review/apply/pending/recover and [vendor-package-contract.md](vendor-package-contract.md) for separate vendor ZIPs.

Verify module-zip-upgrade.php and module-lifecycle.php, native PDO/ZIP, crash before/after commit, exact restored state and actual HTTPS. A review does not certify third-party executable PHP as sandboxed.

A module using thematic core services must declare a matching `core_blocks` map of `{api,min_version}` pins in addition to `uses` and exact `api_operations` versions. See [the core service block contract](core-service-blocks.md). Review, staging and activation reject unavailable or incompatible requirements before a schema or package switch. The package may not supply or overwrite shared core block files. Full deployment planning checks the candidate composition using the same requirement gate.


A SQL module can list `portable.json` in `package_files` to declare how its tables participate in the portable data plan. The file has `format: 1` and a `tables` object keyed by local table suffix. Each entry supplies a `mode` of `rows`, `ordered`, `credentials`, `quiesce` or `projection` and optionally a `counter` naming its generated integer primary key. The planner verifies the complete table set, primary key and sequence against the physical schema. Previously shipped SQL packages retain their reviewed built-in policy. Personal chart inputs and history use the normal row policy inside the protected database transfer.

## Common public-resource discovery and localized setup

A module that produces indexable material pages declares the existing `search` and `public_addresses` capabilities and consumes the common `public_addresses` service. The optional `selectors` list on a search type specifies the ordered, exact positive-integer resource identity (placement-local parameter names without the block ID). Names are validated by the core; common selector names are reserved. The existing block search provider yields public records with kind, title, modified time and typed params, never an arbitrary URL or a separate sitemap. For a public-address type with custom selectors, the block contract also supplies `public_identity` from its resolved public detail model. The same core URL projection constructs both catalogue links and page canonical metadata. The core applies page/placement/public-source visibility, local output policy, host and locale and selects the first eligible placement for each declared resource identity. Provider failures abort the public catalogue projection rather than generate a false deletion diff. A module publication or withdrawal signals `cms_core_public_catalog_changed` in the same writer transaction (declare `events`); the existing periodic Sitemap/IndexNow worker reads the common projection and change generation, not module tables. No consumer is called directly. Feed document endpoints are declared separately as alternate formats; do not duplicate them as ordinary content pages. Real canonical/browser and multi-placement qualification remain open.

A theme has one `template.json` with the existing setup format 2, exact compatible thematic-block versions, minimum module versions, activation flags, profiles, module pages and typed component settings. All shipped home/section/page translations cover the six core locales; no duplicate/conflicting routes. The optional module declaration `setup_localized_fields` lists existing `function_settings` fields explicitly allowed to vary by locale: `text` or `keyed_labels`. Localized values cannot override technical configuration, change the field set, or change keyed-label identities/order. The common parser validates keyed label lists. Manual owner setup remains explicit and does not require authored translations for every language. Template-owned captions resolve from the selected template dictionary, while module and core labels use their owning dictionaries. Initial setup chooses the requested locale; applying a reviewed setup never silently changes existing site data or enables undeclared components.

### Public feature eligibility and account permissions

A module may declare `public_permissions` as a subset of its existing
`permissions` names. This is eligibility metadata, not a grant. The
core access administrator chooses public features using the same role
store and revision checks, with an unassignable reserved policy identity.
No anonymous account or synthetic membership is created. A public
feature consumer calls `cms_access_features` with the live account
identity or null for a guest and a closed list of declared permissions.
Public grants are additive for eligible accounts, since a public
resource is also visible without login. Missing policy grants nothing.
The resolver does not widen existing account-only API operations,
private data or owner administration; each such operation keeps its
existing access and effect contract. Module activation and resource
rights are independent requirements. Never interpret a presentation
toggle or public eligibility metadata as authorization.

## Personal account tab

A module can register one top-level tab under `account_tab` in its own `module.json`. Both bundled themes render the same contract. The tab title comes from the module locale key `title`. Section order follows the manifest. The first available section opens by default. A desktop sidebar becomes a row of links on narrow screens.

```json
{
  "account_tab": {
    "api": 1,
    "permission": "interact",
    "layout": "sidebar",
    "sections": {
      "chats": {"label": "conversations", "panel": true},
      "analytics": {"label": "account_analytics", "panel": true}
    }
  }
}
```

- Declare the `users` service, the module permission and localized section labels. Supported layouts are `tabs` and `sidebar`. A section declares either a `function` from its presentation manifest or `panel: true`.
- A function uses the first enabled, published placement available on the current host with the required page, section and output rights. More placements of that module still produce a single top-level tab. If none qualifies, CMS omits that section.
- A personal panel runs the fixed package member `modules/<id>/account.php`, declared in `package_files`. It returns a reader accepting the current PDO transaction, authenticated user, site config, declared section key and page number. It may return local navigation links, table column labels and rows, an empty-state message and pagination (`number`, `pages`). The theme escapes all text. The module scopes queries to the session account and applicable host, membership and visibility rules.
- URLs use `/account.php?tab=module&module=<id>&section=<section>`. A disabled module, inaccessible tab or unknown section provides no private content. Account navigation grants no permissions. A site may install a private panel without publishing a corresponding page.

Current examples are [payments](../modules/payments/module.json), [AI chat](../modules/ai-chat/module.json) and the [western natal chart](../modules/astro-natal/module.json).
