# Development and acceptance plan

This is the only prioritized requirement register. IDs remain stable for traceability. The register describes the current implementation state and remaining acceptance criteria, not a record of past changes or test reports. Current version, build and schema are identified in [README.md](README.md). Current common contracts are in [architecture.md](architecture.md), the [English manuals](en/README.md) and [AI API](ai-core-api.md).

## Execution rules

One common mechanism per operation. Preserve data, authorization, behavior and valid public contracts. Work in `main`; finish each independent application module before moving to the next, together with required core services. Each package includes defects, regressions and measured SQL/size optimization. Batch size is an execution parameter, not a product limit. No migration or reader for cancelled development formats; only supported published transitions retain a verified migration contract. Apply [versioning.md](versioning.md). Do not publish a release as a consequence of a source commit.

| Package | Scope |
|---|---|
| 01 | Shared data model, placements, reader/writer, common constructor |
| 02 | Independent module packages, APIs, ownership, ZIP and recovery |
| 03 | Authorization, security, audit and AI gateway |
| 04 | Constructor, administration, templates, editors, localization and forms |
| 05 | Scheduler, backup, delivery, events and workflows |
| 06 | Discovery, SEO, search, semantic data and measured SQL optimization |
| 07 | Shared files, media, galleries, document identity and derivatives |
| 08 | Accounts, discussions, notifications, subscriptions and collaboration |
| 09 | Additional applications, import, analytics and integrations |
| 10 | Qualification, distribution, licensing and release |

## Requirement register

`IMPLEMENTED / ACCEPTANCE OPEN`: code exists; remaining qualification is required. `PARTIAL / OPEN`: implementation or required scenario remains incomplete. `OPEN`: planned. `PROPOSED / OPEN`: proposal, not an approved runtime/library. No status is closed solely by a unit test, file presence or previous SHA's evidence.

