# Architecture and ownership

SkyBridge CMS is a PHP application with its own core, SQLite data model and optional independent packages. Ordinary website functions work without AI, a third-party application framework or an external server database. The core is the only owner of shared identities, authorization and common operations; templates own presentation; application modules own specific behavior and their private data. Use the [requirement register](development-plan.md) for all future work and acceptance state.

## Core contracts

The current schema is defined by `system/core/schema-contract.json`, `db.php`, `db-migrations.php` and the complete SQL files loaded by `cms_core_install_inside`. Base and target are 60. A new database is initialized directly; incompatible development databases are refused without automatic deletion or conversion. Only supported published transitions have migrations. Module schemas have independent versions; AI Chat installs schema 6 and Universal Library schema 5 directly. Development approaches target one shared core service or one application module at a time. Complete required core contracts before the dependent application approach; all remaining requirements stay in the single development plan.

| Concept | Authority |
|---|---|
| Accounts and sessions | `core_accounts`, `core_user_sessions`, `account-lifecycle.php`, `session-store.php`; owner/factor authentication is a separate trusted context. |
| Groups and roles | `core_group_records`, `core_group_memberships`, `core_named_roles`, `core_named_role_permissions`, `core_named_role_assignments`, `core_scoped_roles`, `core_scoped_role_assignments`. `membership.php`, `access-relations.php`, `access-principals.php` and `resource-access.php` own shared writers and live scope resolution. Site, project, chat and placement contexts are not interchangeable. |
| Pages and placements | `core_pages`, `core_page_blocks`, `core_site_sections`, `core_site_instances`, `core_site_hosts`; stable page UID and block ID, independent routes, type and catalogue reuse, local placement ACL. `page-write.php`, `placement-write.php`, `site-builder.php` and `site-section-routes.php`. |
| Materials and relations | `core_content_types`, `core_content_entries`, `core_content_fields`, `core_content_values`, `core_content_choice_values`, `core_content_links`, `core_content_sets`, `core_content_members`. One material ID, many catalogue/placement references; replies share the entry model with ancestry. A linked typed page does not duplicate its document. |
| Documents and revisions | `core_content_documents`, `core_content_translations`, `core_history_snapshots`; common CAS (`revision-records.php`), immutable snapshot writer (`history-store.php`), `document-finalization.php` records history, references and private event atomically. Restore as a new revision. |
| Files | `file-records.php`, `system/storage/file-tree.php`, `workspace-storage.php`, `media-records.php`, `media-references.php`, `file-transport.php`: common nodes, versions and immutable deduplicated binary payload, public media and private workspace namespaces, logical quotas and live references. A shared hash is never a grant. |
| Operations | `core_scheduled_operations`, `core_operation_events`, `scheduler.php`, `scheduler-system.php`, `external-receipts.php`. Durable claims, CAS/lease, revision, retry/cancel, private receipts, scheduling; public generation changes only for public catalogue changes. |
| Discovery | `content-query.php`, `query-page.php`, `search.php`, `public-addresses.php`, `discovery-policy.php`, `search-text.php`. One authorized projection for pages, search, collection widgets, feeds, sitemap and APIs. |
| Configuration and localization | Typed logical records in `module-store.php`; core, module and theme positional dictionaries (`system/locales`, own `locales/ids.json` and language TXT), stable IDs and dynamic data translations. Immutable core/module locale catalogs may use verified gzip; editable theme catalogs are text. |
| Rendering | `presentation-functions.json`, `presentation-functions.php`, `content-render-plan.php`, `module-render-plan.php`, `ui-surfaces.php`, `theme-contract.php`, `page-dispatch.php`. One effective function policy, common typed models and controls. `templates/themes.json` registers themes, not modules. |
| Module contracts | `module-catalog.php`, `module-api.php`, `services.php`, `api.php`, `api-read-plan.php`. Declarative uses, typed versions and input/output schemas, read plans and standard write handlers; no peer imports, shared-table ownership or implicit grants. |
| External mobile API | `system/core/mobile-api-format.php`, `mobile-api.php` and the existing public router: explicit versioned anonymous capabilities, public addresses and search; no browser session or arbitrary internal dispatch. Native authorization and calculation execution remain planned. See [mobile-api.md](mobile-api.md). |
| Network profiles | `system/network/profiles.php` and `system/core/network-connections.php`: owner-only reusable routing policy and fixed-provider diagnostic probes. One private core record, no second network executor or module-owned credentials. |
| Discussion bridge | `discussion-bridge.php`, `discussion-bridge-format.php`: indexed per-identity private core records, live public placement and account policy, canonical reply writer and common external execution journal. Independent provider adapters translate verified transport events; no peer module imports. |

