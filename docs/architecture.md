# Architecture and ownership

SkyBridge CMS is a PHP application with its own core, universal relational data model and optional independent packages. Fresh installations create schema 70 on SQLite or on a reviewed empty PostgreSQL database. The site uses the backend selected during setup. Ordinary website functions work without AI, a third-party application framework or an external server database. The core is the only owner of shared identities, authorization and common operations; templates own presentation; application modules own specific behavior and their private data. The [platform requirements](development-plan.md) describe permanent implementation boundaries.

## Database subsystem and core contracts

See [Database and core contracts](architecture-core.md) for backend ownership, common schemas, storage, typed operations and permissions (including `core_scoped_roles`).

## Mandatory source-file size

The maximum size of every executable source file is **30,000 bytes** (decimal 30 KB). All executable code, scripts, SQL execution scripts and tests must be split by responsibility when exceeding this limit. Presentation templates, documentation, CSS, localization, declarative data and release artifacts are exempt; standalone executable scripts remain covered, including tools under docs and scripts in template assets. Do not disguise logic as exempt material or use minification or compression to meet the limit. The transition gate rejects new oversized executable files and growth of existing executable debt; strict qualification requires zero remaining executable violations. See [Source file size policy](source-size.md).

## Shared implementation invariants

The following invariants apply to every consumer of common services. Preserve subject-specific policy without competing implementations.

| Check | Invariant and verification requirement |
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
| D11 / Events | One immutable core journal and private external receipts, no raw messages/secrets; global intake identities retain a private acceptance/closure digest independent of receiver and queue row. Acceptance is atomic with enqueue and closure with queue removal. Missing or closed receipts prohibit delivery of recovered rows. Public generation only for visible changes. Verify rollback and recovery. |
| D12 / Network | `system/network/transport.php` common HTTPS transport; `network/profile-format.php` and `network/profiles.php` own reusable private profiles and explicit provider route assignments. Fixed purpose-specific endpoints, TLS and HTTPS-proxy verification, DNS pinning/SSRF policy, credentials, generation, response/time budgets and bounded safe retries; anonymous document reads share one DNS-pinned HTTPS loop with per-hop domain policy, redirect-loop and deadline guards; live verification remains required. |
| D13 / Challenges | `account-challenges.php` and `core_account_challenges`, typed purpose/subject/origin, expiry, credential stamp and atomic consume; native device/grant/refresh state remains separate from browser sessions and is included in shared security revocation and excluded from backup; mail/HTTP tests. |
| D14 / Backup | Common physical and logical object catalogue, stable identities, dependencies, hashes, coherent snapshot and scoped insert-only merge. Never silently widen a selection or overwrite conflicting data. Verify complete restore, reactivation and controlled switch. |
| D15 / Derived data | Shared `system/storage/derived-cache.php` source descriptor and key, live authorized version, safe path and lock; no materialization on cache hit. Image/PDF generation and pruning preserve originals/current variants. |
| D16 / Query | One typed permission-aware predicate, pagination, ranking and plain-text conversion. Filter before count and limit, stable order and per-operation snapshot. Ordered first-window reads reuse the bounded source planner, merge entry IDs with the same SQL ordering, preserve first-authorized-source provenance and avoid an unnecessary exact total. Verify SQL/HTTP, all discovery and file consumers, Unicode and PDF. |

## System requirements

The common requirements are: U1, shared catalogues and authorized query/writer; U2, stable distinct material/placement identity and independent ACL; U3, common document, translation and history stores with atomic finalization; U4, universal constructor and effective context across presentation/discovery; U5, shared template editor and independent package contract; U6, full native/HTTPS/browser/backup and measured load qualification. 

## Boundaries

The four preset directions are news, forum, gallery and blog. They instantiate ordinary common type/catalogue/placement data, not separate applications. A site may create additional reusable definitions and multiple placements; each has its own identity and local settings. The active theme receives authorized models rather than reading arbitrary data or controlling access. Independent application ZIPs must use the shared services and declare their operations; trusted PHP modules are not a security sandbox. UI surfaces and AI use the same domain API. Never provide arbitrary SQL/PHP/shell or credentials to a model or untrusted browser script.

The current shared catalogue is authoritative; do not keep separate hard-coded lists of presets, field types, module groups, locale slots, service names, permissions or operations in implementation. Manuals describe their application. The normative platform requirements are documented in [development-plan.md](development-plan.md).

## Administration navigation

Use the [shared administration navigation and update centre contract](admin-updates.md): deployment-owned route allowlists, live catalogue-derived module tabs, a single owner and active context per controller, and separate editable public navigation.

## Universal platform and site compositions

See [Platform composition and presentation](architecture-composition.md).

## Constructor, editor and visualizer

The three independent core responsibilities are defined in the [composition architecture](architecture-composition.md#constructor-editor-and-visualizer). The common visualizer foundation is described in [visualizer.md](visualizer.md).

## Generic format services and Library

See the [composition architecture](architecture-composition.md#generic-format-services-and-library).

## Optional technical services and open edition

See the [composition architecture](architecture-composition.md#optional-technical-services-and-open-edition).

## Common calculation execution

The universal `calculations` service is part of the core, not a thematic block. Optional trusted blocks register pure operations in the existing typed API and may opt them into the calculation service. Applications declare exact operation and block pins; the service coordinates execution, not formulas. Synchronous batches and independent durable calculation items use the same read dispatcher and existing scheduler identity, lease, controls and event journal. Checkpoints are typed child rows, not a second queue or duplicated result store. Each run pins the operation, dependency closure, code/setting/data revision hashes, and runtime identity; the worker reauthorizes before compute and commit. Native write exposure is restricted to the reviewed calculation submit/control adapters with live scoped bearer authorization. Pure calculations use short read snapshots outside writer transactions. Typed continuation state and committed step counts reuse the same child rows; completed JSONL exports reuse the private workspace writer. The optional trusted remote endpoint is explicitly selected, authenticates pure requests/responses over verified HTTPS and returns results through the primary lease fence. Indexed transactional admission reserves active jobs, items and declared step bounds for both local and remote scheduled execution at account and site scope. Logical retained input/checkpoint/result bytes are derived from indexed calculation items; growing writes are quota-checked, terminal cleanup preserves the idempotent scheduler identity and receipt. The common local execution scope bounds synchronous calculations, scheduled local slices and trusted receiver concurrency with existing private locks and retry. Aggregate CPU-time/throughput and multi-host qualification, arbitrary binary results, live remote deployment and full runtime acceptance remain open. See [calculations](calculations.md).

### Neutral account avatar

The account core keeps ownership, upload precedence, authorization and optional-provider selection. Its neutral fallback loads the fixed `components/icons/avatar-neutral.svg` asset of the active registered theme via the common theme resolver. Every registered theme must supply its own readable static SVG; an incomplete theme is excluded by the existing discovery checks. The core contains no neutral drawing and the optional Avatars package does not own it. The asset is trusted deployment artwork, not arbitrary uploaded SVG or executable PHP. No account data, storage schema or module contract changes are required.
