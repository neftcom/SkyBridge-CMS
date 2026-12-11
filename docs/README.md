# SkyBridge CMS — technical reference

The core is a single subject-neutral engine. Its optional technical libraries
are Geometry, Position, Astronomy and Astrology. Application modules own domain
behavior and data; templates own presentation and setup recipes. The neutral
theme and Veda are two selectable compositions of this same platform.

## Where to start

| Task | Entry point |
|---|---|
| Configure pages, permissions and templates | [Language manuals](#manuals-by-language) |
| Install a site or select its database | [Runtime requirements](runtime-dependencies.md) and [PostgreSQL web setup](database-scaling.md#selecting-the-database-in-the-web-installer) |
| Operate an installed site | [Administration and updates](admin-updates.md) and [protected update service](update-agent.md) |
| Develop a module, block or theme | [Platform description and API](#platform-description-and-api) |
| Work on sky, terrain, charts or interpretation | [Veda guide](veda/README.md) and [component and output reference](veda-integration.md) |
| Qualify a build | [Isolated acceptance stand](acceptance-stand.md) and [Veda test-site replacement](veda/test-installation.md) |

## Runtime at a glance

The authoritative application identity is [VERSION](../VERSION).

| Runtime contract | Value |
|---|---|
| Core schema | **70** |
| Core migration base | **69** |
| New installation schema | **70** |
| AI Chat schema | **6** |
| Universal Library schema | **6** |
| Module and vendor API | 1 |
| Technical block catalogue | 2 |
| Theme setup contract | 2 |
| SQLite | 3.54.1+ |
| PostgreSQL | 16+, reviewed empty database with separate setup and runtime roles |
| PHP | 8.4 |
| Presets | news, forum, gallery, blog |

## Platform description and API

| Reference | Contents |
|---|---|
| [Architecture](architecture.md) | Ownership, common data and access boundaries |
| [Platform requirements](development-plan.md) | Permanent implementation and integration requirements |
| [Unified core API](core-api-reference.md) | Typed core and technical-block operations |
| [Technical libraries](core-service-blocks.md) | Shared block contracts, dependencies and access |
| [Module catalogue and API](modules-reference.md) | Module functions, rights and operations |
| [Module package contract](module-package-layout.md) | Required files, manifest, schema, package lifecycle |
| [Presentation blocks and template requirements](presentation-reference.md) | Collection/detail views, block functions, variants, setup |
| [Veda composition](veda-integration.md) | Thematic modules, workspace output, shared Astrology API, renderer requirements |
| [Common visualizer](visualizer.md) | Scene and dataset contracts, map and spatial views |
| [Calculations](calculations.md) | Typed execution, scheduling, result evidence |
| [AI API](ai-core-api.md) | Access, scopes, conversation and evidence |
| [Mobile API](mobile-api.md) | Public and authenticated HTTPS wire operations |
| [Database and query contracts](database-scaling.md) | Shared schema, transactions, backend boundary, diagnostics |
| [Component settings](component-settings.md) | Versioned setup configuration |
| [Project collaboration](project-collaboration.md) | Common groups, roles and workspaces |
| [Purchased access](paid-access.md) | Entitlements and authorized use |

## Manuals by language

The table lists the six translated manuals. The site also offers Sanskrit
(`sa`). See [Sanskrit interface and edition languages](veda/interpretation-implementation.md).

| Language | Core | Modules | Templates | Commands |
|---|---|---|---|---|
| English | [Core](en/core.md) | [Modules](en/modules.md) | [Templates](en/templates.md) | [Commands](en/commands.md) |
| Russian | [Core](ru/core.md) | [Modules](ru/modules.md) | [Templates](ru/templates.md) | [Commands](ru/commands.md) |
| German | [Core](de/core.md) | [Modules](de/modules.md) | [Templates](de/templates.md) | [Commands](de/commands.md) |
| French | [Core](fr/core.md) | [Modules](fr/modules.md) | [Templates](fr/templates.md) | [Commands](fr/commands.md) |
| Italian | [Core](it/core.md) | [Modules](it/modules.md) | [Templates](it/templates.md) | [Commands](it/commands.md) |
| Belarusian | [Core](be/core.md) | [Modules](be/modules.md) | [Templates](be/templates.md) | [Commands](be/commands.md) |

## Installation and maintenance

[Administration navigation and update centre](admin-updates.md) · [Runtime dependencies](runtime-dependencies.md) · [Vendor package contract](vendor-package-contract.md) · [Vendor localization](vendor-localization.md) · [Versioning](versioning.md) · [Source size](source-size.md) · [Protected updates](update-agent.md) · [Verification procedures](acceptance-stand.md).

Development and packaging utilities live in [docs/tools](tools/); runtime
commands in `system/cli/`. The tools are not part of the installed runtime.
Use exact source and current manifests when packaging; source availability is
not the same as runtime qualification or signed release publication.

## Licenses and machine-readable contracts

[MIT license](../LICENSE-MIT.txt) · [Notices](../NOTICE.md) · [Provenance inventory](license-audit.json).

Schema, API, package and locale manifests, exact file inventories and signed
download metadata remain separate machine-readable contracts. Preserve source
provenance and third-party terms. Store development history and qualification
results in Git or external exact-source receipts, not in the descriptive
manuals.
