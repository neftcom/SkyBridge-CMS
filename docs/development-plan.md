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
  define ownership and backend requirements. Create schema 70 directly on a fresh
  SQLite site or through reviewed PostgreSQL setup. Qualify maintenance and
  recovery for each backend separately.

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

### Spatial scene and vendor integration

The common visualizer owns layer loading, camera navigation, time and selection. Blocks provide typed data, modules compose the workspace, and templates present the results. [Layer integration](visualizer.md#spatial-and-time-layer-contributions) defines the consumer contract.

| Owner | Reusable capabilities |
| --- | --- |
| CMS vendor registry and lifecycle | Central vendor registration, capabilities, compatible versions, integrity, licensing, activation, locale, installation/update/rollback and diagnostics. Original vendor distributions stay in the central vendor directory; no copies within blocks or modules. |
| Common visualizer | Neutral scene/layer contracts, camera, scale, time cursor, object identities, selection, picking, render lifecycle, performance, analytical views and links to the common AI evidence API. Reusable CesiumJS, Three.js and ECharts adapters implement declared rendering capabilities; no thematic calculations or vendor-specific UI requirements in the core. |
| Geometry | Shared geometric constructions, reference geometry and intersections. |
| Position | Earth, coordinate transformations and observer frames, reviewed map/DEM sources, geographic/terrain layers and regional detail. |
| Astronomy | Ephemerides, celestial objects and reference sphere, astronomical directions, horizon/visibility results, illumination and shadows; registered adapters to astronomical calculation vendors and typed scene-layer contributions. |
| Astrology | Dated zodiac, houses, aspects and other astrological results and their typed scene-layer contributions, without duplicate astronomy or geometry. |
| Modules (including Veda) | User workflows, method-specific calculations/orchestration, layer configuration, templates, tables and interpretation. Compose admitted contributions through shared APIs; no direct peer-module imports or independent vendor setup. |

At acceptance, install and activate each component with its declared dependencies. Verify the base template without thematic packages and an independent astrology method without the Veda workspace. Exercise missing and disabled sources, CSP, language switching, touch controls and the 2D fallback. The same object and UTC sample must be identifiable in the scene, chart and table. [Method ownership](veda/astrology.md) · [Workspace model](veda-observer-workspace.md).

### Public observation and tablet presentation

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
- Display Position's global GEBCO land relief on the guest globe and calculated scene. A reviewed regional mesh takes precedence.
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

### Shared feature access and interpretation services

Use the common CMS permission catalogue, roles, groups, individual policies and [purchased service rights](paid-access.md). The following requirements cover free, trial and paid services.

#### Feature permissions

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

#### Methods, questions and interpretation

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

#### Trial access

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

Schema 70 distinguishes an administrative trial grant from a paid entitlement with a verified settlement, tariff revision and quote digest. Qualify operator grants, durable external execution and recovery separately.

#### Pay per question and subscriptions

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

#### Payment, execution and recovery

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

#### Access qualification

Exercise anonymous, registered, role/group and individual grants,
explicit revocation, every question category and profile, omitted-topic
and alternate-endpoint bypass attempts, free/trial expiry and exhaustion,
one-question and subscription scope, renewal/cancellation, simultaneous
rights, duplicate requests and settlements, failure recovery, refund,
backup/restore, localization, and real provider integration. Enable paid execution only after the relevant scenario passes.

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

## Integration acceptance

Install the base template and the Veda composition from the same clean package. Check schema 70, empty update history, selected components and rights after reopening the site. Test each backend independently. The [Veda roadmap](veda/development-roadmap.md) defines acceptance criteria for terrain, maps, interpretations and the test site.