## Unification acceptance invariants

D01–D16 are cross-cutting checks of CORE-UNIFICATION-01, not a second development register. Each has the same obligation: verify all consumers and eliminate competing implementations while retaining subject-specific policy. Use real current schema fixtures, live permission changes and failures, not just equal successful outputs.

| Check | Invariant and remaining acceptance focus |
|---|---|
| D01 / Files | One tree, identity, version, payload, stream and write path; deduplication independent of grants and quota. Verify all consumers, public references, historical versions, uploads, trash and recovery. |
| D02 / Groups | Typed site/project/chat membership through one CAS writer. Revoke dependent AI/jobs and chat membership atomically; preserve ownership and scope. |
| D03 / Roles | One named-role catalogue and one typed resource-role catalogue with common assignments/delta writer; no cross-context inheritance, live subject eligibility and local placement ACL. |
| D04 / Account lifecycle | One transactional account lifecycle, revoke sessions/challenges/memberships, archive retained resources, explicit CLI owner recovery with CAS, ACL and quota; resolve namespace conflicts without destructive merge. |
| D05 / Content | One current document, translation and history model; no second body on typed page. History, media and receipt in the same transaction. Verify standalone translations, tombstones, restore and revocation. |
| D06 / Page and placement writes | Common CAS writers, full-input guards, links, events and rollback; independent definition and placement settings, explicit rebind. Audit direct writers. |
| D07 / Principals | Live eligible actor, correct origin, independent owner/guest/agent trust; no cached grant surviving revocation. |
| D08 / Revisions | Immutable typed history and draft store, expected revision, restore through current writer, shared binary versions and authorized citations; complete media history and recovery. |
| D09 / Chat | Shared conversation/message/job writer for guest/account/group/AI/operator, typed scope/FK and core membership. Guest credentials excluded from scoped export. Verify concurrent jobs and session/role revocation. |
| D10 / Execution | Common scheduler and external claim/receipt lifecycle; I/O outside SQLite transactions, reauthorize before use and finalize atomically. Unknown delivery stays unresolved until explicit reconciliation, no automatic replay. |
| D11 / Events | One immutable core journal and private external receipts, no raw messages/secrets; public generation only for visible changes. Extend all critical actions and verify rollback. |
| D12 / Network | `system/network/transport.php` common HTTPS transport; `network/profile-format.php` and `network/profiles.php` own reusable private profiles and explicit provider route assignments. Fixed purpose-specific endpoints, TLS and HTTPS-proxy verification, DNS pinning/SSRF policy, credentials, generation, response/time budgets and bounded safe retries; live verification remains required. |
| D13 / Challenges | `account-challenges.php` and `core_account_challenges`, typed purpose/subject/origin, expiry, credential stamp and atomic consume; mail/HTTP tests. |
| D14 / Backup | Common physical and logical object catalogue, stable identities, dependencies, hashes, coherent snapshot and scoped insert-only merge. Never silently widen a selection or overwrite conflicting data. Verify complete restore, reactivation and controlled switch. |
| D15 / Derived data | Shared `system/storage/derived-cache.php` source descriptor and key, live authorized version, safe path and lock; no materialization on cache hit. Image/PDF generation and pruning preserve originals/current variants. |
| D16 / Query | One typed permission-aware predicate, pagination, ranking and plain-text conversion. Filter before count and limit, stable order and per-operation snapshot; verify SQL/HTTP, all discovery and file consumers, Unicode and PDF. |

## Shared acceptance gates

U1–U6 are the exit criteria of CORE-UNIFICATION-01: U1, shared catalogues and authorized query/writer; U2, stable distinct material/placement identity and independent ACL; U3, common document, translation and history stores with atomic finalization; U4, universal constructor and effective context across presentation/discovery; U5, shared template editor and independent package contract; U6, full native/HTTPS/browser/backup and measured load qualification. These are cross-cutting invariants of the single register.

## Boundaries

The four preset directions are news, forum, gallery and blog. They instantiate ordinary common type/catalogue/placement data, not separate applications. A site may create additional reusable definitions and multiple placements; each has its own identity and local settings. The active theme receives authorized models rather than reading arbitrary data or controlling access. Independent application ZIPs must use the shared services and declare their operations; trusted PHP modules are not a security sandbox. UI surfaces and AI use the same domain API. Never provide arbitrary SQL/PHP/shell or credentials to a model or untrusted browser script.

The current shared catalogue is authoritative; do not keep separate hard-coded lists of presets, field types, module groups, locale slots, service names, permissions or operations in implementation. Manuals describe their application. Future work is defined in development-plan.md, not as alternative architecture or a second queue.