| Priority | ID | Package | Current requirement and remaining acceptance | State |
|---|---|---|---|---|
| P0 | CORE-UNIFICATION-01 | 01 | One data model and constructor, authorized reader/writer, catalogue, editor, four profiles and independent modules. Enforce all D01–D16 invariants in architecture.md; remove competing mechanisms without losing data, access or features. Verify all consumers and recovery. | PARTIAL / OPEN |
| P0 | CORE-ADMIN-CONTEXT-01 | 04 | One live context matrix for site, type, placement and module; independent local settings, permissions, declarations, rendering, forms, search, feeds and API; disabled features retain values. Test registration, CAS, CSRF, revocation and every viewport/locale. | PARTIAL / OPEN |
| P0 | AUDIT-20261130-DOC | 10 | Keep the source inventory, schema, version, runtime, manifests, localized manuals and release procedure consistent; verify documentation-contract.py. | IMPLEMENTED / ACCEPTANCE OPEN |
| P0 | AUDIT-20261130-ENV | 10 | Qualify PHP CLI and web SAPI, PDO and Python SQLite, Node, Chromium/Playwright, extensions and HTTPS on the exact candidate; reuse verified runtime. | PARTIAL / OPEN |
| P0 | AUDIT-20261130-TEST | 10 | Maintain actual current-DDL fixtures, SQL and browser regressions, installer, ZIP and recovery. No lowered budgets, mocked success or temporary writes to source; preserve explicit failed/blocked/not-run distinctions. | PARTIAL / OPEN |
| P0 | AUDIT-20261130-SUNEDITOR | 10 | Qualify the real SunEditor 3 adapter: paragraphStyle, Apply/save/cancel, uploads, version change and prohibition of file-browser/upload plugins. | IMPLEMENTED / ACCEPTANCE OPEN |
| P0 | CORE-ERROR-PAGES-01 | 10 | Unified autonomous errors, closed paths, webhooks and actual HTTPS behavior. | IMPLEMENTED / ACCEPTANCE OPEN |
| P0 | CORE-NAV-FALLBACK-01 | 10 | Fallback only for HTML GET/HEAD to unavailable pages and eligible login/guest navigation. No fallback for API, downloads, protected paths, writes, password recovery or unavailable root; stop polling on denial and avoid replay after FPM errors. | IMPLEMENTED / ACCEPTANCE OPEN |
| P0 | CORE-ADMIN-OVERVIEW-01 | 04 | Overview with exact version/build/schema, structure links, shared maintenance tabs for update, backups, diagnostics and events; no duplicated navigation. | IMPLEMENTED / ACCEPTANCE OPEN |
| P0 | CORE-SEED-01 | 10 | Neutral home and explicitly selected empty structures; no accounts, credentials or user data in the seed. | IMPLEMENTED / ACCEPTANCE OPEN |
| P0 | CORE-SETUP-01 | 10 | Clean HTTPS install, four selectable profiles, shared detailed/CLI constructor, atomic owner creation, repeated setup rejected and conflicting data retained. | IMPLEMENTED / ACCEPTANCE OPEN |
| P0 | CORE-TEST-01 | 10 | Complete native development gate, real installation ZIP and candidate HTTPS boundary; authorized end-to-end flows, vendor editors, load, recovery and live API. Missing mandatory evidence blocks release. | PARTIAL / OPEN |
| P0 | UCM-THEME-07 | 10 | Verify all current profiles and placements, POST/ACL/history/locale, full rendering and recovery on native PHP/PDO/DOM and HTTPS. | OPEN |
| P0 | CORE-SETUP-02 | 05 | Install/update from the reviewed install folder, HTTPS and host ownership verification, one-time owner initialization, controlled cleanup and recoverable update. Verify actual hosting/PHP-FPM. | PARTIAL / OPEN |
| P0 | CORE-UPDATE-01 | 05 | Portable signed update service with independent agent trust, queue, checkpoint, slot verification, rollback, recovery and one-time pinned bootstrap for a supported published baseline. See update-agent.md. | PARTIAL / OPEN |
| P0 | CORE-PROJECT-GROUPS-01 | 03 | Shared account, membership, named roles, invitations, revocation and transactional ownership transfer/archive/recovery with CAS; independent project scope, retained ACL, native and browser qualification. | PARTIAL / OPEN |
| P0 | CORE-ACCESS-UI-01 | 03 | One Access tab per resource; independent audiences and account/group/role grants via the shared resolver and writer. Complete coverage of modules, resources, delegation, revocation and recovery. | PARTIAL / OPEN |
| P0 | CORE-FILE-01 | 07 | One file manager and common identity/tree/versions/payload/ACL/transport; audit remaining consumers, media derivatives, resumable author uploads, trash and scoped backup; verify current and historical references and HTTP. Qualify compact tree/table views and authorized multi-selection operations, uploads and explicit recovery. | PARTIAL / OPEN |
| P0 | CORE-PROJECT-FILES-01 | 07 | Own/shared folders independent of project membership; inherited and explicit grants, logical quotas, current-version copy with new IDs, no inherited foreign grants, archive/restore/purge and owner recovery; finish inter-owner move, history/citations, search and full/scoped recovery. | PARTIAL / OPEN |
| P1 | CORE-ACCESS-02 | 03 | Context permissions for pages, objects, editors, translators, files and extensions; common account UI and live grants. | PARTIAL / OPEN |
| P1 | CORE-ADMIN-URL-01 | 03 | Configurable hidden owner login with collision detection, old-entry closure and safe recovery; URL never replaces authentication. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-AI-ACCESS-01 | 03 | Central AI gateway with task manifests, grants, revocation and epoch; prove SQL/HTTP/API scope isolation. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-AI-ACCESS-02 | 03 | Provider/model selection, current model discovery, custom HTTPS-compatible endpoint, Claude/Kimi, per-task permissions, six locales; qualify live transports and browser UI. | PARTIAL / OPEN |
| P1 | CORE-AI-TRANSPORT-01 | 03 | Secret-free telemetry, Retry-After, retry only safe empty completed DeepSeek JSON with unchanged grant; extend Kimi search/fetch, streaming, batch, files and authorized tools; real failure/limit tests. | PARTIAL / OPEN |
| P1 | CORE-AI-DIAGNOSTICS-01/02 | 03 | Shared immutable health observations, integrity, NVD and redacted AI summaries; Site Diagnostics owns aggregate reports. Complete browser measurements, WebMCP, CSP/Trusted Types, alerts, AI analysis, large reports and native/live coverage. | PARTIAL / OPEN |
| P1 | CORE-API-01/CORE-SECURITY-02 | 03 | Typed versioned API and shared read graph, current actor/origin/ACL, storage and escaping boundaries; extend domain writers and validate real HTTP. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-BACKUP-02 | 05 | Independent verified pre-migration DB checkpoints, SHA-256, private storage, no tokens, retention, verification and staging; test failure recovery. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-BACKUP-03 | 05 | Full coherent archive of DB, media and private files with verified restored tree; shared maintenance UI, switch and rollback, audit dependencies and live recovery. | PARTIAL / OPEN |
| P1 | CORE-BACKUP-04 | 05 | Controlled offline switch to verified staged tree with retained old code/data and explicit reversal; test power-loss recovery. | OPEN |
| P1 | CORE-BACKUP-SCOPE-01 | 05 | Insert-only scoped merge into a separate clone; validate typed external account/group identities and compatible trusted schema; no conflicting overwrite. Extend conflict resolution, identity remapping and controlled switch. | PARTIAL / OPEN |
| P1 | CORE-DB-01 | 10 | SQLite 3.54.1+, direct schema 60, lazy initialization, transactions and runtime checks. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-DB-04 | 02 | Independent core/module schema ownership, transactional initialization and receipts; distinguish absent/uninitialized/empty/detached/corrupt stores and verify scoped restore. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-DB-05 | 01 | Base=target=60; clean complete DDL, exact objects/FK, materials, ACL and placement identity. Reject incompatible development DBs; future published transitions require tested rollback. | PARTIAL / OPEN |
| P1 | CORE-UPDATE-02 | 02 | Verified temporary install/update/core and install/update/modules; permanent receipts, signed payload boundaries and coordinated cleanup; qualify signed transition. | PARTIAL / OPEN |
| P1 | CHAT-BASE-03 | 03 | AI Chat base=target=5; guest and account dialogs/messages/jobs share physical storage with isolated typed scope, core memberships and idempotent jobs. No migration of cancelled development schemas. Verify live AI/HTTP. | PARTIAL / OPEN |
| P1 | CORE-DB-07 | 05 | Shared migration plan and receipts for supported published versions only; verified checkpoint, CAS/rejection of changed plan, CLI/UI, fault recovery and exact DDL. | PARTIAL / OPEN |
| P1 | CORE-FILE-02 | 07 | Private files, core permissions, group quota, protected delivery and coherent backups. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-FILE-04 | 07 | Transactional media-reference index for pages, records and declared extensions; live access, not filename or stale reference alone. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-HOST-01 | 03 | Registered HTTPS origins/subdomains, language, home and origin-bound sessions. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-HOST-02 | 03 | Canonical href and route identity; primary root independent of alias home. Check matching paths, distinct sessions, search, feeds, sitemap and all cross-origin surfaces. Keep shared account identity across configured origins while binding sessions, routes, search scope and locale to the current origin. | PARTIAL / OPEN |
| P1 | CORE-LOGIN-01 | 03 | Owner/public login separation, configurable route and local recovery, publicAccounts policy; HTTP/TLS/TOTP and session revocation. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-PERF-01 | 06 | Shared batched field projection for collections/replies and single object; bounded statement size, no total truncation. Verify exact projection and complete-page SQL budgets. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-PERF-02 | 06 | Batch reference IDs and authorized live locations, canonical URL from the same snapshot; no per-link SQL or retained stale ACL. Verify native PDO, route change, revocation and feeds. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-SECURITY-01 | 03 | HTTPS, cookie/origin/CSRF/method/path controls; one CSP header generator, per-response nonce, no unsafe-inline/eval for scripts, no inline handlers or unsafe DOM sinks; narrow Trusted Types, safe HTML/MathML, isolated preview and supply-chain recovery. Actual HTTP/browser enforcement required. | PARTIAL / OPEN |
| P1 | CORE-USER-01 | 03 | Single account database and lifecycle; administration, sign-in/out and session revocation. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-USER-02 | 03 | Core-managed roles/groups, owner password/factor; extend 2FA and recovery policies to ordinary accounts/personnel, test revocation and delegated AI. Verify recovery codes, use-once behavior and separate owner factor policy. | PARTIAL / OPEN |
| P1 | CORE-USER-03 | 03 | Registration, email recovery and compact self-profile: name, surname, phone, Telegram, MAX, birthday, city, organization, website, bio, private avatar, optional gender, language/timezone; no redundant display-name field. Password/email changes use revision and revoke sessions. Personal collections use common author and live view/submit rights. Complete user catalogues and mail/HTTP acceptance. | PARTIAL / OPEN |
| P1 | CORE-USER-04 | 02 | Isolate untrusted third-party server-side code. Ordinary installed PHP packages are trusted deployment code, not a sandbox. | OPEN |
| P1 | FILE-IDENTITY | 07 | Stable file IDs, versions, controlled references and recovery; verify all consumers and external links. | PARTIAL / OPEN |
| P1 | CORE-ADMIN-R1 | 04 | Separate search/feeds and applications, environment/services/diagnostics/database settings, compact unified collapsible navigation without duplication. | OPEN |
| P1 | DEMO-01 | 10 | Independent install/demo/site.json format 2, five structures, three forums, 38 materials, 19 replies, four images and four home widgets; same shared model, ACL and identity. Verify complete demo install and presentation. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | FORUM-01 | 08 | Forum–subforum–topic–replies in common catalogues and content. Unpaginated subforum directory, independent instances and ACL on shared route; primary removal promotes remaining instance without losing records. Verify navigation, direct links, feeds, edits, deletion and recovery. | PARTIAL / OPEN |
| P1 | AI-GATEWAY-02 | 03 | One versioned typed API and grants/fingerprint/epoch; personal chat public and explicitly delegated account reads. Extend catalogue, writes, durable grants, agents, module APIs, multi-step workflow, machine auth and audit; no raw SQL/PHP/shell or credentials. | PARTIAL / OPEN |
| P1 | AI-AGENT-01 | 03 | Independent agent identity with bounded delegated scopes (origin, placement, records, fields, files, operations, time), revocation and resource policy; intersection with live user/system ACL before/after each operation, no privilege escalation. | PARTIAL / OPEN |
| P1 | CORE-USER-MENU-01 | 08 | Compact guest/account menu, owner-only admin and separate owner session; chat goes to authorized placements; verify authenticated responsive UI. | IMPLEMENTED / ACCEPTANCE OPEN |
| P1 | CORE-REVISION-01 | 04 | Common immutable history, revision comparison, author/audit, draft autosave/CAS/recovery, preview and restore as new revision; complete restoration of fields/groups/translations/files and private previews, size and HTTP checks. | PARTIAL / OPEN |
| P1 | CORE-SECURITY-EXT-01 | 03 | Common input/upload protection, optional WAF/antivirus adapters, quarantine, live authorization; network-level DDoS controls, no required external provider. Evaluate optional WAF/antivirus adapters, abuse and denial-of-service controls with explicit unavailable state. | OPEN |
| P1 | CORE-ANTISPAM-01 | 03 | Common local antispam plus independent captcha provider for registration/login/recovery/forms/replies; one-time scoped proof, expiry/replay/abuse handling, accessibility and explicit failure when required provider unavailable. No second auth service. | OPEN |
| P1 | CORE-AUDIT-02 | 03 | Extend core_operation_events across critical operations, ACL, auth, edits, modules, delivery and AI; typed immutable private receipts, verified actor, version and execution ID, no secrets/content; access-controlled reports and denial/revocation coverage. | PARTIAL / OPEN |
| P1 | CORE-CACHE-01 | 06 | Separate public/private cached projections by revision, origin, locale and rights; immediate revocation, measured latency and no duplicate SQL mechanisms. | OPEN |
| P2 | MOD-AVATARS-01 | 04 | Optional 34 grayscale vectors in four collections plus neutral mode, six locales, preview 64/32 px; privacy-minimal gender/birthday input, own upload takes precedence, neutral fallback for unavailable provider. Verify settings, ACL and browser. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-ADMIN-UX-01 | 04 | One core screen catalogue, grouped admin functions and form controls; verify HTTP, locale, browser and delegation. Keep compact contextual language and structure selection. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-BLOCK-01 | 01 | Universal types, fields and @content placements; no mandatory subject-specific packages. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-BLOCK-02 | 01 | Flexible filters, related records and visual source selection; verify all search/feed/file consumers. | PARTIAL / OPEN |
| P2 | MOD-BOUNDARY-01 | 02 | Independent packages use core services only; ownership, public-address/format/delivery contracts, manifest/template ZIP and detached operation; no peer calls or data access. | PARTIAL / OPEN |
| P2 | CORE-CAP-01 | 02 | Typed uses/capabilities and declarative providers; no automatic grants. Verify install, failure, disable and re-enable. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-COMPONENT-TREE-01 | 04 | Nested component groups and subtree moves; verify large topologies, virtualization, browser usability. | PARTIAL / OPEN |
| P2 | CORE-COMPONENTS-01 | 04 | Reusable compositions, button groups, text/images and typed actions; extend visual constructor. | PARTIAL / OPEN |
| P2 | CORE-CONTENT-01 | 01 | Shared types, fields, records, classification, revisions, comments, ACL, indexes and files. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-CONTENT-02A | 01 | Standard definitions and views, user submissions and moderation through common services. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-CONTENT-02B | 01 | Author system/extra fields, profiles, replies, authorized object/media picker; complete visual conditions, relation editor and uploads. | PARTIAL / OPEN |
| P2 | CORE-CONTENT-03 | 01 | Four profiles, eleven collection modes, six detail modes; complete end-to-end field, ACL, form, search, feed, files and recovery coverage. Use the same model for wiki, announcements, document and video catalogues; do not make separate table families for these directions. | PARTIAL / OPEN |
| P2 | CORE-CONTENT-03A | 01 | Shared gallery/album records, verify navigation and actions. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-CONTENT-03B | 01 | Shared forum records and discussion; complete topic/reply scenarios under MOD-FORUM-01. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-CONTENT-03C | 01 | Typed pages, explicit/reverse relations, object picker and shared composition; complete UX and acceptance. | PARTIAL / OPEN |
| P2 | CORE-CONTENT-CHOICES-01 | 01 | Stable options, translations, multiple choices and visual picker; extend and verify. | PARTIAL / OPEN |
| P2 | CORE-CONTENT-LAYOUT-01 | 04 | Independent layout options per placement, flexible views and interactive layout editor. | PARTIAL / OPEN |
| P2 | CORE-CONTENT-LAYOUT-02 | 04 | Thumbnails, typed fields/groups, adaptive layouts, localized typed-page values and efficient projections. | PARTIAL / OPEN |
| P2 | CORE-DB-02 | 01 | One database with core services, owned module data and queues; eliminate redundant logical storage and readers under CORE-DB-03. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-DB-06 | 01 | Universal pages, navigation, translations, placements and route rename in SQLite with correct cascade. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-FORMS-01 | 04 | Universal intake and typed server validation, queue and common controls; complete attachments, conditions, relations, idempotency and authorized AI actions. | PARTIAL / OPEN |
| P2 | CORE-ORDER-01 | 01 | Stable sort/pin, visual parameter selection and concurrent edits. | PARTIAL / OPEN |
| P2 | CORE-PROFILE-01 | 01 | Shared profile fields, catalogues, cards, relations and ACL without mandatory profile module. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-PROFILE-02 | 01 | Translated profile labels and values through common records; verify equivalent locale projections. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-PROFILE-EXT-01 | 03 | Typed private self-profile exports and safe read plan; extend public profile, GitHub consent, complex interactive sections and actual provider/browser checks. | PARTIAL / OPEN |
| P2 | CORE-ADMIN-TABLET-02 | 02 | Grouped module list, activation, schema preparation, settings and confirmed removal with data retention; preserve structure context and host permissions; verify six locales and four viewports. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-STRUCTURE-ADMIN-01/CORE-ADMIN-ICONS-01 | 04 | Shared constructor, instance actions and SVG icon catalogue; real browser/delegation tests. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-PLACEMENT-TREE-01 | 01 | Independent placement identity and tree, reusable type/catalogue combinations, route/parent changes, ACL, no cycles; explicit rebind with revision, retained data and audit; complete all consumers and restoration. | PARTIAL / OPEN |
| P2 | CORE-THEME-02 | 04 | Full minimal layouts, 11 collections and 6 detail views, forum statistics and image navigation, event date; extend unread, subscriptions, calendar, filters and subject actions without separate engines. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-UNIFIED-FORMS-01/02 | 04 | One controls and typed validation layer, escaped attributes, checkbox and multiple choice preserve exact field identities; verify actual server writes and all forms. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-UX-02/03 | 04 | Responsive navigation and compact tabs/forms, light/dark/system appearance, independent text scale and density; preserve selected context and test all screens, vendor editors and tablet layout. | PARTIAL / OPEN |
| P2 | CORE-VIEW-01 | 04 | Neutral common object models and specialized presentation, not separate data engines. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | MOD-CAT-01 | 01 | Shared catalogues and @content rather than mandatory subject modules; trusted record extensions use core API. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | MOD-CAT-02A | 01 | Nested categories, typed values, filters, editors, translations and access. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | MOD-CAT-02B | 01 | More conditions, relations, choice/range filters, bulk changes, scheduled publication and feed selection. | PARTIAL / OPEN |
| P2 | MOD-FORM-01 | 04 | Universal forms with status, consent, conditions, attachments, routing and actions; share CORE-FORMS-01. | PARTIAL / OPEN |
| P2 | MOD-PROFILE-01 | 01 | Extend common profile field/relation constructor, options, filtering, import/export and revisions. | PARTIAL / OPEN |
| P2 | SITE-BUILDER-01 | 04 | Install/setup and shared constructor, nested routes, independent theme selection, extensions, large forms and delegation. | PARTIAL / OPEN |
| P2 | UCM-01 | 01 | Common parameter catalogue, stable IDs, local assignments and reuse; verify all links and supported migrations. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | UCM-02 | 01 | Shared author writer and profiles; complete visual conditions/required fields and attachment submission. | PARTIAL / OPEN |
| P2 | UCM-03 | 01 | Replies in common record table, ancestry, moderation, typed fields and files; test hidden ancestor, search, publication and restore. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | UCM-04 | 01 | Common @parameter selectors, sorting, fields, groups, public filters, rendering and authorized related selections. | PARTIAL / OPEN |
| P2 | UCM-THEME-01 | 04 | One collection/detail renderer using active template.json and required files; verify complete site. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | UCM-THEME-02 | 04 | One presentation-functions.json catalogue, common fields/slots/views and theme-owned components; compare editor, forms, render and module capabilities in real contexts. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | UCM-THEME-03 | 04 | Shared rendering function flags and effective policies, verify HTTP/ACL, filters, disabled actions and feeds. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | UCM-THEME-06 | 04 | Four default output/input profiles from catalogue; reset only selected presentation, preserve definitions, data and ACL. | IMPLEMENTED / ACCEPTANCE OPEN |
| P2 | CORE-SEMANTIC-01 | 06 | One authorized semantic projection for HTML, JSON-LD/Schema.org and typed API; extend relations, files, replies, pages, writes and SEO, verify equivalence of views. Use shared canonical/hreflang, Open Graph and structured metadata with correct origin and locale. | PARTIAL / OPEN |
| P2 | CORE-SCHEDULER-01 | 05 | Shared durable tasks, lease/CAS, idempotency, pause/resume/cancel/retry, UTC recurrence and events. Extend subscriptions, calendars, backup/media/agent jobs and individual schedules; live workers and no replay after uncertain external effects. Support personal reminders/notes and scheduled drafts, recurring calendar dates and exceptions under explicit authorization. | PARTIAL / OPEN |
| P2 | CORE-PROVENANCE-01 | 07 | Shared human/AI/mixed/unknown provenance, declaration vs verified evidence, licensing, source/version, transformations and optional C2PA; do not infer origin from missing metadata. | OPEN |
| P2 | CORE-MEDIA-02 | 07 | Multi/resumable uploads with per-file progress, original and variants (WebP/AVIF), responsive sizes, lazy load except LCP, MIME/metadata/ACL; common derived cache, delivery and GC, real HTTP/load. Qualify srcset/AVIF, EXIF orientation, quality and image size policy. | PARTIAL / OPEN |
| P2 | CORE-NOTIFICATIONS-01 | 08 | One notification icon near profile, unread state, authorized per-user/origin links, read marks and shared subscriptions; no guest disclosure. | OPEN |
| P2 | CORE-CONTENT-COPY-01 | 01 | Copy page/material as new draft with new ID and authorized chosen fields/files; never copy others' permissions, history, publication or receipts. Do not copy other authors’ replies, moderation reports, permissions or publication state into a new identity. | OPEN |
| P3 | CORE-BRANDING-01 | 04 | Logo/icon, theme, footer feeds and safe typed integrations; verify real browser/HTTP. Verify original emblem, favicon sizes, contrast and public indexing of authorized assets. | PARTIAL / OPEN |
| P3 | CORE-EDIT-01 | 04 | Core WYSIWYG plus optional local Jodit 4 and SunEditor 3 adapters; no mandatory external editor. | IMPLEMENTED / ACCEPTANCE OPEN |
| P3 | CORE-EDITOR-VENDOR-01 | 04 | Independent reviewed vendor ZIP with license/NOTICE/SBOM, manifest/hash, local trusted adapter and no mandatory dependencies; finish install/activate/rollback and real vendor tests. See vendor-package-contract.md. Use explicit trusted local asset/adapter binding; no uncontrolled remote asset autoload. | PARTIAL / OPEN |
| P3 | CORE-EDIT-02 | 04 | Real Jodit/SunEditor Apply/save/cancel, conflict, HTML round trip, isolation and protected uploads. | PARTIAL / OPEN |
| P3 | CORE-THEME-01 | 04 | Theme catalogue templates/themes.json, theme-owned components, shared dispatch, private drafts; complete switching/recovery, independent themes and native rendering. | PARTIAL / OPEN |
| P3 | UCM-THEME-04 | 04 | Context editor, tree, search, export, private draft CAS; split source/diff, resize, independent/synced scroll, line numbers and changed lines; verify real admin HTTP. | IMPLEMENTED / ACCEPTANCE OPEN |
| P3 | UCM-THEME-05 | 04 | Shared code-view highlighting/diff, completion, history, translation, isolated preview, exact candidate/rollback with independent confirmation; complete actual site switching and localization. | PARTIAL / OPEN |
| P3 | CORE-COLLAB-01 | 08 | Collaborative editing of any record with live ACL, opt-in cursors/presence TTL, conflict-safe revisions, reconnect/recovery and drag/drop media. | OPEN |
| P4 | CORE-AI-WEB-01 | 03 | Common authorized web search/read evidence, DeepSeek adapter; other providers, real API, SSRF and prompt-injection defenses. | PARTIAL / OPEN |
| P4 | CORE-I18N-01 | 04 | Translations of common pages and six interface locales. | IMPLEMENTED / ACCEPTANCE OPEN |
| P4 | CORE-I18N-02 | 04 | One positional core/module/theme locale format, dynamic definitions in DB, lossless compressed immutable catalogues and editable theme strings; stable aliases/positions, negotiation including q=0, validate provider/locale changes. Verify regional variants, language fallback, contextual language switching, RTL support where provided and Accept-Language exclusions (including q=0). | PARTIAL / OPEN |
| P4 | CORE-I18N-03 | 04 | Shared album/caption translations and discovery. | IMPLEMENTED / ACCEPTANCE OPEN |
| P4 | CORE-I18N-04 | 04 | Complete translations of materials, catalogues, choices, placements and feed metadata. | PARTIAL / OPEN |
| P4 | CORE-LOCALE-02..06 | 04 | Only current positional catalogue, stable IDs and dynamic data translations; no historical dev readers; verify current packing and supported published changes. | IMPLEMENTED / ACCEPTANCE OPEN |
| P4 | MOD-AI-01 | 03 | Authorized task profiles/prompts, attachments, languages, cost control, notifications and actual model API. | PARTIAL / OPEN |
| P4 | MOD-I18N-01 | 04 | All shared records, variants, placements and feeds support current localization contract. | PARTIAL / OPEN |
| P4 | AI-WORKFLOW-01 | 05 | Shared scheduled AI workflow with allowed selection, plan/diff, evidence, validation, approval/policy, CAS, receipts, expense, cancellation and reversible changes; bind each claim to source and exact revision, revalidate changes, no I/O in SQLite transactions. | OPEN |
| P5 | CORE-CHAT-01 | 08 | Common human/AI dialog, roles/membership, quotes, messages/jobs and receipts, isolated guest/account scope; extend realtime, private attachments, forum link and UI, verify recovery/load. | PARTIAL / OPEN |
| P5 | CORE-CHAT-02 | 03 | One ai-chat module with three-pane account and two-pane guest modes, AI/operator/off, session isolation, quotes and expiry; schema 5 installed directly, no dev migration. Verify actual model/HTTP/mobile and concurrent jobs. | IMPLEMENTED / ACCEPTANCE OPEN |
| P5 | CORE-CHAT-03 | 08 | Live conversation refresh, drafts, notifications, guest search, operator queue/handoff, scheduled cleanup and access per request. | OPEN |
| P5 | CORE-CHAT-SEARCH-01 | 08 | Search within authorized current conversation, works without AI. | IMPLEMENTED / ACCEPTANCE OPEN |
| P5 | CORE-CONTENT-FEEDS-01 | 06 | One optional feeds package, RSS and JSON Feed independent formats with common visibility and attachments; verify disable/absence/re-enable and HTTP. | IMPLEMENTED / ACCEPTANCE OPEN |
| P5 | CORE-CONTENT-IMPORT-01 | 09 | Common draft import with receipt/revision, no duplicate or overwrite. | IMPLEMENTED / ACCEPTANCE OPEN |
| P5 | CORE-DB-03 | 01 | Common typed SQL reader/writer and direct indexed queries, batch fields/catalogues/ACL/relations, diff writes and paging. Audit all N+1, backup, search memory and read-only open; preserve access and results. | PARTIAL / OPEN |
| P5 | CORE-DELIVERY-01 | 05 | One durable delivery scheduler, Telegram/MAX providers, shared receipts and explicit unknown-result reconciliation; add email/webhook, recipients and individual scheduling, real delivery. | PARTIAL / OPEN |
| P5 | CORE-DISCUSSION-QUOTE-01 | 08 | Authorized parent quote, arbitrary/multiple quotes and nested forum UI. Support safe code and spoiler presentation, without bypassing ancestor visibility. | PARTIAL / OPEN |
| P5 | CORE-FEEDS-02 | 06 | Combined placements, full safe text and public attachments; visual selection and acceptance. | PARTIAL / OPEN |
| P5 | CORE-FILE-03 | 07 | Author picker for authorized published file/reference; complete new author uploads, private chat attachments, orphan cleanup and coherent restore. | PARTIAL / OPEN |
| P5 | CORE-IMPORT-02 | 09 | Source aliases, explicit target field/group mapping, large queues, visual mapping and no artificial total limits. | PARTIAL / OPEN |
| P5 | CORE-MOD-01 | 08 | Common forum/gallery/chat/moderation with correct queue and access; verify current revision. | IMPLEMENTED / ACCEPTANCE OPEN |
| P5 | CORE-MOD-02 | 08 | Public-module search, notifications, translations and user attachments; full qualification. Keep social integrations and optional moderation rules/appeals independent of common account and content services. | OPEN |
| P5 | CORE-SEARCH-01 | 06 | Search published pages, author tabs and provider fields configured by owner; public attachments follow live ACL. | IMPLEMENTED / ACCEPTANCE OPEN |
| P5 | CORE-SEARCH-02 | 06 | Authorized common search, pagination/ranking, Unicode and private PDF cache; filter before counts and results, verify all providers, file delegation and load. Qualify date/author/typed-field filters and indexing against current permission-aware queries. | PARTIAL / OPEN |
| P5 | CORE-SITEMAP-01 | 06 | Independent sitemap HTML/XML/parts, search-console submission/monitoring, URL inspection, IndexNow, registered origins, private connections and history. Site Diagnostics alone composes reports. Distinguish accepted request from indexing; verify actual providers, disable/reinstall and HTTP. | PARTIAL / OPEN |
| P5 | MOD-CHANNEL-01 | 05 | Shared Telegram/MAX/email queues, scenarios, retry, journal, schedules and recipient authorization; live delivery. | PARTIAL / OPEN |
| P5 | MOD-DOC-01 | 07 | Document versions, nested categories, metadata, comparison and download ACL in common model. | OPEN |
| P5 | MOD-EVENT-01 | 05 | Calendar via shared constructor: duration/timezone, recurring exceptions, archive, registration and notifications. | OPEN |
| P5 | MOD-CODE-01 | 04 | Independent code module: publish/edit/download/compare with immutable revision quotes, shared project files/groups/history/ACL/search and optional highlighting; never execute code on CMS origin. | OPEN |
| P5 | MOD-GITHUB-01 | 04 | Independent GitHub module: verified connection, repository/branch/tree/files/README/license/commits, stars/forks and authorized 14-day traffic, public placements only for public resources, private user scope and revocation; no dependency on code/vendor. | OPEN |
| P5 | MOD-CODE-RUNNER-01 | 04 | Proposed independent execution module with explicit run, terminal, isolated HTML/CSS/JS preview, WebAssembly/Python and optional isolated executor; shared ACL/files/projects/revisions/API/receipts, separate origin, strict security, resource budgets and verified isolation. No execution of user PHP/JS on CMS origin. | PROPOSED / OPEN |
| P5 | MOD-EXT-01 | 02 | Root ZIP review/attach/update/remove, compatible schema and owned files/templates, verified archive, transaction/checkpoint/recovery. Qualify interrupted operations, supported rollback, exports, detached stateful packages and untrusted-code isolation. | PARTIAL / OPEN |
| P5 | MOD-FORUM-01 | 08 | Subforums via shared hierarchy, subscriptions, notifications, delegated moderation, reports, edit history, attachments and chat link. | PARTIAL / OPEN |
| P5 | MOD-GALLERY-01 | 07 | Nested albums, tags, filters, bulk edits, originals and variants in shared media model. Support protected client selections/approvals and optional Lightroom integration only through shared grants and file services. | OPEN |
| P5 | MOD-NEWS-01 | 09 | Digest queue and source mapping, schedule, diagnostics and safe retry; evidence and draft/revision workflow, actual external API tests. | PARTIAL / OPEN |
| P5 | MOD-PUB-01 | 06 | Common RSS/JSON and selection widgets, visual source/field/order configuration and full acceptance. | PARTIAL / OPEN |
| P5 | CORE-SUBSCRIPTION-01 | 08 | Common subscriptions to material/author/topic/group/saved queries; double opt-in, unsubscribe, preferences and consent receipts; shared notification/delivery queue without duplicates or access leaks. | OPEN |
| P5 | CORE-ANALYTICS-01 | 09 | Optional private aggregate visits/search/engagement/health, minimal identifiers/retention, authorized reports/export/purge, no mandatory trackers; verify load and accuracy. | OPEN |
| P5 | CORE-CHAT-PANEL-01 | 08 | One optional floating chat with four corner settings, account collapsed by default and eligible guest initially bottom-right; retain dialog when closed/reopened, keyboard/mobile/access, no automatic AI transfer. | OPEN |
| P5 | MOD-CDN-01 | 07 | Optional CDN adapter for public media variants, invalidate on revision; private attachments never in public cache. | OPEN |
| P5 | MOD-REPUTATION-01 | 08 | Optional reactions/reputation and configured trust policy, common events/ACL; no automatic privilege gain or global restriction. | OPEN |
| P6 | CORE-ASSET-01 | 10 | Shared SVG icons, clean generic distribution, preview images and verified packaging. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-DISTRIBUTION-01 | 10 | Reproducible source/runtime ZIP, exact manifests and hashes, lossless locale compression, licensing/signatures and final tree acceptance. | PARTIAL / OPEN |
| P6 | CORE-LEGACY-01 | 10 | Regression of all current universal types, modes, fields, relations and actions. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-LEGACY-02A | 10 | Regression of common compositions, buttons, actions, groups and reusable blocks. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-LEGACY-02B | 10 | Regression of common source/import contract; no competing unused readers. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-LEGACY-03 | 10 | Regression of common theme, forms and contact delivery. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-LEGACY-04A | 10 | Regression of common exports, RSS/JSON and delivery providers. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-LEGACY-04B | 10 | Verify package inventory and common publishing/catalogue/feed completeness. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-LICENSE-01 | 10 | MIT, NOTICE, source/license inventory, dependency origin and rights review; technical audit does not establish legal rights. | PARTIAL / OPEN |
| P6 | CORE-LICENSE-REWRITE-01..04 | 10 | Verify independently owned implementation, provenance, equivalent behavior and license boundaries. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-SIZE-01 | 10 | Measure exact unpacked and compressed distribution; remove duplication without dropping functionality or imposing fixed size goal. | IMPLEMENTED / ACCEPTANCE OPEN |
| P6 | CORE-SIZE-02/03 | 06 | Refactor shared views/API/storage/controls; measure actual savings and preserve documented contracts. | PARTIAL / OPEN |
| P6 | CORE-STRUCTURE-01 | 02 | Group core services by responsibility, verify references and reduce duplicate mechanisms. | PARTIAL / OPEN |
| P6 | CORE-VIEW-02 | 04 | Separate mixed HTML generators, JavaScript and controllers, common names and no duplicated rendering. | OPEN |
| P6 | UCM-05 | 10 | Complete integrated acceptance, package size and scoped recovery using existing gate and manifests. | PARTIAL / OPEN |

