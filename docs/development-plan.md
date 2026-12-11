# Platform requirements

## Core and data

- One core, one authoritative database per installation and one shared logical
  model. Use the common service for typed records, relations, identities,
  authorization, history, translations, files, search, events and scheduling.
- Keep common and module data ownership distinct. Modules neither select a
  separate database nor read another module's storage. Use reviewed writers,
  typed parameters, explicit transactions, revision checks and bounded reads.
- Apply current access predicates before counting, limiting, rendering,
  exporting or selecting evidence. Revocation must affect subsequent access.
- Preserve immutable identities, original file bytes, source revisions,
  coherent backups and controlled restore. Do not retain obsolete internal
  development formats as alternate runtime paths.
- The [architecture](architecture.md) and [database contracts](database-scaling.md)
  define ownership and backend requirements. SQLite is installable;
  PostgreSQL physical schemas do not independently authorize installation.

## Modules and technical libraries

A module is an independent optional package with a manifest, declared
services, version requirements, owned data, permissions, localized resources,
API operations and any owned template files. Attach, activate, configure,
disable and remove it through the normal manager. Do not replace core files,
introduce direct peer-module imports or silently enable unrelated packages.
See [module package requirements](module-package-layout.md) and the
[module reference](modules-reference.md).

Geometry, Position, Astronomy and Astrology are optional registered technical
blocks with the same exact operation versions and declared dependency closure.
Shared technical computations belong to independently selectable blocks;
application workflows and records belong to modules. A new subject uses
the existing declaration, loader and dispatcher. If the common contract
requires development, the change must apply generally to every block.
The core dispatcher coordinates typed calls; it does not duplicate formulas.
See [technical blocks](core-service-blocks.md) and [unified API](core-api-reference.md).

## Templates and output blocks

A theme supplies the required presentation files, localized labels, declared
variants and a single reviewed setup recipe. Site configuration selects
compatible blocks and modules; activation is explicit. Templates consume
authorized prepared view models and must not query arbitrary SQL or grant
access. Every placement has independent settings, identity and visibility.
Support the declared collection/detail and account surfaces, input actions,
unavailable states and all six languages. See [presentation reference](presentation-reference.md).

## Visualization, integrations and AI

The constructor owns structures and selection; the editor owns content and
template authoring; the visualizer owns neutral graphical representation.
Use versioned typed datasets, source revisions, explicit coordinate frames,
bounded rendering and shared selection/time state. No renderer creates new
data rights. Veda currently owns the subject-specific composition and
renderer integration. The planned extraction below moves reusable presentation
capabilities into the common visualizer and thematic providers, leaving Veda
as a consuming module. Providers and datasets require verified origin,
integrity, compatible licensing and explicit admission.

AI Chat and other AI consumers use the [common AI API](ai-core-api.md) with
reviewed operations, live rights, data scopes, explicit selected evidence,
provider configuration and quotas. No unrestricted code execution, SQL,
shell or credential grants follow from a conversation.

### Planned stage: reusable spatial scene and vendor integration (VIS-UNIFY)

