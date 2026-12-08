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
data rights. Veda's adapters and traditional calculations remain within its
optional modules. Providers and datasets require verified origin, integrity,
compatible licensing and explicit admission.

AI Chat and other AI consumers use the [common AI API](ai-core-api.md) with
reviewed operations, live rights, data scopes, explicit selected evidence,
provider configuration and quotas. No unrestricted code execution, SQL,
shell or credential grants follow from a conversation.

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