## Sequential module work (B07-EXT)

The following acceptance criteria refine the IDs above, not a second status register. Complete current public address/SEO services and Site Diagnostics before moving to another application module. Security and core contracts are developed with their consumers. SPS-Expert.com is only a functional reference, not a code, data, design, or test target.

| Criterion | Required result |
|---|---|
| B07-EXT-01 | Common origin/locale-aware canonical public catalogue, explicit exclusions for private/preview/service/empty pages, stable material IDs, title/description/H1, hreflang, internal links, Schema.org, accurate lastmod and robots.txt without overwriting manual directives. |
| B07-EXT-02 | Sitemap overview/submission/monitoring/history/settings, one profile per registered origin, current XML/index/parts and validation, URL count/size/revision, confirmed ownership, chosen/all connected providers, individual result/history, observed URL status/reasons and timestamps; do not equate acceptance with indexing. Owner-read diagnostic exports, no reports or duplicate data in sitemap. |
| B07-EXT-03 | Google Sitemaps and URL Inspection, Yandex Webmaster API v4, supported Bing REST; explicit unavailable metrics and quota/backoff/receipts. No deprecated ping or unsupported SOAP/POX. Fixed HTTPS endpoints, private credentials, DNS/TLS checks and no network in write transaction. Live provider qualification required. |
| B07-EXT-04 | IndexNow integrated into sitemap; added/changed/deleted public URLs, per-origin key route, common queue, manual retry/history, cancellation/revocation. |
| B07-EXT-05 | Site Diagnostics crawl/resume/pause/cancel/schedule, registered origin scope, HTTP/TLS/redirect/status, robots/sitemap/HTML canonical/noindex/metadata, duplicate fingerprints, JSON-LD, broken links/assets, image size and alt, real browser performance and CSP/Trusted Types evidence; distinguish unavailable/partial/lab/field measurements. One report owner, typed source observations, JSON/CSV filters/paging/history, no raw secret/content or external request merely to export. Static embedded resource HEAD and declared image sizes, plus common redacted crawl AI analysis implemented in development; verify native execution. Responsive candidates remain unmeasured. Complete Lighthouse/WebMCP/CWV, alerts and large-site load. |
| B07-EXT-06 | Audit every optional module: uses/operations/read graph, ACL/CAS, scheduler, transport, locale, events, backup and lifecycle. Typed UI surfaces for profiles, blocks, header/footer/side zones, tabs/context actions, admin settings. No empty disabled zones or arbitrary HTML; complete forms/write actions, admin context and real provider tests. |
| B07-EXT-07 | Password policy shared across registration/recovery/change/admin; Unicode and CAS, no invalidation of valid existing credentials merely due to new policy. Independent captcha through CORE-ANTISPAM-01. |
| B07-EXT-08 / CORE-WEBMCP-01 | Browser WebMCP through one typed core API catalogue and adapter. Feature detection for document.modelContext.registerTool; versioned schema, lifecycle/AbortSignal, atomic registration/revocation, supported declarative forms, Permissions-Policy tools and iframe boundary; origin/session/live ACL/CSRF/revision/idempotency and confirmation of significant effects; no supplied actor/role, raw SQL/PHP/HTTP or secrets. Ordinary UI fallback. Verify real browser, missing API, failure, logout, revoked grants and disabled modules. |
| B07-EXT-09 | CORE-SECURITY-01: actual public/admin/auth/preview/error CSP, per-response nonce, report-only audit then enforced, no unsafe-inline/eval or handlers, narrow named Trusted Types policy without passthrough. Distinguish declared header and enforced browser behavior; test mutation XSS and all editor/vendor/preview flows. |
| B07-EXT-10 / CORE-EDITOR-HTML-01 | Strengthen existing system/editor-html.php and shared safe DOM adapter, one namespace-aware server policy for paste/import/AI/save/preview. Reject scripts/events/foreign namespaces and active URLs/CSS, parser differentials; preserve safe links, images, tables with spans and strictly structured MathML. Verify editor round trips with vendor absent/present. |
| B07-EXT-11 | Shared editorial claim/evidence service: exact source digest/version/time, evidence snippets, assertions with names/numbers/dates/units, independence/authority/conflicts/freshness, explicit unsupported/contradictory/review states. Human review/diff/confirmation, invalidation on source or text change, no fabricated evidence or secret access. All AI publishing consumers use it. |
| B07-EXT-12 | News Digest common scheduler and cms_external_run_reserved; source revision/CAS, identity deduplication, atomic receipts, I/O outside transaction, no uncertain replay or overwrite of edited/rejected/published records. Check authorization, source/model change, evidence and approval on exact revision, recovery and explicit retry. |

## Release acceptance

Use [acceptance-stand.md](acceptance-stand.md) for executable procedures. Qualify the exact candidate, including the actual compact tree if that form is distributed. Verify source/ZIP/DDL, native PDO, integrity/FK, current ACL, all browser modes, HTTPS and authenticated flows, live integrations, real vendor editors, backup and signed update recovery. Benchmark full HTTP profiles with 1/20/100 structures, larger catalogue and concurrent read/write, and report latency, memory, SQL and exact result equivalence. Retain reports outside source with full SHA, build, environment and bundle SHA-256. A development-gate pass does not complete the release gate.