The first source increment introduces versioned spatial and time-layer bindings,
the shared selection/time controller and the ECharts adapter. The observation
uses Astronomy for Earth/local directions and Astrology for signs, aspects and
house membership. [Layer integration](visualizer.md#spatial-and-time-layer-contributions)
defines the consumer contract. The common visualizer now owns the lazy vendor loader, CesiumJS
globe navigation and zoom gestures, and Three.js ENU orbit controls. The
staged browser fixture exercises these cameras without Veda. Build 20261211001 places the shared scene adapters in `templates/admin/assets/spatial`.
Position supplies the basemap and places, Astronomy supplies illumination display,
dated geocentric directions and ecliptic axes, and Astrology supplies house and
zodiac overlays. The old Veda JavaScript entry points forward to their owners.
Veda composes these contributions for the site and continues to own its settings,
permissions, overlays, evidence forms and result navigation. Deployment and
physical tablet acceptance are separate from source qualification.

Ownership and dependency boundaries:

| Owner | Reusable capabilities |
| --- | --- |
| CMS vendor registry and lifecycle | Central vendor registration, capabilities, compatible versions, integrity, licensing, activation, locale, installation/update/rollback and diagnostics. Original vendor distributions stay in the central vendor directory; no copies within blocks or modules. |
| Common visualizer | Neutral scene/layer contracts, camera, scale, time cursor, object identities, selection, picking, render lifecycle, performance, analytical views and links to the common AI evidence API. Reusable CesiumJS, Three.js and ECharts adapters implement declared rendering capabilities; no thematic calculations or vendor-specific UI requirements in the core. |
| Geometry | Shared geometric constructions, reference geometry and intersections. |
| Position | Earth, coordinate transformations and observer frames, reviewed map/DEM sources, geographic/terrain layers and regional detail. |
| Astronomy | Ephemerides, celestial objects and reference sphere, astronomical directions, horizon/visibility results, illumination and shadows; registered adapters to astronomical calculation vendors and typed scene-layer contributions. |
| Astrology | Dated zodiac, houses, aspects and other astrological results and their typed scene-layer contributions, without duplicate astronomy or geometry. |
| Modules (including Veda) | User workflows, method-specific calculations/orchestration, layer configuration, templates, tables and interpretation. Compose admitted contributions through shared APIs; no direct peer-module imports or independent vendor setup. |

Implementation sequence:

1. Inventory reusable Veda rendering code, its data contracts and vendor
   dependencies. Separate presentation from physical/thematic calculation.
   Define a versioned neutral scene contribution contract and capability
   registry for optional renderers, data providers and thematic layers.
2. Extract the single spatial scene, camera/gestures, independent layer
   visibility, time, selection and analytical presentation interfaces into
   the common visualizer. Integrate graphical vendors through shared
   adapters; load only those required for the selected representation.
3. Expose Position geographic/terrain contributions, Astronomy celestial
   and illumination contributions, Astrology thematic contributions, and
   shared Geometry constructions through the existing typed block API.
   Place domain-specific vendor adaptation with its owning block. Preserve
   WGS84/ENU and other numerical frames, exact source receipts, time and
   object identity; no duplicate calculations or extra local-sky renderer.
4. Refactor Veda to consume these common services without altering its
   intended interface, layer controls, observer, timeline, regional
   detail, projections, section views or analytical evidence. Retain
   independent module activation and optional dependency handling.
5. Demonstrate reuse by an independent test consumer with Veda disabled:
   compose Earth/observer, astronomy and optional astrological layers
   in one scene; also exercise a neutral non-astronomical spatial model.
   Each astrology type has one independently installable module covering its
   specific calculations, evaluation, rule-based interpretation and optional
   AI interpretation. Domain operations shared by two or more modules belong
   to the owning thematic block. See the [method ownership and migration plan](veda/astrology.md).
6. Qualify exact package composition, missing/disabled vendor and block
   behavior, version compatibility, six-language localization, CSP and
   Trusted Types, data rights, source receipts, time/selection consistency,
   one spatial canvas, independent layers, tablet gestures, regional
   detail, analytical views, AI selected evidence, installation and
   rollback. Require browser and deployed tablet acceptance before
   publishing the next candidate. Preserve the standalone CMS without
   requiring Astronomy, Astrology or Veda.

Acceptance: reusable APIs and documentation, no Veda-specific dependency
in the common visualizer, no duplicated vendor distributions or physical
formulas, one spatial scene for a composed observation, and independent
installation/activation of blocks and modules. Keep existing tested
security and database contracts. No schema change is assumed for this
extraction; any necessary persistence change must be reviewed separately.

### Planned stage: public observation and tablet presentation (VEDA-UX-PUBLIC)

Status: source increment 20261210012 prepared for qualification,
following deployed build 20261210009. Keep the one native spatial scene
and independent layer switches. The already published package is immutable.

- Remove experimental-observation confirmation from the normal authorized
  workflow; calculate the permitted sky automatically after the visitor
  supplies valid coordinates or grants browser geolocation permission.
  No invented location on denial; retain manual location selection and
  explicit recalculation. Apply live access checks and the common
  anonymous-form CSRF, same-origin and rate protections before calculation.
- Open the reference 3D observation and ordinary permitted astronomical
  and astrological calculations to visitors by administrator-configured
  common access policy. Keep administration, private data/DEM catalogues,
  editing and account-specific evidence behind their existing boundaries.
- Build 20261210047 adds Position's global GEBCO land relief to the guest
  globe and calculated scene. A reviewed regional mesh takes precedence.
  The overview has a 10 arc-minute grid and serves geographic display only.
- Improve initial native drawing resolution, framing and celestial line
  and label legibility before the first gesture. Verify the actual tablet.
- Remove the redundant global-sphere heading, reset button and separate
  Earth camera menu from the normal unified view. Provide two camera
  presets (overview and observer positioning) at the bottom right and a
  synchronized logarithmic zoom slider below. Do not hide sky layers or
  change the selected time when moving the camera.
- Fix wrapping and containment of the additional-parameters disclosure.
- Default to one selected UTC calendar day, with date selection and a
  24-hour timeline, initially selecting the nearest admitted sample to
  the current instant when showing today's date. A date change obtains
  the new authoritative calculation, not invented ephemerides. Keep
  detailed calculation periods configurable and the selected UTC explicit;
  choose an admitted sampling step for the complete day and body set
  (30 minutes for the existing ten-body sample budget). Additional
  settings choose Greenwich/UTC, device-local time or the explicitly
  selected observer IANA zone with historical/DST offsets; UTC remains
  authoritative and the display switch does not recalculate anything.
  Do not increase computational budgets merely to make the slider span one day.
- Test guests and accounts, missing location consent, denied operations,
  one scene, initial framing, wheel/pinch/slider/preset synchronization,
  narrow and tablet layouts, date changes, midnight and the existing
  numerical and terrain analysis contracts.

### Planned stage: shared feature access and interpretation services (ACCESS-SERVICES)

Status: requested. Implement using the common CMS permission catalog,
roles, groups, individual policies and the existing paid entitlement
kernel described in [Purchased service rights](paid-access.md). Do not
create a Veda-specific user, role, subscription or balance subsystem.

ACCESS-SERVICES-01 — shared feature permissions

First source increment (20261210010, corrected in 20261210011): manifest public eligibility, shared
unassignable policy row in the existing role store, core Access editor
and three independent Veda reference capabilities. Qualification and
operator activation pending. No new schema or automatic module grant.

The module manifest declares stable, localized permission names, never
grants itself permissions. Register separately controllable capabilities
for the 3D view, astronomical calculations, astrological calculations,
advanced analysis, rule-based interpretation, AI interpretation and
administrative functions. Reuse existing named account grants and
resource policies. Where anonymous visitors need a configurable feature
grant, extend the common core policy for public read/calculation
capabilities: do not fake a user account, put guests in account-only
groups, or make all module capabilities public. Public grants are set
centrally by the administrator, not by an individual module's installer.
The initial desired site policy allows all visitors to see and calculate
the normal public observation; interpretation, private data and
administration remain independently governed. Check rights at each
server operation as well as in the UI. A hidden button is not a security
boundary. Revocation applies to future reads and calls, including AI.

ACCESS-SERVICES-02 — method, question and interpretation capabilities

First implementation in 20261210011, carried into 20261210012: seven independent question-topic
and three profile account permissions for deterministic rule evaluation,
filtered catalogue, no-focus general gate and direct/composed API checks.
No automatic grants. Account AI execution, reviewed cross-topic source
classification, commercial scopes and tariff policies remain open.

The existing interpretation module has three profiles
(jyotish-natal, prashna, western-horary) and these exact topic identifiers:
general, work, study, relationships, travel, property, personal-development.
Use these validated identifiers rather than unrestricted user-supplied
permission names. Permit separate policy and tariff settings by profile,
question topic and interpretation method (reviewed deterministic rules
or AI synthesis). A question category may be publicly offered while its
answer requires an account and specific authorization. Expose only
permitted categories and approved rule-set versions through the catalog;
enforce the same restrictions on evaluate, evaluate_context, direct API
and any alternative workflow. The legacy generic evaluate permission
must not bypass a newly protected topic. Treat an omitted topic as an
explicitly governed general interpretation, not a bypass. Allow future
declared topics and profiles through the same general mechanism.
Retain approved source provenance, model consent, source rights,
privacy and uncertainty safeguards; traditional interpretations are not
established predictions.

ACCESS-SERVICES-03 — trial and staged access

Support centrally configured free access and limited test access for
selected accounts or groups, separately by capability and question
category. A trial may be bounded by an expiry and/or a number of
questions and may include or exclude AI. Reuse the common permission
and entitlement model for temporary grants and metered use; distinguish
administrator-authorized trial grants from verified paid settlements.
No fake settlement, silent payment activation or unrestricted provider
access. Trial expiry must not disable independent public visualization
or erase previous permitted results. Record grant provenance and audit
administrator changes; no user-controlled test-mode bypass.

Historical boundary (schema 69): the purchased
entitlement table has a mandatory verified settlement receipt, immutable
tariff revision and quote digest. Do not populate those fields with
synthetic payments for trials. Extend the common service entitlement
model with an explicitly typed administrative trial grant, independent
of a payment provider. Review the required schema migration and
backup/restore contract before enabling it; the schema-69 observation
candidate is not that migration. Schema 70 implements the common storage
and local transactional issue/use boundary. Native qualification,
operator-facing grant routes and durable external AI execution remain
separate gates.

A trial policy must bind a stable service/action, eligible account or
group, allowed profiles/topics/methods, an exclusive expiry and/or a
positive usage allowance. Group eligibility is resolved against live
membership; the allowance is per eligible account, never an implicitly
shared group balance. A request may consume only one applicable grant.
A preview, catalogue read, rejected input, replay or failed local
transaction consumes nothing. Assign immutable execution/request
identities; reserve and claim before external AI dispatch and reconcile
ambiguous outcomes rather than retrying a provider automatically.
Revocation and expiry apply to subsequent use without cancelling
independent public features. An administrative grant must have explicit
issuer and revision/receipt provenance, and must never be treated as
settlement evidence by Payments. No trial or monetary execution route
is enabled until its native and recovery checks are complete.

ACCESS-SERVICES-04 — two independent commercial approaches

Both approaches can coexist for the same site, and the administrator
chooses which services/categories/methods are offered through each.

| Commercial approach | Common entitlement contract | Service behavior |
| --- | --- | --- |
| Pay per question | One-time (once) right bound to an exact account, service/tariff revision and stable question/action resource | A verified payment authorizes one specified interpretation. The quote states whether reviewed-rule interpretation and/or AI synthesis is included. Bind the question identity and immutable input/profile/topic/method revision before settlement; retries and reopening an already completed answer must not silently charge again. A new question or a change that constitutes a new service requires a new explicit order under the published terms. |
| Subscription | Timed right, optionally combined with metered balance and expiry, scoped to the purchased service or declared group of services | Access to the exact included categories, profiles and methods during the purchased period, with an explicit tariff-defined question allowance or unlimited use where offered. AI inclusion, quotas and provider budgets are separate policy settings. Renewals extend or add the agreed coverage through verified settlement; changing a plan never silently modifies rights already bought. |

A subscription is a commercial plan, not an unrestricted CMS role.
Represent the covered question categories with a stable server-owned
service/resource scope; if the existing exact-resource entitlement
contract needs group coverage, implement a reusable scoped service
resolver in the core and qualify it before enabling subscriptions.
Do not enumerate or grant unrelated operations implicitly. A valid
subscription covering the request should be used before requesting a
new payment; do not spend a pay-per-question unit unnecessarily.
The common access policy and the exact entitlement must both permit
the operation. Payment never bypasses a ban, account eligibility,
source rights, private-data scope, provider budget or administrative
permission. Free and trial access remain configurable alternatives,
not extra mandatory purchases.

ACCESS-SERVICES-05 — payments, execution and recovery

Reuse the Payments module for offers, tariffs, orders, gateway adapters
and verified settlement; the core owns durable rights, expiry, usage
and revocation independently of the module. Provide one administrator
catalog of services, question groups, trial policies, price and
subscription terms, with localized descriptions. Price, period,
allowance, AI inclusion and renewal policy remain operator choices;
do not hardcode a commercial tariff or activate automatic recurring
charges by default. Automatic renewal, if added, requires explicit
customer authorization, clear terms, cancellation and verified gateway
support. A cancellation stops future renewal without silently
discarding already paid coverage, subject to the actual refund policy.

Bind orders and fulfillment to account, exact resource/action, price
revision, scope and idempotent settlement. Reserve the permitted unit
and claim the execution durably before an external AI request; commit
consumption only according to the agreed service-completion contract.
A duplicate payment notification, browser retry or repeated request
cannot create extra rights, extra charges or an extra provider call.
Define recovery of failed/ambiguous AI runs, expiration during execution,
refunds, reversals and safe release/compensation of reservations before
enabling production charging. Recheck ACL and source rights at dispatch
and before delivery; protect the previous result and receipt separately
from authorization to ask a new question. Preserve backup/restore
reconciliation of commercial rights and audit history. Support the
same verified commercial workflow from a page or the common chat
service without introducing a second checkout or accounting system.

ACCESS-SERVICES-06 — qualification

Exercise anonymous, registered, role/group and individual grants,
explicit revocation, every question category and profile, omitted-topic
and alternate-endpoint bypass attempts, free/trial expiry and exhaustion,
one-question and subscription scope, renewal/cancellation, simultaneous
rights, duplicate requests and settlements, failure recovery, refund,
backup/restore, localization, and real provider integration. Keep
unqualified paid execution disabled. The currently published
20261210009 package does not implement these stages.

## Localization and source quality

The system language controls CMS labels, module views, templates and
vendor adapters. The six baseline languages are en, ru, be, de, fr and it.
Native third-party language resources are separate; use their supported
locale API, preserve attribution and keep explicit English fallback for
untranslated terms. See [vendor localization](vendor-localization.md).
Do not translate stable IDs, units, schema fields, canonical timestamps,
hashes or user-authored material as UI labels.

Keep executable own-source files within [the size policy](source-size.md).
Verify exact source/package integrity, module and theme contracts,
data and access invariants, disabled/absent components, recovery, native
runtime and browser operation. Review external source licenses and do not
publish credentials or private deployment data. Use the
[verification procedures](acceptance-stand.md) and [version policy](versioning.md).

### Integrated update centre — 2026-12-10

Development continues on main from build 20261210038, logical schema
70 (forward base 69). Keep the separate work branch as the historical
schema-69 source and recovery reference; do not install it as a new site.
The existing candidate 20261210016 remains the previously published
schema-69 test package, not the integrated development source.

Priorities: qualify the combined SQLite update centre against the real
69-to-70 migration and schema-70 component lifecycle; finish PostgreSQL
generation switching and the reviewed schema-70 forward migration,
then the protected host admission, signed package publication and
combined installation/rollback qualification. Do not mark the new
database backend or components production-ready based on fixture
results alone.
