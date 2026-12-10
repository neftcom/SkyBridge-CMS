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

Status: planned, after deployed tablet acceptance of the qualified unified
scene in build 20261210009. Keep the existing working Veda scene as the
behavioral reference. Execute the following as a separate coherent
development package, not as changes to the already published candidate.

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
   Each real method-specific workflow belongs in its own optional module
   when justified, rather than a single oversized thematic application.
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
