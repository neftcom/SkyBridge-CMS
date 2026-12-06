# SkyBridge — shared core technical reference

The complete common engine is shared by the full platform and its open edition. Each distribution selects reviewed optional technical blocks, modules, templates and configuration; common contracts and runtime code remain identical.

Own-core PHP CMS with a shared SQLite model, independent modules and replaceable templates. Core pages, four structure presets, accounts, files, groups, permissions, history, search and maintenance do not require AI or optional application packages.

| Current source | Value |
|---|---|
| Application version | [VERSION](../VERSION): 0.2a.3-dev |
| Build | [system/build-id.txt](../system/build-id.txt): 2026120639 |
| Core schema | **65** |
| Core migration base | **65** |
| New installation schema | **65** |
| AI Chat schema | **6** |
| Universal Library schema | **5** |
| Module and vendor API | 1 |
| Technical block catalogue | 2 |
| Theme setup contract | 2 |
| SQLite | 3.54.1+ |
| PHP | 8.4; qualification target 8.4.28+ |
| Presets | news, forum, gallery, blog |

The source candidate is not a signed release. The [download catalogue](../downloads/README.md) describes previously published packages; do not confuse them with the current source candidate. Install this development line into a new database; never convert incompatible development or earlier-generation databases automatically. Current function catalogue: [presentation-functions.json](../system/core/presentation-functions.json). Current theme catalogue: [themes.json](../templates/themes.json).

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
