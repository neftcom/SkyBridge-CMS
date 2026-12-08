# SkyBridge — shared core technical reference

API navigation: [Unified core and thematic block API reference](core-api-reference.md) · [Technical block contracts and prospective catalogue](core-service-blocks.md#prospective-thematic-service-catalogue-and-ownership) · [Development sequence](development-plan.md#thematic-service-development-sequence-architecture-roadmap).

SkyBridge CMS is a universal, configurable platform, independent of subject area. The complete common engine is shared by all implementations. A distribution selects approved technical blocks, autonomous application modules, themes and configuration; each site enables a compatible subset and declares its parameters. The standalone edition contains the complete common core, Geometry, Position and Astronomy, eleven general modules and the neutral base-minimal theme. No thematic site package is required. The open edition is a distribution of the complete core, not a separate or reduced engine.

Own-core PHP CMS with one shared logical relational model, independent modules and replaceable templates. SQLite is the currently installable backend; PostgreSQL is the approved second-backend development target, with isolated connection, transaction, common SQL and full logical table coverage by physical schema candidates, but no installable PostgreSQL site or module composition yet. Core pages, four structure presets, accounts, files, groups, permissions, history, search and maintenance do not require AI or optional application packages. Constructor (data structure and selection), editor (templates and authored content), and visualizer (static/dynamic data presentation) are distinct core responsibilities; the common visualizer now has neutral scenes, bounded datasets, chart and table adapters ([visualizer.md](visualizer.md)); versioned live read plans, projected vector and reviewed raster maps, lit orthographic surfaces, linked browser panels and revision-bound saved presentation state are source candidates. General persistent source configuration, real-provider integration, full 3D and native/browser qualification remain development targets. See the [architecture](architecture.md) and current requirement register.

| Current source | Value |
|---|---|
| Application version | [VERSION](../VERSION): 0.2a.3-dev |
| Build | [VERSION](../VERSION): 20261208005 |
| Core schema | **69** |
| Core migration base | **69** |
| New installation schema | **69** |
| AI Chat schema | **6** |
| Universal Library schema | **6** |
| Module and vendor API | 1 |
| Technical block catalogue | 2 |
| Theme setup contract | 2 |
| SQLite | 3.54.1+ |
| PostgreSQL (partial candidate only) | 16+, PDO_PGSQL; not yet installable |
| PHP | 8.4; qualification target 8.4.28+ |
| Presets | news, forum, gallery, blog |

The source candidate is not a signed release. The [download catalogue](../downloads/README.md) describes previously published packages; do not confuse them with the current source candidate. Install this development line into a new database; never convert incompatible development or earlier-generation databases automatically. Current function catalogue: [presentation-functions.json](../system/core/presentation-functions.json). Current theme catalogue: [themes.json](../templates/themes.json).

## Current acceptance boundary

Schema 69 includes the rebuildable title index in both physical plans.
SQLite is the only installable backend. The ordinary exact reader remains
authoritative; the explicit scheduled audit is read-only and the bounded
one-shot title repair is an operator-only candidate awaiting complete
native qualification. Browser repair, recurring repair, coverage-aware
acceleration, full million-row reconstruction and PostgreSQL installation
are not admitted. Clean setup persists starter translations; additive recipe application creates localized missing module pages. Existing edited pages still require separately reviewed missing-translation backfill.

Installation qualification must verify that starter translations and their
initial revision history match the reviewed setup while business tables
remain empty. The corrected installation fixture retains both invariants.
The current candidate requires fresh exact-source native and browser
qualification; isolated ZIP installation, backend connection or module
regressions alone do not admit production. Use CI and external acceptance
receipts for actual results; do not carry old counts or another SHA's
qualification into the current release identity.

## Manuals by language

| Language | Core | Modules | Templates | Commands |
|---|---|---|---|---|
| English | [Core](en/core.md) | [Modules](en/modules.md) | [Templates](en/templates.md) | [Commands](en/commands.md) |
| Russian | [Core](ru/core.md) | [Modules](ru/modules.md) | [Templates](ru/templates.md) | [Commands](ru/commands.md) |
| German | [Core](de/core.md) | [Modules](de/modules.md) | [Templates](de/templates.md) | [Commands](de/commands.md) |
| French | [Core](fr/core.md) | [Modules](fr/modules.md) | [Templates](fr/templates.md) | [Commands](fr/commands.md) |
| Italian | [Core](it/core.md) | [Modules](it/modules.md) | [Templates](it/templates.md) | [Commands](it/commands.md) |
| Belarusian | [Core](be/core.md) | [Modules](be/modules.md) | [Templates](be/templates.md) | [Commands](be/commands.md) |

## Shared technical documents (English)

[Architecture](architecture.md) · [Development and acceptance plan](development-plan.md) · [Versioning](versioning.md) · [Runtime dependencies](runtime-dependencies.md) · [Acceptance stand](acceptance-stand.md) · [Database performance](database-scaling.md) · [AI API](ai-core-api.md) · [Mobile API and server calculations](mobile-api.md) · [Optional core service blocks](core-service-blocks.md) · [Project collaboration](project-collaboration.md) · [Module packages](module-package-layout.md) · [Vendor packages](vendor-package-contract.md) · [Protected updates](update-agent.md).

The English manuals are the reference for detailed technical application. Localized guides use the same current commands and shared contracts. General technical specifications and the single requirement register are English. Git and external acceptance receipts retain development evidence; operator guides contain current capabilities, how to use them and clearly identified planned work, not past progress logs. Machine-readable manifests, locale slot ledgers and license inventories remain authoritative for their respective purposes.

## Development tools

[`docs/tools/`](tools/) contains development-only acceptance, version checks, package preparation, signing and theme review tools. These scripts are not part of the installed CMS runtime: `system/cli/package-site.py` excludes `docs/` from the installation inventory. Runtime CLI commands live in `system/cli/`. Preserve these distinct roles when reorganizing the source tree.

## Licensing and distribution

[MIT license](../LICENSE-MIT.txt) · [Required notices](../NOTICE.md) · [Technical provenance audit](license-audit.json). The technical provenance audit is not a legal determination. The signed release channel, published package inventory and exact source manifest are distinct authoritative machine-readable records; do not rewrite them as narrative release history.

[Purchased service rights](paid-access.md)
